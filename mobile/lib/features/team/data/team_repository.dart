import 'package:dio/dio.dart';

import '../../../core/network/api_client.dart';
import '../domain/team.dart';

class TeamRepository {
  TeamRepository({required this.apiClient});

  final ApiClient apiClient;

  String _businessPath(int businessId) {
    if (businessId <= 0) {
      throw ArgumentError.value(businessId, 'businessId');
    }
    return '/businesses/$businessId';
  }

  Future<TeamPage<TeamMember>> fetchMembers({
    required int businessId,
    int page = 1,
  }) async {
    final response = await apiClient.dio.get<Map<String, dynamic>>(
      '${_businessPath(businessId)}/members',
      queryParameters: {'page': page, 'per_page': 50},
    );
    return TeamPage<TeamMember>.fromJson(
      _body(response.data),
      TeamMember.fromJson,
    );
  }

  Future<TeamPage<TeamInvitation>> fetchInvitations({
    required int businessId,
    int page = 1,
    String? status,
  }) async {
    final response = await apiClient.dio.get<Map<String, dynamic>>(
      '${_businessPath(businessId)}/invitations',
      queryParameters: {'page': page, 'per_page': 50, 'status': ?status},
    );
    return TeamPage<TeamInvitation>.fromJson(
      _body(response.data),
      TeamInvitation.fromJson,
    );
  }

  Future<List<TeamRole>> fetchRoles({required int businessId}) async {
    final response = await apiClient.dio.get<Map<String, dynamic>>(
      '${_businessPath(businessId)}/roles',
    );
    return _list(response.data, TeamRole.fromJson);
  }

  Future<List<TeamPermission>> fetchPermissions({
    required int businessId,
  }) async {
    final response = await apiClient.dio.get<Map<String, dynamic>>(
      '${_businessPath(businessId)}/permissions',
    );
    return _list(response.data, TeamPermission.fromJson);
  }

  Future<void> invite({
    required int businessId,
    required String email,
    required int roleId,
  }) async {
    await apiClient.dio.post<void>(
      '${_businessPath(businessId)}/invitations',
      data: {'email': email.trim(), 'role_id': roleId},
    );
  }

  Future<void> revokeInvitation({
    required int businessId,
    required int invitationId,
  }) async {
    await apiClient.dio.delete<void>(
      '${_businessPath(businessId)}/invitations/$invitationId',
    );
  }

  Future<void> changeMemberRole({
    required int businessId,
    required int userId,
    required int roleId,
  }) async {
    await apiClient.dio.patch<void>(
      '${_businessPath(businessId)}/members/$userId/role',
      data: {'role_id': roleId},
    );
  }

  Future<void> changeMemberStatus({
    required int businessId,
    required int userId,
    required String status,
  }) async {
    await apiClient.dio.patch<void>(
      '${_businessPath(businessId)}/members/$userId/status',
      data: {'status': status},
    );
  }

  Future<void> removeMember({
    required int businessId,
    required int userId,
  }) async {
    await apiClient.dio.delete<void>(
      '${_businessPath(businessId)}/members/$userId',
    );
  }

  Future<TeamRole> createRole({
    required int businessId,
    required String name,
    String? description,
  }) async {
    final response = await apiClient.dio.post<Map<String, dynamic>>(
      '${_businessPath(businessId)}/roles',
      data: {
        'name': name.trim(),
        if (description != null && description.trim().isNotEmpty)
          'description': description.trim(),
      },
    );
    return TeamRole.fromJson(_data(response.data));
  }

  Future<TeamRole> updateRole({
    required int businessId,
    required int roleId,
    required String name,
    String? description,
  }) async {
    final response = await apiClient.dio.patch<Map<String, dynamic>>(
      '${_businessPath(businessId)}/roles/$roleId',
      data: {'name': name.trim(), 'description': description},
    );
    return TeamRole.fromJson(_data(response.data));
  }

  Future<TeamRole> assignPermissions({
    required int businessId,
    required int roleId,
    required List<String> permissions,
  }) async {
    final response = await apiClient.dio.put<Map<String, dynamic>>(
      '${_businessPath(businessId)}/roles/$roleId/permissions',
      data: {'permissions': permissions},
    );
    return TeamRole.fromJson(_data(response.data));
  }

  Future<void> deleteRole({
    required int businessId,
    required int roleId,
  }) async {
    await apiClient.dio.delete<void>(
      '${_businessPath(businessId)}/roles/$roleId',
    );
  }

  List<T> _list<T>(
    Map<String, dynamic>? body,
    T Function(Map<String, dynamic>) parse,
  ) {
    final data = body?['data'];
    if (data is! List) {
      throw const FormatException('Invalid team list response.');
    }
    return data
        .map((value) => parse(_asMap(value, 'team item')))
        .toList(growable: false);
  }

  Map<String, dynamic> _body(Map<String, dynamic>? value) {
    if (value == null) throw const FormatException('Empty team response.');
    return value;
  }

  Map<String, dynamic> _data(Map<String, dynamic>? body) {
    final data = body?['data'];
    if (data is Map<String, dynamic>) return data;
    if (data is Map) {
      return data.map((key, value) => MapEntry(key.toString(), value));
    }
    throw const FormatException('Invalid team mutation response.');
  }

  Map<String, dynamic> _asMap(Object? value, String field) {
    if (value is Map<String, dynamic>) return value;
    if (value is Map) {
      return value.map((key, item) => MapEntry(key.toString(), item));
    }
    throw FormatException('Invalid $field response.');
  }
}

String teamErrorMessage(Object error) {
  if (error is DioException) {
    final data = error.response?.data;
    if (data is Map) {
      final errors = data['errors'];
      if (errors is Map && errors.isNotEmpty) {
        final first = errors.values.first;
        if (first is List && first.isNotEmpty) return first.first.toString();
      }
      final message = data['message'];
      if (message is String && message.trim().isNotEmpty) return message;
    }
    if (error.response?.statusCode == 403) {
      return 'Your role does not allow this team management action.';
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
