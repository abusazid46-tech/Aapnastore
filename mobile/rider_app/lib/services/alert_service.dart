import 'dart:io';
import 'package:audioplayers/audioplayers.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'api_client.dart';

class RiderAlertService {
  static final AudioPlayer _player = AudioPlayer();

  static Future<void> initPush(RiderApiClient api) async {
    try {
      final messaging = FirebaseMessaging.instance;
      await messaging.requestPermission(alert: true, badge: true, sound: true);
      final token = await messaging.getToken();
      if (token != null && token.isNotEmpty) {
        await api.post('register_device', {
          'token': token,
          'platform': Platform.isIOS ? 'ios' : 'android',
        });
      }
      FirebaseMessaging.onMessage.listen((_) => playNewAssignmentAlert());
    } catch (_) {}
  }

  static Future<void> playNewAssignmentAlert() async {
    try {
      await _player.play(AssetSource('sounds/new_assignment.wav'));
    } catch (_) {}
  }
}
