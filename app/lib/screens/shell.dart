import 'package:flutter/material.dart';

import '../api.dart';
import '../state.dart';
import '../ui.dart';
import 'account.dart';
import 'admin.dart';
import 'billing.dart';
import 'dashboard.dart';
import 'module_screen.dart' deferred as modscreen;
import 'modules_page.dart';
import 'rates.dart';
import 'reports.dart';
import 'sites.dart';
import 'team.dart';

class Destination {
  final String label;
  final IconData icon;
  final Widget Function() page;
  final String? group; // a heading shown above this item in the menu
  const Destination(this.label, this.icon, this.page, {this.group});
}

/// Module screens are a separate download, fetched the first time one is opened,
/// so the app itself starts faster.
class DeferredModule extends StatelessWidget {
  final Map<String, dynamic> module;
  const DeferredModule({super.key, required this.module});
  @override
  Widget build(BuildContext context) => FutureBuilder(
    future: modscreen.loadLibrary(),
    builder: (context, snap) => snap.connectionState == ConnectionState.done
        ? (snap.hasError ? const EmptyState(icon: Icons.wifi_off, title: 'Could not load this screen', text: 'Check your connection and try again.') : modscreen.ModuleScreen(module: module))
        : const Loader(),
  );
}

class Shell extends StatefulWidget {
  const Shell({super.key});
  @override
  State<Shell> createState() => _ShellState();
}

class _ShellState extends State<Shell> {
  String _selected = 'Dashboard';

  List<Destination> _destinations(AppState s) => [
    Destination('Dashboard', Icons.dashboard_outlined, () => const DashboardScreen()),
    Destination('Sites', Icons.location_city_outlined, () => const SitesScreen()),
    Destination('Daily reports', Icons.assignment_outlined, () => const ReportsList()),
    if (s.can('view_rates')) Destination('Rates', Icons.price_change_outlined, () => const RatesScreen()),
    for (final (i, m) in s.enabledModules.indexed)
      Destination(m['name'], moduleIcon(m['icon']), () => DeferredModule(key: ValueKey(m['key']), module: Map<String, dynamic>.from(m)), group: i == 0 ? 'Modules' : null),
    Destination('Modules', Icons.extension_outlined, () => const ModulesPage(), group: 'Company'),
    Destination('Team', Icons.group_outlined, () => const TeamScreen()),
    if (s.can('manage_billing')) Destination('Plan & billing', Icons.workspace_premium_outlined, () => const BillingScreen()),
    Destination('My account', Icons.person_outline, () => const AccountScreen()),
    if (s.isSuperAdmin) Destination('Super Admin', Icons.admin_panel_settings_outlined, () => const AdminScreen()),
  ];

  List<Widget> _menuItem(Destination d, bool selected, {bool dense = false, VoidCallback? onTap}) => [
    if (d.group != null)
      Padding(
        padding: const EdgeInsets.fromLTRB(20, 14, 16, 4),
        child: Text(d.group!.toUpperCase(), style: const TextStyle(fontSize: 11, letterSpacing: .8, color: Colors.black45, fontWeight: FontWeight.w600)),
      ),
    Padding(
      padding: const EdgeInsets.symmetric(horizontal: 8),
      child: ListTile(
        dense: dense,
        leading: Icon(d.icon, size: 22),
        title: Text(d.label, overflow: TextOverflow.ellipsis),
        selected: selected,
        selectedTileColor: brand.withValues(alpha: .08),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
        onTap: () {
          setState(() => _selected = d.label);
          onTap?.call();
        },
      ),
    ),
  ];

  @override
  Widget build(BuildContext context) {
    final s = AppState.instance;
    return ListenableBuilder(
      listenable: s,
      builder: (context, _) {
        final dests = _destinations(s);
        var index = dests.indexWhere((d) => d.label == _selected);
        if (index < 0) index = 0;
        final locked = s.status == 'locked';
        final current = locked && s.can('manage_billing') ? const BillingScreen() : (locked ? const LockedScreen() : dests[index].page());
        final wide = MediaQuery.sizeOf(context).width >= 900;

        final body = Column(
          children: [
            const StatusBanner(),
            Expanded(
              child: KeyedSubtree(key: ValueKey('page${dests[index].label}$locked'), child: current),
            ),
          ],
        );

        final appBar = AppBar(
          title: Row(
            children: [
              const Icon(Icons.architecture, color: brand),
              const SizedBox(width: 8),
              Flexible(child: Text(s.org?['name'] ?? 'Mr. Arch', overflow: TextOverflow.ellipsis)),
            ],
          ),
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
                child: CircleAvatar(
                  backgroundColor: accent,
                  child: Text(((s.user?['name'] ?? '?') as String).characters.first.toUpperCase(), style: const TextStyle(color: Colors.white)),
                ),
              ),
            ),
          ],
        );

        if (wide) {
          return Scaffold(
            appBar: appBar,
            body: Row(
              children: [
                SizedBox(
                  width: 256,
                  child: ListView(
                    padding: const EdgeInsets.symmetric(vertical: 8),
                    children: [for (var i = 0; i < dests.length; i++) ..._menuItem(dests[i], i == index, dense: true)],
                  ),
                ),
                const VerticalDivider(width: 1),
                Expanded(child: body),
              ],
            ),
          );
        }
        return Scaffold(
          appBar: appBar,
          drawer: Drawer(
            child: ListView(
              children: [
                DrawerHeader(
                  decoration: const BoxDecoration(color: brand),
                  child: Align(
                    alignment: Alignment.bottomLeft,
                    child: Text(s.org?['name'] ?? '', style: const TextStyle(color: Colors.white, fontSize: 20)),
                  ),
                ),
                for (var i = 0; i < dests.length; i++)
                  ..._menuItem(dests[i], i == index, onTap: () => Navigator.pop(context)),
              ],
            ),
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
    if (o['is_demo'] == true) return const DemoBanner();
    final days = o['days_left'];
    final (String? text, Color color) = switch (s.status) {
      'trial' => ('Free trial: $days day${days == 1 ? '' : 's'} left.', brand),
      'trial_expired' => (
        'Your trial has ended. The app is read-only for $days more day${days == 1 ? '' : 's'}. Choose a plan to keep working.',
        Colors.orange.shade800,
      ),
      'past_due' => ('Your payment is overdue. Pay within $days day${days == 1 ? '' : 's'} to avoid losing access.', Colors.orange.shade800),
      'locked' => ('Your company is locked. Your data is safe for 90 days.', Colors.red.shade700),
      _ => (null, brand),
    };
    if (text == null) return const SizedBox.shrink();
    return Material(
      color: color.withValues(alpha: .1),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
        child: Row(
          children: [
            Icon(Icons.info_outline, size: 18, color: color),
            const SizedBox(width: 8),
            Expanded(
              child: Text(
                text,
                style: TextStyle(color: color, fontWeight: FontWeight.w500),
              ),
            ),
          ],
        ),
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

/// Shown in the sample company: who you are viewing as, and a way out to a real trial.
class DemoBanner extends StatelessWidget {
  const DemoBanner({super.key});

  Future<void> _viewAs(BuildContext context) async {
    final team = await guard(context, () => Api.instance.get('team'));
    if (team == null || !context.mounted) return;
    final me = AppState.instance.user?['id'];
    final picked = await showDialog<Map>(
      context: context,
      builder: (c) => SimpleDialog(
        title: const Text('See the app as…'),
        children: [
          for (final u in team['users'] as List)
            SimpleDialogOption(
              onPressed: () => Navigator.pop(c, u),
              child: ListTile(
                leading: Icon(u['id'] == me ? Icons.check_circle : Icons.person_outline, color: u['id'] == me ? brand : null),
                title: Text(u['name']),
                subtitle: Text(u['role_name']),
              ),
            ),
        ],
      ),
    );
    if (picked == null || picked['id'] == me || !context.mounted) return;
    final res = await guard(context, () => Api.instance.post('auth/demo/switch', {'user_id': picked['id']}));
    if (res != null) await AppState.instance.signedInWith(res);
  }

  @override
  Widget build(BuildContext context) {
    final u = AppState.instance.user ?? {};
    return Material(
      color: accent.withValues(alpha: .12),
      child: Container(
        width: double.infinity,
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
        child: Wrap(spacing: 8, runSpacing: 4, crossAxisAlignment: WrapCrossAlignment.center, children: [
          const Icon(Icons.science_outlined, size: 18, color: accent),
          Text('Demo company with sample data. You are ${u['name']} (${u['role_name']}).', style: const TextStyle(fontWeight: FontWeight.w500)),
          TextButton(onPressed: () => _viewAs(context), child: const Text('Switch role')),
          FilledButton.tonal(onPressed: AppState.instance.signOut, child: const Text('Start my own free trial')),
        ]),
      ),
    );
  }
}
