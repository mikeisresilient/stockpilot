import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers/core_providers.dart';
import '../data/auth_repository.dart';
import '../domain/auth_context.dart';
import '../domain/auth_state.dart';
import '../domain/auth_user.dart';
import '../domain/business.dart';

final authControllerProvider = AsyncNotifierProvider<AuthController, AuthState>(
  AuthController.new,
);

class AuthController extends AsyncNotifier<AuthState> {
  AuthRepository get _repository => ref.read(authRepositoryProvider);

  @override
  Future<AuthState> build() async {
    final restored = await _repository.restoreSession();

    if (restored == null) {
      return const AuthState.signedOut();
    }

    return _fromContext(restored);
  }

  Future<void> login({required String email, required String password}) {
    return _perform(() async {
      final session = await _repository.login(email: email, password: password);

      final businesses = await _repository.fetchBusinesses();

      return _authenticatedState(user: session.user, businesses: businesses);
    });
  }

  Future<void> register({
    required String name,
    required String email,
    required String password,
    required String passwordConfirmation,
  }) {
    return _perform(() async {
      final session = await _repository.register(
        name: name,
        email: email,
        password: password,
        passwordConfirmation: passwordConfirmation,
      );

      final businesses = await _repository.fetchBusinesses();

      return _authenticatedState(user: session.user, businesses: businesses);
    });
  }

  Future<void> createBusiness({
    required String name,
    String? industry,
    String? email,
    String? phone,
    String currency = 'NGN',
    String timezone = 'Africa/Lagos',
  }) async {
    final current = state.asData?.value;

    if (current?.user == null) {
      throw StateError('Sign in before creating a business.');
    }

    await _perform(() async {
      final created = await _repository.createBusiness(
        name: name,
        industry: industry,
        email: email,
        phone: phone,
        currency: currency,
        timezone: timezone,
      );

      final businesses = await _repository.fetchBusinesses();

      final selected = businesses.firstWhere(
        (business) => business.id == created.id,
      );

      await _repository.tokenStorage.saveSelectedBusinessId(selected.id);

      return AuthState.authenticated(
        user: current!.user!,
        businesses: businesses,
        selectedBusiness: selected,
      );
    });
  }

  Future<void> beginBusinessSwitch() async {
    final current = state.asData?.value;

    if (current?.user == null) {
      throw StateError('Sign in before switching businesses.');
    }

    if (current!.businesses.length < 2) {
      throw StateError('There are no other business workspaces to select.');
    }

    await _repository.tokenStorage.clearSelectedBusinessId();

    state = AsyncData(
      AuthState.authenticated(
        user: current.user!,
        businesses: current.businesses,
      ),
    );
  }

  Future<void> selectBusiness(int businessId) async {
    final current = state.asData?.value;

    if (current?.user == null) {
      throw StateError('Sign in before selecting a business.');
    }

    Business selected;

    try {
      selected = current!.businesses.firstWhere(
        (business) => business.id == businessId,
      );
    } on StateError {
      throw ArgumentError.value(
        businessId,
        'businessId',
        'Business is not available to this user.',
      );
    }

    await _repository.tokenStorage.saveSelectedBusinessId(selected.id);

    state = AsyncData(
      AuthState.authenticated(
        user: current.user!,
        businesses: current.businesses,
        selectedBusiness: selected,
      ),
    );
  }

  Future<void> refreshSession() {
    return _perform(() async {
      final restored = await _repository.restoreSession();

      if (restored == null) {
        return const AuthState.signedOut();
      }

      return _fromContext(restored);
    });
  }

  Future<void> logout() async {
    state = const AsyncLoading();

    try {
      await _repository.logout();
    } finally {
      state = const AsyncData(AuthState.signedOut());
    }
  }

  Future<AuthState> _fromContext(AuthContext context) {
    return _authenticatedState(
      user: context.user,
      businesses: context.businesses,
    );
  }

  Future<AuthState> _authenticatedState({
    required AuthUser user,
    required List<Business> businesses,
  }) async {
    final storage = _repository.tokenStorage;
    final savedId = await storage.readSelectedBusinessId();

    Business? selected;

    if (savedId != null) {
      for (final business in businesses) {
        if (business.id == savedId) {
          selected = business;
          break;
        }
      }
    }

    if (selected == null && businesses.length == 1) {
      selected = businesses.single;
    }

    if (selected != null) {
      await storage.saveSelectedBusinessId(selected.id);
    } else {
      await storage.clearSelectedBusinessId();
    }

    return AuthState.authenticated(
      user: user,
      businesses: businesses,
      selectedBusiness: selected,
    );
  }

  Future<void> _perform(Future<AuthState> Function() operation) async {
    final previousState = state.asData?.value ?? const AuthState.signedOut();

    try {
      state = AsyncData(await operation());
    } catch (error, stackTrace) {
      state = AsyncData(previousState);
      Error.throwWithStackTrace(error, stackTrace);
    }
  }
}
