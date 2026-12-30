import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';

import 'package:mobile/features/auth/application/auth_controller.dart';
import 'package:mobile/features/auth/domain/auth_state.dart';
import 'package:mobile/features/auth/domain/auth_user.dart';
import 'package:mobile/features/auth/domain/business.dart';
import 'package:mobile/features/settings/presentation/settings_screen.dart';

void main() {
  testWidgets('shows account details and active workspace information', (
    tester,
  ) async {
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          authControllerProvider.overrideWith(
            () => _FakeAuthController(_authState()),
          ),
        ],
        child: const MaterialApp(home: SettingsScreen()),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Settings & account'), findsOneWidget);
    expect(find.text('Michael Ege'), findsOneWidget);
    expect(find.text('michael@example.com'), findsOneWidget);
    expect(find.text('Email verified'), findsOneWidget);
    expect(find.text('StockPilot Demo Store'), findsOneWidget);
    expect(find.text('Owner'), findsOneWidget);
    expect(find.text('Africa/Lagos'), findsOneWidget);
    expect(find.text('Switch workspace'), findsNothing);
    await tester.scrollUntilVisible(
      find.text('Sign out'),
      300,
      scrollable: find.byType(Scrollable).first,
    );
    expect(find.text('Sign out'), findsOneWidget);
  });

  testWidgets('shows switch workspace when multiple businesses exist', (
    tester,
  ) async {
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          authControllerProvider.overrideWith(
            () => _FakeAuthController(_authState(multipleBusinesses: true)),
          ),
        ],
        child: const MaterialApp(home: SettingsScreen()),
      ),
    );
    await tester.pumpAndSettle();

    await tester.scrollUntilVisible(
      find.text('Switch workspace'),
      300,
      scrollable: find.byType(Scrollable).first,
    );
    expect(find.text('Switch workspace'), findsOneWidget);
  });

  testWidgets('shows an unverified email state', (tester) async {
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          authControllerProvider.overrideWith(
            () => _FakeAuthController(_authState(verified: false)),
          ),
        ],
        child: const MaterialApp(home: SettingsScreen()),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Email not verified'), findsOneWidget);
  });
}

class _FakeAuthController extends AuthController {
  _FakeAuthController(this._value);

  final AuthState _value;

  @override
  Future<AuthState> build() async => _value;
}

AuthState _authState({bool verified = true, bool multipleBusinesses = false}) {
  final user = AuthUser(
    id: 7,
    name: 'Michael Ege',
    email: 'michael@example.com',
    emailVerifiedAt: verified ? DateTime(2026, 12, 20) : null,
  );

  final first = Business(
    id: 12,
    name: 'StockPilot Demo Store',
    slug: 'stockpilot-demo-store',
    status: 'active',
    industry: 'Retail',
    email: 'store@example.com',
    phone: '+2348000000000',
    currency: 'NGN',
    timezone: 'Africa/Lagos',
    membership: BusinessMembership(
      status: 'active',
      role: const BusinessRole(id: 1, name: 'Owner', slug: 'owner'),
      joinedAt: DateTime(2026, 12, 1),
    ),
    permissions: const [],
  );

  final businesses = <Business>[
    first,
    if (multipleBusinesses)
      Business(
        id: 13,
        name: 'Second Store',
        slug: 'second-store',
        status: 'active',
        membership: BusinessMembership(
          status: 'active',
          role: const BusinessRole(id: 2, name: 'Manager', slug: 'manager'),
        ),
        permissions: const [],
      ),
  ];

  return AuthState.authenticated(
    user: user,
    businesses: businesses,
    selectedBusiness: first,
  );
}
