import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;

import '../core/config/api_config.dart';

class ApiException implements Exception {
  final String message;
  final int statusCode;
  final dynamic data;

  ApiException(this.message, {this.statusCode = 0, this.data});

  @override
  String toString() => message;
}

class ApiClient {
  static String? _token;

  static String? get token => _token;
  static bool get isLoggedIn => _token != null && _token!.isNotEmpty;

  static void setToken(String? token) {
    _token = token;
  }

  static void clearToken() {
    _token = null;
  }

  static Map<String, String> _headers({bool json = true}) {
    final headers = <String, String>{
      'Accept': 'application/json',
    };
    if (json) headers['Content-Type'] = 'application/json';
    if (_token != null && _token!.isNotEmpty) {
      headers['Authorization'] = 'Bearer $_token';
    }
    return headers;
  }

  static Uri _uri(String path, [Map<String, dynamic>? query]) {
    final normalized = path.startsWith('/') ? path : '/$path';
    final uri = Uri.parse('${ApiConfig.baseUrl}$normalized');
    if (query == null || query.isEmpty) return uri;
    return uri.replace(
      queryParameters: query.map((k, v) => MapEntry(k, '$v')),
    );
  }

  static dynamic _decode(http.Response response) {
    final body = response.body.isEmpty ? null : jsonDecode(response.body);
    if (response.statusCode >= 200 && response.statusCode < 300) {
      return body;
    }
    final message = (body is Map && body['message'] is String)
        ? body['message'] as String
        : 'Request failed (${response.statusCode})';
    throw ApiException(message, statusCode: response.statusCode, data: body);
  }

  static Future<dynamic> get(String path, {Map<String, dynamic>? query}) async {
    try {
      final res = await http
          .get(_uri(path, query), headers: _headers())
          .timeout(ApiConfig.timeout);
      return _decode(res);
    } on SocketException {
      throw ApiException('No internet connection. Please check your network.');
    } on HttpException {
      throw ApiException('Could not connect to the server.');
    } on FormatException {
      throw ApiException('Invalid server response.');
    }
  }

  static Future<dynamic> post(String path, {Map<String, dynamic>? body}) async {
    try {
      final res = await http
          .post(
            _uri(path),
            headers: _headers(),
            body: body == null ? null : jsonEncode(body),
          )
          .timeout(ApiConfig.timeout);
      return _decode(res);
    } on SocketException {
      throw ApiException('No internet connection. Please check your network.');
    } on HttpException {
      throw ApiException('Could not connect to the server.');
    } on FormatException {
      throw ApiException('Invalid server response.');
    }
  }

  /// Multipart POST. [fields] are string fields; [filePaths] are files to
  /// upload under the same field name (photos[]) or a single name.
  static Future<dynamic> postMultipart(
    String path, {
    Map<String, String>? fields,
    List<File> files = const [],
    String fileField = 'photos[]',
  }) async {
    try {
      final request = http.MultipartRequest('POST', _uri(path));
      request.headers.addAll(_headers(json: false));
      if (fields != null) request.fields.addAll(fields);
      for (final file in files) {
        final filename = file.path.split(Platform.pathSeparator).last;
        request.files.add(await http.MultipartFile.fromPath(
          fileField,
          file.path,
          filename: filename,
        ));
      }
      final streamed = await request.send().timeout(ApiConfig.timeout);
      final res = await http.Response.fromStream(streamed);
      return _decode(res);
    } on SocketException {
      throw ApiException('No internet connection. Please check your network.');
    } on HttpException {
      throw ApiException('Could not connect to the server.');
    } on FormatException {
      throw ApiException('Invalid server response.');
    }
  }
}
