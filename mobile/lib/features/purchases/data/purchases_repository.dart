import 'package:dio/dio.dart';

import '../../../core/network/api_client.dart';
import '../domain/purchase.dart';
import '../domain/purchase_catalog.dart';

class PurchasesRepository {
  PurchasesRepository({required this.apiClient});

  final ApiClient apiClient;

  String _basePath(int businessId) {
    if (businessId <= 0) throw ArgumentError.value(businessId, 'businessId');
    return '/businesses/$businessId';
  }

  Future<PurchasePage> fetchPurchases(PurchaseQuery query) async {
    final params = <String, dynamic>{'per_page': 20, 'page': query.page};
    if (query.search?.trim().isNotEmpty == true) {
      params['search'] = query.search!.trim();
    }
    if (query.status != null) params['status'] = query.status;
    if (query.paymentStatus != null) {
      params['payment_status'] = query.paymentStatus;
    }

    final response = await apiClient.dio.get<Map<String, dynamic>>(
      '${_basePath(query.businessId)}/purchases',
      queryParameters: params,
    );
    final body = response.data;
    if (body == null) throw const FormatException('Empty purchases response.');
    return PurchasePage.fromJson(body);
  }

  Future<PurchaseRecord> fetchPurchase({
    required int businessId,
    required int purchaseId,
  }) async {
    final response = await apiClient.dio.get<Map<String, dynamic>>(
      '${_basePath(businessId)}/purchases/$purchaseId',
    );
    final data = response.data?['data'];
    if (data is! Map) {
      throw const FormatException('Purchase details could not be loaded.');
    }
    return PurchaseRecord.fromJson(_stringMap(data));
  }

  Future<PurchaseCatalog> fetchCatalog(int businessId) async {
    final base = _basePath(businessId);
    final responses = await Future.wait([
      apiClient.dio.get<Map<String, dynamic>>(
        '$base/suppliers',
        queryParameters: const {'status': 'active', 'per_page': 100},
      ),
      apiClient.dio.get<Map<String, dynamic>>(
        '$base/products',
        queryParameters: const {'status': 'active', 'per_page': 100},
      ),
      apiClient.dio.get<Map<String, dynamic>>(
        '$base/inventory/locations',
        queryParameters: const {'per_page': 100},
      ),
    ]);

    final supplierData = responses[0].data;
    final productData = responses[1].data;
    final locationData = responses[2].data;
    if (supplierData == null || productData == null || locationData == null) {
      throw const FormatException('Purchase catalogue is incomplete.');
    }

    return PurchaseCatalog.fromResponses(
      suppliers: _list(supplierData['data']),
      products: _list(productData['data']),
      locations: _list(locationData['data']),
    );
  }

  Future<PurchaseRecord> createPurchase({
    required int businessId,
    required int supplierId,
    required List<Map<String, dynamic>> items,
    String? orderDate,
    String? expectedDeliveryDate,
    String? notes,
  }) async {
    final payload = <String, dynamic>{
      'supplier_id': supplierId,
      'items': items,
    };
    if (orderDate?.trim().isNotEmpty == true) {
      payload['order_date'] = orderDate!.trim();
    }
    if (expectedDeliveryDate?.trim().isNotEmpty == true) {
      payload['expected_delivery_date'] = expectedDeliveryDate!.trim();
    }
    if (notes?.trim().isNotEmpty == true) payload['notes'] = notes!.trim();

    final response = await apiClient.dio.post<Map<String, dynamic>>(
      '${_basePath(businessId)}/purchases',
      data: payload,
    );
    final data = response.data?['data'];
    if (data is! Map) {
      throw const FormatException('The purchase creation response is invalid.');
    }
    return PurchaseRecord.fromJson(_stringMap(data));
  }

  Future<PurchaseRecord> recordPayment({
    required int businessId,
    required int purchaseId,
    required String method,
    required String amount,
    String? reference,
    String? notes,
  }) async {
    final payload = <String, dynamic>{'method': method, 'amount': amount};
    if (reference?.trim().isNotEmpty == true) {
      payload['reference'] = reference!.trim();
    }
    if (notes?.trim().isNotEmpty == true) payload['notes'] = notes!.trim();

    final response = await apiClient.dio.post<Map<String, dynamic>>(
      '${_basePath(businessId)}/purchases/$purchaseId/payments',
      data: payload,
    );
    final data = response.data?['data'];
    if (data is! Map) {
      throw const FormatException('The payment response is invalid.');
    }
    return PurchaseRecord.fromJson(_stringMap(data));
  }

  Future<void> recordReceipt({
    required int businessId,
    required int purchaseId,
    required int locationId,
    required List<Map<String, dynamic>> items,
    String? deliveryReference,
    String? notes,
  }) async {
    final payload = <String, dynamic>{
      'location_id': locationId,
      'items': items,
    };
    if (deliveryReference?.trim().isNotEmpty == true) {
      payload['supplier_delivery_reference'] = deliveryReference!.trim();
    }
    if (notes?.trim().isNotEmpty == true) payload['notes'] = notes!.trim();

    await apiClient.dio.post<Map<String, dynamic>>(
      '${_basePath(businessId)}/purchases/$purchaseId/receipts',
      data: payload,
    );
  }

  Future<PurchaseRecord> cancelPurchase({
    required int businessId,
    required int purchaseId,
  }) async {
    final response = await apiClient.dio.patch<Map<String, dynamic>>(
      '${_basePath(businessId)}/purchases/$purchaseId/cancel',
    );
    final data = response.data?['data'];
    if (data is! Map) {
      throw const FormatException('The cancellation response is invalid.');
    }
    return PurchaseRecord.fromJson(_stringMap(data));
  }
}

List<dynamic> _list(Object? value) => value is List ? value : const [];

Map<String, dynamic> _stringMap(Map value) =>
    value.map((key, entry) => MapEntry(key.toString(), entry));

String purchasesErrorMessage(Object error) {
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
