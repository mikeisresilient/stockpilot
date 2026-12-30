import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../features/auth/application/auth_controller.dart';

import 'package:material_ui/material_ui.dart';

import '../theme/app_theme.dart';

class StockPilotShell extends StatelessWidget {
  const StockPilotShell({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    final location = GoRouterState.of(context).uri.path;

    return LayoutBuilder(
      builder: (context, constraints) {
        final isDesktop = constraints.maxWidth >= 1050;

        return Scaffold(
          backgroundColor: AppColors.canvas,
          body: SafeArea(
            top: !isDesktop,
            bottom: false,
            child: Row(
              children: [
                if (isDesktop) _NavigationSidebar(currentLocation: location),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      if (!isDesktop) const _MobileBrandHeader(),
                      Expanded(child: child),
                    ],
                  ),
                ),
              ],
            ),
          ),
          bottomNavigationBar: isDesktop
              ? null
              : _MobileNavigation(currentLocation: location),
        );
      },
    );
  }
}

class _MobileBrandHeader extends ConsumerWidget {
  const _MobileBrandHeader();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final auth = ref.watch(authControllerProvider).asData?.value;
    final workspaceSubtitle = auth == null
        ? 'BUSINESS MANAGEMENT'
        : [
            auth.selectedBusiness?.name ?? 'Workspace',
            auth.user?.name ?? 'Account',
            auth.selectedBusiness?.membership.role.name ?? 'Member',
          ].join('  ');

    return Container(
      key: const ValueKey('stockpilot-mobile-brand-header'),
      color: AppColors.brandDeep,
      padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 13),
      child: Row(
        children: [
          Container(
            width: 40,
            height: 40,
            decoration: BoxDecoration(
              color: AppColors.accent,
              borderRadius: BorderRadius.circular(13),
            ),
            child: const Icon(
              Icons.inventory_2_rounded,
              color: Colors.white,
              size: 22,
            ),
          ),
          const SizedBox(width: 11),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'StockPilot',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    color: Colors.white,
                    fontSize: 19,
                    fontWeight: FontWeight.w800,
                    letterSpacing: -0.5,
                  ),
                ),
                SizedBox(height: 3),
                Text(
                  workspaceSubtitle,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    color: Color(0xFF9BAAB9),
                    fontSize: 8,
                    fontWeight: FontWeight.w700,
                    letterSpacing: 1.1,
                  ),
                ),
              ],
            ),
          ),
          const _AccountMenuButton(iconColor: Colors.white),
        ],
      ),
    );
  }
}

class _NavigationDestination {
  const _NavigationDestination({
    required this.path,
    required this.label,
    required this.icon,
  });

  final String path;
  final String label;
  final IconData icon;
}

class _NavigationSidebar extends ConsumerWidget {
  const _NavigationSidebar({required this.currentLocation});

  final String currentLocation;

  static const _destinations = <_NavigationDestination>[
    _NavigationDestination(
      path: '/dashboard',
      label: 'Overview',
      icon: Icons.grid_view_rounded,
    ),
    _NavigationDestination(
      path: '/products',
      label: 'Products',
      icon: Icons.inventory_2_outlined,
    ),
    _NavigationDestination(
      path: '/inventory',
      label: 'Inventory',
      icon: Icons.warehouse_outlined,
    ),
    _NavigationDestination(
      path: '/purchases',
      label: 'Purchases',
      icon: Icons.shopping_cart_outlined,
    ),
    _NavigationDestination(
      path: '/suppliers',
      label: 'Suppliers',
      icon: Icons.local_shipping_outlined,
    ),
    _NavigationDestination(
      path: '/customers',
      label: 'Customers',
      icon: Icons.people_outline_rounded,
    ),
    _NavigationDestination(
      path: '/sales',
      label: 'Sales',
      icon: Icons.point_of_sale_outlined,
    ),
    _NavigationDestination(
      path: '/reports',
      label: 'Reports',
      icon: Icons.analytics_outlined,
    ),
    _NavigationDestination(
      path: '/team',
      label: 'Team',
      icon: Icons.groups_outlined,
    ),
    _NavigationDestination(
      path: '/settings',
      label: 'Settings',
      icon: Icons.settings_outlined,
    ),
  ];

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final auth = ref.watch(authControllerProvider).asData?.value;

    return Container(
      width: 250,
      color: AppColors.brandDeep,
      child: SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(18, 22, 18, 18),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Container(
                    width: 40,
                    height: 40,
                    decoration: BoxDecoration(
                      color: AppColors.accent,
                      borderRadius: BorderRadius.circular(13),
                    ),
                    child: const Icon(
                      Icons.inventory_2_rounded,
                      color: Colors.white,
                      size: 22,
                    ),
                  ),
                  const SizedBox(width: 11),
                  const Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'StockPilot',
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(
                            color: Colors.white,
                            fontSize: 19,
                            fontWeight: FontWeight.w800,
                            letterSpacing: -0.5,
                          ),
                        ),
                        Text(
                          'BUSINESS MANAGEMENT',
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(
                            color: Color(0xFF9BAAB9),
                            fontSize: 8,
                            fontWeight: FontWeight.w700,
                            letterSpacing: 1.1,
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 34),
              const Padding(
                padding: EdgeInsets.only(left: 12, bottom: 12),
                child: Text(
                  'WORKSPACE',
                  style: TextStyle(
                    color: Color(0xFF8292A5),
                    fontSize: 9,
                    fontWeight: FontWeight.w800,
                    letterSpacing: 1.5,
                  ),
                ),
              ),
              Expanded(
                child: ListView(
                  padding: EdgeInsets.zero,
                  children: _destinations.map((destination) {
                    return _SidebarItem(
                      icon: destination.icon,
                      label: destination.label,
                      selected: currentLocation == destination.path,
                      onTap: () => context.go(destination.path),
                    );
                  }).toList(),
                ),
              ),
              Container(
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: const Color(0xFF1B3049),
                  borderRadius: BorderRadius.circular(14),
                  border: Border.all(color: const Color(0xFF2B4058)),
                ),
                child: Row(
                  children: [
                    CircleAvatar(
                      radius: 17,
                      backgroundColor: Color(0xFF35516C),
                      child: Icon(
                        Icons.person_outline_rounded,
                        size: 18,
                        color: Colors.white,
                      ),
                    ),
                    SizedBox(width: 10),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            auth?.user?.name ?? 'Account',
                            style: TextStyle(
                              color: Colors.white,
                              fontSize: 11,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                          SizedBox(height: 3),
                          Text(
                            '  ',
                            style: TextStyle(
                              color: Color(0xFF9BAAB9),
                              fontSize: 9,
                            ),
                          ),
                        ],
                      ),
                    ),
                    const _AccountMenuButton(iconColor: Color(0xFF9BAAB9)),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _AccountMenuButton extends ConsumerWidget {
  const _AccountMenuButton({this.iconColor = const Color(0xFF9BAAB9)});

  final Color iconColor;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final businesses =
        ref.watch(authControllerProvider).asData?.value.businesses ?? [];

    return PopupMenuButton<String>(
      tooltip: 'Account and workspace options',
      icon: Icon(Icons.more_vert_rounded, color: iconColor, size: 19),
      onSelected: (action) async {
        if (action == 'switch') {
          try {
            await ref
                .read(authControllerProvider.notifier)
                .beginBusinessSwitch();

            if (context.mounted) {
              context.go('/business/select');
            }
          } catch (_) {
            if (context.mounted) {
              ScaffoldMessenger.of(context).showSnackBar(
                const SnackBar(
                  content: Text(
                    'Could not switch workspaces. Please try again.',
                  ),
                ),
              );
            }
          }
          return;
        }

        if (action == 'logout') {
          try {
            await ref.read(authControllerProvider.notifier).logout();
          } catch (_) {
            if (context.mounted) {
              ScaffoldMessenger.of(context).showSnackBar(
                const SnackBar(
                  content: Text(
                    'You have been signed out locally, but the server could not confirm session revocation.',
                  ),
                ),
              );
            }
          }
        }
      },
      itemBuilder: (context) => [
        if (businesses.length > 1)
          const PopupMenuItem<String>(
            value: 'switch',
            child: Row(
              children: [
                Icon(Icons.swap_horiz_rounded, size: 19),
                SizedBox(width: 10),
                Text('Switch workspace'),
              ],
            ),
          ),
        const PopupMenuItem<String>(
          value: 'logout',
          child: Row(
            children: [
              Icon(Icons.logout_rounded, size: 19),
              SizedBox(width: 10),
              Text('Sign out'),
            ],
          ),
        ),
      ],
    );
  }
}

class _SidebarItem extends StatelessWidget {
  const _SidebarItem({
    required this.icon,
    required this.label,
    required this.onTap,
    this.selected = false,
  });

  final IconData icon;
  final String label;
  final VoidCallback onTap;
  final bool selected;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 5),
      child: Material(
        color: selected ? const Color(0xFF263F56) : Colors.transparent,
        borderRadius: BorderRadius.circular(11),
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(11),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
            child: Row(
              children: [
                Icon(
                  icon,
                  size: 18,
                  color: selected ? AppColors.accent : const Color(0xFFAFBAC7),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Text(
                    label,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      fontSize: 12,
                      fontWeight: selected ? FontWeight.w800 : FontWeight.w500,
                      color: selected ? Colors.white : const Color(0xFFAFBAC7),
                    ),
                  ),
                ),
                if (selected) ...[
                  const SizedBox(width: 8),
                  Container(
                    width: 5,
                    height: 5,
                    decoration: const BoxDecoration(
                      color: AppColors.accent,
                      shape: BoxShape.circle,
                    ),
                  ),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _MobileNavigation extends StatelessWidget {
  const _MobileNavigation({required this.currentLocation});

  final String currentLocation;

  static const _primaryPaths = <String>[
    '/dashboard',
    '/products',
    '/inventory',
    '/purchases',
  ];

  static const _moreDestinations = <_NavigationDestination>[
    _NavigationDestination(
      path: '/sales',
      label: 'Sales',
      icon: Icons.point_of_sale_outlined,
    ),
    _NavigationDestination(
      path: '/suppliers',
      label: 'Suppliers',
      icon: Icons.local_shipping_outlined,
    ),
    _NavigationDestination(
      path: '/customers',
      label: 'Customers',
      icon: Icons.people_outline_rounded,
    ),
    _NavigationDestination(
      path: '/reports',
      label: 'Reports',
      icon: Icons.analytics_outlined,
    ),
    _NavigationDestination(
      path: '/team',
      label: 'Team',
      icon: Icons.groups_outlined,
    ),
    _NavigationDestination(
      path: '/settings',
      label: 'Settings',
      icon: Icons.settings_outlined,
    ),
  ];

  void _openMoreMenu(BuildContext context) {
    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      builder: (sheetContext) {
        return SafeArea(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(20, 8, 20, 24),
            child: ListView(
              shrinkWrap: true,
              padding: EdgeInsets.zero,
              children: [
                const Padding(
                  padding: EdgeInsets.fromLTRB(12, 4, 12, 12),
                  child: Text(
                    'More workspace tools',
                    style: TextStyle(
                      color: AppColors.ink,
                      fontSize: 17,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ),
                ..._moreDestinations.map((destination) {
                  final selected = currentLocation == destination.path;

                  return Material(
                    color: Colors.transparent,
                    child: ListTile(
                      selected: selected,
                      leading: Icon(
                        destination.icon,
                        color: selected ? AppColors.accent : AppColors.muted,
                      ),
                      title: Text(destination.label),
                      trailing: selected
                          ? const Icon(
                              Icons.check_circle_rounded,
                              color: AppColors.accent,
                            )
                          : const Icon(Icons.chevron_right_rounded),
                      onTap: () {
                        Navigator.of(sheetContext).pop();
                        context.go(destination.path);
                      },
                    ),
                  );
                }),
              ],
            ),
          ),
        );
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final primaryIndex = _primaryPaths.indexOf(currentLocation);
    final selectedIndex = primaryIndex == -1 ? 4 : primaryIndex;

    final items = <_MobileNavItemData>[
      const _MobileNavItemData(
        label: 'Overview',
        icon: Icons.grid_view_outlined,
      ),
      const _MobileNavItemData(
        label: 'Products',
        icon: Icons.inventory_2_outlined,
      ),
      const _MobileNavItemData(
        label: 'Inventory',
        icon: Icons.warehouse_outlined,
      ),
      const _MobileNavItemData(
        label: 'Purchases',
        icon: Icons.shopping_cart_outlined,
      ),
      const _MobileNavItemData(label: 'More', icon: Icons.more_horiz_rounded),
    ];

    return Container(
      key: const ValueKey('stockpilot-mobile-navigation'),
      decoration: BoxDecoration(
        color: AppColors.surface,
        border: Border(top: BorderSide(color: AppColors.line)),
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(6, 8, 6, 5),
          child: Row(
            children: List.generate(items.length, (index) {
              final item = items[index];

              return Expanded(
                child: _MobileNavItem(
                  label: item.label,
                  icon: item.icon,
                  selected: selectedIndex == index,
                  onTap: () {
                    if (index == 4) {
                      _openMoreMenu(context);
                    } else {
                      context.go(_primaryPaths[index]);
                    }
                  },
                ),
              );
            }),
          ),
        ),
      ),
    );
  }
}

class _MobileNavItemData {
  const _MobileNavItemData({required this.label, required this.icon});

  final String label;
  final IconData icon;
}

class _MobileNavItem extends StatelessWidget {
  const _MobileNavItem({
    required this.label,
    required this.icon,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final IconData icon;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      button: true,
      selected: selected,
      label: label,
      child: Material(
        color: Colors.transparent,
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(12),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 2, vertical: 5),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(
                  icon,
                  size: 21,
                  color: selected ? AppColors.accent : AppColors.muted,
                ),
                const SizedBox(height: 4),
                Text(
                  label,
                  maxLines: 1,
                  softWrap: false,
                  overflow: TextOverflow.ellipsis,
                  textAlign: TextAlign.center,
                  style: TextStyle(
                    fontSize: 9,
                    fontWeight: selected ? FontWeight.w800 : FontWeight.w600,
                    color: selected ? AppColors.accent : AppColors.muted,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
