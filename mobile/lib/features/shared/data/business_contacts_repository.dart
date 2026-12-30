import 'package:dio/dio.dart';

import '../../../core/network/api_client.dart';
import '../domain/business_contact.dart';

class BusinessContactsRepository {
  BusinessContactsRepository({required this.apiClient});

  final ApiClient apiClient;

  String _basePath(int businessId, BusinessContactType type) {
    if (businessId <= 0) throw ArgumentError.value(businessId, 'businessId');
    return '/businesses/$businessId/${type.endpoint}';
  }

  Future<BusinessContactsPage> fetchPage(BusinessContactsQuery query) async {
    final parameters = <String, dynamic>{'per_page': 20, 'page': query.page};
    if (query.search.trim().isNotEmpty) {
      parameters['search'] = query.search.trim();
    }
    if (query.status != null) parameters['status'] = query.status;
    final response = await apiClient.dio.get<Map<String, dynamic>>(
      _basePath(query.businessId, query.type),
      queryParameters: parameters,
    );
    final body = response.data;
    if (body == null) throw const FormatException('Empty contacts response.');
    return BusinessContactsPage.fromJson(body);
  }

  Future<BusinessContact> create({
    required int businessId,
    required BusinessContactType type,
    required Map<String, dynamic> payload,
  }) => _mutation(
    () => apiClient.dio.post<Map<String, dynamic>>(
      _basePath(businessId, type),
      data: payload,
    ),
  );

  Future<BusinessContact> update({
    required int businessId,
    required BusinessContactType type,
    required int contactId,
    required Map<String, dynamic> payload,
  }) => _mutation(
    () => apiClient.dio.patch<Map<String, dynamic>>(
      '${_basePath(businessId, type)}/$contactId',
      data: payload,
    ),
  );

  Future<BusinessContact> updateStatus({
    required int businessId,
    required BusinessContactType type,
    required int contactId,
    required String status,
  }) => _mutation(
    () => apiClient.dio.patch<Map<String, dynamic>>(
      '${_basePath(businessId, type)}/$contactId/status',
      data: {'status': status},
    ),
  );

  Future<void> archive({
    required int businessId,
    required BusinessContactType type,
    required int contactId,
  }) async {
    await apiClient.dio.delete<void>(
      '${_basePath(businessId, type)}/$contactId',
    );
  }

  Future<BusinessContact> _mutation(
    Future<Response<Map<String, dynamic>>> Function() request,
  ) async {
    final response = await request();
    final value = response.data?['data'];
    if (value is! Map) {
      throw const FormatException('Invalid contact mutation response.');
    }
    return BusinessContact.fromJson(
      value.map((key, item) => MapEntry(key.toString(), item)),
    );
  }
}

String businessContactsErrorMessage(Object error) {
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
