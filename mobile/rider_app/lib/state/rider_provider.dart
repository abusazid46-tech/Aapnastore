import 'dart:convert';
import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../services/alert_service.dart';
import '../services/api_client.dart';
import '../services/location_service.dart';

class RiderProvider extends ChangeNotifier {
  static const _tokenKey = 'aapnastore_rider_token';
  static const _riderKey = 'aapnastore_rider_profile';

  final RiderApiClient api;
  final RiderLocationService locationService;

  String? token;
  Map<String, dynamic>? rider;
  List<Map<String, dynamic>> assignedOrders = [];
  List<Map<String, dynamic>> poolOrders = [];
  Map<String, dynamic> earnings = {};
  int _lastAssignedCount = 0;

  RiderProvider(this.api, this.locationService);

  bool get isLoggedIn => token != null && token!.isNotEmpty;

  Future<void> restoreSession() async {
    final prefs = await SharedPreferences.getInstance();
    token = prefs.getString(_tokenKey);
    final raw = prefs.getString(_riderKey);
    if (raw != null) rider = jsonDecode(raw) as Map<String, dynamic>;
    api.token = token;
    if (isLoggedIn) {
      await refreshOrders();
    }
    notifyListeners();
  }

  Future<void> login(String username, String password, {String storeSlug = '', String fleetType = ''}) async {
    final data = await api.post('login', {
      'username': username,
      'password': password,
      if (storeSlug.isNotEmpty) 'store': storeSlug,
      if (fleetType.isNotEmpty) 'fleet_type': fleetType,
    });
    token = data['token'] as String;
    rider = Map<String, dynamic>.from(data['rider']);
    api.token = token;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_tokenKey, token!);
    await prefs.setString(_riderKey, jsonEncode(rider));
    await RiderAlertService.initPush(api);
    await refreshOrders();
    notifyListeners();
  }

  Future<void> toggleAvailability(bool available) async {
    await api.post('availability', {'available': available});
    if (rider != null) rider!['is_available'] = available;
    notifyListeners();
  }

  Future<void> refreshOrders() async {
    final data = await api.get('orders');
    assignedOrders = List<Map<String, dynamic>>.from(data['orders'] ?? []);
    poolOrders = List<Map<String, dynamic>>.from(data['pool_orders'] ?? []);
    if (assignedOrders.length > _lastAssignedCount && _lastAssignedCount > 0) {
      await RiderAlertService.playNewAssignmentAlert();
    }
    _lastAssignedCount = assignedOrders.length;
    notifyListeners();
  }

  Future<void> acceptPoolOrder(int orderId) async {
    await api.post('accept_pool_order', {'order_id': orderId});
    await refreshOrders();
  }

  Future<void> updateOrderStatus(int orderId, String status, {String paymentMethod = '', String otp = ''}) async {
    await api.post('update_status', {
      'order_id': orderId,
      'status': status,
      if (paymentMethod.isNotEmpty) 'payment_method': paymentMethod,
      if (otp.isNotEmpty) 'otp': otp,
    });
    await refreshOrders();
  }

  Future<void> loadEarnings() async {
    earnings = Map<String, dynamic>.from(await api.get('earnings'));
    notifyListeners();
  }

  Future<void> claimPayout() async {
    await api.post('claim_payout', {});
    await loadEarnings();
  }

  Future<void> logout() async {
    await locationService.stop();
    token = null;
    rider = null;
    assignedOrders = [];
    poolOrders = [];
    api.token = null;
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(_tokenKey);
    await prefs.remove(_riderKey);
    notifyListeners();
  }
}
