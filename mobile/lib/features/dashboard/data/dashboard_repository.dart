import 'package:dio/dio.dart';

import '../../../core/network/api_client.dart';
import '../domain/dashboard_summary.dart';

class DashboardRepository {
  DashboardRepository({required this.apiClient});

  final ApiClient apiClient;

  Future<DashboardSummary> fetchSummary(int businessId) async {
    if (businessId <= 0) {
      throw ArgumentError.value(
        businessId,
        'businessId',
        'Business ID must be positive.',
      );
    }

    final response = await apiClient.dio.get<Map<String, dynamic>>(
      '/businesses/$businessId/dashboard',
    );

    final data = response.data;

    if (data == null) {
      throw const FormatException(
        'The dashboard server returned an empty response.',
      );
    }

    return DashboardSummary.fromJson(data);
  }
}

String dashboardErrorMessage(Object error) {
  if (error is DioException) {
    final responseData = error.response?.data;

    if (responseData is Map) {
      final message = responseData['message'];

      if (message is String && message.trim().isNotEmpty) {
        return message;
      }
    }

    if (error.type == DioExceptionType.connectionTimeout ||
        error.type == DioExceptionType.receiveTimeout ||
        error.type == DioExceptionType.connectionError) {
      return 'Unable to reach StockPilot. Check your connection and try again.';
    }
  }

  if (error is FormatException) {
    return 'The dashboard response could not be understood.';
  }

  return 'We could not load your dashboard. Please try again.';
}
