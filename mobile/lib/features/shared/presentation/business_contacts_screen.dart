import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../app/theme/app_theme.dart';
import '../../auth/application/auth_controller.dart';
import '../../auth/domain/business.dart';
import '../application/business_contacts_providers.dart';
import '../data/business_contacts_repository.dart';
import '../domain/business_contact.dart';

class BusinessContactsScreen extends ConsumerStatefulWidget {
  const BusinessContactsScreen({required this.type, super.key});

  final BusinessContactType type;

  @override
  ConsumerState<BusinessContactsScreen> createState() =>
      _BusinessContactsScreenState();
}

class _BusinessContactsScreenState
    extends ConsumerState<BusinessContactsScreen> {
  final _searchController = TextEditingController();
  String? _status;
  String _search = '';
  int _page = 1;

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final auth = ref.watch(authControllerProvider);
    return auth.when(
      loading: () =>
          _scaffold(const Center(child: CircularProgressIndicator())),
      error: (_, _) => _scaffold(
        const _Notice(
          icon: Icons.error_outline_rounded,
          title: 'Session unavailable',
          message: 'Your business session could not be loaded.',
        ),
      ),
      data: (state) {
        final business = state.selectedBusiness;
        if (business == null) {
          return _scaffold(
            const _Notice(
              icon: Icons.store_outlined,
              title: 'No workspace selected',
              message: 'Select a business workspace to manage contacts.',
            ),
          );
        }
        if (!business.hasPermission(widget.type.viewPermission)) {
          return _scaffold(
            _Notice(
              icon: Icons.lock_outline_rounded,
              title: '${widget.type.title} access unavailable',
              message:
                  'Your business role does not include ${widget.type.plural} visibility.',
            ),
          );
        }
        return _workspace(business);
      },
    );
  }

  Widget _scaffold(Widget child) => Scaffold(
    backgroundColor: AppColors.canvas,
    body: SafeArea(child: child),
  );

  Widget _workspace(Business business) {
    final type = widget.type;
    final query = BusinessContactsQuery(
      businessId: business.id,
      type: type,
      search: _search,
      status: _status,
      page: _page,
    );
    final contacts = ref.watch(businessContactsPageProvider(query));
    final canCreate = business.hasPermission(type.createPermission);
    return _scaffold(
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(22, 18, 22, 12),
            child: Wrap(
              alignment: WrapAlignment.spaceBetween,
              crossAxisAlignment: WrapCrossAlignment.center,
              runSpacing: 12,
              spacing: 12,
              children: [
                Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      type.title,
                      style: const TextStyle(
                        color: AppColors.ink,
                        fontSize: 23,
                        fontWeight: FontWeight.w900,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      type.subtitle,
                      style: const TextStyle(
                        color: AppColors.muted,
                        fontSize: 12,
                      ),
                    ),
                  ],
                ),
                if (canCreate)
                  FilledButton.icon(
                    onPressed: () => _openForm(business.id, type, query),
                    icon: const Icon(Icons.add_rounded),
                    label: Text('Add ${type.singular}'),
                  ),
              ],
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(20, 0, 20, 14),
            child: Wrap(
              spacing: 10,
              runSpacing: 10,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                SizedBox(
                  width: 340,
                  child: TextField(
                    controller: _searchController,
                    textInputAction: TextInputAction.search,
                    onSubmitted: (value) => setState(() {
                      _search = value.trim();
                      _page = 1;
                    }),
                    decoration: InputDecoration(
                      hintText: 'Search ${type.plural} by name, phone or email',
                      prefixIcon: const Icon(Icons.search_rounded),
                      suffixIcon: IconButton(
                        tooltip: 'Search',
                        onPressed: () => setState(() {
                          _search = _searchController.text.trim();
                          _page = 1;
                        }),
                        icon: const Icon(Icons.arrow_forward_rounded),
                      ),
                    ),
                  ),
                ),
                SizedBox(
                  width: 170,
                  child: DropdownButtonFormField<String?>(
                    initialValue: _status,
                    isExpanded: true,
                    decoration: const InputDecoration(labelText: 'Status'),
                    items: const [
                      DropdownMenuItem<String?>(
                        value: null,
                        child: Text('All statuses'),
                      ),
                      DropdownMenuItem<String?>(
                        value: 'active',
                        child: Text('Active'),
                      ),
                      DropdownMenuItem<String?>(
                        value: 'inactive',
                        child: Text('Inactive'),
                      ),
                    ],
                    onChanged: (value) => setState(() {
                      _status = value;
                      _page = 1;
                    }),
                  ),
                ),
                IconButton(
                  tooltip: 'Refresh',
                  onPressed: () =>
                      ref.invalidate(businessContactsPageProvider(query)),
                  icon: const Icon(Icons.refresh_rounded),
                ),
              ],
            ),
          ),
          Expanded(
            child: contacts.when(
              loading: () => const Center(child: CircularProgressIndicator()),
              error: (error, _) => Center(
                child: _Notice(
                  icon: Icons.cloud_off_outlined,
                  title: 'Could not load ${type.plural}',
                  message: businessContactsErrorMessage(error),
                  action: TextButton.icon(
                    onPressed: () =>
                        ref.invalidate(businessContactsPageProvider(query)),
                    icon: const Icon(Icons.refresh_rounded),
                    label: const Text('Retry'),
                  ),
                ),
              ),
              data: (page) => RefreshIndicator(
                onRefresh: () async {
                  ref.invalidate(businessContactsPageProvider(query));
                  await ref.read(businessContactsPageProvider(query).future);
                },
                child: ListView(
                  padding: const EdgeInsets.fromLTRB(20, 0, 20, 28),
                  children: [
                    if (page.items.isEmpty)
                      _Notice(
                        icon: type == BusinessContactType.customer
                            ? Icons.people_outline_rounded
                            : Icons.local_shipping_outlined,
                        title: _search.isNotEmpty || _status != null
                            ? 'No matching ${type.plural}'
                            : 'No ${type.plural} yet',
                        message: _search.isNotEmpty || _status != null
                            ? 'Try changing your search or status filter.'
                            : 'Add your first ${type.singular} to keep business records organised.',
                        action: canCreate
                            ? FilledButton.icon(
                                onPressed: () =>
                                    _openForm(business.id, type, query),
                                icon: const Icon(Icons.add_rounded),
                                label: Text('Add ${type.singular}'),
                              )
                            : null,
                      )
                    else ...[
                      Row(
                        children: [
                          Text(
                            '${page.total} ${page.total == 1 ? type.singular : type.plural}',
                            style: const TextStyle(
                              color: AppColors.muted,
                              fontSize: 12,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                          const Spacer(),
                          if (page.lastPage > 1)
                            Text(
                              'Page ${page.currentPage} of ${page.lastPage}',
                              style: const TextStyle(
                                color: AppColors.muted,
                                fontSize: 12,
                              ),
                            ),
                        ],
                      ),
                      const SizedBox(height: 10),
                      ...page.items.map(
                        (contact) => _ContactCard(
                          contact: contact,
                          type: type,
                          canUpdate: business.hasPermission(
                            type.updatePermission,
                          ),
                          canArchive: business.hasPermission(
                            type.archivePermission,
                          ),
                          onEdit: () =>
                              _openForm(business.id, type, query, contact),
                          onToggleStatus: () =>
                              _toggleStatus(business.id, type, query, contact),
                          onArchive: () =>
                              _archive(business.id, type, query, contact),
                        ),
                      ),
                      if (page.lastPage > 1)
                        Padding(
                          padding: const EdgeInsets.only(top: 12),
                          child: Row(
                            mainAxisAlignment: MainAxisAlignment.center,
                            children: [
                              OutlinedButton.icon(
                                onPressed: page.currentPage > 1
                                    ? () => setState(() => _page--)
                                    : null,
                                icon: const Icon(Icons.chevron_left_rounded),
                                label: const Text('Previous'),
                              ),
                              const SizedBox(width: 12),
                              OutlinedButton.icon(
                                onPressed: page.currentPage < page.lastPage
                                    ? () => setState(() => _page++)
                                    : null,
                                icon: const Icon(Icons.chevron_right_rounded),
                                label: const Text('Next'),
                                iconAlignment: IconAlignment.end,
                              ),
                            ],
                          ),
                        ),
                    ],
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Future<void> _openForm(
    int businessId,
    BusinessContactType type,
    BusinessContactsQuery query, [
    BusinessContact? contact,
  ]) async {
    final saved = await showDialog<bool>(
      context: context,
      builder: (_) => BusinessContactFormDialog(
        businessId: businessId,
        type: type,
        contact: contact,
      ),
    );
    if (!mounted || saved != true) return;
    ref.invalidate(businessContactsPageProvider(query));
  }

  Future<void> _toggleStatus(
    int businessId,
    BusinessContactType type,
    BusinessContactsQuery query,
    BusinessContact contact,
  ) async {
    final next = contact.status == 'active' ? 'inactive' : 'active';
    try {
      await ref
          .read(businessContactsRepositoryProvider)
          .updateStatus(
            businessId: businessId,
            type: type,
            contactId: contact.id,
            status: next,
          );
      if (!mounted) return;
      ref.invalidate(businessContactsPageProvider(query));
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            '${type.singular.capitalize()} ${next == 'active' ? 'activated' : 'deactivated'}.',
          ),
        ),
      );
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(businessContactsErrorMessage(error))),
      );
    }
  }

  Future<void> _archive(
    int businessId,
    BusinessContactType type,
    BusinessContactsQuery query,
    BusinessContact contact,
  ) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: Text('Archive ${type.singular}?'),
        content: Text(
          '"${contact.name}" will be removed from the active ${type.plural} list. The record will be archived, not permanently deleted.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: const Text('Cancel'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialogContext, true),
            child: const Text('Archive'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    try {
      await ref
          .read(businessContactsRepositoryProvider)
          .archive(businessId: businessId, type: type, contactId: contact.id);
      if (!mounted) return;
      ref.invalidate(businessContactsPageProvider(query));
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('${type.singular.capitalize()} archived.')),
      );
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(businessContactsErrorMessage(error))),
      );
    }
  }
}

class BusinessContactFormDialog extends ConsumerStatefulWidget {
  const BusinessContactFormDialog({
    required this.businessId,
    required this.type,
    this.contact,
    super.key,
  });

  final int businessId;
  final BusinessContactType type;
  final BusinessContact? contact;

  @override
  ConsumerState<BusinessContactFormDialog> createState() =>
      _BusinessContactFormDialogState();
}

class _BusinessContactFormDialogState
    extends ConsumerState<BusinessContactFormDialog> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _name;
  late final TextEditingController _contactPerson;
  late final TextEditingController _phone;
  late final TextEditingController _email;
  late final TextEditingController _taxId;
  late final TextEditingController _address;
  late final TextEditingController _notes;
  bool _saving = false;

  @override
  void initState() {
    super.initState();
    final contact = widget.contact;
    _name = TextEditingController(text: contact?.name ?? '');
    _contactPerson = TextEditingController(text: contact?.contactPerson ?? '');
    _phone = TextEditingController(text: contact?.phone ?? '');
    _email = TextEditingController(text: contact?.email ?? '');
    _taxId = TextEditingController(text: contact?.taxId ?? '');
    _address = TextEditingController(text: contact?.address ?? '');
    _notes = TextEditingController(text: contact?.notes ?? '');
  }

  @override
  void dispose() {
    _name.dispose();
    _contactPerson.dispose();
    _phone.dispose();
    _email.dispose();
    _taxId.dispose();
    _address.dispose();
    _notes.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final type = widget.type;
    final editing = widget.contact != null;
    return AlertDialog(
      title: Text('${editing ? 'Edit' : 'Add'} ${type.singular}'),
      content: SizedBox(
        width: 480,
        child: SingleChildScrollView(
          child: Form(
            key: _formKey,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                TextFormField(
                  controller: _name,
                  maxLength: 150,
                  textCapitalization: TextCapitalization.words,
                  decoration: InputDecoration(
                    labelText: '${type.singular.capitalize()} name',
                  ),
                  validator: (value) => value == null || value.trim().isEmpty
                      ? 'Enter a ${type.singular} name.'
                      : null,
                ),
                if (type == BusinessContactType.supplier) ...[
                  const SizedBox(height: 8),
                  TextFormField(
                    controller: _contactPerson,
                    maxLength: 150,
                    textCapitalization: TextCapitalization.words,
                    decoration: const InputDecoration(
                      labelText: 'Contact person (optional)',
                    ),
                  ),
                ],
                const SizedBox(height: 8),
                TextFormField(
                  controller: _phone,
                  maxLength: 30,
                  keyboardType: TextInputType.phone,
                  decoration: const InputDecoration(
                    labelText: 'Phone (optional)',
                  ),
                ),
                const SizedBox(height: 8),
                TextFormField(
                  controller: _email,
                  maxLength: 255,
                  keyboardType: TextInputType.emailAddress,
                  decoration: const InputDecoration(
                    labelText: 'Email (optional)',
                  ),
                  validator: (value) {
                    final text = value?.trim() ?? '';
                    if (text.isNotEmpty &&
                        !RegExp(r'^[^\s@]+@[^\s@]+\.[^\s@]+$').hasMatch(text)) {
                      return 'Enter a valid email address.';
                    }
                    return null;
                  },
                ),
                if (type == BusinessContactType.supplier) ...[
                  const SizedBox(height: 8),
                  TextFormField(
                    controller: _taxId,
                    maxLength: 100,
                    decoration: const InputDecoration(
                      labelText: 'Tax ID (optional)',
                    ),
                  ),
                ],
                const SizedBox(height: 8),
                TextFormField(
                  controller: _address,
                  maxLength: 5000,
                  maxLines: 2,
                  decoration: const InputDecoration(
                    labelText: 'Address (optional)',
                  ),
                ),
                const SizedBox(height: 8),
                TextFormField(
                  controller: _notes,
                  maxLength: 5000,
                  maxLines: 3,
                  decoration: const InputDecoration(
                    labelText: 'Notes (optional)',
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: _saving ? null : () => Navigator.of(context).pop(false),
          child: const Text('Cancel'),
        ),
        FilledButton.icon(
          onPressed: _saving ? null : _submit,
          icon: _saving
              ? const SizedBox(
                  width: 16,
                  height: 16,
                  child: CircularProgressIndicator(strokeWidth: 2),
                )
              : const Icon(Icons.save_rounded),
          label: Text(
            _saving
                ? 'Saving'
                : editing
                ? 'Save changes'
                : 'Create ${type.singular}',
          ),
        ),
      ],
    );
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() => _saving = true);
    final type = widget.type;
    final payload = <String, dynamic>{
      'name': _name.text.trim(),
      'phone': _nullable(_phone.text),
      'email': _nullable(_email.text),
      'address': _nullable(_address.text),
      'notes': _nullable(_notes.text),
      if (type == BusinessContactType.supplier) ...{
        'contact_person': _nullable(_contactPerson.text),
        'tax_id': _nullable(_taxId.text),
      },
    };
    try {
      final repository = ref.read(businessContactsRepositoryProvider);
      if (widget.contact == null) {
        await repository.create(
          businessId: widget.businessId,
          type: type,
          payload: payload,
        );
      } else {
        await repository.update(
          businessId: widget.businessId,
          type: type,
          contactId: widget.contact!.id,
          payload: payload,
        );
      }
      if (!mounted) return;
      Navigator.of(context).pop(true);
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(businessContactsErrorMessage(error))),
      );
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  String? _nullable(String value) {
    final trimmed = value.trim();
    return trimmed.isEmpty ? null : trimmed;
  }
}

class _ContactCard extends StatelessWidget {
  const _ContactCard({
    required this.contact,
    required this.type,
    required this.canUpdate,
    required this.canArchive,
    required this.onEdit,
    required this.onToggleStatus,
    required this.onArchive,
  });

  final BusinessContact contact;
  final BusinessContactType type;
  final bool canUpdate;
  final bool canArchive;
  final VoidCallback onEdit;
  final VoidCallback onToggleStatus;
  final VoidCallback onArchive;

  @override
  Widget build(BuildContext context) {
    final muted = <String?>[
      if (type == BusinessContactType.supplier) contact.contactPerson,
      contact.phone,
      contact.email,
      if (type == BusinessContactType.supplier)
        contact.taxId == null ? null : 'Tax ID: ${contact.taxId}',
    ].whereType<String>().where((value) => value.isNotEmpty).toList();
    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      elevation: 0,
      color: AppColors.surface,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(15),
        side: const BorderSide(color: AppColors.line),
      ),
      child: Padding(
        padding: const EdgeInsets.all(15),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: Text(
                    contact.name,
                    style: const TextStyle(
                      color: AppColors.ink,
                      fontSize: 15,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ),
                const SizedBox(width: 8),
                _StatusPill(status: contact.status),
                if (canUpdate || canArchive) ...[
                  const SizedBox(width: 4),
                  PopupMenuButton<String>(
                    tooltip: 'Contact actions',
                    onSelected: (value) {
                      switch (value) {
                        case 'edit':
                          onEdit();
                          break;
                        case 'status':
                          onToggleStatus();
                          break;
                        case 'archive':
                          onArchive();
                          break;
                      }
                    },
                    itemBuilder: (_) => [
                      if (canUpdate)
                        const PopupMenuItem(
                          value: 'edit',
                          child: Text('Edit details'),
                        ),
                      if (canUpdate)
                        PopupMenuItem(
                          value: 'status',
                          child: Text(
                            contact.status == 'active'
                                ? 'Deactivate'
                                : 'Activate',
                          ),
                        ),
                      if (canArchive)
                        const PopupMenuItem(
                          value: 'archive',
                          child: Text('Archive'),
                        ),
                    ],
                  ),
                ],
              ],
            ),
            if (muted.isNotEmpty) ...[
              const SizedBox(height: 7),
              Text(
                muted.join('  â€¢  '),
                style: const TextStyle(color: AppColors.muted, fontSize: 12),
              ),
            ],
            if (contact.address != null) ...[
              const SizedBox(height: 6),
              Text(
                contact.address!,
                style: const TextStyle(color: AppColors.muted, fontSize: 12),
              ),
            ],
            if (contact.notes != null) ...[
              const SizedBox(height: 6),
              Text(
                contact.notes!,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(color: AppColors.muted, fontSize: 12),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

class _StatusPill extends StatelessWidget {
  const _StatusPill({required this.status});
  final String status;

  @override
  Widget build(BuildContext context) {
    final active = status == 'active';
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 5),
      decoration: BoxDecoration(
        color: active ? AppColors.accentLight : AppColors.canvas,
        borderRadius: BorderRadius.circular(20),
      ),
      child: Text(
        active ? 'Active' : 'Inactive',
        style: TextStyle(
          color: active ? AppColors.accent : AppColors.muted,
          fontSize: 10,
          fontWeight: FontWeight.w800,
        ),
      ),
    );
  }
}

class _Notice extends StatelessWidget {
  const _Notice({
    required this.icon,
    required this.title,
    required this.message,
    this.action,
  });

  final IconData icon;
  final String title;
  final String message;
  final Widget? action;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(28),
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 460),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(icon, size: 38, color: AppColors.muted),
              const SizedBox(height: 12),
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
                style: const TextStyle(color: AppColors.muted, fontSize: 13),
              ),
              if (action != null) ...[const SizedBox(height: 14), action!],
            ],
          ),
        ),
      ),
    );
  }
}

extension on String {
  String capitalize() =>
      isEmpty ? this : '${this[0].toUpperCase()}${substring(1)}';
}
