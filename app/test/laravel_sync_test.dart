import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:geodatasystem/field_data.dart';
import 'package:geodatasystem/field_sync.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:sqflite_common_ffi/sqflite_ffi.dart';
import 'package:uuid/uuid.dart';

void main() {
  final password = Platform.environment['SURVEY_INTEGRATION_PASSWORD'];

  test(
    'a report queued offline reaches the running Laravel pilot after reopening',
    () async {
      sqfliteFfiInit();
      final api = FieldApi('http://127.0.0.1:8111');
      addTearDown(api.client.close);
      final profile = await api.signIn('community@survey.test', password!);
      final session = FieldSession(
        api.server,
        profile['token'] as String,
        profile['user'] as Json,
      );
      final directory = await Directory.systemTemp.createTemp(
        'laravel-field-sync-',
      );
      addTearDown(() => directory.delete(recursive: true));
      final path = '${directory.path}/survey.sqlite';
      final offlineStore = await FieldStore.open(
        factory: databaseFactoryFfi,
        path: path,
      );
      final offlineClient = MockClient(
        (_) async => throw http.ClientException('Offline'),
      );
      addTearDown(offlineClient.close);
      final id = const Uuid().v4();
      final location = (profile['locations'] as List).first as Json;

      try {
        await offlineStore.saveFix(session.owner, {
          'trip': id,
          ...GpsPoint(2.751, 32.2885, 4.5, DateTime.now().toUtc()).toJson(),
        });
        await offlineStore.enqueue(session.owner, id, {
          'title': 'Android field sync verification',
          'location_code': location['code'],
          'points': [
            GpsPoint(2.751, 32.2885, 4.5, DateTime.now().toUtc()).toJson(),
          ],
        });
        expect(
          await FieldSync(
            offlineStore,
            FieldApi(api.server, client: offlineClient),
          ).run(session),
          SyncState.offline,
        );
        expect(await offlineStore.pending(session.owner), hasLength(1));
      } finally {
        await offlineStore.database.close();
      }

      final reopened = await FieldStore.open(
        factory: databaseFactoryFfi,
        path: path,
      );
      addTearDown(reopened.database.close);
      expect(await FieldSync(reopened, api).run(session), SyncState.ready);
      expect(await reopened.database.query('fixes'), isEmpty);
      expect(await reopened.pending(session.owner), isEmpty);
      expect(
        (await reopened.reports(
          session.owner,
        )).singleWhere((row) => row['id'] == id)['status'],
        'submitted',
      );
      final bootstrap = await api.request(
        'GET',
        'bootstrap',
        token: session.token,
      );
      expect(
        (bootstrap['reports'] as List).where(
          (row) => (row as Json)['id'] == id,
        ),
        hasLength(1),
      );
      await api.request('DELETE', 'session', token: session.token);
    },
    skip: password == null
        ? 'Requires the seeded local Laravel pilot on port 8111.'
        : false,
  );
}
