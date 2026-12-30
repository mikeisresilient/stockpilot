import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers/core_providers.dart';
import '../data/business_contacts_repository.dart';
import '../domain/business_contact.dart';

final businessContactsRepositoryProvider = Provider<BusinessContactsRepository>(
  (ref) {
    return BusinessContactsRepository(apiClient: ref.watch(apiClientProvider));
  },
);

final businessContactsPageProvider = FutureProvider.autoDispose
    .family<BusinessContactsPage, BusinessContactsQuery>((ref, query) {
      return ref.watch(businessContactsRepositoryProvider).fetchPage(query);
    });
