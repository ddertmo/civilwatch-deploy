class ApiConfig {
  /// Hosted Laravel backend (Alwaysdata). HTTPS, no cleartext needed.
  static const String baseUrl = 'https://civil.alwaysdata.net/api';

  /// Request timeout for API calls.
  static const Duration timeout = Duration(seconds: 20);
}
