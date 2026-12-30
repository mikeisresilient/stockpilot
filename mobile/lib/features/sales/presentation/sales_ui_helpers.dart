import 'package:material_ui/material_ui.dart';

import '../../../app/theme/app_theme.dart';

InputDecoration salesDropdownDecoration() {
  return InputDecoration(
    filled: true,
    fillColor: AppColors.canvas,
    contentPadding: const EdgeInsets.symmetric(horizontal: 13, vertical: 16),
    border: OutlineInputBorder(
      borderRadius: BorderRadius.circular(11),
      borderSide: BorderSide.none,
    ),
    enabledBorder: OutlineInputBorder(
      borderRadius: BorderRadius.circular(11),
      borderSide: const BorderSide(color: AppColors.line),
    ),
    focusedBorder: OutlineInputBorder(
      borderRadius: BorderRadius.circular(11),
      borderSide: const BorderSide(color: AppColors.accent, width: 1.4),
    ),
  );
}

InputDecoration salesInputDecoration(String label, {String? hint}) {
  return InputDecoration(
    labelText: label,
    hintText: hint,
    filled: true,
    fillColor: AppColors.canvas,
    contentPadding: const EdgeInsets.symmetric(horizontal: 13, vertical: 13),
    border: OutlineInputBorder(
      borderRadius: BorderRadius.circular(11),
      borderSide: BorderSide.none,
    ),
    enabledBorder: OutlineInputBorder(
      borderRadius: BorderRadius.circular(11),
      borderSide: const BorderSide(color: AppColors.line),
    ),
    focusedBorder: OutlineInputBorder(
      borderRadius: BorderRadius.circular(11),
      borderSide: const BorderSide(color: AppColors.accent, width: 1.4),
    ),
  );
}

String formatSaleMoney(String amount, String currency) {
  final parts = amount.split('.');
  final whole = parts.first;
  final decimals = (parts.length > 1 ? parts[1] : '00').padRight(2, '0');
  final grouped = whole.replaceAllMapped(
    RegExp(r'\B(?=(\d{3})+(?!\d))'),
    (_) => ',',
  );
  final symbol = switch (currency.toUpperCase()) {
    'NGN' => '\u20A6',
    'USD' => r'$',
    'GBP' => '\u00A3',
    'EUR' => '\u20AC',
    _ => '$currency ',
  };
  return '$symbol$grouped.${decimals.substring(0, 2)}';
}
