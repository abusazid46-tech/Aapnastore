import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../services/api_client.dart';
import '../state/auth_provider.dart';
import '../state/cart_provider.dart';
import 'tracking_screen.dart';

class CheckoutScreen extends StatefulWidget {
  const CheckoutScreen({super.key});
  @override
  State<CheckoutScreen> createState() => _CheckoutScreenState();
}

class _CheckoutScreenState extends State<CheckoutScreen> {
  final _nameCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();
  final _addrCtrl = TextEditingController();
  final _couponCtrl = TextEditingController();
  String _paymentMethod = 'cash';
  double _discount = 0;
  String? _couponCode;
  bool _submitting = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    final auth = context.read<AuthProvider>();
    if (auth.customer != null) {
      _nameCtrl.text = auth.customer!['name'] ?? '';
      _phoneCtrl.text = auth.customer!['phone'] ?? '';
      if (auth.addresses.isNotEmpty) {
        _addrCtrl.text = auth.addresses.first['address_line'] ?? '';
      }
    }
  }

  Future<void> _applyCoupon() async {
    final cart = context.read<CartProvider>();
    final api = context.read<ApiClient>();
    try {
      final data = await api.post('coupon.php', {
        'store_id': cart.storeId,
        'coupon_code': _couponCtrl.text.trim(),
        'items': cart.items.values.map((i) => {'id': i.id, 'qty': i.qty}).toList(),
      });
      setState(() {
        _discount = (data['discount'] as num).toDouble();
        _couponCode = data['coupon_code'] as String?;
        _error = null;
      });
    } catch (e) {
      setState(() {
        _discount = 0;
        _couponCode = null;
        _error = e.toString();
      });
    }
  }

  Future<void> _placeOrder() async {
    final cart = context.read<CartProvider>();
    final api = context.read<ApiClient>();
    setState(() {
      _submitting = true;
      _error = null;
    });
    try {
      final res = await api.post('place_order.php', {
        'store_id': cart.storeId,
        'customer_name': _nameCtrl.text.trim(),
        'customer_phone': _phoneCtrl.text.trim(),
        'delivery_address': _addrCtrl.text.trim(),
        'order_type': 'delivery',
        'payment_method': _paymentMethod,
        if (_couponCode != null) 'coupon_code': _couponCode,
        'items': cart.items.values.map((i) => {'id': i.id, 'qty': i.qty}).toList(),
      });
      final orderCode = res['order_code'] as String;
      cart.clear();
      if (mounted) {
        Navigator.pushReplacement(
          context,
          MaterialPageRoute(builder: (_) => TrackingScreen(initialOrderCode: orderCode)),
        );
      }
    } catch (e) {
      setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final cart = context.watch<CartProvider>();
    return Scaffold(
      appBar: AppBar(title: Text('Checkout — ${cart.storeName}')),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (_error != null)
              Padding(
                padding: const EdgeInsets.only(bottom: 12),
                child: Text(_error!, style: const TextStyle(color: Colors.red, fontWeight: FontWeight.bold)),
              ),
            ...cart.items.values.map((i) => ListTile(
                  dense: true,
                  title: Text('${i.name} × ${i.qty}'),
                  trailing: Text('₹${(i.price * i.qty).toStringAsFixed(2)}'),
                )),
            const Divider(),
            TextField(controller: _nameCtrl, decoration: const InputDecoration(labelText: 'Name')),
            TextField(controller: _phoneCtrl, decoration: const InputDecoration(labelText: 'Phone')),
            TextField(controller: _addrCtrl, decoration: const InputDecoration(labelText: 'Delivery Address')),
            const SizedBox(height: 10),
            Row(
              children: [
                Expanded(child: TextField(controller: _couponCtrl, decoration: const InputDecoration(labelText: 'Coupon Code'))),
                const SizedBox(width: 8),
                OutlinedButton(onPressed: _applyCoupon, child: const Text('Apply')),
              ],
            ),
            if (_discount > 0)
              Padding(
                padding: const EdgeInsets.only(top: 8),
                child: Text('Coupon $_couponCode saved ₹${_discount.toStringAsFixed(2)}', style: const TextStyle(color: Colors.green)),
              ),
            const SizedBox(height: 12),
            DropdownButtonFormField<String>(
              value: _paymentMethod,
              decoration: const InputDecoration(labelText: 'Payment Method'),
              items: const [
                DropdownMenuItem(value: 'cash', child: Text('Cash on Delivery')),
                DropdownMenuItem(value: 'upi', child: Text('UPI')),
                DropdownMenuItem(value: 'razorpay', child: Text('Razorpay Online')),
              ],
              onChanged: (v) => setState(() => _paymentMethod = v ?? 'cash'),
            ),
            const SizedBox(height: 20),
            FilledButton(
              onPressed: _submitting ? null : _placeOrder,
              child: Text(_submitting ? 'Placing Order...' : 'Place Order (Items ₹${(cart.subtotal - _discount).toStringAsFixed(2)})'),
            ),
          ],
        ),
      ),
    );
  }
}
