class IncidentReport {
  final String id;
  final String referenceNumber;
  final String category;
  final String issue;
  final String description;
  final String barangay;
  final String status;
  final String severity;
  final DateTime submittedAt;
  final DateTime? resolvedAt;
  final String? imageUrl;       // before photo (citizen submitted)
  final String? afterImageUrl;  // after photo (office uploaded on resolve)
  final double latitude;
  final double longitude;
  final String? assignedOffice;
  final List<ActivityEntry> activityLog;

  const IncidentReport({
    required this.id,
    required this.referenceNumber,
    required this.category,
    required this.issue,
    required this.description,
    required this.barangay,
    required this.status,
    required this.severity,
    required this.submittedAt,
    this.resolvedAt,
    this.imageUrl,
    this.afterImageUrl,
    required this.latitude,
    required this.longitude,
    this.assignedOffice,
    required this.activityLog,
  });

  /// All possible statuses in order
  static const List<String> statusOrder = [
    'Submitted',
    'Pending Validation',
    'Assigned to Office',
    'In Progress',
    'Resolved',
  ];

  int get statusIndex => statusOrder.indexWhere(
        (s) => s.toLowerCase() == status.toLowerCase(),
      );

  bool get isPending =>
      status.toLowerCase() == 'pending validation' ||
      status.toLowerCase() == 'submitted';

  bool get isResolved => status.toLowerCase() == 'resolved';

  IncidentReport copyWith({
    String? status,
    String? assignedOffice,
    DateTime? resolvedAt,
    List<ActivityEntry>? activityLog,
    String? afterImageUrl,
  }) =>
      IncidentReport(
        id: id,
        referenceNumber: referenceNumber,
        category: category,
        issue: issue,
        description: description,
        barangay: barangay,
        status: status ?? this.status,
        severity: severity,
        submittedAt: submittedAt,
        resolvedAt: resolvedAt ?? this.resolvedAt,
        imageUrl: imageUrl,
        afterImageUrl: afterImageUrl ?? this.afterImageUrl,
        latitude: latitude,
        longitude: longitude,
        assignedOffice: assignedOffice ?? this.assignedOffice,
        activityLog: activityLog ?? this.activityLog,
      );

  factory IncidentReport.fromJson(Map<String, dynamic> json) {
    final activityRaw = json['activityLog'];
    final activities = (activityRaw is List)
        ? activityRaw
            .whereType<Map>()
            .map((e) => ActivityEntry.fromJson(Map<String, dynamic>.from(e)))
            .toList()
        : <ActivityEntry>[];

    DateTime? parseDate(dynamic v) {
      if (v == null) return null;
      return DateTime.tryParse(v.toString());
    }

    double parseDouble(dynamic v) {
      if (v is num) return v.toDouble();
      return double.tryParse(v?.toString() ?? '') ?? 0.0;
    }

    // imageUrl can come as imageUrl or photo_url; also support imageUrls list.
    String? imageUrl = json['imageUrl']?.toString() ?? json['photo_url']?.toString();
    final imageUrls = json['imageUrls'];
    if ((imageUrl == null || imageUrl.isEmpty) && imageUrls is List && imageUrls.isNotEmpty) {
      imageUrl = imageUrls.first?.toString();
    }
    if (imageUrl != null && imageUrl.isEmpty) imageUrl = null;

    return IncidentReport(
      id: (json['id'] ?? '').toString(),
      referenceNumber: (json['referenceNumber'] ?? json['reference_number'] ?? '').toString(),
      category: (json['category'] ?? '').toString(),
      issue: (json['issue'] ?? json['concern'] ?? '').toString(),
      description: (json['description'] ?? '').toString(),
      barangay: (json['barangay'] ?? '').toString(),
      status: (json['status'] ?? 'Submitted').toString(),
      severity: (json['severity'] ?? 'Moderate').toString(),
      submittedAt: parseDate(json['submittedAt'] ?? json['created_at']) ?? DateTime.now(),
      resolvedAt: parseDate(json['resolvedAt'] ?? json['resolved_at']),
      imageUrl: imageUrl,
      afterImageUrl: json['afterImageUrl']?.toString(),
      latitude: parseDouble(json['latitude'] ?? json['lat']),
      longitude: parseDouble(json['longitude'] ?? json['lng']),
      assignedOffice: json['assignedOffice']?.toString() ?? json['assigned_office']?.toString(),
      activityLog: activities,
    );
  }
}

class ActivityEntry {
  final String title;
  final String description;
  final DateTime timestamp;
  final String status;

  const ActivityEntry({
    required this.title,
    required this.description,
    required this.timestamp,
    required this.status,
  });

  factory ActivityEntry.fromJson(Map<String, dynamic> json) {
    return ActivityEntry(
      title: (json['title'] ?? '').toString(),
      description: (json['description'] ?? '').toString(),
      timestamp: DateTime.tryParse((json['timestamp'] ?? '').toString()) ?? DateTime.now(),
      status: (json['status'] ?? '').toString(),
    );
  }
}
