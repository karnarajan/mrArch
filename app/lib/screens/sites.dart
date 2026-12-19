import 'package:flutter/material.dart';

import '../api.dart';
import '../state.dart';
import '../ui.dart';
import 'boq.dart';
import 'estimate.dart';
import 'reports.dart';

const projectStatuses = {'planning': 'Planning', 'active': 'Active', 'on_hold': 'On hold', 'completed': 'Completed'};

Color projectStatusColor(String s) => switch (s) {
  'active' => Colors.green.shade700,
  'on_hold' => Colors.orange.shade800,
  'completed' => Colors.grey.shade700,
  _ => brand,
};

/// Create or edit a site. Returns the saved site, or null.
Future<Map<String, dynamic>?> editProject(BuildContext context, [Map<String, dynamic>? p]) async {
  final name = TextEditingController(text: p?['name']);
  final code = TextEditingController(text: p?['code']);
  final client = TextEditingController(text: p?['client_name']);
  final location = TextEditingController(text: p?['location']);
  final value = TextEditingController(text: p?['contract_value']?.toString());
  final start = TextEditingController(text: p?['start_date']);
  final end = TextEditingController(text: p?['end_date']);
  final desc = TextEditingController(text: p?['description']);
  var status = (p?['status'] ?? 'active') as String;
  Map<String, dynamic>? saved;

  Widget dateField(TextEditingController c, String label) => TextFormField(
    controller: c,
    readOnly: true,
    decoration: InputDecoration(labelText: label, suffixIcon: const Icon(Icons.calendar_today, size: 18)),
    onTap: () async {
      final d = await showDatePicker(
        context: context,
        firstDate: DateTime(2000),
        lastDate: DateTime(2100),
        initialDate: DateTime.tryParse(c.text) ?? DateTime.now(),
      );
      if (d != null) c.text = d.toIso8601String().substring(0, 10);
    },
  );

  await formDialog(
    context,
    title: p == null ? 'New site' : 'Edit site',
    body: (setState) => Column(
      children: [
        TextFormField(
          controller: name,
          decoration: const InputDecoration(labelText: 'Site / project name'),
          validator: required_,
        ),
        const SizedBox(height: 12),
        Row(
          children: [
            Expanded(
              child: TextFormField(
                controller: code,
                decoration: const InputDecoration(labelText: 'Code (optional)'),
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: DropdownButtonFormField<String>(
                initialValue: status,
                decoration: const InputDecoration(labelText: 'Status'),
                items: [for (final e in projectStatuses.entries) DropdownMenuItem(value: e.key, child: Text(e.value))],
                onChanged: (v) => setState(() => status = v!),
              ),
            ),
          ],
        ),
        const SizedBox(height: 12),
        TextFormField(
          controller: client,
          decoration: const InputDecoration(labelText: 'Client'),
        ),
        const SizedBox(height: 12),
        TextFormField(
          controller: location,
          decoration: const InputDecoration(labelText: 'Location'),
        ),
        const SizedBox(height: 12),
        Row(
          children: [
            Expanded(child: dateField(start, 'Start date')),
            const SizedBox(width: 12),
            Expanded(child: dateField(end, 'Planned finish')),
          ],
        ),
        const SizedBox(height: 12),
        TextFormField(
          controller: value,
          decoration: InputDecoration(labelText: 'Contract value (${AppState.instance.currency})'),
          keyboardType: const TextInputType.numberWithOptions(decimal: true),
        ),
        const SizedBox(height: 12),
        TextFormField(
          controller: desc,
          decoration: const InputDecoration(labelText: 'Notes'),
          maxLines: 3,
        ),
      ],
    ),
    onSave: () async {
      final body = {
        'name': name.text.trim(),
        'code': code.text.trim(),
        'client_name': client.text.trim(),
        'location': location.text.trim(),
        'status': status,
        'start_date': start.text.isEmpty ? null : start.text,
        'end_date': end.text.isEmpty ? null : end.text,
        'contract_value': value.text.trim().isEmpty ? null : num.tryParse(value.text.replaceAll(',', '')),
        'description': desc.text.trim(),
      };
      saved = await guard<dynamic>(context, () => p == null ? Api.instance.post('projects', body) : Api.instance.put('projects/${p['id']}', body));
      return saved != null;
    },
  );
  return saved;
}

class SitesScreen extends StatefulWidget {
  const SitesScreen({super.key});
  @override
  State<SitesScreen> createState() => _SitesScreenState();
}

class _SitesScreenState extends State<SitesScreen> {
  List? _sites;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final r = await guard(context, () => Api.instance.get('projects'));
    if (mounted && r != null) setState(() => _sites = r);
  }

  Future<void> _open(Map p) async {
    await Navigator.of(context).push(MaterialPageRoute(builder: (_) => SiteScreen(project: Map<String, dynamic>.from(p))));
    _load();
  }

  @override
  Widget build(BuildContext context) {
    final canManage = AppState.instance.can('manage_projects') && AppState.instance.canWrite;
    return RefreshIndicator(
      onRefresh: _load,
      child: PageBody(
        children: [
          SectionTitle(
            'Sites',
            trailing: canManage
                ? FilledButton.icon(
                    onPressed: () async {
                      final p = await editProject(context);
                      if (p != null) _load();
                    },
                    icon: const Icon(Icons.add),
                    label: const Text('New site'),
                  )
                : null,
          ),
          if (_sites == null)
            const Loader()
          else if (_sites!.isEmpty)
            EmptyState(
              icon: Icons.location_city_outlined,
              title: 'No sites yet',
              text: canManage ? 'Add your first site to start daily reports and the BOQ.' : 'Your project manager has not added any sites yet.',
            )
          else
            LayoutBuilder(
              builder: (context, c) {
                final cols = (c.maxWidth / 340).floor().clamp(1, 4);
                return Wrap(
                  spacing: 12,
                  runSpacing: 12,
                  children: [
                    for (final p in _sites!)
                      SizedBox(
                        width: (c.maxWidth - 12 * (cols - 1)) / cols,
                        child: Card(
                          clipBehavior: Clip.antiAlias,
                          child: InkWell(
                            onTap: () => _open(p),
                            child: Padding(
                              padding: const EdgeInsets.all(16),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Row(
                                    children: [
                                      Expanded(
                                        child: Text(p['name'], style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
                                      ),
                                      Pill(p['status_name'], color: projectStatusColor(p['status'])),
                                    ],
                                  ),
                                  const SizedBox(height: 6),
                                  Text(
                                    [p['client_name'], p['location']].where((e) => e != null && '$e'.isNotEmpty).join(' · '),
                                    style: const TextStyle(color: Colors.black54),
                                  ),
                                  const SizedBox(height: 10),
                                  Text(
                                    '${p['reports_count'] ?? 0} daily reports · last ${fmtDate(p['last_report_date'])}',
                                    style: const TextStyle(fontSize: 12, color: Colors.black54),
                                  ),
                                ],
                              ),
                            ),
                          ),
                        ),
                      ),
                  ],
                );
              },
            ),
        ],
      ),
    );
  }
}

class SiteScreen extends StatefulWidget {
  final Map<String, dynamic> project;
  const SiteScreen({super.key, required this.project});
  @override
  State<SiteScreen> createState() => _SiteScreenState();
}

class _SiteScreenState extends State<SiteScreen> {
  late Map<String, dynamic> _p = widget.project;

  @override
  Widget build(BuildContext context) {
    final canManage = AppState.instance.can('manage_projects') && AppState.instance.canWrite;
    return DefaultTabController(
      length: 4,
      child: Scaffold(
        appBar: AppBar(
          title: Text(_p['name']),
          actions: [
            if (canManage)
              IconButton(
                tooltip: 'Edit site',
                icon: const Icon(Icons.edit_outlined),
                onPressed: () async {
                  final p = await editProject(context, _p);
                  if (p != null) setState(() => _p = p);
                },
              ),
          ],
          bottom: TabBar(
            isScrollable: MediaQuery.sizeOf(context).width < 600,
            tabs: const [
              Tab(text: 'Daily reports'),
              Tab(text: 'BOQ'),
              Tab(text: 'Estimate'),
              Tab(text: 'Details'),
            ],
          ),
        ),
        body: TabBarView(
          children: [
            ReportsList(projectId: _p['id']),
            BoqScreen(projectId: _p['id']),
          EstimateScreen(projectId: _p['id']),
            PageBody(
              maxWidth: 700,
              children: [
                Card(
                  child: Column(
                    children: [
                      ListTile(
                        title: const Text('Status'),
                        trailing: Pill(_p['status_name'] ?? '', color: projectStatusColor(_p['status'])),
                      ),
                      if ((_p['code'] ?? '').toString().isNotEmpty) ListTile(title: const Text('Code'), trailing: Text(_p['code'])),
                      ListTile(title: const Text('Client'), trailing: Text(_p['client_name'] ?? '-')),
                      ListTile(title: const Text('Location'), trailing: Text(_p['location'] ?? '-')),
                      ListTile(title: const Text('Start'), trailing: Text(fmtDate(_p['start_date']))),
                      ListTile(title: const Text('Planned finish'), trailing: Text(fmtDate(_p['end_date']))),
                      if (AppState.instance.can('view_rates'))
                        ListTile(
                          title: const Text('Contract value'),
                          trailing: Text(_p['contract_value'] == null ? '-' : fmtMoney(toNum(_p['contract_value']))),
                        ),
                      if ((_p['description'] ?? '').toString().isNotEmpty) ListTile(title: const Text('Notes'), subtitle: Text(_p['description'])),
                    ],
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
