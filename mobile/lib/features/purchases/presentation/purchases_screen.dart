import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../../app/theme/app_theme.dart';
import '../../auth/application/auth_controller.dart';
import '../../auth/domain/business.dart';
import '../application/purchases_providers.dart';
import '../data/purchases_repository.dart';
import '../domain/purchase.dart';
import 'new_purchase_screen.dart';
import 'purchase_details_screen.dart';

class PurchasesScreen extends ConsumerWidget {
  const PurchasesScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final auth = ref.watch(authControllerProvider);
    return auth.when(
      loading: () => const _PurchaseScaffold(
        child: Center(child: CircularProgressIndicator()),
      ),
      error: (_, _) => const _PurchaseScaffold(
        child: _PurchaseMessage(
          title: 'Session unavailable',
          message: 'Your business session could not be loaded.',
        ),
      ),
      data: (state) {
        final business = state.selectedBusiness;
        if (business == null) {
          return const _PurchaseScaffold(
            child: _PurchaseMessage(
              title: 'No workspace selected',
              message: 'Select a business workspace to manage purchases.',
            ),
          );
        }
        if (!business.hasPermission('purchases.view')) {
          return const _PurchaseScaffold(
            child: _PurchaseMessage(
              title: 'Purchases access unavailable',
              message:
                  'Your business role does not include purchase visibility.',
            ),
          );
        }
        return _PurchasesContent(business: business);
      },
    );
  }
}

class _PurchasesContent extends ConsumerStatefulWidget {
  const _PurchasesContent({required this.business});
  final Business business;

  @override
  ConsumerState<_PurchasesContent> createState() => _PurchasesContentState();
}

class _PurchasesContentState extends ConsumerState<_PurchasesContent> {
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
    final query = PurchaseQuery(
      businessId: widget.business.id,
      page: _page,
      search: _search,
      status: _status,
      paymentStatus: _paymentStatus,
    );
    final purchasesAsync = ref.watch(purchasesPageProvider(query));
    final canCreate = widget.business.hasPermission('purchases.create');

    return _PurchaseScaffold(
      child: LayoutBuilder(
        builder: (context, constraints) {
          final compact = constraints.maxWidth < 720;
          return Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Wrap(
                spacing: 16,
                runSpacing: 12,
                alignment: WrapAlignment.spaceBetween,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  const Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'BUSINESS OPERATIONS  /  PROCUREMENT',
                        style: TextStyle(
                          color: AppColors.accent,
                          fontSize: 10,
                          fontWeight: FontWeight.w800,
                          letterSpacing: 1.4,
                        ),
                      ),
                      SizedBox(height: 8),
                      Text(
                        'Purchases',
                        style: TextStyle(
                          color: AppColors.ink,
                          fontSize: 32,
                          fontWeight: FontWeight.w800,
                          letterSpacing: -0.8,
                        ),
                      ),
                      SizedBox(height: 5),
                      Text(
                        'Manage purchase orders, receiving and supplier payments.',
                        style: TextStyle(color: AppColors.muted, fontSize: 12),
                      ),
                    ],
                  ),
                  if (canCreate)
                    FilledButton.icon(
                      onPressed: () async {
                        final created = await Navigator.of(context).push<bool>(
                          MaterialPageRoute(
                            builder: (_) => NewPurchaseScreen(
                              businessId: widget.business.id,
                              currency: widget.business.currency ?? 'NGN',
                            ),
                          ),
                        );
                        if (created == true) {
                          ref.invalidate(purchasesPageProvider);
                        }
                      },
                      icon: const Icon(Icons.add_rounded),
                      label: const Text('New purchase order'),
                    ),
                ],
              ),
              const SizedBox(height: 20),
              _PurchaseFilters(
                compact: compact,
                controller: _searchController,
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
              const SizedBox(height: 14),
              Expanded(
                child: purchasesAsync.when(
                  loading: () => const Center(
                    child: CircularProgressIndicator(color: AppColors.accent),
                  ),
                  error: (error, _) => _PurchaseMessage(
                    title: 'Could not load purchases',
                    message: purchasesErrorMessage(error),
                    action: TextButton.icon(
                      onPressed: () =>
                          ref.invalidate(purchasesPageProvider(query)),
                      icon: const Icon(Icons.refresh_rounded),
                      label: const Text('Try again'),
                    ),
                  ),
                  data: (page) {
                    if (page.items.isEmpty) {
                      return const _PurchaseMessage(
                        title: 'No purchase orders yet',
                        message: 'Create a purchase order to track supplier orders, deliveries and payments.',
                      );
                    }
                    return Column(
                      children: [
                        Align(
                          alignment: Alignment.centerLeft,
                          child: Text(
                            '${page.total} purchase order${page.total == 1 ? '' : 's'}',
                            style: const TextStyle(
                              color: AppColors.muted,
                              fontSize: 12,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ),
                        const SizedBox(height: 9),
                        Expanded(
                          child: ListView.separated(
                            itemCount: page.items.length,
                            separatorBuilder: (_, _) =>
                                const SizedBox(height: 9),
                            itemBuilder: (context, index) {
                              final purchase = page.items[index];
                              return _PurchaseTile(
                                purchase: purchase,
                                onTap: () async {
                                  await Navigator.of(context).push<void>(
                                    MaterialPageRoute(
                                      builder: (_) => PurchaseDetailsScreen(
                                        businessId: widget.business.id,
                                        purchaseId: purchase.id,
                                        currency:
                                            widget.business.currency ?? 'NGN',
                                      ),
                                    ),
                                  );
                                  ref.invalidate(purchasesPageProvider);
                                },
                              );
                            },
                          ),
                        ),
                        if (page.lastPage > 1)
                          Padding(
                            padding: const EdgeInsets.only(top: 10),
                            child: Row(
                              mainAxisAlignment: MainAxisAlignment.center,
                              children: [
                                IconButton(
                                  onPressed: page.currentPage > 1
                                      ? () => setState(() => _page--)
                                      : null,
                                  icon: const Icon(Icons.chevron_left_rounded),
                                ),
                                Text(
                                  'Page ${page.currentPage} of ${page.lastPage}',
                                  style: const TextStyle(
                                    color: AppColors.muted,
                                    fontSize: 12,
                                  ),
                                ),
                                IconButton(
                                  onPressed: page.currentPage < page.lastPage
                                      ? () => setState(() => _page++)
                                      : null,
                                  icon: const Icon(Icons.chevron_right_rounded),
                                ),
                              ],
                            ),
                          ),
                      ],
                    );
                  },
                ),
              ),
            ],
          );
        },
      ),
    );
  }
}

class _PurchaseFilters extends StatelessWidget {
  const _PurchaseFilters({
    required this.compact,
    required this.controller,
    required this.status,
    required this.paymentStatus,
    required this.onSearch,
    required this.onStatus,
    required this.onPaymentStatus,
  });

  final bool compact;
  final TextEditingController controller;
  final String? status;
  final String? paymentStatus;
  final ValueChanged<String> onSearch;
  final ValueChanged<String?> onStatus;
  final ValueChanged<String?> onPaymentStatus;

  @override
  Widget build(BuildContext context) {
    final width = compact ? double.infinity : 210.0;
    return Container(
      padding: const EdgeInsets.all(13),
      decoration: BoxDecoration(
        color: AppColors.surface,
        border: Border.all(color: AppColors.line),
        borderRadius: BorderRadius.circular(15),
      ),
      child: Wrap(
        spacing: 10,
        runSpacing: 10,
        crossAxisAlignment: WrapCrossAlignment.center,
        children: [
          SizedBox(
            width: compact ? double.infinity : 330,
            child: TextField(
              controller: controller,
              textInputAction: TextInputAction.search,
              onSubmitted: onSearch,
              decoration: InputDecoration(
                hintText: 'Search purchase number or supplier',
                prefixIcon: const Icon(Icons.search_rounded, size: 19),
                suffixIcon: IconButton(
                  tooltip: 'Search purchases',
                  onPressed: () => onSearch(controller.text),
                  icon: const Icon(Icons.arrow_forward_rounded, size: 18),
                ),
                filled: true,
                fillColor: AppColors.canvas,
                border: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(11),
                  borderSide: BorderSide.none,
                ),
                enabledBorder: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(11),
                  borderSide: const BorderSide(color: AppColors.line),
                ),
              ),
            ),
          ),
          SizedBox(
            width: width,
            child: DropdownButtonFormField<String>(
              initialValue: status,
              isExpanded: true,
              decoration: _filterDecoration('Order status'),
              items: const [
                DropdownMenuItem(
                  value: null,
                  child: Text('All order statuses'),
                ),
                DropdownMenuItem(value: 'ordered', child: Text('Ordered')),
                DropdownMenuItem(
                  value: 'partially_received',
                  child: Text('Partially received'),
                ),
                DropdownMenuItem(value: 'received', child: Text('Received')),
                DropdownMenuItem(value: 'cancelled', child: Text('Cancelled')),
              ],
              onChanged: onStatus,
            ),
          ),
          SizedBox(
            width: width,
            child: DropdownButtonFormField<String>(
              initialValue: paymentStatus,
              isExpanded: true,
              decoration: _filterDecoration('Payment status'),
              items: const [
                DropdownMenuItem(
                  value: null,
                  child: Text('All payment statuses'),
                ),
                DropdownMenuItem(value: 'unpaid', child: Text('Unpaid')),
                DropdownMenuItem(
                  value: 'partially_paid',
                  child: Text('Partially paid'),
                ),
                DropdownMenuItem(value: 'paid', child: Text('Paid')),
              ],
              onChanged: onPaymentStatus,
            ),
          ),
        ],
      ),
    );
  }
}

class _PurchaseTile extends StatelessWidget {
  const _PurchaseTile({required this.purchase, required this.onTap});
  final PurchaseRecord purchase;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: AppColors.surface,
      borderRadius: BorderRadius.circular(14),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(14),
        child: Container(
          padding: const EdgeInsets.all(15),
          decoration: BoxDecoration(
            border: Border.all(color: AppColors.line),
            borderRadius: BorderRadius.circular(14),
          ),
          child: LayoutBuilder(
            builder: (context, constraints) {
              final amount = _purchaseMoney(
                purchase.totalAmount,
                purchase.currency,
              );
              return Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Wrap(
                    spacing: 10,
                    runSpacing: 7,
                    alignment: WrapAlignment.spaceBetween,
                    children: [
                      Text(
                        purchase.purchaseNumber,
                        style: const TextStyle(
                          color: AppColors.ink,
                          fontWeight: FontWeight.w800,
                          fontSize: 15,
                        ),
                      ),
                      _StatusPill(
                        label: _statusLabel(purchase.status),
                        positive: purchase.status == 'received',
                        neutral: purchase.status == 'cancelled',
                      ),
                    ],
                  ),
                  const SizedBox(height: 7),
                  Text(
                    purchase.supplierName,
                    style: const TextStyle(
                      color: AppColors.muted,
                      fontSize: 12,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                  const SizedBox(height: 11),
                  Wrap(
                    spacing: 18,
                    runSpacing: 8,
                    children: [
                      _MetaText(
                        label: 'ORDERED',
                        value: _dateLabel(purchase.orderDate),
                      ),
                      _MetaText(label: 'TOTAL', value: amount),
                      _MetaText(
                        label: 'PAYMENT',
                        value: _statusLabel(purchase.paymentStatus),
                      ),
                      _MetaText(
                        label: 'BALANCE',
                        value: _purchaseMoney(
                          purchase.balanceDue,
                          purchase.currency,
                        ),
                      ),
                    ],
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
  const _StatusPill({
    required this.label,
    this.positive = false,
    this.neutral = false,
  });
  final String label;
  final bool positive;
  final bool neutral;

  @override
  Widget build(BuildContext context) {
    final color = positive
        ? AppColors.accent
        : neutral
        ? AppColors.muted
        : AppColors.accent;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.10),
        borderRadius: BorderRadius.circular(30),
      ),
      child: Text(
        label,
        style: TextStyle(
          color: color,
          fontSize: 10,
          fontWeight: FontWeight.w800,
        ),
      ),
    );
  }
}

class _MetaText extends StatelessWidget {
  const _MetaText({required this.label, required this.value});
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Text(
        label,
        style: const TextStyle(
          color: AppColors.muted,
          fontSize: 9,
          fontWeight: FontWeight.w800,
          letterSpacing: 0.7,
        ),
      ),
      const SizedBox(height: 3),
      Text(
        value,
        style: const TextStyle(
          color: AppColors.ink,
          fontSize: 12,
          fontWeight: FontWeight.w700,
        ),
      ),
    ],
  );
}

class _PurchaseScaffold extends StatelessWidget {
  const _PurchaseScaffold({required this.child});
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.canvas,
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(22, 24, 22, 20),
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

class _PurchaseMessage extends StatelessWidget {
  const _PurchaseMessage({
    required this.title,
    required this.message,
    this.action,
  });
  final String title;
  final String message;
  final Widget? action;

  @override
  Widget build(BuildContext context) => Center(
    child: Padding(
      padding: const EdgeInsets.all(24),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Icon(
            Icons.shopping_cart_outlined,
            size: 38,
            color: AppColors.muted,
          ),
          const SizedBox(height: 12),
          Text(
            title,
            textAlign: TextAlign.center,
            style: const TextStyle(
              color: AppColors.ink,
              fontWeight: FontWeight.w800,
              fontSize: 17,
            ),
          ),
          const SizedBox(height: 7),
          Text(
            message,
            textAlign: TextAlign.center,
            style: const TextStyle(color: AppColors.muted, fontSize: 12),
          ),
          if (action != null) ...[const SizedBox(height: 12), action!],
        ],
      ),
    ),
  );
}

InputDecoration _filterDecoration(String label) => InputDecoration(
  labelText: label,
  filled: true,
  fillColor: AppColors.canvas,
  isDense: true,
  contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 14),
  border: OutlineInputBorder(
    borderRadius: BorderRadius.circular(11),
    borderSide: BorderSide.none,
  ),
  enabledBorder: OutlineInputBorder(
    borderRadius: BorderRadius.circular(11),
    borderSide: const BorderSide(color: AppColors.line),
  ),
);

String _statusLabel(String value) => switch (value) {
  'partially_received' => 'Partially received',
  'partially_paid' => 'Partially paid',
  'ordered' => 'Ordered',
  'received' => 'Received',
  'cancelled' => 'Cancelled',
  'unpaid' => 'Unpaid',
  'paid' => 'Paid',
  _ => value.replaceAll('_', ' '),
};

String _dateLabel(DateTime? value) {
  if (value == null) return 'â€”';
  return '${value.day.toString().padLeft(2, '0')}/${value.month.toString().padLeft(2, '0')}/${value.year}';
}

String _purchaseMoney(String amount, String currency) {
  final parts = amount.split('.');
  final whole = parts.first.replaceAllMapped(
    RegExp(r'\B(?=(\d{3})+(?!\d))'),
    (_) => ',',
  );
  final decimals = (parts.length > 1 ? parts[1] : '00').padRight(2, '0');
  final symbol = switch (currency.toUpperCase()) {
    'NGN' => '\u20A6',
    'USD' => r'$',
    'GBP' => '\u00A3',
    'EUR' => '\u20AC',
    _ => '$currency ',
  };
  return '$symbol$whole.${decimals.substring(0, 2)}';
}
