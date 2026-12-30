import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/storage/token_storage.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUp(() {
    FlutterSecureStorage.setMockInitialValues({});
  });

  group('TokenStorage business selection', () {
    late TokenStorage storage;

    setUp(() {
      storage = TokenStorage();
    });

    test('stores and restores a selected business ID', () async {
      await storage.saveSelectedBusinessId(42);

      expect(await storage.readSelectedBusinessId(), 42);
    });

    test('clears selected business independently', () async {
      await storage.saveToken('valid-token');
      await storage.saveSelectedBusinessId(42);

      await storage.clearSelectedBusinessId();

      expect(await storage.readSelectedBusinessId(), isNull);
      expect(await storage.readToken(), 'valid-token');
    });

    test('clearCredentials removes token and selected business', () async {
      await storage.saveToken('valid-token');
      await storage.saveSelectedBusinessId(42);

      await storage.clearCredentials();

      expect(await storage.readToken(), isNull);
      expect(await storage.readSelectedBusinessId(), isNull);
    });

    test('rejects invalid business IDs', () async {
      await expectLater(storage.saveSelectedBusinessId(0), throwsArgumentError);
    });
  });
}
