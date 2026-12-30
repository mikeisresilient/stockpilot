import 'package:material_ui/material_ui.dart';

import '../../shared/domain/business_contact.dart';
import '../../shared/presentation/business_contacts_screen.dart';

class CustomersScreen extends StatelessWidget {
  const CustomersScreen({super.key});

  @override
  Widget build(BuildContext context) =>
      const BusinessContactsScreen(type: BusinessContactType.customer);
}
