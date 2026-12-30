import 'package:dio/dio.dart';

import '../../../core/network/api_client.dart';
import '../domain/sale.dart';
import '../domain/sales_catalog.dart';

class SalesRepository {
  SalesRepository({required this.apiClient});

  final ApiClient apiClient;

  String _basePath(int businessId) {
    if (businessId <= 0) {
      throw ArgumentError.value(businessId, 'businessId');
    }

    return '/businesses/$businessId';
  }

  Future<SalesPage> fetchSales(SalesQuery query) async {
    final parameters = <String, dynamic>{'per_page': 20, 'page': query.page};

    if (query.search?.trim().isNotEmpty == true) {
      parameters['search'] = query.search!.trim();
    }

    if (query.status != null) {
      parameters['status'] = query.status;
    }

    if (query.paymentStatus != null) {
      parameters['payment_status'] = query.paymentStatus;
    }

    final response = await apiClient.dio.get<Map<String, dynamic>>(
      '${_basePath(query.businessId)}/sales',
      queryParameters: parameters,
    );

    final body = response.data;

    if (body == null) {
      throw const FormatException('Empty sales response.');
    }

    return SalesPage.fromJson(body);
  }

  Future<SalesCheckoutCatalog> fetchCheckoutCatalog(int businessId) async {
    final base = _basePath(businessId);

    final results = await Future.wait([
      apiClient.dio.get<Map<String, dynamic>>(
        '$base/products',
        queryParameters: const {'status': 'active', 'per_page': 100},
      ),
      apiClient.dio.get<Map<String, dynamic>>(
        '$base/inventory/locations',
        queryParameters: const {'per_page': 100},
      ),
    ]);

    final productData = results[0].data;
    final locationData = results[1].data;

    if (productData == null || locationData == null) {
      throw const FormatException('Checkout catalogue is incomplete.');
    }

    Map<String, dynamic>? customerData;
    try {
      final customerResponse = await apiClient.dio.get<Map<String, dynamic>>(
        '$base/customers',
        queryParameters: const {'status': 'active', 'per_page': 100},
      );
      customerData = customerResponse.data;
    } on DioException catch (error) {
      if (error.response?.statusCode != 403) rethrow;
    }

    return SalesCheckoutCatalog.fromResponses(
      products: _list(productData['data']),
      locations: _list(locationData['data']),
      customers: _list(customerData?['data']),
    );
  }

  Future<SaleRecord> createSale({
    required int businessId,
    required int locationId,
    required List<Map<String, dynamic>> items,
    String? customerId,
    String? customerName,
    String? customerPhone,
    String? customerEmail,
    String? discountAmount,
    String? notes,
    List<Map<String, dynamic>> payments = const [],
  }) async {
    final payload = <String, dynamic>{
      'location_id': locationId,
      'items': items,
      'payments': payments,
    };

    if (customerId != null) {
      payload['customer_id'] = int.parse(customerId);
    } else {
      if (customerName?.trim().isNotEmpty == true) {
        payload['customer_name'] = customerName!.trim();
      }
      if (customerPhone?.trim().isNotEmpty == true) {
        payload['customer_phone'] = customerPhone!.trim();
      }
      if (customerEmail?.trim().isNotEmpty == true) {
        payload['customer_email'] = customerEmail!.trim();
      }
    }

    if (discountAmount != null && discountAmount != '0.00') {
      payload['discount_amount'] = discountAmount;
    }

    if (notes?.trim().isNotEmpty == true) {
      payload['notes'] = notes!.trim();
    }

    final response = await apiClient.dio.post<Map<String, dynamic>>(
      '${_basePath(businessId)}/sales',
      data: payload,
    );

    final sale = response.data?['data'];

    if (sale is! Map) {
      throw const FormatException('The sale response is invalid.');
    }

    return SaleRecord.fromJson(_toStringMap(sale));
  }

  Future<SaleRecord> fetchSale({
    required int businessId,
    required int saleId,
  }) async {
    final response = await apiClient.dio.get<Map<String, dynamic>>(
      '${_basePath(businessId)}/sales/$saleId',
    );

    final sale = response.data?['data'];

    if (sale is! Map) {
      throw const FormatException('Sale details could not be loaded.');
    }

    return SaleRecord.fromJson(_toStringMap(sale));
  }

  Future<SaleRecord> recordPayment({
    required int businessId,
    required int saleId,
    required String method,
    required String amount,
    String? tenderedAmount,
    String? reference,
    String? notes,
  }) async {
    final payload = <String, dynamic>{'method': method, 'amount': amount};

    if (tenderedAmount != null) {
      payload['tendered_amount'] = tenderedAmount;
    }

    if (reference?.trim().isNotEmpty == true) {
      payload['reference'] = reference!.trim();
    }

    if (notes?.trim().isNotEmpty == true) {
      payload['notes'] = notes!.trim();
    }

    final response = await apiClient.dio.post<Map<String, dynamic>>(
      '${_basePath(businessId)}/sales/$saleId/payments',
      data: payload,
    );

    final sale = response.data?['data'];

    if (sale is! Map) {
      throw const FormatException('The payment response is invalid.');
    }

    return SaleRecord.fromJson(_toStringMap(sale));
  }
}

List<dynamic> _list(Object? value) {
  return value is List ? value : const [];
}

Map<String, dynamic> _toStringMap(Map value) {
  return value.map((key, value) => MapEntry(key.toString(), value));
}

String salesErrorMessage(Object error) {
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

      if (message is String && message.isNotEmpty) {
        return message;
      }
    }

    if (error.type == DioExceptionType.connectionTimeout ||
        error.type == DioExceptionType.receiveTimeout ||
        error.type == DioExceptionType.connectionError) {
      return 'Could not connect to StockPilot. Check your connection.';
    }
  }

  if (error is FormatException) {
    return error.message;
  }

  return 'Something went wrong. Please try again.';
}
