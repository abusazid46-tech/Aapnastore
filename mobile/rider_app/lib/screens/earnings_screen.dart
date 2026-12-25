import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../state/rider_provider.dart';

class RiderEarningsScreen extends StatefulWidget {
  const RiderEarningsScreen({super.key});
  @override
  State<RiderEarningsScreen> createState() => _RiderEarningsScreenState();
}

class _RiderEarningsScreenState extends State<RiderEarningsScreen> {
  @override
  void initState() {
    super.initState();
    Future.microtask(() => context.read<RiderProvider>().loadEarnings());
  }

  @override
  Widget build(BuildContext context) {
    final rp = context.watch<RiderProvider>();
    final e = rp.earnings;
    final avail = (e['available_to_claim'] ?? 0) as num;
    final claims = List<Map<String, dynamic>>.from(e['claims'] ?? []);

    return Scaffold(
      appBar: AppBar(title: const Text('Rider Earnings & Payouts')),
      body: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Card(
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('Total Earned: ₹${e['total_earned'] ?? 0}', style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                    Text('Paid Out: ₹${e['paid_out'] ?? 0}'),
                    Text('Pending Claim: ₹${e['pending_claim'] ?? 0}'),
                    Text('Available to Claim: ₹$avail', style: const TextStyle(color: Colors.green, fontWeight: FontWeight.bold)),
                    const SizedBox(height: 12),
                    if (avail > 0)
                      FilledButton(onPressed: () => rp.claimPayout(), child: Text('Request Payout (₹$avail)')),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 12),
            const Text('Claim History', style: TextStyle(fontWeight: FontWeight.bold)),
            Expanded(
              child: ListView.builder(
                itemCount: claims.length,
                itemBuilder: (_, idx) {
                  final c = claims[idx];
                  return ListTile(
                    title: Text('₹${c['amount']}'),
                    subtitle: Text(c['created_at'] ?? ''),
                    trailing: Text((c['status'] ?? '').toString().toUpperCase()),
                  );
                },
              ),
            ),
          ],
        ),
      ),
    );
  }
}
