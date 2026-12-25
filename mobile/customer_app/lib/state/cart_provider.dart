import 'dart:convert';
import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

class CartItem {
  final int id;
  final String name;
  final double price;
  int qty;

  CartItem({required this.id, required this.name, required this.price, this.qty = 1});

  Map<String, dynamic> toJson() => {'id': id, 'name': name, 'price': price, 'qty': qty};
  factory CartItem.fromJson(Map<String, dynamic> j) => CartItem(
        id: j['id'] as int,
        name: j['name'] as String,
        price: (j['price'] as num).toDouble(),
        qty: j['qty'] as int,
      );
}

class CartProvider extends ChangeNotifier {
  static const _cartKey = 'aapnastore_single_store_cart';

  int storeId = 0;
  String storeName = '';
  final Map<int, CartItem> items = {};

  Future<void> load() async {
    final prefs = await SharedPreferences.getInstance();
    final raw = prefs.getString(_cartKey);
    if (raw == null) return;
    final map = jsonDecode(raw) as Map<String, dynamic>;
    storeId = (map['store_id'] ?? 0) as int;
    storeName = (map['store_name'] ?? '') as String;
    items.clear();
    final rawItems = (map['items'] ?? {}) as Map<String, dynamic>;
    rawItems.forEach((k, v) {
      items[int.parse(k)] = CartItem.fromJson(Map<String, dynamic>.from(v));
    });
    notifyListeners();
  }

  bool needsStoreSwitch(int targetStoreId) =>
      items.isNotEmpty && storeId != 0 && storeId != targetStoreId;

  void addItem(int targetStoreId, String targetStoreName, int prodId, String name, double price, {bool forceSwitch = false}) {
    if (needsStoreSwitch(targetStoreId)) {
      if (!forceSwitch) return;
      items.clear();
    }
    storeId = targetStoreId;
    storeName = targetStoreName;
    if (items.containsKey(prodId)) {
      items[prodId]!.qty++;
    } else {
      items[prodId] = CartItem(id: prodId, name: name, price: price, qty: 1);
    }
    _save();
  }

  void decrementItem(int prodId) {
    if (!items.containsKey(prodId)) return;
    items[prodId]!.qty--;
    if (items[prodId]!.qty <= 0) items.remove(prodId);
    if (items.isEmpty) {
      storeId = 0;
      storeName = '';
    }
    _save();
  }

  void clear() {
    items.clear();
    storeId = 0;
    storeName = '';
    _save();
  }

  int get totalCount => items.values.fold(0, (s, i) => s + i.qty);
  double get subtotal => items.values.fold(0.0, (s, i) => s + i.price * i.qty);

  Future<void> _save() async {
    notifyListeners();
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(
      _cartKey,
      jsonEncode({
        'store_id': storeId,
        'store_name': storeName,
        'items': items.map((k, v) => MapEntry(k.toString(), v.toJson())),
      }),
    );
  }
}
