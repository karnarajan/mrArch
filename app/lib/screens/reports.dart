import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../api.dart';
import '../state.dart';
import '../ui.dart';

const weatherOptions = {
  'sunny': ('Sunny', Icons.wb_sunny_outlined),
  'cloudy': ('Cloudy', Icons.cloud_outlined),
  'rain': ('Rain', Icons.water_drop_outlined),
  'heavy_rain': ('Heavy rain', Icons.thunderstorm_outlined),
  'windy': ('Windy', Icons.air),
};
const commonTrades = ['Mason', 'Helper', 'Carpenter', 'Bar bender', 'Electrician', 'Plumber', 'Painter', 'Welder'];

Color reportStatusColor(String s) => switch (s) {
  'approved' => Colors.green.shade700,
  'submitted' => brand,
  'returned' => Colors.red.shade700,
  _ => Colors.grey.shade700,
};

String today() => DateTime.now().toIso8601String().substring(0, 10);

/// Daily reports, for one site or (projectId null) for all sites.
class ReportsList extends StatefulWidget {
  final int? projectId;
  const ReportsList({super.key, this.projectId});
  @override
  State<ReportsList> createState() => _ReportsListState();
}

class _ReportsListState extends State<ReportsList> {
  List? _reports;
  List _projects = [];
  int? _project;
  String? _status;

  @override
  void initState() {
    super.initState();
    _project = widget.projectId;
    if (widget.projectId == null) {
      Api.instance.get('projects').then((p) => mounted ? setState(() => _projects = p) : null).catchError((_) => null);
    }
    _load();
  }

  Future<void> _load() async {
    final r = await guard(context, () => Api.instance.get('reports', {if (_project != null) 'project_id': _project, if (_status != null) 'status': _status}));
    if (mounted && r != null) setState(() => _reports = r);
  }

  Future<void> _open([Map? r]) async {
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => ReportEditor(reportId: r?['id'], projectId: _project, projects: _projects),
      ),
    );
    _load();
  }

  @override
  Widget build(BuildContext context) {
    final s = AppState.instance;
    final canWrite = s.can('write_dpr') && s.canWrite;
    return Scaffold(
      backgroundColor: Colors.transparent,
      floatingActionButton: canWrite
          ? FloatingActionButton.extended(onPressed: () => _open(), icon: const Icon(Icons.add), label: const Text('Daily report'))
          : null,
      body: RefreshIndicator(
        onRefresh: _load,
        child: PageBody(
          maxWidth: 900,
          children: [
            if (widget.projectId == null) const SectionTitle('Daily progress reports'),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                if (widget.projectId == null)
                  SizedBox(
                    width: 260,
                    child: DropdownButtonFormField<int?>(
                      initialValue: _project,
                      decoration: const InputDecoration(labelText: 'Site'),
                      items: [
                        const DropdownMenuItem(value: null, child: Text('All sites')),
                        for (final p in _projects) DropdownMenuItem(value: p['id'] as int, child: Text(p['name'])),
                      ],
                      onChanged: (v) {
                        _project = v;
                        _load();
                      },
                    ),
                  ),
                for (final st in [null, 'draft', 'submitted', 'approved', 'returned'])
                  ChoiceChip(
                    label: Text(st == null ? 'All' : '${st[0].toUpperCase()}${st.substring(1)}'),
                    selected: _status == st,
                    onSelected: (_) {
                      _status = st;
                      _load();
                    },
                  ),
              ],
            ),
            const SizedBox(height: 12),
            if (_reports == null)
              const Loader()
            else if (_reports!.isEmpty)
              EmptyState(icon: Icons.assignment_outlined, title: 'No daily reports yet', text: canWrite ? 'Tap "Daily report" to record today\'s work.' : null)
            else
              Card(
                child: Column(
                  children: [
                    for (final r in _reports!)
                      ListTile(
                        onTap: () => _open(r),
                        leading: CircleAvatar(
                          backgroundColor: reportStatusColor(r['status']).withValues(alpha: .1),
                          child: Icon(weatherOptions[r['weather']]?.$2 ?? Icons.assignment_outlined, color: reportStatusColor(r['status'])),
                        ),
                        title: Text('${fmtDate(r['report_date'], 'EEE, d MMM yyyy')}${widget.projectId == null ? ' · ${r['project_name']}' : ''}'),
                        subtitle: Text(
                          '${r['created_by_name'] ?? ''} · ${r['labour_total']} workers · ${r['photos_count'] ?? 0} photos\n${(r['work_done'] ?? '').toString().replaceAll('\n', ' ')}',
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                        ),
                        isThreeLine: true,
                        trailing: Pill(r['status_name'], color: reportStatusColor(r['status'])),
                      ),
                  ],
                ),
              ),
            const SizedBox(height: 72),
          ],
        ),
      ),
    );
  }
}

class ReportEditor extends StatefulWidget {
  final int? reportId;
  final int? projectId;
  final List projects;
  const ReportEditor({super.key, this.reportId, this.projectId, this.projects = const []});
  @override
  State<ReportEditor> createState() => _ReportEditorState();
}

class _LabourRow {
  final trade = TextEditingController();
  final count = TextEditingController();
}

class _ProgressRow {
  int? itemId;
  final qty = TextEditingController();
}

class _ReportEditorState extends State<ReportEditor> {
  final _form = GlobalKey<FormState>();
  Map<String, dynamic>? _report;
  List _projects = [];
  List _boq = [];
  int? _project;
  String _date = today();
  String? _weather;
  final _work = TextEditingController();
  final _materials = TextEditingController();
  final _equipment = TextEditingController();
  final _issues = TextEditingController();
  final List<_LabourRow> _labour = [];
  final List<_ProgressRow> _progress = [];
  bool _loading = true;
  bool _busy = false;

  bool get _isNew => _report == null;
  bool get _editable {
    final s = AppState.instance;
    if (!s.canWrite) return false;
    if (_isNew) return s.can('write_dpr');
    final mine = _report!['created_by'] == s.user?['id'];
    return ['draft', 'returned'].contains(_report!['status']) && ((mine && s.can('write_dpr')) || s.can('approve_dpr'));
  }

  @override
  void initState() {
    super.initState();
    _project = widget.projectId;
    _projects = widget.projects;
    _init();
  }

  Future<void> _init() async {
    try {
      if (widget.reportId != null) {
        _fill(await Api.instance.get('reports/${widget.reportId}'));
      } else {
        _labour.addAll([
          for (final t in ['Mason', 'Helper']) _LabourRow()..trade.text = t,
        ]);
      }
      if (_projects.isEmpty && _isNew && widget.projectId == null) _projects = await Api.instance.get('projects');
      await _loadBoq();
    } on ApiException catch (e) {
      if (mounted) toast(context, e.message, error: true);
    }
    if (mounted) setState(() => _loading = false);
  }

  Future<void> _loadBoq() async {
    if (_project == null) return;
    try {
      final b = await Api.instance.get('projects/$_project/boq');
      if (mounted) setState(() => _boq = b['items']);
    } catch (_) {}
  }

  void _fill(Map<String, dynamic> r) {
    _report = r;
    _project = r['project_id'];
    _date = r['report_date'];
    _weather = r['weather'];
    _work.text = r['work_done'] ?? '';
    _materials.text = r['materials'] ?? '';
    _equipment.text = r['equipment'] ?? '';
    _issues.text = r['issues'] ?? '';
    _labour
      ..clear()
      ..addAll([
        for (final l in r['labour'] ?? [])
          _LabourRow()
            ..trade.text = l['trade']
            ..count.text = '${l['count']}',
      ]);
    _progress
      ..clear()
      ..addAll([
        for (final p in r['progress'] ?? [])
          _ProgressRow()
            ..itemId = p['boq_item_id']
            ..qty.text = fmtNum(toNum(p['quantity']), 3).replaceAll(',', ''),
      ]);
  }

  Map<String, dynamic> _body() => {
    if (_isNew) 'project_id': _project,
    'report_date': _date,
    'weather': _weather,
    'work_done': _work.text.trim(),
    'materials': _materials.text.trim(),
    'equipment': _equipment.text.trim(),
    'issues': _issues.text.trim(),
    'labour': [
      for (final l in _labour)
        if (l.trade.text.trim().isNotEmpty && (int.tryParse(l.count.text) ?? 0) > 0) {'trade': l.trade.text.trim(), 'count': int.parse(l.count.text)},
    ],
    'progress': [
      for (final p in _progress)
        if (p.itemId != null && (num.tryParse(p.qty.text) ?? 0) > 0) {'boq_item_id': p.itemId, 'quantity': num.parse(p.qty.text)},
    ],
  };

  Future<bool> _save({bool quiet = false}) async {
    if (!_form.currentState!.validate()) return false;
    if (_project == null) {
      toast(context, 'Choose a site', error: true);
      return false;
    }
    setState(() => _busy = true);
    if (!mounted) return false;
    final r = await guard<dynamic>(
      context,
      () => _isNew ? Api.instance.post('reports', _body()) : Api.instance.put('reports/${_report!['id']}', _body()),
      success: quiet ? null : 'Saved',
    );
    if (mounted) setState(() => _busy = false);
    if (r == null) return false;
    setState(() => _fill(r));
    return true;
  }

  Future<void> _submit() async {
    if (!await _save(quiet: true)) return;
    if (!mounted) return;
    final r = await guard<dynamic>(context, () => Api.instance.post('reports/${_report!['id']}/submit'), success: 'Report submitted');
    if (r != null && mounted) Navigator.pop(context);
  }

  Future<void> _review(String action) async {
    final note = TextEditingController();
    final ok = await formDialog(
      context,
      title: action == 'approve' ? 'Approve report' : 'Return for changes',
      saveLabel: action == 'approve' ? 'Approve' : 'Return',
      body: (_) => TextFormField(
        controller: note,
        maxLines: 3,
        decoration: InputDecoration(labelText: action == 'approve' ? 'Note (optional)' : 'What needs fixing?'),
        validator: action == 'return' ? required_ : null,
      ),
      onSave: () async {
        final r = await guard<dynamic>(context, () => Api.instance.post('reports/${_report!['id']}/review', {'action': action, 'note': note.text.trim()}));
        if (r != null) setState(() => _fill(r));
        return r != null;
      },
    );
    if (ok && mounted) toast(context, action == 'approve' ? 'Approved' : 'Returned to the engineer');
  }

  Future<void> _addPhoto(ImageSource source) async {
    // Pick first: browsers only open the file picker straight after a tap.
    final picker = ImagePicker();
    final files = source == ImageSource.gallery
        ? await picker.pickMultiImage(maxWidth: 1600, maxHeight: 1600, imageQuality: 75)
        : [if (await picker.pickImage(source: source, maxWidth: 1600, maxHeight: 1600, imageQuality: 75) case final f?) f];
    if (files.isEmpty || !mounted) return;
    if (_isNew && !await _save(quiet: true)) return;
    if (!mounted) return;
    setState(() => _busy = true);
    var added = 0;
    for (final f in files) {
      final bytes = await f.readAsBytes();
      if (!mounted) return;
      final name = f.name.contains('.') ? f.name : '${f.name}.jpg';
      final r = await guard<dynamic>(context, () => Api.instance.upload('reports/${_report!['id']}/photos', {}, [('photo', name, bytes)]));
      if (r != null) added++;
      if (!mounted) return;
    }
    final fresh = await Api.instance.get('reports/${_report!['id']}');
    if (!mounted) return;
    setState(() {
      _report!['photos'] = fresh['photos'];
      _busy = false;
    });
    if (added > 0) toast(context, '$added photo${added == 1 ? '' : 's'} added');
  }

  Future<void> _deletePhoto(Map p) async {
    final r = await guard<dynamic>(context, () => Api.instance.delete('photos/${p['id']}'));
    if (r != null) setState(() => (_report!['photos'] as List).remove(p));
  }

  Future<void> _delete() async {
    final yes = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: const Text('Delete this draft?'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Delete')),
        ],
      ),
    );
    if (yes != true || !mounted) return;
    final r = await guard<dynamic>(context, () => Api.instance.delete('reports/${_report!['id']}'), success: 'Draft deleted');
    if (r != null && mounted) Navigator.pop(context);
  }

  Widget _section(String title, List<Widget> children, {Widget? trailing}) => Card(
    child: Padding(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(title, style: const TextStyle(fontWeight: FontWeight.w600)),
              ),
              if (trailing != null) trailing,
            ],
          ),
          const SizedBox(height: 12),
          ...children,
        ],
      ),
    ),
  );

  @override
  Widget build(BuildContext context) {
    final s = AppState.instance;
    final r = _report;
    final ed = _editable;
    final canReview = r != null && r['status'] == 'submitted' && s.can('approve_dpr') && s.canWrite;
    final siteName = r?['project_name'] ?? _projects.cast<Map?>().firstWhere((p) => p?['id'] == _project, orElse: () => null)?['name'];

    return Scaffold(
      appBar: AppBar(
        title: Text(_isNew ? 'New daily report' : 'Daily report · ${fmtDate(_date)}'),
        actions: [
          if (r != null)
            Padding(
              padding: const EdgeInsets.only(right: 12),
              child: Center(child: Pill(r['status_name'], color: reportStatusColor(r['status']))),
            ),
          if (r != null && r['status'] == 'draft' && ed) IconButton(tooltip: 'Delete draft', onPressed: _delete, icon: const Icon(Icons.delete_outline)),
        ],
      ),
      bottomNavigationBar: _loading || (!ed && !canReview)
          ? null
          : SafeArea(
              child: Padding(
                padding: const EdgeInsets.all(12),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.end,
                  children: [
                    if (canReview) ...[
                      OutlinedButton(onPressed: () => _review('return'), child: const Text('Return')),
                      const SizedBox(width: 8),
                      FilledButton.icon(onPressed: () => _review('approve'), icon: const Icon(Icons.check), label: const Text('Approve')),
                    ] else ...[
                      OutlinedButton(onPressed: _busy ? null : () => _save(), child: const Text('Save draft')),
                      const SizedBox(width: 8),
                      FilledButton.icon(onPressed: _busy ? null : _submit, icon: const Icon(Icons.send), label: const Text('Submit')),
                    ],
                  ],
                ),
              ),
            ),
      body: _loading
          ? const Loader()
          : Form(
              key: _form,
              child: PageBody(
                maxWidth: 820,
                children: [
                  if (r?['review_note'] != null && (r!['review_note'] as String).isNotEmpty)
                    Card(
                      color: reportStatusColor(r['status']).withValues(alpha: .08),
                      child: ListTile(
                        leading: Icon(Icons.comment_outlined, color: reportStatusColor(r['status'])),
                        title: Text(r['review_note']),
                        subtitle: Text('${r['reviewed_by_name'] ?? ''} · ${fmtDate(r['reviewed_at'], 'd MMM, h:mm a')}'),
                      ),
                    ),
                  _section('Site and day', [
                    if (_isNew && widget.projectId == null)
                      DropdownButtonFormField<int>(
                        initialValue: _project,
                        decoration: const InputDecoration(labelText: 'Site'),
                        items: [for (final p in _projects) DropdownMenuItem(value: p['id'] as int, child: Text(p['name']))],
                        validator: (v) => v == null ? 'Choose a site' : null,
                        onChanged: (v) {
                          setState(() {
                            _project = v;
                            _progress.clear();
                          });
                          _loadBoq();
                        },
                      )
                    else
                      Text(siteName ?? '', style: const TextStyle(fontSize: 16)),
                    const SizedBox(height: 12),
                    InkWell(
                      onTap: !ed
                          ? null
                          : () async {
                              final d = await showDatePicker(
                                context: context,
                                firstDate: DateTime(2020),
                                lastDate: DateTime.now(),
                                initialDate: DateTime.parse(_date),
                              );
                              if (d != null) setState(() => _date = d.toIso8601String().substring(0, 10));
                            },
                      child: InputDecorator(
                        decoration: const InputDecoration(labelText: 'Date', suffixIcon: Icon(Icons.calendar_today, size: 18)),
                        child: Text(fmtDate(_date, 'EEEE, d MMM yyyy')),
                      ),
                    ),
                    const SizedBox(height: 12),
                    Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: [
                        for (final w in weatherOptions.entries)
                          ChoiceChip(
                            avatar: Icon(w.value.$2, size: 18),
                            label: Text(w.value.$1),
                            selected: _weather == w.key,
                            onSelected: ed ? (v) => setState(() => _weather = v ? w.key : null) : null,
                          ),
                      ],
                    ),
                  ]),
                  const SizedBox(height: 12),
                  _section('Work done today', [
                    TextFormField(
                      controller: _work,
                      readOnly: !ed,
                      maxLines: 4,
                      decoration: const InputDecoration(hintText: 'e.g. Footing concrete for grid A1–A4 completed'),
                    ),
                  ]),
                  const SizedBox(height: 12),
                  _section(
                    'Labour on site · ${_labour.fold<int>(0, (a, l) => a + (int.tryParse(l.count.text) ?? 0))} workers',
                    [
                      for (final l in _labour)
                        Padding(
                          padding: const EdgeInsets.only(bottom: 8),
                          child: Row(
                            children: [
                              Expanded(
                                flex: 3,
                                child: TextFormField(
                                  controller: l.trade,
                                  readOnly: !ed,
                                  decoration: const InputDecoration(labelText: 'Trade'),
                                ),
                              ),
                              const SizedBox(width: 8),
                              Expanded(
                                flex: 2,
                                child: TextFormField(
                                  controller: l.count,
                                  readOnly: !ed,
                                  keyboardType: TextInputType.number,
                                  decoration: const InputDecoration(labelText: 'Workers'),
                                  onChanged: (_) => setState(() {}),
                                ),
                              ),
                              if (ed) IconButton(onPressed: () => setState(() => _labour.remove(l)), icon: const Icon(Icons.close)),
                            ],
                          ),
                        ),
                      if (_labour.isEmpty && !ed) const Text('No labour recorded', style: TextStyle(color: Colors.black54)),
                      if (ed)
                        Wrap(
                          spacing: 6,
                          runSpacing: 6,
                          children: [
                            for (final t in commonTrades.where((t) => !_labour.any((l) => l.trade.text == t)))
                              ActionChip(label: Text('+ $t'), onPressed: () => setState(() => _labour.add(_LabourRow()..trade.text = t))),
                          ],
                        ),
                    ],
                    trailing: ed
                        ? TextButton.icon(
                            onPressed: () => setState(() => _labour.add(_LabourRow())),
                            icon: const Icon(Icons.add),
                            label: const Text('Add trade'),
                          )
                        : null,
                  ),
                  const SizedBox(height: 12),
                  _section(
                    'BOQ progress (quantity done today)',
                    [
                      if (_boq.isEmpty)
                        const Text('This site has no BOQ yet. Add it in the site\'s BOQ tab to track quantities.', style: TextStyle(color: Colors.black54)),
                      for (final p in _progress)
                        Padding(
                          padding: const EdgeInsets.only(bottom: 8),
                          child: Row(
                            children: [
                              Expanded(
                                flex: 5,
                                child: DropdownButtonFormField<int>(
                                  isExpanded: true,
                                  initialValue: _boq.any((b) => b['id'] == p.itemId) ? p.itemId : null,
                                  decoration: const InputDecoration(labelText: 'BOQ item'),
                                  items: [
                                    for (final b in _boq)
                                      DropdownMenuItem(
                                        value: b['id'] as int,
                                        child: Text('${b['item_no'] ?? ''} ${b['description']} (${b['unit']})'.trim(), overflow: TextOverflow.ellipsis),
                                      ),
                                  ],
                                  onChanged: ed ? (v) => setState(() => p.itemId = v) : null,
                                ),
                              ),
                              const SizedBox(width: 8),
                              Expanded(
                                flex: 2,
                                child: TextFormField(
                                  controller: p.qty,
                                  readOnly: !ed,
                                  keyboardType: const TextInputType.numberWithOptions(decimal: true),
                                  decoration: InputDecoration(
                                    labelText: 'Qty',
                                    suffixText: _boq.cast<Map?>().firstWhere((b) => b?['id'] == p.itemId, orElse: () => null)?['unit'],
                                  ),
                                ),
                              ),
                              if (ed) IconButton(onPressed: () => setState(() => _progress.remove(p)), icon: const Icon(Icons.close)),
                            ],
                          ),
                        ),
                    ],
                    trailing: ed && _boq.isNotEmpty
                        ? TextButton.icon(
                            onPressed: () => setState(() => _progress.add(_ProgressRow())),
                            icon: const Icon(Icons.add),
                            label: const Text('Add item'),
                          )
                        : null,
                  ),
                  const SizedBox(height: 12),
                  _section('Materials, equipment and issues', [
                    TextFormField(
                      controller: _materials,
                      readOnly: !ed,
                      maxLines: 2,
                      decoration: const InputDecoration(labelText: 'Materials received or used'),
                    ),
                    const SizedBox(height: 12),
                    TextFormField(
                      controller: _equipment,
                      readOnly: !ed,
                      maxLines: 2,
                      decoration: const InputDecoration(labelText: 'Equipment on site'),
                    ),
                    const SizedBox(height: 12),
                    TextFormField(
                      controller: _issues,
                      readOnly: !ed,
                      maxLines: 2,
                      decoration: const InputDecoration(labelText: 'Issues, delays or safety notes'),
                    ),
                  ]),
                  const SizedBox(height: 12),
                  _section(
                    'Photos',
                    [
                      if ((r?['photos'] as List?)?.isEmpty ?? true)
                        Text(ed ? 'Add photos of today\'s work.' : 'No photos', style: const TextStyle(color: Colors.black54)),
                      if ((r?['photos'] as List?)?.isNotEmpty ?? false)
                        Wrap(
                          spacing: 8,
                          runSpacing: 8,
                          children: [
                            for (final p in r!['photos'] as List)
                              Stack(
                                children: [
                                  InkWell(
                                    onTap: () => showDialog(
                                      context: context,
                                      builder: (_) => Dialog(child: InteractiveViewer(child: Image.network(p['url']))),
                                    ),
                                    child: ClipRRect(
                                      borderRadius: BorderRadius.circular(8),
                                      child: Image.network(p['url'], width: 120, height: 120, fit: BoxFit.cover),
                                    ),
                                  ),
                                  if (ed)
                                    Positioned(
                                      right: 2,
                                      top: 2,
                                      child: IconButton.filledTonal(
                                        iconSize: 16,
                                        visualDensity: VisualDensity.compact,
                                        onPressed: () => _deletePhoto(p),
                                        icon: const Icon(Icons.close),
                                      ),
                                    ),
                                ],
                              ),
                          ],
                        ),
                    ],
                    trailing: ed
                        ? Wrap(
                            children: [
                              IconButton(
                                tooltip: 'Take photo',
                                onPressed: _busy ? null : () => _addPhoto(ImageSource.camera),
                                icon: const Icon(Icons.photo_camera_outlined),
                              ),
                              IconButton(
                                tooltip: 'Choose photos',
                                onPressed: _busy ? null : () => _addPhoto(ImageSource.gallery),
                                icon: const Icon(Icons.add_photo_alternate_outlined),
                              ),
                            ],
                          )
                        : null,
                  ),
                  if (r != null)
                    Padding(
                      padding: const EdgeInsets.all(8),
                      child: Text(
                        'By ${r['created_by_name'] ?? '-'}${r['submitted_at'] != null ? ' · submitted ${fmtDate(r['submitted_at'], 'd MMM, h:mm a')}' : ''}',
                        style: const TextStyle(color: Colors.black54, fontSize: 12),
                      ),
                    ),
                ],
              ),
            ),
    );
  }
}
