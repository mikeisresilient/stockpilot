import 'package:material_ui/material_ui.dart';

import '../../../app/theme/app_theme.dart';
import '../domain/product.dart';

class ProductFormDialog extends StatefulWidget {
  const ProductFormDialog({
    required this.categories,
    this.canChooseCategory = true,
    this.product,
    super.key,
  });

  final List<ProductCategory> categories;
  final bool canChooseCategory;
  final ProductRecord? product;

  @override
  State<ProductFormDialog> createState() => _ProductFormDialogState();
}

class _ProductFormDialogState extends State<ProductFormDialog> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _name;
  late final TextEditingController _sku;
  late final TextEditingController _barcode;
  late final TextEditingController _unit;
  late final TextEditingController _cost;
  late final TextEditingController _selling;
  late final TextEditingController _description;
  int? _categoryId;

  @override
  void initState() {
    super.initState();
    final product = widget.product;
    _name = TextEditingController(text: product?.name ?? '');
    _sku = TextEditingController(text: product?.sku ?? '');
    _barcode = TextEditingController(text: product?.barcode ?? '');
    _unit = TextEditingController(text: product?.unit ?? 'piece');
    _cost = TextEditingController(text: product?.costPrice ?? '0.00');
    _selling = TextEditingController(text: product?.sellingPrice ?? '0.00');
    _description = TextEditingController(text: product?.description ?? '');
    final existingCategoryId = product?.categoryId;
    _categoryId =
        existingCategoryId != null &&
            widget.categories.any(
              (category) =>
                  category.id == existingCategoryId &&
                  category.status == 'active',
            )
        ? existingCategoryId
        : null;
  }

  @override
  void dispose() {
    _name.dispose();
    _sku.dispose();
    _barcode.dispose();
    _unit.dispose();
    _cost.dispose();
    _selling.dispose();
    _description.dispose();
    super.dispose();
  }

  String? _requiredText(String? value) =>
      value == null || value.trim().isEmpty ? 'This field is required.' : null;

  String? _priceValidator(String? value) {
    final text = value?.trim() ?? '';
    if (text.isEmpty) return 'Enter a price.';
    if (!RegExp(r'^\d{1,12}(?:\.\d{1,2})?$').hasMatch(text)) {
      return 'Use a non-negative amount with up to 2 decimal places.';
    }
    return null;
  }

  void _submit() {
    if (!_formKey.currentState!.validate()) return;
    final payload = <String, dynamic>{
      'name': _name.text.trim(),
      'barcode': _barcode.text.trim().isEmpty ? null : _barcode.text.trim(),
      'description': _description.text.trim().isEmpty
          ? null
          : _description.text.trim(),
      'unit': _unit.text.trim().isEmpty ? 'piece' : _unit.text.trim(),
      'cost_price': _cost.text.trim(),
      'selling_price': _selling.text.trim(),
    };
    if (widget.canChooseCategory) payload['category_id'] = _categoryId;
    if (_sku.text.trim().isNotEmpty) payload['sku'] = _sku.text.trim();
    Navigator.of(context).pop(payload);
  }

  @override
  Widget build(BuildContext context) {
    final editing = widget.product != null;
    return AlertDialog(
      title: Text(editing ? 'Edit product' : 'Add product'),
      content: SizedBox(
        width: 520,
        child: SingleChildScrollView(
          child: Form(
            key: _formKey,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                TextFormField(
                  controller: _name,
                  decoration: _decoration('Product name *'),
                  validator: _requiredText,
                  textCapitalization: TextCapitalization.words,
                ),
                const SizedBox(height: 12),
                if (widget.canChooseCategory)
                  DropdownButtonFormField<int?>(
                    initialValue: _categoryId,
                    isExpanded: true,
                    decoration: _decoration('Category'),
                    items: [
                      const DropdownMenuItem<int?>(
                        value: null,
                        child: Text('Uncategorised'),
                      ),
                      ...widget.categories
                          .where((c) => c.status == 'active')
                          .map(
                            (category) => DropdownMenuItem<int?>(
                              value: category.id,
                              child: Text(category.name),
                            ),
                          ),
                    ],
                    onChanged: (value) => setState(() => _categoryId = value),
                  ),
                const SizedBox(height: 12),
                TextFormField(
                  controller: _sku,
                  decoration: _decoration('SKU (optional, generated if blank)'),
                  textCapitalization: TextCapitalization.characters,
                ),
                const SizedBox(height: 12),
                TextFormField(
                  controller: _barcode,
                  decoration: _decoration('Barcode (optional)'),
                ),
                const SizedBox(height: 12),
                TextFormField(
                  controller: _unit,
                  decoration: _decoration('Unit (e.g. piece, kg, litre)'),
                ),
                const SizedBox(height: 12),
                Row(
                  children: [
                    Expanded(
                      child: TextFormField(
                        controller: _cost,
                        keyboardType: const TextInputType.numberWithOptions(
                          decimal: true,
                        ),
                        decoration: _decoration('Cost price *'),
                        validator: _priceValidator,
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: TextFormField(
                        controller: _selling,
                        keyboardType: const TextInputType.numberWithOptions(
                          decimal: true,
                        ),
                        decoration: _decoration('Selling price *'),
                        validator: _priceValidator,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 12),
                TextFormField(
                  controller: _description,
                  decoration: _decoration('Description (optional)'),
                  minLines: 2,
                  maxLines: 4,
                ),
              ],
            ),
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: const Text('Cancel'),
        ),
        FilledButton(
          onPressed: _submit,
          child: Text(editing ? 'Save changes' : 'Create product'),
        ),
      ],
    );
  }

  InputDecoration _decoration(String label) => InputDecoration(
    labelText: label,
    filled: true,
    fillColor: AppColors.canvas,
    border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
    contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 13),
  );
}
