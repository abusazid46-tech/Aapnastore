import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'config/env.dart';
import 'screens/home_screen.dart';
import 'services/api_client.dart';
import 'state/auth_provider.dart';
import 'state/cart_provider.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  final api = ApiClient();
  final auth = AuthProvider(api);
  final cart = CartProvider();
  await auth.restoreSession();
  await cart.load();

  runApp(
    MultiProvider(
      providers: [
        Provider<ApiClient>.value(value: api),
        ChangeNotifierProvider<AuthProvider>.value(value: auth),
        ChangeNotifierProvider<CartProvider>.value(value: cart),
      ],
      child: MaterialApp(
        title: AppEnv.appName,
        debugShowCheckedModeBanner: false,
        theme: ThemeData(colorSchemeSeed: const Color(0xFF087A2E), useMaterial3: true),
        home: const HomeScreen(),
      ),
    ),
  );
}
