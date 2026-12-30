import 'dart:convert';
import 'package:flutter/services.dart';
import 'package:geodatasystem/terrain.dart';
import 'package:geodatasystem/grid.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:geodatasystem/field_map.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  test(
    'asset details distinguish ratings, classes and unknown survey fields',
    () {
      const blank = PowerDetails(
        source: osmCredit,
        volts: 0,
        type: 'transformer',
      );
      expect(blank.voltage, 'Not recorded');
      expect(blank.status, isNull);
      expect(blank.source, contains('OpenStreetMap'));
      expect(const PowerDetails(source: 'Grid', volts: 415).voltage, '415 V');
      expect(const PowerDetails(source: 'Grid', volts: 33000).voltage, '33 kV');
      final route = PortalShape.parse({
        'type': 'LineString',
        'coordinates': [
          [32, 2],
          [33, 2],
        ],
        'asset': {'class': 'MV', 'status': 'Proposed', 'source': 'Demo'},
      }).single;
      expect(route.asset?.voltage, 'Not recorded');
      expect(route.asset?.category, 'MV');
      expect(route.asset?.status, 'Proposed');
      final hit = nearestElectrical(
        route.vertices,
        (p) => p * 100,
        const Offset(3225, -199),
        10,
      );
      expect(hit!.$2, const Offset(32.25, -2));
      expect(
        nearestElectrical(
          route.vertices,
          (p) => p * 100,
          const Offset(3225, -175),
          10,
        ),
        isNull,
      );
      expect(
        nearestElectrical(
          [const Offset(32, -2)],
          (p) => p * 100,
          const Offset(3202, -199),
          10,
        )?.$2,
        const Offset(32, -2),
      );
    },
  );
  test('Rendering and key use the actual voltage and project status', () {
    expect(lineMeaning(33000, 'line'), '33 kV');
    expect(lineMeaning(11000, 'line'), '11 kV');
    expect(lineMeaning(0, 'line'), 'Unknown voltage');
    expect(lineMeaning(66000, 'line'), '66 kV');
    expect(layerColor(33000, 'line'), const Color(0xff28a440));
    expect(layerColor(11000, 'line'), const Color(0xff93dc40));
    expect(layerColor(33000, 'Proposed'), layerColor(11000, 'Proposed'));
    expect(
      layerColor(33000, 'Proposed'),
      isNot(layerColor(33000, 'Under Construction')),
    );
    expect(
      layerEnabled(33000, 'Under Construction', true, true, false, true),
      isFalse,
    );
    expect(layerEnabled(33000, 'line', false, true, false, true), isFalse);
  });
  test('terrain and coverage match the bundled reference', () async {
    final relief = await Relief.load();
    expect(relief.height(const Offset(32.8, -2.9)), closeTo(999.489, .01));
    expect(relief.height(Offset.zero), isNull);
    final areas =
        jsonDecode(await rootBundle.loadString('assets/coverage.json')) as Map;
    expect(areas.length, 41);
    expect(areas['Obongi']['Operational'], isNull);
    expect(areas['Obongi']['Proposed']['33000'], 13);
    expect(areas['Gulu']['Operational']['11000'], 168);
  });
  test('Arc 1960 UTM 36N matches Gulu Uganda transformation', () {
    final p = arcGrid(32.304427, 2.770239)!;
    expect(p.$1, closeTo(422604.88329933, .001));
    expect(p.$2, closeTo(306514.71687256, .001));
    expect(arcGrid(2.770239, 32.304427), isNull);
  });
  testWidgets('loads bundled map and zooms without a server', (tester) async {
    await tester.pumpWidget(const MaterialApp(home: FieldMap(points: [])));
    await tester.runAsync(() async {
      for (var i = 0; i < 100; i++) {
        await Future<void>.delayed(const Duration(milliseconds: 100));
        await tester.pump();
        if (find.byIcon(Icons.add).evaluate().isNotEmpty) break;
      }
    });
    expect(find.byIcon(Icons.add), findsOneWidget);
    await tester.tap(find.byTooltip('Map layers'));
    await tester.pumpAndSettle();
    expect(find.byType(SwitchListTile), findsNWidgets(8));
    await tester.tap(find.text('Public power lines'));
    await tester.pumpAndSettle();
    expect(find.text('Map key · Enabled layers'), findsOneWidget);
    expect(find.text('400 kV'), findsNothing);
    expect(find.text('11 kV'), findsOneWidget);
    await tester.tap(find.text('Show all power lines'));
    await tester.pumpAndSettle();
    expect(find.text('Hide all power lines'), findsOneWidget);
    expect(find.text('400 kV'), findsOneWidget);
    expect(find.text('Proposed · 2023'), findsOneWidget);
    await tester.tap(find.text('Hide all power lines'));
    await tester.pumpAndSettle();
    expect(find.text('11 kV'), findsNothing);
    expect(find.text('Proposed · 2023'), findsNothing);
    await tester.tap(find.text('Distribution · 2023'));
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.text('Done'));
    await tester.tap(find.text('Done'));
    await tester.pumpAndSettle();
    await tester.tap(find.byIcon(Icons.add));
    await tester.pump();
    expect(find.textContaining('Crosshair'), findsOneWidget);
    await tester.tap(find.text('3D'));
    await tester.pump();
    expect(find.textContaining('AWS Terrain Tiles'), findsOneWidget);
    await tester.tap(find.byTooltip('2023 plans'));
    await tester.pump();
    expect(find.textContaining('Violet proposed'), findsOneWidget);
    final times = <int>[];
    for (var i = 0; i < 12; i++) {
      final watch = Stopwatch()..start();
      await tester.tap(find.byIcon(i.isEven ? Icons.add : Icons.remove));
      await tester.pump();
      times.add(watch.elapsedMilliseconds);
    }
    times.sort();
    debugPrint('Terrain widget zoom and paint, debug ms: $times');
    await tester.tap(find.byTooltip('Electricity by district'));
    await tester.pumpAndSettle();
    expect(find.text('Abim'), findsOneWidget);
    await tester.tap(find.text('Abim'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('2D'));
    await tester.pump();
    expect(find.text('3D'), findsOneWidget);
  });
}
