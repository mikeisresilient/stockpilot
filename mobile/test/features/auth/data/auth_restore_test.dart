import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/network/api_client.dart';
import 'package:mobile/core/storage/token_storage.dart';
import 'package:mobile/features/auth/data/auth_repository.dart';

class _FakeAdapter implements HttpClientAdapter {
  _FakeAdapter(this.handler);

  final Future<ResponseBody> Function(RequestOptions options) handler;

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

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUp(() {
    FlutterSecureStorage.setMockInitialValues({});
  });

  group('AuthRepository session restoration', () {
    test('returns null without making requests when no token exists', () async {
      final storage = TokenStorage();
      var requestCount = 0;

      final dio = Dio(BaseOptions(baseUrl: 'https://stockpilot.test/api'));

      dio.httpClientAdapter = _FakeAdapter((options) async {
        requestCount++;
        return _jsonResponse({});
      });

      final client = ApiClient(tokenStorage: storage, dio: dio);
      final repository = AuthRepository(
        apiClient: client,
        tokenStorage: storage,
      );

      try {
        final restored = await repository.restoreSession();

        expect(restored, isNull);
        expect(requestCount, 0);
      } finally {
        client.close();
      }
    });

    test('restores user and businesses using the saved token', () async {
      final storage = TokenStorage();
      await storage.saveToken('saved-session-token');

      final dio = Dio(BaseOptions(baseUrl: 'https://stockpilot.test/api'));

      dio.httpClientAdapter = _FakeAdapter((options) async {
        expect(options.headers['Authorization'], 'Bearer saved-session-token');

        if (options.uri.path == '/api/user') {
          return _jsonResponse({
            'id': 12,
            'name': 'Test User',
            'email': 'test@example.com',
            'email_verified_at': null,
          });
        }

        if (options.uri.path == '/api/businesses') {
          return _jsonResponse({
            'message': 'Businesses retrieved successfully.',
            'data': {
              'businesses': [
                {
                  'id': 4,
                  'name': 'Main Store',
                  'slug': 'main-store',
                  'industry': 'Retail',
                  'email': null,
                  'phone': null,
                  'currency': 'NGN',
                  'timezone': 'Africa/Lagos',
                  'status': 'active',
                  'membership': {
                    'status': 'active',
                    'joined_at': null,
                    'role': {'id': 2, 'name': 'Owner', 'slug': 'owner'},
                  },
                  'permissions': ['products.view'],
                },
              ],
            },
          });
        }

        throw StateError('Unexpected API path: ${options.uri.path}');
      });

      final client = ApiClient(tokenStorage: storage, dio: dio);
      final repository = AuthRepository(
        apiClient: client,
        tokenStorage: storage,
      );

      try {
        final restored = await repository.restoreSession();

        expect(restored, isNotNull);
        expect(restored!.user.name, 'Test User');
        expect(restored.user.email, 'test@example.com');
        expect(restored.businesses, hasLength(1));
        expect(restored.businesses.single.name, 'Main Store');
        expect(await storage.readToken(), 'saved-session-token');
      } finally {
        client.close();
      }
    });

    test('clears an expired token when the API returns 401', () async {
      final storage = TokenStorage();
      await storage.saveToken('expired-token');

      final dio = Dio(BaseOptions(baseUrl: 'https://stockpilot.test/api'));

      dio.httpClientAdapter = _FakeAdapter((options) async {
        return _jsonResponse({'message': 'Unauthenticated.'}, statusCode: 401);
      });

      final client = ApiClient(tokenStorage: storage, dio: dio);
      final repository = AuthRepository(
        apiClient: client,
        tokenStorage: storage,
      );

      try {
        final restored = await repository.restoreSession();

        expect(restored, isNull);
        expect(await storage.readToken(), isNull);
      } finally {
        client.close();
      }
    });
  });
}
