class AuthUser {
  const AuthUser({
    required this.id,
    required this.name,
    required this.email,
    this.emailVerifiedAt,
  });

  final int id;
  final String name;
  final String email;
  final DateTime? emailVerifiedAt;

  factory AuthUser.fromJson(Map<String, dynamic> json) {
    final rawId = json['id'];
    final id = rawId is num ? rawId.toInt() : int.tryParse('$rawId');

    final name = json['name'];
    final email = json['email'];

    if (id == null ||
        name is! String ||
        email is! String ||
        name.trim().isEmpty ||
        email.trim().isEmpty) {
      throw const FormatException('Invalid user response from API.');
    }

    final verifiedAt = json['email_verified_at'];

    return AuthUser(
      id: id,
      name: name,
      email: email,
      emailVerifiedAt: verifiedAt is String
          ? DateTime.tryParse(verifiedAt)
          : null,
    );
  }
}
