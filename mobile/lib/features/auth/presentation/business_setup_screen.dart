import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../application/auth_controller.dart';
import 'auth_page_frame.dart';
import 'auth_ui.dart';

class BusinessSetupScreen extends ConsumerStatefulWidget {
  const BusinessSetupScreen({super.key});

  @override
  ConsumerState<BusinessSetupScreen> createState() =>
      _BusinessSetupScreenState();
}

class _BusinessSetupScreenState extends ConsumerState<BusinessSetupScreen> {
  final _formKey = GlobalKey<FormState>();
  final _nameController = TextEditingController();
  final _industryController = TextEditingController();
  final _emailController = TextEditingController();
  final _phoneController = TextEditingController();

  String _currency = 'NGN';
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _nameController.dispose();
    _industryController.dispose();
    _emailController.dispose();
    _phoneController.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) {
      return;
    }

    setState(() {
      _busy = true;
      _error = null;
    });

    try {
      await ref
          .read(authControllerProvider.notifier)
          .createBusiness(
            name: _nameController.text,
            industry: _industryController.text,
            email: _emailController.text,
            phone: _phoneController.text,
            currency: _currency,
            timezone: 'Africa/Lagos',
          );
    } catch (error) {
      if (mounted) {
        setState(() => _error = authErrorMessage(error));
      }
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return AuthPageFrame(
      title: 'Set up your business',
      description:
          'Create your first workspace. You can invite your team and '
          'manage more details later.',
      form: Form(
        key: _formKey,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (_error != null) ...[
              AuthErrorBanner(message: _error!),
              const SizedBox(height: 15),
            ],
            TextFormField(
              controller: _nameController,
              textCapitalization: TextCapitalization.words,
              textInputAction: TextInputAction.next,
              decoration: authInputDecoration(
                label: 'Business name',
                icon: Icons.storefront_outlined,
              ),
              validator: (value) {
                if ((value?.trim().length ?? 0) < 2) {
                  return 'Enter a business name.';
                }

                return null;
              },
            ),
            const SizedBox(height: 14),
            TextFormField(
              controller: _industryController,
              textCapitalization: TextCapitalization.words,
              textInputAction: TextInputAction.next,
              decoration: authInputDecoration(
                label: 'Industry (optional)',
                icon: Icons.category_outlined,
              ),
            ),
            const SizedBox(height: 14),
            TextFormField(
              controller: _emailController,
              keyboardType: TextInputType.emailAddress,
              textInputAction: TextInputAction.next,
              decoration: authInputDecoration(
                label: 'Business email (optional)',
                icon: Icons.mail_outline_rounded,
              ),
              validator: (value) {
                final email = value?.trim() ?? '';

                if (email.isNotEmpty &&
                    !RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$').hasMatch(email)) {
                  return 'Enter a valid email address.';
                }

                return null;
              },
            ),
            const SizedBox(height: 14),
            TextFormField(
              controller: _phoneController,
              keyboardType: TextInputType.phone,
              textInputAction: TextInputAction.next,
              decoration: authInputDecoration(
                label: 'Business phone (optional)',
                icon: Icons.phone_outlined,
              ),
            ),
            const SizedBox(height: 14),
            DropdownButtonFormField<String>(
              initialValue: _currency,
              isExpanded: true,
              decoration: authInputDecoration(
                label: 'Business currency',
                icon: Icons.payments_outlined,
              ),
              items: const [
                DropdownMenuItem(
                  value: 'NGN',
                  child: Text('NGN  Nigerian Naira'),
                ),
                DropdownMenuItem(value: 'USD', child: Text('USD  US Dollar')),
                DropdownMenuItem(
                  value: 'GBP',
                  child: Text('GBP  British Pound'),
                ),
                DropdownMenuItem(value: 'EUR', child: Text('EUR  Euro')),
              ],
              onChanged: _busy
                  ? null
                  : (value) {
                      if (value != null) {
                        setState(() => _currency = value);
                      }
                    },
            ),
            const SizedBox(height: 14),
            InputDecorator(
              decoration: authInputDecoration(
                label: 'Timezone',
                icon: Icons.schedule_outlined,
              ),
              child: const Text(
                'Africa/Lagos',
                style: TextStyle(fontSize: 13, color: Color(0xFF4A596A)),
              ),
            ),
            const SizedBox(height: 22),
            authPrimaryButton(
              label: 'Create workspace',
              busy: _busy,
              onPressed: _submit,
            ),
          ],
        ),
      ),
      footer: const Text(
        'Your business details can be updated later in settings.',
        textAlign: TextAlign.center,
        style: TextStyle(color: Color(0xFF7B8797), fontSize: 11, height: 1.5),
      ),
    );
  }
}
