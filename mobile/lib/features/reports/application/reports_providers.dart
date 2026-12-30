import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers/core_providers.dart';
import '../data/reports_repository.dart';
import '../domain/reports_summary.dart';

class ReportsQuery {
  const ReportsQuery({
    required this.businessId,
    required this.from,
    required this.to,
  });

  final int businessId;
  final String from;
  final String to;

  @override
  bool operator ==(Object other) {
    return other is ReportsQuery &&
        other.businessId == businessId &&
        other.from == from &&
        other.to == to;
  }

  @override
  int get hashCode => Object.hash(businessId, from, to);
}

final reportsRepositoryProvider = Provider<ReportsRepository>((ref) {
  return ReportsRepository(apiClient: ref.watch(apiClientProvider));
});

final reportsSummaryProvider = FutureProvider.autoDispose
    .family<ReportsSummary, ReportsQuery>((ref, query) {
      return ref
          .watch(reportsRepositoryProvider)
          .fetchReports(
            businessId: query.businessId,
            from: query.from,
            to: query.to,
          );
    });
