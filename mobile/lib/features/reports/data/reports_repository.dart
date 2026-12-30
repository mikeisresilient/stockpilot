import 'dart:typed_data';

import 'package:dio/dio.dart';

import '../../../core/network/api_client.dart';
import '../domain/reports_summary.dart';

class ReportsRepository {
  ReportsRepository({required this.apiClient});

  final ApiClient apiClient;

  Future<ReportsSummary> fetchReports({
    required int businessId,
    required String from,
    required String to,
  }) async {
    if (businessId <= 0) {
      throw ArgumentError.value(
        businessId,
        'businessId',
        'Business ID must be positive.',
      );
    }

    final response = await apiClient.dio.get<Map<String, dynamic>>(
      '/businesses/$businessId/reports',
      queryParameters: {'from': from, 'to': to},
    );

    final data = response.data;
    if (data == null) {
      throw const FormatException(
        'The reports server returned an empty response.',
      );
    }

    return ReportsSummary.fromJson(data);
  }

  Future<Uint8List> exportCsv({
    required int businessId,
    required String from,
    required String to,
  }) async {
    if (businessId <= 0) {
      throw ArgumentError.value(
        businessId,
        'businessId',
        'Business ID must be positive.',
      );
    }

    final response = await apiClient.dio.get<List<int>>(
      '/businesses/$businessId/reports/export',
      queryParameters: {'from': from, 'to': to},
      options: Options(
        responseType: ResponseType.bytes,
        headers: {Headers.acceptHeader: 'text/csv'},
      ),
    );

    final data = response.data;
    if (data == null || data.isEmpty) {
      throw const FormatException(
        'The reports server returned an empty CSV export.',
      );
    }

    return Uint8List.fromList(data);
  }
}

String reportsErrorMessage(Object error) {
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

    if (error.response?.statusCode == 403) {
      return 'Your role does not have permission to view these reports.';
    }
  }

  if (error is FormatException) {
    return 'The reports response could not be understood.';
  }

  return 'We could not load your reports. Please try again.';
}
