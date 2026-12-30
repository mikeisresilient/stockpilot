import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers/core_providers.dart';
import '../data/team_repository.dart';
import '../domain/team.dart';

final teamRepositoryProvider = Provider<TeamRepository>((ref) {
  return TeamRepository(apiClient: ref.watch(apiClientProvider));
});

final teamMembersProvider = FutureProvider.autoDispose
    .family<TeamPage<TeamMember>, int>((ref, businessId) {
      return ref
          .watch(teamRepositoryProvider)
          .fetchMembers(businessId: businessId);
    });

final teamInvitationsProvider = FutureProvider.autoDispose
    .family<TeamPage<TeamInvitation>, int>((ref, businessId) {
      return ref
          .watch(teamRepositoryProvider)
          .fetchInvitations(businessId: businessId);
    });

final teamRolesProvider = FutureProvider.autoDispose
    .family<List<TeamRole>, int>((ref, businessId) {
      return ref
          .watch(teamRepositoryProvider)
          .fetchRoles(businessId: businessId);
    });

final teamPermissionsProvider = FutureProvider.autoDispose
    .family<List<TeamPermission>, int>((ref, businessId) {
      return ref
          .watch(teamRepositoryProvider)
          .fetchPermissions(businessId: businessId);
    });
