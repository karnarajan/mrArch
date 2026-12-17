import 'package:flutter/material.dart';

import '../api.dart';
import '../state.dart';
import '../ui.dart';

class BillingScreen extends StatefulWidget {
  const BillingScreen({super.key});
  @override
  State<BillingScreen> createState() => _BillingScreenState();
}

class _BillingScreenState extends State<BillingScreen> {
  Map<String, dynamic>? _data;
  bool _annual = false;

  @override
  void initState() {
    super.initState();
    Api.instance
        .get('billing')
        .then((d) {
          if (mounted) setState(() => _data = d);
        })
        .catchError((_) {});
  }

  @override
  Widget build(BuildContext context) {
    final d = _data;
    if (d == null) return const Loader();
    final o = d['organisation'];
    final cur = d['currency'];
    return PageBody(
      maxWidth: 1000,
      children: [
        const SectionTitle('Plan & billing'),
        Card(
          child: ListTile(
            leading: const Icon(Icons.workspace_premium_outlined, color: brand),
            title: Text('Current plan: ${o['plan_name']}'),
            subtitle: Text(switch (o['status']) {
              'trial' => 'Free trial ends ${fmtDate(o['trial_ends_at'])}.',
              'trial_expired' => 'Trial ended ${fmtDate(o['trial_ends_at'])}. Read-only until ${fmtDate(o['status_until'])}.',
              'active' => 'Paid until ${fmtDate(o['paid_until'])} (${o['billing_cycle']}).',
              'past_due' => 'Payment overdue since ${fmtDate(o['paid_until'])}.',
              _ => 'Locked. Your data is kept for 90 days.',
            }),
            trailing: Text('${o['seats_used']} / ${o['user_limit']} users'),
          ),
        ),
        const SizedBox(height: 16),
        Row(
          children: [
            const Expanded(child: SectionTitle('Choose a plan')),
            SegmentedButton<bool>(
              segments: const [
                ButtonSegment(value: false, label: Text('Monthly')),
                ButtonSegment(value: true, label: Text('Yearly · 2 months free')),
              ],
              selected: {_annual},
              onSelectionChanged: (v) => setState(() => _annual = v.first),
            ),
          ],
        ),
        const SizedBox(height: 8),
        Wrap(
          spacing: 12,
          runSpacing: 12,
          children: [
            for (final p in d['plans'] as List)
              SizedBox(
                width: 300,
                child: Card(
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(12),
                    side: BorderSide(color: p['key'] == 'growth' ? accent : const Color(0xFFE2E5EA), width: p['key'] == 'growth' ? 2 : 1),
                  ),
                  child: Padding(
                    padding: const EdgeInsets.all(20),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(p['name'], style: Theme.of(context).textTheme.titleLarge),
                        const SizedBox(height: 8),
                        Text(
                          fmtMoney(toNum(_annual ? p['annual'] : p['monthly']), cur).replaceAll('.00', ''),
                          style: const TextStyle(fontSize: 28, fontWeight: FontWeight.w700),
                        ),
                        Text(_annual ? 'per year' : 'per month', style: const TextStyle(color: Colors.black54)),
                        const Divider(height: 24),
                        Text('Up to ${p['users']} users'),
                        Text(p['projects'] == null ? 'Unlimited sites' : 'Up to ${p['projects']} active sites'),
                        const Text('Daily reports, photos, BOQ'),
                        const SizedBox(height: 16),
                        SizedBox(
                          width: double.infinity,
                          child: FilledButton(
                            onPressed: () =>
                                toast(context, 'Online payment (${cur == 'INR' ? 'Razorpay' : 'Stripe'}) is coming soon. Contact us to activate this plan.'),
                            child: const Text('Choose'),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
          ],
        ),
        const SizedBox(height: 12),
        Text(
          'Online payment is being connected. Until then your plan is activated by the Mr. Arch team after payment.',
          style: TextStyle(color: Colors.grey.shade700),
        ),
        if (AppState.instance.status == 'locked') ...[
          const SizedBox(height: 16),
          TextButton.icon(onPressed: AppState.instance.signOut, icon: const Icon(Icons.logout), label: const Text('Sign out')),
        ],
      ],
    );
  }
}
