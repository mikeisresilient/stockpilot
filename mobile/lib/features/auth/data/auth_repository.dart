import 'package:dio/dio.dart';

import '../../../core/network/api_client.dart';
import '../../../core/storage/token_storage.dart';
import '../domain/auth_context.dart';
import '../domain/auth_session.dart';
import '../domain/auth_user.dart';
import '../domain/business.dart';

class AuthRepository {
  AuthRepository({required this.apiClient, required this.tokenStorage});

  final ApiClient apiClient;
  final TokenStorage tokenStorage;

  Future<AuthSession> login({required String email, required String password}) {
    return _authenticate(
      path: '/auth/login',
      payload: {'email': email.trim(), 'password': password},
    );
  }

  Future<AuthSession> register({
    required String name,
    required String email,
    required String password,
    required String passwordConfirmation,
  }) {
    return _authenticate(
      path: '/auth/register',
      payload: {
        'name': name.trim(),
        'email': email.trim(),
        'password': password,
        'password_confirmation': passwordConfirmation,
      },
    );
  }

  Future<AuthSession> _authenticate({
    required String path,
    required Map<String, dynamic> payload,
  }) async {
    final response = await apiClient.dio.post<Object?>(path, data: payload);

    final responseJson = _asMap(response.data, 'authentication response');
    final data = _asMap(responseJson['data'], 'authentication data');
    final userJson = _asMap(data['user'], 'user');

    final token = data['access_token'];
    final tokenType = data['token_type'];
    final expiry = data['expires_at'];

    if (token is! String ||
        token.trim().isEmpty ||
        tokenType is! String ||
        tokenType.toLowerCase() != 'bearer') {
      throw const FormatException('Invalid authentication token response.');
    }

    final session = AuthSession(
      user: AuthUser.fromJson(userJson),
      accessToken: token,
      tokenType: tokenType,
      expiresAt: expiry is String ? DateTime.tryParse(expiry) : null,
    );

    await tokenStorage.saveToken(session.accessToken);
    await tokenStorage.clearSelectedBusinessId();

    return session;
  }

  Future<AuthContext?> restoreSession() async {
    final token = await tokenStorage.readToken();

    if (token == null) {
      return null;
    }

    try {
      final user = await fetchCurrentUser();
      final businesses = await fetchBusinesses();

      return AuthContext(user: user, businesses: businesses);
    } on DioException catch (error) {
      if (error.response?.statusCode == 401) {
        await tokenStorage.clearCredentials();
        return null;
      }

      rethrow;
    }
  }

  Future<AuthUser> fetchCurrentUser() async {
    final response = await apiClient.dio.get<Object?>('/user');
    final userJson = _asMap(response.data, 'current user');

    return AuthUser.fromJson(userJson);
  }

  Future<List<Business>> fetchBusinesses() async {
    final response = await apiClient.dio.get<Object?>('/businesses');

    final responseJson = _asMap(response.data, 'business list response');
    final data = _asMap(responseJson['data'], 'business list data');
    final rawBusinesses = data['businesses'];

    if (rawBusinesses is! List) {
      throw const FormatException('Invalid businesses list from API.');
    }

    return rawBusinesses
        .map((item) => Business.fromJson(_asMap(item, 'business')))
        .toList(growable: false);
  }

  Future<Business> createBusiness({
    required String name,
    String? industry,
    String? email,
    String? phone,
    String currency = 'NGN',
    String timezone = 'Africa/Lagos',
  }) async {
    final payload = <String, dynamic>{
      'name': name.trim(),
      'currency': currency,
      'timezone': timezone,
    };

    if (industry != null && industry.trim().isNotEmpty) {
      payload['industry'] = industry.trim();
    }

    if (email != null && email.trim().isNotEmpty) {
      payload['email'] = email.trim();
    }

    if (phone != null && phone.trim().isNotEmpty) {
      payload['phone'] = phone.trim();
    }

    final response = await apiClient.dio.post<Object?>(
      '/businesses',
      data: payload,
    );

    final responseJson = _asMap(response.data, 'business creation response');
    final data = _asMap(responseJson['data'], 'business creation data');
    final createdJson = _asMap(data['business'], 'created business');
    final rawId = createdJson['id'];
    final createdId = rawId is num ? rawId.toInt() : int.tryParse('$rawId');

    if (createdId == null) {
      throw const FormatException('Business creation response has no ID.');
    }

    final businesses = await fetchBusinesses();

    for (final business in businesses) {
      if (business.id == createdId) {
        return business;
      }
    }

    throw const FormatException(
      'Created business was not found in the refreshed business list.',
    );
  }

  Future<void> logout() async {
    try {
      await apiClient.dio.post<Object?>('/auth/logout');
    } finally {
      await tokenStorage.clearCredentials();
    }
  }

  Map<String, dynamic> _asMap(Object? value, String field) {
    if (value is Map<String, dynamic>) {
      return value;
    }

    if (value is Map) {
      return value.map((key, value) => MapEntry(key.toString(), value));
    }

    throw FormatException('Invalid $field from API.');
  }
}
