import 'package:flutter/material.dart';

import '../api.dart';
import '../state.dart';
import '../ui.dart';

class AccountScreen extends StatelessWidget {
  const AccountScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final u = AppState.instance.user ?? {};
    return PageBody(
      maxWidth: 640,
      children: [
        const SectionTitle('My account'),
        Card(
          child: Column(
            children: [
              ListTile(leading: const Icon(Icons.person_outline), title: Text(u['name'] ?? ''), subtitle: Text(u['role_name'] ?? '')),
              ListTile(leading: const Icon(Icons.email_outlined), title: Text(u['email'] ?? '')),
              if ((u['phone'] ?? '').toString().isNotEmpty) ListTile(leading: const Icon(Icons.phone_outlined), title: Text(u['phone'])),
              ListTile(leading: const Icon(Icons.business_outlined), title: Text(AppState.instance.org?['name'] ?? '')),
            ],
          ),
        ),
        const SizedBox(height: 12),
        Row(
          children: [
            OutlinedButton.icon(onPressed: () => _changePassword(context), icon: const Icon(Icons.key_outlined), label: const Text('Change password')),
            const SizedBox(width: 12),
            TextButton.icon(onPressed: AppState.instance.signOut, icon: const Icon(Icons.logout), label: const Text('Sign out')),
          ],
        ),
      ],
    );
  }

  void _changePassword(BuildContext context) {
    final current = TextEditingController();
    final next = TextEditingController();
    formDialog(
      context,
      title: 'Change password',
      body: (_) => Column(
        children: [
          TextFormField(
            controller: current,
            obscureText: true,
            decoration: const InputDecoration(labelText: 'Current password'),
            validator: required_,
          ),
          const SizedBox(height: 12),
          TextFormField(
            controller: next,
            obscureText: true,
            decoration: const InputDecoration(labelText: 'New password'),
            validator: (v) => (v ?? '').length < 8 ? 'At least 8 characters' : null,
          ),
        ],
      ),
      onSave: () async =>
          await guard(
            context,
            () => Api.instance.post('auth/password', {'current_password': current.text, 'password': next.text}),
            success: 'Password changed',
          ) !=
          null,
    );
  }
}
