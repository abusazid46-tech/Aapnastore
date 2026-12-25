import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../services/api_client.dart';
import '../state/cart_provider.dart';
import 'checkout_screen.dart';

class StoreScreen extends StatefulWidget {
  final int storeId;
  const StoreScreen({super.key, required this.storeId});
  @override
  State<StoreScreen> createState() => _StoreScreenState();
}

class _StoreScreenState extends State<StoreScreen> {
  Map<String, dynamic>? _store;
  List<Map<String, dynamic>> _products = [];
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _loadCatalog();
  }

  Future<void> _loadCatalog() async {
    final api = context.read<ApiClient>();
    final data = await api.get('store_catalog.php', {'store_id': widget.storeId.toString()});
    setState(() {
      _store = Map<String, dynamic>.from(data['store']);
      _products = List<Map<String, dynamic>>.from(data['products'] ?? []);
      _loading = false;
    });
  }

  Future<void> _onAdd(Map<String, dynamic> p) async {
    final cart = context.read<CartProvider>();
    final sId = _store!['id'] as int;
    final sName = _store!['name'] as String;
    if (cart.needsStoreSwitch(sId)) {
      final ok = await showDialog<bool>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: const Text('Switch Store Cart?'),
          content: Text('Your cart contains items from ${cart.storeName}. Clear it to order from $sName?'),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
            FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Clear & Switch')),
          ],
        ),
      );
      if (ok != true) return;
      cart.addItem(sId, sName, p['id'] as int, p['name'] as String, (p['price'] as num).toDouble(), forceSwitch: true);
    } else {
      cart.addItem(sId, sName, p['id'] as int, p['name'] as String, (p['price'] as num).toDouble());
    }
  }

  @override
  Widget build(BuildContext context) {
    final cart = context.watch<CartProvider>();
    return Scaffold(
      appBar: AppBar(title: Text(_store?['name'] ?? 'Store')),
      floatingActionButton: cart.totalCount > 0
          ? FloatingActionButton.extended(
              onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const CheckoutScreen())),
              icon: const Icon(Icons.shopping_bag),
              label: Text('Checkout (${cart.totalCount}) · ₹${cart.subtotal.toStringAsFixed(0)}'),
            )
          : null,
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView.builder(
              itemCount: _products.length,
              itemBuilder: (_, idx) {
                final p = _products[idx];
                final pid = p['id'] as int;
                final qty = (cart.storeId == widget.storeId && cart.items.containsKey(pid)) ? cart.items[pid]!.qty : 0;
                final oos = p['out_of_stock'] == true;
                return ListTile(
                  title: Text(p['name'] ?? '', style: const TextStyle(fontWeight: FontWeight.w700)),
                  subtitle: Text('₹${p['price']} · ${p['unit'] ?? 'pack'}'),
                  trailing: oos
                      ? const Text('Out of stock', style: TextStyle(color: Colors.red))
                      : (qty > 0
                          ? Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                IconButton(icon: const Icon(Icons.remove), onPressed: () => cart.decrementItem(pid)),
                                Text('$qty', style: const TextStyle(fontWeight: FontWeight.bold)),
                                IconButton(icon: const Icon(Icons.add), onPressed: () => _onAdd(p)),
                              ],
                            )
                          : FilledButton(onPressed: () => _onAdd(p), child: const Text('+ Add'))),
                );
              },
            ),
    );
  }
}
