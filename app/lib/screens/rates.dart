import 'package:flutter/material.dart';

import '../api.dart';
import '../state.dart';
import '../ui.dart';

/// The company's prices for materials, labour and equipment, used by every estimate.
class RatesScreen extends StatefulWidget {
  const RatesScreen({super.key});
  @override
  State<RatesScreen> createState() => _RatesScreenState();
}

class _RatesScreenState extends State<RatesScreen> {
  List? _rows;
  final Map<String, TextEditingController> _c = {};
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final d = await guard(context, () => Api.instance.get('rates'));
    if (!mounted || d == null) return;
    setState(() {
      _rows = d['resources'];
      for (final r in _rows!) {
        _c[r['key']] = TextEditingController(text: _fmt(r['rate']));
      }
    });
  }

  String _fmt(dynamic v) {
    final n = toNum(v);
    return n == n.roundToDouble() ? n.toInt().toString() : n.toString();
  }

  Future<void> _save() async {
    setState(() => _busy = true);
    final rates = <String, dynamic>{};
    for (final r in _rows!) {
      final v = num.tryParse(_c[r['key']]!.text.replaceAll(',', '').trim());
      if (v != null && v != toNum(r['rate'])) rates[r['key']] = v;
    }
    if (rates.isEmpty) {
      setState(() => _busy = false);
      toast(context, 'No changes');
      return;
    }
    final d = await guard<dynamic>(context, () => Api.instance.put('rates', {'rates': rates}), success: 'Rates saved. Estimates now use them.');
    if (mounted) setState(() => _busy = false);
    if (d != null) _load();
  }

  Future<void> _reset(Map r) async {
    final d = await guard<dynamic>(context, () => Api.instance.put('rates', {
          'rates': {r['key']: null}
        }));
    if (d != null) _load();
  }

  @override
  Widget build(BuildContext context) {
    final rows = _rows;
    if (rows == null) return const Loader();
    final canEdit = AppState.instance.can('manage_boq') && AppState.instance.canWrite;
    final groups = {'material': 'Materials', 'labour': 'Labour (per day)', 'equipment': 'Equipment'};
    return PageBody(maxWidth: 800, children: [
      SectionTitle('Material & labour rates (${AppState.instance.currency})',
          trailing: canEdit ? FilledButton.icon(onPressed: _busy ? null : _save, icon: const Icon(Icons.save_outlined), label: const Text('Save')) : null),
      Text('Every site estimate uses these prices. Set them to what you pay locally.', style: TextStyle(color: Colors.grey.shade700)),
      const SizedBox(height: 12),
      for (final g in groups.entries) ...[
        SectionTitle(g.value),
        Card(
          child: Column(children: [
            for (final r in rows.where((r) => r['type'] == g.key))
              ListTile(
                title: Text(r['name']),
                subtitle: Text(toNum(r['rate']) != toNum(r['default_rate']) ? 'Standard rate ${_fmt(r['default_rate'])} per ${r['unit']}' : 'per ${r['unit']}'),
                trailing: SizedBox(
                  width: 190,
                  child: Row(children: [
                    Expanded(
                      child: TextField(
                        controller: _c[r['key']],
                        enabled: canEdit,
                        textAlign: TextAlign.right,
                        keyboardType: const TextInputType.numberWithOptions(decimal: true),
                        decoration: InputDecoration(suffixText: '/${r['unit']}'),
                      ),
                    ),
                    if (canEdit && toNum(r['rate']) != toNum(r['default_rate']))
                      IconButton(tooltip: 'Back to standard rate', onPressed: () => _reset(r), icon: const Icon(Icons.restart_alt))
                    else
                      const SizedBox(width: 48),
                  ]),
                ),
              ),
          ]),
        ),
      ],
    ]);
  }
}
