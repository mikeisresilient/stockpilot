import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers/core_providers.dart';
import '../data/dashboard_repository.dart';
import '../domain/dashboard_summary.dart';

final dashboardRepositoryProvider = Provider<DashboardRepository>((ref) {
  return DashboardRepository(apiClient: ref.watch(apiClientProvider));
});

final dashboardSummaryProvider = FutureProvider.autoDispose
    .family<DashboardSummary, int>((ref, businessId) {
      return ref.watch(dashboardRepositoryProvider).fetchSummary(businessId);
    });
