import 'package:flutter/material.dart';

import '../state.dart';
import '../ui.dart';
import 'account.dart';
import 'admin.dart';
import 'billing.dart';
import 'dashboard.dart';
import 'team.dart';

class Destination {
  final String label;
  final IconData icon;
  final Widget Function() page;
  const Destination(this.label, this.icon, this.page);
}

class Shell extends StatefulWidget {
  const Shell({super.key});
  @override
  State<Shell> createState() => _ShellState();
}

class _ShellState extends State<Shell> {
  int _index = 0;

  List<Destination> _destinations(AppState s) => [
        Destination('Dashboard', Icons.dashboard_outlined, () => const DashboardScreen()),
        Destination('Team', Icons.group_outlined, () => const TeamScreen()),
        if (s.can('manage_billing')) Destination('Plan & billing', Icons.workspace_premium_outlined, () => const BillingScreen()),
        Destination('My account', Icons.person_outline, () => const AccountScreen()),
        if (s.isSuperAdmin) Destination('Super Admin', Icons.admin_panel_settings_outlined, () => const AdminScreen()),
      ];

  @override
  Widget build(BuildContext context) {
    final s = AppState.instance;
    return ListenableBuilder(
      listenable: s,
      builder: (context, _) {
        final dests = _destinations(s);
        if (_index >= dests.length) _index = 0;
        final locked = s.status == 'locked';
        final current = locked && s.can('manage_billing') ? const BillingScreen() : (locked ? const LockedScreen() : dests[_index].page());
        final wide = MediaQuery.sizeOf(context).width >= 900;

        final body = Column(children: [
          const StatusBanner(),
          Expanded(child: KeyedSubtree(key: ValueKey('page$_index$locked'), child: current)),
        ]);

        final appBar = AppBar(
          title: Row(children: [
            const Icon(Icons.architecture, color: brand),
            const SizedBox(width: 8),
            Flexible(child: Text(s.org?['name'] ?? 'Mr. Arch', overflow: TextOverflow.ellipsis)),
          ]),
          actions: [
            Padding(
              padding: const EdgeInsets.only(right: 8),
              child: PopupMenuButton<String>(
                tooltip: 'Account',
                onSelected: (v) {
                  if (v == 'out') s.signOut();
                },
                itemBuilder: (_) => [
                  PopupMenuItem(enabled: false, child: Text('${s.user?['name']} · ${s.user?['role_name']}')),
                  const PopupMenuItem(value: 'out', child: Text('Sign out')),
                ],
                child: CircleAvatar(backgroundColor: accent, child: Text(((s.user?['name'] ?? '?') as String).characters.first.toUpperCase(), style: const TextStyle(color: Colors.white))),
              ),
            ),
          ],
        );

        if (wide) {
          return Scaffold(
            appBar: appBar,
            body: Row(children: [
              NavigationRail(
                extended: MediaQuery.sizeOf(context).width >= 1200,
                selectedIndex: _index,
                onDestinationSelected: (i) => setState(() => _index = i),
                labelType: MediaQuery.sizeOf(context).width >= 1200 ? NavigationRailLabelType.none : NavigationRailLabelType.all,
                destinations: [for (final d in dests) NavigationRailDestination(icon: Icon(d.icon), label: Text(d.label))],
              ),
              const VerticalDivider(width: 1),
              Expanded(child: body),
            ]),
          );
        }
        return Scaffold(
          appBar: appBar,
          drawer: Drawer(
            child: ListView(children: [
              DrawerHeader(
                decoration: const BoxDecoration(color: brand),
                child: Align(alignment: Alignment.bottomLeft, child: Text(s.org?['name'] ?? '', style: const TextStyle(color: Colors.white, fontSize: 20))),
              ),
              for (var i = 0; i < dests.length; i++)
                ListTile(
                  leading: Icon(dests[i].icon),
                  title: Text(dests[i].label),
                  selected: i == _index,
                  onTap: () {
                    setState(() => _index = i);
                    Navigator.pop(context);
                  },
                ),
            ]),
          ),
          body: body,
        );
      },
    );
  }
}

class StatusBanner extends StatelessWidget {
  const StatusBanner({super.key});

  @override
  Widget build(BuildContext context) {
    final s = AppState.instance;
    final o = s.org;
    if (o == null) return const SizedBox.shrink();
    final days = o['days_left'];
    final (String? text, Color color) = switch (s.status) {
      'trial' => ('Free trial: $days day${days == 1 ? '' : 's'} left.', brand),
      'trial_expired' => ('Your trial has ended. The app is read-only for $days more day${days == 1 ? '' : 's'}. Choose a plan to keep working.', Colors.orange.shade800),
      'past_due' => ('Your payment is overdue. Pay within $days day${days == 1 ? '' : 's'} to avoid losing access.', Colors.orange.shade800),
      'locked' => ('Your company is locked. Your data is safe for 90 days.', Colors.red.shade700),
      _ => (null, brand),
    };
    if (text == null) return const SizedBox.shrink();
    return Material(
      color: color.withValues(alpha: .1),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
        child: Row(children: [
          Icon(Icons.info_outline, size: 18, color: color),
          const SizedBox(width: 8),
          Expanded(child: Text(text, style: TextStyle(color: color, fontWeight: FontWeight.w500))),
        ]),
      ),
    );
  }
}

class LockedScreen extends StatelessWidget {
  const LockedScreen({super.key});
  @override
  Widget build(BuildContext context) => const EmptyState(
        icon: Icons.lock_outline,
        title: 'Your company account is locked',
        text: 'Ask your company owner to choose a plan. All your data is kept.',
      );
}
