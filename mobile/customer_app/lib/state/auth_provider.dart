import 'dart:convert';
import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../services/api_client.dart';
import '../services/push_service.dart';

class AuthProvider extends ChangeNotifier {
  static const _tokenKey = 'aapnastore_cust_token';
  static const _userKey = 'aapnastore_cust_user';

  final ApiClient api;
  String? token;
  Map<String, dynamic>? customer;
  List<Map<String, dynamic>> addresses = [];

  AuthProvider(this.api);

  bool get isLoggedIn => token != null && token!.isNotEmpty;

  Future<void> restoreSession() async {
    final prefs = await SharedPreferences.getInstance();
    token = prefs.getString(_tokenKey);
    final raw = prefs.getString(_userKey);
    if (raw != null) {
      customer = jsonDecode(raw) as Map<String, dynamic>;
    }
    api.token = token;
    if (isLoggedIn) {
      try {
        await fetchProfile();
      } catch (_) {}
    }
    notifyListeners();
  }

  Future<void> login(String phone, String password) async {
    final data = await api.post('customer.php', {'phone': phone, 'password': password}, {'action': 'login'});
    await _persistSession(data['token'], data['customer']);
  }

  Future<void> register(String name, String phone, String password, String address) async {
    final data = await api.post(
      'customer.php',
      {'name': name, 'phone': phone, 'password': password, 'address': address},
      {'action': 'register'},
    );
    await _persistSession(data['token'], data['customer']);
  }

  Future<void> fetchProfile() async {
    final data = await api.get('customer.php', {'action': 'profile'});
    customer = Map<String, dynamic>.from(data['customer']);
    addresses = List<Map<String, dynamic>>.from(data['addresses'] ?? []);
    notifyListeners();
  }

  Future<void> _persistSession(String tok, Map<String, dynamic> cust) async {
    token = tok;
    customer = cust;
    api.token = tok;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_tokenKey, tok);
    await prefs.setString(_userKey, jsonEncode(cust));
    await PushService.registerToken(api);
    await fetchProfile();
    notifyListeners();
  }

  Future<void> logout() async {
    token = null;
    customer = null;
    addresses = [];
    api.token = null;
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(_tokenKey);
    await prefs.remove(_userKey);
    notifyListeners();
  }
}
