import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:geodatasystem/workspace.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:geodatasystem/main.dart';
import 'package:geodatasystem/field_data.dart';

void main() {
  testWidgets('coordinate defaults stay with the signed-in operator', (
    tester,
  ) async {
    FlutterSecureStorage.setMockInitialValues({});
    const owner = FieldSession('https://pilot.test', 'test', {
      'id': 45,
      'role': 'district',
    });
    expect(await gridDefault(owner.owner), isFalse);
    await tester.pumpWidget(
      const MaterialApp(home: Scaffold(body: PersonalSettings(owner))),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('Easting and northing'));
    await tester.pumpAndSettle();
    expect(await gridDefault(owner.owner), isTrue);
    expect(await gridDefault('https://pilot.test#46'), isFalse);
    expect(await gridDefault('https://other.test#45'), isFalse);
  });

  for (final (role, queue, network) in [
    ('uedcl', 'Distribution planning', 'Distribution layers'),
    ('uetcl', 'Transmission review', 'Transmission network'),
    ('memd', 'Intake and planning', 'Planning map'),
    ('era', 'Regulatory review', 'Network reference'),
    ('off-grid', 'Site screening', 'Candidate site map'),
  ]) {
    testWidgets('$role handles empty and populated queues at phone widths', (
      tester,
    ) async {
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      for (final width in [320.0, 390.0]) {
        tester.view.physicalSize = Size(width, 640);
        final session = FieldSession('https://portal.test', 'test', {
          'id': 42,
          'name': 'Planning officer',
          'role': role,
          'summary': width == 320 ? [] : {'validated': 7},
        });
        await tester.pumpWidget(
          MaterialApp(
            home: AgencyDashboard(
              key: ValueKey(width),
              session: session,
              logout: () async {},
            ),
          ),
        );
        await tester.pumpAndSettle();
        expect(find.text(network), findsOneWidget);
        expect(find.widgetWithText(ListTile, queue), findsOneWidget);
        expect(
          find.text(width == 320 ? 'No visible reports' : '7'),
          findsOneWidget,
        );
        await tester.tap(find.byTooltip('Open navigation menu'));
        await tester.pumpAndSettle();
        expect(find.text('Users & Access'), findsNothing);
        expect(find.text('Settings'), findsWidgets);
        await tester.tap(find.byTooltip('Close menu'));
        await tester.pumpAndSettle();
        await tester.tap(find.text('Reports'));
        await tester.pumpAndSettle();
        expect(find.text('Open report workspace'), findsOneWidget);
        expect(tester.takeException(), isNull);
      }
    });
  }
}
