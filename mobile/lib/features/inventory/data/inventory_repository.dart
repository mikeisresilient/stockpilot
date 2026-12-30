import 'package:dio/dio.dart';

import '../../../core/network/api_client.dart';
import '../domain/inventory.dart';

class InventoryRepository {
  InventoryRepository({required this.apiClient});

  final ApiClient apiClient;

  String _basePath(int businessId) {
    if (businessId <= 0) {
      throw ArgumentError.value(businessId, 'businessId');
    }
    return '/businesses/$businessId';
  }

  Future<List<InventoryLocation>> fetchLocations(int businessId) async {
    final response = await apiClient.dio.get<Map<String, dynamic>>(
      '${_basePath(businessId)}/inventory/locations',
      queryParameters: const {'per_page': 100},
    );
    final values = response.data?['data'];
    if (values is! List) {
      throw const FormatException('Invalid inventory locations response.');
    }
    return values
        .map((item) => InventoryLocation.fromJson(_asMap(item)))
        .toList(growable: false);
  }

  Future<InventoryBalancesPage> fetchBalances(
    InventoryBalanceQuery query,
  ) async {
    final parameters = <String, dynamic>{'per_page': 100, 'page': query.page};
    if (query.locationId != null) {
      parameters['location_id'] = query.locationId;
    }
    if (query.productId != null) {
      parameters['product_id'] = query.productId;
    }
    if (query.lowStockOnly) {
      parameters['low_stock_only'] = true;
    }
    final response = await apiClient.dio.get<Map<String, dynamic>>(
      '${_basePath(query.businessId)}/inventory/balances',
      queryParameters: parameters,
    );
    final body = response.data;
    if (body == null) {
      throw const FormatException('Empty inventory balances response.');
    }
    return InventoryBalancesPage.fromJson(body);
  }

  Future<InventoryMovementsPage> fetchMovements(
    InventoryMovementQuery query,
  ) async {
    final parameters = <String, dynamic>{'per_page': 100, 'page': query.page};
    if (query.locationId != null) {
      parameters['location_id'] = query.locationId;
    }
    if (query.productId != null) {
      parameters['product_id'] = query.productId;
    }
    if (query.type != null) {
      parameters['type'] = query.type;
    }
    final response = await apiClient.dio.get<Map<String, dynamic>>(
      '${_basePath(query.businessId)}/inventory/movements',
      queryParameters: parameters,
    );
    final body = response.data;
    if (body == null) {
      throw const FormatException('Empty inventory movements response.');
    }
    return InventoryMovementsPage.fromJson(body);
  }

  Future<InventoryLocation> createLocation(
    int businessId,
    Map<String, dynamic> payload,
  ) async {
    final response = await apiClient.dio.post<Map<String, dynamic>>(
      '${_basePath(businessId)}/inventory/locations',
      data: payload,
    );
    final value = response.data?['data'];
    if (value is! Map) {
      throw const FormatException('Invalid stock location response.');
    }
    return InventoryLocation.fromJson(_asMap(value));
  }

  Future<void> receiveStock({
    required int businessId,
    required int productId,
    required int locationId,
    required String quantity,
    String? reference,
    String? notes,
  }) async {
    await apiClient.dio.post<Map<String, dynamic>>(
      '${_basePath(businessId)}/inventory/products/$productId/receive',
      data: {
        'location_id': locationId,
        'quantity': quantity,
        if (reference?.trim().isNotEmpty == true)
          'reference': reference!.trim(),
        if (notes?.trim().isNotEmpty == true) 'notes': notes!.trim(),
      },
    );
  }

  Future<void> adjustStock({
    required int businessId,
    required int productId,
    required int locationId,
    required String direction,
    required String quantity,
    String? reference,
    String? notes,
  }) async {
    await apiClient.dio.post<Map<String, dynamic>>(
      '${_basePath(businessId)}/inventory/products/$productId/adjust',
      data: {
        'location_id': locationId,
        'direction': direction,
        'quantity': quantity,
        if (reference?.trim().isNotEmpty == true)
          'reference': reference!.trim(),
        if (notes?.trim().isNotEmpty == true) 'notes': notes!.trim(),
      },
    );
  }

  Future<void> transferStock({
    required int businessId,
    required int productId,
    required int fromLocationId,
    required int toLocationId,
    required String quantity,
    String? reference,
    String? notes,
  }) async {
    await apiClient.dio.post<Map<String, dynamic>>(
      '${_basePath(businessId)}/inventory/products/$productId/transfer',
      data: {
        'from_location_id': fromLocationId,
        'to_location_id': toLocationId,
        'quantity': quantity,
        if (reference?.trim().isNotEmpty == true)
          'reference': reference!.trim(),
        if (notes?.trim().isNotEmpty == true) 'notes': notes!.trim(),
      },
    );
  }

  Future<void> updateReorderLevel({
    required int businessId,
    required int productId,
    required int locationId,
    required String reorderLevel,
  }) async {
    await apiClient.dio.patch<Map<String, dynamic>>(
      '${_basePath(businessId)}/inventory/products/$productId/locations/$locationId/reorder-level',
      data: {'reorder_level': reorderLevel},
    );
  }
}

Map<String, dynamic> _asMap(Object? value) {
  if (value is Map<String, dynamic>) return value;
  if (value is Map) {
    return value.map((key, value) => MapEntry(key.toString(), value));
  }
  throw const FormatException('Invalid inventory response item.');
}

String inventoryErrorMessage(Object error) {
  if (error is DioException) {
    final data = error.response?.data;
    if (data is Map) {
      final errors = data['errors'];
      if (errors is Map && errors.isNotEmpty) {
        final first = errors.values.first;
        if (first is List && first.isNotEmpty) {
          return first.first.toString();
        }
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
