import '../models/user.dart';
import 'api_client.dart';

class OtpSendResult {
  final bool success;
  final String message;
  final String? devOtp; // returned by server in dev mode

  const OtpSendResult({
    required this.success,
    required this.message,
    this.devOtp,
  });
}

class OtpVerifyResult {
  final bool success;
  final String message;
  final bool isNewUser;
  final String? token;
  final AppUser? user;
  final String? phone;

  const OtpVerifyResult({
    required this.success,
    required this.message,
    required this.isNewUser,
    this.token,
    this.user,
    this.phone,
  });
}

class AuthService {
  static AppUser? _currentUser;

  static AppUser? get currentUserOrNull => _currentUser;
  static AppUser get currentUser {
    if (_currentUser == null) {
      throw ApiException('Not logged in.');
    }
    return _currentUser!;
  }

  static bool get isLoggedIn => ApiClient.isLoggedIn && _currentUser != null;

  static AppUser _userFromJson(Map<String, dynamic> json) {
    return AppUser(
      id: (json['id'] ?? '').toString(),
      fullName: (json['fullName'] ?? json['full_name'] ?? '').toString(),
      phoneNumber: (json['phoneNumber'] ?? json['phone'] ?? '').toString(),
      barangay: (json['barangay'] ?? '').toString(),
      joinedDate: DateTime.tryParse((json['joinedDate'] ?? '').toString()) ??
          DateTime.now(),
      totalReports: (json['totalReports'] as num?)?.toInt() ?? 0,
      resolvedReports: (json['resolvedReports'] as num?)?.toInt() ?? 0,
      avatarUrl: json['avatarUrl'] as String?,
    );
  }

  static String normalizePhone(String input) {
    var phone = input.replaceAll(RegExp(r'[\s\-\(\)]'), '');
    if (phone.startsWith('+63')) phone = phone.substring(1);
    if (phone.startsWith('0')) phone = '63${phone.substring(1)}';
    if (phone.startsWith('9')) phone = '63$phone';
    return phone;
  }

  /// Sends OTP to the given phone number. Server returns dev OTP in `data.otp`.
  static Future<OtpSendResult> sendOtp(String phoneNumber) async {
    final phone = normalizePhone(phoneNumber);
    final res = await ApiClient.post('/mobile/auth/send-otp', body: {
      'phone': phone,
    });
    final data = (res is Map && res['data'] is Map)
        ? Map<String, dynamic>.from(res['data'] as Map)
        : <String, dynamic>{};
    return OtpSendResult(
      success: res is Map && res['success'] == true,
      message: (res is Map ? res['message'] : null)?.toString() ??
          'OTP sent.',
      devOtp: data['otp']?.toString(),
    );
  }

  /// Verifies OTP. For existing users, sets token + current user.
  static Future<OtpVerifyResult> verifyOtp(
      String phoneNumber, String otp) async {
    final phone = normalizePhone(phoneNumber);
    final res = await ApiClient.post('/mobile/auth/verify-otp', body: {
      'phone': phone,
      'otp': otp,
    });
    final data = (res is Map && res['data'] is Map)
        ? Map<String, dynamic>.from(res['data'] as Map)
        : <String, dynamic>{};
    final isNewUser = data['isNewUser'] == true;
    final token = data['token']?.toString();
    AppUser? user;
    if (data['citizen'] is Map) {
      user = _userFromJson(Map<String, dynamic>.from(data['citizen'] as Map));
    }
    if (token != null && token.isNotEmpty) {
      ApiClient.setToken(token);
    }
    if (user != null) {
      _currentUser = user;
    }
    return OtpVerifyResult(
      success: res is Map && res['success'] == true,
      message: (res is Map ? res['message'] : null)?.toString() ??
          'OTP verified.',
      isNewUser: isNewUser,
      token: token,
      user: user,
      phone: data['phone']?.toString() ?? phone,
    );
  }

  /// Registers a new citizen (after OTP verification). Sets token + user.
  static Future<AppUser> register({
    required String fullName,
    required String phoneNumber,
    required String barangay,
    required String pin,
    String? email,
  }) async {
    final phone = normalizePhone(phoneNumber);
    final res = await ApiClient.post('/mobile/auth/register', body: {
      'fullName': fullName.trim(),
      'email': (email != null && email.trim().isNotEmpty) ? email.trim() : null,
      'barangay': barangay,
      'pin': pin,
      'phone': phone,
    });
    final data = (res is Map && res['data'] is Map)
        ? Map<String, dynamic>.from(res['data'] as Map)
        : <String, dynamic>{};
    final token = data['token']?.toString();
    if (token != null && token.isNotEmpty) {
      ApiClient.setToken(token);
    }
    final citizen = (data['citizen'] is Map)
        ? Map<String, dynamic>.from(data['citizen'] as Map)
        : <String, dynamic>{};
    final user = _userFromJson(citizen);
    _currentUser = user;
    return user;
  }

  static Future<AppUser> fetchMe() async {
    final res = await ApiClient.get('/mobile/auth/me');
    final data = (res is Map && res['data'] is Map)
        ? Map<String, dynamic>.from(res['data'] as Map)
        : <String, dynamic>{};
    final user = _userFromJson(data);
    _currentUser = user;
    return user;
  }

  static Future<void> logout() async {
    try {
      if (ApiClient.isLoggedIn) {
        await ApiClient.post('/mobile/auth/logout');
      }
    } catch (_) {
      // Ignore network errors on logout; clear local session anyway.
    }
    ApiClient.clearToken();
    _currentUser = null;
  }
}
