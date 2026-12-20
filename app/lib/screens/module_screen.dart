import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api.dart';
import '../state.dart';
import '../ui.dart';

/// One optional module (labour, materials, expenses…), driven by the server's catalogue:
/// an overview with totals, and a tab per record type with list, add, edit and status.
class ModuleScreen extends StatefulWidget {
  final Map<String, dynamic> module;
  const ModuleScreen({super.key, required this.module});
  @override
  State<ModuleScreen> createState() => _ModuleScreenState();
}

class _ModuleScreenState extends State<ModuleScreen> with TickerProviderStateMixin {
  late final TabController _tabs;
  List _projects = [];
  int? _projectId;
  int _version = 0; // bumps after a change so every tab reloads

  List get _types => widget.module['types'] as List;

  @override
  void initState() {
    super.initState();
    _tabs = TabController(length: _types.length + 1, vsync: this);
    Api.instance.get('projects').then((p) => mounted ? setState(() => _projects = p) : null).catchError((_) => null);
  }

  @override
  void dispose() {
    _tabs.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final m = widget.module;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
          child: Wrap(
            spacing: 16,
            runSpacing: 8,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              Text(m['name'], style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w600)),
              SizedBox(
                width: 260,
                child: DropdownButtonFormField<int?>(
                  initialValue: _projectId,
                  isDense: true,
                  decoration: const InputDecoration(labelText: 'Site', isDense: true),
                  items: [
                    const DropdownMenuItem(value: null, child: Text('All sites')),
                    for (final p in _projects) DropdownMenuItem(value: p['id'] as int, child: Text(p['name'], overflow: TextOverflow.ellipsis)),
                  ],
                  onChanged: (v) => setState(() {
                    _projectId = v;
                    _version++;
                  }),
                ),
              ),
            ],
          ),
        ),
        TabBar(
          controller: _tabs,
          isScrollable: true,
          tabAlignment: TabAlignment.start,
          tabs: [
            const Tab(text: 'Overview'),
            for (final t in _types) Tab(text: t['plural']),
          ],
        ),
        Expanded(
          child: TabBarView(
            controller: _tabs,
            children: [
              _Overview(key: ValueKey('o$_version'), module: m, projectId: _projectId, projects: _projects),
              for (final t in _types)
                _RecordList(
                  key: ValueKey('${t['key']}$_version'),
                  module: m,
                  type: t,
                  projectId: _projectId,
                  projects: _projects,
                  onChanged: () => setState(() => _version++),
                ),
            ],
          ),
        ),
      ],
    );
  }
}

// ---------------- Overview ----------------

class _Overview extends StatefulWidget {
  final Map module;
  final int? projectId;
  final List projects;
  const _Overview({super.key, required this.module, this.projectId, required this.projects});
  @override
  State<_Overview> createState() => _OverviewState();
}

class _OverviewState extends State<_Overview> {
  Map? _data;
  List? _tasks;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final key = widget.module['key'];
    try {
      final q = {if (widget.projectId != null) 'project_id': widget.projectId};
      final d = await Api.instance.get('modules/$key/summary', q);
      List? tasks;
      if (d['timeline'] == true) tasks = (await Api.instance.get('m/$key/task', q))['records'];
      if (mounted) {
        setState(() {
          _data = d;
          _tasks = tasks;
        });
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
  }

  String _fmt(dynamic v, String f) => switch (f) {
    'money' => fmtMoney(toNum(v), AppState.instance.currency),
    'percent' => '${fmtNum(toNum(v), 0)}%',
    'number' => fmtNum(toNum(v), toNum(v) % 1 == 0 ? 0 : 2),
    _ => '${v ?? ''}',
  };

  @override
  Widget build(BuildContext context) {
    if (_error != null) return EmptyState(icon: Icons.error_outline, title: 'Could not load', text: _error!);
    final d = _data;
    if (d == null) return const Loader();
    final cards = d['cards'] as List;
    return PageBody(
      children: [
        Text(widget.module['description'], style: const TextStyle(color: Colors.black54)),
        const SizedBox(height: 12),
        LayoutBuilder(
          builder: (context, c) {
            final cols = c.maxWidth > 900 ? 4 : (c.maxWidth > 560 ? 2 : 1);
            final w = (c.maxWidth - (cols - 1) * 8) / cols;
            return Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                for (final card in cards)
                  SizedBox(
                    width: w,
                    child: Card(
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(card['label'], style: const TextStyle(color: Colors.black54, fontSize: 12)),
                            const SizedBox(height: 4),
                            Text(
                              _fmt(card['value'], card['format']),
                              style: TextStyle(
                                fontSize: 22,
                                fontWeight: FontWeight.w600,
                                color: switch (card['tone']) {
                                  'bad' => Colors.red.shade700,
                                  'warn' => Colors.orange.shade800,
                                  'good' => Colors.green.shade700,
                                  _ => null,
                                },
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
              ],
            );
          },
        ),
        if (_tasks != null && _tasks!.isNotEmpty) ...[
          const SizedBox(height: 16),
          const SectionTitle('Timeline'),
          Card(child: Padding(padding: const EdgeInsets.all(12), child: Timeline(tasks: _tasks!))),
        ],
        for (final t in d['tables'] as List) ...[
          const SizedBox(height: 16),
          SectionTitle(t['title']),
          if ((t['rows'] as List).isEmpty)
            const Card(child: Padding(padding: EdgeInsets.all(16), child: Text('Nothing yet.', style: TextStyle(color: Colors.black54))))
          else
            Card(
              child: SingleChildScrollView(
                scrollDirection: Axis.horizontal,
                child: DataTable(
                  headingRowHeight: 40,
                  dataRowMinHeight: 36,
                  dataRowMaxHeight: 44,
                  columns: [
                    for (var i = 0; i < (t['columns'] as List).length; i++)
                      DataColumn(label: Text(t['columns'][i]), numeric: ['money', 'number'].contains(t['formats'][i])),
                  ],
                  rows: [
                    for (final r in t['rows'] as List)
                      DataRow(
                        cells: [
                          for (var i = 0; i < (r as List).length; i++)
                            DataCell(
                              t['formats'][i] == 'flag'
                                  ? Pill('${r[i]}', color: r[i] == 'OK' ? Colors.green.shade700 : Colors.red.shade700)
                                  : Text(_fmt(r[i], t['formats'][i])),
                            ),
                        ],
                      ),
                  ],
                ),
              ),
            ),
        ],
      ],
    );
  }
}

/// A simple bar timeline of activities (planning module).
class Timeline extends StatelessWidget {
  final List tasks;
  const Timeline({super.key, required this.tasks});

  @override
  Widget build(BuildContext context) {
    final rows = [
      for (final t in tasks)
        if (DateTime.tryParse('${t['data']['start']}') != null && DateTime.tryParse('${t['data']['finish']}') != null)
          (t, DateTime.parse(t['data']['start']), DateTime.parse(t['data']['finish'])),
    ]..sort((a, b) => a.$2.compareTo(b.$2));
    if (rows.isEmpty) return const SizedBox.shrink();
    final start = rows.map((r) => r.$2).reduce((a, b) => a.isBefore(b) ? a : b);
    final end = rows.map((r) => r.$3).reduce((a, b) => a.isAfter(b) ? a : b);
    final span = end.difference(start).inDays.clamp(1, 100000);
    final today = DateTime.now();
    return LayoutBuilder(
      builder: (context, c) {
        final labelW = c.maxWidth > 700 ? 240.0 : 130.0;
        final barW = c.maxWidth - labelW - 8;
        double x(DateTime d) => (d.difference(start).inDays / span).clamp(0.0, 1.0) * barW;
        return Column(
          children: [
            Row(
              children: [
                SizedBox(width: labelW),
                const SizedBox(width: 8),
                SizedBox(
                  width: barW,
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Text(DateFormat('d MMM yy').format(start), style: const TextStyle(fontSize: 11, color: Colors.black54)),
                      Text(DateFormat('d MMM yy').format(end), style: const TextStyle(fontSize: 11, color: Colors.black54)),
                    ],
                  ),
                ),
              ],
            ),
            for (final (t, s, f) in rows)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 3),
                child: Row(
                  children: [
                    SizedBox(
                      width: labelW,
                      child: Text(
                        '${t['title']}${t['project_name'] != null ? ' · ${t['project_name']}' : ''}',
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(fontSize: 12),
                      ),
                    ),
                    const SizedBox(width: 8),
                    SizedBox(
                      width: barW,
                      height: 18,
                      child: Stack(
                        children: [
                          if (!today.isBefore(start) && !today.isAfter(end))
                            Positioned(left: x(today), top: 0, bottom: 0, child: Container(width: 1.5, color: accent)),
                          Positioned(
                            left: x(s),
                            width: (x(f) - x(s)).clamp(4.0, barW),
                            top: 2,
                            bottom: 2,
                            child: Container(
                              decoration: BoxDecoration(
                                color: (t['status'] == 'Delayed' ? Colors.red : brand).withValues(alpha: .18),
                                borderRadius: BorderRadius.circular(4),
                              ),
                              alignment: Alignment.centerLeft,
                              child: FractionallySizedBox(
                                widthFactor: (toNum(t['data']['progress']) / 100).clamp(0.0, 1.0).toDouble(),
                                heightFactor: 1,
                                child: Container(
                                  decoration: BoxDecoration(
                                    color: t['status'] == 'Delayed' ? Colors.red.shade400 : brand,
                                    borderRadius: BorderRadius.circular(4),
                                  ),
                                ),
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
          ],
        );
      },
    );
  }
}

// ---------------- Record list ----------------

class _RecordList extends StatefulWidget {
  final Map module;
  final Map type;
  final int? projectId;
  final List projects;
  final VoidCallback onChanged;
  const _RecordList({super.key, required this.module, required this.type, this.projectId, required this.projects, required this.onChanged});
  @override
  State<_RecordList> createState() => _RecordListState();
}

class _RecordListState extends State<_RecordList> {
  List? _records;
  String? _error;
  String _q = '';

  String get _path => 'm/${widget.module['key']}/${widget.type['key']}';
  List get _fields => widget.type['fields'] as List;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final r = await Api.instance.get(_path, {if (widget.projectId != null && widget.type['project'] == true) 'project_id': widget.projectId});
      if (mounted) setState(() => _records = r['records']);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
  }

  String _cell(Map r, Map f) {
    final v = r['display'][f['key']];
    if (v == null || '$v'.isEmpty) return '';
    return switch (f['type']) {
      'money' => fmtMoney(toNum(v), AppState.instance.currency),
      'number' => fmtNum(toNum(v), toNum(v) % 1 == 0 ? 0 : 2),
      'percent' => '${fmtNum(toNum(v), 0)}%',
      'date' => fmtDate('$v'),
      _ => '$v',
    };
  }

  Color _statusColor(String? s) => switch (s) {
    'Approved' || 'Delivered' || 'Paid' || 'Done' || 'Closed' || 'Completed' || 'Certified' => Colors.green.shade700,
    'Rejected' || 'Cancelled' || 'Delayed' => Colors.red.shade700,
    'Pending' || 'Requested' || 'Submitted' || 'Open' || 'Draft' => Colors.orange.shade800,
    _ => brand,
  };

  Future<void> _open(Map r, String field) async {
    final res = await guard(context, () => Api.instance.get('records/${r['id']}/files/$field/link'));
    if (res != null) await launchUrl(Uri.parse(res['url']), webOnlyWindowName: '_blank');
  }

  Future<void> _setStatus(Map r, String status) async {
    final ok = await guard(context, () => Api.instance.patch('records/${r['id']}/status', {'status': status}), success: 'Marked $status');
    if (ok != null) widget.onChanged();
  }

  Future<void> _delete(Map r) async {
    final yes = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: Text('Delete this ${(widget.type['name'] as String).toLowerCase()}?'),
        content: Text(r['title'] ?? ''),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Delete')),
        ],
      ),
    );
    if (yes != true || !mounted) return;
    try {
      await Api.instance.delete('records/${r['id']}');
      if (mounted) toast(context, 'Deleted');
      widget.onChanged();
    } on ApiException catch (e) {
      if (mounted) toast(context, e.message, error: true);
    }
  }

  Future<void> _edit([Map? r]) async {
    final saved = await showDialog<bool>(
      context: context,
      builder: (_) => RecordForm(module: widget.module, type: widget.type, record: r, projects: widget.projects, projectId: widget.projectId),
    );
    if (saved == true) widget.onChanged();
  }

  @override
  Widget build(BuildContext context) {
    if (_error != null) return EmptyState(icon: Icons.error_outline, title: 'Could not load', text: _error!);
    final all = _records;
    if (all == null) return const Loader();
    final t = widget.type;
    final canWrite = t['can_write'] == true && AppState.instance.canWrite;
    final statuses = (t['statuses'] as List).cast<String>();
    final list = _q.isEmpty
        ? all
        : all.where((r) => (r['display'] as Map).values.any((v) => '$v'.toLowerCase().contains(_q)) || '${r['project_name']}'.toLowerCase().contains(_q)).toList();
    final cols = _fields.where((f) => f['list'] == true).toList();
    final wide = MediaQuery.sizeOf(context).width >= 900;

    final header = Padding(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
      child: Row(
        children: [
          Expanded(
            child: TextField(
              decoration: const InputDecoration(prefixIcon: Icon(Icons.search), hintText: 'Search', isDense: true),
              onChanged: (v) => setState(() => _q = v.trim().toLowerCase()),
            ),
          ),
          const SizedBox(width: 12),
          if (canWrite) FilledButton.icon(onPressed: () => _edit(), icon: const Icon(Icons.add), label: Text('Add ${(t['name'] as String).toLowerCase()}')),
        ],
      ),
    );

    if (all.isEmpty) {
      return Column(
        children: [
          header,
          Expanded(
            child: EmptyState(
              icon: Icons.inbox_outlined,
              title: 'No ${(t['plural'] as String).toLowerCase()} yet',
              text: canWrite ? 'Add the first one with the button above.' : 'Nothing has been added yet.',
            ),
          ),
        ],
      );
    }

    Widget actions(Map r) => PopupMenuButton<String>(
      tooltip: 'Actions',
      onSelected: (v) {
        if (v == 'edit') _edit(r);
        if (v == 'delete') _delete(r);
        if (v.startsWith('s:')) _setStatus(r, v.substring(2));
        if (v.startsWith('f:')) _open(r, v.substring(2));
      },
      itemBuilder: (_) => [
        for (final f in _fields)
          if (f['type'] == 'file' && r['display'][f['key']] != null) PopupMenuItem(value: 'f:${f['key']}', child: Text('Open ${f['label'].toString().toLowerCase()}')),
        if (canWrite) const PopupMenuItem(value: 'edit', child: Text('Edit')),
        if (t['can_approve'] == true && AppState.instance.canWrite)
          for (final s in statuses)
            if (s != r['status']) PopupMenuItem(value: 's:$s', child: Text('Mark as $s')),
        if (canWrite) const PopupMenuItem(value: 'delete', child: Text('Delete')),
      ],
    );

    final body = wide
        ? SingleChildScrollView(
            padding: const EdgeInsets.all(16),
            child: Card(
              child: SingleChildScrollView(
                scrollDirection: Axis.horizontal,
                child: DataTable(
                  headingRowHeight: 40,
                  showCheckboxColumn: false,
                  columns: [
                    if (t['project'] == true && widget.projectId == null) const DataColumn(label: Text('Site')),
                    for (final f in cols) DataColumn(label: Text(f['label']), numeric: ['money', 'number', 'percent'].contains(f['type'])),
                    if (statuses.isNotEmpty) const DataColumn(label: Text('Status')),
                    const DataColumn(label: Text('')),
                  ],
                  rows: [
                    for (final r in list)
                      DataRow(
                        onSelectChanged: canWrite ? (_) => _edit(r) : null,
                        cells: [
                          if (t['project'] == true && widget.projectId == null) DataCell(Text(r['project_name'] ?? '')),
                          for (final f in cols)
                            DataCell(
                              f['type'] == 'file' && r['display'][f['key']] != null
                                  ? TextButton.icon(onPressed: () => _open(r, f['key']), icon: const Icon(Icons.attach_file, size: 16), label: Text(_cell(r, f)))
                                  : ConstrainedBox(constraints: const BoxConstraints(maxWidth: 260), child: Text(_cell(r, f), overflow: TextOverflow.ellipsis)),
                            ),
                          if (statuses.isNotEmpty) DataCell(Pill(r['status'] ?? '', color: _statusColor(r['status']))),
                          DataCell(actions(r)),
                        ],
                      ),
                  ],
                ),
              ),
            ),
          )
        : ListView.separated(
            padding: const EdgeInsets.all(12),
            itemCount: list.length,
            separatorBuilder: (_, _) => const SizedBox(height: 6),
            itemBuilder: (_, i) {
              final r = list[i];
              final rest = cols.where((f) => f['key'] != t['title']).map((f) => _cell(r, f)).where((s) => s.isNotEmpty).join(' · ');
              return Card(
                child: ListTile(
                  onTap: canWrite ? () => _edit(r) : null,
                  title: Text(r['title'] ?? '—'),
                  subtitle: Text([if (r['project_name'] != null && widget.projectId == null) r['project_name'], rest].join(' · ')),
                  trailing: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      if (statuses.isNotEmpty) Pill(r['status'] ?? '', color: _statusColor(r['status'])),
                      actions(r),
                    ],
                  ),
                ),
              );
            },
          );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        header,
        Expanded(child: body),
      ],
    );
  }
}

// ---------------- Add / edit form ----------------

class RecordForm extends StatefulWidget {
  final Map module;
  final Map type;
  final Map? record;
  final List projects;
  final int? projectId;
  const RecordForm({super.key, required this.module, required this.type, this.record, required this.projects, this.projectId});
  @override
  State<RecordForm> createState() => _RecordFormState();
}

class _RecordFormState extends State<RecordForm> {
  final _form = GlobalKey<FormState>();
  final Map<String, dynamic> _values = {};
  final Map<String, PlatformFile> _files = {};
  final Map<String, List> _options = {};
  List _users = [];
  int? _projectId;
  bool _busy = false;
  Map<String, dynamic> _errors = {};

  List get _fields => widget.type['fields'] as List;

  @override
  void initState() {
    super.initState();
    final r = widget.record;
    _projectId = r?['project_id'] ?? widget.projectId ?? (widget.projects.length == 1 ? widget.projects.first['id'] : null);
    for (final f in _fields) {
      final v = r?['data'][f['key']];
      _values[f['key']] = v ?? (f['type'] == 'date' && r == null ? DateFormat('yyyy-MM-dd').format(DateTime.now()) : null);
    }
    for (final f in _fields) {
      if (f['type'] == 'ref') {
        final parts = (f['ref'] as String).split('.');
        Api.instance.get('m/${parts[0]}/${parts[1]}/options').then((o) => mounted ? setState(() => _options[f['key']] = o) : null).catchError((_) => null);
      }
    }
    if (_fields.any((f) => f['type'] == 'user')) {
      Api.instance.get('team').then((t) => mounted ? setState(() => _users = t['users']) : null).catchError((_) => null);
    }
  }

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _errors = {};
    });
    final fields = <String, String>{
      if (widget.type['project'] == true && _projectId != null) 'project_id': '$_projectId',
      for (final f in _fields)
        if (f['type'] != 'file' && _values[f['key']] != null && '${_values[f['key']]}'.isNotEmpty) f['key']: '${_values[f['key']]}',
    };
    final files = [
      for (final e in _files.entries) (e.key, e.value.name, await e.value.readAsBytes()),
    ];
    final base = 'm/${widget.module['key']}/${widget.type['key']}';
    try {
      await Api.instance.upload(widget.record == null ? base : '$base/${widget.record!['id']}', fields, files);
      if (mounted) Navigator.pop(context, true);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _errors = e.fieldErrors;
      });
      if (e.fieldErrors.isEmpty) toast(context, e.message, error: true);
    }
  }

  String? _err(String k) {
    final e = _errors[k];
    return e is List && e.isNotEmpty ? '${e.first}' : null;
  }

  Widget _field(Map f) {
    final k = f['key'] as String;
    final label = '${f['label']}${f['required'] == true ? ' *' : ''}';
    String? req(String? v) => f['required'] == true && (v == null || v.trim().isEmpty) ? 'Required' : null;
    final deco = InputDecoration(labelText: label, errorText: _err(k));
    switch (f['type']) {
      case 'select':
        final opts = (f['options'] as List).cast<String>();
        return DropdownButtonFormField<String>(
          initialValue: opts.contains(_values[k]) ? _values[k] : null,
          decoration: deco,
          items: [for (final o in opts) DropdownMenuItem(value: o, child: Text(o))],
          onChanged: (v) => _values[k] = v,
          validator: (v) => req(v),
        );
      case 'ref':
        final opts = _options[k] ?? [];
        final cur = int.tryParse('${_values[k] ?? ''}');
        return DropdownButtonFormField<int>(
          initialValue: opts.any((o) => o['id'] == cur) ? cur : null,
          decoration: deco.copyWith(helperText: opts.isEmpty ? 'Add some first in their own tab.' : null),
          isExpanded: true,
          items: [for (final o in opts) DropdownMenuItem(value: o['id'] as int, child: Text('${o['title']}', overflow: TextOverflow.ellipsis))],
          onChanged: (v) => _values[k] = v,
          validator: (v) => f['required'] == true && v == null ? 'Required' : null,
        );
      case 'user':
        final cur = int.tryParse('${_values[k] ?? ''}');
        return DropdownButtonFormField<int?>(
          initialValue: _users.any((u) => u['id'] == cur) ? cur : null,
          decoration: deco,
          isExpanded: true,
          items: [
            const DropdownMenuItem(value: null, child: Text('—')),
            for (final u in _users) DropdownMenuItem(value: u['id'] as int, child: Text('${u['name']} · ${u['role_name']}')),
          ],
          onChanged: (v) => _values[k] = v,
        );
      case 'date':
        final ctrl = TextEditingController(text: _values[k] == null ? '' : fmtDate('${_values[k]}'));
        return TextFormField(
          controller: ctrl,
          readOnly: true,
          decoration: deco.copyWith(suffixIcon: const Icon(Icons.calendar_today, size: 18)),
          validator: (_) => req(_values[k]?.toString()),
          onTap: () async {
            final init = DateTime.tryParse('${_values[k]}') ?? DateTime.now();
            final d = await showDatePicker(context: context, initialDate: init, firstDate: DateTime(2015), lastDate: DateTime(2040));
            if (d != null) setState(() => _values[k] = DateFormat('yyyy-MM-dd').format(d));
          },
        );
      case 'file':
        final current = _files[k]?.name ?? widget.record?['display'][k];
        return Padding(
          padding: const EdgeInsets.only(top: 8),
          child: Row(
            children: [
              Expanded(
                child: Text(
                  current != null ? '$label: $current' : '$label: none',
                  style: TextStyle(color: _err(k) != null ? Colors.red.shade700 : null),
                ),
              ),
              OutlinedButton.icon(
                icon: const Icon(Icons.attach_file),
                label: Text(current != null ? 'Replace' : 'Attach'),
                onPressed: () async {
                  final picked = await FilePicker.pickFiles();
                  if (picked.isNotEmpty) setState(() => _files[k] = picked.first);
                },
              ),
            ],
          ),
        );
      default:
        final numeric = ['number', 'money', 'percent'].contains(f['type']);
        return TextFormField(
          initialValue: _values[k] == null ? '' : (numeric ? fmtPlain(toNum(_values[k])) : '${_values[k]}'),
          decoration: deco.copyWith(suffixText: f['type'] == 'percent' ? '%' : null),
          maxLines: f['type'] == 'textarea' ? 3 : 1,
          keyboardType: numeric ? const TextInputType.numberWithOptions(decimal: true) : null,
          onChanged: (v) => _values[k] = v.trim(),
          validator: (v) {
            final r = req(v);
            if (r != null) return r;
            if (numeric && v != null && v.trim().isNotEmpty && num.tryParse(v.trim()) == null) return 'Enter a number';
            return null;
          },
        );
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = widget.type;
    return AlertDialog(
      title: Text('${widget.record == null ? 'Add' : 'Edit'} ${(t['name'] as String).toLowerCase()}'),
      content: SizedBox(
        width: 480,
        child: Form(
          key: _form,
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                if (t['project'] == true)
                  DropdownButtonFormField<int>(
                    initialValue: _projectId,
                    decoration: InputDecoration(labelText: 'Site *', errorText: _err('project_id')),
                    isExpanded: true,
                    items: [for (final p in widget.projects) DropdownMenuItem(value: p['id'] as int, child: Text(p['name']))],
                    onChanged: (v) => _projectId = v,
                    validator: (v) => v == null ? 'Required' : null,
                  ),
                for (final f in _fields) Padding(padding: const EdgeInsets.only(top: 8), child: _field(f)),
              ],
            ),
          ),
        ),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
        FilledButton(onPressed: _busy ? null : _save, child: Text(_busy ? 'Saving…' : 'Save')),
      ],
    );
  }
}

String fmtPlain(num v) => v % 1 == 0 ? v.toInt().toString() : v.toString();
