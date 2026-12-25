import 'dart:io';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'api_client.dart';

class PushService {
  static Future<void> registerToken(ApiClient api) async {
    try {
      final messaging = FirebaseMessaging.instance;
      await messaging.requestPermission(alert: true, badge: true, sound: true);
      final fcmToken = await messaging.getToken();
      if (fcmToken != null && fcmToken.isNotEmpty) {
        await api.post('customer.php', {
          'token': fcmToken,
          'platform': Platform.isIOS ? 'ios' : 'android',
        }, {'action': 'register_device'});
      }
    } catch (_) {
      // Safe no-op when Firebase is not yet configured in local dev
    }
  }
}
