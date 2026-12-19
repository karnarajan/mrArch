import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api.dart';
import '../state.dart';
import '../ui.dart';

const boqUnits = ['cum', 'sqm', 'rmt', 'kg', 'MT', 'nos', 'bags', 'ls', 'cft', 'sqft', 'rft'];

class BoqScreen extends StatefulWidget {
  final int projectId;
  const BoqScreen({super.key, required this.projectId});
  @override
  State<BoqScreen> createState() => _BoqScreenState();
}

class _BoqScreenState extends State<BoqScreen> {
  Map<String, dynamic>? _data;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final d = await guard(context, () => Api.instance.get('projects/${widget.projectId}/boq'));
    if (mounted && d != null) setState(() => _data = d);
  }

  bool get _canEdit => AppState.instance.can('manage_boq') && AppState.instance.canWrite;

  Future<void> _edit([Map? item]) async {
    final no = TextEditingController(text: item?['item_no']);
    final section = TextEditingController(text: item?['section']);
    final desc = TextEditingController(text: item?['description']);
    final unit = TextEditingController(text: item?['unit'] ?? 'cum');
    final qty = TextEditingController(text: item == null ? '' : '${item['quantity']}');
    final rate = TextEditingController(text: item == null ? '' : '${item['rate'] ?? 0}');
    final sections = {
      for (final i in _data!['items'])
        if ((i['section'] ?? '').toString().isNotEmpty) i['section'] as String,
    }.toList();
    final ok = await formDialog(
      context,
      title: item == null ? 'Add BOQ item' : 'Edit BOQ item',
      body: (setState) => Column(
        children: [
          Row(
            children: [
              SizedBox(
                width: 110,
                child: TextFormField(
                  controller: no,
                  decoration: const InputDecoration(labelText: 'Item no'),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: TextFormField(
                  controller: section,
                  decoration: const InputDecoration(labelText: 'Section', hintText: 'e.g. Earthwork'),
                ),
              ),
            ],
          ),
          if (sections.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(top: 6),
              child: Wrap(
                spacing: 6,
                children: [for (final s in sections) ActionChip(label: Text(s), onPressed: () => section.text = s)],
              ),
            ),
          const SizedBox(height: 12),
          TextFormField(
            controller: desc,
            maxLines: 3,
            decoration: const InputDecoration(labelText: 'Description'),
            validator: required_,
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(
                child: Autocomplete<String>(
                  initialValue: TextEditingValue(text: unit.text),
                  optionsBuilder: (v) => boqUnits.where((u) => u.toLowerCase().startsWith(v.text.toLowerCase())),
                  onSelected: (v) => unit.text = v,
                  fieldViewBuilder: (context, c, focus, _) => TextFormField(
                    controller: c,
                    focusNode: focus,
                    decoration: const InputDecoration(labelText: 'Unit'),
                    validator: required_,
                    onChanged: (v) => unit.text = v,
                  ),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: TextFormField(
                  controller: qty,
                  keyboardType: const TextInputType.numberWithOptions(decimal: true),
                  decoration: const InputDecoration(labelText: 'Quantity'),
                  validator: required_,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: TextFormField(
                  controller: rate,
                  keyboardType: const TextInputType.numberWithOptions(decimal: true),
                  decoration: InputDecoration(labelText: 'Rate (${AppState.instance.currency})'),
                ),
              ),
            ],
          ),
        ],
      ),
      onSave: () async {
        final body = {
          'item_no': no.text.trim(),
          'section': section.text.trim(),
          'description': desc.text.trim(),
          'unit': unit.text.trim(),
          'quantity': num.tryParse(qty.text.replaceAll(',', '')) ?? 0,
          'rate': num.tryParse(rate.text.replaceAll(',', '')) ?? 0,
        };
        return await guard<dynamic>(
              context,
              () => item == null ? Api.instance.post('projects/${widget.projectId}/boq', body) : Api.instance.put('boq/${item['id']}', body),
            ) !=
            null;
      },
    );
    if (ok) _load();
  }

  Future<void> _delete(Map item) async {
    final r = await guard<dynamic>(context, () => Api.instance.delete('boq/${item['id']}'), success: 'Item deleted');
    if (r != null) _load();
  }

  Future<void> _import() async {
    final picked = await FilePicker.pickFiles(type: FileType.custom, allowedExtensions: ['xlsx', 'csv', 'xls']);
    if (picked.isEmpty || !mounted) return;
    final file = picked.first;
    final bytes = await file.readAsBytes();
    if (!mounted) return;
    final hasItems = (_data!['items'] as List).isNotEmpty;
    String mode = 'append';
    if (hasItems) {
      final m = await showDialog<String>(
        context: context,
        builder: (c) => AlertDialog(
          title: const Text('Import BOQ'),
          content: const Text('This site already has BOQ items. Add the file\'s rows to them, or replace them?'),
          actions: [
            TextButton(onPressed: () => Navigator.pop(c), child: const Text('Cancel')),
            OutlinedButton(onPressed: () => Navigator.pop(c, 'replace'), child: const Text('Replace')),
            FilledButton(onPressed: () => Navigator.pop(c, 'append'), child: const Text('Add to BOQ')),
          ],
        ),
      );
      if (m == null) return;
      mode = m;
    }
    if (!mounted) return;
    final r = await guard<dynamic>(context, () => Api.instance.upload('projects/${widget.projectId}/boq/import', {'mode': mode}, [('file', file.name, bytes)]));
    if (r != null && mounted) {
      toast(context, '${r['imported']} items imported${r['sheet'] != null && r['sheet'] != 'CSV' ? ' from sheet "${r['sheet']}"' : ''}. See the Estimate tab for materials and labour.');
      _load();
    }
  }

  Future<void> _export() async {
    final r = await guard<dynamic>(context, () => Api.instance.get('projects/${widget.projectId}/boq/export-link'));
    if (r != null) await launchUrl(Uri.parse(r['url']), webOnlyWindowName: '_self');
  }

  void _csvHelp() {
    showDialog(
      context: context,
      builder: (c) => AlertDialog(
        title: const Text('Importing a BOQ'),
        content: const SizedBox(
          width: 480,
          child: SelectableText(
            'Upload your BOQ as an Excel workbook (.xlsx) or CSV. Mr. Arch finds the heading row on its own, even below title rows, and reads these columns in any order:\n\n'
            'Item No / Sl No, Description, Unit, Quantity / Qty, Rate\n\n'
            'Description, Unit and Quantity are needed. A row with only a description, such as "B. CONCRETE WORKS", starts a new section. '
            'Total rows are skipped, and quantities worked out by formulas are read as Excel shows them.\n\n'
            'Old .xls files: open them in Excel and save as .xlsx first.',
          ),
        ),
        actions: [
          TextButton.icon(
            onPressed: () => launchUrl(Uri.base.removeFragment().resolve('samples/sample-boq.xlsx'), webOnlyWindowName: '_self'),
            icon: const Icon(Icons.download),
            label: const Text('Sample Excel BOQ'),
          ),
          FilledButton(onPressed: () => Navigator.pop(c), child: const Text('OK')),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final d = _data;
    if (d == null) return const Loader();
    final items = (d['items'] as List).cast<Map>();
    final rates = d['with_rates'] == true;
    final grouped = <String, List<Map>>{};
    for (final i in items) {
      grouped.putIfAbsent((i['section'] ?? '').toString().isEmpty ? 'General' : i['section'], () => []).add(i);
    }
    final sectionTotals = {for (final s in d['sections'] as List) s['name']: s};

    return RefreshIndicator(
      onRefresh: _load,
      child: PageBody(
        maxWidth: 1200,
        children: [
          Wrap(
            spacing: 8,
            runSpacing: 8,
            alignment: WrapAlignment.end,
            children: [
              if (_canEdit) FilledButton.icon(onPressed: () => _edit(), icon: const Icon(Icons.add), label: const Text('Add item')),
              if (_canEdit) OutlinedButton.icon(onPressed: _import, icon: const Icon(Icons.upload_file), label: const Text('Import Excel / CSV')),
              OutlinedButton.icon(onPressed: items.isEmpty ? null : _export, icon: const Icon(Icons.download), label: const Text('Export CSV')),
              IconButton(tooltip: 'Excel format and sample file', onPressed: _csvHelp, icon: const Icon(Icons.help_outline)),
            ],
          ),
          const SizedBox(height: 12),
          if (items.isEmpty)
            EmptyState(
              icon: Icons.request_quote_outlined,
              title: 'No BOQ for this site yet',
              text: _canEdit ? 'Add items one by one, or import your BOQ from an Excel (.xlsx) or CSV file.' : 'Your project manager has not added the BOQ yet.',
            )
          else ...[
            if (rates)
              LayoutBuilder(
                builder: (context, c) {
                  final w = c.maxWidth > 700 ? (c.maxWidth - 16) / 3 : c.maxWidth;
                  return Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      SizedBox(
                        width: w,
                        child: StatTile(label: 'BOQ value', value: fmtMoney(toNum(d['total_amount'])), icon: Icons.request_quote_outlined),
                      ),
                      SizedBox(
                        width: w,
                        child: StatTile(label: 'Work done (value)', value: fmtMoney(toNum(d['executed_amount'])), icon: Icons.construction_outlined),
                      ),
                      SizedBox(
                        width: w,
                        child: StatTile(label: 'Progress', value: '${d['percent'] ?? 0}%', icon: Icons.timeline),
                      ),
                    ],
                  );
                },
              ),
            const SizedBox(height: 12),
            for (final entry in grouped.entries) ...[
              SectionTitle(
                entry.key,
                trailing: rates ? Text(fmtMoney(toNum(sectionTotals[entry.key]?['amount'])), style: const TextStyle(fontWeight: FontWeight.w600)) : null,
              ),
              Card(
                clipBehavior: Clip.antiAlias,
                child: LayoutBuilder(
                  builder: (context, box) => SingleChildScrollView(
                    scrollDirection: Axis.horizontal,
                    child: ConstrainedBox(
                      constraints: BoxConstraints(minWidth: box.maxWidth),
                      child: DataTable(
                        columnSpacing: 20,
                        headingRowHeight: 40,
                        dataRowMinHeight: 44,
                        dataRowMaxHeight: 72,
                        columns: [
                          const DataColumn(label: Text('No')),
                          const DataColumn(label: Text('Description')),
                          const DataColumn(label: Text('Unit')),
                          const DataColumn(label: Text('Qty'), numeric: true),
                          if (rates) const DataColumn(label: Text('Rate'), numeric: true),
                          if (rates) const DataColumn(label: Text('Amount'), numeric: true),
                          const DataColumn(label: Text('Done'), numeric: true),
                          const DataColumn(label: Text('Progress')),
                          if (_canEdit) const DataColumn(label: Text('')),
                        ],
                        rows: [
                          for (final i in entry.value)
                            DataRow(
                              cells: [
                                DataCell(Text(i['item_no'] ?? '')),
                                DataCell(
                                  ConstrainedBox(
                                    constraints: const BoxConstraints(maxWidth: 380),
                                    child: Text(i['description'], maxLines: 3, overflow: TextOverflow.ellipsis),
                                  ),
                                ),
                                DataCell(Text(i['unit'])),
                                DataCell(Text(fmtNum(toNum(i['quantity']), 3))),
                                if (rates) DataCell(Text(fmtNum(toNum(i['rate'])))),
                                if (rates) DataCell(Text(fmtNum(toNum(i['amount'])))),
                                DataCell(Text(fmtNum(toNum(i['executed_qty']), 3))),
                                DataCell(
                                  SizedBox(
                                    width: 110,
                                    child: Row(
                                      children: [
                                        Expanded(
                                          child: LinearProgressIndicator(
                                            value: toNum(i['percent']) / 100,
                                            minHeight: 6,
                                            borderRadius: BorderRadius.circular(3),
                                          ),
                                        ),
                                        const SizedBox(width: 6),
                                        Text('${i['percent']}%', style: const TextStyle(fontSize: 12)),
                                      ],
                                    ),
                                  ),
                                ),
                                if (_canEdit)
                                  DataCell(
                                    PopupMenuButton<String>(
                                      onSelected: (v) => v == 'edit' ? _edit(i) : _delete(i),
                                      itemBuilder: (_) => const [
                                        PopupMenuItem(value: 'edit', child: Text('Edit')),
                                        PopupMenuItem(value: 'delete', child: Text('Delete')),
                                      ],
                                    ),
                                  ),
                              ],
                            ),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
              const SizedBox(height: 8),
            ],
          ],
        ],
      ),
    );
  }
}
