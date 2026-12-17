import 'package:flutter/material.dart';

import 'screens/auth.dart';
import 'screens/shell.dart';
import 'state.dart';
import 'ui.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  AppState.instance.start();
  runApp(const MrArchApp());
}

class MrArchApp extends StatefulWidget {
  const MrArchApp({super.key});
  @override
  State<MrArchApp> createState() => _MrArchAppState();
}

class _MrArchAppState extends State<MrArchApp> {
  /// Invite links look like https://royalcalif.com/mrarch/#/invite/<token>
  String? _inviteToken = _readInvite();

  static String? _readInvite() {
    final parts = Uri.base.fragment.split('/').where((p) => p.isNotEmpty).toList();
    return parts.length == 2 && parts[0] == 'invite' ? parts[1] : null;
  }

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Mr. Arch',
      debugShowCheckedModeBanner: false,
      theme: buildTheme(),
      home: ListenableBuilder(
        listenable: AppState.instance,
        builder: (context, _) {
          final s = AppState.instance;
          if (!s.ready) return const Scaffold(body: Loader());
          if (_inviteToken != null && !s.signedIn) {
            return AcceptInviteScreen(token: _inviteToken!, onDone: () => setState(() => _inviteToken = null));
          }
          return s.signedIn ? const Shell() : const LoginScreen();
        },
      ),
    );
  }
}
