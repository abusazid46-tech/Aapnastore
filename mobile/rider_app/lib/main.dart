import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'config/env.dart';
import 'screens/login_screen.dart';
import 'screens/orders_screen.dart';
import 'services/api_client.dart';
import 'services/location_service.dart';
import 'state/rider_provider.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  final api = RiderApiClient();
  final loc = RiderLocationService();
  final rp = RiderProvider(api, loc);
  await rp.restoreSession();

  runApp(
    ChangeNotifierProvider<RiderProvider>.value(
      value: rp,
      child: MaterialApp(
        title: RiderEnv.appName,
        debugShowCheckedModeBanner: false,
        theme: ThemeData(colorSchemeSeed: const Color(0xFF087A2E), useMaterial3: true),
        home: Consumer<RiderProvider>(
          builder: (_, riderProv, __) =>
              riderProv.isLoggedIn ? const RiderOrdersScreen() : const RiderLoginScreen(),
        ),
      ),
    ),
  );
}
