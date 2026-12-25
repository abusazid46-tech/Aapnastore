import 'dart:convert';
import 'package:http/http.dart' as http;
import '../config/env.dart';

class ApiException implements Exception {
  final String message;
  final int statusCode;
  ApiException(this.message, [this.statusCode = 400]);
  @override
  String toString() => message;
}

class ApiClient {
  String? token;

  Map<String, String> _headers() => {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        if (token != null && token!.isNotEmpty) 'Authorization': 'Bearer $token',
      };

  Future<dynamic> get(String path, [Map<String, String>? query]) async {
    final uri = Uri.parse('${AppEnv.apiBaseUrl}/$path').replace(queryParameters: query);
    final res = await http.get(uri, headers: _headers()).timeout(const Duration(seconds: 15));
    return _decode(res);
  }

  Future<dynamic> post(String path, Map<String, dynamic> body, [Map<String, String>? query]) async {
    final uri = Uri.parse('${AppEnv.apiBaseUrl}/$path').replace(queryParameters: query);
    final res = await http
        .post(uri, headers: _headers(), body: jsonEncode(body))
        .timeout(const Duration(seconds: 15));
    return _decode(res);
  }

  dynamic _decode(http.Response res) {
    final decoded = jsonDecode(res.body);
    if (decoded is Map<String, dynamic>) {
      if (decoded['ok'] == true) {
        return decoded['data'];
      }
      throw ApiException(decoded['error']?.toString() ?? 'Request failed', res.statusCode);
    }
    throw ApiException('Invalid server response', res.statusCode);
  }
}
