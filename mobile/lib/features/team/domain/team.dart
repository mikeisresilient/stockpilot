class TeamMember {
  const TeamMember({
    required this.userId,
    required this.name,
    required this.email,
    required this.status,
    required this.roleId,
    required this.roleName,
    required this.roleSlug,
    this.joinedAt,
  });

  final int userId;
  final String name;
  final String email;
  final String status;
  final int roleId;
  final String roleName;
  final String roleSlug;
  final DateTime? joinedAt;

  factory TeamMember.fromJson(Map<String, dynamic> json) {
    final userId = _teamInt(json['user_id']);
    final roleId = _teamInt(json['role_id']);
    final name = json['name'];
    final email = json['email'];
    final status = json['status'];
    final roleName = json['role_name'];
    final roleSlug = json['role_slug'];

    if (userId == null ||
        roleId == null ||
        name is! String ||
        email is! String ||
        status is! String ||
        roleName is! String ||
        roleSlug is! String) {
      throw const FormatException('Invalid team member response.');
    }

    return TeamMember(
      userId: userId,
      name: name,
      email: email,
      status: status,
      roleId: roleId,
      roleName: roleName,
      roleSlug: roleSlug,
      joinedAt: json['joined_at'] is String
          ? DateTime.tryParse(json['joined_at'] as String)
          : null,
    );
  }
}

class TeamInvitation {
  const TeamInvitation({
    required this.id,
    required this.email,
    required this.status,
    required this.roleId,
    required this.roleName,
    required this.expiresAt,
    this.createdAt,
    this.inviterName,
  });

  final int id;
  final String email;
  final String status;
  final int roleId;
  final String roleName;
  final DateTime expiresAt;
  final DateTime? createdAt;
  final String? inviterName;

  factory TeamInvitation.fromJson(Map<String, dynamic> json) {
    final id = _teamInt(json['id']);
    final email = json['email'];
    final status = json['status'];
    final role = _teamMap(json['role']);
    final roleId = _teamInt(role?['id'] ?? json['role_id']);
    final roleName = role?['name'] ?? json['role_name'];
    final expiresAt = json['expires_at'];

    if (id == null ||
        roleId == null ||
        email is! String ||
        status is! String ||
        roleName is! String ||
        expiresAt is! String ||
        DateTime.tryParse(expiresAt) == null) {
      throw const FormatException('Invalid team invitation response.');
    }

    final inviter = _teamMap(json['inviter']);
    final inviterName = inviter?['name'];

    return TeamInvitation(
      id: id,
      email: email,
      status: status,
      roleId: roleId,
      roleName: roleName,
      expiresAt: DateTime.parse(expiresAt),
      createdAt: json['created_at'] is String
          ? DateTime.tryParse(json['created_at'] as String)
          : null,
      inviterName: inviterName is String ? inviterName : null,
    );
  }
}

class TeamPermission {
  const TeamPermission({
    required this.id,
    required this.code,
    required this.name,
    required this.module,
    this.description,
  });

  final int id;
  final String code;
  final String name;
  final String module;
  final String? description;

  factory TeamPermission.fromJson(Map<String, dynamic> json) {
    final id = _teamInt(json['id']);
    final code = json['code'];
    final name = json['name'];
    final module = json['module'];

    if (id == null || code is! String || name is! String || module is! String) {
      throw const FormatException('Invalid permission response.');
    }

    return TeamPermission(
      id: id,
      code: code,
      name: name,
      module: module,
      description: json['description'] is String
          ? json['description'] as String
          : null,
    );
  }
}

class TeamRole {
  const TeamRole({
    required this.id,
    required this.name,
    required this.slug,
    required this.isSystem,
    required this.isDefault,
    required this.permissions,
    this.description,
  });

  final int id;
  final String name;
  final String slug;
  final bool isSystem;
  final bool isDefault;
  final List<TeamPermission> permissions;
  final String? description;

  bool get isEditable => !isSystem && !isDefault;

  factory TeamRole.fromJson(Map<String, dynamic> json) {
    final id = _teamInt(json['id']);
    final name = json['name'];
    final slug = json['slug'];
    final rawPermissions = json['permissions'];

    if (id == null ||
        name is! String ||
        slug is! String ||
        (rawPermissions != null && rawPermissions is! List)) {
      throw const FormatException('Invalid business role response.');
    }

    final permissions = (rawPermissions as List<dynamic>? ?? const [])
        .map((value) => TeamPermission.fromJson(_teamMap(value)!))
        .toList(growable: false);

    return TeamRole(
      id: id,
      name: name,
      slug: slug,
      isSystem: json['is_system'] == true,
      isDefault: json['is_default'] == true,
      description: json['description'] is String
          ? json['description'] as String
          : null,
      permissions: List.unmodifiable(permissions),
    );
  }
}

class TeamPage<T> {
  const TeamPage({
    required this.items,
    required this.currentPage,
    required this.lastPage,
    required this.total,
  });

  final List<T> items;
  final int currentPage;
  final int lastPage;
  final int total;

  factory TeamPage.fromJson(
    Map<String, dynamic> json,
    T Function(Map<String, dynamic>) parse,
  ) {
    final rawData = json['data'];
    final meta = _teamMap(json['meta']) ?? const <String, dynamic>{};

    if (rawData is! List) {
      throw const FormatException('Invalid paginated team response.');
    }

    return TeamPage<T>(
      items: rawData
          .map((value) => parse(_teamMap(value)!))
          .toList(growable: false),
      currentPage: _teamInt(meta['current_page']) ?? 1,
      lastPage: _teamInt(meta['last_page']) ?? 1,
      total: _teamInt(meta['total']) ?? rawData.length,
    );
  }
}

int? _teamInt(Object? value) {
  if (value is int) return value;
  if (value is num) return value.toInt();
  if (value is String) return int.tryParse(value);
  return null;
}

Map<String, dynamic>? _teamMap(Object? value) {
  if (value is Map<String, dynamic>) return value;
  if (value is Map) {
    return value.map((key, item) => MapEntry(key.toString(), item));
  }
  return null;
}
