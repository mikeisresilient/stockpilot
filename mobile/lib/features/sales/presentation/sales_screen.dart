import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../../app/theme/app_theme.dart';
import '../../auth/application/auth_controller.dart';
import '../../auth/domain/business.dart';
import '../application/sales_providers.dart';
import '../data/sales_repository.dart';
import '../domain/sale.dart';
import 'sale_checkout_screen.dart';
import 'sale_details_screen.dart';
import 'sales_ui_helpers.dart';

class SalesScreen extends ConsumerWidget {
  const SalesScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final auth = ref.watch(authControllerProvider);

    return auth.when(
      loading: () => const _SalesScaffold(
        child: Center(child: CircularProgressIndicator()),
      ),
      error: (_, _) => const _SalesScaffold(
        child: _SalesMessage(
          icon: Icons.error_outline_rounded,
          title: 'Session unavailable',
          message: 'Your business session could not be loaded.',
        ),
      ),
      data: (state) {
        final business = state.selectedBusiness;

        if (business == null) {
          return const _SalesScaffold(
            child: _SalesMessage(
              icon: Icons.store_outlined,
              title: 'No workspace selected',
              message: 'Select a business workspace to view sales.',
            ),
          );
        }

        if (!business.hasPermission('sales.view_all') &&
            !business.hasPermission('sales.view_own')) {
          return const _SalesScaffold(
            child: _SalesMessage(
              icon: Icons.lock_outline_rounded,
              title: 'Sales access unavailable',
              message: 'Your business role does not include sales visibility.',
            ),
          );
        }

        return _SalesContent(business: business);
      },
    );
  }
}

class _SalesContent extends ConsumerStatefulWidget {
  const _SalesContent({required this.business});

  final Business business;

  @override
  ConsumerState<_SalesContent> createState() => _SalesContentState();
}

class _SalesContentState extends ConsumerState<_SalesContent> {
  final _searchController = TextEditingController();
  String _search = '';
  String? _status;
  String? _paymentStatus;
  int _page = 1;

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final query = SalesQuery(
      businessId: widget.business.id,
      page: _page,
      search: _search,
      status: _status,
      paymentStatus: _paymentStatus,
    );
    final salesAsync = ref.watch(salesPageProvider(query));
    final canCreate = widget.business.hasPermission('sales.create');

    return _SalesScaffold(
      child: LayoutBuilder(
        builder: (context, constraints) {
          final compact = constraints.maxWidth < 700;

          return Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Wrap(
                spacing: 14,
                runSpacing: 14,
                alignment: WrapAlignment.spaceBetween,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text(
                        'BUSINESS OPERATIONS  /  REVENUE',
                        style: TextStyle(
                          color: AppColors.accent,
                          fontSize: 10,
                          fontWeight: FontWeight.w800,
                          letterSpacing: 1.5,
                        ),
                      ),
                      const SizedBox(height: 9),
                      Text(
                        'Sales',
                        style: TextStyle(
                          color: AppColors.ink,
                          fontWeight: FontWeight.w800,
                          fontSize: compact ? 28 : 34,
                          letterSpacing: -1,
                        ),
                      ),
                      const SizedBox(height: 5),
                      const Text(
                        'Track transactions and manage customer payments.',
                        style: TextStyle(color: AppColors.muted, fontSize: 12),
                      ),
                    ],
                  ),
                  if (canCreate)
                    FilledButton.icon(
                      onPressed: () async {
                        await Navigator.of(context).push<void>(
                          MaterialPageRoute(
                            builder: (_) => SaleCheckoutScreen(
                              businessId: widget.business.id,
                              currency: widget.business.currency ?? 'NGN',
                            ),
                          ),
                        );
                        if (mounted) {
                          ref.invalidate(salesPageProvider(query));
                        }
                      },
                      icon: const Icon(Icons.add_rounded, size: 18),
                      label: const Text('New sale'),
                      style: FilledButton.styleFrom(
                        backgroundColor: AppColors.brand,
                        foregroundColor: Colors.white,
                        padding: const EdgeInsets.symmetric(
                          horizontal: 18,
                          vertical: 16,
                        ),
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(12),
                        ),
                      ),
                    ),
                ],
              ),
              const SizedBox(height: 24),
              _SalesFilters(
                searchController: _searchController,
                status: _status,
                paymentStatus: _paymentStatus,
                onSearch: (value) => setState(() {
                  _search = value.trim();
                  _page = 1;
                }),
                onStatus: (value) => setState(() {
                  _status = value;
                  _page = 1;
                }),
                onPaymentStatus: (value) => setState(() {
                  _paymentStatus = value;
                  _page = 1;
                }),
              ),
              const SizedBox(height: 18),
              Expanded(
                child: salesAsync.when(
                  loading: () => const Center(
                    child: CircularProgressIndicator(color: AppColors.accent),
                  ),
                  error: (error, _) => _SalesMessage(
                    icon: Icons.cloud_off_outlined,
                    title: 'Could not load sales',
                    message: salesErrorMessage(error),
                    actionLabel: 'Try again',
                    onAction: () => ref.invalidate(salesPageProvider(query)),
                  ),
                  data: (page) => RefreshIndicator(
                    color: AppColors.accent,
                    onRefresh: () async {
                      ref.invalidate(salesPageProvider(query));
                      try {
                        await ref.read(salesPageProvider(query).future);
                      } catch (_) {
                        // The provider error state gives the retry action.
                      }
                    },
                    child: page.items.isEmpty
                        ? ListView(
                            physics: const AlwaysScrollableScrollPhysics(),
                            children: const [
                              SizedBox(height: 90),
                              _SalesMessage(
                                icon: Icons.receipt_long_outlined,
                                title: 'No sales found',
                                message: 'Completed and pending transactions will appear here.',
                              ),
                            ],
                          )
                        : Column(
                            children: [
                              _SalesSummaryStrip(total: page.total),
                              const SizedBox(height: 12),
                              Expanded(
                                child: ListView.separated(
                                  physics:
                                      const AlwaysScrollableScrollPhysics(),
                                  itemCount: page.items.length,
                                  separatorBuilder: (_, _) =>
                                      const SizedBox(height: 10),
                                  itemBuilder: (context, index) {
                                    final sale = page.items[index];
                                    return _SaleListCard(
                                      sale: sale,
                                      onTap: () async {
                                        await Navigator.of(context).push<void>(
                                          MaterialPageRoute(
                                            builder: (_) => SaleDetailsScreen(
                                              businessId: widget.business.id,
                                              saleId: sale.id,
                                              currency:
                                                  widget.business.currency ??
                                                  'NGN',
                                            ),
                                          ),
                                        );
                                        if (mounted) {
                                          ref.invalidate(
                                            salesPageProvider(query),
                                          );
                                        }
                                      },
                                    );
                                  },
                                ),
                              ),
                              const SizedBox(height: 12),
                              _PaginationBar(
                                currentPage: page.currentPage,
                                lastPage: page.lastPage,
                                onPrevious: page.currentPage > 1
                                    ? () => setState(
                                        () => _page = page.currentPage - 1,
                                      )
                                    : null,
                                onNext: page.currentPage < page.lastPage
                                    ? () => setState(
                                        () => _page = page.currentPage + 1,
                                      )
                                    : null,
                              ),
                            ],
                          ),
                  ),
                ),
              ),
            ],
          );
        },
      ),
    );
  }
}

class _SalesScaffold extends StatelessWidget {
  const _SalesScaffold({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.canvas,
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(22, 26, 22, 24),
          child: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 1320),
              child: child,
            ),
          ),
        ),
      ),
    );
  }
}

class _SalesFilters extends StatelessWidget {
  const _SalesFilters({
    required this.searchController,
    required this.status,
    required this.paymentStatus,
    required this.onSearch,
    required this.onStatus,
    required this.onPaymentStatus,
  });

  final TextEditingController searchController;
  final String? status;
  final String? paymentStatus;
  final ValueChanged<String> onSearch;
  final ValueChanged<String?> onStatus;
  final ValueChanged<String?> onPaymentStatus;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: AppColors.surface,
        border: Border.all(color: AppColors.line),
        borderRadius: BorderRadius.circular(16),
      ),
      child: LayoutBuilder(
        builder: (context, constraints) {
          final compact = constraints.maxWidth < 650;
          final search = SizedBox(
            width: compact ? constraints.maxWidth : 340,
            child: TextField(
              controller: searchController,
              textInputAction: TextInputAction.search,
              onSubmitted: onSearch,
              decoration: InputDecoration(
                hintText: 'Search sale number or customer',
                prefixIcon: const Icon(Icons.search_rounded, size: 19),
                suffixIcon: IconButton(
                  tooltip: 'Search sales',
                  onPressed: () => onSearch(searchController.text),
                  icon: const Icon(Icons.arrow_forward_rounded, size: 18),
                ),
                filled: true,
                fillColor: AppColors.canvas,
                contentPadding: const EdgeInsets.symmetric(vertical: 13),
                border: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(11),
                  borderSide: BorderSide.none,
                ),
              ),
            ),
          );
          final statusFilter = SizedBox(
            width: compact ? constraints.maxWidth : 160,
            child: DropdownButtonFormField<String?>(
              initialValue: status,
              isExpanded: true,
              decoration: _filterDecoration('Sale status'),
              items: const [
                DropdownMenuItem<String?>(
                  value: null,
                  child: Text('All sales'),
                ),
                DropdownMenuItem(value: 'completed', child: Text('Completed')),
                DropdownMenuItem(value: 'voided', child: Text('Voided')),
              ],
              onChanged: onStatus,
            ),
          );
          final paymentFilter = SizedBox(
            width: compact ? constraints.maxWidth : 180,
            child: DropdownButtonFormField<String?>(
              initialValue: paymentStatus,
              isExpanded: true,
              decoration: _filterDecoration('Payment status'),
              items: const [
                DropdownMenuItem<String?>(
                  value: null,
                  child: Text('All payments'),
                ),
                DropdownMenuItem(value: 'paid', child: Text('Paid')),
                DropdownMenuItem(
                  value: 'partially_paid',
                  child: Text('Partially paid'),
                ),
                DropdownMenuItem(value: 'unpaid', child: Text('Unpaid')),
              ],
              onChanged: onPaymentStatus,
            ),
          );

          return Wrap(
            spacing: 10,
            runSpacing: 10,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [search, statusFilter, paymentFilter],
          );
        },
      ),
    );
  }
}

InputDecoration _filterDecoration(String label) {
  return InputDecoration(
    labelText: label,
    filled: true,
    fillColor: AppColors.canvas,
    contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
    border: OutlineInputBorder(
      borderRadius: BorderRadius.circular(11),
      borderSide: BorderSide.none,
    ),
  );
}

class _SalesSummaryStrip extends StatelessWidget {
  const _SalesSummaryStrip({required this.total});

  final int total;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Text(
          '$total transaction${total == 1 ? '' : 's'}',
          style: const TextStyle(
            color: AppColors.muted,
            fontSize: 11,
            fontWeight: FontWeight.w700,
          ),
        ),
        const Spacer(),
        const Icon(
          Icons.cloud_done_outlined,
          color: AppColors.accent,
          size: 14,
        ),
        const SizedBox(width: 5),
        const Text(
          'LIVE RECORDS',
          style: TextStyle(
            color: AppColors.accent,
            fontSize: 9,
            fontWeight: FontWeight.w800,
            letterSpacing: 1,
          ),
        ),
      ],
    );
  }
}

class _SaleListCard extends StatelessWidget {
  const _SaleListCard({required this.sale, required this.onTap});

  final SaleRecord sale;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final paid = sale.paymentStatus == 'paid';
    final voided = sale.status == 'voided';
    final statusColor = voided
        ? AppColors.red
        : paid
        ? AppColors.accent
        : AppColors.amber;

    return Material(
      color: AppColors.surface,
      borderRadius: BorderRadius.circular(15),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(15),
        child: Container(
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            border: Border.all(color: AppColors.line),
            borderRadius: BorderRadius.circular(15),
          ),
          child: LayoutBuilder(
            builder: (context, constraints) {
              final compact = constraints.maxWidth < 500;
              final details = Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    sale.saleNumber,
                    style: const TextStyle(
                      color: AppColors.ink,
                      fontWeight: FontWeight.w800,
                      fontSize: 13,
                    ),
                  ),
                  const SizedBox(height: 5),
                  Text(
                    sale.customerName?.trim().isNotEmpty == true
                        ? sale.customerName!
                        : 'Walk-in customer',
                    style: const TextStyle(
                      color: AppColors.muted,
                      fontSize: 11,
                    ),
                  ),
                  const SizedBox(height: 7),
                  Text(
                    _saleDate(sale.soldAt),
                    style: const TextStyle(
                      color: AppColors.muted,
                      fontSize: 10,
                    ),
                  ),
                ],
              );
              final amount = Column(
                crossAxisAlignment: compact
                    ? CrossAxisAlignment.start
                    : CrossAxisAlignment.end,
                children: [
                  Text(
                    formatSaleMoney(sale.totalAmount, sale.currency),
                    style: const TextStyle(
                      color: AppColors.ink,
                      fontSize: 15,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                  const SizedBox(height: 7),
                  Wrap(
                    spacing: 6,
                    children: [
                      _StatusPill(
                        label: _humanize(sale.status),
                        color: voided ? AppColors.red : AppColors.blue,
                      ),
                      _StatusPill(
                        label: _humanize(sale.paymentStatus),
                        color: statusColor,
                      ),
                    ],
                  ),
                ],
              );

              if (compact) {
                return Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [details, const SizedBox(height: 12), amount],
                );
              }

              return Row(
                children: [
                  Container(
                    width: 42,
                    height: 42,
                    decoration: BoxDecoration(
                      color: AppColors.accentLight,
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: const Icon(
                      Icons.receipt_long_outlined,
                      color: AppColors.accent,
                      size: 20,
                    ),
                  ),
                  const SizedBox(width: 13),
                  Expanded(child: details),
                  const SizedBox(width: 12),
                  amount,
                  const SizedBox(width: 8),
                  const Icon(
                    Icons.chevron_right_rounded,
                    color: AppColors.muted,
                  ),
                ],
              );
            },
          ),
        ),
      ),
    );
  }
}

class _StatusPill extends StatelessWidget {
  const _StatusPill({required this.label, required this.color});

  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 5),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.10),
        borderRadius: BorderRadius.circular(7),
      ),
      child: Text(
        label,
        style: TextStyle(
          color: color,
          fontSize: 9,
          fontWeight: FontWeight.w800,
        ),
      ),
    );
  }
}

class _PaginationBar extends StatelessWidget {
  const _PaginationBar({
    required this.currentPage,
    required this.lastPage,
    required this.onPrevious,
    required this.onNext,
  });

  final int currentPage;
  final int lastPage;
  final VoidCallback? onPrevious;
  final VoidCallback? onNext;

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisAlignment: MainAxisAlignment.end,
      children: [
        Text(
          'Page $currentPage of $lastPage',
          style: const TextStyle(color: AppColors.muted, fontSize: 11),
        ),
        const SizedBox(width: 12),
        IconButton.outlined(
          onPressed: onPrevious,
          icon: const Icon(Icons.chevron_left_rounded),
          visualDensity: VisualDensity.compact,
        ),
        const SizedBox(width: 5),
        IconButton.outlined(
          onPressed: onNext,
          icon: const Icon(Icons.chevron_right_rounded),
          visualDensity: VisualDensity.compact,
        ),
      ],
    );
  }
}

class _SalesMessage extends StatelessWidget {
  const _SalesMessage({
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
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(icon, size: 38, color: AppColors.muted),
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
            if (actionLabel != null && onAction != null) ...[
              const SizedBox(height: 16),
              OutlinedButton(onPressed: onAction, child: Text(actionLabel!)),
            ],
          ],
        ),
      ),
    );
  }
}

String _saleDate(DateTime? value) {
  if (value == null) return 'Date unavailable';
  final date = value.toLocal();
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
  return '${date.day} ${months[date.month - 1]} ${date.year}';
}

String _humanize(String value) {
  return value
      .split('_')
      .map((part) {
        if (part.isEmpty) return part;
        return '${part[0].toUpperCase()}${part.substring(1)}';
      })
      .join(' ');
}
