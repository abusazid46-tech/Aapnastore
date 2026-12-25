import 'dart:async';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../services/api_client.dart';
import '../state/auth_provider.dart';

class TrackingScreen extends StatefulWidget {
  final String? initialOrderCode;
  const TrackingScreen({super.key, this.initialOrderCode});
  @override
  State<TrackingScreen> createState() => _TrackingScreenState();
}

class _TrackingScreenState extends State<TrackingScreen> {
  final _codeCtrl = TextEditingController();
  Map<String, dynamic>? _order;
  List<Map<String, dynamic>> _items = [];
  List<Map<String, dynamic>> _history = [];
  Timer? _timer;
  String? _err;

  @override
  void initState() {
    super.initState();
    if (widget.initialOrderCode != null) {
      _codeCtrl.text = widget.initialOrderCode!;
      _fetchOrder(widget.initialOrderCode!);
      _timer = Timer.periodic(const Duration(seconds: 10), (_) => _fetchOrder(_codeCtrl.text));
    } else {
      _loadHistory();
    }
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _loadHistory() async {
    final auth = context.read<AuthProvider>();
    if (!auth.isLoggedIn) return;
    try {
      final data = await context.read<ApiClient>().get('orders.php');
      setState(() => _history = List<Map<String, dynamic>>.from(data['orders'] ?? []));
    } catch (_) {}
  }

  Future<void> _fetchOrder(String code) async {
    if (code.trim().isEmpty) return;
    try {
      final data = await context.read<ApiClient>().get('orders.php', {'order_code': code.trim()});
      setState(() {
        _order = Map<String, dynamic>.from(data['order']);
        _items = List<Map<String, dynamic>>.from(data['items'] ?? []);
        _err = null;
      });
    } catch (e) {
      setState(() => _err = e.toString());
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Order Tracking')),
      body: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          children: [
            Row(
              children: [
                Expanded(child: TextField(controller: _codeCtrl, decoration: const InputDecoration(labelText: 'Order Code'))),
                const SizedBox(width: 8),
                FilledButton(onPressed: () => _fetchOrder(_codeCtrl.text), child: const Text('Track')),
              ],
            ),
            if (_err != null) Padding(padding: const EdgeInsets.only(top: 10), child: Text(_err!, style: const TextStyle(color: Colors.red))),
            if (_order != null) ...[
              const SizedBox(height: 16),
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('${_order!['store_name']} · #${_order!['order_code']}', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
                      const SizedBox(height: 6),
                      Text('Status: ${_order!['order_status']} · Total: ₹${_order!['total_amount']}'),
                      if (_order!['delivery_otp'] != null) Text('Delivery OTP: ${_order!['delivery_otp']}', style: const TextStyle(fontWeight: FontWeight.bold)),
                      if (_order!['rider_name'] != null) Text('Rider: ${_order!['rider_name']} (${_order!['rider_lat']}, ${_order!['rider_lng']})'),
                      const Divider(),
                      ..._items.map((it) => Text('${it['product_name']} × ${it['quantity']} = ₹${it['total_price']}')),
                    ],
                  ),
                ),
              ),
            ] else if (_history.isNotEmpty) ...[
              const SizedBox(height: 16),
              Expanded(
                child: ListView.builder(
                  itemCount: _history.length,
                  itemBuilder: (_, idx) {
                    final o = _history[idx];
                    return ListTile(
                      title: Text('#${o['order_code']} · ${o['store_name']}'),
                      subtitle: Text('₹${o['total_amount']} · ${o['order_status']}'),
                      onTap: () {
                        _codeCtrl.text = o['order_code'];
                        _fetchOrder(o['order_code']);
                      },
                    );
                  },
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}
