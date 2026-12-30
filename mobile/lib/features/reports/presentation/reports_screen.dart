import 'package:file_saver/file_saver.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../app/theme/app_theme.dart';
import '../../auth/application/auth_controller.dart';
import '../../auth/domain/business.dart';
import '../application/reports_providers.dart';
import '../data/reports_repository.dart';
import '../domain/reports_summary.dart';

class ReportsScreen extends ConsumerWidget {
  const ReportsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final auth = ref.watch(authControllerProvider);

    return auth.when(
      data: (state) {
        final business = state.selectedBusiness;
        if (business == null) {
          return const _ReportsMessage(
            icon: Icons.store_outlined,
            title: 'Choose a workspace',
            message: 'Select a business workspace to view its reports.',
          );
        }

        if (!business.hasPermission('reports.view')) {
          return const _ReportsMessage(
            icon: Icons.lock_outline_rounded,
            title: 'Reports unavailable',
            message:
                'Your current role does not have permission to view reports.',
          );
        }

        return _ReportsWorkspace(business: business);
      },
      loading: () => const _ReportsMessage(
        icon: Icons.hourglass_empty_rounded,
        title: 'Loading reports',
        message: 'Preparing your workspace reports...',
        loading: true,
      ),
      error: (_, _) => const _ReportsMessage(
        icon: Icons.cloud_off_outlined,
        title: 'Reports unavailable',
        message: 'We could not load your workspace. Please try again.',
      ),
    );
  }
}

class _ReportsWorkspace extends ConsumerStatefulWidget {
  const _ReportsWorkspace({required this.business});

  final Business business;

  @override
  ConsumerState<_ReportsWorkspace> createState() => _ReportsWorkspaceState();
}

class _ReportsWorkspaceState extends ConsumerState<_ReportsWorkspace> {
  late DateTimeRange _range;
  bool _isExporting = false;

  @override
  void initState() {
    super.initState();
    final now = DateTime.now();
    _range = DateTimeRange(
      start: DateTime(now.year, now.month, 1),
      end: DateTime(now.year, now.month, now.day),
    );
  }

  String _date(DateTime value) {
    final year = value.year.toString().padLeft(4, '0');
    final month = value.month.toString().padLeft(2, '0');
    final day = value.day.toString().padLeft(2, '0');
    return '$year-$month-$day';
  }

  String _displayDate(DateTime value) {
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
    return '${value.day} ${months[value.month - 1]} ${value.year}';
  }

  Future<void> _chooseRange() async {
    final today = DateTime.now();
    final selected = await showDateRangePicker(
      context: context,
      firstDate: DateTime(2020),
      lastDate: DateTime(today.year, today.month, today.day),
      initialDateRange: _range,
      helpText: 'Choose report period',
      saveText: 'Apply period',
    );

    if (!mounted || selected == null) return;

    if (selected.end.difference(selected.start).inDays > 365) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Choose a period of 366 days or less.')),
      );
      return;
    }

    setState(() => _range = selected);
  }

  void _setPreset(int days) {
    final today = DateTime.now();
    final end = DateTime(today.year, today.month, today.day);
    final start = days == 0
        ? DateTime(today.year, today.month, 1)
        : end.subtract(Duration(days: days - 1));
    setState(() => _range = DateTimeRange(start: start, end: end));
  }

  Future<void> _exportCsv() async {
    if (_isExporting) return;

    setState(() => _isExporting = true);

    try {
      final bytes = await ref
          .read(reportsRepositoryProvider)
          .exportCsv(
            businessId: widget.business.id,
            from: _date(_range.start),
            to: _date(_range.end),
          );

      if (!mounted) return;

      final savedLocation = await FileSaver.instance.saveAs(
        name: 'stockpilot-report-${_date(_range.start)}-${_date(_range.end)}',
        bytes: bytes,
        fileExtension: 'csv',
        mimeType: MimeType.csv,
        dialogTitle: 'Save StockPilot report',
      );

      if (!mounted) return;

      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            savedLocation == null
                ? 'Report export cancelled.'
                : 'CSV report saved successfully.',
          ),
        ),
      );
    } catch (error) {
      if (!mounted) return;

      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(reportsErrorMessage(error))));
    } finally {
      if (mounted) {
        setState(() => _isExporting = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final query = ReportsQuery(
      businessId: widget.business.id,
      from: _date(_range.start),
      to: _date(_range.end),
    );
    final provider = reportsSummaryProvider(query);
    final reports = ref.watch(provider);

    return Scaffold(
      backgroundColor: AppColors.canvas,
      body: SafeArea(
        child: LayoutBuilder(
          builder: (context, constraints) {
            final horizontalPadding = constraints.maxWidth >= 1000
                ? 34.0
                : constraints.maxWidth >= 600
                ? 26.0
                : 17.0;

            return RefreshIndicator(
              color: AppColors.accent,
              onRefresh: () => ref.refresh(provider.future).then<void>((_) {}),
              child: SingleChildScrollView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: EdgeInsets.fromLTRB(
                  horizontalPadding,
                  27,
                  horizontalPadding,
                  36,
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    _ReportsHeader(
                      businessName: widget.business.name,
                      fromLabel: _displayDate(_range.start),
                      toLabel: _displayDate(_range.end),
                      onChooseRange: _chooseRange,
                      canExport: widget.business.hasPermission(
                        'reports.export',
                      ),
                      isExporting: _isExporting,
                      onExport: _exportCsv,
                    ),
                    const SizedBox(height: 20),
                    Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: [
                        _PeriodChip(
                          label: 'This month',
                          selected: _isThisMonth(),
                          onTap: () => _setPreset(0),
                        ),
                        _PeriodChip(
                          label: 'Last 7 days',
                          selected: _isLastDays(7),
                          onTap: () => _setPreset(7),
                        ),
                        _PeriodChip(
                          label: 'Last 30 days',
                          selected: _isLastDays(30),
                          onTap: () => _setPreset(30),
                        ),
                      ],
                    ),
                    const SizedBox(height: 22),
                    reports.when(
                      data: (summary) => _ReportsContent(summary: summary),
                      loading: () => const _ReportsLoading(),
                      error: (error, _) => _ReportErrorCard(
                        message: reportsErrorMessage(error),
                        onRetry: () => ref.invalidate(provider),
                      ),
                    ),
                  ],
                ),
              ),
            );
          },
        ),
      ),
    );
  }

  bool _isThisMonth() {
    final now = DateTime.now();
    return _range.start == DateTime(now.year, now.month, 1) &&
        _range.end == DateTime(now.year, now.month, now.day);
  }

  bool _isLastDays(int days) {
    final now = DateTime.now();
    final end = DateTime(now.year, now.month, now.day);
    return _range.end == end &&
        _range.start == end.subtract(Duration(days: days - 1));
  }
}

class _ReportsHeader extends StatelessWidget {
  const _ReportsHeader({
    required this.businessName,
    required this.fromLabel,
    required this.toLabel,
    required this.onChooseRange,
    required this.canExport,
    required this.isExporting,
    required this.onExport,
  });

  final String businessName;
  final String fromLabel;
  final String toLabel;
  final VoidCallback onChooseRange;
  final bool canExport;
  final bool isExporting;
  final VoidCallback onExport;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          'BUSINESS INSIGHTS',
          style: TextStyle(
            color: AppColors.accent,
            fontSize: 10,
            fontWeight: FontWeight.w800,
            letterSpacing: 1.6,
          ),
        ),
        const SizedBox(height: 7),
        const Text(
          'Reports',
          style: TextStyle(
            color: AppColors.ink,
            fontSize: 29,
            fontWeight: FontWeight.w800,
            letterSpacing: -1.1,
          ),
        ),
        const SizedBox(height: 5),
        Text(
          'Track sales, purchasing and stock activity for $businessName.',
          style: const TextStyle(
            color: AppColors.muted,
            fontSize: 12,
            height: 1.45,
          ),
        ),
        const SizedBox(height: 15),
        Wrap(
          spacing: 10,
          runSpacing: 10,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            Material(
              color: AppColors.surface,
              borderRadius: BorderRadius.circular(14),
              child: InkWell(
                onTap: onChooseRange,
                borderRadius: BorderRadius.circular(14),
                child: Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 13,
                    vertical: 12,
                  ),
                  decoration: BoxDecoration(
                    border: Border.all(color: AppColors.line),
                    borderRadius: BorderRadius.circular(14),
                  ),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      const Icon(
                        Icons.calendar_month_outlined,
                        color: AppColors.accent,
                        size: 19,
                      ),
                      const SizedBox(width: 9),
                      Text(
                        '$fromLabel  â€“  $toLabel',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(
                          color: AppColors.ink,
                          fontSize: 12,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                      const SizedBox(width: 8),
                      const Icon(
                        Icons.keyboard_arrow_down_rounded,
                        color: AppColors.muted,
                        size: 19,
                      ),
                    ],
                  ),
                ),
              ),
            ),
            if (canExport)
              FilledButton.icon(
                onPressed: isExporting ? null : onExport,
                icon: isExporting
                    ? const SizedBox(
                        width: 16,
                        height: 16,
                        child: CircularProgressIndicator(
                          strokeWidth: 2,
                          color: Colors.white,
                        ),
                      )
                    : const Icon(Icons.download_rounded, size: 17),
                label: Text(isExporting ? 'Exporting...' : 'Export CSV'),
                style: FilledButton.styleFrom(
                  backgroundColor: AppColors.accent,
                  foregroundColor: Colors.white,
                  padding: const EdgeInsets.symmetric(
                    horizontal: 15,
                    vertical: 13,
                  ),
                ),
              ),
          ],
        ),
      ],
    );
  }
}

class _PeriodChip extends StatelessWidget {
  const _PeriodChip({
    required this.label,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: selected ? AppColors.accentLight : AppColors.surface,
      borderRadius: BorderRadius.circular(20),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(20),
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 8),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(20),
            border: Border.all(
              color: selected
                  ? AppColors.accent.withValues(alpha: 0.35)
                  : AppColors.line,
            ),
          ),
          child: Text(
            label,
            style: TextStyle(
              color: selected ? AppColors.accent : AppColors.muted,
              fontSize: 10,
              fontWeight: FontWeight.w700,
            ),
          ),
        ),
      ),
    );
  }
}

class _ReportsContent extends StatelessWidget {
  const _ReportsContent({required this.summary});

  final ReportsSummary summary;

  @override
  Widget build(BuildContext context) {
    final hasAnySection =
        summary.sales.available ||
        summary.purchases.available ||
        summary.inventory.available;

    if (!hasAnySection) {
      return const _ReportsMessage(
        icon: Icons.lock_outline_rounded,
        title: 'No report sections available',
        message:
            'Your role does not have access to the underlying business data.',
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (summary.sales.available && summary.sales.metrics != null)
          _SalesSection(
            report: summary.sales.metrics!,
            currency: summary.business.currency,
          ),
        if (summary.purchases.available &&
            summary.purchases.metrics != null) ...[
          const SizedBox(height: 16),
          _PurchasesSection(
            report: summary.purchases.metrics!,
            currency: summary.business.currency,
          ),
        ],
        if (summary.inventory.available &&
            summary.inventory.metrics != null) ...[
          const SizedBox(height: 16),
          _InventorySection(report: summary.inventory.metrics!),
        ],
        const SizedBox(height: 15),
        Text(
          'Dates are interpreted in ${summary.period.timezone}.',
          style: const TextStyle(color: AppColors.muted, fontSize: 10),
        ),
      ],
    );
  }
}

class _SalesSection extends StatelessWidget {
  const _SalesSection({required this.report, required this.currency});

  final SalesReport report;
  final String currency;

  @override
  Widget build(BuildContext context) {
    return _ReportPanel(
      title: 'Sales performance',
      subtitle: 'Completed sales within the selected period',
      children: [
        _MetricGrid(
          items: [
            _MetricData(
              label: 'Revenue',
              value: _money(currency, report.revenue),
              icon: Icons.trending_up_rounded,
              tone: AppColors.accent,
            ),
            _MetricData(
              label: 'Transactions',
              value: report.saleCount.toString(),
              icon: Icons.receipt_long_outlined,
              tone: AppColors.blue,
            ),
            _MetricData(
              label: 'Average sale',
              value: _money(currency, report.averageSaleValue),
              icon: Icons.show_chart_rounded,
              tone: AppColors.amber,
            ),
            _MetricData(
              label: 'Payments collected',
              value: _money(currency, report.paymentsCollected),
              icon: Icons.payments_outlined,
              tone: AppColors.accent,
            ),
            _MetricData(
              label: 'Outstanding on these sales',
              value: _money(currency, report.outstandingBalance),
              icon: Icons.pending_actions_outlined,
              tone: AppColors.red,
            ),
            _MetricData(
              label: 'Discounts',
              value: _money(currency, report.discounts),
              icon: Icons.discount_outlined,
              tone: AppColors.blue,
            ),
          ],
        ),
        const SizedBox(height: 22),
        const _PanelSubheading(
          title: 'Top-selling products',
          subtitle: 'Ranked by recorded sales revenue',
        ),
        const SizedBox(height: 8),
        if (report.topProducts.isEmpty)
          const _InlineReportEmpty(message: 'No product sales in this period.')
        else
          ...report.topProducts.asMap().entries.map((entry) {
            final index = entry.key;
            final product = entry.value;
            return _RankedProductRow(
              rank: index + 1,
              product: product,
              currency: currency,
              isLast: index == report.topProducts.length - 1,
            );
          }),
      ],
    );
  }
}

class _PurchasesSection extends StatelessWidget {
  const _PurchasesSection({required this.report, required this.currency});

  final PurchasesReport report;
  final String currency;

  @override
  Widget build(BuildContext context) {
    return _ReportPanel(
      title: 'Purchasing',
      subtitle: 'Purchase orders and supplier payments',
      children: [
        _MetricGrid(
          items: [
            _MetricData(
              label: 'Order value',
              value: _money(currency, report.orderValue),
              icon: Icons.shopping_bag_outlined,
              tone: AppColors.blue,
            ),
            _MetricData(
              label: 'Orders',
              value: report.orderCount.toString(),
              icon: Icons.receipt_long_outlined,
              tone: AppColors.accent,
            ),
            _MetricData(
              label: 'Open orders',
              value: report.openOrders.toString(),
              icon: Icons.pending_actions_outlined,
              tone: AppColors.amber,
            ),
            _MetricData(
              label: 'Payments made',
              value: _money(currency, report.paymentsMade),
              icon: Icons.payments_outlined,
              tone: AppColors.accent,
            ),
            _MetricData(
              label: 'Outstanding on these orders',
              value: _money(currency, report.outstandingBalance),
              icon: Icons.account_balance_wallet_outlined,
              tone: AppColors.red,
            ),
            _MetricData(
              label: 'Cancelled orders',
              value: report.cancelledOrders.toString(),
              icon: Icons.remove_shopping_cart_outlined,
              tone: AppColors.muted,
            ),
          ],
        ),
      ],
    );
  }
}

class _InventorySection extends StatelessWidget {
  const _InventorySection({required this.report});

  final InventoryReport report;

  @override
  Widget build(BuildContext context) {
    return _ReportPanel(
      title: 'Inventory activity',
      subtitle: 'Current stock snapshot and movements during the period',
      children: [
        _MetricGrid(
          items: [
            _MetricData(
              label: 'Stock lines',
              value: report.stockLines.toString(),
              icon: Icons.inventory_2_outlined,
              tone: AppColors.blue,
            ),
            _MetricData(
              label: 'Total units',
              value: report.totalUnits,
              icon: Icons.widgets_outlined,
              tone: AppColors.accent,
            ),
            _MetricData(
              label: 'Low-stock lines',
              value: report.lowStockLines.toString(),
              icon: Icons.warning_amber_rounded,
              tone: AppColors.amber,
            ),
          ],
        ),
        const SizedBox(height: 20),
        const _PanelSubheading(
          title: 'Movement breakdown',
          subtitle: 'Stock movement records grouped by type',
        ),
        const SizedBox(height: 8),
        if (report.movements.isEmpty)
          const _InlineReportEmpty(
            message: 'No inventory movements in this period.',
          )
        else
          ...report.movements.asMap().entries.map((entry) {
            final movement = entry.value;
            return _MovementRow(
              movement: movement,
              isLast: entry.key == report.movements.length - 1,
            );
          }),
        if (report.asOf != null) ...[
          const SizedBox(height: 10),
          Text(
            'Current stock snapshot: ${_formatTimestamp(report.asOf!)}',
            style: const TextStyle(color: AppColors.muted, fontSize: 10),
          ),
        ],
      ],
    );
  }
}

class _ReportPanel extends StatelessWidget {
  const _ReportPanel({
    required this.title,
    required this.subtitle,
    required this.children,
  });

  final String title;
  final String subtitle;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(19),
      decoration: BoxDecoration(
        color: AppColors.surface,
        border: Border.all(color: AppColors.line),
        borderRadius: BorderRadius.circular(19),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            title,
            style: const TextStyle(
              color: AppColors.ink,
              fontSize: 16,
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: 4),
          Text(
            subtitle,
            style: const TextStyle(color: AppColors.muted, fontSize: 11),
          ),
          const SizedBox(height: 18),
          ...children,
        ],
      ),
    );
  }
}

class _MetricData {
  const _MetricData({
    required this.label,
    required this.value,
    required this.icon,
    required this.tone,
  });

  final String label;
  final String value;
  final IconData icon;
  final Color tone;
}

class _MetricGrid extends StatelessWidget {
  const _MetricGrid({required this.items});

  final List<_MetricData> items;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, constraints) {
        final columns = constraints.maxWidth >= 900
            ? 3
            : constraints.maxWidth >= 560
            ? 3
            : 2;
        const spacing = 10.0;
        final width =
            (constraints.maxWidth - spacing * (columns - 1)) / columns;

        return Wrap(
          spacing: spacing,
          runSpacing: spacing,
          children: items
              .map(
                (item) => SizedBox(
                  width: width,
                  child: _MetricTile(item: item),
                ),
              )
              .toList(growable: false),
        );
      },
    );
  }
}

class _MetricTile extends StatelessWidget {
  const _MetricTile({required this.item});

  final _MetricData item;

  @override
  Widget build(BuildContext context) {
    return Container(
      constraints: const BoxConstraints(minHeight: 112),
      padding: const EdgeInsets.all(13),
      decoration: BoxDecoration(
        color: AppColors.canvas,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: AppColors.line),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(item.icon, color: item.tone, size: 18),
          const SizedBox(height: 11),
          Text(
            item.label,
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
            style: const TextStyle(
              color: AppColors.muted,
              fontSize: 10,
              fontWeight: FontWeight.w600,
            ),
          ),
          const SizedBox(height: 5),
          Text(
            item.value,
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
            style: const TextStyle(
              color: AppColors.ink,
              fontSize: 16,
              fontWeight: FontWeight.w800,
              letterSpacing: -0.4,
            ),
          ),
        ],
      ),
    );
  }
}

class _PanelSubheading extends StatelessWidget {
  const _PanelSubheading({required this.title, required this.subtitle});

  final String title;
  final String subtitle;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          title,
          style: const TextStyle(
            color: AppColors.ink,
            fontSize: 13,
            fontWeight: FontWeight.w800,
          ),
        ),
        const SizedBox(height: 3),
        Text(
          subtitle,
          style: const TextStyle(color: AppColors.muted, fontSize: 10),
        ),
      ],
    );
  }
}

class _RankedProductRow extends StatelessWidget {
  const _RankedProductRow({
    required this.rank,
    required this.product,
    required this.currency,
    required this.isLast,
  });

  final int rank;
  final ReportTopProduct product;
  final String currency;
  final bool isLast;

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(vertical: 10),
          child: Row(
            children: [
              Container(
                width: 27,
                height: 27,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: AppColors.accentLight,
                  borderRadius: BorderRadius.circular(9),
                ),
                child: Text(
                  '$rank',
                  style: const TextStyle(
                    color: AppColors.accent,
                    fontSize: 11,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      product.productName,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        color: AppColors.ink,
                        fontSize: 11,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    const SizedBox(height: 3),
                    Text(
                      '${product.quantitySold} quantity sold',
                      style: const TextStyle(
                        color: AppColors.muted,
                        fontSize: 10,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 8),
              Text(
                _money(currency, product.revenue),
                style: const TextStyle(
                  color: AppColors.ink,
                  fontSize: 11,
                  fontWeight: FontWeight.w800,
                ),
              ),
            ],
          ),
        ),
        if (!isLast) const Divider(height: 1, color: AppColors.line),
      ],
    );
  }
}

class _MovementRow extends StatelessWidget {
  const _MovementRow({required this.movement, required this.isLast});

  final InventoryMovementSummary movement;
  final bool isLast;

  @override
  Widget build(BuildContext context) {
    final label = movement.type
        .split('_')
        .map(
          (part) => part.isEmpty
              ? part
              : '${part[0].toUpperCase()}${part.substring(1)}',
        )
        .join(' ');

    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(vertical: 10),
          child: Row(
            children: [
              const Icon(
                Icons.swap_horiz_rounded,
                color: AppColors.accent,
                size: 18,
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  label,
                  style: const TextStyle(
                    color: AppColors.ink,
                    fontSize: 11,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
              Text(
                '${movement.count} records',
                style: const TextStyle(color: AppColors.muted, fontSize: 10),
              ),
              const SizedBox(width: 10),
              Text(
                movement.quantity,
                style: const TextStyle(
                  color: AppColors.ink,
                  fontSize: 11,
                  fontWeight: FontWeight.w800,
                ),
              ),
            ],
          ),
        ),
        if (!isLast) const Divider(height: 1, color: AppColors.line),
      ],
    );
  }
}

class _InlineReportEmpty extends StatelessWidget {
  const _InlineReportEmpty({required this.message});

  final String message;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 16),
      child: Text(
        message,
        style: const TextStyle(color: AppColors.muted, fontSize: 11),
      ),
    );
  }
}

class _ReportsLoading extends StatelessWidget {
  const _ReportsLoading();

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.symmetric(vertical: 38),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(19),
        border: Border.all(color: AppColors.line),
      ),
      child: const Column(
        children: [
          CircularProgressIndicator(color: AppColors.accent),
          SizedBox(height: 15),
          Text(
            'Loading your business reports...',
            style: TextStyle(
              color: AppColors.muted,
              fontSize: 12,
              fontWeight: FontWeight.w600,
            ),
          ),
        ],
      ),
    );
  }
}

class _ReportErrorCard extends StatelessWidget {
  const _ReportErrorCard({required this.message, required this.onRetry});

  final String message;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(22),
      decoration: BoxDecoration(
        color: AppColors.surface,
        border: Border.all(color: AppColors.line),
        borderRadius: BorderRadius.circular(19),
      ),
      child: Column(
        children: [
          const Icon(
            Icons.cloud_off_outlined,
            color: AppColors.muted,
            size: 30,
          ),
          const SizedBox(height: 12),
          const Text(
            'Could not load reports',
            style: TextStyle(
              color: AppColors.ink,
              fontSize: 15,
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: 6),
          Text(
            message,
            textAlign: TextAlign.center,
            style: const TextStyle(
              color: AppColors.muted,
              fontSize: 11,
              height: 1.5,
            ),
          ),
          const SizedBox(height: 14),
          OutlinedButton.icon(
            onPressed: onRetry,
            icon: const Icon(Icons.refresh_rounded, size: 17),
            label: const Text('Try again'),
          ),
        ],
      ),
    );
  }
}

class _ReportsMessage extends StatelessWidget {
  const _ReportsMessage({
    required this.icon,
    required this.title,
    required this.message,
    this.loading = false,
  });

  final IconData icon;
  final String title;
  final String message;
  final bool loading;
  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.canvas,
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: Container(
              width: double.infinity,
              constraints: const BoxConstraints(maxWidth: 460),
              padding: const EdgeInsets.all(25),
              decoration: BoxDecoration(
                color: AppColors.surface,
                border: Border.all(color: AppColors.line),
                borderRadius: BorderRadius.circular(20),
              ),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  if (loading)
                    const CircularProgressIndicator(color: AppColors.accent)
                  else
                    Icon(icon, color: AppColors.muted, size: 34),
                  const SizedBox(height: 14),
                  Text(
                    title,
                    textAlign: TextAlign.center,
                    style: const TextStyle(
                      color: AppColors.ink,
                      fontSize: 17,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                  const SizedBox(height: 7),
                  Text(
                    message,
                    textAlign: TextAlign.center,
                    style: const TextStyle(
                      color: AppColors.muted,
                      fontSize: 12,
                      height: 1.5,
                    ),
                  ),
                  if (title == 'Choose a workspace') ...[
                    const SizedBox(height: 16),
                    OutlinedButton(
                      onPressed: () => context.go('/business/select'),
                      child: const Text('Choose workspace'),
                    ),
                  ],
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

String _money(String currency, String amount) {
  final parsed = double.tryParse(amount) ?? 0;
  final fixed = parsed.toStringAsFixed(2);
  final parts = fixed.split('.');
  final digits = parts.first;
  final grouped = StringBuffer();

  for (var index = 0; index < digits.length; index++) {
    if (index > 0 && (digits.length - index) % 3 == 0) {
      grouped.write(',');
    }
    grouped.write(digits[index]);
  }

  return '$currency ${grouped.toString()}.${parts.last}';
}

String _formatTimestamp(String value) {
  final parsed = DateTime.tryParse(value);
  if (parsed == null) return value;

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

  final local = parsed.toLocal();
  return '${local.day} ${months[local.month - 1]} ${local.year}';
}
