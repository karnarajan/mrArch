import 'dart:convert';

import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

/// API base: on the web the app is served from /mrarch/ and the API from /mrarch/api/.
/// For mobile/desktop builds pass --dart-define=API_BASE=https://royalcalif.com/mrarch/api/
String apiBase() {
  const fromEnv = String.fromEnvironment('API_BASE');
  if (fromEnv.isNotEmpty) return fromEnv.endsWith('/') ? fromEnv : '$fromEnv/';
  return Uri.base.removeFragment().resolve('api/').toString();
}

class ApiException implements Exception {
  final int status;
  final String message;
  final String? code;
  final Map<String, dynamic> fieldErrors;
  ApiException(this.status, this.message, {this.code, this.fieldErrors = const {}});
  @override
  String toString() => message;
}

class Api {
  Api._();
  static final Api instance = Api._();

  String? token;
  void Function(ApiException e)? onAccessProblem;

  Future<void> loadToken() async {
    final p = await SharedPreferences.getInstance();
    token = p.getString('token');
  }

  Future<void> saveToken(String? t) async {
    token = t;
    final p = await SharedPreferences.getInstance();
    if (t == null) {
      await p.remove('token');
    } else {
      await p.setString('token', t);
    }
  }

  Uri uri(String path, [Map<String, dynamic>? query]) {
    final u = Uri.parse(apiBase() + path);
    if (query == null) return u;
    return u.replace(queryParameters: query.map((k, v) => MapEntry(k, '$v')));
  }

  Map<String, String> get headers => {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        if (token != null) 'Authorization': 'Bearer $token',
      };

  Future<dynamic> get(String path, [Map<String, dynamic>? query]) =>
      _send(() => http.get(uri(path, query), headers: headers));
  Future<dynamic> post(String path, [Object? body]) =>
      _send(() => http.post(uri(path), headers: headers, body: jsonEncode(body ?? {})));
  Future<dynamic> patch(String path, [Object? body]) =>
      _send(() => http.patch(uri(path), headers: headers, body: jsonEncode(body ?? {})));
  Future<dynamic> put(String path, [Object? body]) =>
      _send(() => http.put(uri(path), headers: headers, body: jsonEncode(body ?? {})));
  Future<dynamic> delete(String path) => _send(() => http.delete(uri(path), headers: headers));

  /// Multipart upload, e.g. photos. [files] maps field name to (filename, bytes).
  Future<dynamic> upload(String path, Map<String, String> fields, List<(String, String, List<int>)> files) {
    return _send(() async {
      final req = http.MultipartRequest('POST', uri(path));
      req.headers.addAll({'Accept': 'application/json', if (token != null) 'Authorization': 'Bearer $token'});
      req.fields.addAll(fields);
      for (final (field, name, bytes) in files) {
        req.files.add(http.MultipartFile.fromBytes(field, bytes, filename: name));
      }
      return http.Response.fromStream(await req.send());
    });
  }

  Future<dynamic> _send(Future<http.Response> Function() call) async {
    http.Response res;
    try {
      res = await call();
    } catch (_) {
      throw ApiException(0, 'Cannot reach the server. Check your internet connection.');
    }
    dynamic body;
    try {
      body = res.body.isEmpty ? null : jsonDecode(utf8.decode(res.bodyBytes));
    } catch (_) {
      body = null;
    }
    if (res.statusCode >= 200 && res.statusCode < 300) return body;

    final map = body is Map<String, dynamic> ? body : <String, dynamic>{};
    final errors = (map['errors'] as Map?)?.cast<String, dynamic>() ?? {};
    var message = map['message']?.toString() ?? 'Something went wrong (${res.statusCode}).';
    if (errors.isNotEmpty) {
      final first = errors.values.first;
      message = first is List && first.isNotEmpty ? first.first.toString() : message;
    }
    final e = ApiException(res.statusCode, message, code: map['code']?.toString(), fieldErrors: errors);
    if (res.statusCode == 401 || res.statusCode == 402) onAccessProblem?.call(e);
    throw e;
  }
}
