import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers/core_providers.dart';
import '../data/purchases_repository.dart';
import '../domain/purchase.dart';
import '../domain/purchase_catalog.dart';

final purchasesRepositoryProvider = Provider<PurchasesRepository>((ref) {
  return PurchasesRepository(apiClient: ref.watch(apiClientProvider));
});

final purchasesPageProvider = FutureProvider.autoDispose
    .family<PurchasePage, PurchaseQuery>((ref, query) {
      return ref.watch(purchasesRepositoryProvider).fetchPurchases(query);
    });

final purchaseCatalogProvider = FutureProvider.autoDispose
    .family<PurchaseCatalog, int>((ref, businessId) {
      return ref.watch(purchasesRepositoryProvider).fetchCatalog(businessId);
    });

final purchaseDetailsProvider = FutureProvider.autoDispose
    .family<PurchaseRecord, ({int businessId, int purchaseId})>((ref, args) {
      return ref
          .watch(purchasesRepositoryProvider)
          .fetchPurchase(
            businessId: args.businessId,
            purchaseId: args.purchaseId,
          );
    });
