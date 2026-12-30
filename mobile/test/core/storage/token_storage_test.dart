import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:mobile/core/storage/token_storage.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUp(() {
    FlutterSecureStorage.setMockInitialValues({});
  });

  group('TokenStorage', () {
    late TokenStorage storage;

    setUp(() {
      storage = TokenStorage();
    });

    test('returns null when no token has been stored', () async {
      expect(await storage.readToken(), isNull);
    });

    test('saves and retrieves an authentication token', () async {
      await storage.saveToken('stockpilot-test-token');

      expect(await storage.readToken(), 'stockpilot-test-token');
    });

    test('clears the stored authentication token', () async {
      await storage.saveToken('stockpilot-test-token');

      await storage.clearToken();

      expect(await storage.readToken(), isNull);
    });

    test('rejects an empty token', () async {
      await expectLater(storage.saveToken('   '), throwsArgumentError);
    });
  });
}
