import 'package:material_ui/material_ui.dart';

import '../../../app/theme/app_theme.dart';

class AuthPageFrame extends StatelessWidget {
  const AuthPageFrame({
    super.key,
    required this.title,
    required this.description,
    required this.form,
    required this.footer,
  });

  final String title;
  final String description;
  final Widget form;
  final Widget footer;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.canvas,
      body: SafeArea(
        child: LayoutBuilder(
          builder: (context, constraints) {
            final isWide = constraints.maxWidth >= 900;

            return SingleChildScrollView(
              child: Center(
                child: ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 1160),
                  child: Padding(
                    padding: EdgeInsets.symmetric(
                      horizontal: isWide ? 30 : 18,
                      vertical: isWide ? 34 : 20,
                    ),
                    child: isWide
                        ? Row(
                            crossAxisAlignment: CrossAxisAlignment.center,
                            children: [
                              const Expanded(flex: 5, child: _BrandPanel()),
                              const SizedBox(width: 44),
                              Expanded(
                                flex: 5,
                                child: _FormPanel(
                                  title: title,
                                  description: description,
                                  form: form,
                                  footer: footer,
                                ),
                              ),
                            ],
                          )
                        : Column(
                            children: [
                              const _CompactBrand(),
                              const SizedBox(height: 25),
                              _FormPanel(
                                title: title,
                                description: description,
                                form: form,
                                footer: footer,
                              ),
                            ],
                          ),
                  ),
                ),
              ),
            );
          },
        ),
      ),
    );
  }
}

class _BrandPanel extends StatelessWidget {
  const _BrandPanel();

  @override
  Widget build(BuildContext context) {
    return Container(
      constraints: const BoxConstraints(minHeight: 610),
      padding: const EdgeInsets.all(42),
      decoration: BoxDecoration(
        color: AppColors.brandDeep,
        borderRadius: BorderRadius.circular(28),
        gradient: const LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: [AppColors.brand, AppColors.brandDeep],
        ),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          const _BrandIdentity(light: true),
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text(
                'Run your business.\nKnow your numbers.',
                style: TextStyle(
                  color: Colors.white,
                  fontSize: 38,
                  height: 1.16,
                  fontWeight: FontWeight.w800,
                  letterSpacing: -1.3,
                ),
              ),
              const SizedBox(height: 19),
              const Text(
                'Bring your products, inventory, purchases and sales '
                'together in one organised workspace.',
                style: TextStyle(
                  color: Color(0xFFBDCAD7),
                  fontSize: 14,
                  height: 1.7,
                ),
              ),
              const SizedBox(height: 34),
              const _FeatureLine(
                icon: Icons.inventory_2_outlined,
                label: 'Keep inventory under control',
              ),
              const SizedBox(height: 17),
              const _FeatureLine(
                icon: Icons.point_of_sale_outlined,
                label: 'Track sales and payments',
              ),
              const SizedBox(height: 17),
              const _FeatureLine(
                icon: Icons.insights_outlined,
                label: 'Make decisions with clear reports',
              ),
            ],
          ),
          const Text(
            'YOUR BUSINESS, BETTER ORGANISED.',
            style: TextStyle(
              color: Color(0xFF8FA2B6),
              fontSize: 9,
              fontWeight: FontWeight.w800,
              letterSpacing: 1.7,
            ),
          ),
        ],
      ),
    );
  }
}

class _CompactBrand extends StatelessWidget {
  const _CompactBrand();

  @override
  Widget build(BuildContext context) {
    return const Center(child: _BrandIdentity(light: false));
  }
}

class _BrandIdentity extends StatelessWidget {
  const _BrandIdentity({required this.light});

  final bool light;

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(
          width: 43,
          height: 43,
          decoration: BoxDecoration(
            color: AppColors.accent,
            borderRadius: BorderRadius.circular(14),
          ),
          child: const Icon(
            Icons.inventory_2_rounded,
            color: Colors.white,
            size: 23,
          ),
        ),
        const SizedBox(width: 12),
        Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'StockPilot',
              style: TextStyle(
                color: light ? Colors.white : AppColors.brand,
                fontSize: 21,
                fontWeight: FontWeight.w900,
                letterSpacing: -0.7,
              ),
            ),
            Text(
              'BUSINESS MANAGEMENT',
              style: TextStyle(
                color: light ? const Color(0xFF9BAAB9) : AppColors.muted,
                fontSize: 8,
                fontWeight: FontWeight.w800,
                letterSpacing: 1.2,
              ),
            ),
          ],
        ),
      ],
    );
  }
}

class _FeatureLine extends StatelessWidget {
  const _FeatureLine({required this.icon, required this.label});

  final IconData icon;
  final String label;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Icon(icon, color: AppColors.accent, size: 19),
        const SizedBox(width: 12),
        Text(
          label,
          style: const TextStyle(
            color: Color(0xFFE2EAF1),
            fontSize: 12,
            fontWeight: FontWeight.w600,
          ),
        ),
      ],
    );
  }
}

class _FormPanel extends StatelessWidget {
  const _FormPanel({
    required this.title,
    required this.description,
    required this.form,
    required this.footer,
  });

  final String title;
  final String description;
  final Widget form;
  final Widget footer;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 450),
        child: Container(
          width: double.infinity,
          padding: const EdgeInsets.all(28),
          decoration: BoxDecoration(
            color: AppColors.surface,
            borderRadius: BorderRadius.circular(23),
            border: Border.all(color: AppColors.line),
            boxShadow: [
              BoxShadow(
                color: AppColors.brand.withValues(alpha: 0.045),
                blurRadius: 32,
                offset: const Offset(0, 13),
              ),
            ],
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                title,
                style: const TextStyle(
                  color: AppColors.ink,
                  fontSize: 26,
                  fontWeight: FontWeight.w900,
                  letterSpacing: -0.8,
                ),
              ),
              const SizedBox(height: 8),
              Text(
                description,
                style: const TextStyle(
                  color: AppColors.muted,
                  fontSize: 12,
                  height: 1.55,
                ),
              ),
              const SizedBox(height: 27),
              form,
              const SizedBox(height: 22),
              footer,
            ],
          ),
        ),
      ),
    );
  }
}
