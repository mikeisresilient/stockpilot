class BusinessRole {
  const BusinessRole({
    required this.id,
    required this.name,
    required this.slug,
  });

  final int id;
  final String name;
  final String slug;

  factory BusinessRole.fromJson(Map<String, dynamic> json) {
    final rawId = json['id'];
    final id = rawId is num ? rawId.toInt() : int.tryParse('$rawId');

    if (id == null || json['name'] is! String || json['slug'] is! String) {
      throw const FormatException('Invalid business role in API response.');
    }

    return BusinessRole(
      id: id,
      name: json['name'] as String,
      slug: json['slug'] as String,
    );
  }
}

class BusinessMembership {
  const BusinessMembership({
    required this.status,
    required this.role,
    this.joinedAt,
  });

  final String status;
  final DateTime? joinedAt;
  final BusinessRole role;

  factory BusinessMembership.fromJson(Map<String, dynamic> json) {
    final status = json['status'];
    final roleJson = _asMap(json['role'], 'membership.role');
    final joinedAt = json['joined_at'];

    if (status is! String) {
      throw const FormatException('Invalid business membership status.');
    }

    return BusinessMembership(
      status: status,
      joinedAt: joinedAt is String ? DateTime.tryParse(joinedAt) : null,
      role: BusinessRole.fromJson(roleJson),
    );
  }
}

class Business {
  const Business({
    required this.id,
    required this.name,
    required this.slug,
    required this.status,
    required this.membership,
    required this.permissions,
    this.industry,
    this.email,
    this.phone,
    this.currency,
    this.timezone,
  });

  final int id;
  final String name;
  final String slug;
  final String status;
  final String? industry;
  final String? email;
  final String? phone;
  final String? currency;
  final String? timezone;
  final BusinessMembership membership;
  final List<String> permissions;

  bool hasPermission(String code) => permissions.contains(code);

  factory Business.fromJson(Map<String, dynamic> json) {
    final rawId = json['id'];
    final id = rawId is num ? rawId.toInt() : int.tryParse('$rawId');

    final name = json['name'];
    final slug = json['slug'];
    final status = json['status'];

    if (id == null || name is! String || slug is! String || status is! String) {
      throw const FormatException('Invalid business response from API.');
    }

    final membershipJson = _asMap(json['membership'], 'membership');
    final rawPermissions = json['permissions'];

    if (rawPermissions != null && rawPermissions is! List) {
      throw const FormatException('Invalid business permissions response.');
    }

    final permissions = (rawPermissions as List<dynamic>? ?? const [])
        .whereType<String>()
        .toSet()
        .toList(growable: false);

    return Business(
      id: id,
      name: name,
      slug: slug,
      status: status,
      industry: _optionalString(json['industry']),
      email: _optionalString(json['email']),
      phone: _optionalString(json['phone']),
      currency: _optionalString(json['currency']),
      timezone: _optionalString(json['timezone']),
      membership: BusinessMembership.fromJson(membershipJson),
      permissions: List.unmodifiable(permissions),
    );
  }
}

Map<String, dynamic> _asMap(Object? value, String field) {
  if (value is Map<String, dynamic>) {
    return value;
  }

  if (value is Map) {
    return value.map((key, value) => MapEntry(key.toString(), value));
  }

  throw FormatException('Invalid $field object in API response.');
}

String? _optionalString(Object? value) {
  if (value == null) {
    return null;
  }

  return value is String ? value : null;
}
