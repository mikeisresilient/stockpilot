import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../../app/theme/app_theme.dart';
import '../../auth/application/auth_controller.dart';
import '../../auth/domain/business.dart';
import '../application/team_providers.dart';
import '../data/team_repository.dart';
import '../domain/team.dart';

class TeamScreen extends ConsumerWidget {
  const TeamScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final auth = ref.watch(authControllerProvider);

    return auth.when(
      loading: () =>
          _teamScaffold(const Center(child: CircularProgressIndicator())),
      error: (_, _) => _teamScaffold(
        const _TeamNotice(
          icon: Icons.error_outline_rounded,
          title: 'Session unavailable',
          message: 'Your business session could not be loaded.',
        ),
      ),
      data: (state) {
        final business = state.selectedBusiness;
        if (business == null) {
          return _teamScaffold(
            const _TeamNotice(
              icon: Icons.store_outlined,
              title: 'No workspace selected',
              message: 'Select a business workspace to manage its team.',
            ),
          );
        }

        final tabs = <_TeamTab>[
          if (business.hasPermission('staff.view'))
            _TeamTab(
              label: 'Members',
              icon: Icons.groups_outlined,
              child: _MembersTab(business: business),
            ),
          if (business.hasPermission('staff.invite'))
            _TeamTab(
              label: 'Invitations',
              icon: Icons.mail_outline_rounded,
              child: _InvitationsTab(business: business),
            ),
          if (business.hasPermission('roles.view'))
            _TeamTab(
              label: 'Roles',
              icon: Icons.admin_panel_settings_outlined,
              child: _RolesTab(business: business),
            ),
        ];

        if (tabs.isEmpty) {
          return _teamScaffold(
            const _TeamNotice(
              icon: Icons.lock_outline_rounded,
              title: 'Team access unavailable',
              message: 'Your business role does not include staff or role management access.',
            ),
          );
        }

        return DefaultTabController(
          length: tabs.length,
          child: _teamScaffold(
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Padding(
                  padding: const EdgeInsets.fromLTRB(22, 20, 22, 15),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text(
                        'WORKSPACE ADMINISTRATION',
                        style: TextStyle(
                          color: AppColors.accent,
                          fontSize: 10,
                          fontWeight: FontWeight.w800,
                          letterSpacing: 1.5,
                        ),
                      ),
                      const SizedBox(height: 7),
                      const Text(
                        'Team & access',
                        style: TextStyle(
                          color: AppColors.ink,
                          fontSize: 27,
                          fontWeight: FontWeight.w900,
                          letterSpacing: -0.8,
                        ),
                      ),
                      const SizedBox(height: 5),
                      Text(
                        'Manage people, invitations and permissions for ${business.name}.',
                        style: const TextStyle(
                          color: AppColors.muted,
                          fontSize: 12,
                          height: 1.5,
                        ),
                      ),
                    ],
                  ),
                ),
                Material(
                  color: AppColors.surface,
                  child: TabBar(
                    isScrollable: true,
                    tabAlignment: TabAlignment.start,
                    labelColor: AppColors.accent,
                    unselectedLabelColor: AppColors.muted,
                    indicatorColor: AppColors.accent,
                    tabs: [
                      for (final tab in tabs)
                        Tab(
                          icon: Icon(tab.icon, size: 17),
                          text: tab.label,
                          height: 54,
                        ),
                    ],
                  ),
                ),
                Expanded(
                  child: TabBarView(
                    children: [for (final tab in tabs) tab.child],
                  ),
                ),
              ],
            ),
          ),
        );
      },
    );
  }
}

class _TeamTab {
  const _TeamTab({
    required this.label,
    required this.icon,
    required this.child,
  });

  final String label;
  final IconData icon;
  final Widget child;
}

Widget _teamScaffold(Widget child) => Scaffold(
  backgroundColor: AppColors.canvas,
  body: SafeArea(child: child),
);

class _MembersTab extends ConsumerStatefulWidget {
  const _MembersTab({required this.business});

  final Business business;

  @override
  ConsumerState<_MembersTab> createState() => _MembersTabState();
}

class _MembersTabState extends ConsumerState<_MembersTab> {
  final List<TeamMember> _members = [];
  int _currentPage = 1;
  int _lastPage = 1;
  int _total = 0;
  bool _isLoading = true;
  bool _isLoadingMore = false;
  int _requestGeneration = 0;
  Object? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      _loadPage(1, replace: true);
    });
  }

  @override
  void didUpdateWidget(covariant _MembersTab oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.business.id != widget.business.id) {
      _requestGeneration++;
      _members.clear();
      _currentPage = 1;
      _lastPage = 1;
      _total = 0;
      _isLoading = true;
      _isLoadingMore = false;
      _error = null;
      final generation = _requestGeneration;
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted && generation == _requestGeneration) {
          _loadPage(1, replace: true);
        }
      });
    }
  }

  Future<void> _loadFirstPage() => _loadPage(1, replace: true);

  Future<void> _loadPage(int page, {required bool replace}) async {
    if (_isLoadingMore || (!replace && page > _lastPage)) return;
    final generation = _requestGeneration;

    setState(() {
      _error = null;
      if (replace && _members.isEmpty) {
        _isLoading = true;
      } else if (!replace) {
        _isLoadingMore = true;
      }
    });

    try {
      final result = await ref
          .read(teamRepositoryProvider)
          .fetchMembers(businessId: widget.business.id, page: page);

      if (!mounted || generation != _requestGeneration) return;

      setState(() {
        if (replace) {
          _members
            ..clear()
            ..addAll(result.items);
        } else {
          final existingIds = _members.map((member) => member.userId).toSet();
          for (final member in result.items) {
            if (existingIds.add(member.userId)) _members.add(member);
          }
        }
        _currentPage = result.currentPage;
        _lastPage = result.lastPage;
        _total = result.total;
        _isLoading = false;
        _isLoadingMore = false;
      });
    } catch (error) {
      if (!mounted || generation != _requestGeneration) return;
      setState(() {
        _error = error;
        _isLoading = false;
        _isLoadingMore = false;
      });
    }
  }

  Future<void> _loadMore() {
    if (_isLoadingMore || _currentPage >= _lastPage) {
      return Future<void>.value();
    }
    return _loadPage(_currentPage + 1, replace: false);
  }

  @override
  Widget build(BuildContext context) {
    final business = widget.business;

    if (_isLoading && _members.isEmpty) {
      return const Center(child: CircularProgressIndicator());
    }

    if (_error != null && _members.isEmpty) {
      return _TeamRetry(
        message: teamErrorMessage(_error!),
        onRetry: _loadFirstPage,
      );
    }

    final canChangeRole =
        business.hasPermission('staff.change_role') &&
        business.hasPermission('roles.view');
    final canChangeStatus = business.hasPermission('staff.change_status');
    final canRemove = business.hasPermission('staff.remove');

    return RefreshIndicator(
      onRefresh: _loadFirstPage,
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.fromLTRB(18, 16, 18, 28),
        children: [
          _SectionHeading(
            title: 'Business members',
            subtitle: '$_total member${_total == 1 ? '' : 's'}',
            trailing: IconButton(
              tooltip: 'Refresh members',
              onPressed: _loadFirstPage,
              icon: const Icon(Icons.refresh_rounded),
            ),
          ),
          if (_error != null)
            Padding(
              padding: const EdgeInsets.only(bottom: 12),
              child: Text(
                teamErrorMessage(_error!),
                style: const TextStyle(color: AppColors.red, fontSize: 11),
              ),
            ),
          if (_members.isEmpty)
            const _TeamNotice(
              icon: Icons.person_add_alt_1_rounded,
              title: 'No team members found',
              message: 'Team members will appear here when they join.',
            )
          else
            for (final member in _members)
              _MemberCard(
                member: member,
                business: business,
                canChangeRole: canChangeRole,
                canChangeStatus: canChangeStatus,
                canRemove: canRemove,
                onChanged: () {
                  if (mounted) _loadFirstPage();
                },
              ),
          if (_currentPage < _lastPage)
            OutlinedButton.icon(
              onPressed: _isLoadingMore ? null : _loadMore,
              icon: _isLoadingMore
                  ? const SizedBox(
                      width: 16,
                      height: 16,
                      child: CircularProgressIndicator(strokeWidth: 2),
                    )
                  : const Icon(Icons.expand_more_rounded),
              label: Text(
                _isLoadingMore ? 'Loading members...' : 'Load more members',
              ),
            ),
          if (_members.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Text(
                'Showing ${_members.length} of $_total members',
                textAlign: TextAlign.center,
                style: const TextStyle(color: AppColors.muted, fontSize: 10),
              ),
            ),
        ],
      ),
    );
  }
}

class _MemberCard extends ConsumerWidget {
  const _MemberCard({
    required this.member,
    required this.business,
    required this.canChangeRole,
    required this.canChangeStatus,
    required this.canRemove,
    required this.onChanged,
  });

  final TeamMember member;
  final Business business;
  final bool canChangeRole;
  final bool canChangeStatus;
  final bool canRemove;
  final VoidCallback onChanged;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final isOwner = member.roleSlug == 'owner';
    final hasActions =
        !isOwner && (canChangeRole || canChangeStatus || canRemove);

    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(14),
      decoration: _teamCardDecoration(),
      child: Row(
        children: [
          CircleAvatar(
            radius: 21,
            backgroundColor: AppColors.accentLight,
            child: Text(
              _initials(member.name),
              style: const TextStyle(
                color: AppColors.accent,
                fontWeight: FontWeight.w800,
                fontSize: 12,
              ),
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  member.name,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    color: AppColors.ink,
                    fontWeight: FontWeight.w800,
                    fontSize: 13,
                  ),
                ),
                const SizedBox(height: 3),
                Text(
                  member.email,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(color: AppColors.muted, fontSize: 11),
                ),
                const SizedBox(height: 7),
                Wrap(
                  spacing: 7,
                  runSpacing: 5,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    _TeamPill(label: member.roleName),
                    _TeamPill(
                      label: member.status,
                      positive: member.status == 'active',
                    ),
                  ],
                ),
              ],
            ),
          ),
          if (hasActions)
            PopupMenuButton<String>(
              tooltip: 'Member actions',
              onSelected: (action) async {
                if (action == 'role') {
                  await _changeMemberRole(
                    context,
                    ref,
                    business,
                    member,
                    onChanged,
                  );
                } else if (action == 'status') {
                  await _changeMemberStatus(
                    context,
                    ref,
                    business,
                    member,
                    onChanged,
                  );
                } else if (action == 'remove') {
                  await _removeMember(
                    context,
                    ref,
                    business,
                    member,
                    onChanged,
                  );
                }
              },
              itemBuilder: (context) => [
                if (canChangeRole)
                  const PopupMenuItem(
                    value: 'role',
                    child: Text('Change role'),
                  ),
                if (canChangeStatus)
                  PopupMenuItem(
                    value: 'status',
                    child: Text(
                      member.status == 'active'
                          ? 'Suspend member'
                          : 'Reactivate member',
                    ),
                  ),
                if (canRemove)
                  const PopupMenuItem(
                    value: 'remove',
                    child: Text('Remove from business'),
                  ),
              ],
            ),
        ],
      ),
    );
  }
}

class _InvitationsTab extends ConsumerWidget {
  const _InvitationsTab({required this.business});

  final Business business;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final query = teamInvitationsProvider(business.id);
    final invitations = ref.watch(query);

    return invitations.when(
      loading: () => const Center(child: CircularProgressIndicator()),
      error: (error, _) => _TeamRetry(
        message: teamErrorMessage(error),
        onRetry: () => ref.invalidate(query),
      ),
      data: (page) {
        return RefreshIndicator(
          onRefresh: () => ref.refresh(query.future).then<void>((_) {}),
          child: ListView(
            padding: const EdgeInsets.fromLTRB(18, 16, 18, 28),
            children: [
              _SectionHeading(
                title: 'Invitations',
                subtitle:
                    '${page.total} invitation${page.total == 1 ? '' : 's'}',
                trailing: business.hasPermission('roles.view')
                    ? FilledButton.icon(
                        onPressed: () => _inviteMember(context, ref, business),
                        icon: const Icon(
                          Icons.person_add_alt_1_rounded,
                          size: 17,
                        ),
                        label: const Text('Invite'),
                      )
                    : null,
              ),
              if (page.items.isEmpty)
                const _TeamNotice(
                  icon: Icons.mark_email_unread_outlined,
                  title: 'No invitations yet',
                  message: 'Invitations you send will appear here.',
                )
              else
                for (final invitation in page.items)
                  _InvitationCard(invitation: invitation, business: business),
            ],
          ),
        );
      },
    );
  }
}

class _InvitationCard extends ConsumerWidget {
  const _InvitationCard({required this.invitation, required this.business});

  final TeamInvitation invitation;
  final Business business;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final pending = invitation.status == 'pending';

    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(14),
      decoration: _teamCardDecoration(),
      child: Row(
        children: [
          const CircleAvatar(
            radius: 20,
            backgroundColor: AppColors.accentLight,
            child: Icon(
              Icons.mail_outline_rounded,
              size: 19,
              color: AppColors.accent,
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  invitation.email,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    color: AppColors.ink,
                    fontSize: 12,
                    fontWeight: FontWeight.w800,
                  ),
                ),
                const SizedBox(height: 4),
                Text(
                  '${invitation.roleName} Â· Expires ${_dateLabel(invitation.expiresAt)}',
                  style: const TextStyle(color: AppColors.muted, fontSize: 10),
                ),
                const SizedBox(height: 7),
                _TeamPill(label: invitation.status, positive: pending),
              ],
            ),
          ),
          if (pending)
            IconButton(
              tooltip: 'Revoke invitation',
              onPressed: () async {
                final confirmed = await _confirmTeamAction(
                  context,
                  title: 'Revoke invitation?',
                  message:
                      'The invitation sent to ${invitation.email} will no longer be usable.',
                  confirmLabel: 'Revoke',
                );
                if (!confirmed || !context.mounted) return;

                try {
                  await ref
                      .read(teamRepositoryProvider)
                      .revokeInvitation(
                        businessId: business.id,
                        invitationId: invitation.id,
                      );
                  ref.invalidate(teamInvitationsProvider(business.id));
                  if (context.mounted) {
                    _showTeamMessage(context, 'Invitation revoked.');
                  }
                } catch (error) {
                  if (context.mounted) {
                    _showTeamMessage(context, teamErrorMessage(error));
                  }
                }
              },
              icon: const Icon(Icons.cancel_outlined, color: AppColors.red),
            ),
        ],
      ),
    );
  }
}

class _RolesTab extends ConsumerWidget {
  const _RolesTab({required this.business});

  final Business business;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final query = teamRolesProvider(business.id);
    final roles = ref.watch(query);

    return roles.when(
      loading: () => const Center(child: CircularProgressIndicator()),
      error: (error, _) => _TeamRetry(
        message: teamErrorMessage(error),
        onRetry: () => ref.invalidate(query),
      ),
      data: (items) {
        final canCreate = business.hasPermission('roles.create');

        return RefreshIndicator(
          onRefresh: () => ref.refresh(query.future).then<void>((_) {}),
          child: ListView(
            padding: const EdgeInsets.fromLTRB(18, 16, 18, 28),
            children: [
              _SectionHeading(
                title: 'Business roles',
                subtitle:
                    '${items.length} configured role${items.length == 1 ? '' : 's'}',
                trailing: canCreate
                    ? FilledButton.icon(
                        onPressed: () => _editRole(context, ref, business),
                        icon: const Icon(Icons.add_rounded, size: 17),
                        label: const Text('New role'),
                      )
                    : null,
              ),
              for (final role in items)
                _RoleCard(business: business, role: role),
            ],
          ),
        );
      },
    );
  }
}

class _RoleCard extends ConsumerWidget {
  const _RoleCard({required this.business, required this.role});

  final Business business;
  final TeamRole role;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final canEdit =
        role.isEditable &&
        (business.hasPermission('roles.update') ||
            business.hasPermission('roles.assign_permissions'));
    final canDelete = role.isEditable && business.hasPermission('roles.delete');

    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(15),
      decoration: _teamCardDecoration(),
      child: Row(
        children: [
          Container(
            width: 40,
            height: 40,
            decoration: BoxDecoration(
              color: AppColors.accentLight,
              borderRadius: BorderRadius.circular(12),
            ),
            child: const Icon(
              Icons.admin_panel_settings_outlined,
              color: AppColors.accent,
              size: 20,
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  role.name,
                  style: const TextStyle(
                    color: AppColors.ink,
                    fontSize: 13,
                    fontWeight: FontWeight.w800,
                  ),
                ),
                const SizedBox(height: 4),
                Text(
                  role.description?.trim().isNotEmpty == true
                      ? role.description!
                      : role.isSystem || role.isDefault
                      ? 'Protected role'
                      : 'Custom business role',
                  style: const TextStyle(color: AppColors.muted, fontSize: 10),
                ),
                const SizedBox(height: 7),
                _TeamPill(label: '${role.permissions.length} permissions'),
              ],
            ),
          ),
          if (canEdit || canDelete)
            PopupMenuButton<String>(
              tooltip: 'Role actions',
              onSelected: (action) async {
                if (action == 'edit') {
                  await _editRole(context, ref, business, role: role);
                } else if (action == 'delete') {
                  final confirmed = await _confirmTeamAction(
                    context,
                    title: 'Delete ${role.name}?',
                    message: 'Only unused custom roles can be deleted. This action cannot be undone.',
                    confirmLabel: 'Delete role',
                  );
                  if (!confirmed || !context.mounted) return;

                  try {
                    await ref
                        .read(teamRepositoryProvider)
                        .deleteRole(businessId: business.id, roleId: role.id);
                    ref.invalidate(teamRolesProvider(business.id));
                    if (context.mounted) {
                      _showTeamMessage(context, 'Role deleted.');
                    }
                  } catch (error) {
                    if (context.mounted) {
                      _showTeamMessage(context, teamErrorMessage(error));
                    }
                  }
                }
              },
              itemBuilder: (context) => [
                if (canEdit)
                  const PopupMenuItem(value: 'edit', child: Text('Edit role')),
                if (canDelete)
                  const PopupMenuItem(
                    value: 'delete',
                    child: Text('Delete role'),
                  ),
              ],
            ),
        ],
      ),
    );
  }
}

Future<void> _inviteMember(
  BuildContext context,
  WidgetRef ref,
  Business business,
) async {
  final roles = await _loadRoles(context, ref, business.id);
  if (roles == null || !context.mounted) return;

  final assignableRoles = roles
      .where((role) {
        return role.slug != 'owner' &&
            role.permissions.every((permission) {
              return business.hasPermission(permission.code);
            });
      })
      .toList(growable: false);

  if (assignableRoles.isEmpty) {
    _showTeamMessage(
      context,
      'No role is available that fits your current permissions.',
    );
    return;
  }

  final emailController = TextEditingController();
  int selectedRoleId = assignableRoles.first.id;

  final result = await showDialog<_InviteDraft>(
    context: context,
    builder: (dialogContext) {
      return StatefulBuilder(
        builder: (context, setDialogState) => AlertDialog(
          title: const Text('Invite a team member'),
          content: SizedBox(
            width: 420,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                TextField(
                  controller: emailController,
                  autofocus: true,
                  keyboardType: TextInputType.emailAddress,
                  decoration: const InputDecoration(
                    labelText: 'Email address',
                    hintText: 'name@example.com',
                  ),
                ),
                const SizedBox(height: 16),
                DropdownButtonFormField<int>(
                  initialValue: selectedRoleId,
                  isExpanded: true,
                  decoration: const InputDecoration(labelText: 'Assign role'),
                  items: assignableRoles
                      .map(
                        (role) => DropdownMenuItem(
                          value: role.id,
                          child: Text(role.name),
                        ),
                      )
                      .toList(),
                  onChanged: (value) {
                    if (value != null) {
                      setDialogState(() => selectedRoleId = value);
                    }
                  },
                ),
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialogContext),
              child: const Text('Cancel'),
            ),
            FilledButton(
              onPressed: () {
                final email = emailController.text.trim();
                if (!email.contains('@') || !email.contains('.')) {
                  _showTeamMessage(
                    dialogContext,
                    'Enter a valid email address.',
                  );
                  return;
                }
                Navigator.pop(
                  dialogContext,
                  _InviteDraft(email: email, roleId: selectedRoleId),
                );
              },
              child: const Text('Send invitation'),
            ),
          ],
        ),
      );
    },
  );
  emailController.dispose();

  if (result == null || !context.mounted) return;

  try {
    await ref
        .read(teamRepositoryProvider)
        .invite(
          businessId: business.id,
          email: result.email,
          roleId: result.roleId,
        );
    ref.invalidate(teamInvitationsProvider(business.id));
    if (context.mounted) _showTeamMessage(context, 'Invitation sent.');
  } catch (error) {
    if (context.mounted) _showTeamMessage(context, teamErrorMessage(error));
  }
}

class _InviteDraft {
  const _InviteDraft({required this.email, required this.roleId});

  final String email;
  final int roleId;
}

Future<List<TeamRole>?> _loadRoles(
  BuildContext context,
  WidgetRef ref,
  int businessId,
) async {
  try {
    return await ref.read(teamRolesProvider(businessId).future);
  } catch (error) {
    if (context.mounted) _showTeamMessage(context, teamErrorMessage(error));
    return null;
  }
}

Future<void> _changeMemberRole(
  BuildContext context,
  WidgetRef ref,
  Business business,
  TeamMember member,
  VoidCallback onChanged,
) async {
  final roles = await _loadRoles(context, ref, business.id);
  if (roles == null || !context.mounted) return;

  final assignableRoles = roles
      .where((role) {
        return role.slug != 'owner' &&
            role.permissions.every((permission) {
              return business.hasPermission(permission.code);
            });
      })
      .toList(growable: false);

  if (assignableRoles.isEmpty) {
    _showTeamMessage(context, 'No assignable roles are available.');
    return;
  }

  int selectedRoleId = member.roleId;
  if (!assignableRoles.any((role) => role.id == selectedRoleId)) {
    selectedRoleId = assignableRoles.first.id;
  }

  final result = await showDialog<int>(
    context: context,
    builder: (dialogContext) => StatefulBuilder(
      builder: (context, setDialogState) => AlertDialog(
        title: Text('Change ${member.name}â€™s role'),
        content: DropdownButtonFormField<int>(
          initialValue: selectedRoleId,
          isExpanded: true,
          items: assignableRoles
              .map(
                (role) =>
                    DropdownMenuItem(value: role.id, child: Text(role.name)),
              )
              .toList(),
          onChanged: (value) {
            if (value != null) {
              setDialogState(() => selectedRoleId = value);
            }
          },
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext),
            child: const Text('Cancel'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialogContext, selectedRoleId),
            child: const Text('Save role'),
          ),
        ],
      ),
    ),
  );

  if (result == null || result == member.roleId || !context.mounted) return;

  try {
    await ref
        .read(teamRepositoryProvider)
        .changeMemberRole(
          businessId: business.id,
          userId: member.userId,
          roleId: result,
        );
    onChanged();
    if (context.mounted) _showTeamMessage(context, 'Member role updated.');
  } catch (error) {
    if (context.mounted) _showTeamMessage(context, teamErrorMessage(error));
  }
}

Future<void> _changeMemberStatus(
  BuildContext context,
  WidgetRef ref,
  Business business,
  TeamMember member,
  VoidCallback onChanged,
) async {
  final nextStatus = member.status == 'active' ? 'suspended' : 'active';
  final confirmed = await _confirmTeamAction(
    context,
    title: nextStatus == 'suspended' ? 'Suspend member?' : 'Reactivate member?',
    message: nextStatus == 'suspended'
        ? '${member.name} will lose access to this business until reactivated.'
        : '${member.name} will regain access to this business.',
    confirmLabel: nextStatus == 'suspended' ? 'Suspend' : 'Reactivate',
  );
  if (!confirmed || !context.mounted) return;

  try {
    await ref
        .read(teamRepositoryProvider)
        .changeMemberStatus(
          businessId: business.id,
          userId: member.userId,
          status: nextStatus,
        );
    onChanged();
    if (context.mounted) _showTeamMessage(context, 'Member status updated.');
  } catch (error) {
    if (context.mounted) _showTeamMessage(context, teamErrorMessage(error));
  }
}

Future<void> _removeMember(
  BuildContext context,
  WidgetRef ref,
  Business business,
  TeamMember member,
  VoidCallback onChanged,
) async {
  final confirmed = await _confirmTeamAction(
    context,
    title: 'Remove ${member.name}?',
    message: 'This person will no longer have access to ${business.name}.',
    confirmLabel: 'Remove member',
  );
  if (!confirmed || !context.mounted) return;

  try {
    await ref
        .read(teamRepositoryProvider)
        .removeMember(businessId: business.id, userId: member.userId);
    onChanged();
    if (context.mounted) _showTeamMessage(context, 'Member removed.');
  } catch (error) {
    if (context.mounted) _showTeamMessage(context, teamErrorMessage(error));
  }
}

Future<void> _editRole(
  BuildContext context,
  WidgetRef ref,
  Business business, {
  TeamRole? role,
}) async {
  final canUpdate = role != null && business.hasPermission('roles.update');
  final canAssign = business.hasPermission('roles.assign_permissions');
  final canEditPermissions =
      canAssign &&
      (role == null ||
          role.permissions.every(
            (permission) => business.hasPermission(permission.code),
          ));

  if (role != null && !canUpdate && !canEditPermissions) return;

  final allPermissions = canEditPermissions
      ? await _loadPermissions(context, ref, business.id)
      : <TeamPermission>[];
  if (allPermissions == null || !context.mounted) return;

  final allowedPermissions = allPermissions
      .where((permission) => business.hasPermission(permission.code))
      .toList(growable: false);

  final nameController = TextEditingController(text: role?.name ?? '');
  final descriptionController = TextEditingController(
    text: role?.description ?? '',
  );
  final selected = <String>{
    if (role != null) ...role.permissions.map((permission) => permission.code),
  };

  final draft = await showDialog<_RoleDraft>(
    context: context,
    builder: (dialogContext) => StatefulBuilder(
      builder: (context, setDialogState) => AlertDialog(
        title: Text(
          role == null ? 'Create business role' : 'Edit ${role.name}',
        ),
        content: SizedBox(
          width: 520,
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxHeight: 540),
            child: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  TextField(
                    controller: nameController,
                    readOnly: role != null && !canUpdate,
                    decoration: const InputDecoration(labelText: 'Role name'),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: descriptionController,
                    readOnly: role != null && !canUpdate,
                    minLines: 2,
                    maxLines: 3,
                    decoration: const InputDecoration(labelText: 'Description'),
                  ),
                  if (canEditPermissions) ...[
                    const SizedBox(height: 20),
                    const Text(
                      'Permissions you can grant',
                      style: TextStyle(
                        color: AppColors.ink,
                        fontWeight: FontWeight.w800,
                        fontSize: 13,
                      ),
                    ),
                    const SizedBox(height: 5),
                    const Text(
                      'You can only assign permissions your own role has.',
                      style: TextStyle(color: AppColors.muted, fontSize: 10),
                    ),
                    const SizedBox(height: 8),
                    for (final permission in allowedPermissions)
                      CheckboxListTile(
                        dense: true,
                        contentPadding: EdgeInsets.zero,
                        controlAffinity: ListTileControlAffinity.leading,
                        title: Text(
                          permission.name,
                          style: const TextStyle(fontSize: 11),
                        ),
                        subtitle: Text(
                          permission.module,
                          style: const TextStyle(fontSize: 9),
                        ),
                        value: selected.contains(permission.code),
                        onChanged: (checked) {
                          setDialogState(() {
                            if (checked == true) {
                              selected.add(permission.code);
                            } else {
                              selected.remove(permission.code);
                            }
                          });
                        },
                      ),
                  ] else if (role != null && canAssign) ...[
                    const SizedBox(height: 14),
                    const Text(
                      'Some permissions on this role are outside your own access. The permission set is read-only to prevent accidental removal or privilege escalation.',
                      style: TextStyle(
                        color: AppColors.muted,
                        fontSize: 11,
                        height: 1.45,
                      ),
                    ),
                  ],
                ],
              ),
            ),
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext),
            child: const Text('Cancel'),
          ),
          FilledButton(
            onPressed: () {
              if (nameController.text.trim().isEmpty) {
                _showTeamMessage(dialogContext, 'Enter a role name.');
                return;
              }
              Navigator.pop(
                dialogContext,
                _RoleDraft(
                  name: nameController.text.trim(),
                  description: descriptionController.text.trim(),
                  permissions: Set.unmodifiable(selected),
                  shouldAssignPermissions: canEditPermissions,
                ),
              );
            },
            child: Text(role == null ? 'Create role' : 'Save changes'),
          ),
        ],
      ),
    ),
  );

  nameController.dispose();
  descriptionController.dispose();

  if (draft == null || !context.mounted) return;

  try {
    final repository = ref.read(teamRepositoryProvider);

    if (role == null) {
      final created = await repository.createRole(
        businessId: business.id,
        name: draft.name,
        description: draft.description,
      );
      if (draft.shouldAssignPermissions) {
        await repository.assignPermissions(
          businessId: business.id,
          roleId: created.id,
          permissions: draft.permissions.toList(),
        );
      }
    } else {
      if (canUpdate) {
        await repository.updateRole(
          businessId: business.id,
          roleId: role.id,
          name: draft.name,
          description: draft.description,
        );
      }
      if (draft.shouldAssignPermissions) {
        await repository.assignPermissions(
          businessId: business.id,
          roleId: role.id,
          permissions: draft.permissions.toList(),
        );
      }
    }

    ref.invalidate(teamRolesProvider(business.id));
    if (context.mounted) {
      _showTeamMessage(
        context,
        role == null ? 'Role created.' : 'Role updated.',
      );
    }
  } catch (error) {
    if (context.mounted) _showTeamMessage(context, teamErrorMessage(error));
  }
}

Future<List<TeamPermission>?> _loadPermissions(
  BuildContext context,
  WidgetRef ref,
  int businessId,
) async {
  try {
    return await ref.read(teamPermissionsProvider(businessId).future);
  } catch (error) {
    if (context.mounted) _showTeamMessage(context, teamErrorMessage(error));
    return null;
  }
}

class _RoleDraft {
  const _RoleDraft({
    required this.name,
    required this.description,
    required this.permissions,
    required this.shouldAssignPermissions,
  });

  final String name;
  final String description;
  final Set<String> permissions;
  final bool shouldAssignPermissions;
}

Future<bool> _confirmTeamAction(
  BuildContext context, {
  required String title,
  required String message,
  required String confirmLabel,
}) async {
  return await showDialog<bool>(
        context: context,
        builder: (dialogContext) => AlertDialog(
          title: Text(title),
          content: Text(message),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialogContext, false),
              child: const Text('Cancel'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(dialogContext, true),
              child: Text(confirmLabel),
            ),
          ],
        ),
      ) ??
      false;
}

void _showTeamMessage(BuildContext context, String message) {
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(content: Text(message)));
}

String _initials(String name) {
  final parts = name
      .trim()
      .split(RegExp(r'\s+'))
      .where((part) => part.isNotEmpty);
  final values = parts
      .take(2)
      .map((part) => part.substring(0, 1).toUpperCase());
  return values.join();
}

String _dateLabel(DateTime date) {
  final local = date.toLocal();
  return '${local.day}/${local.month}/${local.year}';
}

BoxDecoration _teamCardDecoration() => BoxDecoration(
  color: AppColors.surface,
  borderRadius: BorderRadius.circular(15),
  border: Border.all(color: AppColors.line),
);

class _SectionHeading extends StatelessWidget {
  const _SectionHeading({
    required this.title,
    required this.subtitle,
    this.trailing,
  });

  final String title;
  final String subtitle;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 13),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  title,
                  style: const TextStyle(
                    color: AppColors.ink,
                    fontSize: 16,
                    fontWeight: FontWeight.w900,
                  ),
                ),
                const SizedBox(height: 3),
                Text(
                  subtitle,
                  style: const TextStyle(color: AppColors.muted, fontSize: 10),
                ),
              ],
            ),
          ),
          ?trailing,
        ],
      ),
    );
  }
}

class _TeamPill extends StatelessWidget {
  const _TeamPill({required this.label, this.positive = false});

  final String label;
  final bool positive;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
      decoration: BoxDecoration(
        color: positive ? AppColors.accentLight : AppColors.canvas,
        borderRadius: BorderRadius.circular(20),
      ),
      child: Text(
        label,
        style: TextStyle(
          color: positive ? AppColors.accent : AppColors.muted,
          fontSize: 9,
          fontWeight: FontWeight.w800,
        ),
      ),
    );
  }
}

class _TeamNotice extends StatelessWidget {
  const _TeamNotice({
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
            Icon(icon, size: 36, color: AppColors.muted),
            const SizedBox(height: 12),
            Text(
              title,
              textAlign: TextAlign.center,
              style: const TextStyle(
                color: AppColors.ink,
                fontSize: 15,
                fontWeight: FontWeight.w800,
              ),
            ),
            const SizedBox(height: 6),
            Text(
              message,
              textAlign: TextAlign.center,
              style: const TextStyle(
                color: AppColors.muted,
                fontSize: 11,
                height: 1.5,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _TeamRetry extends StatelessWidget {
  const _TeamRetry({required this.message, required this.onRetry});

  final String message;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(
              Icons.cloud_off_outlined,
              size: 34,
              color: AppColors.muted,
            ),
            const SizedBox(height: 10),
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
      ),
    );
  }
}
