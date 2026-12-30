import 'package:flutter_secure_storage/flutter_secure_storage.dart';

class TokenStorage {
  TokenStorage({FlutterSecureStorage? storage})
    : _storage = storage ?? const FlutterSecureStorage();

  static const _tokenKey = 'stockpilot.auth.token';
  static const _businessKey = 'stockpilot.selected_business_id';

  final FlutterSecureStorage _storage;

  Future<String?> readToken() async {
    final token = await _storage.read(key: _tokenKey);

    if (token == null || token.trim().isEmpty) {
      return null;
    }

    return token;
  }

  Future<void> saveToken(String token) async {
    if (token.trim().isEmpty) {
      throw ArgumentError.value(token, 'token', 'Token cannot be empty.');
    }

    await _storage.write(key: _tokenKey, value: token);
  }

  Future<void> clearToken() async {
    await _storage.delete(key: _tokenKey);
  }

  Future<int?> readSelectedBusinessId() async {
    final value = await _storage.read(key: _businessKey);

    if (value == null) {
      return null;
    }

    return int.tryParse(value);
  }

  Future<void> saveSelectedBusinessId(int businessId) async {
    if (businessId <= 0) {
      throw ArgumentError.value(
        businessId,
        'businessId',
        'Business ID must be positive.',
      );
    }

    await _storage.write(key: _businessKey, value: businessId.toString());
  }

  Future<void> clearSelectedBusinessId() async {
    await _storage.delete(key: _businessKey);
  }

  Future<void> clearCredentials() async {
    await Future.wait([clearToken(), clearSelectedBusinessId()]);
  }
}
