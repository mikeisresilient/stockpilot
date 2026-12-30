import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../../app/theme/app_theme.dart';
import '../../auth/application/auth_controller.dart';
import '../application/purchases_providers.dart';
import '../data/purchases_repository.dart';
import '../domain/purchase.dart';

class PurchaseDetailsScreen extends ConsumerStatefulWidget {
  const PurchaseDetailsScreen({
    required this.businessId,
    required this.purchaseId,
    required this.currency,
    super.key,
  });

  final int businessId;
  final int purchaseId;
  final String currency;

  @override
  ConsumerState<PurchaseDetailsScreen> createState() =>
      _PurchaseDetailsScreenState();
}

class _PurchaseDetailsScreenState extends ConsumerState<PurchaseDetailsScreen> {
  bool _working = false;

  ({int businessId, int purchaseId}) get _key =>
      (businessId: widget.businessId, purchaseId: widget.purchaseId);

  void _invalidate() {
    ref.invalidate(purchaseDetailsProvider(_key));
    ref.invalidate(purchasesPageProvider);
  }

  void _message(String value) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(value)));
  }

  Future<void> _recordPayment(PurchaseRecord purchase) async {
    final amount = TextEditingController(text: purchase.balanceDue);
    final reference = TextEditingController();
    final notes = TextEditingController();
    var method = 'bank_transfer';

    final result = await showDialog<Map<String, String>>(
      context: context,
      builder: (dialogContext) => StatefulBuilder(
        builder: (context, setDialogState) => AlertDialog(
          title: const Text('Record supplier payment'),
          content: SizedBox(
            width: 380,
            child: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  DropdownButtonFormField<String>(
                    initialValue: method,
                    isExpanded: true,
                    decoration: _actionInput('Payment method'),
                    items: const [
                      DropdownMenuItem(value: 'cash', child: Text('Cash')),
                      DropdownMenuItem(
                        value: 'bank_transfer',
                        child: Text('Bank transfer'),
                      ),
                      DropdownMenuItem(value: 'card', child: Text('Card')),
                      DropdownMenuItem(
                        value: 'mobile_money',
                        child: Text('Mobile money'),
                      ),
                      DropdownMenuItem(value: 'other', child: Text('Other')),
                    ],
                    onChanged: (value) {
                      if (value != null) setDialogState(() => method = value);
                    },
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: amount,
                    keyboardType: const TextInputType.numberWithOptions(
                      decimal: true,
                    ),
                    decoration: _actionInput('Amount').copyWith(
                      helperText:
                          'Outstanding: ${_money(purchase.balanceDue, purchase.currency)}',
                    ),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: reference,
                    decoration: _actionInput('Reference (optional)'),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: notes,
                    maxLines: 2,
                    decoration: _actionInput('Notes (optional)'),
                  ),
                ],
              ),
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialogContext),
              child: const Text('Cancel'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(dialogContext, {
                'method': method,
                'amount': amount.text.trim(),
                'reference': reference.text.trim(),
                'notes': notes.text.trim(),
              }),
              child: const Text('Record payment'),
            ),
          ],
        ),
      ),
    );

    amount.dispose();
    reference.dispose();
    notes.dispose();
    if (result == null) return;

    if (!RegExp(r'^\d{1,12}(?:\.\d{1,2})?$').hasMatch(result['amount']!) ||
        double.tryParse(result['amount']!) == null ||
        double.parse(result['amount']!) <= 0) {
      _message('Enter a valid payment amount.');
      return;
    }

    setState(() => _working = true);
    try {
      await ref
          .read(purchasesRepositoryProvider)
          .recordPayment(
            businessId: widget.businessId,
            purchaseId: widget.purchaseId,
            method: result['method']!,
            amount: result['amount']!,
            reference: result['reference'],
            notes: result['notes'],
          );
      _invalidate();
      _message('Supplier payment recorded.');
    } catch (error) {
      _message(purchasesErrorMessage(error));
    } finally {
      if (mounted) setState(() => _working = false);
    }
  }

  Future<void> _receiveGoods(PurchaseRecord purchase) async {
    final catalog = await ref.read(
      purchaseCatalogProvider(widget.businessId).future,
    );
    if (!mounted) return;
    if (catalog.locations.isEmpty) {
      _message('Create a stock location before receiving goods.');
      return;
    }

    final outstandingItems = purchase.items
        .where((item) => item.outstandingQuantity > 0)
        .toList(growable: false);
    if (outstandingItems.isEmpty) {
      _message('All ordered quantities have already been received.');
      return;
    }

    final controllers = <int, TextEditingController>{
      for (final item in outstandingItems) item.id: TextEditingController(),
    };
    final reference = TextEditingController();
    final notes = TextEditingController();
    final defaultLocation = catalog.locations.where((item) => item.isDefault);
    var locationId = defaultLocation.isNotEmpty
        ? defaultLocation.first.id
        : catalog.locations.first.id;

    final result = await showDialog<Map<String, dynamic>>(
      context: context,
      builder: (dialogContext) => StatefulBuilder(
        builder: (context, setDialogState) => AlertDialog(
          title: const Text('Receive goods'),
          content: SizedBox(
            width: 460,
            child: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  DropdownButtonFormField<int>(
                    initialValue: locationId,
                    isExpanded: true,
                    decoration: _actionInput('Stock location'),
                    items: catalog.locations
                        .map(
                          (location) => DropdownMenuItem(
                            value: location.id,
                            child: Text(
                              location.name,
                              overflow: TextOverflow.ellipsis,
                            ),
                          ),
                        )
                        .toList(),
                    onChanged: (value) {
                      if (value != null) {
                        setDialogState(() => locationId = value);
                      }
                    },
                  ),
                  const SizedBox(height: 14),
                  ...outstandingItems.map(
                    (item) => Padding(
                      padding: const EdgeInsets.only(bottom: 10),
                      child: TextField(
                        controller: controllers[item.id],
                        keyboardType: const TextInputType.numberWithOptions(
                          decimal: true,
                        ),
                        decoration: _actionInput(
                          '${item.productName} (remaining ${item.outstandingQuantity.toStringAsFixed(3)} ${item.unit})',
                        ),
                      ),
                    ),
                  ),
                  TextField(
                    controller: reference,
                    decoration: _actionInput(
                      'Supplier delivery reference (optional)',
                    ),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: notes,
                    maxLines: 2,
                    decoration: _actionInput('Receipt notes (optional)'),
                  ),
                ],
              ),
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialogContext),
              child: const Text('Cancel'),
            ),
            FilledButton(
              onPressed: () {
                final items = <Map<String, dynamic>>[];
                for (final item in outstandingItems) {
                  final value = controllers[item.id]!.text.trim();
                  if (value.isEmpty) continue;
                  items.add({'purchase_item_id': item.id, 'quantity': value});
                }
                Navigator.pop(dialogContext, {
                  'location_id': locationId,
                  'items': items,
                  'reference': reference.text.trim(),
                  'notes': notes.text.trim(),
                });
              },
              child: const Text('Confirm receipt'),
            ),
          ],
        ),
      ),
    );

    for (final controller in controllers.values) {
      controller.dispose();
    }
    reference.dispose();
    notes.dispose();
    if (result == null) return;

    final lines = result['items'] as List<Map<String, dynamic>>;
    if (lines.isEmpty) {
      _message('Enter a quantity for at least one product.');
      return;
    }
    for (final line in lines) {
      final value = line['quantity'] as String;
      if (!RegExp(r'^\d{1,11}(?:\.\d{1,3})?$').hasMatch(value) ||
          double.tryParse(value) == null ||
          double.parse(value) <= 0) {
        _message(
          'Enter valid positive quantities with up to three decimal places.',
        );
        return;
      }
      final item = outstandingItems.firstWhere(
        (entry) => entry.id == line['purchase_item_id'],
      );
      if (double.parse(value) > item.outstandingQuantity) {
        _message(
          'Received quantity cannot exceed the remaining ordered quantity.',
        );
        return;
      }
    }

    setState(() => _working = true);
    try {
      await ref
          .read(purchasesRepositoryProvider)
          .recordReceipt(
            businessId: widget.businessId,
            purchaseId: widget.purchaseId,
            locationId: result['location_id'] as int,
            items: lines,
            deliveryReference: result['reference'] as String?,
            notes: result['notes'] as String?,
          );
      _invalidate();
      _message('Goods receipt recorded and stock updated.');
    } catch (error) {
      _message(purchasesErrorMessage(error));
    } finally {
      if (mounted) setState(() => _working = false);
    }
  }

  Future<void> _cancelPurchase(PurchaseRecord purchase) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Cancel purchase order?'),
        content: const Text(
          'This will mark the order as cancelled. Orders with received goods or recorded supplier payments cannot be cancelled.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: const Text('Keep order'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialogContext, true),
            child: const Text('Cancel order'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;

    setState(() => _working = true);
    try {
      await ref
          .read(purchasesRepositoryProvider)
          .cancelPurchase(
            businessId: widget.businessId,
            purchaseId: widget.purchaseId,
          );
      _invalidate();
      _message('Purchase order cancelled.');
    } catch (error) {
      _message(purchasesErrorMessage(error));
    } finally {
      if (mounted) setState(() => _working = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = ref.watch(authControllerProvider);
    final purchaseAsync = ref.watch(purchaseDetailsProvider(_key));
    return Scaffold(
      backgroundColor: AppColors.canvas,
      appBar: AppBar(
        backgroundColor: AppColors.canvas,
        surfaceTintColor: Colors.transparent,
        title: const Text(
          'Purchase details',
          style: TextStyle(color: AppColors.ink, fontWeight: FontWeight.w800),
        ),
      ),
      body: auth.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (_, _) => const Center(child: Text('Session unavailable.')),
        data: (state) {
          final business = state.selectedBusiness;
          final canCreate = business?.hasPermission('purchases.create') == true;
          final canReceive =
              business?.hasPermission('purchases.receive') == true;
          final canCancel = business?.hasPermission('purchases.cancel') == true;
          return purchaseAsync.when(
            loading: () => const Center(child: CircularProgressIndicator()),
            error: (error, _) => Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      purchasesErrorMessage(error),
                      textAlign: TextAlign.center,
                    ),
                    TextButton(
                      onPressed: () =>
                          ref.invalidate(purchaseDetailsProvider(_key)),
                      child: const Text('Try again'),
                    ),
                  ],
                ),
              ),
            ),
            data: (purchase) => _buildDetails(
              purchase,
              canCreate: canCreate,
              canReceive: canReceive,
              canCancel: canCancel,
            ),
          );
        },
      ),
    );
  }

  Widget _buildDetails(
    PurchaseRecord purchase, {
    required bool canCreate,
    required bool canReceive,
    required bool canCancel,
  }) {
    return SingleChildScrollView(
      padding: const EdgeInsets.fromLTRB(18, 14, 18, 28),
      child: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 920),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              _Panel(
                title: purchase.purchaseNumber,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      purchase.supplierName,
                      style: const TextStyle(
                        color: AppColors.ink,
                        fontWeight: FontWeight.w800,
                        fontSize: 18,
                      ),
                    ),
                    const SizedBox(height: 10),
                    Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: [
                        _Tag(_label(purchase.status)),
                        _Tag('Payment: ${_label(purchase.paymentStatus)}'),
                      ],
                    ),
                    const SizedBox(height: 14),
                    _DetailRow('Order date', _date(purchase.orderDate)),
                    _DetailRow(
                      'Expected delivery',
                      _date(purchase.expectedDeliveryDate),
                    ),
                    _DetailRow('Created by', purchase.creatorName ?? 'â€”'),
                    _DetailRow('Items', '${purchase.items.length}'),
                    if (purchase.notes?.isNotEmpty == true)
                      _DetailRow('Notes', purchase.notes!),
                  ],
                ),
              ),
              const SizedBox(height: 12),
              _Panel(
                title: 'Financial summary',
                child: Column(
                  children: [
                    _DetailRow(
                      'Subtotal',
                      _money(purchase.subtotal, purchase.currency),
                    ),
                    _DetailRow(
                      'Total',
                      _money(purchase.totalAmount, purchase.currency),
                    ),
                    _DetailRow(
                      'Amount paid',
                      _money(purchase.amountPaid, purchase.currency),
                    ),
                    _DetailRow(
                      'Balance due',
                      _money(purchase.balanceDue, purchase.currency),
                      strong: true,
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 12),
              _Panel(
                title: 'Order items',
                child: Column(
                  children: purchase.items
                      .map(
                        (item) => Padding(
                          padding: const EdgeInsets.only(bottom: 12),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  Expanded(
                                    child: Text(
                                      item.productName,
                                      style: const TextStyle(
                                        color: AppColors.ink,
                                        fontWeight: FontWeight.w800,
                                      ),
                                    ),
                                  ),
                                  Text(
                                    _money(item.lineTotal, purchase.currency),
                                    style: const TextStyle(
                                      color: AppColors.ink,
                                      fontWeight: FontWeight.w800,
                                    ),
                                  ),
                                ],
                              ),
                              const SizedBox(height: 4),
                              Text(
                                '${item.quantityReceived} / ${item.quantityOrdered} ${item.unit} received  â€¢  ${_money(item.unitCost, purchase.currency)} per unit',
                                style: const TextStyle(
                                  color: AppColors.muted,
                                  fontSize: 11,
                                ),
                              ),
                              const SizedBox(height: 5),
                              ClipRRect(
                                borderRadius: BorderRadius.circular(5),
                                child: LinearProgressIndicator(
                                  minHeight: 6,
                                  value:
                                      item.quantityOrdered.isEmpty ||
                                          (double.tryParse(
                                                    item.quantityOrdered,
                                                  ) ??
                                                  0) <=
                                              0
                                      ? 0
                                      : ((double.tryParse(
                                                      item.quantityReceived,
                                                    ) ??
                                                    0) /
                                                (double.tryParse(
                                                      item.quantityOrdered,
                                                    ) ??
                                                    1))
                                            .clamp(0.0, 1.0)
                                            .toDouble(),
                                  backgroundColor: AppColors.line,
                                  color: AppColors.accent,
                                ),
                              ),
                            ],
                          ),
                        ),
                      )
                      .toList(),
                ),
              ),
              const SizedBox(height: 12),
              _Panel(
                title: 'Goods received (${purchase.receipts.length})',
                child: purchase.receipts.isEmpty
                    ? const Text(
                        'No goods have been received yet.',
                        style: TextStyle(color: AppColors.muted),
                      )
                    : Column(
                        children: purchase.receipts
                            .map(
                              (receipt) => Padding(
                                padding: const EdgeInsets.only(bottom: 12),
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(
                                      receipt.receiptNumber,
                                      style: const TextStyle(
                                        color: AppColors.ink,
                                        fontWeight: FontWeight.w800,
                                      ),
                                    ),
                                    const SizedBox(height: 4),
                                    Text(
                                      '${receipt.locationName}  â€¢  ${_date(receipt.receivedAt)}',
                                      style: const TextStyle(
                                        color: AppColors.muted,
                                        fontSize: 11,
                                      ),
                                    ),
                                    if (receipt.deliveryReference?.isNotEmpty ==
                                        true)
                                      Text(
                                        'Delivery ref: ${receipt.deliveryReference}',
                                        style: const TextStyle(
                                          color: AppColors.muted,
                                          fontSize: 11,
                                        ),
                                      ),
                                  ],
                                ),
                              ),
                            )
                            .toList(),
                      ),
              ),
              const SizedBox(height: 12),
              _Panel(
                title: 'Supplier payments (${purchase.payments.length})',
                child: purchase.payments.isEmpty
                    ? const Text(
                        'No supplier payments have been recorded.',
                        style: TextStyle(color: AppColors.muted),
                      )
                    : Column(
                        children: purchase.payments
                            .map(
                              (payment) => Padding(
                                padding: const EdgeInsets.only(bottom: 10),
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Row(
                                      children: [
                                        Expanded(
                                          child: Text(
                                            _label(payment.method),
                                            style: const TextStyle(
                                              color: AppColors.ink,
                                              fontWeight: FontWeight.w700,
                                            ),
                                          ),
                                        ),
                                        Text(
                                          _money(
                                            payment.amount,
                                            purchase.currency,
                                          ),
                                          style: const TextStyle(
                                            color: AppColors.ink,
                                            fontWeight: FontWeight.w800,
                                          ),
                                        ),
                                      ],
                                    ),
                                    Text(
                                      '${_date(payment.paidAt)}${payment.reference?.isNotEmpty == true ? '  â€¢  ${payment.reference}' : ''}',
                                      style: const TextStyle(
                                        color: AppColors.muted,
                                        fontSize: 11,
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                            )
                            .toList(),
                      ),
              ),
              const SizedBox(height: 15),
              if (_working)
                const Center(child: CircularProgressIndicator())
              else
                Wrap(
                  spacing: 9,
                  runSpacing: 9,
                  children: [
                    if (canReceive &&
                        purchase.status != 'received' &&
                        purchase.status != 'cancelled' &&
                        purchase.items.any(
                          (item) => item.outstandingQuantity > 0,
                        ))
                      OutlinedButton.icon(
                        onPressed: () => _receiveGoods(purchase),
                        icon: const Icon(Icons.inventory_rounded),
                        label: const Text('Receive goods'),
                      ),
                    if (canCreate &&
                        purchase.paymentStatus != 'paid' &&
                        purchase.status != 'cancelled')
                      FilledButton.icon(
                        onPressed: () => _recordPayment(purchase),
                        icon: const Icon(Icons.payments_outlined),
                        label: const Text('Record payment'),
                      ),
                    if (canCancel && purchase.canCancel)
                      TextButton.icon(
                        onPressed: () => _cancelPurchase(purchase),
                        icon: const Icon(Icons.cancel_outlined),
                        label: const Text('Cancel order'),
                      ),
                  ],
                ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Panel extends StatelessWidget {
  const _Panel({required this.title, required this.child});
  final String title;
  final Widget child;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.all(16),
    decoration: BoxDecoration(
      color: AppColors.surface,
      border: Border.all(color: AppColors.line),
      borderRadius: BorderRadius.circular(15),
    ),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          title,
          style: const TextStyle(
            color: AppColors.ink,
            fontWeight: FontWeight.w800,
            fontSize: 15,
          ),
        ),
        const SizedBox(height: 13),
        child,
      ],
    ),
  );
}

class _Tag extends StatelessWidget {
  const _Tag(this.label);
  final String label;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
    decoration: BoxDecoration(
      color: AppColors.accent.withValues(alpha: 0.10),
      borderRadius: BorderRadius.circular(30),
    ),
    child: Text(
      label,
      style: const TextStyle(
        color: AppColors.accent,
        fontSize: 10,
        fontWeight: FontWeight.w800,
      ),
    ),
  );
}

class _DetailRow extends StatelessWidget {
  const _DetailRow(this.label, this.value, {this.strong = false});
  final String label;
  final String value;
  final bool strong;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: 8),
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SizedBox(
          width: 145,
          child: Text(
            label,
            style: const TextStyle(color: AppColors.muted, fontSize: 11),
          ),
        ),
        Expanded(
          child: Text(
            value,
            style: TextStyle(
              color: AppColors.ink,
              fontSize: 12,
              fontWeight: strong ? FontWeight.w800 : FontWeight.w600,
            ),
          ),
        ),
      ],
    ),
  );
}

InputDecoration _actionInput(String label) => InputDecoration(
  labelText: label,
  isDense: true,
  filled: true,
  fillColor: AppColors.canvas,
  contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 13),
  border: OutlineInputBorder(
    borderRadius: BorderRadius.circular(10),
    borderSide: BorderSide.none,
  ),
  enabledBorder: OutlineInputBorder(
    borderRadius: BorderRadius.circular(10),
    borderSide: const BorderSide(color: AppColors.line),
  ),
);

String _label(String value) => switch (value) {
  'partially_received' => 'Partially received',
  'partially_paid' => 'Partially paid',
  'bank_transfer' => 'Bank transfer',
  'mobile_money' => 'Mobile money',
  _ =>
    value
        .replaceAll('_', ' ')
        .split(' ')
        .map(
          (part) => part.isEmpty
              ? part
              : '${part[0].toUpperCase()}${part.substring(1)}',
        )
        .join(' '),
};

String _date(DateTime? value) {
  if (value == null) return 'â€”';
  return '${value.day.toString().padLeft(2, '0')}/${value.month.toString().padLeft(2, '0')}/${value.year}';
}

String _money(String amount, String currency) {
  final symbol = switch (currency.toUpperCase()) {
    'NGN' => '\u20A6',
    'USD' => r'$',
    'GBP' => '\u00A3',
    'EUR' => '\u20AC',
    _ => '$currency ',
  };
  return '$symbol$amount';
}
