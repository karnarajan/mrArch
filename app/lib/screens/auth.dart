import 'package:flutter/material.dart';

import '../api.dart';
import '../state.dart';
import '../ui.dart';

class AuthFrame extends StatelessWidget {
  final String title;
  final String? subtitle;
  final List<Widget> children;
  const AuthFrame({super.key, required this.title, this.subtitle, required this.children});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: Container(
        decoration: const BoxDecoration(
          gradient: LinearGradient(colors: [brand, Color(0xFF2C6E85)], begin: Alignment.topLeft, end: Alignment.bottomRight),
        ),
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(20),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 440),
              child: Column(
                children: [
                  const Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      Icon(Icons.architecture, color: Colors.white, size: 34),
                      SizedBox(width: 8),
                      Text(
                        'Mr. Arch',
                        style: TextStyle(color: Colors.white, fontSize: 28, fontWeight: FontWeight.w700),
                      ),
                    ],
                  ),
                  const SizedBox(height: 4),
                  const Text('Site to office, in one app', style: TextStyle(color: Colors.white70)),
                  const SizedBox(height: 20),
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(24),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          Text(title, style: Theme.of(context).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w600)),
                          if (subtitle != null)
                            Padding(
                              padding: const EdgeInsets.only(top: 4),
                              child: Text(subtitle!, style: const TextStyle(color: Colors.black54)),
                            ),
                          const SizedBox(height: 20),
                          ...children,
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});
  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _form = GlobalKey<FormState>();
  final _email = TextEditingController();
  final _password = TextEditingController();
  bool _busy = false;

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    setState(() => _busy = true);
    final res = await guard(context, () => Api.instance.post('auth/login', {'email': _email.text.trim(), 'password': _password.text}));
    if (res != null) await AppState.instance.signedInWith(res);
    if (mounted) setState(() => _busy = false);
  }

  Future<void> _demo() async {
    setState(() => _busy = true);
    final res = await guard(context, () => Api.instance.post('auth/demo'));
    if (res != null) await AppState.instance.signedInWith(res);
    if (mounted) setState(() => _busy = false);
  }

  @override
  Widget build(BuildContext context) {
    return AuthFrame(
      title: 'Sign in',
      children: [
        Form(
          key: _form,
          child: Column(
            children: [
              TextFormField(
                controller: _email,
                decoration: const InputDecoration(labelText: 'Email'),
                keyboardType: TextInputType.emailAddress,
                validator: required_,
                autofillHints: const [AutofillHints.email],
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _password,
                decoration: const InputDecoration(labelText: 'Password'),
                obscureText: true,
                validator: required_,
                onFieldSubmitted: (_) => _submit(),
              ),
            ],
          ),
        ),
        const SizedBox(height: 20),
        FilledButton(
          onPressed: _busy ? null : _submit,
          child: Padding(padding: const EdgeInsets.all(12), child: Text(_busy ? 'Signing in…' : 'Sign in')),
        ),
        const SizedBox(height: 12),
        TextButton(
          onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const SignupScreen())),
          child: const Text('New builder? Start a 14-day free trial'),
        ),
        const Divider(height: 24),
        OutlinedButton.icon(
          onPressed: _busy ? null : _demo,
          icon: const Icon(Icons.play_circle_outline),
          label: const Padding(padding: EdgeInsets.all(10), child: Text('Try the demo with sample data')),
        ),
      ],
    );
  }
}

class SignupScreen extends StatefulWidget {
  const SignupScreen({super.key});
  @override
  State<SignupScreen> createState() => _SignupScreenState();
}

class _SignupScreenState extends State<SignupScreen> {
  final _form = GlobalKey<FormState>();
  final _company = TextEditingController();
  final _name = TextEditingController();
  final _email = TextEditingController();
  final _phone = TextEditingController();
  final _password = TextEditingController();
  String _country = 'IN';
  bool _busy = false;

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    setState(() => _busy = true);
    final res = await guard(
      context,
      () => Api.instance.post('auth/register', {
        'company_name': _company.text.trim(),
        'name': _name.text.trim(),
        'email': _email.text.trim(),
        'phone': _phone.text.trim(),
        'country': _country,
        'password': _password.text,
      }),
    );
    if (res != null) {
      await AppState.instance.signedInWith(res);
      if (mounted) Navigator.of(context).popUntil((r) => r.isFirst);
    }
    if (mounted) setState(() => _busy = false);
  }

  @override
  Widget build(BuildContext context) {
    return AuthFrame(
      title: 'Start your free trial',
      subtitle: '14 days, all Growth features, up to 10 users. No card needed.',
      children: [
        Form(
          key: _form,
          child: Column(
            children: [
              TextFormField(
                controller: _company,
                decoration: const InputDecoration(labelText: 'Company name'),
                validator: required_,
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _name,
                decoration: const InputDecoration(labelText: 'Your name'),
                validator: required_,
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _email,
                decoration: const InputDecoration(labelText: 'Work email'),
                keyboardType: TextInputType.emailAddress,
                validator: required_,
              ),
              const SizedBox(height: 12),
              Row(
                children: [
                  SizedBox(
                    width: 130,
                    child: DropdownButtonFormField<String>(
                      initialValue: _country,
                      decoration: const InputDecoration(labelText: 'Country'),
                      items: const [
                        DropdownMenuItem(value: 'IN', child: Text('India')),
                        DropdownMenuItem(value: 'US', child: Text('USA')),
                      ],
                      onChanged: (v) => setState(() => _country = v!),
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: TextFormField(
                      controller: _phone,
                      decoration: const InputDecoration(labelText: 'Mobile number'),
                      keyboardType: TextInputType.phone,
                      validator: required_,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _password,
                decoration: const InputDecoration(labelText: 'Password', helperText: 'At least 8 characters'),
                obscureText: true,
                validator: (v) => (v ?? '').length < 8 ? 'At least 8 characters' : null,
              ),
            ],
          ),
        ),
        const SizedBox(height: 20),
        FilledButton(
          onPressed: _busy ? null : _submit,
          child: Padding(padding: const EdgeInsets.all(12), child: Text(_busy ? 'Creating…' : 'Create my company')),
        ),
        TextButton(onPressed: () => Navigator.pop(context), child: const Text('I already have an account')),
      ],
    );
  }
}

class AcceptInviteScreen extends StatefulWidget {
  final String token;
  final VoidCallback onDone;
  const AcceptInviteScreen({super.key, required this.token, required this.onDone});
  @override
  State<AcceptInviteScreen> createState() => _AcceptInviteScreenState();
}

class _AcceptInviteScreenState extends State<AcceptInviteScreen> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _phone = TextEditingController();
  final _password = TextEditingController();
  Map<String, dynamic>? _invite;
  String? _error;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    Api.instance
        .get('invitations/${widget.token}')
        .then((r) {
          setState(() {
            _invite = r;
            _name.text = r['name'] ?? '';
          });
        })
        .catchError((e) {
          setState(() => _error = e.toString());
        });
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    setState(() => _busy = true);
    final res = await guard(
      context,
      () => Api.instance.post('invitations/${widget.token}/accept', {'name': _name.text.trim(), 'phone': _phone.text.trim(), 'password': _password.text}),
    );
    if (res != null) {
      await AppState.instance.signedInWith(res);
      widget.onDone();
    }
    if (mounted) setState(() => _busy = false);
  }

  @override
  Widget build(BuildContext context) {
    if (_error != null) {
      return AuthFrame(
        title: 'Invitation',
        children: [
          Text(_error!),
          const SizedBox(height: 16),
          FilledButton(onPressed: widget.onDone, child: const Text('Go to sign in')),
        ],
      );
    }
    if (_invite == null) return const AuthFrame(title: 'Invitation', children: [Loader()]);
    return AuthFrame(
      title: 'Join ${_invite!['company']}',
      subtitle: 'You are invited as ${_invite!['role_name']} (${_invite!['email']}).',
      children: [
        Form(
          key: _form,
          child: Column(
            children: [
              TextFormField(
                controller: _name,
                decoration: const InputDecoration(labelText: 'Your name'),
                validator: required_,
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _phone,
                decoration: const InputDecoration(labelText: 'Mobile number (optional)'),
                keyboardType: TextInputType.phone,
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _password,
                decoration: const InputDecoration(labelText: 'Choose a password'),
                obscureText: true,
                validator: (v) => (v ?? '').length < 8 ? 'At least 8 characters' : null,
              ),
            ],
          ),
        ),
        const SizedBox(height: 20),
        FilledButton(
          onPressed: _busy ? null : _submit,
          child: Padding(padding: const EdgeInsets.all(12), child: Text(_busy ? 'Joining…' : 'Join company')),
        ),
      ],
    );
  }
}
