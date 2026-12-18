import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:geodatasystem/capture_screen.dart';
import 'package:geodatasystem/field_data.dart';
import 'package:geodatasystem/field_sync.dart';

void main() {
  testWidgets('capture screen queues an existing GPS draft while offline', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    Json? queued;
    await tester.pumpWidget(
      MaterialApp(
        home: CaptureScreen(
          session: const FieldSession('https://survey.test', 'token', {
            'id': 7,
            'district': 'Gulu',
            'name': 'Collector',
          }),
          initialDraft: {
            'title': 'Village connection',
            'user_category': 'Trading centre',
            'estimated_scale': 32,
            'photo':
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=',
            'location_code': 'gulu-layibi',
            'points': [
              GpsPoint(
                2.7510,
                32.2885,
                3.2,
                DateTime.utc(2026, 12, 14, 8),
              ).toJson(),
            ],
          },
          locations: const [
            {
              'code': 'gulu-layibi',
              'district': 'Gulu',
              'county': 'Bardege-Layibi',
              'subcounty': 'Layibi',
              'parish': 'Layibi',
              'village': 'Layibi Central',
            },
          ],
          reports: const [],
          syncing: false,
          syncState: SyncState.offline,
          saveDraft: (_) async {},
          enqueue: (payload) async {
            queued = payload;
          },
          restoreRejected: (_) async => null,
          syncNow: () async {},
          signOut: () async {},
        ),
      ),
    );

    expect(find.text('Community Report Capture'), findsOneWidget);
    expect(find.text('Offline'), findsOneWidget);
    expect(find.byType(NavigationBar), findsOneWidget);
    await tester.tap(find.byTooltip('Open navigation menu'));
    await tester.pumpAndSettle();
    expect(find.text('Easting and northing'), findsOneWidget);
    await tester.tap(find.text('Easting and northing'));
    await tester.pumpAndSettle();
    await tester.tap(find.byTooltip('Close menu'));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(
      find.text('Save Offline'),
      170,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.tap(find.text('Save Offline'));
    await tester.pump();
    expect(queued?['estimated_scale'], 32);
    expect(queued?['user_category'], 'Trading centre');
    expect(queued?['title'], 'Village connection');
    expect(queued?['location_code'], 'gulu-layibi');
    expect((queued?['points'] as List).single['accuracy'], 3.2);
    expect(find.textContaining('Report saved to this device'), findsOneWidget);
  });
}
