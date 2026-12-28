import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:geodatasystem/field_data.dart';
import 'package:geodatasystem/welcome_video.dart';

void main() {
  testWidgets('preference defaults to on and changes only this account', (
    tester,
  ) async {
    FlutterSecureStorage.setMockInitialValues({});
    expect(await welcomeEnabled('pilot#8'), isTrue);
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(body: WelcomeSetting(owner: 'pilot#8')),
      ),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('Play welcome video after login'));
    await tester.pumpAndSettle();
    expect(await welcomeEnabled('pilot#8'), isFalse);
    expect(await welcomeEnabled('pilot#9'), isTrue);
    expect(await welcomeEnabled('other#8'), isTrue);
  });

  test('old tokens and institutional sessions', () {
    const expired = FieldSession('local', 'token', {
      'role': 'district',
      'expires_at': '2001-01-01T00:00:00Z',
    });
    expect(expired.expired, isTrue);
    expect(expired.capture, isTrue);
    expect(
      const FieldSession('local', 'token', {'role': 'era'}).capture,
      isFalse,
    );
  });
}
