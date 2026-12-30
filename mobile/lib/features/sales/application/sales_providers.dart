import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers/core_providers.dart';
import '../data/sales_repository.dart';
import '../domain/sale.dart';
import '../domain/sales_catalog.dart';

final salesRepositoryProvider = Provider<SalesRepository>((ref) {
  return SalesRepository(apiClient: ref.watch(apiClientProvider));
});

final salesPageProvider = FutureProvider.autoDispose
    .family<SalesPage, SalesQuery>((ref, query) {
      return ref.watch(salesRepositoryProvider).fetchSales(query);
    });

final salesCheckoutCatalogProvider = FutureProvider.autoDispose
    .family<SalesCheckoutCatalog, int>((ref, businessId) {
      return ref
          .watch(salesRepositoryProvider)
          .fetchCheckoutCatalog(businessId);
    });

final saleDetailsProvider = FutureProvider.autoDispose
    .family<SaleRecord, ({int businessId, int saleId})>((ref, args) {
      return ref
          .watch(salesRepositoryProvider)
          .fetchSale(businessId: args.businessId, saleId: args.saleId);
    });
