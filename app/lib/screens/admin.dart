import 'package:flutter/material.dart';

import '../api.dart';
import '../ui.dart';

class AdminScreen extends StatefulWidget {
  const AdminScreen({super.key});
  @override
  State<AdminScreen> createState() => _AdminScreenState();
}

class _AdminScreenState extends State<AdminScreen> {
  List? _orgs;
  final _search = TextEditingController();

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final r = await guard(context, () => Api.instance.get('admin/organisations', {'search': _search.text}));
    if (mounted && r != null) setState(() => _orgs = r);
  }

  Color _statusColor(String s) => switch (s) {
    'active' => Colors.green.shade700,
    'trial' => brand,
    'locked' => Colors.red.shade700,
    _ => Colors.orange.shade800,
  };

  Future<void> _extend(Map o) async {
    final days = TextEditingController(text: '7');
    final ok = await formDialog(
      context,
      title: 'Extend trial · ${o['name']}',
      body: (_) => TextFormField(
        controller: days,
        decoration: const InputDecoration(labelText: 'Extra days'),
        keyboardType: TextInputType.number,
        validator: required_,
      ),
      onSave: () async =>
          await guard(
            context,
            () => Api.instance.post('admin/organisations/${o['id']}/extend-trial', {'days': int.tryParse(days.text) ?? 0}),
            success: 'Trial extended',
          ) !=
          null,
    );
    if (ok) _load();
  }

  Future<void> _markPaid(Map o) async {
    var plan = 'growth';
    var cycle = 'monthly';
    final ok = await formDialog(
      context,
      title: 'Record payment · ${o['name']}',
      body: (setState) => Column(
        children: [
          DropdownButtonFormField(
            initialValue: plan,
            decoration: const InputDecoration(labelText: 'Plan'),
            items: const [
              DropdownMenuItem(value: 'starter', child: Text('Starter')),
              DropdownMenuItem(value: 'growth', child: Text('Growth')),
              DropdownMenuItem(value: 'pro', child: Text('Pro')),
            ],
            onChanged: (v) => setState(() => plan = v!),
          ),
          const SizedBox(height: 12),
          DropdownButtonFormField(
            initialValue: cycle,
            decoration: const InputDecoration(labelText: 'Billing'),
            items: const [
              DropdownMenuItem(value: 'monthly', child: Text('1 month')),
              DropdownMenuItem(value: 'annual', child: Text('12 months')),
            ],
            onChanged: (v) => setState(() => cycle = v!),
          ),
        ],
      ),
      onSave: () async =>
          await guard(
            context,
            () => Api.instance.post('admin/organisations/${o['id']}/mark-paid', {'plan': plan, 'billing_cycle': cycle}),
            success: 'Payment recorded',
          ) !=
          null,
    );
    if (ok) _load();
  }

  @override
  Widget build(BuildContext context) {
    return RefreshIndicator(
      onRefresh: _load,
      child: PageBody(
        children: [
          SectionTitle(
            'Super Admin · companies',
            trailing: SizedBox(
              width: 260,
              child: TextField(
                controller: _search,
                decoration: const InputDecoration(hintText: 'Search', prefixIcon: Icon(Icons.search)),
                onSubmitted: (_) => _load(),
              ),
            ),
          ),
          if (_orgs == null)
            const Loader()
          else if (_orgs!.isEmpty)
            const EmptyState(icon: Icons.business_outlined, title: 'No companies yet')
          else
            Card(
              child: Column(
                children: [
                  for (final o in _orgs!)
                    ListTile(
                      title: Text('${o['name']} · ${o['country']}'),
                      subtitle: Text(
                        '${o['owner']?['name'] ?? '-'} · ${o['owner']?['email'] ?? ''} · ${o['owner']?['phone'] ?? ''}\n'
                        '${o['users_count']} users · ${o['plan_name']} · ${o['status'] == 'active' ? 'paid until ${fmtDate(o['paid_until'])}' : 'trial ends ${fmtDate(o['trial_ends_at'])}'} · joined ${fmtDate(o['created_at'])}',
                      ),
                      isThreeLine: true,
                      trailing: Wrap(
                        spacing: 4,
                        crossAxisAlignment: WrapCrossAlignment.center,
                        children: [
                          Pill(o['status'], color: _statusColor(o['status'])),
                          PopupMenuButton<String>(
                            onSelected: (v) => v == 'extend' ? _extend(o) : _markPaid(o),
                            itemBuilder: (_) => const [
                              PopupMenuItem(value: 'extend', child: Text('Extend trial')),
                              PopupMenuItem(value: 'paid', child: Text('Record payment')),
                            ],
                          ),
                        ],
                      ),
                    ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}
