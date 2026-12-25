import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:provider/provider.dart';
import '../services/api_client.dart';
import '../state/auth_provider.dart';
import '../state/cart_provider.dart';
import 'checkout_screen.dart';
import 'login_screen.dart';
import 'store_screen.dart';
import 'tracking_screen.dart';

class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key});
  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  final _searchCtrl = TextEditingController();
  List<Map<String, dynamic>> _stores = [];
  bool _loading = true;
  double? _lat;
  double? _lng;

  @override
  void initState() {
    super.initState();
    _loadStores();
  }

  Future<void> _useGps() async {
    try {
      final perm = await Geolocator.requestPermission();
      if (perm == LocationPermission.always || perm == LocationPermission.whileInUse) {
        final pos = await Geolocator.getCurrentPosition();
        _lat = pos.latitude;
        _lng = pos.longitude;
        await _loadStores();
      }
    } catch (_) {}
  }

  Future<void> _loadStores() async {
    setState(() => _loading = true);
    try {
      final api = context.read<ApiClient>();
      final q = <String, String>{};
      if (_searchCtrl.text.trim().isNotEmpty) q['q'] = _searchCtrl.text.trim();
      if (_lat != null && _lng != null) {
        q['lat'] = _lat.toString();
        q['lng'] = _lng.toString();
      }
      final data = await api.get('stores.php', q);
      setState(() => _stores = List<Map<String, dynamic>>.from(data['stores'] ?? []));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final cart = context.watch<CartProvider>();

    return Scaffold(
      appBar: AppBar(
        title: const Text('Aapnastore'),
        actions: [
          IconButton(icon: const Icon(Icons.my_location), onPressed: _useGps, tooltip: 'Nearby GPS'),
          IconButton(
            icon: const Icon(Icons.receipt_long),
            onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const TrackingScreen())),
          ),
          IconButton(
            icon: Icon(auth.isLoggedIn ? Icons.verified_user : Icons.person_outline),
            onPressed: () {
              if (auth.isLoggedIn) {
                auth.logout();
              } else {
                Navigator.push(context, MaterialPageRoute(builder: (_) => const LoginScreen()));
              }
            },
          ),
        ],
      ),
      floatingActionButton: cart.totalCount > 0
          ? FloatingActionButton.extended(
              onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const CheckoutScreen())),
              icon: const Icon(Icons.shopping_cart),
              label: Text('${cart.totalCount} · ₹${cart.subtotal.toStringAsFixed(0)}'),
            )
          : null,
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.all(12),
            child: Row(
              children: [
                Expanded(
                  child: TextField(
                    controller: _searchCtrl,
                    decoration: const InputDecoration(
                      hintText: 'Search local stores...',
                      prefixIcon: Icon(Icons.search),
                      border: OutlineInputBorder(),
                    ),
                    onSubmitted: (_) => _loadStores(),
                  ),
                ),
                const SizedBox(width: 8),
                FilledButton(onPressed: _loadStores, child: const Text('Go')),
              ],
            ),
          ),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : RefreshIndicator(
                    onRefresh: _loadStores,
                    child: ListView.builder(
                      itemCount: _stores.length,
                      itemBuilder: (_, idx) {
                        final st = _stores[idx];
                        final dist = st['distance_km'] != null ? ' · ${st['distance_km']} km' : '';
                        return Card(
                          margin: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                          child: ListTile(
                            leading: CircleAvatar(child: Text((st['name'] ?? 'S').toString().substring(0, 1))),
                            title: Text(st['name'] ?? '', style: const TextStyle(fontWeight: FontWeight.bold)),
                            subtitle: Text('${st['city']} · ${st['delivery_time_tag']}$dist · ${st['product_count']} items'),
                            trailing: Icon(
                              Icons.circle,
                              size: 12,
                              color: st['is_accepting_orders'] == true ? Colors.green : Colors.red,
                            ),
                            onTap: () => Navigator.push(
                              context,
                              MaterialPageRoute(builder: (_) => StoreScreen(storeId: st['id'] as int)),
                            ),
                          ),
                        );
                      },
                    ),
                  ),
          ),
        ],
      ),
    );
  }
}
