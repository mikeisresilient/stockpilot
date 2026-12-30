import 'package:dio/dio.dart';

import '../config/app_config.dart';
import '../storage/token_storage.dart';

class ApiClient {
  ApiClient({required this.tokenStorage, Dio? dio})
    : dio =
          dio ??
          Dio(
            BaseOptions(
              baseUrl: AppConfig.apiBaseUrl,
              connectTimeout: AppConfig.connectTimeout,
              receiveTimeout: AppConfig.receiveTimeout,
              sendTimeout: AppConfig.sendTimeout,
              contentType: Headers.jsonContentType,
              headers: const {Headers.acceptHeader: Headers.jsonContentType},
            ),
          ) {
    this.dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) async {
          try {
            final path = options.path
                .replaceFirst(RegExp(r'^/+'), '')
                .replaceFirst(RegExp(r'/+$'), '');

            final isPublicAuthRequest =
                path == 'auth/login' || path == 'auth/register';

            if (!isPublicAuthRequest) {
              final token = await tokenStorage.readToken();

              if (token != null) {
                options.headers['Authorization'] = 'Bearer $token';
              }
            }

            handler.next(options);
          } catch (error, stackTrace) {
            handler.reject(
              DioException(
                requestOptions: options,
                error: error,
                stackTrace: stackTrace,
              ),
            );
          }
        },
      ),
    );
  }

  final Dio dio;
  final TokenStorage tokenStorage;

  void close() {
    dio.close(force: true);
  }
}
