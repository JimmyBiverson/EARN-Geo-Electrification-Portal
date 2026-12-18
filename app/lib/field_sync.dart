import 'dart:async';
import 'dart:io' show SocketException;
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

  static String configuredServer() {
    const configured = String.fromEnvironment('SURVEY_SERVER');
    final server = configured.isEmpty && kDebugMode
        ? 'http://10.0.2.2:8000'
        : configured;
    final uri = Uri.tryParse(server);
    if (uri == null ||
        uri.host.isEmpty ||
        uri.hasQuery ||
        uri.hasFragment ||
        uri.userInfo.isNotEmpty ||
        (uri.scheme != 'https' && !(kDebugMode && uri.scheme == 'http'))) {
      throw const FormatException(
        'Set SURVEY_SERVER to the HTTPS address of your Laravel system.',
      );
    }
    return server.replaceFirst(RegExp(r'/+$'), '');
  }

  Future<Json> signIn(String email, String password) =>
      request('POST', 'session', body: {'email': email, 'password': password});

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
      throw FieldApiException(
        response.statusCode,
        data['message'] as String? ??
            'The survey server could not complete the request.',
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
        await api.request(
          'POST',
          'fixes',
          token: session.token,
          body: {
            'points': [
              for (final row in fixes) jsonDecode(row['payload'] as String),
            ],
          },
        );
        await store.database.delete(
          'fixes',
          where: 'owner = ? AND id <= ?',
          whereArgs: [session.owner, fixes.last['id']],
        );
      }
      final version = await store.catalogueVersion(session.owner);
      final bootstrap = await api.request(
        'GET',
        version == null ? 'bootstrap' : 'bootstrap?catalogue=$version',
        token: session.token,
      );
      if (bootstrap['locations'] is List) {
        await store.saveLocations(
          session.owner,
          (bootstrap['locations'] as List).cast<Json>(),
          version: bootstrap['catalogue_version'] as String?,
        );
      } else if (version == null || version != bootstrap['catalogue_version']) {
        return SyncState.retry;
      }
      await store.updateReceipts(
        session.owner,
        (bootstrap['reports'] as List).cast<Json>(),
      );
      return SyncState.ready;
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
