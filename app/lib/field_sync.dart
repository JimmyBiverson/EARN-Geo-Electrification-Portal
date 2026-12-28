import 'dart:async';
import 'dart:io' show InternetAddress, InternetAddressType, SocketException;
import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:http/http.dart' as http;
import 'package:workmanager/workmanager.dart';

import 'field_data.dart';
import 'pilot_client_stub.dart' if (dart.library.io) 'pilot_client.dart';

enum SyncState { ready, offline, retry, signInRequired }

class FieldApiException implements Exception {
  const FieldApiException(this.status, this.message);

  final int status;
  final String message;

  @override
  String toString() => message;
}

class FieldApi {
  static const _testCertificate = String.fromEnvironment('PILOT_TLS_CERT');

  factory FieldApi(String server, {http.Client? client}) {
    if (client != null) return FieldApi._(server, client);
    if (kDebugMode &&
        _testCertificate.isNotEmpty &&
        server == configuredServer()) {
      final endpoint = configuredServer();
      if (Uri.parse(endpoint).scheme != 'https') {
        throw const FormatException('The Wi-Fi test endpoint requires HTTPS.');
      }
      return FieldApi._(endpoint, pilotClient(_testCertificate));
    }
    if ((_testCertificate.isNotEmpty || !kDebugMode) &&
        (server != configuredServer() || Uri.parse(server).scheme != 'https')) {
      throw const FormatException('Sign in to the configured HTTPS server.');
    }
    return FieldApi._(server, http.Client());
  }

  FieldApi._(this.server, this.client);

  final String server;
  final http.Client client;

  static bool privateV4(List<int> bytes) =>
      bytes[0] == 10 ||
      (bytes[0] == 192 && bytes[1] == 168) ||
      (bytes[0] == 172 && bytes[1] >= 16 && bytes[1] <= 31);

  static String configuredServer() {
    const server = String.fromEnvironment(
      'SURVEY_SERVER',
      defaultValue: kDebugMode ? 'http://10.0.2.2:8000' : '',
    );
    final uri = Uri.tryParse(server);
    final host = uri?.host ?? '';
    final address = InternetAddress.tryParse(host);
    final local =
        host == 'localhost' ||
        host.endsWith('.localhost') ||
        host.endsWith('.local') ||
        address?.isLoopback == true ||
        (address?.type == InternetAddressType.IPv4 &&
            privateV4(address!.rawAddress));
    if (uri == null ||
        uri.host.isEmpty ||
        (!kDebugMode && local) ||
        uri.hasQuery ||
        uri.hasFragment ||
        uri.userInfo.isNotEmpty ||
        (uri.path.isNotEmpty && uri.path != '/') ||
        (uri.scheme != 'https' &&
            !(kDebugMode && local && uri.scheme == 'http'))) {
      throw const FormatException(
        'Set SURVEY_SERVER to the HTTPS address of your Laravel system.',
      );
    }
    return server.replaceFirst(RegExp(r'/+$'), '');
  }

  Future<Json> signIn(String email, String password) => request(
    'POST',
    'session',
    body: {'email': email, 'password': password, 'client': 'earn-mobile'},
  );

  Future<Json> request(
    String method,
    String path, {
    String? token,
    Json? body,
  }) async {
    final request =
        http.Request(method, Uri.parse('$server/api/v1/field/$path'))
          ..followRedirects = false
          ..headers['Accept'] = 'application/json';
    if (token != null) request.headers['Authorization'] = 'Bearer $token';
    if (body != null) {
      request.headers['Content-Type'] = 'application/json';
      request.body = jsonEncode(body);
    }
    final response = await (() async {
      final stream = await client.send(request);
      return http.Response.fromStream(stream);
    })().timeout(const Duration(seconds: 20));
    if (response.statusCode == 204) return {};

    Json data = {};
    try {
      final decoded = jsonDecode(response.body);
      if (decoded is Json) data = decoded;
    } on FormatException {
      // The server or a gateway can return an HTML error page.
    }
    if (response.statusCode < 200 ||
        response.statusCode >= 300 ||
        data.isEmpty) {
      final message = data['message'];
      throw FieldApiException(
        response.statusCode,
        message is String
            ? message
            : data.isEmpty
            ? 'The web host did not return a survey API response '
                  '(HTTP ${response.statusCode}). Check the portal URL or contact the administrator.'
            : 'The survey server could not complete the request.',
      );
    }
    return data;
  }
}

class FieldSync {
  const FieldSync(this.store, this.api);

  final FieldStore store;
  final FieldApi api;

  Future<SyncState> run(FieldSession session) async {
    try {
      if (session.expired) return SyncState.signInRequired;
      if (!session.capture) return SyncState.ready;
      for (final record in await store.pending(session.owner)) {
        final id = record['id'] as String;
        try {
          final receipt = await api.request(
            'PUT',
            'reports/$id',
            token: session.token,
            body: record['payload'] as Json,
          );
          if (receipt['id'] != id ||
              ![
                'submitted',
                'returned',
                'validated',
                'shared',
                'planned',
                'already_served',
                'duplicate',
                'deferred',
                'referred',
              ].contains(receipt['status'])) {
            return SyncState.retry;
          }
          await store.acknowledge(session.owner, receipt);
        } on FieldApiException catch (error) {
          if (![400, 404, 409, 413, 422].contains(error.status)) rethrow;
          await store.reject(session.owner, id, error.message);
        }
      }

      final fixes = await store.database.query(
        'fixes',
        where: 'owner = ?',
        whereArgs: [session.owner],
        orderBy: 'id',
        limit: 100,
      );
      if (fixes.isNotEmpty) {
        final confirmation = await api.request(
          'POST',
          'fixes',
          token: session.token,
          body: {
            'points': [
              for (final row in fixes) jsonDecode(row['payload'] as String),
            ],
          },
        );
        if (confirmation.isNotEmpty) return SyncState.retry;
        await store.database.delete(
          'fixes',
          where: 'owner = ? AND id <= ?',
          whereArgs: [session.owner, fixes.last['id']],
        );
      }
      var page = 1;
      while (true) {
        final version = await store.catalogueVersion(session.owner);
        final bootstrap = await api.request(
          'GET',
          'bootstrap?client=earn-mobile&page=$page&catalogue=$version',
          token: session.token,
        );
        if (bootstrap['locations'] is List) {
          await store.saveLocations(
            session.owner,
            (bootstrap['locations'] as List).cast<Json>(),
            version: bootstrap['catalogue_version'] as String?,
          );
        } else if (version == null ||
            version != bootstrap['catalogue_version']) {
          return SyncState.retry;
        }
        await store.updateReceipts(
          session.owner,
          (bootstrap['reports'] as List).cast<Json>(),
        );
        if (bootstrap['more'] != true) break;
        if ((bootstrap['reports'] as List).length != 100) {
          return SyncState.retry;
        }
        page++;
      }
      // Queue telemetry is advisory. Losing it must never undo a confirmed upload.
      try {
        final waiting =
            (await store.pending(session.owner)).length +
            await store.pendingFixCount(session.owner);
        await api
            .request(
              'POST',
              'pending',
              token: session.token,
              body: {'pending': waiting},
            )
            .timeout(const Duration(seconds: 4));
      } catch (_) {
        // Older field servers may not have queue telemetry yet.
      }
      return SyncState.ready;
    } on FormatException {
      return SyncState.retry;
    } on SocketException {
      return SyncState.offline;
    } on TimeoutException {
      return SyncState.offline;
    } on http.ClientException {
      return SyncState.offline;
    } on FieldApiException catch (error) {
      return error.status == 401 || error.status == 403
          ? SyncState.signInRequired
          : SyncState.retry;
    }
  }
}

const syncTask = 'field-survey-sync';

@pragma('vm:entry-point')
void fieldSyncDispatcher() {
  Workmanager().executeTask((_, _) async {
    WidgetsFlutterBinding.ensureInitialized();
    try {
      final session = await FieldSession.read();
      if (session == null || session.server != FieldApi.configuredServer()) {
        return true;
      }
      final store = await FieldStore.open();
      final api = FieldApi(session.server);
      try {
        final state = await FieldSync(store, api).run(session);
        return state == SyncState.ready || state == SyncState.signInRequired;
      } finally {
        api.client.close();
        await store.database.close();
      }
    } catch (_) {
      return false;
    }
  });
}
