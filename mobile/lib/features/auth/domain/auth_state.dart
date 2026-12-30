import 'auth_user.dart';
import 'business.dart';

class AuthState {
  const AuthState._({
    this.user,
    this.businesses = const [],
    this.selectedBusiness,
  });

  const AuthState.signedOut() : this._();

  AuthState.authenticated({
    required this.user,
    required List<Business> businesses,
    this.selectedBusiness,
  }) : businesses = List.unmodifiable(businesses);

  final AuthUser? user;
  final List<Business> businesses;
  final Business? selectedBusiness;

  bool get isAuthenticated => user != null;

  bool get needsBusinessSetup => isAuthenticated && businesses.isEmpty;

  bool get needsBusinessSelection =>
      isAuthenticated && businesses.length > 1 && selectedBusiness == null;
}
