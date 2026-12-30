import 'auth_user.dart';

class AuthSession {
  const AuthSession({
    required this.user,
    required this.accessToken,
    required this.tokenType,
    this.expiresAt,
  });

  final AuthUser user;
  final String accessToken;
  final String tokenType;
  final DateTime? expiresAt;
}
