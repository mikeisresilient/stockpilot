import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../../app/theme/app_theme.dart';
import '../../auth/application/auth_controller.dart';
import '../../auth/domain/business.dart';
import '../../sales/application/sales_providers.dart';
import '../application/products_providers.dart';
import '../data/products_repository.dart';
import '../domain/product.dart';
import 'category_form_dialog.dart';
import 'product_form_dialog.dart';

class ProductsScreen extends ConsumerWidget {
  const ProductsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final auth = ref.watch(authControllerProvider);
    return auth.when(
      loading: () => const _ProductsScaffold(
        child: Center(child: CircularProgressIndicator()),
      ),
      error: (_, _) => const _ProductsScaffold(
        child: _EmptyState(
          icon: Icons.error_outline,
          title: 'Session unavailable',
          message: 'Your business session could not be loaded.',
        ),
      ),
      data: (state) {
        final business = state.selectedBusiness;
        if (business == null) {
          return const _ProductsScaffold(
            child: _EmptyState(
              icon: Icons.store_outlined,
              title: 'No workspace selected',
              message: 'Select a business workspace to manage products.',
            ),
          );
        }
        if (!business.hasPermission('products.view')) {
          return const _ProductsScaffold(
            child: _EmptyState(
              icon: Icons.lock_outline,
              title: 'Product access unavailable',
              message:
                  'Your business role does not include product visibility.',
            ),
          );
        }
        return _ProductsWorkspace(business: business);
      },
    );
  }
}

class _ProductsWorkspace extends ConsumerStatefulWidget {
  const _ProductsWorkspace({required this.business});
  final Business business;

  @override
  ConsumerState<_ProductsWorkspace> createState() => _ProductsWorkspaceState();
}

class _ProductsWorkspaceState extends ConsumerState<_ProductsWorkspace> {
  final _searchController = TextEditingController();
  String _search = '';
  String? _status;
  int? _categoryId;
  int _page = 1;
  bool _showCategories = false;
  bool _working = false;

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  void _refresh() {
    ref.invalidate(productsPageProvider);
    ref.invalidate(productCategoriesProvider(widget.business.id));
  }

  Future<void> _runMutation(
    Future<void> Function() action,
    String success,
  ) async {
    if (_working) return;
    setState(() => _working = true);
    try {
      await action();
      if (!mounted) return;
      _refresh();
      ref.invalidate(salesCheckoutCatalogProvider(widget.business.id));
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(success)));
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(productsErrorMessage(error))));
    } finally {
      if (mounted) setState(() => _working = false);
    }
  }

  Future<void> _createOrEditProduct({ProductRecord? product}) async {
    final categories = widget.business.hasPermission('categories.view')
        ? await ref
              .read(productCategoriesProvider(widget.business.id).future)
              .catchError((_) => <ProductCategory>[])
        : <ProductCategory>[];
    if (!mounted) return;
    final payload = await showDialog<Map<String, dynamic>>(
      context: context,
      builder: (_) => ProductFormDialog(
        categories: categories,
        canChooseCategory: widget.business.hasPermission('categories.view'),
        product: product,
      ),
    );
    if (payload == null || !mounted) return;
    await _runMutation(
      () async {
        final repository = ref.read(productsRepositoryProvider);
        if (product == null) {
          await repository.createProduct(widget.business.id, payload);
        } else {
          await repository.updateProduct(
            widget.business.id,
            product.id,
            payload,
          );
        }
      },
      product == null
          ? 'Product created successfully.'
          : 'Product updated successfully.',
    );
  }

  Future<void> _createOrEditCategory({ProductCategory? category}) async {
    final payload = await showDialog<Map<String, dynamic>>(
      context: context,
      builder: (_) => CategoryFormDialog(category: category),
    );
    if (payload == null || !mounted) return;
    await _runMutation(
      () async {
        final repository = ref.read(productsRepositoryProvider);
        if (category == null) {
          await repository.createCategory(widget.business.id, payload);
        } else {
          await repository.updateCategory(
            widget.business.id,
            category.id,
            payload,
          );
        }
      },
      category == null
          ? 'Category created successfully.'
          : 'Category updated successfully.',
    );
  }

  Future<void> _confirmArchive({
    required String name,
    required Future<void> Function() archive,
  }) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Archive item?'),
        content: Text(
          'Archive "$name"? It will no longer appear in active lists.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: const Text('Cancel'),
          ),
          FilledButton.tonal(
            onPressed: () => Navigator.pop(dialogContext, true),
            child: const Text('Archive'),
          ),
        ],
      ),
    );
    if (confirmed == true && mounted) {
      await _runMutation(archive, 'Item archived successfully.');
    }
  }

  @override
  Widget build(BuildContext context) {
    final business = widget.business;
    final canViewCategories = business.hasPermission('categories.view');
    final categoriesAsync = canViewCategories
        ? ref.watch(productCategoriesProvider(business.id))
        : const AsyncData<List<ProductCategory>>(<ProductCategory>[]);
    final categories =
        categoriesAsync.asData?.value ?? const <ProductCategory>[];
    final query = ProductQuery(
      businessId: business.id,
      search: _search,
      status: _status,
      categoryId: _categoryId,
      page: _page,
    );
    final productsAsync = ref.watch(productsPageProvider(query));
    final canCreateProduct = business.hasPermission('products.create');
    final canCreateCategory = business.hasPermission('categories.create');
    final canManageCategories =
        canViewCategories ||
        canCreateCategory ||
        business.hasPermission('categories.update') ||
        business.hasPermission('categories.archive');

    return _ProductsScaffold(
      child: LayoutBuilder(
        builder: (context, constraints) {
          final compact = constraints.maxWidth < 720;
          return SingleChildScrollView(
            padding: EdgeInsets.all(compact ? 16 : 26),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Wrap(
                  alignment: WrapAlignment.spaceBetween,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  spacing: 12,
                  runSpacing: 12,
                  children: [
                    Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const Text(
                          'Products & categories',
                          style: TextStyle(
                            fontSize: 23,
                            fontWeight: FontWeight.w900,
                            color: AppColors.ink,
                          ),
                        ),
                        const SizedBox(height: 5),
                        Text(
                          'Manage the catalogue for ${business.name}.',
                          style: const TextStyle(
                            color: AppColors.muted,
                            fontSize: 13,
                          ),
                        ),
                      ],
                    ),
                    if (!_showCategories && canCreateProduct)
                      FilledButton.icon(
                        onPressed: _working
                            ? null
                            : () => _createOrEditProduct(),
                        icon: const Icon(Icons.add_rounded),
                        label: const Text('Add product'),
                      ),
                    if (_showCategories && canCreateCategory)
                      FilledButton.icon(
                        onPressed: _working
                            ? null
                            : () => _createOrEditCategory(),
                        icon: const Icon(Icons.add_rounded),
                        label: const Text('Add category'),
                      ),
                  ],
                ),
                const SizedBox(height: 20),
                Row(
                  children: [
                    _TabButton(
                      label: 'Products',
                      selected: !_showCategories,
                      onTap: () => setState(() => _showCategories = false),
                    ),
                    const SizedBox(width: 8),
                    if (canManageCategories)
                      _TabButton(
                        label: 'Categories',
                        selected: _showCategories,
                        onTap: () => setState(() => _showCategories = true),
                      ),
                  ],
                ),
                const SizedBox(height: 16),
                if (_showCategories)
                  _buildCategories(categoriesAsync)
                else ...[
                  if (categoriesAsync.hasError && canViewCategories)
                    const _InlineNotice(
                      message: 'Categories could not be loaded. Product management is still available.',
                    ),
                  Wrap(
                    spacing: 10,
                    runSpacing: 10,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      SizedBox(
                        width: compact ? constraints.maxWidth - 32 : 320,
                        child: TextField(
                          controller: _searchController,
                          onSubmitted: (value) => setState(() {
                            _search = value.trim();
                            _page = 1;
                          }),
                          decoration: InputDecoration(
                            hintText: 'Search name, SKU or barcode',
                            prefixIcon: const Icon(Icons.search_rounded),
                            suffixIcon: IconButton(
                              icon: const Icon(Icons.arrow_forward_rounded),
                              onPressed: () => setState(() {
                                _search = _searchController.text.trim();
                                _page = 1;
                              }),
                            ),
                            filled: true,
                            fillColor: AppColors.surface,
                            border: OutlineInputBorder(
                              borderRadius: BorderRadius.circular(12),
                              borderSide: const BorderSide(
                                color: AppColors.line,
                              ),
                            ),
                          ),
                          onChanged: (value) {
                            if (value.isEmpty && _search.isNotEmpty) {
                              setState(() {
                                _search = '';
                                _page = 1;
                              });
                            }
                          },
                        ),
                      ),
                      SizedBox(
                        width: compact ? 150 : 170,
                        child: DropdownButtonFormField<String?>(
                          initialValue: _status,
                          isExpanded: true,
                          decoration: _filterDecoration('Status'),
                          items: const [
                            DropdownMenuItem<String?>(
                              value: null,
                              child: Text('All statuses'),
                            ),
                            DropdownMenuItem<String?>(
                              value: 'active',
                              child: Text('Active'),
                            ),
                            DropdownMenuItem<String?>(
                              value: 'inactive',
                              child: Text('Inactive'),
                            ),
                          ],
                          onChanged: (value) => setState(() {
                            _status = value;
                            _page = 1;
                          }),
                        ),
                      ),
                      if (canViewCategories && categories.isNotEmpty)
                        SizedBox(
                          width: compact ? 180 : 200,
                          child: DropdownButtonFormField<int?>(
                            initialValue: _categoryId,
                            isExpanded: true,
                            decoration: _filterDecoration('Category'),
                            items: [
                              const DropdownMenuItem<int?>(
                                value: null,
                                child: Text('All categories'),
                              ),
                              ...categories.map(
                                (category) => DropdownMenuItem<int?>(
                                  value: category.id,
                                  child: Text(
                                    category.name,
                                    overflow: TextOverflow.ellipsis,
                                  ),
                                ),
                              ),
                            ],
                            onChanged: (value) => setState(() {
                              _categoryId = value;
                              _page = 1;
                            }),
                          ),
                        ),
                    ],
                  ),
                  const SizedBox(height: 16),
                  productsAsync.when(
                    loading: () => const Padding(
                      padding: EdgeInsets.all(50),
                      child: Center(
                        child: CircularProgressIndicator(
                          color: AppColors.accent,
                        ),
                      ),
                    ),
                    error: (error, _) => _ProductsError(
                      message: productsErrorMessage(error),
                      onRetry: () =>
                          ref.invalidate(productsPageProvider(query)),
                    ),
                    data: (page) => page.items.isEmpty
                        ? _EmptyState(
                            icon: Icons.inventory_2_outlined,
                            title: _search.isEmpty
                                ? 'No products yet'
                                : 'No matching products',
                            message: _search.isEmpty
                                ? 'Add your first product to start building your catalogue. You can create categories to keep items organised.'
                                : 'Try another name, SKU or barcode.',
                          )
                        : Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                '${page.total} product${page.total == 1 ? '' : 's'}',
                                style: const TextStyle(
                                  color: AppColors.muted,
                                  fontWeight: FontWeight.w700,
                                  fontSize: 12,
                                ),
                              ),
                              const SizedBox(height: 10),
                              LayoutBuilder(
                                builder: (context, gridConstraints) {
                                  final columns =
                                      gridConstraints.maxWidth >= 1100
                                      ? 3
                                      : gridConstraints.maxWidth >= 680
                                      ? 2
                                      : 1;
                                  const gap = 12.0;
                                  final width =
                                      (gridConstraints.maxWidth -
                                          gap * (columns - 1)) /
                                      columns;
                                  return Wrap(
                                    spacing: gap,
                                    runSpacing: gap,
                                    children: page.items
                                        .map(
                                          (product) => SizedBox(
                                            width: width,
                                            child: _ProductCard(
                                              product: product,
                                              currency:
                                                  business.currency ?? 'NGN',
                                              canEdit: business.hasPermission(
                                                'products.update',
                                              ),
                                              canArchive: business
                                                  .hasPermission(
                                                    'products.archive',
                                                  ),
                                              onEdit: () =>
                                                  _createOrEditProduct(
                                                    product: product,
                                                  ),
                                              onStatus: (status) => _runMutation(
                                                () async {
                                                  await ref
                                                      .read(
                                                        productsRepositoryProvider,
                                                      )
                                                      .updateProductStatus(
                                                        business.id,
                                                        product.id,
                                                        status,
                                                      );
                                                },
                                                status == 'active'
                                                    ? 'Product activated.'
                                                    : 'Product deactivated.',
                                              ),
                                              onArchive: () => _confirmArchive(
                                                name: product.name,
                                                archive: () => ref
                                                    .read(
                                                      productsRepositoryProvider,
                                                    )
                                                    .archiveProduct(
                                                      business.id,
                                                      product.id,
                                                    ),
                                              ),
                                            ),
                                          ),
                                        )
                                        .toList(),
                                  );
                                },
                              ),
                              if (page.lastPage > 1) ...[
                                const SizedBox(height: 14),
                                Row(
                                  mainAxisAlignment: MainAxisAlignment.end,
                                  children: [
                                    Text(
                                      'Page ${page.currentPage} of ${page.lastPage}',
                                      style: const TextStyle(
                                        color: AppColors.muted,
                                        fontSize: 11,
                                      ),
                                    ),
                                    IconButton(
                                      tooltip: 'Previous page',
                                      onPressed: page.currentPage > 1
                                          ? () => setState(
                                              () =>
                                                  _page = page.currentPage - 1,
                                            )
                                          : null,
                                      icon: const Icon(
                                        Icons.chevron_left_rounded,
                                      ),
                                    ),
                                    IconButton(
                                      tooltip: 'Next page',
                                      onPressed:
                                          page.currentPage < page.lastPage
                                          ? () => setState(
                                              () =>
                                                  _page = page.currentPage + 1,
                                            )
                                          : null,
                                      icon: const Icon(
                                        Icons.chevron_right_rounded,
                                      ),
                                    ),
                                  ],
                                ),
                              ],
                            ],
                          ),
                  ),
                ],
                if (_working) const LinearProgressIndicator(minHeight: 2),
              ],
            ),
          );
        },
      ),
    );
  }

  Widget _buildCategories(AsyncValue<List<ProductCategory>> state) {
    final business = widget.business;
    return state.when(
      loading: () => const Padding(
        padding: EdgeInsets.all(45),
        child: Center(
          child: CircularProgressIndicator(color: AppColors.accent),
        ),
      ),
      error: (error, _) => _ProductsError(
        message: productsErrorMessage(error),
        onRetry: () => ref.invalidate(productCategoriesProvider(business.id)),
      ),
      data: (items) {
        if (items.isEmpty) {
          return const _EmptyState(
            icon: Icons.category_outlined,
            title: 'No categories yet',
            message: 'Create categories such as Food, Drinks or Electronics to organise your products.',
          );
        }
        return Column(
          children: items
              .map(
                (category) => Card(
                  margin: const EdgeInsets.only(bottom: 9),
                  elevation: 0,
                  color: AppColors.surface,
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(13),
                    side: const BorderSide(color: AppColors.line),
                  ),
                  child: ListTile(
                    leading: const CircleAvatar(
                      backgroundColor: AppColors.accentLight,
                      child: Icon(
                        Icons.category_outlined,
                        color: AppColors.accent,
                      ),
                    ),
                    title: Text(
                      category.name,
                      style: const TextStyle(fontWeight: FontWeight.w800),
                    ),
                    subtitle: Text(
                      category.description?.isNotEmpty == true
                          ? category.description!
                          : category.slug,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                    trailing: Wrap(
                      spacing: 2,
                      children: [
                        _StatusPill(status: category.status),
                        PopupMenuButton<String>(
                          onSelected: (value) {
                            if (value == 'edit') {
                              _createOrEditCategory(category: category);
                            }
                            if (value == 'status') {
                              _runMutation(() async {
                                await ref
                                    .read(productsRepositoryProvider)
                                    .updateCategoryStatus(
                                      business.id,
                                      category.id,
                                      category.status == 'active'
                                          ? 'inactive'
                                          : 'active',
                                    );
                              }, 'Category status updated.');
                            }
                            if (value == 'archive') {
                              _confirmArchive(
                                name: category.name,
                                archive: () => ref
                                    .read(productsRepositoryProvider)
                                    .archiveCategory(business.id, category.id),
                              );
                            }
                          },
                          itemBuilder: (_) => [
                            if (business.hasPermission('categories.update'))
                              const PopupMenuItem(
                                value: 'edit',
                                child: Text('Edit'),
                              ),
                            if (business.hasPermission('categories.update'))
                              PopupMenuItem(
                                value: 'status',
                                child: Text(
                                  category.status == 'active'
                                      ? 'Deactivate'
                                      : 'Activate',
                                ),
                              ),
                            if (business.hasPermission('categories.archive'))
                              const PopupMenuItem(
                                value: 'archive',
                                child: Text('Archive'),
                              ),
                          ],
                        ),
                      ],
                    ),
                    onTap: business.hasPermission('categories.update')
                        ? () => _createOrEditCategory(category: category)
                        : null,
                  ),
                ),
              )
              .toList(),
        );
      },
    );
  }
}

class _ProductsScaffold extends StatelessWidget {
  const _ProductsScaffold({required this.child});
  final Widget child;
  @override
  Widget build(BuildContext context) => Scaffold(
    backgroundColor: AppColors.canvas,
    body: SafeArea(child: child),
  );
}

class _TabButton extends StatelessWidget {
  const _TabButton({
    required this.label,
    required this.selected,
    required this.onTap,
  });
  final String label;
  final bool selected;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) => InkWell(
    onTap: onTap,
    borderRadius: BorderRadius.circular(10),
    child: Container(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
      decoration: BoxDecoration(
        color: selected ? AppColors.brand : AppColors.surface,
        borderRadius: BorderRadius.circular(10),
        border: Border.all(color: selected ? AppColors.brand : AppColors.line),
      ),
      child: Text(
        label,
        style: TextStyle(
          color: selected ? Colors.white : AppColors.ink,
          fontSize: 12,
          fontWeight: FontWeight.w800,
        ),
      ),
    ),
  );
}

class _ProductCard extends StatelessWidget {
  const _ProductCard({
    required this.product,
    required this.currency,
    required this.canEdit,
    required this.canArchive,
    required this.onEdit,
    required this.onStatus,
    required this.onArchive,
  });
  final ProductRecord product;
  final String currency;
  final bool canEdit;
  final bool canArchive;
  final VoidCallback onEdit;
  final ValueChanged<String> onStatus;
  final VoidCallback onArchive;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.all(16),
    decoration: BoxDecoration(
      color: AppColors.surface,
      borderRadius: BorderRadius.circular(14),
      border: Border.all(color: AppColors.line),
    ),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Expanded(
              child: Text(
                product.name,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  color: AppColors.ink,
                  fontWeight: FontWeight.w800,
                  fontSize: 14,
                ),
              ),
            ),
            PopupMenuButton<String>(
              enabled: canEdit || canArchive,
              onSelected: (value) {
                if (value == 'edit') onEdit();
                if (value == 'status') {
                  onStatus(product.status == 'active' ? 'inactive' : 'active');
                }
                if (value == 'archive') onArchive();
              },
              itemBuilder: (_) => [
                if (canEdit)
                  const PopupMenuItem(
                    value: 'edit',
                    child: Text('Edit product'),
                  ),
                if (canEdit)
                  PopupMenuItem(
                    value: 'status',
                    child: Text(
                      product.status == 'active' ? 'Deactivate' : 'Activate',
                    ),
                  ),
                if (canArchive)
                  const PopupMenuItem(value: 'archive', child: Text('Archive')),
              ],
            ),
          ],
        ),
        const SizedBox(height: 5),
        Text(
          'SKU  ${product.sku}',
          style: const TextStyle(
            color: AppColors.muted,
            fontSize: 11,
            fontWeight: FontWeight.w600,
          ),
        ),
        if (product.barcode?.isNotEmpty == true)
          Text(
            'Barcode  ${product.barcode}',
            style: const TextStyle(color: AppColors.muted, fontSize: 11),
          ),
        const SizedBox(height: 12),
        Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text(
                    'SELLING PRICE',
                    style: TextStyle(
                      fontSize: 9,
                      letterSpacing: .5,
                      color: AppColors.muted,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                  const SizedBox(height: 3),
                  Text(
                    _money(product.sellingPrice, currency),
                    style: const TextStyle(
                      fontSize: 16,
                      color: AppColors.accent,
                      fontWeight: FontWeight.w900,
                    ),
                  ),
                ],
              ),
            ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                const Text(
                  'UNIT',
                  style: TextStyle(
                    fontSize: 9,
                    letterSpacing: .5,
                    color: AppColors.muted,
                    fontWeight: FontWeight.w800,
                  ),
                ),
                const SizedBox(height: 3),
                Text(
                  product.unit,
                  style: const TextStyle(
                    color: AppColors.ink,
                    fontWeight: FontWeight.w700,
                    fontSize: 12,
                  ),
                ),
              ],
            ),
          ],
        ),
        const SizedBox(height: 10),
        Row(
          children: [
            Expanded(
              child: Text(
                product.categoryName ?? 'Uncategorised',
                style: const TextStyle(color: AppColors.muted, fontSize: 11),
              ),
            ),
            _StatusPill(status: product.status),
          ],
        ),
      ],
    ),
  );
}

class _StatusPill extends StatelessWidget {
  const _StatusPill({required this.status});
  final String status;
  @override
  Widget build(BuildContext context) {
    final active = status == 'active';
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 5),
      decoration: BoxDecoration(
        color: active ? AppColors.accentLight : AppColors.canvas,
        borderRadius: BorderRadius.circular(20),
      ),
      child: Text(
        status.toUpperCase(),
        style: TextStyle(
          color: active ? AppColors.accent : AppColors.muted,
          fontSize: 9,
          fontWeight: FontWeight.w900,
        ),
      ),
    );
  }
}

class _EmptyState extends StatelessWidget {
  const _EmptyState({
    required this.icon,
    required this.title,
    required this.message,
  });
  final IconData icon;
  final String title;
  final String message;
  @override
  Widget build(BuildContext context) => Container(
    width: double.infinity,
    padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 52),
    child: Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(icon, size: 42, color: AppColors.muted),
        const SizedBox(height: 12),
        Text(
          title,
          textAlign: TextAlign.center,
          style: const TextStyle(
            color: AppColors.ink,
            fontWeight: FontWeight.w900,
            fontSize: 16,
          ),
        ),
        const SizedBox(height: 7),
        ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 390),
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
      ],
    ),
  );
}

class _ProductsError extends StatelessWidget {
  const _ProductsError({required this.message, required this.onRetry});
  final String message;
  final VoidCallback onRetry;
  @override
  Widget build(BuildContext context) => Container(
    width: double.infinity,
    padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 42),
    child: Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        const Icon(Icons.cloud_off_outlined, size: 40, color: AppColors.muted),
        const SizedBox(height: 12),
        const Text(
          'Could not load catalogue',
          style: TextStyle(
            color: AppColors.ink,
            fontWeight: FontWeight.w900,
            fontSize: 16,
          ),
        ),
        const SizedBox(height: 7),
        Text(
          message,
          textAlign: TextAlign.center,
          style: const TextStyle(color: AppColors.muted, fontSize: 12),
        ),
        const SizedBox(height: 12),
        OutlinedButton.icon(
          onPressed: onRetry,
          icon: const Icon(Icons.refresh_rounded),
          label: const Text('Try again'),
        ),
      ],
    ),
  );
}

class _InlineNotice extends StatelessWidget {
  const _InlineNotice({required this.message});
  final String message;
  @override
  Widget build(BuildContext context) => Container(
    width: double.infinity,
    margin: const EdgeInsets.only(bottom: 12),
    padding: const EdgeInsets.all(12),
    decoration: BoxDecoration(
      color: AppColors.amber.withValues(alpha: .10),
      borderRadius: BorderRadius.circular(10),
    ),
    child: Text(
      message,
      style: const TextStyle(color: AppColors.ink, fontSize: 11),
    ),
  );
}

InputDecoration _filterDecoration(String label) => InputDecoration(
  labelText: label,
  filled: true,
  fillColor: AppColors.surface,
  contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
  border: OutlineInputBorder(
    borderRadius: BorderRadius.circular(12),
    borderSide: const BorderSide(color: AppColors.line),
  ),
);

String _money(String amount, String currency) {
  final parts = amount.split('.');
  final whole = parts.first.replaceAllMapped(
    RegExp(r'\B(?=(\d{3})+(?!\d))'),
    (_) => ',',
  );
  final decimals = (parts.length > 1 ? parts[1] : '00')
      .padRight(2, '0')
      .substring(0, 2);
  final symbol = switch (currency.toUpperCase()) {
    'NGN' => '\u20A6',
    'USD' => r'$',
    'GBP' => '\u00A3',
    'EUR' => '\u20AC',
    _ => '$currency ',
  };
  return '$symbol$whole.$decimals';
}
