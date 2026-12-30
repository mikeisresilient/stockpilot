import 'auth_user.dart';
import 'business.dart';

class AuthContext {
  AuthContext({required this.user, required List<Business> businesses})
    : businesses = List.unmodifiable(businesses);

  final AuthUser user;
  final List<Business> businesses;
}
