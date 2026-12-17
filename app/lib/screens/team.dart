import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../api.dart';
import '../state.dart';
import '../ui.dart';

class TeamScreen extends StatefulWidget {
  const TeamScreen({super.key});
  @override
  State<TeamScreen> createState() => _TeamScreenState();
}

class _TeamScreenState extends State<TeamScreen> {
  Map<String, dynamic>? _data;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final d = await guard(context, () => Api.instance.get('team'));
    if (mounted && d != null) setState(() => _data = d);
  }

  Map<String, String> get _roles => Map.of(AppState.instance.roles)..remove('owner');

  Future<void> _invite() async {
    final email = TextEditingController();
    final name = TextEditingController();
    var role = 'site_engineer';
    Map<String, dynamic>? created;
    final ok = await formDialog(
      context,
      title: 'Invite a team member',
      saveLabel: 'Send invite',
      body: (setState) => Column(
        children: [
          TextFormField(
            controller: name,
            decoration: const InputDecoration(labelText: 'Name (optional)'),
          ),
          const SizedBox(height: 12),
          TextFormField(
            controller: email,
            decoration: const InputDecoration(labelText: 'Email'),
            keyboardType: TextInputType.emailAddress,
            validator: required_,
          ),
          const SizedBox(height: 12),
          DropdownButtonFormField<String>(
            initialValue: role,
            decoration: const InputDecoration(labelText: 'Role'),
            items: [for (final e in _roles.entries) DropdownMenuItem(value: e.key, child: Text(e.value))],
            onChanged: (v) => setState(() => role = v!),
          ),
        ],
      ),
      onSave: () async {
        created = await guard<dynamic>(
          context,
          () => Api.instance.post('team/invitations', {'email': email.text.trim(), 'name': name.text.trim(), 'role': role}),
        );
        return created != null;
      },
    );
    if (!ok || !mounted) return;
    await _load();
    if (mounted) _showLink(created!);
  }

  void _showLink(Map<String, dynamic> inv) {
    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Invitation ready'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              inv['email_sent'] == true
                  ? 'We emailed ${inv['email']}. You can also share this link on WhatsApp:'
                  : 'Share this link with ${inv['email']} (for example on WhatsApp). It works for 7 days:',
            ),
            const SizedBox(height: 12),
            SelectableText(inv['link'], style: const TextStyle(fontFamily: 'monospace', fontSize: 12)),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () {
              Clipboard.setData(ClipboardData(text: inv['link']));
              toast(context, 'Link copied');
            },
            child: const Text('Copy link'),
          ),
          FilledButton(onPressed: () => Navigator.pop(ctx), child: const Text('Done')),
        ],
      ),
    );
  }

  Future<void> _editUser(Map<String, dynamic> u) async {
    var role = u['role'] as String;
    var active = u['is_active'] == true;
    final ok = await formDialog(
      context,
      title: u['name'],
      body: (setState) => Column(
        children: [
          DropdownButtonFormField<String>(
            initialValue: role,
            decoration: const InputDecoration(labelText: 'Role'),
            items: [for (final e in _roles.entries) DropdownMenuItem(value: e.key, child: Text(e.value))],
            onChanged: (v) => setState(() => role = v!),
          ),
          SwitchListTile(value: active, onChanged: (v) => setState(() => active = v), title: const Text('Can sign in'), contentPadding: EdgeInsets.zero),
        ],
      ),
      onSave: () async => await guard(context, () => Api.instance.patch('team/users/${u['id']}', {'role': role, 'is_active': active})) != null,
    );
    if (ok) _load();
  }

  @override
  Widget build(BuildContext context) {
    final d = _data;
    final canManage = AppState.instance.can('manage_team');
    final me = AppState.instance.user?['id'];
    return RefreshIndicator(
      onRefresh: _load,
      child: PageBody(
        maxWidth: 900,
        children: [
          SectionTitle(
            d == null ? 'Team' : 'Team · ${d['seats_used']} of ${d['user_limit']} seats used',
            trailing: canManage ? FilledButton.icon(onPressed: _invite, icon: const Icon(Icons.person_add_alt), label: const Text('Invite')) : null,
          ),
          if (d == null)
            const Loader()
          else ...[
            Card(
              child: Column(
                children: [
                  for (final u in d['users'] as List)
                    ListTile(
                      leading: CircleAvatar(child: Text((u['name'] as String).characters.first.toUpperCase())),
                      title: Text(u['name']),
                      subtitle: Text('${u['email']}${u['last_login_at'] != null ? ' · last seen ${fmtDate(u['last_login_at'])}' : ''}'),
                      trailing: Wrap(
                        spacing: 8,
                        crossAxisAlignment: WrapCrossAlignment.center,
                        children: [
                          if (u['is_active'] != true) const Pill('Disabled', color: Colors.red),
                          Pill(u['role_name']),
                          if (canManage && u['role'] != 'owner' && u['id'] != me)
                            IconButton(icon: const Icon(Icons.edit_outlined), onPressed: () => _editUser(u)),
                        ],
                      ),
                    ),
                ],
              ),
            ),
            if ((d['invitations'] as List).isNotEmpty) ...[
              const SizedBox(height: 16),
              const SectionTitle('Waiting to join'),
              Card(
                child: Column(
                  children: [
                    for (final i in d['invitations'] as List)
                      ListTile(
                        leading: const CircleAvatar(child: Icon(Icons.mail_outline)),
                        title: Text(i['name'] ?? i['email']),
                        subtitle: Text('${i['email']} · expires ${fmtDate(i['expires_at'])}'),
                        trailing: Wrap(
                          spacing: 4,
                          crossAxisAlignment: WrapCrossAlignment.center,
                          children: [
                            Pill(i['role_name']),
                            if (canManage) IconButton(tooltip: 'Share link', icon: const Icon(Icons.link), onPressed: () => _showLink(i)),
                            if (canManage)
                              IconButton(
                                tooltip: 'Cancel invite',
                                icon: const Icon(Icons.close),
                                onPressed: () async {
                                  await guard(context, () => Api.instance.delete('team/invitations/${i['id']}'));
                                  _load();
                                },
                              ),
                          ],
                        ),
                      ),
                  ],
                ),
              ),
            ],
          ],
        ],
      ),
    );
  }
}
