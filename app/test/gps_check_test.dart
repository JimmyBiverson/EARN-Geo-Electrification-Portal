import 'package:flutter_test/flutter_test.dart';
import 'package:geolocator/geolocator.dart';
import 'package:geodatasystem/gps_check.dart';

void main() {
  test('rejects stale, mocked and repeated fixes and measures spread', () {
    final now = DateTime.utc(2026, 12, 17);
    Position fix(
      int age, {
      bool mock = false,
      double longitude = 32.3,
      double accuracy = 4,
    }) => Position(
      longitude: longitude,
      latitude: 2.7,
      timestamp: now.subtract(Duration(seconds: age)),
      accuracy: accuracy,
      altitude: 0,
      altitudeAccuracy: 0,
      heading: 0,
      headingAccuracy: 0,
      speed: 0,
      speedAccuracy: 0,
      isMocked: mock,
    );
    final w = FixWindow();
    expect(w.add(fix(20), now), isFalse);
    expect(w.add(fix(8, mock: true), now), isFalse);
    expect(w.add(fix(5), now), isTrue);
    expect(w.add(fix(5), now), isFalse);
    expect(w.add(fix(0, longitude: 32.3001, accuracy: 6), now), isTrue);
    expect(w.rejected, 3);
    expect(w.median, 5);
    expect(w.span, closeTo(11.1, .1));
  });
}
