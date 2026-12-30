import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../application/auth_controller.dart';
import '../domain/auth_state.dart';
import '../domain/business.dart';
import 'auth_ui.dart';

class BusinessSelectionScreen extends ConsumerStatefulWidget {
  const BusinessSelectionScreen({super.key});

  @override
  ConsumerState<BusinessSelectionScreen> createState() =>
      _BusinessSelectionScreenState();
}

class _BusinessSelectionScreenState
    extends ConsumerState<BusinessSelectionScreen> {
  int? _selectingId;
  String? _error;

  Future<void> _select(Business business) async {
    setState(() {
      _selectingId = business.id;
      _error = null;
    });

    try {
      await ref
          .read(authControllerProvider.notifier)
          .selectBusiness(business.id);
    } catch (error) {
      if (mounted) {
        setState(() => _error = authErrorMessage(error));
      }
    } finally {
      if (mounted) {
        setState(() => _selectingId = null);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final authValue = ref.watch(authControllerProvider);
    final AuthState? auth = authValue.asData?.value;
    final businesses = auth?.businesses ?? const [];

    return Scaffold(
      backgroundColor: const Color(0xFFF4F6FA),
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(22),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 540),
              child: Container(
                padding: const EdgeInsets.all(27),
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(22),
                  border: Border.all(color: const Color(0xFFE8ECF1)),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Row(
                      children: [
                        Icon(
                          Icons.inventory_2_rounded,
                          color: Color(0xFF31A982),
                          size: 28,
                        ),
                        SizedBox(width: 10),
                        Text(
                          'StockPilot',
                          style: TextStyle(
                            color: Color(0xFF14263D),
                            fontWeight: FontWeight.w900,
                            fontSize: 20,
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 30),
                    const Text(
                      'Choose a workspace',
                      style: TextStyle(
                        color: Color(0xFF19283A),
                        fontSize: 25,
                        fontWeight: FontWeight.w900,
                        letterSpacing: -0.7,
                      ),
                    ),
                    const SizedBox(height: 8),
                    const Text(
                      'Select the business you want to work in.',
                      style: TextStyle(color: Color(0xFF7B8797), fontSize: 13),
                    ),
                    const SizedBox(height: 22),
                    if (_error != null) ...[
                      AuthErrorBanner(message: _error!),
                      const SizedBox(height: 15),
                    ],
                    for (final business in businesses) ...[
                      _BusinessChoice(
                        business: business,
                        busy: _selectingId == business.id,
                        disabled: _selectingId != null,
                        onTap: () => _select(business),
                      ),
                      const SizedBox(height: 11),
                    ],
                    if (businesses.isEmpty)
                      const Text(
                        'No active business workspaces were found.',
                        style: TextStyle(color: Color(0xFF7B8797)),
                      ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _BusinessChoice extends StatelessWidget {
  const _BusinessChoice({
    required this.business,
    required this.busy,
    required this.disabled,
    required this.onTap,
  });

  final Business business;
  final bool busy;
  final bool disabled;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: const Color(0xFFFAFBFC),
      borderRadius: BorderRadius.circular(14),
      child: InkWell(
        onTap: disabled ? null : onTap,
        borderRadius: BorderRadius.circular(14),
        child: Container(
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(14),
            border: Border.all(color: const Color(0xFFE8ECF1)),
          ),
          child: Row(
            children: [
              Container(
                width: 43,
                height: 43,
                decoration: BoxDecoration(
                  color: const Color(0xFFE7F5EF),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: const Icon(
                  Icons.storefront_outlined,
                  color: Color(0xFF31A982),
                ),
              ),
              const SizedBox(width: 13),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      business.name,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        color: Color(0xFF19283A),
                        fontWeight: FontWeight.w800,
                        fontSize: 13,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      '${business.membership.role.name}  ${business.currency ?? 'Business'}',
                      style: const TextStyle(
                        color: Color(0xFF7B8797),
                        fontSize: 11,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 10),
              if (busy)
                const SizedBox(
                  width: 19,
                  height: 19,
                  child: CircularProgressIndicator(strokeWidth: 2),
                )
              else
                const Icon(
                  Icons.arrow_forward_ios_rounded,
                  size: 15,
                  color: Color(0xFF8292A5),
                ),
            ],
          ),
        ),
      ),
    );
  }
}
