import 'dart:math' as math;

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../../app/theme/app_theme.dart';
import '../../dashboard/application/dashboard_provider.dart';
import '../application/sales_providers.dart';
import '../data/sales_repository.dart';
import '../domain/sales_catalog.dart';
import 'sale_details_screen.dart';
import 'sales_ui_helpers.dart';

class SaleCheckoutScreen extends ConsumerStatefulWidget {
  const SaleCheckoutScreen({
    required this.businessId,
    required this.currency,
    super.key,
  });

  final int businessId;
  final String currency;

  @override
  ConsumerState<SaleCheckoutScreen> createState() => _SaleCheckoutScreenState();
}

class _SaleCheckoutScreenState extends ConsumerState<SaleCheckoutScreen> {
  final _searchController = TextEditingController();
  final _walkInNameController = TextEditingController();
  final _walkInPhoneController = TextEditingController();
  final _discountController = TextEditingController(text: '0.00');
  final _amountController = TextEditingController();
  final _tenderedController = TextEditingController();
  final _referenceController = TextEditingController();
  final _notesController = TextEditingController();

  final Map<int, _CartLine> _cart = {};
  String _search = '';
  int? _locationId;
  int? _customerId;
  String _paymentMethod = 'cash';
  bool _collectPayment = true;
  bool _submitting = false;

  @override
  void dispose() {
    _searchController.dispose();
    _walkInNameController.dispose();
    _walkInPhoneController.dispose();
    _discountController.dispose();
    _amountController.dispose();
    _tenderedController.dispose();
    _referenceController.dispose();
    _notesController.dispose();
    super.dispose();
  }

  int get _subtotalCents =>
      _cart.values.fold<int>(0, (sum, line) => sum + line.totalCents);

  int get _discountCents => _parseMoneyCents(_discountController.text);

  int get _totalCents => math.max(0, _subtotalCents - _discountCents);

  @override
  Widget build(BuildContext context) {
    final catalogAsync = ref.watch(
      salesCheckoutCatalogProvider(widget.businessId),
    );

    return Scaffold(
      backgroundColor: AppColors.canvas,
      appBar: AppBar(
        backgroundColor: AppColors.canvas,
        surfaceTintColor: Colors.transparent,
        title: const Text(
          'New sale',
          style: TextStyle(fontWeight: FontWeight.w800, color: AppColors.ink),
        ),
        leading: IconButton(
          onPressed: () => Navigator.of(context).pop(),
          icon: const Icon(Icons.arrow_back_rounded),
        ),
      ),
      body: catalogAsync.when(
        loading: () => const Center(
          child: CircularProgressIndicator(color: AppColors.accent),
        ),
        error: (error, _) => Center(
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                const Icon(Icons.cloud_off_outlined, size: 38),
                const SizedBox(height: 12),
                const Text(
                  'Could not load checkout catalogue',
                  style: TextStyle(fontWeight: FontWeight.w800),
                ),
                const SizedBox(height: 8),
                Text(salesErrorMessage(error), textAlign: TextAlign.center),
                const SizedBox(height: 14),
                OutlinedButton(
                  onPressed: () => ref.invalidate(
                    salesCheckoutCatalogProvider(widget.businessId),
                  ),
                  child: const Text('Try again'),
                ),
              ],
            ),
          ),
        ),
        data: (catalog) => _buildCheckout(catalog),
      ),
    );
  }

  Widget _buildCheckout(SalesCheckoutCatalog catalog) {
    final defaultLocation = catalog.locations.where((item) => item.isDefault);
    final locationId =
        _locationId ??
        (defaultLocation.isNotEmpty
            ? defaultLocation.first.id
            : catalog.locations.isNotEmpty
            ? catalog.locations.first.id
            : null);
    final products = catalog.products
        .where((product) {
          final term = _search.trim().toLowerCase();
          if (term.isEmpty) return true;
          return product.name.toLowerCase().contains(term) ||
              product.sku.toLowerCase().contains(term) ||
              (product.barcode?.toLowerCase().contains(term) ?? false);
        })
        .toList(growable: false);

    return LayoutBuilder(
      builder: (context, constraints) {
        final wide = constraints.maxWidth >= 1050;
        final productPanel = _productPanel(products);
        final cartPanel = _cartPanel(catalog, locationId);

        if (wide) {
          return Padding(
            padding: const EdgeInsets.fromLTRB(22, 8, 22, 22),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Expanded(flex: 6, child: productPanel),
                const SizedBox(width: 18),
                Expanded(
                  flex: 4,
                  child: SingleChildScrollView(
                    padding: const EdgeInsets.only(bottom: 16),
                    child: cartPanel,
                  ),
                ),
              ],
            ),
          );
        }

        return SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              SizedBox(height: 440, child: productPanel),
              const SizedBox(height: 16),
              cartPanel,
            ],
          ),
        );
      },
    );
  }

  Widget _productPanel(List<SaleProduct> products) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: _panelDecoration(),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text(
            'Choose products',
            style: TextStyle(
              color: AppColors.ink,
              fontWeight: FontWeight.w800,
              fontSize: 16,
            ),
          ),
          const SizedBox(height: 5),
          const Text(
            'Search by name, SKU or barcode.',
            style: TextStyle(color: AppColors.muted, fontSize: 11),
          ),
          const SizedBox(height: 14),
          TextField(
            controller: _searchController,
            onChanged: (value) => setState(() => _search = value),
            decoration: salesInputDecoration(
              'Find a product',
              hint: 'e.g. Rice, MOUSE-01',
            ).copyWith(prefixIcon: const Icon(Icons.search_rounded)),
          ),
          const SizedBox(height: 12),
          Expanded(
            child: products.isEmpty
                ? const Center(
                    child: Text(
                      'No active products match your search.',
                      style: TextStyle(color: AppColors.muted),
                    ),
                  )
                : LayoutBuilder(
                    builder: (context, constraints) {
                      final columns = constraints.maxWidth >= 720
                          ? 3
                          : constraints.maxWidth >= 450
                          ? 2
                          : 1;
                      const spacing = 10.0;
                      final width =
                          (constraints.maxWidth - (columns - 1) * spacing) /
                          columns;

                      return SingleChildScrollView(
                        child: Wrap(
                          spacing: spacing,
                          runSpacing: spacing,
                          children: products.map((product) {
                            final inCart = _cart.containsKey(product.id);
                            return SizedBox(
                              width: width,
                              child: _ProductTile(
                                product: product,
                                currency: widget.currency,
                                inCart: inCart,
                                onAdd: () => _addProduct(product),
                              ),
                            );
                          }).toList(),
                        ),
                      );
                    },
                  ),
          ),
        ],
      ),
    );
  }

  Widget _cartPanel(SalesCheckoutCatalog catalog, int? locationId) {
    final subtotal = _formatCents(_subtotalCents);
    final total = _formatCents(_totalCents);

    return Container(
      padding: const EdgeInsets.all(17),
      decoration: _panelDecoration(),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Expanded(
                child: Text(
                  'Current sale',
                  style: TextStyle(
                    color: AppColors.ink,
                    fontSize: 16,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
              Text(
                '${_cart.length} item${_cart.length == 1 ? '' : 's'}',
                style: const TextStyle(
                  color: AppColors.muted,
                  fontSize: 11,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ],
          ),
          const SizedBox(height: 14),
          const Text(
            'Stock location',
            style: TextStyle(
              fontSize: 12,
              fontWeight: FontWeight.w700,
              color: AppColors.ink,
            ),
          ),
          const SizedBox(height: 6),
          DropdownButtonFormField<int>(
            initialValue: locationId,
            isExpanded: true,
            decoration: salesDropdownDecoration(),
            items: catalog.locations
                .map(
                  (location) => DropdownMenuItem(
                    value: location.id,
                    child: Text(location.name),
                  ),
                )
                .toList(),
            onChanged: (value) => setState(() => _locationId = value),
          ),
          const SizedBox(height: 12),
          const Text(
            'Registered customer',
            style: TextStyle(
              fontSize: 12,
              fontWeight: FontWeight.w700,
              color: AppColors.ink,
            ),
          ),
          const SizedBox(height: 6),
          DropdownButtonFormField<int?>(
            initialValue: _customerId,
            isExpanded: true,
            decoration: salesDropdownDecoration(),
            items: [
              const DropdownMenuItem<int?>(
                value: null,
                child: Text('Walk-in customer'),
              ),
              ...catalog.customers.map(
                (customer) => DropdownMenuItem<int?>(
                  value: customer.id,
                  child: Text(customer.name),
                ),
              ),
            ],
            onChanged: (value) => setState(() => _customerId = value),
          ),
          if (_customerId == null) ...[
            const SizedBox(height: 10),
            TextField(
              controller: _walkInNameController,
              decoration: salesInputDecoration('Customer name (optional)'),
            ),
            const SizedBox(height: 10),
            TextField(
              controller: _walkInPhoneController,
              keyboardType: TextInputType.phone,
              decoration: salesInputDecoration('Customer phone (optional)'),
            ),
          ],
          const SizedBox(height: 18),
          const Divider(color: AppColors.line),
          const SizedBox(height: 8),
          if (_cart.isEmpty)
            const Padding(
              padding: EdgeInsets.symmetric(vertical: 24),
              child: Center(
                child: Text(
                  'Add products to begin this sale.',
                  style: TextStyle(color: AppColors.muted, fontSize: 12),
                ),
              ),
            )
          else
            ..._cart.values.map(_cartLine),
          const Divider(color: AppColors.line, height: 26),
          Row(
            children: [
              const Expanded(
                child: Text(
                  'Subtotal',
                  style: TextStyle(color: AppColors.muted, fontSize: 12),
                ),
              ),
              Text(
                formatSaleMoney(subtotal, widget.currency),
                style: const TextStyle(
                  fontWeight: FontWeight.w700,
                  color: AppColors.ink,
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          TextField(
            controller: _discountController,
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            onChanged: (_) => setState(() {}),
            decoration: salesInputDecoration('Discount amount'),
          ),
          const SizedBox(height: 13),
          Row(
            children: [
              const Expanded(
                child: Text(
                  'Total due',
                  style: TextStyle(
                    color: AppColors.ink,
                    fontWeight: FontWeight.w800,
                    fontSize: 14,
                  ),
                ),
              ),
              Text(
                formatSaleMoney(total, widget.currency),
                style: const TextStyle(
                  color: AppColors.accent,
                  fontWeight: FontWeight.w900,
                  fontSize: 20,
                ),
              ),
            ],
          ),
          const SizedBox(height: 15),
          CheckboxListTile(
            contentPadding: EdgeInsets.zero,
            value: _collectPayment,
            onChanged: (value) =>
                setState(() => _collectPayment = value ?? true),
            controlAffinity: ListTileControlAffinity.leading,
            title: const Text(
              'Collect payment now',
              style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
            ),
            subtitle: const Text(
              'You can also record payment later.',
              style: TextStyle(fontSize: 10, color: AppColors.muted),
            ),
          ),
          if (_collectPayment) ...[
            const SizedBox(height: 8),
            const Text(
              'Payment method',
              style: TextStyle(
                fontSize: 12,
                fontWeight: FontWeight.w700,
                color: AppColors.ink,
              ),
            ),
            const SizedBox(height: 6),
            DropdownButtonFormField<String>(
              initialValue: _paymentMethod,
              isExpanded: true,
              decoration: salesDropdownDecoration(),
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
                  setState(() => _paymentMethod = value ?? 'cash'),
            ),
            const SizedBox(height: 10),
            TextField(
              controller: _amountController,
              keyboardType: const TextInputType.numberWithOptions(
                decimal: true,
              ),
              decoration: salesInputDecoration('Amount to apply', hint: total),
            ),
            if (_paymentMethod == 'cash') ...[
              const SizedBox(height: 10),
              TextField(
                controller: _tenderedController,
                keyboardType: const TextInputType.numberWithOptions(
                  decimal: true,
                ),
                decoration: salesInputDecoration(
                  'Cash tendered (optional)',
                  hint: _amountController.text.isEmpty
                      ? total
                      : _amountController.text,
                ),
              ),
            ],
            const SizedBox(height: 10),
            TextField(
              controller: _referenceController,
              decoration: salesInputDecoration('Payment reference (optional)'),
            ),
          ],
          const SizedBox(height: 12),
          TextField(
            controller: _notesController,
            maxLines: 2,
            decoration: salesInputDecoration('Sale notes (optional)'),
          ),
          const SizedBox(height: 17),
          SizedBox(
            width: double.infinity,
            child: FilledButton.icon(
              onPressed: _submitting || _cart.isEmpty || locationId == null
                  ? null
                  : () => _submitSale(locationId),
              icon: _submitting
                  ? const SizedBox(
                      width: 16,
                      height: 16,
                      child: CircularProgressIndicator(
                        strokeWidth: 2,
                        color: Colors.white,
                      ),
                    )
                  : const Icon(Icons.check_circle_outline_rounded, size: 18),
              label: Text(_submitting ? 'Processing...' : 'Complete sale'),
              style: FilledButton.styleFrom(
                backgroundColor: AppColors.brand,
                foregroundColor: Colors.white,
                padding: const EdgeInsets.symmetric(vertical: 16),
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(12),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _cartLine(_CartLine line) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 7),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  line.product.name,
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
                  '${line.quantity.toStringAsFixed(0)} Ã— ${formatSaleMoney(line.product.sellingPrice, widget.currency)}',
                  style: const TextStyle(color: AppColors.muted, fontSize: 10),
                ),
              ],
            ),
          ),
          IconButton(
            visualDensity: VisualDensity.compact,
            onPressed: () => _changeQuantity(line.product.id, -1),
            icon: const Icon(Icons.remove_circle_outline, size: 18),
          ),
          Text(
            line.quantity.toStringAsFixed(0),
            style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 11),
          ),
          IconButton(
            visualDensity: VisualDensity.compact,
            onPressed: () => _changeQuantity(line.product.id, 1),
            icon: const Icon(Icons.add_circle_outline, size: 18),
          ),
          Text(
            formatSaleMoney(_formatCents(line.totalCents), widget.currency),
            style: const TextStyle(
              color: AppColors.ink,
              fontWeight: FontWeight.w800,
              fontSize: 11,
            ),
          ),
        ],
      ),
    );
  }

  void _addProduct(SaleProduct product) {
    setState(() {
      final existing = _cart[product.id];
      if (existing == null) {
        _cart[product.id] = _CartLine(product: product, quantity: 1);
      } else {
        existing.quantity += 1;
      }
    });
  }

  void _changeQuantity(int productId, int change) {
    setState(() {
      final line = _cart[productId];
      if (line == null) return;
      line.quantity += change;
      if (line.quantity <= 0) _cart.remove(productId);
    });
  }

  Future<void> _submitSale(int locationId) async {
    if (_cart.isEmpty) return;

    if (_discountCents > _subtotalCents) {
      _showError('Discount cannot be greater than the subtotal.');
      return;
    }

    final total = _totalCents;
    final payments = <Map<String, dynamic>>[];

    if (_collectPayment && total > 0) {
      final enteredAmount = _amountController.text.trim();
      final amountCents = enteredAmount.isEmpty
          ? total
          : _parseMoneyCents(enteredAmount);

      if (amountCents <= 0 || amountCents > total) {
        _showError('Enter a payment amount between 0 and the sale total.');
        return;
      }

      final tenderedText = _tenderedController.text.trim();
      final tenderedCents = _paymentMethod == 'cash' && tenderedText.isNotEmpty
          ? _parseMoneyCents(tenderedText)
          : amountCents;

      if (tenderedCents < amountCents) {
        _showError('Cash tendered cannot be less than the amount applied.');
        return;
      }

      if (_paymentMethod != 'cash' && tenderedCents != amountCents) {
        _showError('Non-cash tendered amount must match the payment amount.');
        return;
      }

      payments.add({
        'method': _paymentMethod,
        'amount': _formatCents(amountCents),
        'tendered_amount': _formatCents(tenderedCents),
        if (_referenceController.text.trim().isNotEmpty)
          'reference': _referenceController.text.trim(),
      });
    }

    setState(() => _submitting = true);

    try {
      final sale = await ref
          .read(salesRepositoryProvider)
          .createSale(
            businessId: widget.businessId,
            locationId: locationId,
            items: _cart.values
                .map(
                  (line) => {
                    'product_id': line.product.id,
                    'quantity': line.quantity.toStringAsFixed(3),
                  },
                )
                .toList(growable: false),
            customerId: _customerId?.toString(),
            customerName: _customerId == null
                ? _walkInNameController.text
                : null,
            customerPhone: _customerId == null
                ? _walkInPhoneController.text
                : null,
            discountAmount: _formatCents(_discountCents),
            notes: _notesController.text,
            payments: payments,
          );

      ref.invalidate(dashboardSummaryProvider(widget.businessId));
      ref.invalidate(salesCheckoutCatalogProvider(widget.businessId));

      if (!mounted) return;

      Navigator.of(context).pushReplacement(
        MaterialPageRoute<void>(
          builder: (_) => SaleDetailsScreen(
            businessId: widget.businessId,
            saleId: sale.id,
            currency: widget.currency,
            initialSale: sale,
          ),
        ),
      );
    } catch (error) {
      if (mounted) _showError(salesErrorMessage(error));
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  void _showError(String message) {
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text(message), backgroundColor: AppColors.red),
    );
  }
}

class _CartLine {
  _CartLine({required this.product, required this.quantity});

  final SaleProduct product;
  double quantity;

  int get totalCents {
    final price = _parseMoneyCents(product.sellingPrice);
    final quantityMilli = (quantity * 1000).round();
    return (price * quantityMilli + 500) ~/ 1000;
  }
}

class _ProductTile extends StatelessWidget {
  const _ProductTile({
    required this.product,
    required this.currency,
    required this.inCart,
    required this.onAdd,
  });

  final SaleProduct product;
  final String currency;
  final bool inCart;
  final VoidCallback onAdd;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: AppColors.canvas,
      borderRadius: BorderRadius.circular(12),
      child: InkWell(
        onTap: onAdd,
        borderRadius: BorderRadius.circular(12),
        child: Container(
          padding: const EdgeInsets.all(12),
          decoration: BoxDecoration(
            border: Border.all(color: AppColors.line),
            borderRadius: BorderRadius.circular(12),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      product.sku,
                      style: const TextStyle(
                        color: AppColors.muted,
                        fontSize: 9,
                      ),
                    ),
                  ),
                  Icon(
                    inCart ? Icons.check_circle : Icons.add_circle_outline,
                    color: AppColors.accent,
                    size: 19,
                  ),
                ],
              ),
              const SizedBox(height: 10),
              Text(
                product.name,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  color: AppColors.ink,
                  fontWeight: FontWeight.w700,
                  fontSize: 12,
                ),
              ),
              const SizedBox(height: 8),
              Text(
                formatSaleMoney(product.sellingPrice, currency),
                style: const TextStyle(
                  color: AppColors.accent,
                  fontSize: 13,
                  fontWeight: FontWeight.w900,
                ),
              ),
              const SizedBox(height: 3),
              Text(
                'Per ${product.unit}',
                style: const TextStyle(color: AppColors.muted, fontSize: 9),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

BoxDecoration _panelDecoration() {
  return BoxDecoration(
    color: AppColors.surface,
    border: Border.all(color: AppColors.line),
    borderRadius: BorderRadius.circular(17),
  );
}

int _parseMoneyCents(String value) {
  final match = RegExp(r'^(\d+)(?:\.(\d{1,2}))?$').firstMatch(value.trim());
  if (match == null) return 0;
  final whole = int.tryParse(match.group(1)!) ?? 0;
  final fraction = (match.group(2) ?? '').padRight(2, '0');
  return whole * 100 + (int.tryParse(fraction) ?? 0);
}

String _formatCents(int cents) {
  return '${cents ~/ 100}.${(cents % 100).toString().padLeft(2, '0')}';
}
