import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../features/auth/application/auth_controller.dart';
import '../../features/auth/domain/auth_state.dart';
import '../../features/auth/presentation/business_selection_screen.dart';
import '../../features/auth/presentation/business_setup_screen.dart';
import '../../features/auth/presentation/login_screen.dart';
import '../../features/auth/presentation/register_screen.dart';
import '../../features/auth/presentation/startup_screen.dart';
import '../../features/dashboard/presentation/dashboard_screen.dart';
import '../../features/inventory/presentation/inventory_screen.dart';
import '../../features/sales/presentation/sales_screen.dart';
import '../../features/products/presentation/products_screen.dart';
import '../../features/customers/presentation/customers_screen.dart';
import '../../features/suppliers/presentation/suppliers_screen.dart';
import '../../features/purchases/presentation/purchases_screen.dart';
import '../../features/reports/presentation/reports_screen.dart';
import '../../features/team/presentation/team_screen.dart';
import '../../features/settings/presentation/settings_screen.dart';
import '../shell/app_shell.dart';

final appRouterProvider = Provider<GoRouter>((ref) {
  final refreshNotifier = _AuthRouterRefresh();

  ref.listen(authControllerProvider, (previous, next) {
    refreshNotifier.refresh();
  });

  final router = GoRouter(
    initialLocation: '/startup',
    refreshListenable: refreshNotifier,
    redirect: (context, routeState) {
      final location = routeState.matchedLocation;
      final authValue = ref.read(authControllerProvider);

      if (authValue.isLoading && !authValue.hasValue) {
        return location == '/startup' ? null : '/startup';
      }

      if (authValue.hasError) {
        return location == '/startup' ? null : '/startup';
      }

      final AuthState? auth = authValue.asData?.value;

      if (auth == null || !auth.isAuthenticated) {
        if (location == '/startup') {
          return '/login';
        }

        if (location == '/login' || location == '/register') {
          return null;
        }

        return '/login';
      }

      if (auth.needsBusinessSetup) {
        return location == '/business/setup' ? null : '/business/setup';
      }

      if (auth.needsBusinessSelection) {
        return location == '/business/select' ? null : '/business/select';
      }

      if (auth.selectedBusiness == null) {
        return location == '/business/select' ? null : '/business/select';
      }

      if (location == '/startup' ||
          location == '/login' ||
          location == '/register' ||
          location == '/business/setup' ||
          location == '/business/select') {
        return '/dashboard';
      }

      return null;
    },
    routes: [
      GoRoute(
        path: '/startup',
        builder: (context, state) => const StartupScreen(),
      ),
      GoRoute(path: '/login', builder: (context, state) => const LoginScreen()),
      GoRoute(
        path: '/register',
        builder: (context, state) => const RegisterScreen(),
      ),
      GoRoute(
        path: '/business/setup',
        builder: (context, state) => const BusinessSetupScreen(),
      ),
      GoRoute(
        path: '/business/select',
        builder: (context, state) => const BusinessSelectionScreen(),
      ),
      GoRoute(path: '/', redirect: (context, state) => '/dashboard'),
      ShellRoute(
        builder: (context, state, child) {
          return StockPilotShell(child: child);
        },
        routes: [
          GoRoute(
            path: '/dashboard',
            builder: (context, state) => const DashboardScreen(),
          ),
          GoRoute(
            path: '/inventory',
            builder: (context, state) => const InventoryScreen(),
          ),
          GoRoute(
            path: '/products',
            builder: (context, state) => const ProductsScreen(),
          ),
          GoRoute(
            path: '/purchases',
            builder: (context, state) => const PurchasesScreen(),
          ),
          GoRoute(
            path: '/suppliers',
            builder: (context, state) => const SuppliersScreen(),
          ),
          GoRoute(
            path: '/customers',
            builder: (context, state) => const CustomersScreen(),
          ),
          GoRoute(
            path: '/sales',
            builder: (context, state) => const SalesScreen(),
          ),
          GoRoute(
            path: '/reports',
            builder: (context, state) => const ReportsScreen(),
          ),
          GoRoute(
            path: '/team',
            builder: (context, state) => const TeamScreen(),
          ),
          GoRoute(
            path: '/settings',
            builder: (context, state) => const SettingsScreen(),
          ),
        ],
      ),
    ],
  );

  ref.onDispose(() {
    router.dispose();
    refreshNotifier.dispose();
  });

  return router;
});

class _AuthRouterRefresh extends ChangeNotifier {
  void refresh() => notifyListeners();
}
