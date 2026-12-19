import 'package:flutter/material.dart';

import '../api.dart';
import '../state.dart';
import '../ui.dart';

class DashboardScreen extends StatefulWidget {
  const DashboardScreen({super.key});
  @override
  State<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends State<DashboardScreen> {
  Map<String, dynamic>? _data;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    AppState.instance.refresh();
    try {
      final d = await Api.instance.get('dashboard');
      if (mounted) setState(() => _data = d);
    } catch (_) {
      if (mounted) setState(() => _data = {});
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = AppState.instance;
    final o = s.org ?? {};
    final d = _data;
    return RefreshIndicator(
      onRefresh: _load,
      child: PageBody(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(4, 8, 4, 16),
            child: Text(
              'Welcome, ${(s.user?['name'] ?? '').toString().split(' ').first}',
              style: Theme.of(context).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w600),
            ),
          ),
          if (d == null)
            const Loader()
          else
            LayoutBuilder(
              builder: (context, c) {
                final cols = c.maxWidth > 800 ? 4 : 2;
                final tiles = [
                  StatTile(label: 'Plan', value: '${o['plan_name']}', icon: Icons.workspace_premium_outlined),
                  StatTile(label: 'Users', value: '${o['seats_used']} / ${o['user_limit']}', icon: Icons.group_outlined),
                  if (d['projects'] != null) StatTile(label: 'Active sites', value: '${d['projects']}', icon: Icons.location_city_outlined),
                  if (d['reports_today'] != null) StatTile(label: 'Reports today', value: '${d['reports_today']}', icon: Icons.assignment_outlined),
                  if (d['boq_value'] != null) StatTile(label: 'BOQ value', value: fmtMoney(toNum(d['boq_value'])), icon: Icons.request_quote_outlined),
                ];
                return GridView.count(
                  crossAxisCount: cols,
                  shrinkWrap: true,
                  physics: const NeverScrollableScrollPhysics(),
                  childAspectRatio: c.maxWidth / cols / 84,
                  mainAxisSpacing: 8,
                  crossAxisSpacing: 8,
                  children: tiles,
                );
              },
            ),
          const SizedBox(height: 16),
          if (d != null && d['projects'] == 0 && (d['recent_reports'] as List?)?.isEmpty != false && s.can('manage_billing') && o['is_demo'] != true && s.canWrite)
            Card(
              child: ListTile(
                leading: const Icon(Icons.auto_awesome_outlined, color: accent),
                title: const Text('New here? Load sample data'),
                subtitle: const Text(
                    'Adds 3 sample sites with BOQs, estimates and 2 weeks of daily reports to your company, so you can try everything. You can edit or complete them later.'),
                trailing: FilledButton(
                  onPressed: () async {
                    final r = await guard<dynamic>(context, () => Api.instance.post('sample-data'), success: 'Sample sites added. Open Sites to explore.');
                    if (r != null) _load();
                  },
                  child: const Text('Load'),
                ),
              ),
            ),
          if ((d?['recent_reports'] as List?)?.isNotEmpty == true) ...[
            const SectionTitle('Latest daily reports'),
            Card(
              child: Column(
                children: [
                  for (final r in d!['recent_reports'] as List)
                    ListTile(
                      leading: const Icon(Icons.assignment_outlined),
                      title: Text('${r['project_name']} · ${fmtDate(r['report_date'])}'),
                      subtitle: Text('${r['created_by_name']} · ${r['work_done'] ?? ''}', maxLines: 1, overflow: TextOverflow.ellipsis),
                      trailing: Pill(r['status_name'] ?? r['status']),
                    ),
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }
}
