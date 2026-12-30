import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:mobile/app/app.dart';
import 'package:mobile/app/routing/app_router.dart';
import 'package:mobile/features/auth/application/auth_controller.dart';
import 'package:mobile/features/auth/domain/auth_state.dart';
import 'package:mobile/features/auth/domain/auth_user.dart';
import 'package:mobile/features/auth/domain/business.dart';
import 'package:mobile/features/shared/application/business_contacts_providers.dart';
import 'package:mobile/features/shared/domain/business_contact.dart';
import 'package:mobile/features/inventory/application/inventory_providers.dart';
import 'package:mobile/features/inventory/domain/inventory.dart';

const _testUser = AuthUser(
  id: 1,
  name: 'Test Owner',
  email: 'owner@example.com',
);

Business _business(int id, String name) {
  const role = BusinessRole(id: 1, name: 'Owner', slug: 'owner');

  return Business(
    id: id,
    name: name,
    slug: name.toLowerCase().replaceAll(' ', '-'),
    status: 'active',
    currency: 'NGN',
    timezone: 'Africa/Lagos',
    membership: const BusinessMembership(status: 'active', role: role),
    permissions: const [
      'products.view',
      'inventory.view',
      'customers.view',
      'customers.create',
      'customers.update',
      'customers.archive',
      'suppliers.view',
      'suppliers.create',
      'suppliers.update',
      'suppliers.archive',
    ],
  );
}

class _AuthenticatedController extends AuthController {
  @override
  Future<AuthState> build() async {
    final business = _business(1, 'Main Store');

    return AuthState.authenticated(
      user: _testUser,
      businesses: [business],
      selectedBusiness: business,
    );
  }
}

class _SignedOutController extends AuthController {
  @override
  Future<AuthState> build() async => const AuthState.signedOut();
}

class _NewUserController extends AuthController {
  @override
  Future<AuthState> build() async {
    return AuthState.authenticated(user: _testUser, businesses: const []);
  }
}

class _MultiBusinessController extends AuthController {
  @override
  Future<AuthState> build() async {
    return AuthState.authenticated(
      user: _testUser,
      businesses: [_business(1, 'Main Store'), _business(2, 'Second Store')],
    );
  }
}

ProviderContainer _containerFor(AuthController Function() createController) {
  return ProviderContainer(
    overrides: [
      authControllerProvider.overrideWith(createController),
      businessContactsPageProvider.overrideWith(
        (ref, query) async => const BusinessContactsPage(
          items: <BusinessContact>[],
          total: 0,
          currentPage: 1,
          lastPage: 1,
        ),
      ),
      inventoryLocationsProvider.overrideWith(
        (ref, businessId) async => const <InventoryLocation>[],
      ),
      inventoryBalancesProvider.overrideWith(
        (ref, query) async => const InventoryBalancesPage(
          items: [],
          total: 0,
          currentPage: 1,
          lastPage: 1,
        ),
      ),
      inventoryMovementsProvider.overrideWith(
        (ref, query) async => const InventoryMovementsPage(
          items: [],
          total: 0,
          currentPage: 1,
          lastPage: 1,
        ),
      ),
    ],
  );
}

Future<void> _pumpApp(WidgetTester tester, ProviderContainer container) async {
  await container.read(authControllerProvider.future);

  await tester.pumpWidget(
    UncontrolledProviderScope(
      container: container,
      child: const StockPilotApp(),
    ),
  );

  await tester.pumpAndSettle();
}

class _MultiBusinessSelectedController extends AuthController {
  @override
  Future<AuthState> build() async {
    final first = _business(1, 'Main Store');
    final second = _business(2, 'Second Store');

    return AuthState.authenticated(
      user: _testUser,
      businesses: [first, second],
      selectedBusiness: first,
    );
  }

  @override
  @override
  Future<void> beginBusinessSwitch() async {
    final current = state.asData!.value;

    state = AsyncData(
      AuthState.authenticated(
        user: current.user!,
        businesses: current.businesses,
      ),
    );
  }

  @override
  Future<void> selectBusiness(int businessId) async {
    final current = state.asData!.value;
    final selected = current.businesses.firstWhere(
      (business) => business.id == businessId,
    );

    state = AsyncData(
      AuthState.authenticated(
        user: current.user!,
        businesses: current.businesses,
        selectedBusiness: selected,
      ),
    );
  }

  @override
  Future<void> logout() async {
    state = const AsyncData(AuthState.signedOut());
  }
}

void main() {
  testWidgets('desktop shell keeps navigation visible across modules', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(1280, 900);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    final container = _containerFor(_AuthenticatedController.new);
    addTearDown(container.dispose);

    await _pumpApp(tester, container);

    expect(find.text('Business overview'), findsOneWidget);
    expect(find.text('StockPilot'), findsOneWidget);
    expect(find.text('Overview'), findsOneWidget);

    await tester.tap(find.text('Inventory').first);
    await tester.pumpAndSettle();

    expect(
      find.text('Track stock, locations and every inventory movement.'),
      findsOneWidget,
    );
    expect(find.text('StockPilot'), findsOneWidget);
    expect(find.text('Inventory'), findsNWidgets(2));
  });

  testWidgets('mobile More menu opens secondary workspace modules', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    final container = _containerFor(_AuthenticatedController.new);
    addTearDown(container.dispose);

    await _pumpApp(tester, container);

    expect(find.text('Business overview'), findsOneWidget);
    expect(
      find.byKey(const ValueKey('stockpilot-mobile-brand-header')),
      findsOneWidget,
    );
    expect(
      find.byKey(const ValueKey('stockpilot-mobile-navigation')),
      findsOneWidget,
    );
    expect(find.text('More'), findsOneWidget);

    await tester.tap(find.text('More'));
    await tester.pumpAndSettle();

    expect(find.text('More workspace tools'), findsOneWidget);
    expect(find.text('Suppliers'), findsOneWidget);

    await tester.tap(find.text('Suppliers').last);
    await tester.pumpAndSettle();

    expect(
      find.text(
        'Manage supplier records, contacts and purchasing relationships.',
      ),
      findsOneWidget,
    );
    expect(
      find.byKey(const ValueKey('stockpilot-mobile-navigation')),
      findsOneWidget,
    );
  });

  testWidgets('signed-out users are redirected to login', (tester) async {
    final container = _containerFor(_SignedOutController.new);
    addTearDown(container.dispose);

    await _pumpApp(tester, container);

    expect(find.text('Welcome back'), findsOneWidget);

    container.read(appRouterProvider).go('/dashboard');
    await tester.pumpAndSettle();

    expect(find.text('Welcome back'), findsOneWidget);
    expect(find.text('Business overview'), findsNothing);
  });

  testWidgets('newly registered users are sent to business setup', (
    tester,
  ) async {
    final container = _containerFor(_NewUserController.new);
    addTearDown(container.dispose);

    await _pumpApp(tester, container);

    expect(find.text('Set up your business'), findsOneWidget);
    expect(find.text('Create workspace'), findsOneWidget);
  });

  testWidgets('users with multiple businesses must choose a workspace', (
    tester,
  ) async {
    final container = _containerFor(_MultiBusinessController.new);
    addTearDown(container.dispose);

    await _pumpApp(tester, container);

    expect(find.text('Choose a workspace'), findsOneWidget);
    expect(find.text('Main Store'), findsOneWidget);
    expect(find.text('Second Store'), findsOneWidget);
  });

  testWidgets('login screen navigates to account registration', (tester) async {
    final container = _containerFor(_SignedOutController.new);
    addTearDown(container.dispose);

    await _pumpApp(tester, container);

    await tester.tap(find.text('Create an account'));
    await tester.pumpAndSettle();

    expect(find.text('Create your account'), findsOneWidget);
    expect(find.text('Confirm password'), findsOneWidget);
  });
  testWidgets('account menu switches to another workspace', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    final container = _containerFor(_MultiBusinessSelectedController.new);
    addTearDown(container.dispose);

    await _pumpApp(tester, container);

    expect(find.text('Business overview'), findsOneWidget);

    await tester.tap(find.byTooltip('Account and workspace options'));
    await tester.pumpAndSettle();

    expect(find.text('Switch workspace'), findsOneWidget);
    expect(find.text('Sign out'), findsOneWidget);

    await tester.tap(find.text('Switch workspace'));
    await tester.pumpAndSettle();

    expect(find.text('Choose a workspace'), findsOneWidget);
    expect(find.text('Main Store'), findsOneWidget);
    expect(find.text('Second Store'), findsOneWidget);

    await tester.tap(find.text('Second Store'));
    await tester.pumpAndSettle();

    expect(find.text('Business overview'), findsOneWidget);
    expect(
      container
          .read(authControllerProvider)
          .asData!
          .value
          .selectedBusiness!
          .name,
      'Second Store',
    );
  });

  testWidgets('account menu signs the user out', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    final container = _containerFor(_MultiBusinessSelectedController.new);
    addTearDown(container.dispose);

    await _pumpApp(tester, container);

    await tester.tap(find.byTooltip('Account and workspace options'));
    await tester.pumpAndSettle();

    await tester.tap(find.text('Sign out'));
    await tester.pumpAndSettle();

    expect(find.text('Welcome back'), findsOneWidget);
    expect(find.text('Business overview'), findsNothing);
    expect(
      container.read(authControllerProvider).asData!.value.isAuthenticated,
      isFalse,
    );
  });
}
