class AppEnv {
  static const String appName = 'Aapnastore';
  static const String apiBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'http://10.0.2.2:8090/api/v1',
  );
  static const double defaultLat = 26.1445;
  static const double defaultLng = 91.7362;
}
