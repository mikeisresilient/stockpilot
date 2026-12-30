import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../../app/theme/app_theme.dart';
import '../../auth/application/auth_controller.dart';
import '../../auth/domain/business.dart';
import '../../products/application/products_providers.dart';
import '../../products/domain/product.dart';
import '../application/inventory_providers.dart';
import '../data/inventory_repository.dart';
import '../domain/inventory.dart';

class InventoryScreen extends ConsumerWidget {
  const InventoryScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final auth = ref.watch(authControllerProvider);
    return auth.when(
      loading: () => const _InventoryScaffold(
        child: Center(child: CircularProgressIndicator()),
      ),
      error: (_, _) => const _InventoryScaffold(
        child: _InventoryMessage(
          icon: Icons.error_outline_rounded,
          title: 'Session unavailable',
          message: 'Your business session could not be loaded.',
        ),
      ),
      data: (state) {
        final business = state.selectedBusiness;
        if (business == null) {
          return const _InventoryScaffold(
            child: _InventoryMessage(
              icon: Icons.store_outlined,
              title: 'No workspace selected',
              message: 'Select a business workspace to manage inventory.',
            ),
          );
        }
        if (!business.hasPermission('inventory.view')) {
          return const _InventoryScaffold(
            child: _InventoryMessage(
              icon: Icons.lock_outline_rounded,
              title: 'Inventory access unavailable',
              message:
                  'Your business role does not include inventory visibility.',
            ),
          );
        }
        return _InventoryWorkspace(business: business);
      },
    );
  }
}

class _InventoryWorkspace extends StatelessWidget {
  const _InventoryWorkspace({required this.business});

  final Business business;

  @override
  Widget build(BuildContext context) {
    return DefaultTabController(
      length: 3,
      child: _InventoryScaffold(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(22, 18, 22, 12),
              child: Wrap(
                alignment: WrapAlignment.spaceBetween,
                crossAxisAlignment: WrapCrossAlignment.center,
                runSpacing: 10,
                children: [
                  const Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'Inventory',
                        style: TextStyle(
                          color: AppColors.ink,
                          fontSize: 23,
                          fontWeight: FontWeight.w900,
                        ),
                      ),
                      SizedBox(height: 4),
                      Text(
                        'Track stock, locations and every inventory movement.',
                        style: TextStyle(color: AppColors.muted, fontSize: 12),
                      ),
                    ],
                  ),
                  Text(
                    business.name,
                    style: const TextStyle(
                      color: AppColors.muted,
                      fontSize: 12,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ],
              ),
            ),
            const TabBar(
              isScrollable: true,
              tabAlignment: TabAlignment.start,
              labelColor: AppColors.accent,
              unselectedLabelColor: AppColors.muted,
              indicatorColor: AppColors.accent,
              tabs: [
                Tab(icon: Icon(Icons.inventory_2_outlined), text: 'Stock'),
                Tab(icon: Icon(Icons.warehouse_outlined), text: 'Locations'),
                Tab(icon: Icon(Icons.history_rounded), text: 'Movements'),
              ],
            ),
            Expanded(
              child: TabBarView(
                children: [
                  _BalancesTab(business: business),
                  _LocationsTab(business: business),
                  _MovementsTab(business: business),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _BalancesTab extends ConsumerStatefulWidget {
  const _BalancesTab({required this.business});

  final Business business;

  @override
  ConsumerState<_BalancesTab> createState() => _BalancesTabState();
}

class _BalancesTabState extends ConsumerState<_BalancesTab> {
  int? _locationId;
  bool _lowStockOnly = false;
  int _page = 1;

  @override
  Widget build(BuildContext context) {
    final query = InventoryBalanceQuery(
      businessId: widget.business.id,
      locationId: _locationId,
      lowStockOnly: _lowStockOnly,
      page: _page,
    );
    final balances = ref.watch(inventoryBalancesProvider(query));
    final locations = ref.watch(inventoryLocationsProvider(widget.business.id));
    final canAdjust = widget.business.hasPermission('inventory.adjust');
    final canTransfer = widget.business.hasPermission('inventory.transfer');

    return RefreshIndicator(
      onRefresh: () async {
        ref.invalidate(inventoryBalancesProvider(query));
        ref.invalidate(inventoryLocationsProvider(widget.business.id));
        await ref.read(inventoryBalancesProvider(query).future);
      },
      child: ListView(
        padding: const EdgeInsets.fromLTRB(20, 16, 20, 28),
        children: [
          Wrap(
            spacing: 9,
            runSpacing: 9,
            children: [
              if (canAdjust)
                _ActionButton(
                  label: 'Receive stock',
                  icon: Icons.add_box_outlined,
                  onPressed: () =>
                      _openAction(InventoryActionType.receive, query),
                ),
              if (canAdjust)
                _ActionButton(
                  label: 'Adjust stock',
                  icon: Icons.tune_rounded,
                  onPressed: () =>
                      _openAction(InventoryActionType.adjust, query),
                  tonal: true,
                ),
              if (canTransfer)
                _ActionButton(
                  label: 'Transfer stock',
                  icon: Icons.swap_horiz_rounded,
                  onPressed: () =>
                      _openAction(InventoryActionType.transfer, query),
                  tonal: true,
                ),
              if (canAdjust)
                _ActionButton(
                  label: 'Reorder level',
                  icon: Icons.notifications_active_outlined,
                  onPressed: () =>
                      _openAction(InventoryActionType.reorder, query),
                  tonal: true,
                ),
            ],
          ),
          const SizedBox(height: 16),
          locations.when(
            loading: () => const LinearProgressIndicator(minHeight: 2),
            error: (error, _) =>
                _InlineError(message: inventoryErrorMessage(error)),
            data: (items) => Wrap(
              spacing: 12,
              runSpacing: 10,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                SizedBox(
                  width: 260,
                  child: _LabeledDropdown<int?>(
                    label: 'Stock location',
                    value: _locationId,
                    items: [
                      const DropdownMenuItem<int?>(
                        value: null,
                        child: Text('All locations'),
                      ),
                      ...items.map(
                        (location) => DropdownMenuItem<int?>(
                          value: location.id,
                          child: Text(location.name),
                        ),
                      ),
                    ],
                    onChanged: (value) => setState(() {
                      _locationId = value;
                      _page = 1;
                    }),
                  ),
                ),
                FilterChip(
                  label: const Text('Low stock only'),
                  selected: _lowStockOnly,
                  onSelected: (value) => setState(() {
                    _lowStockOnly = value;
                    _page = 1;
                  }),
                ),
              ],
            ),
          ),
          const SizedBox(height: 14),
          balances.when(
            loading: () => const Padding(
              padding: EdgeInsets.all(36),
              child: Center(child: CircularProgressIndicator()),
            ),
            error: (error, _) =>
                _InlineError(message: inventoryErrorMessage(error)),
            data: (page) {
              if (page.items.isEmpty) {
                return const _EmptyPanel(
                  icon: Icons.inventory_2_outlined,
                  title: 'No stock balances yet',
                  message: 'Create a product, then receive stock into a location to get started.',
                );
              }
              return Column(
                children: [
                  ...page.items.map(
                    (balance) => _BalanceCard(balance: balance),
                  ),
                  if (page.lastPage > 1) ...[
                    const SizedBox(height: 12),
                    _Pagination(
                      current: page.currentPage,
                      last: page.lastPage,
                      onPrevious: page.currentPage > 1
                          ? () => setState(() => _page--)
                          : null,
                      onNext: page.currentPage < page.lastPage
                          ? () => setState(() => _page++)
                          : null,
                    ),
                  ],
                ],
              );
            },
          ),
        ],
      ),
    );
  }

  Future<void> _openAction(
    InventoryActionType type,
    InventoryBalanceQuery query,
  ) async {
    final changed = await showDialog<bool>(
      context: context,
      barrierDismissible: false,
      builder: (_) =>
          InventoryActionDialog(businessId: widget.business.id, action: type),
    );
    if (!mounted || changed != true) return;
    ref.invalidate(inventoryBalancesProvider(query));
    ref.invalidate(inventoryLocationsProvider(widget.business.id));
    ref.invalidate(
      inventoryMovementsProvider(
        InventoryMovementQuery(businessId: widget.business.id),
      ),
    );
  }
}

class _LocationsTab extends ConsumerWidget {
  const _LocationsTab({required this.business});

  final Business business;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final locations = ref.watch(inventoryLocationsProvider(business.id));
    final canCreate = business.hasPermission('inventory.adjust');
    return RefreshIndicator(
      onRefresh: () async {
        ref.invalidate(inventoryLocationsProvider(business.id));
        await ref.read(inventoryLocationsProvider(business.id).future);
      },
      child: ListView(
        padding: const EdgeInsets.fromLTRB(20, 18, 20, 28),
        children: [
          Row(
            children: [
              const Expanded(
                child: Text(
                  'Stock locations',
                  style: TextStyle(
                    color: AppColors.ink,
                    fontSize: 17,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
              if (canCreate)
                FilledButton.icon(
                  onPressed: () async {
                    final created = await showDialog<bool>(
                      context: context,
                      builder: (_) =>
                          _CreateLocationDialog(businessId: business.id),
                    );
                    if (created == true) {
                      ref.invalidate(inventoryLocationsProvider(business.id));
                    }
                  },
                  icon: const Icon(Icons.add_rounded),
                  label: const Text('Add location'),
                ),
            ],
          ),
          const SizedBox(height: 14),
          locations.when(
            loading: () => const Padding(
              padding: EdgeInsets.all(32),
              child: Center(child: CircularProgressIndicator()),
            ),
            error: (error, _) =>
                _InlineError(message: inventoryErrorMessage(error)),
            data: (items) => items.isEmpty
                ? const _EmptyPanel(
                    icon: Icons.warehouse_outlined,
                    title: 'No locations found',
                    message: 'Stock locations will appear here when available.',
                  )
                : Column(
                    children: items.map((location) {
                      return Container(
                        margin: const EdgeInsets.only(bottom: 10),
                        padding: const EdgeInsets.all(15),
                        decoration: _panelDecoration(),
                        child: Row(
                          children: [
                            Container(
                              width: 42,
                              height: 42,
                              decoration: BoxDecoration(
                                color: AppColors.accentLight,
                                borderRadius: BorderRadius.circular(12),
                              ),
                              child: const Icon(
                                Icons.warehouse_outlined,
                                color: AppColors.accent,
                              ),
                            ),
                            const SizedBox(width: 12),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    location.name,
                                    style: const TextStyle(
                                      color: AppColors.ink,
                                      fontWeight: FontWeight.w800,
                                    ),
                                  ),
                                  const SizedBox(height: 3),
                                  Text(
                                    [
                                      if (location.code?.isNotEmpty == true)
                                        location.code!,
                                      if (location.address?.isNotEmpty == true)
                                        location.address!,
                                      location.isDefault
                                          ? 'Default location'
                                          : 'Additional location',
                                    ].join(' • '),
                                    maxLines: 2,
                                    overflow: TextOverflow.ellipsis,
                                    style: const TextStyle(
                                      color: AppColors.muted,
                                      fontSize: 11,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                            _StatusPill(status: location.status),
                          ],
                        ),
                      );
                    }).toList(),
                  ),
          ),
        ],
      ),
    );
  }
}

class _MovementsTab extends ConsumerStatefulWidget {
  const _MovementsTab({required this.business});

  final Business business;

  @override
  ConsumerState<_MovementsTab> createState() => _MovementsTabState();
}

class _MovementsTabState extends ConsumerState<_MovementsTab> {
  String? _type;
  int _page = 1;

  static const _types = <String, String>{
    'opening': 'Opening stock',
    'receipt': 'Stock receipt',
    'adjustment_in': 'Adjustment in',
    'adjustment_out': 'Adjustment out',
    'transfer_in': 'Transfer in',
    'transfer_out': 'Transfer out',
    'sale': 'Sale',
    'sale_return': 'Sale return',
  };

  @override
  Widget build(BuildContext context) {
    final query = InventoryMovementQuery(
      businessId: widget.business.id,
      type: _type,
      page: _page,
    );
    final movements = ref.watch(inventoryMovementsProvider(query));
    return RefreshIndicator(
      onRefresh: () async {
        ref.invalidate(inventoryMovementsProvider(query));
        await ref.read(inventoryMovementsProvider(query).future);
      },
      child: ListView(
        padding: const EdgeInsets.fromLTRB(20, 18, 20, 28),
        children: [
          const Text(
            'Movement history',
            style: TextStyle(
              color: AppColors.ink,
              fontSize: 17,
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: 10),
          SizedBox(
            width: 280,
            child: _LabeledDropdown<String?>(
              label: 'Movement type',
              value: _type,
              items: [
                const DropdownMenuItem<String?>(
                  value: null,
                  child: Text('All movement types'),
                ),
                ..._types.entries.map(
                  (entry) => DropdownMenuItem<String?>(
                    value: entry.key,
                    child: Text(entry.value),
                  ),
                ),
              ],
              onChanged: (value) => setState(() {
                _type = value;
                _page = 1;
              }),
            ),
          ),
          const SizedBox(height: 14),
          movements.when(
            loading: () => const Padding(
              padding: EdgeInsets.all(32),
              child: Center(child: CircularProgressIndicator()),
            ),
            error: (error, _) =>
                _InlineError(message: inventoryErrorMessage(error)),
            data: (page) => page.items.isEmpty
                ? const _EmptyPanel(
                    icon: Icons.history_rounded,
                    title: 'No movements yet',
                    message: 'Receipts, adjustments, transfers and sales will appear here.',
                  )
                : Column(
                    children: [
                      ...page.items.map(
                        (movement) => _MovementCard(movement: movement),
                      ),
                      if (page.lastPage > 1) ...[
                        const SizedBox(height: 12),
                        _Pagination(
                          current: page.currentPage,
                          last: page.lastPage,
                          onPrevious: page.currentPage > 1
                              ? () => setState(() => _page--)
                              : null,
                          onNext: page.currentPage < page.lastPage
                              ? () => setState(() => _page++)
                              : null,
                        ),
                      ],
                    ],
                  ),
          ),
        ],
      ),
    );
  }
}

enum InventoryActionType { receive, adjust, transfer, reorder }

class InventoryActionDialog extends ConsumerStatefulWidget {
  const InventoryActionDialog({
    required this.businessId,
    required this.action,
    super.key,
  });

  final int businessId;
  final InventoryActionType action;

  @override
  ConsumerState<InventoryActionDialog> createState() =>
      _InventoryActionDialogState();
}

class _InventoryActionDialogState extends ConsumerState<InventoryActionDialog> {
  final _formKey = GlobalKey<FormState>();
  final _quantity = TextEditingController();
  final _reference = TextEditingController();
  final _notes = TextEditingController();
  final _reorderLevel = TextEditingController();
  int? _productId;
  int? _locationId;
  int? _toLocationId;
  String _direction = 'increase';
  bool _saving = false;

  String get _title => switch (widget.action) {
    InventoryActionType.receive => 'Receive stock',
    InventoryActionType.adjust => 'Adjust stock',
    InventoryActionType.transfer => 'Transfer stock',
    InventoryActionType.reorder => 'Set reorder level',
  };

  @override
  void dispose() {
    _quantity.dispose();
    _reference.dispose();
    _notes.dispose();
    _reorderLevel.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final locations = ref.watch(inventoryLocationsProvider(widget.businessId));
    final products = ref.watch(
      productsPageProvider(
        ProductQuery(businessId: widget.businessId, status: 'active'),
      ),
    );
    return AlertDialog(
      title: Text(_title),
      content: SizedBox(
        width: 460,
        child: locations.when(
          loading: () => const SizedBox(
            height: 90,
            child: Center(child: CircularProgressIndicator()),
          ),
          error: (error, _) =>
              _InlineError(message: inventoryErrorMessage(error)),
          data: (locationItems) => products.when(
            loading: () => const SizedBox(
              height: 90,
              child: Center(child: CircularProgressIndicator()),
            ),
            error: (error, _) =>
                _InlineError(message: inventoryErrorMessage(error)),
            data: (productPage) {
              final activeLocations = locationItems
                  .where((item) => item.status == 'active')
                  .toList(growable: false);
              final activeProducts = productPage.items
                  .where((item) => item.status == 'active')
                  .toList(growable: false);
              if (activeProducts.isEmpty || activeLocations.isEmpty) {
                return _EmptyPanel(
                  icon: activeProducts.isEmpty
                      ? Icons.inventory_2_outlined
                      : Icons.warehouse_outlined,
                  title: activeProducts.isEmpty
                      ? 'No active products'
                      : 'No active locations',
                  message: activeProducts.isEmpty
                      ? 'Create a product before changing its stock.'
                      : 'Create an active stock location before continuing.',
                );
              }
              final chosenLocation =
                  _locationId ??
                  _firstOrNull(activeLocations.where((item) => item.isDefault))
                      ?.id ??
                  activeLocations.first.id;
              final chosenProduct = _productId ?? activeProducts.first.id;
              final chosenToLocation =
                  _toLocationId ??
                  (_firstOrNull(
                    activeLocations.where((item) => item.id != chosenLocation),
                  )?.id);
              return SingleChildScrollView(
                child: Form(
                  key: _formKey,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      _LabeledDropdown<int>(
                        label: 'Product',
                        value: chosenProduct,
                        items: activeProducts
                            .map(
                              (product) => DropdownMenuItem<int>(
                                value: product.id,
                                child: Text(
                                  '${product.name} • ${product.sku}',
                                  overflow: TextOverflow.ellipsis,
                                ),
                              ),
                            )
                            .toList(),
                        onChanged: (value) =>
                            setState(() => _productId = value),
                      ),
                      const SizedBox(height: 12),
                      if (widget.action == InventoryActionType.transfer) ...[
                        _LabeledDropdown<int>(
                          label: 'From location',
                          value: chosenLocation,
                          items: activeLocations
                              .map(
                                (location) => DropdownMenuItem<int>(
                                  value: location.id,
                                  child: Text(location.name),
                                ),
                              )
                              .toList(),
                          onChanged: (value) => setState(() {
                            _locationId = value;
                            if (_toLocationId == value) _toLocationId = null;
                          }),
                        ),
                        const SizedBox(height: 12),
                        _LabeledDropdown<int?>(
                          label: 'To location',
                          value: chosenToLocation,
                          items: activeLocations
                              .where(
                                (location) => location.id != chosenLocation,
                              )
                              .map(
                                (location) => DropdownMenuItem<int?>(
                                  value: location.id,
                                  child: Text(location.name),
                                ),
                              )
                              .toList(),
                          onChanged: (value) =>
                              setState(() => _toLocationId = value),
                        ),
                      ] else ...[
                        _LabeledDropdown<int>(
                          label: 'Stock location',
                          value: chosenLocation,
                          items: activeLocations
                              .map(
                                (location) => DropdownMenuItem<int>(
                                  value: location.id,
                                  child: Text(location.name),
                                ),
                              )
                              .toList(),
                          onChanged: (value) =>
                              setState(() => _locationId = value),
                        ),
                      ],
                      if (widget.action == InventoryActionType.adjust) ...[
                        const SizedBox(height: 12),
                        _LabeledDropdown<String>(
                          label: 'Adjustment direction',
                          value: _direction,
                          items: const [
                            DropdownMenuItem(
                              value: 'increase',
                              child: Text('Increase stock'),
                            ),
                            DropdownMenuItem(
                              value: 'decrease',
                              child: Text('Decrease stock'),
                            ),
                          ],
                          onChanged: (value) =>
                              setState(() => _direction = value ?? 'increase'),
                        ),
                      ],
                      const SizedBox(height: 12),
                      TextFormField(
                        controller: widget.action == InventoryActionType.reorder
                            ? _reorderLevel
                            : _quantity,
                        keyboardType: const TextInputType.numberWithOptions(
                          decimal: true,
                        ),
                        decoration: InputDecoration(
                          labelText:
                              widget.action == InventoryActionType.reorder
                              ? 'Reorder threshold'
                              : 'Quantity',
                          hintText: '0.000',
                        ),
                        validator: (value) {
                          final text = value?.trim() ?? '';
                          if (!RegExp(r'^\d{1,11}(?:\.\d{1,3})?$')
                              .hasMatch(text)) {
                            return 'Enter a valid quantity (up to 3 decimals).';
                          }
                          if (double.tryParse(text) == null ||
                              (widget.action != InventoryActionType.reorder &&
                                  double.parse(text) <= 0)) {
                            return widget.action == InventoryActionType.reorder
                                ? 'Enter a valid reorder threshold.'
                                : 'Quantity must be greater than zero.';
                          }
                          return null;
                        },
                      ),
                      if (widget.action != InventoryActionType.reorder) ...[
                        const SizedBox(height: 12),
                        TextFormField(
                          controller: _reference,
                          decoration: const InputDecoration(
                            labelText: 'Reference (optional)',
                          ),
                        ),
                        const SizedBox(height: 12),
                        TextFormField(
                          controller: _notes,
                          maxLines: 2,
                          decoration: const InputDecoration(
                            labelText: 'Notes (optional)',
                          ),
                        ),
                      ],
                      if (widget.action == InventoryActionType.transfer &&
                          chosenToLocation == null) ...[
                        const SizedBox(height: 8),
                        const Text(
                          'A transfer requires two different active locations.',
                          style: TextStyle(color: AppColors.red, fontSize: 12),
                        ),
                      ],
                    ],
                  ),
                ),
              );
            },
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: _saving ? null : () => Navigator.of(context).pop(false),
          child: const Text('Cancel'),
        ),
        FilledButton(
          onPressed: _saving ? null : _submit,
          child: _saving
              ? const SizedBox(
                  width: 18,
                  height: 18,
                  child: CircularProgressIndicator(strokeWidth: 2),
                )
              : const Text('Confirm'),
        ),
      ],
    );
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    final locations = ref
        .read(inventoryLocationsProvider(widget.businessId))
        .asData
        ?.value;
    final products = ref
        .read(
          productsPageProvider(
            ProductQuery(businessId: widget.businessId, status: 'active'),
          ),
        )
        .asData
        ?.value;
    if (locations == null || products == null || products.items.isEmpty) return;
    final activeLocations = locations
        .where((item) => item.status == 'active')
        .toList();
    final locationId =
        _locationId ??
        (_firstOrNull(activeLocations.where((item) => item.isDefault))?.id ??
            (activeLocations.isNotEmpty ? activeLocations.first.id : null));
    final productId = _productId ?? products.items.first.id;
    if (locationId == null) return;
    setState(() => _saving = true);
    try {
      final repository = ref.read(inventoryRepositoryProvider);
      final quantity = _quantity.text.trim();
      switch (widget.action) {
        case InventoryActionType.receive:
          await repository.receiveStock(
            businessId: widget.businessId,
            productId: productId,
            locationId: locationId,
            quantity: quantity,
            reference: _reference.text,
            notes: _notes.text,
          );
          break;
        case InventoryActionType.adjust:
          await repository.adjustStock(
            businessId: widget.businessId,
            productId: productId,
            locationId: locationId,
            direction: _direction,
            quantity: quantity,
            reference: _reference.text,
            notes: _notes.text,
          );
          break;
        case InventoryActionType.transfer:
          final toLocationId =
              _toLocationId ??
              _firstOrNull(
                activeLocations.where((item) => item.id != locationId),
              )?.id;
          if (toLocationId == null) {
            throw const FormatException(
              'Choose a different destination location.',
            );
          }
          await repository.transferStock(
            businessId: widget.businessId,
            productId: productId,
            fromLocationId: locationId,
            toLocationId: toLocationId,
            quantity: quantity,
            reference: _reference.text,
            notes: _notes.text,
          );
          break;
        case InventoryActionType.reorder:
          await repository.updateReorderLevel(
            businessId: widget.businessId,
            productId: productId,
            locationId: locationId,
            reorderLevel: _reorderLevel.text.trim(),
          );
          break;
      }
      if (!mounted) return;
      Navigator.of(context).pop(true);
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(inventoryErrorMessage(error))));
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }
}

class _CreateLocationDialog extends ConsumerStatefulWidget {
  const _CreateLocationDialog({required this.businessId});

  final int businessId;

  @override
  ConsumerState<_CreateLocationDialog> createState() =>
      _CreateLocationDialogState();
}

class _CreateLocationDialogState extends ConsumerState<_CreateLocationDialog> {
  final _formKey = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _code = TextEditingController();
  final _address = TextEditingController();
  bool _saving = false;

  @override
  void dispose() {
    _name.dispose();
    _code.dispose();
    _address.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: const Text('Add stock location'),
      content: SizedBox(
        width: 420,
        child: Form(
          key: _formKey,
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                TextFormField(
                  controller: _name,
                  decoration: const InputDecoration(labelText: 'Location name'),
                  validator: (value) => value == null || value.trim().isEmpty
                      ? 'Enter a location name.'
                      : value.trim().length > 120
                      ? 'Name cannot exceed 120 characters.'
                      : null,
                ),
                const SizedBox(height: 12),
                TextFormField(
                  controller: _code,
                  decoration: const InputDecoration(
                    labelText: 'Location code (optional)',
                  ),
                  validator: (value) {
                    final text = value?.trim() ?? '';
                    if (text.isNotEmpty &&
                        !RegExp(r'^[A-Za-z0-9][A-Za-z0-9._-]{0,49}$')
                            .hasMatch(text)) {
                      return 'Use letters, numbers, dots, underscores or hyphens.';
                    }
                    return null;
                  },
                ),
                const SizedBox(height: 12),
                TextFormField(
                  controller: _address,
                  maxLines: 2,
                  decoration: const InputDecoration(
                    labelText: 'Address (optional)',
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: _saving ? null : () => Navigator.of(context).pop(false),
          child: const Text('Cancel'),
        ),
        FilledButton(
          onPressed: _saving ? null : _submit,
          child: _saving
              ? const SizedBox(
                  width: 18,
                  height: 18,
                  child: CircularProgressIndicator(strokeWidth: 2),
                )
              : const Text('Create location'),
        ),
      ],
    );
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() => _saving = true);
    try {
      await ref.read(inventoryRepositoryProvider).createLocation(
        widget.businessId,
        {
          'name': _name.text.trim(),
          if (_code.text.trim().isNotEmpty) 'code': _code.text.trim(),
          if (_address.text.trim().isNotEmpty) 'address': _address.text.trim(),
        },
      );
      if (!mounted) return;
      Navigator.of(context).pop(true);
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(inventoryErrorMessage(error))));
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }
}

class _InventoryScaffold extends StatelessWidget {
  const _InventoryScaffold({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.canvas,
      body: SafeArea(child: child),
    );
  }
}

class _InventoryMessage extends StatelessWidget {
  const _InventoryMessage({
    required this.icon,
    required this.title,
    required this.message,
  });

  final IconData icon;
  final String title;
  final String message;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(28),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(icon, size: 42, color: AppColors.muted),
            const SizedBox(height: 12),
            Text(title, style: const TextStyle(fontWeight: FontWeight.w800)),
            const SizedBox(height: 6),
            Text(
              message,
              textAlign: TextAlign.center,
              style: const TextStyle(color: AppColors.muted),
            ),
          ],
        ),
      ),
    );
  }
}

class _EmptyPanel extends StatelessWidget {
  const _EmptyPanel({
    required this.icon,
    required this.title,
    required this.message,
  });

  final IconData icon;
  final String title;
  final String message;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(28),
      decoration: _panelDecoration(),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 38, color: AppColors.muted),
          const SizedBox(height: 10),
          Text(
            title,
            style: const TextStyle(
              color: AppColors.ink,
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: 6),
          Text(
            message,
            textAlign: TextAlign.center,
            style: const TextStyle(color: AppColors.muted, fontSize: 12),
          ),
        ],
      ),
    );
  }
}

class _InlineError extends StatelessWidget {
  const _InlineError({required this.message});

  final String message;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.all(18),
      child: Text(message, style: const TextStyle(color: AppColors.red)),
    );
  }
}

class _ActionButton extends StatelessWidget {
  const _ActionButton({
    required this.label,
    required this.icon,
    required this.onPressed,
    this.tonal = false,
  });

  final String label;
  final IconData icon;
  final VoidCallback onPressed;
  final bool tonal;

  @override
  Widget build(BuildContext context) {
    if (tonal) {
      return FilledButton.tonalIcon(
        onPressed: onPressed,
        icon: Icon(icon, size: 17),
        label: Text(label),
      );
    }
    return FilledButton.icon(
      onPressed: onPressed,
      icon: Icon(icon, size: 17),
      label: Text(label),
    );
  }
}

class _BalanceCard extends StatelessWidget {
  const _BalanceCard({required this.balance});

  final InventoryBalance balance;

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(15),
      decoration: _panelDecoration(),
      child: Row(
        children: [
          Container(
            width: 42,
            height: 42,
            decoration: BoxDecoration(
              color: AppColors.accentLight,
              borderRadius: BorderRadius.circular(12),
            ),
            child: const Icon(
              Icons.inventory_2_outlined,
              color: AppColors.accent,
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  balance.product.name,
                  style: const TextStyle(
                    color: AppColors.ink,
                    fontWeight: FontWeight.w800,
                  ),
                ),
                const SizedBox(height: 4),
                Text(
                  '${balance.product.sku} • ${balance.location.name}',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(color: AppColors.muted, fontSize: 11),
                ),
                const SizedBox(height: 5),
                Text(
                  'Reorder level: ${balance.reorderLevel} ${balance.product.unit}',
                  style: const TextStyle(color: AppColors.muted, fontSize: 10),
                ),
              ],
            ),
          ),
          const SizedBox(width: 10),
          Column(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              Text(
                '${balance.quantity} ${balance.product.unit}',
                style: TextStyle(
                  color: balance.isLowStock ? AppColors.red : AppColors.ink,
                  fontWeight: FontWeight.w900,
                  fontSize: 16,
                ),
              ),
              const SizedBox(height: 5),
              if (balance.isLowStock)
                const _StatusPill(status: 'low stock')
              else
                const _StatusPill(status: 'available'),
            ],
          ),
        ],
      ),
    );
  }
}

class _MovementCard extends StatelessWidget {
  const _MovementCard({required this.movement});

  final InventoryMovement movement;

  static const _labels = <String, String>{
    'opening': 'Opening stock',
    'receipt': 'Stock receipt',
    'adjustment_in': 'Adjustment in',
    'adjustment_out': 'Adjustment out',
    'transfer_in': 'Transfer in',
    'transfer_out': 'Transfer out',
    'sale': 'Sale',
    'sale_return': 'Sale return',
  };

  @override
  Widget build(BuildContext context) {
    final date = movement.createdAt;
    final dateLabel = date == null
        ? 'Date unavailable'
        : '${date.toLocal().year.toString().padLeft(4, '0')}-${date.toLocal().month.toString().padLeft(2, '0')}-${date.toLocal().day.toString().padLeft(2, '0')} ${date.toLocal().hour.toString().padLeft(2, '0')}:${date.toLocal().minute.toString().padLeft(2, '0')}';
    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(15),
      decoration: _panelDecoration(),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  movement.product.name,
                  style: const TextStyle(
                    color: AppColors.ink,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
              _StatusPill(status: _labels[movement.type] ?? movement.type),
            ],
          ),
          const SizedBox(height: 6),
          Text(
            '${movement.quantity} ${movement.product.unit} • ${movement.location.name}',
            style: const TextStyle(color: AppColors.muted, fontSize: 11),
          ),
          const SizedBox(height: 6),
          Text(
            '${movement.quantityBefore}  →  ${movement.quantityAfter}',
            style: const TextStyle(
              color: AppColors.ink,
              fontSize: 12,
              fontWeight: FontWeight.w700,
            ),
          ),
          const SizedBox(height: 5),
          Text(
            [
              dateLabel,
              if (movement.reference?.isNotEmpty == true)
                'Ref: ${movement.reference}',
              if (movement.creatorName?.isNotEmpty == true)
                movement.creatorName!,
            ].join(' • '),
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
            style: const TextStyle(color: AppColors.muted, fontSize: 10),
          ),
          if (movement.notes?.isNotEmpty == true) ...[
            const SizedBox(height: 5),
            Text(
              movement.notes!,
              style: const TextStyle(color: AppColors.muted, fontSize: 11),
            ),
          ],
        ],
      ),
    );
  }
}

class _LabeledDropdown<T> extends StatelessWidget {
  const _LabeledDropdown({
    required this.label,
    required this.value,
    required this.items,
    required this.onChanged,
  });

  final String label;
  final T value;
  final List<DropdownMenuItem<T>> items;
  final ValueChanged<T?> onChanged;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          label,
          style: const TextStyle(
            color: AppColors.muted,
            fontSize: 11,
            fontWeight: FontWeight.w700,
          ),
        ),
        const SizedBox(height: 5),
        DropdownButtonFormField<T>(
          initialValue: value,
          isExpanded: true,
          decoration: InputDecoration(
            filled: true,
            fillColor: AppColors.surface,
            contentPadding: const EdgeInsets.symmetric(
              horizontal: 12,
              vertical: 11,
            ),
            border: OutlineInputBorder(
              borderRadius: BorderRadius.circular(11),
              borderSide: const BorderSide(color: AppColors.line),
            ),
            enabledBorder: OutlineInputBorder(
              borderRadius: BorderRadius.circular(11),
              borderSide: const BorderSide(color: AppColors.line),
            ),
          ),
          items: items,
          onChanged: onChanged,
        ),
      ],
    );
  }
}

class _Pagination extends StatelessWidget {
  const _Pagination({
    required this.current,
    required this.last,
    required this.onPrevious,
    required this.onNext,
  });

  final int current;
  final int last;
  final VoidCallback? onPrevious;
  final VoidCallback? onNext;

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        IconButton(
          onPressed: onPrevious,
          icon: const Icon(Icons.chevron_left_rounded),
        ),
        Text(
          '$current / $last',
          style: const TextStyle(
            color: AppColors.muted,
            fontWeight: FontWeight.w700,
          ),
        ),
        IconButton(
          onPressed: onNext,
          icon: const Icon(Icons.chevron_right_rounded),
        ),
      ],
    );
  }
}

class _StatusPill extends StatelessWidget {
  const _StatusPill({required this.status});

  final String status;

  @override
  Widget build(BuildContext context) {
    final low = status == 'low stock';
    final active = status == 'active' || status == 'available';
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 5),
      decoration: BoxDecoration(
        color: low
            ? AppColors.red.withValues(alpha: 0.09)
            : active
            ? AppColors.accentLight
            : AppColors.canvas,
        borderRadius: BorderRadius.circular(30),
      ),
      child: Text(
        status,
        style: TextStyle(
          color: low
              ? AppColors.red
              : active
              ? AppColors.accent
              : AppColors.muted,
          fontSize: 9,
          fontWeight: FontWeight.w800,
        ),
      ),
    );
  }
}

T? _firstOrNull<T>(Iterable<T> values) => values.isEmpty ? null : values.first;

BoxDecoration _panelDecoration() => BoxDecoration(
  color: AppColors.surface,
  borderRadius: BorderRadius.circular(15),
  border: Border.all(color: AppColors.line),
);
