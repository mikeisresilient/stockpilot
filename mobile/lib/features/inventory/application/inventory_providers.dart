import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers/core_providers.dart';
import '../data/inventory_repository.dart';
import '../domain/inventory.dart';

final inventoryRepositoryProvider = Provider<InventoryRepository>((ref) {
  return InventoryRepository(apiClient: ref.watch(apiClientProvider));
});

final inventoryLocationsProvider = FutureProvider.autoDispose
    .family<List<InventoryLocation>, int>((ref, businessId) {
      return ref.watch(inventoryRepositoryProvider).fetchLocations(businessId);
    });

final inventoryBalancesProvider = FutureProvider.autoDispose
    .family<InventoryBalancesPage, InventoryBalanceQuery>((ref, query) {
      return ref.watch(inventoryRepositoryProvider).fetchBalances(query);
    });

final inventoryMovementsProvider = FutureProvider.autoDispose
    .family<InventoryMovementsPage, InventoryMovementQuery>((ref, query) {
      return ref.watch(inventoryRepositoryProvider).fetchMovements(query);
    });
