import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api.dart';
import '../state.dart';
import '../ui.dart';
import 'rates.dart';

/// Rate-analysis estimate for one site: what the BOQ needs in materials, labour and equipment.
class EstimateScreen extends StatefulWidget {
  final int projectId;
  const EstimateScreen({super.key, required this.projectId});
  @override
  State<EstimateScreen> createState() => _EstimateScreenState();
}

class _EstimateScreenState extends State<EstimateScreen> {
  Map<String, dynamic>? _d;
  final Set<int> _open = {};

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final d = await guard(context, () => Api.instance.get('projects/${widget.projectId}/estimate'));
    if (mounted && d != null) setState(() => _d = d);
  }

  bool get _canEdit => AppState.instance.can('manage_boq') && AppState.instance.canWrite;

  Future<void> _setAnalysis(Map item, String? key) async {
    final r = await guard<dynamic>(context, () => Api.instance.put('boq/${item['id']}/analysis', {'analysis_key': key}));
    if (r != null) _load();
  }

  Future<void> _export() async {
    final r = await guard<dynamic>(context, () => Api.instance.get('projects/${widget.projectId}/estimate/export-link'));
    if (r != null) await launchUrl(Uri.parse(r['url']), webOnlyWindowName: '_self');
  }

  Color _typeColor(String t) => switch (t) { 'labour' => accent, 'equipment' => Colors.purple.shade400, _ => brand };

  @override
  Widget build(BuildContext context) {
    final d = _d;
    if (d == null) return const Loader();
    final items = (d['items'] as List).cast<Map>();
    final costs = d['with_costs'] == true;
    final t = Map<String, dynamic>.from(d['totals']);
    final names = Map<String, dynamic>.from(d['resource_names']);
    final templates = (d['templates'] as List).cast<Map>();

    if (items.isEmpty) {
      return const EmptyState(
        icon: Icons.calculate_outlined,
        title: 'No BOQ to estimate yet',
        text: 'Add or import the BOQ in the BOQ tab. Each item is then broken into materials, labour and equipment here.',
      );
    }

    return RefreshIndicator(
      onRefresh: _load,
      child: PageBody(maxWidth: 1200, children: [
        Wrap(spacing: 8, runSpacing: 8, alignment: WrapAlignment.end, children: [
          if (AppState.instance.can('view_rates'))
            OutlinedButton.icon(
              onPressed: () async {
                await Navigator.of(context).push(MaterialPageRoute(builder: (_) => Scaffold(appBar: AppBar(title: const Text('Material & labour rates')), body: const RatesScreen())));
                _load();
              },
              icon: const Icon(Icons.price_change_outlined),
              label: const Text('Edit rates'),
            ),
          OutlinedButton.icon(onPressed: _export, icon: const Icon(Icons.download), label: const Text('Export estimate')),
        ]),
        const SizedBox(height: 12),
        if (costs)
          LayoutBuilder(builder: (context, c) {
            final n = c.maxWidth > 900 ? 3 : (c.maxWidth > 560 ? 2 : 1);
            final w = (c.maxWidth - 8 * (n - 1)) / n;
            final margin = t['margin_pct'];
            return Wrap(spacing: 8, runSpacing: 8, children: [
              SizedBox(width: w, child: StatTile(label: 'Materials', value: fmtMoney(toNum(t['material'])), icon: Icons.inventory_2_outlined)),
              SizedBox(width: w, child: StatTile(label: 'Labour', value: fmtMoney(toNum(t['labour'])), icon: Icons.engineering_outlined)),
              SizedBox(width: w, child: StatTile(label: 'Equipment', value: fmtMoney(toNum(t['equipment'])), icon: Icons.precision_manufacturing_outlined)),
              SizedBox(width: w, child: StatTile(label: 'Estimated cost', value: fmtMoney(toNum(t['total'])), icon: Icons.calculate_outlined)),
              SizedBox(width: w, child: StatTile(label: 'BOQ value of these items', value: fmtMoney(toNum(t['boq_amount_analysed'])), icon: Icons.request_quote_outlined)),
              SizedBox(
                width: w,
                child: StatTile(
                  label: 'Margin before overheads',
                  value: margin == null ? '-' : '$margin%',
                  icon: toNum(margin) < 0 ? Icons.trending_down : Icons.trending_up,
                ),
              ),
            ]);
          }),
        if ((t['not_analysed'] ?? 0) > 0)
          Padding(
            padding: const EdgeInsets.only(top: 8),
            child: Text('${t['not_analysed']} item${t['not_analysed'] == 1 ? ' is' : 's are'} not estimated (for example lump sums). ${_canEdit ? 'Pick an analysis for them below.' : ''}',
                style: TextStyle(color: Colors.orange.shade800)),
          ),
        const SizedBox(height: 16),
        const SectionTitle('Materials, labour and equipment needed'),
        Card(
          clipBehavior: Clip.antiAlias,
          child: LayoutBuilder(
            builder: (context, box) => SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: ConstrainedBox(
                constraints: BoxConstraints(minWidth: box.maxWidth),
                child: DataTable(
                  headingRowHeight: 40,
                  columns: [
                    const DataColumn(label: Text('Resource')),
                    const DataColumn(label: Text('Quantity'), numeric: true),
                    const DataColumn(label: Text('Unit')),
                    if (costs) const DataColumn(label: Text('Rate'), numeric: true),
                    if (costs) const DataColumn(label: Text('Cost'), numeric: true),
                  ],
                  rows: [
                    for (final r in d['resources'] as List)
                      DataRow(cells: [
                        DataCell(Row(mainAxisSize: MainAxisSize.min, children: [
                          Container(width: 8, height: 8, decoration: BoxDecoration(color: _typeColor(r['type']), shape: BoxShape.circle)),
                          const SizedBox(width: 8),
                          Text(r['name']),
                        ])),
                        DataCell(Text(fmtNum(toNum(r['qty']), r['unit'] == 'nos' || r['unit'] == 'bag' ? 0 : 2))),
                        DataCell(Text(r['unit'])),
                        if (costs) DataCell(Text(fmtNum(toNum(r['rate'])))),
                        if (costs) DataCell(Text(fmtMoney(toNum(r['cost'])).replaceAll('.00', ''))),
                      ]),
                  ],
                ),
              ),
            ),
          ),
        ),
        const SizedBox(height: 16),
        SectionTitle('Item-wise estimate', trailing: Text('Tap an item for its breakdown', style: TextStyle(color: Colors.grey.shade600, fontSize: 12))),
        Card(
          child: Column(children: [
            for (final i in items) ...[
              ListTile(
                onTap: () => setState(() => _open.contains(i['id']) ? _open.remove(i['id']) : _open.add(i['id'])),
                title: Text('${i['item_no'] ?? ''} ${i['description']}'.trim(), maxLines: 2, overflow: TextOverflow.ellipsis),
                subtitle: Wrap(spacing: 8, crossAxisAlignment: WrapCrossAlignment.center, children: [
                  Text('${fmtNum(toNum(i['quantity']), 3)} ${i['unit']}'),
                  if (i['analysis_problem'] != null)
                    Pill(i['analysis_problem'], color: Colors.red.shade700)
                  else if (i['analysis_name'] != null)
                    Pill(i['analysis_name'] + (i['analysis_auto'] == true ? ' · auto' : ''))
                  else
                    Pill('Not estimated', color: Colors.grey.shade700),
                ]),
                trailing: costs && i['analysis_name'] != null && i['analysis_problem'] == null
                    ? Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.end, children: [
                        Text(fmtMoney(toNum(i['total_cost'])).replaceAll('.00', ''), style: const TextStyle(fontWeight: FontWeight.w600)),
                        if (i['margin_pct'] != null)
                          Text('${fmtNum(toNum(i['cost_per_unit']))}/${i['unit']} · ${i['margin_pct']}%',
                              style: TextStyle(fontSize: 12, color: toNum(i['margin_pct']) < 0 ? Colors.red.shade700 : Colors.green.shade700)),
                      ])
                    : null,
              ),
              if (_open.contains(i['id']))
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                    if (_canEdit)
                      DropdownButtonFormField<String>(
                        isExpanded: true,
                        initialValue: i['analysis_auto'] == true ? '' : (i['analysis_key'] ?? 'none'),
                        decoration: const InputDecoration(labelText: 'Analysis used'),
                        items: [
                          DropdownMenuItem(value: '', child: Text('Automatic${i['analysis_auto'] == true && i['analysis_name'] != null ? ' (${i['analysis_name']})' : ''}')),
                          for (final tpl in templates) DropdownMenuItem(value: tpl['key'] as String, child: Text('${tpl['name']} · per ${tpl['unit']}')),
                          const DropdownMenuItem(value: 'none', child: Text('Do not estimate this item')),
                        ],
                        onChanged: (v) => _setAnalysis(i, v == '' ? null : v),
                      ),
                    const SizedBox(height: 8),
                    if ((i['resources'] as List).isEmpty)
                      const Text('No breakdown for this item.', style: TextStyle(color: Colors.black54))
                    else
                      Table(
                        columnWidths: const {0: FlexColumnWidth(3), 1: FlexColumnWidth(2), 2: FlexColumnWidth(2)},
                        children: [
                          for (final r in i['resources'] as List)
                            TableRow(children: [
                              Padding(padding: const EdgeInsets.symmetric(vertical: 3), child: Text(names[r['key']]?['name'] ?? r['key'])),
                              Padding(padding: const EdgeInsets.symmetric(vertical: 3), child: Text('${fmtNum(toNum(r['qty']))} ${names[r['key']]?['unit'] ?? ''}', textAlign: TextAlign.right)),
                              Padding(
                                padding: const EdgeInsets.symmetric(vertical: 3),
                                child: Text(costs && r['cost'] != null ? fmtMoney(toNum(r['cost'])).replaceAll('.00', '') : '', textAlign: TextAlign.right),
                              ),
                            ]),
                        ],
                      ),
                    if (costs && i['analysis_name'] != null && i['analysis_problem'] == null)
                      Padding(
                        padding: const EdgeInsets.only(top: 6),
                        child: Text(
                          'Material ${fmtMoney(toNum(i['material_cost'])).replaceAll('.00', '')} · Labour ${fmtMoney(toNum(i['labour_cost'])).replaceAll('.00', '')}'
                          '${toNum(i['equipment_cost']) > 0 ? ' · Equipment ${fmtMoney(toNum(i['equipment_cost'])).replaceAll('.00', '')}' : ''}'
                          ' · BOQ rate ${fmtNum(toNum(i['rate']))}/${i['unit']}',
                          style: const TextStyle(fontSize: 12, color: Colors.black54),
                        ),
                      ),
                  ]),
                ),
              const Divider(height: 1),
            ],
          ]),
        ),
        const SizedBox(height: 8),
        Text(
          'Estimates use standard Indian site norms (cement, sand, aggregate, steel and labour per unit of work) and your company\'s rates. '
          'They do not include overheads, transport, taxes or contractor profit.',
          style: TextStyle(color: Colors.grey.shade700, fontSize: 12),
        ),
      ]),
    );
  }
}
