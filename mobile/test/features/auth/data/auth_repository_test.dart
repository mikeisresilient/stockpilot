import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/network/api_client.dart';
import 'package:mobile/core/storage/token_storage.dart';
import 'package:mobile/features/auth/data/auth_repository.dart';

typedef RequestHandler = Future<ResponseBody> Function(RequestOptions options);

class _FakeAdapter implements HttpClientAdapter {
  _FakeAdapter(this.handler);

  final RequestHandler handler;

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) {
    return handler(options);
  }

  @override
  void close({bool force = false}) {}
}

ResponseBody _jsonResponse(Map<String, dynamic> data, {int statusCode = 200}) {
  return ResponseBody.fromString(
    jsonEncode(data),
    statusCode,
    headers: {
      Headers.contentTypeHeader: [Headers.jsonContentType],
    },
  );
}

Map<String, dynamic> _authenticationResponse() {
  return {
    'message': 'Login successful.',
    'data': {
      'user': {
        'id': 12,
        'name': 'Test User',
        'email': 'test@example.com',
        'email_verified_at': null,
      },
      'access_token': 'test-access-token',
      'token_type': 'Bearer',
      'expires_at': '2027-01-26T10:00:00.000000Z',
    },
  };
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUp(() {
    FlutterSecureStorage.setMockInitialValues({});
  });

  group('AuthRepository', () {
    test('login parses the Laravel response and stores the token', () async {
      final storage = TokenStorage();
      final dio = Dio(BaseOptions(baseUrl: 'https://stockpilot.test/api'));

      dio.httpClientAdapter = _FakeAdapter((options) async {
        expect(options.uri.path, '/api/auth/login');
        expect(options.headers.containsKey('Authorization'), isFalse);

        return _jsonResponse(_authenticationResponse());
      });

      final client = ApiClient(tokenStorage: storage, dio: dio);
      final repository = AuthRepository(
        apiClient: client,
        tokenStorage: storage,
      );

      try {
        final session = await repository.login(
          email: 'test@example.com',
          password: 'SecurePassword123',
        );

        expect(session.user.id, 12);
        expect(session.user.name, 'Test User');
        expect(session.user.email, 'test@example.com');
        expect(session.accessToken, 'test-access-token');
        expect(session.tokenType, 'Bearer');
        expect(session.expiresAt, isNotNull);
        expect(await storage.readToken(), 'test-access-token');
      } finally {
        client.close();
      }
    });

    test('business list parses nested membership and permissions', () async {
      final storage = TokenStorage();
      await storage.saveToken('existing-token');

      final dio = Dio(BaseOptions(baseUrl: 'https://stockpilot.test/api'));

      dio.httpClientAdapter = _FakeAdapter((options) async {
        expect(options.uri.path, '/api/businesses');
        expect(options.headers['Authorization'], 'Bearer existing-token');

        return _jsonResponse({
          'message': 'Businesses retrieved successfully.',
          'data': {
            'businesses': [
              {
                'id': 4,
                'name': 'Main Store',
                'slug': 'main-store',
                'industry': 'Retail',
                'email': 'store@example.com',
                'phone': null,
                'currency': 'NGN',
                'timezone': 'Africa/Lagos',
                'status': 'active',
                'membership': {
                  'status': 'active',
                  'joined_at': '2026-12-01T09:00:00.000000Z',
                  'role': {'id': 2, 'name': 'Owner', 'slug': 'owner'},
                },
                'permissions': [
                  'products.view',
                  'products.create',
                  'inventory.view',
                ],
              },
            ],
          },
        });
      });

      final client = ApiClient(tokenStorage: storage, dio: dio);
      final repository = AuthRepository(
        apiClient: client,
        tokenStorage: storage,
      );

      try {
        final businesses = await repository.fetchBusinesses();

        expect(businesses, hasLength(1));

        final business = businesses.single;

        expect(business.id, 4);
        expect(business.name, 'Main Store');
        expect(business.currency, 'NGN');
        expect(business.membership.status, 'active');
        expect(business.membership.role.slug, 'owner');
        expect(business.hasPermission('products.create'), isTrue);
        expect(business.hasPermission('sales.create'), isFalse);
      } finally {
        client.close();
      }
    });

    test('logout clears the local token after the API request', () async {
      final storage = TokenStorage();
      await storage.saveToken('token-to-revoke');

      final dio = Dio(BaseOptions(baseUrl: 'https://stockpilot.test/api'));

      dio.httpClientAdapter = _FakeAdapter((options) async {
        expect(options.uri.path, '/api/auth/logout');
        expect(options.headers['Authorization'], 'Bearer token-to-revoke');

        return _jsonResponse({'message': 'Logged out successfully.'});
      });

      final client = ApiClient(tokenStorage: storage, dio: dio);
      final repository = AuthRepository(
        apiClient: client,
        tokenStorage: storage,
      );

      try {
        await repository.logout();

        expect(await storage.readToken(), isNull);
      } finally {
        client.close();
      }
    });
  });
}
