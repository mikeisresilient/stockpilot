import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../app/theme/app_theme.dart';
import '../../auth/application/auth_controller.dart';
import '../../auth/domain/auth_state.dart';

class SettingsScreen extends ConsumerWidget {
  const SettingsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final authValue = ref.watch(authControllerProvider);

    return Scaffold(
      backgroundColor: AppColors.canvas,
      body: SafeArea(
        child: authValue.when(
          loading: () => const Center(child: CircularProgressIndicator()),
          error: (error, _) => _SettingsStateMessage(
            title: 'Could not load account details',
            message: 'Check your connection and try again.',
            onRetry: () =>
                ref.read(authControllerProvider.notifier).refreshSession(),
          ),
          data: (auth) {
            if (!auth.isAuthenticated || auth.user == null) {
              return const _SettingsStateMessage(
                title: 'You are signed out',
                message: 'Sign in again to view your account and workspace.',
              );
            }
            return _SettingsContent(auth: auth);
          },
        ),
      ),
    );
  }
}

class _SettingsContent extends ConsumerWidget {
  const _SettingsContent({required this.auth});

  final AuthState auth;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = auth.user!;
    final business = auth.selectedBusiness;

    return Center(
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 900),
        child: ListView(
          padding: const EdgeInsets.fromLTRB(20, 24, 20, 36),
          children: [
            const Text(
              'SETTINGS',
              style: TextStyle(
                color: AppColors.accent,
                fontSize: 10,
                fontWeight: FontWeight.w800,
                letterSpacing: 1.7,
              ),
            ),
            const SizedBox(height: 7),
            const Text(
              'Settings & account',
              style: TextStyle(
                color: AppColors.ink,
                fontSize: 25,
                fontWeight: FontWeight.w800,
                letterSpacing: -0.7,
              ),
            ),
            const SizedBox(height: 5),
            const Text(
              'Your StockPilot account and active workspace information.',
              style: TextStyle(color: AppColors.muted, fontSize: 12),
            ),
            const SizedBox(height: 22),
            _SettingsCard(
              title: 'Your account',
              subtitle: 'Signed-in profile',
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  CircleAvatar(
                    radius: 25,
                    backgroundColor: AppColors.accentLight,
                    child: Text(
                      _initials(user.name),
                      style: const TextStyle(
                        color: AppColors.accent,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ),
                  const SizedBox(width: 14),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          user.name,
                          style: const TextStyle(
                            color: AppColors.ink,
                            fontSize: 16,
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                        const SizedBox(height: 3),
                        Text(
                          user.email,
                          style: const TextStyle(
                            color: AppColors.muted,
                            fontSize: 12,
                          ),
                        ),
                        const SizedBox(height: 9),
                        _StatusLabel(
                          label: user.emailVerifiedAt == null
                              ? 'Email not verified'
                              : 'Email verified',
                          positive: user.emailVerifiedAt != null,
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 14),
            if (business != null)
              _SettingsCard(
                title: 'Active workspace',
                subtitle: 'Business and membership details',
                child: Column(
                  children: [
                    _SettingsDetailRow(
                      label: 'Business name',
                      value: business.name,
                    ),
                    _SettingsDetailRow(
                      label: 'Business ID',
                      value: '${business.id}',
                    ),
                    _SettingsDetailRow(
                      label: 'Workspace slug',
                      value: business.slug,
                    ),
                    _SettingsDetailRow(
                      label: 'Industry',
                      value: _display(business.industry),
                    ),
                    _SettingsDetailRow(
                      label: 'Business email',
                      value: _display(business.email),
                    ),
                    _SettingsDetailRow(
                      label: 'Business phone',
                      value: _display(business.phone),
                    ),
                    _SettingsDetailRow(
                      label: 'Currency',
                      value: _display(business.currency),
                    ),
                    _SettingsDetailRow(
                      label: 'Timezone',
                      value: _display(business.timezone),
                    ),
                    _SettingsDetailRow(
                      label: 'Workspace status',
                      value: business.status,
                    ),
                    const Divider(height: 22, color: AppColors.line),
                    _SettingsDetailRow(
                      label: 'Your role',
                      value: business.membership.role.name,
                    ),
                    _SettingsDetailRow(
                      label: 'Membership status',
                      value: business.membership.status,
                    ),
                    _SettingsDetailRow(
                      label: 'Joined workspace',
                      value: business.membership.joinedAt == null
                          ? 'Not available'
                          : _date(business.membership.joinedAt!),
                      showDivider: false,
                    ),
                  ],
                ),
              ),
            const SizedBox(height: 14),
            _SettingsCard(
              title: 'Workspace actions',
              subtitle: 'Manage your active session',
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (auth.businesses.length > 1) ...[
                    OutlinedButton.icon(
                      onPressed: () => _switchWorkspace(context, ref),
                      icon: const Icon(Icons.swap_horiz_rounded),
                      label: const Text('Switch workspace'),
                    ),
                    const SizedBox(height: 9),
                  ],
                  OutlinedButton.icon(
                    onPressed: () => _signOut(context, ref),
                    icon: const Icon(Icons.logout_rounded),
                    label: const Text('Sign out'),
                    style: OutlinedButton.styleFrom(
                      foregroundColor: AppColors.red,
                      side: const BorderSide(color: AppColors.line),
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 14),
            const Center(
              child: Text(
                'StockPilot Â· Account information',
                style: TextStyle(color: AppColors.muted, fontSize: 10),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _switchWorkspace(BuildContext context, WidgetRef ref) async {
    try {
      await ref.read(authControllerProvider.notifier).beginBusinessSwitch();
      if (context.mounted) context.go('/business/select');
    } catch (_) {
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Could not switch workspaces. Please try again.'),
          ),
        );
      }
    }
  }

  Future<void> _signOut(BuildContext context, WidgetRef ref) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Sign out of StockPilot?'),
        content: const Text(
          'You will need to sign in again to access your workspaces.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: const Text('Cancel'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: const Text('Sign out'),
          ),
        ],
      ),
    );

    if (confirmed != true || !context.mounted) return;

    try {
      await ref.read(authControllerProvider.notifier).logout();
    } catch (_) {
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text(
              'You were signed out locally, but the server could not confirm session revocation.',
            ),
          ),
        );
      }
    }
  }
}

class _SettingsCard extends StatelessWidget {
  const _SettingsCard({
    required this.title,
    required this.subtitle,
    required this.child,
  });

  final String title;
  final String subtitle;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(17),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(17),
        border: Border.all(color: AppColors.line),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            title,
            style: const TextStyle(
              color: AppColors.ink,
              fontSize: 14,
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: 3),
          Text(
            subtitle,
            style: const TextStyle(color: AppColors.muted, fontSize: 10),
          ),
          const SizedBox(height: 16),
          child,
        ],
      ),
    );
  }
}

class _SettingsDetailRow extends StatelessWidget {
  const _SettingsDetailRow({
    required this.label,
    required this.value,
    this.showDivider = true,
  });

  final String label;
  final String value;
  final bool showDivider;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 11),
      child: Column(
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                flex: 5,
                child: Text(
                  label,
                  style: const TextStyle(color: AppColors.muted, fontSize: 11),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                flex: 6,
                child: Text(
                  value,
                  textAlign: TextAlign.end,
                  style: const TextStyle(
                    color: AppColors.ink,
                    fontSize: 11,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
            ],
          ),
          if (showDivider) const SizedBox(height: 11),
          if (showDivider) const Divider(height: 1, color: AppColors.line),
        ],
      ),
    );
  }
}

class _StatusLabel extends StatelessWidget {
  const _StatusLabel({required this.label, required this.positive});

  final String label;
  final bool positive;

  @override
  Widget build(BuildContext context) {
    final color = positive ? AppColors.accent : AppColors.amber;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 5),
      decoration: BoxDecoration(
        color: positive ? AppColors.accentLight : const Color(0xFFFFF4E2),
        borderRadius: BorderRadius.circular(20),
      ),
      child: Text(
        label,
        style: TextStyle(
          color: color,
          fontSize: 10,
          fontWeight: FontWeight.w700,
        ),
      ),
    );
  }
}

class _SettingsStateMessage extends StatelessWidget {
  const _SettingsStateMessage({
    required this.title,
    required this.message,
    this.onRetry,
  });

  final String title;
  final String message;
  final VoidCallback? onRetry;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(28),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(
              Icons.manage_accounts_outlined,
              size: 38,
              color: AppColors.muted,
            ),
            const SizedBox(height: 13),
            Text(
              title,
              textAlign: TextAlign.center,
              style: const TextStyle(
                color: AppColors.ink,
                fontSize: 17,
                fontWeight: FontWeight.w800,
              ),
            ),
            const SizedBox(height: 6),
            Text(
              message,
              textAlign: TextAlign.center,
              style: const TextStyle(color: AppColors.muted, fontSize: 12),
            ),
            if (onRetry != null) ...[
              const SizedBox(height: 16),
              OutlinedButton.icon(
                onPressed: onRetry,
                icon: const Icon(Icons.refresh_rounded),
                label: const Text('Try again'),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

String _initials(String name) {
  final parts = name
      .trim()
      .split(RegExp(r'\s+'))
      .where((part) => part.isNotEmpty);
  final result = parts.take(2).map((part) => part[0].toUpperCase()).join();
  return result.isEmpty ? 'SP' : result;
}

String _display(String? value) {
  if (value == null || value.trim().isEmpty) return 'Not provided';
  return value;
}

String _date(DateTime date) {
  final local = date.toLocal();
  final month = local.month.toString().padLeft(2, '0');
  final day = local.day.toString().padLeft(2, '0');
  return '${local.year}-$month-$day';
}
