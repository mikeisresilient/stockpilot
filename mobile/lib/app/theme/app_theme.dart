import 'package:material_ui/material_ui.dart';

abstract final class AppColors {
  static const brand = Color(0xFF14263D);
  static const brandDeep = Color(0xFF0D1B2B);
  static const accent = Color(0xFF31A982);
  static const accentLight = Color(0xFFE7F5EF);

  static const canvas = Color(0xFFF4F6FA);
  static const surface = Color(0xFFFFFFFF);
  static const ink = Color(0xFF19283A);
  static const muted = Color(0xFF7B8797);
  static const line = Color(0xFFE8ECF1);

  static const blue = Color(0xFF5D8FE8);
  static const amber = Color(0xFFE9A83F);
  static const red = Color(0xFFD96868);
}

abstract final class AppTheme {
  static ThemeData get light {
    final base = ThemeData.light();

    return ThemeData(
      useMaterial3: true,
      colorScheme:
          ColorScheme.fromSeed(
            seedColor: AppColors.brand,
            brightness: Brightness.light,
          ).copyWith(
            primary: AppColors.brand,
            secondary: AppColors.accent,
            surface: AppColors.surface,
          ),
      scaffoldBackgroundColor: AppColors.canvas,
      dividerColor: AppColors.line,
      textTheme: base.textTheme.apply(
        bodyColor: AppColors.ink,
        displayColor: AppColors.ink,
      ),
      appBarTheme: const AppBarTheme(
        backgroundColor: AppColors.canvas,
        foregroundColor: AppColors.ink,
        elevation: 0,
        centerTitle: false,
      ),
      navigationBarTheme: const NavigationBarThemeData(
        backgroundColor: AppColors.surface,
        indicatorColor: AppColors.accentLight,
        elevation: 0,
        labelTextStyle: WidgetStatePropertyAll(
          TextStyle(fontSize: 11, fontWeight: FontWeight.w600),
        ),
      ),
    );
  }
}
