<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CitizenReport;
use App\Models\GovernmentOffice;
use App\Models\ReportActivity;
use App\Models\Setting;
use App\Support\Csv;
use App\Support\ReportPhoto;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminCitizenReportController extends Controller
{
    // ─────────────────────────────────────────────────────────────────────
    // GET /api/admin/citizen-reports
    // Full list with filters for admin panel.
    // ─────────────────────────────────────────────────────────────────────
    public function index(Request $request): JsonResponse
    {
        $query = CitizenReport::with(['citizen', 'assignedOffice', 'activities'])
            ->orderBy('created_at', 'desc');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }
        if ($request->filled('barangay')) {
            $query->where('barangay', $request->barangay);
        }
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('reference_number', 'like', "%{$s}%")
                  ->orWhere('concern', 'like', "%{$s}%")
                  ->orWhere('street', 'like', "%{$s}%")
                  ->orWhere('purok', 'like', "%{$s}%")
                  ->orWhere('barangay', 'like', "%{$s}%")
                  ->orWhere('landmark', 'like', "%{$s}%")
                  ->orWhere('description', 'like', "%{$s}%")
                  ->orWhereHas('citizen', fn ($cq) => $cq->where('full_name', 'like', "%{$s}%"));
            });
        }

        // Office staff only ever see the reports handed to their own office;
        // the super admin still sees every report.
        $query->visibleTo($request->user());

        // The admin HTML pages pass ?limit=200/500 expecting all matching rows
        // in one shot; the Blade admin defaults to 25 per page. Honor both
        // without letting a caller page through unbounded results.
        $perPage = (int) ($request->input('per_page', $request->input('limit', 25)));
        $perPage = max(1, min($perPage, 500));

        $reports = $query->paginate($perPage);
        $targets = Setting::targetDays(); // once, not per row

        return response()->json([
            'success' => true,
            'data'    => [
                'data'          => $reports->getCollection()->map(fn($r) => $r->toStaffArray($targets))->values(),
                'current_page'  => $reports->currentPage(),
                'last_page'     => $reports->lastPage(),
                'per_page'      => $reports->perPage(),
                'total'         => $reports->total(),
            ],
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    // GET /api/admin/citizen-reports/{id}
    // ─────────────────────────────────────────────────────────────────────
    public function show(Request $request, string $id): JsonResponse
    {
        // Same office scope as index(): a CEO user can no longer open CENRO,
        // unassigned or rejected reports (and their reporter's PII) by id or
        // by guessing the sequential reference number. Out of scope → 404.
        $query = CitizenReport::with(['citizen', 'assignedOffice', 'activities'])
            ->visibleTo($request->user());

        // Accept either the numeric id or the human reference number
        // (e.g. CW-2026-00125) so the office pages can link by reference.
        $report = ctype_digit($id)
            ? $query->findOrFail((int) $id)
            : $query->where('reference_number', $id)->firstOrFail();

        return response()->json(['success' => true, 'data' => $report->toStaffArray()]);
    }

    // ─────────────────────────────────────────────────────────────────────
    // POST /api/admin/citizen-reports/{id}/validate
    // Admin approves: Submitted / Pending Validation → Approved (is_public=true)
    // ─────────────────────────────────────────────────────────────────────
    public function validate(int $id): JsonResponse
    {
        $report = CitizenReport::findOrFail($id);

        if ($report->status !== CitizenReport::STATUS_SUBMITTED
            && $report->status !== CitizenReport::STATUS_PENDING_VALIDATION) {
            return response()->json([
                'success' => false,
                'message' => 'Report is not in a validatable state.',
            ], 422);
        }

        // Persist the APPROVED status (transitionTo also publishes it:
        // is_public = true) — every screen downstream keys off this.
        try {
            $report->transitionTo(CitizenReport::STATUS_APPROVED);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 409);
        }
        AuditLog::recordStatus($report);

        return response()->json([
            'success' => true,
            'message' => 'Report approved and published to community map.',
            'data'    => $report->fresh(['activities', 'assignedOffice'])->toStaffArray(),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    // POST /api/admin/citizen-reports/{id}/assign
    // Body: { office_id }
    // Only APPROVED reports that have not been assigned yet may be assigned.
    // ─────────────────────────────────────────────────────────────────────
    public function assign(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'office_id' => 'required|exists:government_offices,id',
            'notes'     => 'nullable|string|max:500',
        ]);

        $report = CitizenReport::findOrFail($id);
        $office = GovernmentOffice::findOrFail($request->office_id);

        // Only offices with a staff login can ever work on a report.
        if (! $office->isAssignable()) {
            return response()->json([
                'success' => false,
                'message' => "{$office->name} cannot receive reports (inactive, or it has no staff login).",
            ], 422);
        }

        if ($report->status !== CitizenReport::STATUS_APPROVED) {
            return response()->json([
                'success' => false,
                'message' => 'Only approved reports can be assigned to an office.',
            ], 422);
        }

        if ($report->assigned_office_id !== null) {
            return response()->json([
                'success' => false,
                'message' => 'This report is already assigned to an office.',
            ], 422);
        }

        // Office + status are written together under a row lock. If another
        // admin assigned it a moment ago, the locked re-read sees the new
        // status and the move is refused instead of overwriting their office.
        try {
            $report->transitionTo(
                CitizenReport::STATUS_ASSIGNED,
                null,
                $office->name,
                ['assigned_office_id' => $office->id, 'assignment_note' => $request->input('notes')],
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => 'This report was changed by someone else. Please reload it.',
            ], 409);
        }

        AuditLog::record('assign', "Assigned report {$report->reference_number} to {$office->abbreviation}");

        return response()->json([
            'success' => true,
            'message' => "Report assigned to {$office->name}.",
            'data'    => $report->fresh(['activities', 'assignedOffice'])->toStaffArray(),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    // POST /api/admin/citizen-reports/{id}/status
    // Body: { status, description (optional) }
    // Admin can move status to any value in the flow, except that a rejection
    // is only legal while the report is still awaiting validation.
    // The assigned office (CEO/CENRO) may also call this, but only for its own
    // reports and only along the repair workflow (Assigned → In Progress →
    // Resolved). Validation, approval and rejection stay super-admin only.
    // ─────────────────────────────────────────────────────────────────────
    public function updateStatus(Request $request, string $id): JsonResponse
    {
        $request->validate([
            'status'      => ['required', Rule::in(CitizenReport::STATUS_ORDER)],
            // A rejection without a reason gives the reporter nothing to act
            // on, so the note is mandatory exactly when it matters.
            'description' => [
                'required_if:status,' . CitizenReport::STATUS_REJECTED,
                'nullable',
                'string',
                'max:500',
            ],
        ]);

        // Accept either the numeric id or the human reference number, matching
        // show() — the office pages link and post by reference (CW-…).
        $query = CitizenReport::with('assignedOffice');
        $report = ctype_digit($id)
            ? $query->findOrFail((int) $id)
            : $query->where('reference_number', $id)->firstOrFail();

        $user = $request->user();

        if ($user && $user->role !== 'super_admin') {
            if (! in_array($user->role, ['ceo', 'cenro'], true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'You are not allowed to update report statuses.',
                ], 403);
            }

            $expectedOffice = $user->role === 'ceo' ? 'CEO' : 'CENRO';
            if (! $report->assignedOffice
                || $report->assignedOffice->abbreviation !== $expectedOffice) {
                return response()->json([
                    'success' => false,
                    'message' => 'You may only update reports assigned to your office.',
                ], 403);
            }

            if (! in_array($request->status, [
                CitizenReport::STATUS_ASSIGNED,
                CitizenReport::STATUS_IN_PROGRESS,
                CitizenReport::STATUS_RESOLVED,
            ], true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Offices can only move a report to Assigned, In Progress or Resolved.',
                ], 422);
            }
        }

        if ($request->status === CitizenReport::STATUS_REJECTED
            && ! in_array($report->status, CitizenReport::REJECTABLE_STATUSES, true)) {
            return response()->json([
                'success' => false,
                'message' => 'A report can only be rejected before it is assigned to an office.',
            ], 422);
        }

        if ($request->status === CitizenReport::STATUS_ASSIGNED && $report->assigned_office_id === null) {
            return response()->json([
                'success' => false,
                'message' => 'Use "Assign to office" to hand this report to an office.',
            ], 422);
        }

        if ($report->status !== $request->status && ! $report->canTransitionTo($request->status)) {
            return response()->json([
                'success' => false,
                'message' => "A report cannot move from '{$report->status}' to '{$request->status}'.",
            ], 422);
        }

        try {
            if ($report->transitionTo($request->status, $request->description)) {
                AuditLog::recordStatus($report);
            }
        } catch (\InvalidArgumentException $e) {
            // Status changed between the check above and the locked write.
            return response()->json(['success' => false, 'message' => $e->getMessage()], 409);
        }

        return response()->json([
            'success' => true,
            'message' => 'Status updated.',
            'data'    => $report->fresh(['activities', 'assignedOffice'])->toStaffArray(),
        ]);
    }

    // ---------------------------------------------------------------------
    // POST /api/admin/citizen-reports/{id}/priority
    // Only authorized personnel of the office currently assigned to the
    // report may change its priority. TAPik/Super Admin and personnel of
    // other offices are denied on the server.
    // ---------------------------------------------------------------------
    public function updatePriority(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'priority'       => ['nullable', Rule::in(['Low', 'Medium', 'High', 'Urgent'])],
            'condition_tags' => ['nullable', 'array'],
            'condition_tags.*' => ['string', Rule::in(['Natural Disaster', "Mayor's Approval / Permit Priority"])],
        ]);

        $report = CitizenReport::with('assignedOffice')->findOrFail($id);
        $user   = $request->user();

        if (! in_array($user->role, ['ceo', 'cenro'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Priority updates are restricted to the assigned office.',
            ], 403);
        }

        $expectedOffice = $user->role === 'ceo' ? 'CEO' : 'CENRO';
        if (! $report->assignedOffice
            || $report->assignedOffice->abbreviation !== $expectedOffice) {
            return response()->json([
                'success' => false,
                'message' => 'You may only change priority for reports assigned to your office.',
            ], 403);
        }

        $update = ['condition_tags' => $request->condition_tags ?? []];
        // Only update priority when explicitly sent
        if ($request->filled('priority')) {
            $update['priority'] = $request->priority;
        }
        $report->update($update);
        $logPriority = $request->filled('priority') ? $request->priority : ($report->priority ?? '—');
        AuditLog::record('priority', "Report {$report->reference_number}: priority set to {$logPriority}");

        return response()->json([
            'success' => true,
            'message' => 'Priority updated.',
            'data'    => $report->fresh(['activities', 'assignedOffice'])->toStaffArray(),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    // GET /api/admin/citizen-reports/map
    // Public reports with coordinates for map view.
    // Map shows only reports that have left the validation queue: Approved,
    // Assigned to Office, In Progress, Resolved. Never Submitted / Pending
    // Validation / Rejected.
    // ─────────────────────────────────────────────────────────────────────
    public function map(Request $request): JsonResponse
    {
        $query = CitizenReport::with('assignedOffice')
            ->where('is_public', true)
            ->whereIn('status', [
                CitizenReport::STATUS_APPROVED,
                CitizenReport::STATUS_ASSIGNED,
                CitizenReport::STATUS_IN_PROGRESS,
                CitizenReport::STATUS_RESOLVED,
            ])
            ->whereNotNull('lat')
            ->whereNotNull('lng')
            ->visibleTo($request->user())
            ->latest()
            ->limit(2000); // bounded payload; the map never needs more

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        $reports = $query->get()->map(fn($r) => [
            'id'              => $r->id,
            'referenceNumber' => $r->reference_number,
            'category'        => $r->category,
            'concern'         => $r->concern,
            'description'     => $r->description ?? '',
            'status'          => $r->status,
            'street'          => $r->street,
            'purok'           => $r->purok,
            'barangay'        => $r->barangay,
            'city'            => $r->city,
            'fullAddress'     => $r->fullAddress(),
            'submittedAt'     => $r->created_at?->toIso8601String(),
            'imageUrl'        => $r->imageUrls()[0] ?? $r->photo_url,
            'imageUrls'       => $r->imageUrls(),
            'lat'             => $r->lat,
            'lng'             => $r->lng,
            'assignedOffice'  => $r->assignedOffice?->name,
            'isPublic'        => $r->is_public,
        ]);

        return response()->json(['success' => true, 'data' => $reports]);
    }

    // ─────────────────────────────────────────────────────────────────────
    // GET /api/admin/citizen-reports/summary
    // Dashboard stat counts.
    // ─────────────────────────────────────────────────────────────────────
    public function summary(Request $request): JsonResponse
    {
        $counts  = CitizenReport::statusCounts($request->user());
        $targets = Setting::targetDays();

        // Overdue = pending reports submitted more than 1 day ago (not yet approved/rejected)
        $overdue = CitizenReport::query()
            ->visibleTo($request->user())
            ->whereIn('status', [CitizenReport::STATUS_SUBMITTED, CitizenReport::STATUS_PENDING_VALIDATION])
            ->where('created_at', '<', now()->subDay())
            ->count();

        $newReports = CitizenReport::query()
            ->visibleTo($request->user())
            ->where(function ($q) {
                $q->where('status', CitizenReport::STATUS_SUBMITTED)
                  ->orWhere(function ($pq) {
                      $pq->where('status', CitizenReport::STATUS_PENDING_VALIDATION)
                         ->where('created_at', '>=', now()->subHours(24));
                  });
            })
            ->count();

        return response()->json([
            'success' => true,
            'data'    => $counts + [
                'overdue' => $overdue,
                'new'     => $newReports,
            ],
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    // GET /api/admin/citizen-reports/activities
    // Latest real report activities scoped to the caller.
    // ─────────────────────────────────────────────────────────────────────
    public function activities(Request $request): JsonResponse
    {
        $limit = max(1, min((int) $request->input('limit', 8), 25));

        $rows = ReportActivity::query()
            ->with(['citizenReport' => fn ($q) => $q->with('assignedOffice')])
            ->whereHas('citizenReport', fn ($q) => $q->visibleTo($request->user()))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(function (ReportActivity $a) {
                $r = $a->citizenReport;

                return [
                    'id'              => $a->id,
                    'reportId'        => $r?->id,
                    'referenceNumber' => $r?->reference_number,
                    'concern'         => $r?->concern,
                    'category'        => $r?->category,
                    'fullAddress'     => $r?->fullAddress(),
                    'barangay'        => $r?->barangay,
                    'assignedOffice'  => $r?->assignedOffice?->name,
                    'title'           => $a->title,
                    'description'     => $a->description,
                    'status'          => $a->status,
                    'timestamp'       => $a->created_at?->toIso8601String(),
                ];
            })
            ->values();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    // POST /api/admin/citizen-reports/{id}/after-photo  (multipart: photo)
    // The assigned office documents its work; replacing deletes the old file.
    public function afterPhoto(Request $request, int $id): JsonResponse
    {
        $request->validate(['photo' => 'required|file|mimes:jpg,jpeg,png,webp|max:5120']);

        $report = CitizenReport::with('assignedOffice')->visibleTo($request->user())->findOrFail($id);

        if (! in_array($report->status, [
            CitizenReport::STATUS_ASSIGNED, CitizenReport::STATUS_IN_PROGRESS, CitizenReport::STATUS_RESOLVED,
        ], true)) {
            return response()->json([
                'success' => false,
                'message' => 'An after photo can only be added once the report is assigned to an office.',
            ], 422);
        }

        $old   = $report->after_photo_url;
        $photo = ReportPhoto::store($request->file('photo'));
        $report->update(['after_photo_url' => $photo['url']]);
        ReportActivity::create([
            'citizen_report_id' => $report->id,
            'title'             => $old ? 'After Photo Replaced' : 'After Photo Added',
            'description'       => 'The office uploaded a photo of the completed work.',
            'status'            => $report->status,
            'created_at'        => now(),
        ]);
        ReportPhoto::deleteByUrl($old);
        AuditLog::record('photo', "Report {$report->reference_number}: after photo " . ($old ? 'replaced' : 'added'));

        return response()->json([
            'success' => true,
            'message' => 'After photo saved.',
            'data'    => $report->fresh(['activities', 'assignedOffice'])->toStaffArray(),
        ]);
    }

    // GET /api/admin/citizen-reports/export?from=&to=&status=  (CSV)
    // Leaves out the reporter's name and phone: exported files get passed on.
    public function export(Request $request): StreamedResponse
    {
        $request->validate([
            'from'   => 'nullable|date_format:Y-m-d',
            'to'     => 'nullable|date_format:Y-m-d',
            'status' => ['nullable', Rule::in(CitizenReport::STATUS_ORDER)],
        ]);
        $tz  = config('app.report_timezone');
        $day = fn (string $k) => CarbonImmutable::createFromFormat('!Y-m-d', $request->input($k), $tz);
        $at  = fn ($d) => $d?->copy()->timezone($tz)->format('Y-m-d H:i');

        $query = CitizenReport::with('assignedOffice')->visibleTo($request->user())
            ->when($request->filled('from'), fn ($q) => $q->where('created_at', '>=', $day('from')->utc()))
            ->when($request->filled('to'), fn ($q) => $q->where('created_at', '<', $day('to')->addDay()->utc()))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')));

        AuditLog::record('export', 'Exported reports (CSV)');

        return Csv::download('civilwatch-reports-' . CarbonImmutable::now($tz)->format('Y-m-d') . '.csv',
            ['Reference', 'Submitted', 'Category', 'Concern', 'Description', 'Street', 'Purok', 'Barangay', 'Landmark',
                'Latitude', 'Longitude', 'Severity', 'Priority', 'Status', 'Assigned office', 'Resolved'],
            (function () use ($query, $at) {
                foreach ($query->lazyById(500) as $r) {
                    yield [$r->reference_number, $at($r->created_at), $r->category, $r->concern, $r->description, $r->street,
                        $r->purok, $r->barangay, $r->landmark, $r->lat, $r->lng, $r->severity, $r->priority, $r->status,
                        $r->assignedOffice?->name, $at($r->resolved_at)];
                }
            })());
    }
}
