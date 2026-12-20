import 'package:flutter/material.dart';

import '../api.dart';
import '../state.dart';
import '../ui.dart';

IconData moduleIcon(String? name) => switch (name) {
  'groups' => Icons.groups_outlined,
  'inventory' => Icons.inventory_2_outlined,
  'shopping_cart' => Icons.shopping_cart_outlined,
  'receipt' => Icons.receipt_long_outlined,
  'folder' => Icons.folder_outlined,
  'timeline' => Icons.timeline_outlined,
  'verified' => Icons.verified_outlined,
  'request_quote' => Icons.request_quote_outlined,
  'handshake' => Icons.handshake_outlined,
  'construction' => Icons.construction_outlined,
  _ => Icons.extension_outlined,
};

/// Switch modules on or off for the company. Core modules are always on.
class ModulesPage extends StatefulWidget {
  const ModulesPage({super.key});
  @override
  State<ModulesPage> createState() => _ModulesPageState();
}

class _ModulesPageState extends State<ModulesPage> {
  final Set<String> _busy = {};

  Future<void> _toggle(Map m, bool on) async {
    setState(() => _busy.add(m['key']));
    final res = await guard(context, () => Api.instance.put('modules/${m['key']}', {'enabled': on}), success: on ? '${m['name']} is on' : '${m['name']} is off');
    if (res != null) AppState.instance.applyCatalog(res);
    if (mounted) setState(() => _busy.remove(m['key']));
  }

  @override
  Widget build(BuildContext context) {
    final s = AppState.instance;
    return ListenableBuilder(
      listenable: s,
      builder: (context, _) {
        final c = s.catalog;
        if (c == null) return const Loader();
        final canManage = c['can_manage'] == true && s.canWrite;
        return PageBody(
          maxWidth: 900,
          children: [
            Text(
              canManage
                  ? 'Switch on the modules your company needs. Switching one off hides it but keeps its data.'
                  : 'The modules your company uses. An owner or admin can switch them on or off.',
              style: const TextStyle(color: Colors.black54),
            ),
            const SizedBox(height: 12),
            const SectionTitle('Always on'),
            for (final m in c['core'] as List)
              Card(
                child: ListTile(
                  leading: const Icon(Icons.check_circle, color: Colors.green),
                  title: Text(m['name']),
                  subtitle: Text(m['description']),
                ),
              ),
            const SizedBox(height: 8),
            const SectionTitle('Modules'),
            for (final m in c['modules'] as List)
              Card(
                child: SwitchListTile(
                  secondary: Icon(moduleIcon(m['icon']), color: m['enabled'] == true ? brand : Colors.black38),
                  title: Text(m['name']),
                  subtitle: Text(m['description']),
                  value: m['enabled'] == true,
                  onChanged: canManage && !_busy.contains(m['key']) ? (v) => _toggle(m, v) : null,
                ),
              ),
            const SizedBox(height: 8),
            const SectionTitle('Coming later'),
            for (final m in c['planned'] as List)
              Card(
                child: ListTile(
                  leading: const Icon(Icons.schedule, color: Colors.black38),
                  title: Text(m['name']),
                  subtitle: Text(m['description']),
                  trailing: const Pill('Planned', color: Colors.black54),
                ),
              ),
          ],
        );
      },
    );
  }
}
