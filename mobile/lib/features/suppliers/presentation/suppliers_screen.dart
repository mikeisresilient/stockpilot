import 'package:material_ui/material_ui.dart';

import '../../shared/domain/business_contact.dart';
import '../../shared/presentation/business_contacts_screen.dart';

class SuppliersScreen extends StatelessWidget {
  const SuppliersScreen({super.key});

  @override
  Widget build(BuildContext context) =>
      const BusinessContactsScreen(type: BusinessContactType.supplier);
}
