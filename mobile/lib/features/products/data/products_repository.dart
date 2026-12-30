import 'package:dio/dio.dart';

import '../../../core/network/api_client.dart';
import '../domain/product.dart';

class ProductsRepository {
  ProductsRepository({required this.apiClient});

  final ApiClient apiClient;

  String _basePath(int businessId) {
    if (businessId <= 0) {
      throw ArgumentError.value(businessId, 'businessId');
    }
    return '/businesses/$businessId';
  }

  Future<ProductsPage> fetchProducts(ProductQuery query) async {
    final parameters = <String, dynamic>{'per_page': 100, 'page': query.page};
    if (query.search.trim().isNotEmpty) {
      parameters['search'] = query.search.trim();
    }
    if (query.status != null) {
      parameters['status'] = query.status;
    }
    if (query.categoryId != null) {
      parameters['category_id'] = query.categoryId;
    }

    final response = await apiClient.dio.get<Map<String, dynamic>>(
      '${_basePath(query.businessId)}/products',
      queryParameters: parameters,
    );
    final body = response.data;
    if (body == null) {
      throw const FormatException('Empty products response.');
    }
    return ProductsPage.fromJson(body);
  }

  Future<List<ProductCategory>> fetchCategories(int businessId) async {
    final response = await apiClient.dio.get<Map<String, dynamic>>(
      '${_basePath(businessId)}/categories',
      queryParameters: const {'per_page': 100},
    );
    final values = response.data?['data'];
    if (values is! List) {
      throw const FormatException('Invalid categories response.');
    }
    return values
        .map((item) => ProductCategory.fromJson(_asMap(item)))
        .toList(growable: false);
  }

  Future<ProductRecord> createProduct(
    int businessId,
    Map<String, dynamic> payload,
  ) => _productMutation(
    () => apiClient.dio.post<Map<String, dynamic>>(
      '${_basePath(businessId)}/products',
      data: payload,
    ),
  );

  Future<ProductRecord> updateProduct(
    int businessId,
    int productId,
    Map<String, dynamic> payload,
  ) => _productMutation(
    () => apiClient.dio.patch<Map<String, dynamic>>(
      '${_basePath(businessId)}/products/$productId',
      data: payload,
    ),
  );

  Future<ProductRecord> updateProductStatus(
    int businessId,
    int productId,
    String status,
  ) => _productMutation(
    () => apiClient.dio.patch<Map<String, dynamic>>(
      '${_basePath(businessId)}/products/$productId/status',
      data: {'status': status},
    ),
  );

  Future<void> archiveProduct(int businessId, int productId) async {
    await apiClient.dio.delete<void>(
      '${_basePath(businessId)}/products/$productId',
    );
  }

  Future<ProductCategory> createCategory(
    int businessId,
    Map<String, dynamic> payload,
  ) => _categoryMutation(
    () => apiClient.dio.post<Map<String, dynamic>>(
      '${_basePath(businessId)}/categories',
      data: payload,
    ),
  );

  Future<ProductCategory> updateCategory(
    int businessId,
    int categoryId,
    Map<String, dynamic> payload,
  ) => _categoryMutation(
    () => apiClient.dio.patch<Map<String, dynamic>>(
      '${_basePath(businessId)}/categories/$categoryId',
      data: payload,
    ),
  );

  Future<ProductCategory> updateCategoryStatus(
    int businessId,
    int categoryId,
    String status,
  ) => _categoryMutation(
    () => apiClient.dio.patch<Map<String, dynamic>>(
      '${_basePath(businessId)}/categories/$categoryId/status',
      data: {'status': status},
    ),
  );

  Future<void> archiveCategory(int businessId, int categoryId) async {
    await apiClient.dio.delete<void>(
      '${_basePath(businessId)}/categories/$categoryId',
    );
  }

  Future<ProductRecord> _productMutation(
    Future<Response<Map<String, dynamic>>> Function() request,
  ) async {
    final response = await request();
    final value = response.data?['data'];
    if (value is! Map) {
      throw const FormatException('Invalid product mutation response.');
    }
    return ProductRecord.fromJson(_asMap(value));
  }

  Future<ProductCategory> _categoryMutation(
    Future<Response<Map<String, dynamic>>> Function() request,
  ) async {
    final response = await request();
    final value = response.data?['data'];
    if (value is! Map) {
      throw const FormatException('Invalid category mutation response.');
    }
    return ProductCategory.fromJson(_asMap(value));
  }
}

Map<String, dynamic> _asMap(Object? value) {
  if (value is Map<String, dynamic>) {
    return value;
  }
  if (value is Map) {
    return value.map((key, value) => MapEntry(key.toString(), value));
  }
  throw const FormatException('Invalid API response item.');
}

String productsErrorMessage(Object error) {
  if (error is DioException) {
    final data = error.response?.data;
    if (data is Map) {
      final errors = data['errors'];
      if (errors is Map && errors.isNotEmpty) {
        final first = errors.values.first;
        if (first is List && first.isNotEmpty) return first.first.toString();
      }
      final message = data['message'];
      if (message is String && message.isNotEmpty) return message;
    }
    if (error.type == DioExceptionType.connectionTimeout ||
        error.type == DioExceptionType.receiveTimeout ||
        error.type == DioExceptionType.connectionError) {
      return 'Could not connect to StockPilot. Check your connection.';
    }
  }
  if (error is FormatException) return error.message;
  return 'Something went wrong. Please try again.';
}
