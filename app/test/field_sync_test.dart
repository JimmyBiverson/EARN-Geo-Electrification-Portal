import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:geodatasystem/field_data.dart';
import 'package:geodatasystem/field_sync.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:sqflite_common_ffi/sqflite_ffi.dart';

void main() {
  sqfliteFfiInit();
  test('route retries only acknowledge the signed in owner', () async {
    final store = await FieldStore.open(
      factory: databaseFactoryFfi,
      path: inMemoryDatabasePath,
    );
    addTearDown(store.database.close);
    const session = FieldSession('https://example.test', 'token', {'id': 1});
    await store.saveFix(session.owner, {'trip': 'mine'});
    expect(await store.pendingFixCount(session.owner), 1);
    await store.saveFix('other', {'trip': 'private'});
    var attempts = 0;
    final api = FieldApi(
      session.server,
      client: MockClient((request) async {
        if (request.url.path.endsWith('/fixes')) {
          expect(jsonDecode(request.body)['points'], [
            {'trip': 'mine'},
          ]);
          if (++attempts == 1) throw const SocketException('offline');
          if (attempts == 2) return http.Response('{"error":"proxy"}', 200);
          return http.Response('', 204);
        }
        return http.Response('{"reports":[],"locations":[]}', 200);
      }),
    );
    final sync = FieldSync(store, api);
    expect(await sync.run(session), SyncState.offline);
    expect(await sync.run(session), SyncState.retry);
    expect(await store.pendingFixCount(session.owner), 1);
    expect(await sync.run(session), SyncState.ready);
    expect((await store.database.query('fixes')).single['owner'], 'other');
    expect(await store.pendingFixCount(session.owner), 0);
  });

  test(
    'a queued report survives a database reopen and a lost acknowledgement',
    () async {
      final directory = await Directory.systemTemp.createTemp(
        'field-survey-sync-',
      );
      addTearDown(() => directory.delete(recursive: true));
      final path = '${directory.path}/test.sqlite';
      const session = FieldSession('https://survey.test', 'field-token', {
        'id': 1,
      });
      const otherUser = FieldSession('https://survey.test', 'other-token', {
        'id': 2,
      });
      const id = 'e8e1006a-7cc8-4411-a784-13101e341248';
      final points = [
        GpsPoint(
          2.751,
          32.2885,
          5,
          DateTime.utc(2026, 12, 14, 10, 0, 0, 318, 123),
        ).toJson(),
      ];
      final payload = {
        'title': 'Pole survey',
        'location_code': 'gulu-layibi',
        'points': points,
      };
      final store = await FieldStore.open(
        factory: databaseFactoryFfi,
        path: path,
      );
      await store.saveDraft(session.owner, payload);
      await store.enqueue(session.owner, id, payload);
      await store.database.close();

      final reopened = await FieldStore.open(
        factory: databaseFactoryFfi,
        path: path,
      );
      addTearDown(reopened.database.close);
      expect(await reopened.draft(session.owner), isEmpty);
      expect(await reopened.pending(otherUser.owner), isEmpty);
      expect(
        (await reopened.pending(session.owner)).single['payload'],
        payload,
      );

      final received = <String, Json>{};
      final sentIds = <String>[];
      final client = MockClient((request) async {
        expect(request.headers['authorization'], 'Bearer field-token');
        if (request.method == 'PUT') {
          final reportId = request.url.pathSegments.last;
          sentIds.add(reportId);
          expect(
            jsonDecode(request.body)['points'][0]['captured_at'],
            '2026-12-14T10:00:00.318Z',
          );
          final receipt = received.putIfAbsent(
            reportId,
            () => {
              'id': reportId,
              'title': 'Pole survey',
              'status': 'submitted',
              'updated_at': '2026-12-14T10:01:00.000Z',
            },
          );
          if (sentIds.length == 1) {
            throw http.ClientException(
              'Connection lost before acknowledgement',
            );
          }
          return http.Response(jsonEncode(receipt), 200);
        }
        return http.Response(
          jsonEncode({'locations': [], 'reports': received.values.toList()}),
          200,
        );
      });
      addTearDown(client.close);
      final sync = FieldSync(
        reopened,
        FieldApi(session.server, client: client),
      );

      expect(await sync.run(session), SyncState.offline);
      expect((await reopened.pending(session.owner)).single['id'], id);
      expect(await sync.run(session), SyncState.ready);
      expect(await reopened.pending(session.owner), isEmpty);
      expect(
        (await reopened.reports(session.owner)).single['status'],
        'submitted',
      );
      expect(sentIds, [id, id]);
      expect(received, hasLength(1));
    },
  );

  test(
    'a server validation error keeps the saved report available for correction',
    () async {
      final store = await FieldStore.open(
        factory: databaseFactoryFfi,
        path: inMemoryDatabasePath,
      );
      addTearDown(store.database.close);
      const session = FieldSession('https://survey.test', 'field-token', {
        'id': 1,
      });
      final payload = {
        'title': 'Report with an old location',
        'location_code': 'retired-location',
      };
      await store.enqueue(session.owner, 'id', payload);
      final client = MockClient(
        (request) async => request.method == 'PUT'
            ? http.Response(
                '{"message":"Select a current district location."}',
                422,
              )
            : http.Response('{"locations":[],"reports":[]}', 200),
      );
      addTearDown(client.close);

      expect(
        await FieldSync(
          store,
          FieldApi(session.server, client: client),
        ).run(session),
        SyncState.ready,
      );
      expect(await store.pending(session.owner), isEmpty);
      expect(
        (await store.reports(session.owner)).single['error'],
        'Select a current district location.',
      );
      expect(await store.restoreRejected(session.owner, 'id'), payload);
      expect(await store.draft(session.owner), payload);
      expect(await store.reports(session.owner), isEmpty);
    },
  );
}
