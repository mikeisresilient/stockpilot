import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../../app/theme/app_theme.dart';
import '../../auth/application/auth_controller.dart';
import '../../dashboard/application/dashboard_provider.dart';
import '../application/sales_providers.dart';
import '../data/sales_repository.dart';
import '../domain/sale.dart';
import 'sales_ui_helpers.dart';

class SaleDetailsScreen extends ConsumerWidget {
  const SaleDetailsScreen({
    required this.businessId,
    required this.saleId,
    required this.currency,
    this.initialSale,
    super.key,
  });

  final int businessId;
  final int saleId;
  final String currency;
  final SaleRecord? initialSale;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final auth = ref.watch(authControllerProvider);
    final saleAsync = ref.watch(
      saleDetailsProvider((businessId: businessId, saleId: saleId)),
    );

    return Scaffold(
      backgroundColor: AppColors.canvas,
      appBar: AppBar(
        backgroundColor: AppColors.canvas,
        surfaceTintColor: Colors.transparent,
        title: const Text(
          'Sale details',
          style: TextStyle(color: AppColors.ink, fontWeight: FontWeight.w800),
        ),
      ),
      body: auth.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (_, _) => const Center(child: Text('Session unavailable.')),
        data: (state) {
          final business = state.selectedBusiness;
          final canRecordPayment =
              business?.hasPermission('sales.create') == true;

          return saleAsync.when(
            loading: () => initialSale == null
                ? const Center(child: CircularProgressIndicator())
                : _SaleDetailsBody(
                    sale: initialSale!,
                    currency: currency,
                    canRecordPayment: canRecordPayment,
                    onRecordPayment: () => _recordPayment(context, ref),
                  ),
            error: (error, _) => Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(salesErrorMessage(error)),
                    const SizedBox(height: 12),
                    OutlinedButton(
                      onPressed: () => ref.invalidate(
                        saleDetailsProvider((
                          businessId: businessId,
                          saleId: saleId,
                        )),
                      ),
                      child: const Text('Try again'),
                    ),
                  ],
                ),
              ),
            ),
            data: (sale) => _SaleDetailsBody(
              sale: sale,
              currency: currency,
              canRecordPayment: canRecordPayment,
              onRecordPayment: () => _recordPayment(context, ref),
            ),
          );
        },
      ),
    );
  }

  Future<void> _recordPayment(BuildContext context, WidgetRef ref) async {
    final amountController = TextEditingController();
    final tenderedController = TextEditingController();
    final referenceController = TextEditingController();
    var method = 'cash';

    final result = await showDialog<Map<String, String>>(
      context: context,
      builder: (dialogContext) => StatefulBuilder(
        builder: (context, setDialogState) => AlertDialog(
          title: const Text('Record payment'),
          content: SizedBox(
            width: 360,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                DropdownButtonFormField<String>(
                  initialValue: method,
                  decoration: salesInputDecoration('Payment method'),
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
                  onChanged: (value) =>
                      setDialogState(() => method = value ?? 'cash'),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: amountController,
                  keyboardType: const TextInputType.numberWithOptions(
                    decimal: true,
                  ),
                  decoration: salesInputDecoration('Amount to apply'),
                ),
                if (method == 'cash') ...[
                  const SizedBox(height: 12),
                  TextField(
                    controller: tenderedController,
                    keyboardType: const TextInputType.numberWithOptions(
                      decimal: true,
                    ),
                    decoration: salesInputDecoration('Cash tendered'),
                  ),
                ],
                const SizedBox(height: 12),
                TextField(
                  controller: referenceController,
                  decoration: salesInputDecoration('Reference (optional)'),
                ),
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialogContext),
              child: const Text('Cancel'),
            ),
            FilledButton(
              onPressed: () {
                Navigator.pop(dialogContext, {
                  'method': method,
                  'amount': amountController.text.trim(),
                  'tendered': tenderedController.text.trim(),
                  'reference': referenceController.text.trim(),
                });
              },
              child: const Text('Record payment'),
            ),
          ],
        ),
      ),
    );

    amountController.dispose();
    tenderedController.dispose();
    referenceController.dispose();

    if (!context.mounted) return;

    if (result == null || result['amount']!.isEmpty) return;

    final amount = result['amount']!;
    final methodValue = result['method']!;
    final tendered = result['tendered']!;

    if (methodValue == 'cash' && tendered.isNotEmpty) {
      if (_moneyCents(tendered) < _moneyCents(amount)) {
        _showMessage(context, 'Cash tendered cannot be less than the payment.');
        return;
      }
    }

    try {
      await ref
          .read(salesRepositoryProvider)
          .recordPayment(
            businessId: businessId,
            saleId: saleId,
            method: methodValue,
            amount: amount,
            tenderedAmount: methodValue == 'cash'
                ? (tendered.isEmpty ? amount : tendered)
                : amount,
            reference: result['reference'],
          );
      ref.invalidate(
        saleDetailsProvider((businessId: businessId, saleId: saleId)),
      );
      ref.invalidate(dashboardSummaryProvider(businessId));
      if (context.mounted) {
        _showMessage(context, 'Payment recorded successfully.');
      }
    } catch (error) {
      if (context.mounted) _showMessage(context, salesErrorMessage(error));
    }
  }

  void _showMessage(BuildContext context, String message) {
    ScaffoldMessenger.of(context)
        .showSnackBar(SnackBar(content: Text(message)));
  }
}

class _SaleDetailsBody extends StatelessWidget {
  const _SaleDetailsBody({
    required this.sale,
    required this.currency,
    required this.canRecordPayment,
    required this.onRecordPayment,
  });

  final SaleRecord sale;
  final String currency;
  final bool canRecordPayment;
  final VoidCallback onRecordPayment;

  @override
  Widget build(BuildContext context) {
    return SingleChildScrollView(
      padding: const EdgeInsets.all(20),
      child: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 850),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Container(
                padding: const EdgeInsets.all(20),
                decoration: _detailsPanel(),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        const Expanded(
                          child: Text(
                            'Transaction receipt',
                            style: TextStyle(
                              color: AppColors.ink,
                              fontWeight: FontWeight.w800,
                              fontSize: 17,
                            ),
                          ),
                        ),
                        _DetailStatus(sale: sale),
                      ],
                    ),
                    const SizedBox(height: 16),
                    Text(
                      sale.saleNumber,
                      style: const TextStyle(
                        color: AppColors.accent,
                        fontSize: 20,
                        fontWeight: FontWeight.w900,
                      ),
                    ),
                    const SizedBox(height: 5),
                    Text(
                      sale.soldAt?.toLocal().toString() ?? 'Date unavailable',
                      style: const TextStyle(
                        color: AppColors.muted,
                        fontSize: 11,
                      ),
                    ),
                    const Divider(height: 28, color: AppColors.line),
                    _DetailRow(
                      label: 'Customer',
                      value: sale.customerName?.isNotEmpty == true
                          ? sale.customerName!
                          : 'Walk-in customer',
                    ),
                    if (sale.customerPhone?.isNotEmpty == true) ...[
                      const SizedBox(height: 10),
                      _DetailRow(label: 'Phone', value: sale.customerPhone!),
                    ],
                  ],
                ),
              ),
              const SizedBox(height: 14),
              Container(
                padding: const EdgeInsets.all(20),
                decoration: _detailsPanel(),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text(
                      'Items purchased',
                      style: TextStyle(
                        color: AppColors.ink,
                        fontWeight: FontWeight.w800,
                        fontSize: 15,
                      ),
                    ),
                    const SizedBox(height: 14),
                    if (sale.items.isEmpty)
                      const Text(
                        'Item details are unavailable.',
                        style: TextStyle(color: AppColors.muted),
                      )
                    else
                      ...sale.items.map(
                        (item) => Padding(
                          padding: const EdgeInsets.symmetric(vertical: 9),
                          child: Row(
                            children: [
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(
                                      item.productName,
                                      style: const TextStyle(
                                        color: AppColors.ink,
                                        fontWeight: FontWeight.w700,
                                        fontSize: 12,
                                      ),
                                    ),
                                    const SizedBox(height: 4),
                                    Text(
                                      '${item.quantity} Ã— ${formatSaleMoney(item.unitPrice, currency)}',
                                      style: const TextStyle(
                                        color: AppColors.muted,
                                        fontSize: 10,
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                              Text(
                                formatSaleMoney(item.lineTotal, currency),
                                style: const TextStyle(
                                  color: AppColors.ink,
                                  fontSize: 12,
                                  fontWeight: FontWeight.w800,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                    const Divider(height: 26, color: AppColors.line),
                    _DetailRow(
                      label: 'Subtotal',
                      value: formatSaleMoney(sale.subtotal, currency),
                    ),
                    const SizedBox(height: 9),
                    _DetailRow(
                      label: 'Discount',
                      value: formatSaleMoney(sale.discountAmount, currency),
                    ),
                    const SizedBox(height: 9),
                    _DetailRow(
                      label: 'Tax',
                      value: formatSaleMoney(sale.taxAmount, currency),
                    ),
                    const Divider(height: 25, color: AppColors.line),
                    _DetailRow(
                      label: 'Total',
                      value: formatSaleMoney(sale.totalAmount, currency),
                      strong: true,
                    ),
                    const SizedBox(height: 10),
                    _DetailRow(
                      label: 'Amount paid',
                      value: formatSaleMoney(sale.amountPaid, currency),
                    ),
                    const SizedBox(height: 10),
                    _DetailRow(
                      label: 'Balance due',
                      value: formatSaleMoney(sale.balanceDue, currency),
                      strong: true,
                      valueColor: AppColors.amber,
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 14),
              Container(
                padding: const EdgeInsets.all(20),
                decoration: _detailsPanel(),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text(
                      'Payment history',
                      style: TextStyle(
                        color: AppColors.ink,
                        fontWeight: FontWeight.w800,
                        fontSize: 15,
                      ),
                    ),
                    const SizedBox(height: 12),
                    if (sale.payments.isEmpty)
                      const Text(
                        'No payment has been recorded yet.',
                        style: TextStyle(color: AppColors.muted, fontSize: 12),
                      )
                    else
                      ...sale.payments.map(
                        (payment) => Padding(
                          padding: const EdgeInsets.symmetric(vertical: 8),
                          child: Row(
                            children: [
                              const Icon(
                                Icons.payments_outlined,
                                color: AppColors.accent,
                                size: 19,
                              ),
                              const SizedBox(width: 10),
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(
                                      _paymentMethodName(payment.method),
                                      style: const TextStyle(
                                        fontWeight: FontWeight.w700,
                                        fontSize: 12,
                                        color: AppColors.ink,
                                      ),
                                    ),
                                    if (payment.reference?.isNotEmpty == true)
                                      Text(
                                        payment.reference!,
                                        style: const TextStyle(
                                          color: AppColors.muted,
                                          fontSize: 10,
                                        ),
                                      ),
                                  ],
                                ),
                              ),
                              Text(
                                formatSaleMoney(payment.amount, currency),
                                style: const TextStyle(
                                  color: AppColors.ink,
                                  fontWeight: FontWeight.w800,
                                  fontSize: 12,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                  ],
                ),
              ),
              if (canRecordPayment &&
                  sale.status == 'completed' &&
                  sale.balanceDue != '0.00') ...[
                const SizedBox(height: 16),
                FilledButton.icon(
                  onPressed: onRecordPayment,
                  icon: const Icon(Icons.add_card_rounded),
                  label: const Text('Record additional payment'),
                  style: FilledButton.styleFrom(
                    backgroundColor: AppColors.brand,
                    foregroundColor: Colors.white,
                    padding: const EdgeInsets.symmetric(vertical: 16),
                  ),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

class _DetailRow extends StatelessWidget {
  const _DetailRow({
    required this.label,
    required this.value,
    this.strong = false,
    this.valueColor,
  });

  final String label;
  final String value;
  final bool strong;
  final Color? valueColor;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Expanded(
          child: Text(
            label,
            style: TextStyle(
              color: strong ? AppColors.ink : AppColors.muted,
              fontSize: strong ? 13 : 11,
              fontWeight: strong ? FontWeight.w800 : FontWeight.w500,
            ),
          ),
        ),
        Text(
          value,
          style: TextStyle(
            color: valueColor ?? AppColors.ink,
            fontSize: strong ? 14 : 11,
            fontWeight: strong ? FontWeight.w900 : FontWeight.w700,
          ),
        ),
      ],
    );
  }
}

class _DetailStatus extends StatelessWidget {
  const _DetailStatus({required this.sale});

  final SaleRecord sale;

  @override
  Widget build(BuildContext context) {
    final color = sale.paymentStatus == 'paid'
        ? AppColors.accent
        : sale.status == 'voided'
        ? AppColors.red
        : AppColors.amber;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 6),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.11),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Text(
        sale.paymentStatus.replaceAll('_', ' ').toUpperCase(),
        style: TextStyle(
          color: color,
          fontWeight: FontWeight.w800,
          fontSize: 9,
        ),
      ),
    );
  }
}

BoxDecoration _detailsPanel() => BoxDecoration(
  color: AppColors.surface,
  borderRadius: BorderRadius.circular(17),
  border: Border.all(color: AppColors.line),
);

int _moneyCents(String value) {
  final parts = value.split('.');
  final whole = int.tryParse(parts.first) ?? 0;
  final fraction = (parts.length > 1 ? parts[1] : '00').padRight(2, '0');
  return whole * 100 + (int.tryParse(fraction.substring(0, 2)) ?? 0);
}

String _paymentMethodName(String value) {
  return value
      .split('_')
      .map((part) {
        if (part.isEmpty) return part;
        return '${part[0].toUpperCase()}${part.substring(1)}';
      })
      .join(' ');
}
