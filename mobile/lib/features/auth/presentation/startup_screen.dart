import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../application/auth_controller.dart';
import 'auth_ui.dart';

class StartupScreen extends ConsumerWidget {
  const StartupScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final auth = ref.watch(authControllerProvider);

    return Scaffold(
      backgroundColor: const Color(0xFFF4F6FA),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 390),
          child: Padding(
            padding: const EdgeInsets.all(25),
            child: auth.hasError
                ? Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      const Icon(
                        Icons.cloud_off_rounded,
                        color: Color(0xFFD96868),
                        size: 42,
                      ),
                      const SizedBox(height: 18),
                      const Text(
                        'Unable to restore your session',
                        textAlign: TextAlign.center,
                        style: TextStyle(
                          color: Color(0xFF19283A),
                          fontSize: 19,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                      const SizedBox(height: 9),
                      Text(
                        authErrorMessage(auth.error!),
                        textAlign: TextAlign.center,
                        style: const TextStyle(
                          color: Color(0xFF7B8797),
                          fontSize: 12,
                          height: 1.5,
                        ),
                      ),
                      const SizedBox(height: 22),
                      SizedBox(
                        width: double.infinity,
                        height: 48,
                        child: FilledButton(
                          onPressed: () async {
                            try {
                              await ref
                                  .read(authControllerProvider.notifier)
                                  .refreshSession();
                            } catch (_) {
                              // The startup screen displays the retry state.
                            }
                          },
                          child: const Text('Try again'),
                        ),
                      ),
                    ],
                  )
                : const Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(
                        Icons.inventory_2_rounded,
                        color: Color(0xFF31A982),
                        size: 43,
                      ),
                      SizedBox(height: 15),
                      Text(
                        'StockPilot',
                        style: TextStyle(
                          color: Color(0xFF14263D),
                          fontSize: 23,
                          fontWeight: FontWeight.w900,
                        ),
                      ),
                      SizedBox(height: 8),
                      Text(
                        'Preparing your workspace...',
                        style: TextStyle(
                          color: Color(0xFF7B8797),
                          fontSize: 12,
                        ),
                      ),
                      SizedBox(height: 24),
                      SizedBox(
                        width: 25,
                        height: 25,
                        child: CircularProgressIndicator(strokeWidth: 2.4),
                      ),
                    ],
                  ),
          ),
        ),
      ),
    );
  }
}
