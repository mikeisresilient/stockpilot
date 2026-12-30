import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../../app/theme/app_theme.dart';
import '../application/purchases_providers.dart';
import '../data/purchases_repository.dart';
import '../domain/purchase_catalog.dart';

class NewPurchaseScreen extends ConsumerStatefulWidget {
  const NewPurchaseScreen({
    required this.businessId,
    required this.currency,
    super.key,
  });

  final int businessId;
  final String currency;

  @override
  ConsumerState<NewPurchaseScreen> createState() => _NewPurchaseScreenState();
}

class _PurchaseDraftLine {
  _PurchaseDraftLine({required this.quantity, required this.unitCost})
    : quantityController = TextEditingController(text: quantity),
      costController = TextEditingController(text: unitCost);

  final String quantity;
  final String unitCost;
  final TextEditingController quantityController;
  final TextEditingController costController;

  void dispose() {
    quantityController.dispose();
    costController.dispose();
  }
}

class _NewPurchaseScreenState extends ConsumerState<NewPurchaseScreen> {
  final _expectedDateController = TextEditingController();
  final _notesController = TextEditingController();
  final Map<int, _PurchaseDraftLine> _cart = {};
  int? _supplierId;
  bool _submitting = false;

  @override
  void dispose() {
    _expectedDateController.dispose();
    _notesController.dispose();
    for (final line in _cart.values) {
      line.dispose();
    }
    super.dispose();
  }

  void _toggleProduct(PurchaseProduct product) {
    setState(() {
      final existing = _cart.remove(product.id);
      if (existing != null) {
        existing.dispose();
      } else {
        _cart[product.id] = _PurchaseDraftLine(
          quantity: '1.000',
          unitCost: product.costPrice,
        );
      }
    });
  }

  Future<void> _submit(PurchaseCatalog catalog) async {
    if (_supplierId == null) {
      _message('Select an active supplier.');
      return;
    }
    if (_cart.isEmpty) {
      _message('Add at least one product to the purchase order.');
      return;
    }

    final items = <Map<String, dynamic>>[];
    for (final entry in _cart.entries) {
      final quantity = entry.value.quantityController.text.trim();
      final cost = entry.value.costController.text.trim();
      if (!RegExp(r'^\d{1,11}(?:\.\d{1,3})?$').hasMatch(quantity) ||
          double.tryParse(quantity) == null ||
          double.parse(quantity) <= 0) {
        _message('Enter a valid quantity for each product.');
        return;
      }
      if (cost.isNotEmpty &&
          (!RegExp(r'^\d{1,12}(?:\.\d{1,2})?$').hasMatch(cost))) {
        _message('Enter a valid unit cost for each product.');
        return;
      }
      final item = <String, dynamic>{
        'product_id': entry.key,
        'quantity': quantity,
      };
      if (cost.isNotEmpty) item['unit_cost'] = cost;
      items.add(item);
    }

    final today = DateTime.now();
    final orderDate =
        '${today.year.toString().padLeft(4, '0')}-${today.month.toString().padLeft(2, '0')}-${today.day.toString().padLeft(2, '0')}';
    final expected = _expectedDateController.text.trim();
    if (expected.isNotEmpty &&
        !RegExp(r'^\d{4}-\d{2}-\d{2}$').hasMatch(expected)) {
      _message('Expected delivery date must use YYYY-MM-DD.');
      return;
    }

    setState(() => _submitting = true);
    try {
      await ref
          .read(purchasesRepositoryProvider)
          .createPurchase(
            businessId: widget.businessId,
            supplierId: _supplierId!,
            items: items,
            orderDate: orderDate,
            expectedDeliveryDate: expected,
            notes: _notesController.text,
          );
      ref.invalidate(purchasesPageProvider);
      if (!mounted) return;
      Navigator.of(context).pop(true);
    } catch (error) {
      _message(purchasesErrorMessage(error));
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  void _message(String value) {
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(value)));
  }

  @override
  Widget build(BuildContext context) {
    final catalogAsync = ref.watch(purchaseCatalogProvider(widget.businessId));

    return Scaffold(
      backgroundColor: AppColors.canvas,
      appBar: AppBar(
        backgroundColor: AppColors.canvas,
        surfaceTintColor: Colors.transparent,
        title: const Text(
          'New purchase order',
          style: TextStyle(color: AppColors.ink, fontWeight: FontWeight.w800),
        ),
      ),
      body: catalogAsync.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (error, _) => Center(
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(purchasesErrorMessage(error), textAlign: TextAlign.center),
                TextButton(
                  onPressed: () => ref.invalidate(
                    purchaseCatalogProvider(widget.businessId),
                  ),
                  child: const Text('Try again'),
                ),
              ],
            ),
          ),
        ),
        data: (catalog) => _buildForm(catalog),
      ),
    );
  }

  Widget _buildForm(PurchaseCatalog catalog) {
    final selectedSupplier =
        _supplierId != null &&
            catalog.suppliers.any((supplier) => supplier.id == _supplierId)
        ? _supplierId
        : (catalog.suppliers.isNotEmpty ? catalog.suppliers.first.id : null);

    if (_supplierId == null && selectedSupplier != null) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted && _supplierId == null) {
          setState(() => _supplierId = selectedSupplier);
        }
      });
    }

    return LayoutBuilder(
      builder: (context, constraints) {
        return SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(18, 16, 18, 28),
          child: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 900),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  _FormSection(
                    title: 'Supplier and delivery',
                    child: Column(
                      children: [
                        DropdownButtonFormField<int>(
                          initialValue: selectedSupplier,
                          isExpanded: true,
                          decoration: _purchaseInput('Active supplier'),
                          items: catalog.suppliers
                              .map(
                                (supplier) => DropdownMenuItem(
                                  value: supplier.id,
                                  child: Text(
                                    supplier.name,
                                    overflow: TextOverflow.ellipsis,
                                  ),
                                ),
                              )
                              .toList(),
                          onChanged: (value) => setState(() {
                            _supplierId = value;
                          }),
                        ),
                        const SizedBox(height: 12),
                        TextFormField(
                          controller: _expectedDateController,
                          decoration: _purchaseInput(
                            'Expected delivery date (optional)',
                          ).copyWith(hintText: 'YYYY-MM-DD'),
                        ),
                        const SizedBox(height: 12),
                        TextFormField(
                          controller: _notesController,
                          minLines: 2,
                          maxLines: 4,
                          decoration: _purchaseInput('Order notes (optional)'),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 14),
                  _FormSection(
                    title: 'Products',
                    subtitle: 'Select products to add them to this order.',
                    child: catalog.products.isEmpty
                        ? const Text(
                            'No active products are available. Add or activate products first.',
                            style: TextStyle(color: AppColors.muted),
                          )
                        : Column(
                            children: catalog.products.map((product) {
                              final selected = _cart.containsKey(product.id);
                              return ListTile(
                                contentPadding: EdgeInsets.zero,
                                title: Text(
                                  product.name,
                                  style: const TextStyle(
                                    fontWeight: FontWeight.w700,
                                    color: AppColors.ink,
                                  ),
                                ),
                                subtitle: Text(
                                  '${product.sku.isEmpty ? 'No SKU' : product.sku}  â€¢  ${product.unit}  â€¢  Cost ${_formatPurchaseMoney(product.costPrice, widget.currency)}',
                                  style: const TextStyle(
                                    color: AppColors.muted,
                                    fontSize: 11,
                                  ),
                                ),
                                trailing: IconButton(
                                  tooltip: selected
                                      ? 'Remove product'
                                      : 'Add product',
                                  onPressed: () => _toggleProduct(product),
                                  icon: Icon(
                                    selected
                                        ? Icons.remove_circle_outline_rounded
                                        : Icons.add_circle_outline_rounded,
                                    color: selected
                                        ? AppColors.muted
                                        : AppColors.accent,
                                  ),
                                ),
                              );
                            }).toList(),
                          ),
                  ),
                  if (_cart.isNotEmpty) ...[
                    const SizedBox(height: 14),
                    _FormSection(
                      title: 'Order lines (${_cart.length})',
                      subtitle: 'Quantities support up to three decimal places. Unit cost supports two.',
                      child: Column(
                        children: _cart.entries.map((entry) {
                          final product = catalog.products.firstWhere(
                            (item) => item.id == entry.key,
                          );
                          final line = entry.value;
                          return Padding(
                            padding: const EdgeInsets.only(bottom: 14),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Row(
                                  children: [
                                    Expanded(
                                      child: Text(
                                        product.name,
                                        style: const TextStyle(
                                          color: AppColors.ink,
                                          fontWeight: FontWeight.w800,
                                        ),
                                      ),
                                    ),
                                    IconButton(
                                      tooltip: 'Remove line',
                                      onPressed: () => _toggleProduct(product),
                                      icon: const Icon(Icons.close_rounded),
                                    ),
                                  ],
                                ),
                                Row(
                                  children: [
                                    Expanded(
                                      child: TextField(
                                        controller: line.quantityController,
                                        keyboardType:
                                            const TextInputType.numberWithOptions(
                                              decimal: true,
                                            ),
                                        decoration: _purchaseInput('Quantity'),
                                      ),
                                    ),
                                    const SizedBox(width: 10),
                                    Expanded(
                                      child: TextField(
                                        controller: line.costController,
                                        keyboardType:
                                            const TextInputType.numberWithOptions(
                                              decimal: true,
                                            ),
                                        decoration: _purchaseInput('Unit cost'),
                                      ),
                                    ),
                                  ],
                                ),
                              ],
                            ),
                          );
                        }).toList(),
                      ),
                    ),
                  ],
                  const SizedBox(height: 16),
                  FilledButton.icon(
                    onPressed:
                        _submitting ||
                            catalog.suppliers.isEmpty ||
                            catalog.products.isEmpty
                        ? null
                        : () => _submit(catalog),
                    icon: _submitting
                        ? const SizedBox(
                            width: 16,
                            height: 16,
                            child: CircularProgressIndicator(
                              strokeWidth: 2,
                              color: Colors.white,
                            ),
                          )
                        : const Icon(Icons.check_rounded),
                    label: Text(
                      _submitting
                          ? 'Creating order...'
                          : 'Create purchase order',
                    ),
                  ),
                  if (catalog.locations.isEmpty)
                    const Padding(
                      padding: EdgeInsets.only(top: 10),
                      child: Text(
                        'You can create an order now, but a stock location is required when goods are received.',
                        textAlign: TextAlign.center,
                        style: TextStyle(color: AppColors.muted, fontSize: 11),
                      ),
                    ),
                ],
              ),
            ),
          ),
        );
      },
    );
  }
}

class _FormSection extends StatelessWidget {
  const _FormSection({required this.title, required this.child, this.subtitle});

  final String title;
  final String? subtitle;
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
            fontSize: 15,
            fontWeight: FontWeight.w800,
          ),
        ),
        if (subtitle != null) ...[
          const SizedBox(height: 4),
          Text(
            subtitle!,
            style: const TextStyle(color: AppColors.muted, fontSize: 11),
          ),
        ],
        const SizedBox(height: 13),
        child,
      ],
    ),
  );
}

InputDecoration _purchaseInput(String label) => InputDecoration(
  labelText: label,
  filled: true,
  fillColor: AppColors.canvas,
  contentPadding: const EdgeInsets.symmetric(horizontal: 13, vertical: 13),
  border: OutlineInputBorder(
    borderRadius: BorderRadius.circular(11),
    borderSide: BorderSide.none,
  ),
  enabledBorder: OutlineInputBorder(
    borderRadius: BorderRadius.circular(11),
    borderSide: const BorderSide(color: AppColors.line),
  ),
  focusedBorder: OutlineInputBorder(
    borderRadius: BorderRadius.circular(11),
    borderSide: const BorderSide(color: AppColors.accent, width: 1.4),
  ),
);

String _formatPurchaseMoney(String amount, String currency) {
  final symbol = switch (currency.toUpperCase()) {
    'NGN' => '\u20A6',
    'USD' => r'$',
    'GBP' => '\u00A3',
    _ => '$currency ',
  };
  return '$symbol$amount';
}
