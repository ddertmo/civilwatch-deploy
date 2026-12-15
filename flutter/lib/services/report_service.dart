import 'dart:io';

import '../models/report.dart';
import 'api_client.dart';

class ReportService {
  /// Citizen's own reports.
  static Future<List<IncidentReport>> getMyReports({String? status}) async {
    final res = await ApiClient.get('/mobile/reports', query: {
      if (status != null && status.isNotEmpty) 'status': status,
    });
    final data = (res is Map && res['data'] is List) ? res['data'] as List : const [];
    return data
        .whereType<Map>()
        .map((e) => IncidentReport.fromJson(Map<String, dynamic>.from(e)))
        .toList();
  }

  /// Public/validated reports for the community map.
  static Future<List<IncidentReport>> getCommunityReports() async {
    final res = await ApiClient.get('/mobile/reports/community');
    final data = (res is Map && res['data'] is List) ? res['data'] as List : const [];
    return data
        .whereType<Map>()
        .map((e) => IncidentReport.fromJson(Map<String, dynamic>.from(e)))
        .toList();
  }

  /// Single report detail.
  static Future<IncidentReport> getReportById(String id) async {
    final res = await ApiClient.get('/mobile/reports/$id');
    final data = (res is Map && res['data'] is Map)
        ? Map<String, dynamic>.from(res['data'] as Map)
        : <String, dynamic>{};
    return IncidentReport.fromJson(data);
  }

  /// Submit a new report. Returns the created report.
  static Future<IncidentReport> submitReport(
    Map<String, dynamic> data, {
    List<File> photos = const [],
  }) async {
    final fields = <String, String>{};
    void put(String key, dynamic value) {
      if (value == null) return;
      final s = value.toString();
      if (s.isEmpty) return;
      fields[key] = s;
    }

    put('category', data['category']);
    put('concern', data['concern'] ?? data['issue']);
    put('description', data['description'] ?? data['additionalDetails']);
    put('street', data['street'] ?? data['address']);
    put('purok', data['purok']);
    put('barangay', data['barangay']);
    put('city', data['city'] ?? 'Digos City');
    put('province', data['province'] ?? 'Davao del Sur');
    put('landmark', data['landmark']);
    put('lat', data['lat'] ?? data['latitude']);
    put('lng', data['lng'] ?? data['longitude']);
    put('severity', data['severity']);

    final res = await ApiClient.postMultipart(
      '/mobile/reports',
      fields: fields,
      files: photos,
      fileField: 'photos[]',
    );
    final body = (res is Map && res['data'] is Map)
        ? Map<String, dynamic>.from(res['data'] as Map)
        : <String, dynamic>{};
    return IncidentReport.fromJson(body);
  }
}
