import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers/core_providers.dart';
import '../data/products_repository.dart';
import '../domain/product.dart';

final productsRepositoryProvider = Provider<ProductsRepository>((ref) {
  return ProductsRepository(apiClient: ref.watch(apiClientProvider));
});

final productsPageProvider = FutureProvider.family<ProductsPage, ProductQuery>((
  ref,
  query,
) {
  return ref.watch(productsRepositoryProvider).fetchProducts(query);
});

final productCategoriesProvider =
    FutureProvider.family<List<ProductCategory>, int>((ref, businessId) {
      return ref.watch(productsRepositoryProvider).fetchCategories(businessId);
    });
