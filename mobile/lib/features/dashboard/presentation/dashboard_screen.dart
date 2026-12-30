import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../app/theme/app_theme.dart';
import '../../auth/application/auth_controller.dart';
import '../../auth/domain/business.dart';
import '../application/dashboard_provider.dart';
import '../data/dashboard_repository.dart';
import '../domain/dashboard_summary.dart';

class DashboardScreen extends ConsumerWidget {
  const DashboardScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final auth = ref.watch(authControllerProvider);

    return auth.when(
      loading: () => const _DashboardScaffold(
        workspaceName: 'StockPilot',
        onRefresh: _noRefresh,
        child: _DashboardLoading(),
      ),
      error: (_, _) => const _DashboardScaffold(
        workspaceName: 'StockPilot',
        onRefresh: _noRefresh,
        child: _DashboardNotice(
          icon: Icons.error_outline_rounded,
          title: 'Session unavailable',
          message: 'Your business session could not be loaded.',
        ),
      ),
      data: (state) {
        final business = state.selectedBusiness;

        if (business == null) {
          return const _DashboardScaffold(
            workspaceName: 'No workspace selected',
            onRefresh: _noRefresh,
            child: _DashboardNotice(
              icon: Icons.store_outlined,
              title: 'Select a workspace',
              message: 'Choose a business workspace to view its dashboard.',
            ),
          );
        }

        if (!business.hasPermission('dashboard.view')) {
          return _DashboardScaffold(
            workspaceName: business.name,
            onRefresh: _noRefresh,
            child: const _DashboardNotice(
              icon: Icons.lock_outline_rounded,
              title: 'Dashboard access unavailable',
              message: 'Your current business role does not include dashboard access.',
            ),
          );
        }

        return _buildBusinessDashboard(ref, business);
      },
    );
  }

  Widget _buildBusinessDashboard(WidgetRef ref, Business business) {
    final provider = dashboardSummaryProvider(business.id);
    final dashboard = ref.watch(provider);

    Future<void> refresh() async {
      ref.invalidate(provider);

      try {
        await ref.read(provider.future);
      } catch (_) {
        // Keep the error state visible. The retry action remains available.
      }
    }

    return dashboard.when(
      loading: () => _DashboardScaffold(
        workspaceName: business.name,
        onRefresh: refresh,
        child: const _DashboardLoading(),
      ),
      error: (error, _) => _DashboardScaffold(
        workspaceName: business.name,
        onRefresh: refresh,
        child: _DashboardNotice(
          icon: Icons.cloud_off_outlined,
          title: 'Could not load dashboard',
          message: dashboardErrorMessage(error),
          actionLabel: 'Try again',
          onAction: () => ref.invalidate(provider),
        ),
      ),
      data: (summary) => _DashboardScaffold(
        workspaceName: business.name,
        onRefresh: refresh,
        child: _DashboardContent(summary: summary),
      ),
    );
  }
}

Future<void> _noRefresh() async {}

class _DashboardScaffold extends StatelessWidget {
  const _DashboardScaffold({
    required this.workspaceName,
    required this.child,
    required this.onRefresh,
  });

  final String workspaceName;
  final Widget child;
  final Future<void> Function() onRefresh;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.canvas,
      body: SafeArea(
        child: LayoutBuilder(
          builder: (context, constraints) {
            final compact = constraints.maxWidth < 650;

            return RefreshIndicator(
              onRefresh: onRefresh,
              color: AppColors.accent,
              child: SingleChildScrollView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: EdgeInsets.fromLTRB(
                  compact ? 18 : 34,
                  28,
                  compact ? 18 : 34,
                  36,
                ),
                child: Center(
                  child: ConstrainedBox(
                    constraints: const BoxConstraints(maxWidth: 1400),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        _DashboardHeader(
                          compact: compact,
                          workspaceName: workspaceName,
                        ),
                        const SizedBox(height: 30),
                        child,
                        const SizedBox(height: 28),
                        const Center(
                          child: Text(
                            'STOCKPILOT    BUSINESS OPERATIONS',
                            style: TextStyle(
                              fontSize: 10,
                              fontWeight: FontWeight.w700,
                              letterSpacing: 1.5,
                              color: AppColors.muted,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            );
          },
        ),
      ),
    );
  }
}

class _DashboardHeader extends StatelessWidget {
  const _DashboardHeader({required this.compact, required this.workspaceName});

  final bool compact;
  final String workspaceName;

  @override
  Widget build(BuildContext context) {
    final heading = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Text(
          'STOCKPILOT  /  BUSINESS OPERATIONS',
          style: TextStyle(
            color: AppColors.accent,
            fontSize: 10,
            fontWeight: FontWeight.w800,
            letterSpacing: 1.6,
          ),
        ),
        const SizedBox(height: 10),
        Text(
          'Business overview',
          style: TextStyle(
            fontSize: compact ? 29 : 34,
            fontWeight: FontWeight.w800,
            letterSpacing: -1.2,
            color: AppColors.ink,
          ),
        ),
        const SizedBox(height: 6),
        const Text(
          'A clearer view of everything moving your business.',
          style: TextStyle(fontSize: 13, color: AppColors.muted),
        ),
      ],
    );

    final workspace = Container(
      constraints: const BoxConstraints(maxWidth: 260),
      padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 10),
      decoration: BoxDecoration(
        color: AppColors.surface,
        border: Border.all(color: AppColors.line),
        borderRadius: BorderRadius.circular(14),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Icon(Icons.circle, color: AppColors.accent, size: 9),
          const SizedBox(width: 9),
          Flexible(
            child: Text(
              workspaceName,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(
                fontSize: 12,
                fontWeight: FontWeight.w700,
                color: AppColors.ink,
              ),
            ),
          ),
        ],
      ),
    );

    if (compact) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [heading, const SizedBox(height: 16), workspace],
      );
    }

    return Row(
      crossAxisAlignment: CrossAxisAlignment.center,
      children: [
        Expanded(child: heading),
        workspace,
        const SizedBox(width: 12),
        Container(
          width: 42,
          height: 42,
          decoration: BoxDecoration(
            color: AppColors.brand,
            borderRadius: BorderRadius.circular(14),
          ),
          child: const Center(
            child: Text(
              'SP',
              style: TextStyle(
                color: Colors.white,
                fontWeight: FontWeight.w800,
                fontSize: 13,
              ),
            ),
          ),
        ),
      ],
    );
  }
}

class _DashboardLoading extends StatelessWidget {
  const _DashboardLoading();

  @override
  Widget build(BuildContext context) {
    return const _Panel(
      child: Padding(
        padding: EdgeInsets.symmetric(vertical: 38),
        child: Column(
          children: [
            CircularProgressIndicator(color: AppColors.accent),
            SizedBox(height: 16),
            Text(
              'Loading your business overview...',
              style: TextStyle(
                fontSize: 12,
                color: AppColors.muted,
                fontWeight: FontWeight.w600,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _DashboardNotice extends StatelessWidget {
  const _DashboardNotice({
    required this.icon,
    required this.title,
    required this.message,
    this.actionLabel,
    this.onAction,
  });

  final IconData icon;
  final String title;
  final String message;
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    return _Panel(
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 26, horizontal: 12),
        child: Column(
          children: [
            Icon(icon, size: 34, color: AppColors.muted),
            const SizedBox(height: 13),
            Text(
              title,
              textAlign: TextAlign.center,
              style: const TextStyle(
                fontSize: 16,
                fontWeight: FontWeight.w800,
                color: AppColors.ink,
              ),
            ),
            const SizedBox(height: 7),
            Text(
              message,
              textAlign: TextAlign.center,
              style: const TextStyle(
                fontSize: 12,
                color: AppColors.muted,
                height: 1.5,
              ),
            ),
            if (actionLabel != null && onAction != null) ...[
              const SizedBox(height: 18),
              OutlinedButton(onPressed: onAction, child: Text(actionLabel!)),
            ],
          ],
        ),
      ),
    );
  }
}

class _DashboardContent extends StatelessWidget {
  const _DashboardContent({required this.summary});

  final DashboardSummary summary;

  @override
  Widget build(BuildContext context) {
    final metrics = [
      _MetricData(
        label: "Today's sales",
        value: summary.salesToday.available
            ? _formatMoney(
                summary.salesToday.amount ?? '0.00',
                summary.business.currency,
              )
            : '',
        note: summary.salesToday.available
            ? '${summary.salesToday.count ?? 0} completed sales today'
            : 'Not available for your role',
        icon: Icons.trending_up_rounded,
        color: AppColors.accent,
      ),
      _MetricData(
        label: 'Sales transactions',
        value: _countValue(summary.salesToday),
        note: summary.salesToday.available
            ? 'Completed today'
            : 'Not available for your role',
        icon: Icons.receipt_long_outlined,
        color: AppColors.blue,
      ),
      _MetricData(
        label: 'Low stock products',
        value: _countValue(summary.lowStockProducts),
        note: _availabilityNote(
          summary.lowStockProducts,
          availableText: 'Needs attention',
        ),
        icon: Icons.warning_amber_rounded,
        color: AppColors.amber,
      ),
      _MetricData(
        label: 'Open purchases',
        value: _countValue(summary.openPurchases),
        note: _availabilityNote(
          summary.openPurchases,
          availableText: 'Orders in progress',
        ),
        icon: Icons.shopping_bag_outlined,
        color: AppColors.red,
      ),
      _MetricData(
        label: 'Active products',
        value: _countValue(summary.activeProducts),
        note: summary.activeProducts.available
            ? 'In your catalogue'
            : 'Not available for your role',
        icon: Icons.inventory_2_outlined,
        color: AppColors.blue,
      ),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _SectionHeading(
          title: 'Performance snapshot',
          subtitle: "Live business figures for ${summary.today}.",
          trailing: 'LIVE DATA',
        ),
        const SizedBox(height: 16),
        LayoutBuilder(
          builder: (context, constraints) {
            final width = constraints.maxWidth;
            final columns = width >= 1150
                ? 5
                : width >= 650
                ? 2
                : 1;
            const gap = 14.0;
            final cardWidth = (width - (columns - 1) * gap) / columns;

            return Wrap(
              spacing: gap,
              runSpacing: gap,
              children: metrics
                  .map(
                    (metric) => SizedBox(
                      width: cardWidth,
                      child: _MetricCard(metric: metric),
                    ),
                  )
                  .toList(),
            );
          },
        ),
        const SizedBox(height: 26),
        LayoutBuilder(
          builder: (context, constraints) {
            final wide = constraints.maxWidth >= 850;

            if (wide) {
              return Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Expanded(
                    flex: 6,
                    child: _RecentSalesPanel(
                      sales: summary.recentSales,
                      available: summary.recentSalesAvailable,
                    ),
                  ),
                  const SizedBox(width: 16),
                  Expanded(flex: 4, child: _OperationsPanel(summary: summary)),
                ],
              );
            }

            return Column(
              children: [
                _RecentSalesPanel(
                  sales: summary.recentSales,
                  available: summary.recentSalesAvailable,
                ),
                const SizedBox(height: 16),
                _OperationsPanel(summary: summary),
              ],
            );
          },
        ),
      ],
    );
  }
}

class _MetricData {
  const _MetricData({
    required this.label,
    required this.value,
    required this.note,
    required this.icon,
    required this.color,
  });

  final String label;
  final String value;
  final String note;
  final IconData icon;
  final Color color;
}

class _MetricCard extends StatelessWidget {
  const _MetricCard({required this.metric});

  final _MetricData metric;

  @override
  Widget build(BuildContext context) {
    return Container(
      constraints: const BoxConstraints(minHeight: 150),
      padding: const EdgeInsets.all(19),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(19),
        border: Border.all(color: AppColors.line),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: 39,
                height: 39,
                decoration: BoxDecoration(
                  color: metric.color.withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Icon(metric.icon, color: metric.color, size: 20),
              ),
              const Spacer(),
              Icon(
                Icons.more_horiz_rounded,
                color: AppColors.muted.withValues(alpha: 0.75),
              ),
            ],
          ),
          const SizedBox(height: 15),
          Text(
            metric.label,
            style: const TextStyle(
              fontSize: 12,
              color: AppColors.muted,
              fontWeight: FontWeight.w600,
            ),
          ),
          const SizedBox(height: 5),
          FittedBox(
            fit: BoxFit.scaleDown,
            alignment: Alignment.centerLeft,
            child: Text(
              metric.value,
              style: const TextStyle(
                fontSize: 24,
                height: 1.2,
                letterSpacing: -0.8,
                fontWeight: FontWeight.w800,
                color: AppColors.ink,
              ),
            ),
          ),
          const SizedBox(height: 10),
          Row(
            children: [
              Icon(
                metric.value == ''
                    ? Icons.lock_outline_rounded
                    : Icons.info_outline_rounded,
                color: metric.value == '' ? AppColors.muted : metric.color,
                size: 14,
              ),
              const SizedBox(width: 5),
              Flexible(
                child: Text(
                  metric.note,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontSize: 10,
                    fontWeight: FontWeight.w700,
                    color: metric.value == '' ? AppColors.muted : metric.color,
                  ),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

class _Panel extends StatelessWidget {
  const _Panel({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(21),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: AppColors.line),
      ),
      child: child,
    );
  }
}

class _SectionHeading extends StatelessWidget {
  const _SectionHeading({
    required this.title,
    required this.subtitle,
    this.trailing,
  });

  final String title;
  final String subtitle;
  final String? trailing;

  @override
  Widget build(BuildContext context) {
    return Wrap(
      spacing: 12,
      runSpacing: 6,
      alignment: WrapAlignment.spaceBetween,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              title,
              style: const TextStyle(
                fontWeight: FontWeight.w800,
                fontSize: 16,
                color: AppColors.ink,
              ),
            ),
            const SizedBox(height: 4),
            Text(
              subtitle,
              style: const TextStyle(fontSize: 12, color: AppColors.muted),
            ),
          ],
        ),
        if (trailing != null)
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
            decoration: BoxDecoration(
              color: AppColors.accentLight,
              borderRadius: BorderRadius.circular(8),
            ),
            child: Text(
              trailing!,
              style: const TextStyle(
                color: AppColors.accent,
                fontSize: 9,
                fontWeight: FontWeight.w800,
                letterSpacing: 1,
              ),
            ),
          ),
      ],
    );
  }
}

class _RecentSalesPanel extends StatelessWidget {
  const _RecentSalesPanel({required this.sales, required this.available});

  final List<DashboardSale>? sales;
  final bool available;

  @override
  Widget build(BuildContext context) {
    return _Panel(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Recent sales',
                      style: TextStyle(
                        fontSize: 15,
                        fontWeight: FontWeight.w800,
                        color: AppColors.ink,
                      ),
                    ),
                    SizedBox(height: 5),
                    Text(
                      'Latest completed transactions',
                      style: TextStyle(color: AppColors.muted, fontSize: 11),
                    ),
                  ],
                ),
              ),
              TextButton(
                onPressed: () => context.go('/sales'),
                child: const Text('View sales'),
              ),
            ],
          ),
          const SizedBox(height: 12),
          if (!available)
            const _InlineEmptyState(
              message: 'Your role does not include access to sales.',
            )
          else if (sales == null || sales!.isEmpty)
            const _InlineEmptyState(
              message: 'No completed sales have been recorded yet.',
            )
          else
            ...sales!.asMap().entries.map((entry) {
              final index = entry.key;
              final sale = entry.value;

              return Column(
                children: [
                  _RecentSaleRow(sale: sale),
                  if (index != sales!.length - 1)
                    const Divider(height: 22, color: AppColors.line),
                ],
              );
            }),
        ],
      ),
    );
  }
}

class _RecentSaleRow extends StatelessWidget {
  const _RecentSaleRow({required this.sale});

  final DashboardSale sale;

  @override
  Widget build(BuildContext context) {
    final customer = sale.customerName?.trim();
    final customerLabel = customer == null || customer.isEmpty
        ? 'Walk-in customer'
        : customer;

    return Row(
      children: [
        Container(
          width: 38,
          height: 38,
          decoration: BoxDecoration(
            color: AppColors.accentLight,
            borderRadius: BorderRadius.circular(12),
          ),
          child: const Icon(
            Icons.point_of_sale_outlined,
            color: AppColors.accent,
            size: 18,
          ),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                customerLabel,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  fontWeight: FontWeight.w700,
                  fontSize: 12,
                  color: AppColors.ink,
                ),
              ),
              const SizedBox(height: 4),
              Text(
                '${sale.saleNumber}    ${_formatSaleDate(sale.soldAt)}',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(color: AppColors.muted, fontSize: 10),
              ),
            ],
          ),
        ),
        const SizedBox(width: 8),
        Text(
          _formatMoney(sale.totalAmount, sale.currency),
          style: const TextStyle(
            fontWeight: FontWeight.w800,
            fontSize: 12,
            color: AppColors.ink,
          ),
        ),
      ],
    );
  }
}

class _OperationsPanel extends StatelessWidget {
  const _OperationsPanel({required this.summary});

  final DashboardSummary summary;

  @override
  Widget build(BuildContext context) {
    return _Panel(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text(
            'Operations overview',
            style: TextStyle(
              fontSize: 15,
              fontWeight: FontWeight.w800,
              color: AppColors.ink,
            ),
          ),
          const SizedBox(height: 5),
          const Text(
            'Current business operations',
            style: TextStyle(fontSize: 11, color: AppColors.muted),
          ),
          const SizedBox(height: 22),
          _OperationRow(
            icon: Icons.warning_amber_rounded,
            color: AppColors.amber,
            label: 'Low stock products',
            value: _countValue(summary.lowStockProducts),
          ),
          const Divider(height: 24, color: AppColors.line),
          _OperationRow(
            icon: Icons.shopping_bag_outlined,
            color: AppColors.blue,
            label: 'Open purchases',
            value: _countValue(summary.openPurchases),
          ),
          const Divider(height: 24, color: AppColors.line),
          _OperationRow(
            icon: Icons.inventory_2_outlined,
            color: AppColors.accent,
            label: 'Active products',
            value: _countValue(summary.activeProducts),
          ),
          const SizedBox(height: 22),
          Wrap(
            spacing: 9,
            runSpacing: 9,
            children: [
              OutlinedButton.icon(
                onPressed: () => context.go('/inventory'),
                icon: const Icon(Icons.warehouse_outlined, size: 15),
                label: const Text('Inventory'),
              ),
              OutlinedButton.icon(
                onPressed: () => context.go('/purchases'),
                icon: const Icon(Icons.shopping_bag_outlined, size: 15),
                label: const Text('Purchases'),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

class _OperationRow extends StatelessWidget {
  const _OperationRow({
    required this.icon,
    required this.color,
    required this.label,
    required this.value,
  });

  final IconData icon;
  final Color color;
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Container(
          width: 34,
          height: 34,
          decoration: BoxDecoration(
            color: color.withValues(alpha: 0.11),
            borderRadius: BorderRadius.circular(10),
          ),
          child: Icon(icon, color: color, size: 17),
        ),
        const SizedBox(width: 11),
        Expanded(
          child: Text(
            label,
            style: const TextStyle(
              fontSize: 11,
              fontWeight: FontWeight.w600,
              color: AppColors.ink,
            ),
          ),
        ),
        Text(
          value,
          style: const TextStyle(
            fontSize: 13,
            fontWeight: FontWeight.w800,
            color: AppColors.ink,
          ),
        ),
      ],
    );
  }
}

class _InlineEmptyState extends StatelessWidget {
  const _InlineEmptyState({required this.message});

  final String message;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 23, horizontal: 8),
      child: Center(
        child: Text(
          message,
          textAlign: TextAlign.center,
          style: const TextStyle(
            color: AppColors.muted,
            fontSize: 12,
            height: 1.5,
          ),
        ),
      ),
    );
  }
}

String _countValue(DashboardMetric metric) {
  if (!metric.available) {
    return '';
  }

  return (metric.count ?? 0).toString();
}

String _availabilityNote(
  DashboardMetric metric, {
  required String availableText,
}) {
  return metric.available ? availableText : 'Not available for your role';
}

String _formatMoney(String amount, String currency) {
  final normalized = amount.trim();
  final parts = normalized.split('.');
  final whole = parts.first;
  final decimals = parts.length > 1 ? parts[1] : '00';

  final grouped = whole.replaceAllMapped(
    RegExp(r'\B(?=(\d{3})+(?!\d))'),
    (_) => ',',
  );

  final symbol = switch (currency.toUpperCase()) {
    'NGN' => '',
    'USD' => r'$',
    'GBP' => '',
    'EUR' => '',
    _ => '$currency ',
  };

  return '$symbol$grouped.${decimals.padRight(2, '0')}';
}

String _formatSaleDate(DateTime? value) {
  if (value == null) {
    return 'Date unavailable';
  }

  final local = value.toLocal();
  const months = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec',
  ];

  final hour = local.hour.toString().padLeft(2, '0');
  final minute = local.minute.toString().padLeft(2, '0');

  return '${local.day} ${months[local.month - 1]}, $hour:$minute';
}
