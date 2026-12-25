import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../state/rider_provider.dart';
import 'earnings_screen.dart';

class RiderOrdersScreen extends StatefulWidget {
  const RiderOrdersScreen({super.key});
  @override
  State<RiderOrdersScreen> createState() => _RiderOrdersScreenState();
}

class _RiderOrdersScreenState extends State<RiderOrdersScreen> {
  Future<void> _confirmDeliver(int orderId) async {
    final otpCtrl = TextEditingController();
    String payMethod = 'cash';
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setS) => AlertDialog(
          title: const Text('Confirm Delivery'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(controller: otpCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Delivery OTP (optional)')),
              DropdownButton<String>(
                value: payMethod,
                items: const [
                  DropdownMenuItem(value: 'cash', child: Text('Cash Collected')),
                  DropdownMenuItem(value: 'online', child: Text('Paid Online / UPI')),
                ],
                onChanged: (v) => setS(() => payMethod = v ?? 'cash'),
              ),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
            FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Mark Delivered')),
          ],
        ),
      ),
    );
    if (ok == true && mounted) {
      await context.read<RiderProvider>().updateOrderStatus(orderId, 'delivered', paymentMethod: payMethod, otp: otpCtrl.text.trim());
    }
  }

  @override
  Widget build(BuildContext context) {
    final rp = context.watch<RiderProvider>();
    final isAvail = rp.rider?['is_available'] == true;
    final gpsOn = rp.locationService.isTracking;

    return Scaffold(
      appBar: AppBar(
        title: Text(rp.rider?['name'] ?? 'Rider'),
        actions: [
          IconButton(
            icon: const Icon(Icons.account_balance_wallet),
            onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const RiderEarningsScreen())),
          ),
          IconButton(icon: const Icon(Icons.logout), onPressed: () => rp.logout()),
        ],
      ),
      body: Column(
        children: [
          SwitchListTile(
            title: const Text('Available for Deliveries'),
            value: isAvail,
            onChanged: (v) => rp.toggleAvailability(v),
          ),
          SwitchListTile(
            title: const Text('Live GPS Tracking'),
            value: gpsOn,
            onChanged: (v) async {
              if (v) {
                await rp.locationService.start(rp.api);
              } else {
                await rp.locationService.stop();
              }
              if (mounted) setState(() {});
            },
          ),
          Expanded(
            child: RefreshIndicator(
              onRefresh: rp.refreshOrders,
              child: ListView(
                children: [
                  if (rp.poolOrders.isNotEmpty) ...[
                    const Padding(
                      padding: EdgeInsets.all(12),
                      child: Text('Available Pool Orders', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
                    ),
                    ...rp.poolOrders.map((o) => Card(
                          margin: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
                          child: ListTile(
                            title: Text('#${o['order_code']} · ${o['store_name']}'),
                            subtitle: Text('${o['delivery_address']} · ₹${o['total_amount']}'),
                            trailing: FilledButton(
                              onPressed: () => rp.acceptPoolOrder(o['id'] as int),
                              child: const Text('Accept'),
                            ),
                          ),
                        )),
                  ],
                  const Padding(
                    padding: EdgeInsets.all(12),
                    child: Text('My Assigned Orders', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
                  ),
                  ...rp.assignedOrders.map((o) {
                    final st = o['order_status'] as String;
                    return Card(
                      margin: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
                      child: Padding(
                        padding: const EdgeInsets.all(12),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text('#${o['order_code']} · ${o['store_name']}', style: const TextStyle(fontWeight: FontWeight.bold)),
                            Text('${o['customer_name']} (${o['customer_phone']})'),
                            Text('${o['delivery_address']}'),
                            Text('Total: ₹${o['total_amount']} · Status: $st'),
                            const SizedBox(height: 8),
                            if (st == 'accepted' || st == 'ready')
                              FilledButton(
                                onPressed: () => rp.updateOrderStatus(o['id'] as int, 'out_for_delivery'),
                                child: const Text('Start Delivery'),
                              )
                            else if (st == 'out_for_delivery')
                              FilledButton(
                                onPressed: () => _confirmDeliver(o['id'] as int),
                                child: const Text('Mark Delivered'),
                              ),
                          ],
                        ),
                      ),
                    );
                  }),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}
