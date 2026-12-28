import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:geodatasystem/capture_screen.dart';
import 'package:geodatasystem/field_data.dart';

import 'package:geodatasystem/grid.dart';

void main() {
  test(
    'grid roundtrips Gulu, Kitgum and Karamoja and rejects invalid entries',
    () {
      for (final (x, y) in [(32.2885, 2.751), (32.88, 3.27), (34.62, 2.56)]) {
        final grid = arcGrid(x, y)!;
        final point = fromArc(grid.$1, grid.$2)!;
        expect(point.$1, closeTo(x, 1e-7));
        expect(point.$2, closeTo(y, 1e-7));
      }
      expect(fromArc(0, 0), isNull);
      expect(fromArc(double.nan, 0), isNull);
      final manual = GpsPoint.fromJson(
        const GpsPoint(2.751, 32.29, null, null).toJson(),
      );
      expect(manual.accuracy, isNull);
      expect(manual.capturedAt, isNull);
    },
  );
  testWidgets(
    'manual point switches to grid and returns coordinates without a fake GPS fix',
    (tester) async {
      GpsPoint? saved;
      await tester.pumpWidget(
        MaterialApp(
          home: Scaffold(
            body: Builder(
              builder: (context) => TextButton(
                onPressed: () async {
                  saved = await showDialog<GpsPoint>(
                    context: context,
                    builder: (_) =>
                        const PointEntry(number: 2, projected: false),
                  );
                },
                child: const Text('Open'),
              ),
            ),
          ),
        ),
      );
      await tester.tap(find.text('Open'));
      await tester.pumpAndSettle();
      await tester.enterText(find.byType(TextField).first, '2.751');
      await tester.enterText(find.byType(TextField).last, '32.2885');
      await tester.tap(find.text('E / N'));
      await tester.pumpAndSettle();
      expect(find.text('Easting'), findsOneWidget);
      await tester.tap(find.text('Add point'));
      await tester.pumpAndSettle();
      expect(saved!.latitude, closeTo(2.751, 1e-6));
      expect(saved!.longitude, closeTo(32.2885, 1e-6));
      expect(saved!.accuracy, isNull);
    },
  );
}
