import 'dart:async';
import 'package:geolocator/geolocator.dart';
import 'api_client.dart';

class RiderLocationService {
  StreamSubscription<Position>? _sub;
  bool isTracking = false;

  Future<void> start(RiderApiClient api) async {
    final perm = await Geolocator.requestPermission();
    if (perm != LocationPermission.always && perm != LocationPermission.whileInUse) {
      throw Exception('Location permission denied');
    }
    await stop();
    isTracking = true;
    _sub = Geolocator.getPositionStream(
      locationSettings: const LocationSettings(
        accuracy: LocationAccuracy.high,
        distanceFilter: 20,
      ),
    ).listen((pos) async {
      try {
        await api.post('location', {'lat': pos.latitude, 'lng': pos.longitude});
      } catch (_) {}
    });
  }

  Future<void> stop() async {
    await _sub?.cancel();
    _sub = null;
    isTracking = false;
  }
}
