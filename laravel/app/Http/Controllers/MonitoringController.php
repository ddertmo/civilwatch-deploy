<?php

namespace App\Http\Controllers;

use App\Models\CitizenReport;
use App\Models\GovernmentOffice;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Overdue tracking, possible duplicates and the printable summary. Everything
 * is limited to what the signed-in staff user may see (scopeVisibleTo).
 */
class MonitoringController extends Controller
{
    private const MAX_DAYS = 366;
    private const MAX_ROWS = 1000;

    // ── Overdue / office performance ────────────────────────────────────

    // GET /api/analytics/performance
    public function performance(Request $request): JsonResponse
    {
        $targets = Setting::targetDays();
        $reports = CitizenReport::query()->visibleTo($request->user())
            ->whereNotNull('assigned_office_id')
            ->get(['id', 'status', 'priority', 'assigned_office_id', 'assigned_at', 'resolved_at']);

        return response()->json(['success' => true, 'data' => [
            'targets' => $targets,
            'overdue' => $reports->filter(fn ($r) => $r->overdueDays($targets) > 0)->count(),
            'offices' => $this->officeRows($reports, $targets, $request),
        ]]);
    }

    /** One row per office with a staff login that the user may see. */
    private function officeRows(Collection $reports, array $targets, Request $request): array
    {
        $own = CitizenReport::officeAbbreviationFor($request->user());

        return GovernmentOffice::whereIn('abbreviation', $own ? [$own] : CitizenReport::OFFICE_ROLES)
            ->orderBy('abbreviation')
            ->get()
            ->map(function ($office) use ($reports, $targets) {
                $mine = $reports->where('assigned_office_id', $office->id);
                $open = $mine->whereIn('status', CitizenReport::OFFICE_OPEN_STATUSES);
                // Only reports whose working time is known can be measured.
                $done = $mine->where('status', CitizenReport::STATUS_RESOLVED)
                    ->filter(fn ($r) => $r->assigned_at && $r->resolved_at && $r->resolved_at->gte($r->assigned_at));
                $late = $done->filter(fn ($r) => $r->resolved_at->gt($r->dueAt($targets)));

                return [
                    'abbreviation' => $office->abbreviation,
                    'name'         => $office->name,
                    'open'         => $open->count(),
                    'overdue'      => $open->filter(fn ($r) => $r->overdueDays($targets) > 0)->count(),
                    'resolved'     => $mine->where('status', CitizenReport::STATUS_RESOLVED)->count(),
                    'average_days' => $done->isEmpty() ? null
                        : round($done->avg(fn ($r) => $r->assigned_at->diffInSeconds($r->resolved_at) / 86400), 1),
                    'on_time_percent' => $done->isEmpty() ? null
                        : (int) round(($done->count() - $late->count()) / $done->count() * 100),
                ];
            })->all();
    }

    // ── Possible duplicates & nearby reports ─────────────────────────────

    // GET /api/admin/citizen-reports/{id}/similar
    public function similar(Request $request, int $id): JsonResponse
    {
        $report = CitizenReport::query()->visibleTo($request->user())->findOrFail($id);
        $own    = CitizenReport::officeAbbreviationFor($request->user());
        $targets = Setting::targetDays();

        $all = $report->relatedReports(true)
            ->filter(fn (array $m) => $this->maySee($request, $m['report']));

        $format = function (array $m) use ($own, $targets): array {
            /** @var CitizenReport $r */
            $r = $m['report'];
            $item = [
                'id'              => $r->id,
                'referenceNumber' => $r->reference_number,
                'category'        => $r->category,
                'issue'           => $r->concern,
                'description'     => $r->description ?? '',
                'street'          => $r->street,
                'purok'           => $r->purok,
                'barangay'        => $r->barangay,
                'city'            => $r->city,
                'fullAddress'     => $r->fullAddress(),
                'status'          => $r->status,
                'submittedAt'     => $r->created_at?->toIso8601String(),
                'distance_m'      => $m['distance'],
                'relationType'    => $m['relation_type'],
                'imageUrl'        => $r->imageUrls()[0] ?? $r->photo_url,
                'imageUrls'       => $r->imageUrls(),
                'overdueDays'     => $r->overdueDays($targets),
                'isNew'           => $r->isNewReport(),
                'assignedOffice'  => $r->assignedOffice?->name,
            ];

            // Only super_admin sees reporter PII in related reports.
            if ($own === null && $r->citizen) {
                $item['citizen'] = [
                    'fullName'    => $r->citizen->full_name,
                    'phoneNumber' => $r->citizen->phone,
                ];
            }

            return $item;
        };

        $duplicates = $all->where('relation_type', 'potential_duplicate')->take(15)->map($format)->values();
        $nearby     = $all->where('relation_type', 'nearby')->take(15)->map($format)->values();
        $combined   = $all->take(25)->map($format)->values();

        return response()->json(['success' => true, 'data' => [
            'radius_m'        => CitizenReport::DUPLICATE_RADIUS_M,
            'has_location'    => $report->hasLocation(),
            // 'reports' preserves potential duplicates for existing callers/tests.
            'reports'         => $duplicates,
            'nearby_reports'  => $nearby,
            'related_reports' => $combined,
            'counts'          => [
                'duplicates' => $duplicates->count(),
                'nearby'     => $nearby->count(),
                'total'      => $combined->count(),
            ],
        ]]);
    }

    /** Office staff never learn about other offices' reports. */
    private function maySee(Request $request, CitizenReport $report): bool
    {
        $own = CitizenReport::officeAbbreviationFor($request->user());

        return $own === null || $report->assignedOffice?->abbreviation === $own;
    }

    // GET /api/admin/citizen-reports/duplicates — { report id: how many } for
    // pending validation (default), or ?scope=all for { duplicates, nearby, related }
    // across all unfinished reports (super admin).
    public function duplicates(Request $request): JsonResponse
    {
        if ($request->input('scope') === 'all') {
            return response()->json([
                'success' => true,
                'data'    => $this->computeRelatedCounts($request, true),
            ]);
        }

        return response()->json([
            'success' => true,
            'data'    => (object) $this->computeRelatedCounts($request, false)['duplicates'],
        ]);
    }

    // GET /api/admin/citizen-reports/related-counts — office-scoped related counts
    public function relatedCounts(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data'    => $this->computeRelatedCounts($request, true),
        ]);
    }

    /**
     * Single-query spatial-grid computation of potential duplicate & nearby counts.
     *
     * @return array{duplicates: array<int, int>, nearby: array<int, int>, related: array<int, int>}
     */
    private function computeRelatedCounts(Request $request, bool $allUnfinished): array
    {
        $open = CitizenReport::query()
            ->visibleTo($request->user())
            ->whereNotIn('status', [CitizenReport::STATUS_RESOLVED, CitizenReport::STATUS_REJECTED])
            ->whereNotNull('lat')->whereNotNull('lng')
            ->get(['id', 'status', 'concern', 'category', 'street', 'purok', 'barangay', 'lat', 'lng'])
            ->filter(fn ($r) => $r->hasLocation());

        // Sort into ~110 m squares so each report only checks its own square and 8 neighbors.
        $cell = fn (float $v) => (int) floor($v * 1000);
        $grid = [];
        foreach ($open as $r) {
            $grid[$cell($r->lat) . ':' . $cell($r->lng)][] = $r;
        }

        $targets = $allUnfinished
            ? $open
            : $open->whereIn('status', CitizenReport::REJECTABLE_STATUSES);

        $dups    = [];
        $nearby  = [];
        $related = [];

        foreach ($targets as $r) {
            $d = 0;
            $n = 0;
            $cLat = $cell($r->lat);
            $cLng = $cell($r->lng);

            for ($y = -1; $y <= 1; $y++) {
                for ($x = -1; $x <= 1; $x++) {
                    foreach ($grid[($cLat + $y) . ':' . ($cLng + $x)] ?? [] as $other) {
                        if ($other->id === $r->id || ! $r->isNearbyTo($other)) {
                            continue;
                        }
                        if ($r->isSimilarTo($other)) {
                            $d++;
                        } else {
                            $n++;
                        }
                    }
                }
            }

            if ($d > 0) {
                $dups[$r->id] = $d;
            }
            if ($n > 0) {
                $nearby[$r->id] = $n;
            }
            if ($d + $n > 0) {
                $related[$r->id] = $d + $n;
            }
        }

        return [
            'duplicates' => (object) $dups,
            'nearby'     => (object) $nearby,
            'related'    => (object) $related,
        ];
    }

    // ── Printable summary ───────────────────────────────────────────────

    // GET /api/analytics/print?from=&to=&category=&barangay=&status=
    // Submitted in the period. Never contains the reporters' details.
    public function printable(Request $request): JsonResponse
    {
        $request->validate([
            'from'     => 'required|date_format:Y-m-d',
            'to'       => 'required|date_format:Y-m-d|after_or_equal:from',
            'category' => ['nullable', Rule::in(CitizenReport::CATEGORIES)],
            'barangay' => ['nullable', Rule::in(CitizenReport::BARANGAYS)],
            'status'   => ['nullable', Rule::in(CitizenReport::STATUS_ORDER)],
        ]);

        $tz   = config('app.report_timezone', 'Asia/Manila');
        $from = CarbonImmutable::createFromFormat('!Y-m-d', $request->input('from'), $tz);
        $to   = CarbonImmutable::createFromFormat('!Y-m-d', $request->input('to'), $tz);
        if ((int) round($from->diffInDays($to)) + 1 > self::MAX_DAYS) {
            return response()->json(['success' => false, 'message' => 'Choose a period of at most ' . self::MAX_DAYS . ' days.'], 422);
        }

        $query = CitizenReport::query()->visibleTo($request->user())
            ->where('created_at', '>=', $from->utc())
            ->where('created_at', '<', $to->addDay()->utc());
        foreach (['category', 'barangay', 'status'] as $field) {
            $query->when($request->filled($field), fn ($q) => $q->where($field, $request->input($field)));
        }
        $reports = $query->with('assignedOffice')->orderBy('created_at')->orderBy('id')->get();
        $targets = Setting::targetDays();
        $day     = fn ($d) => $d?->copy()->timezone($tz)->format('Y-m-d');

        return response()->json(['success' => true, 'data' => [
            'from'         => $request->input('from'),
            'to'           => $request->input('to'),
            'generated_at' => now()->toIso8601String(),
            'generated_by' => $request->user()->name,
            'office'       => CitizenReport::officeAbbreviationFor($request->user()),
            'targets'      => $targets,
            'total'        => $reports->count(),
            'overdue'      => $reports->filter(fn ($r) => $r->overdueDays($targets) > 0)->count(),
            'by_status'    => $this->counts($reports, 'status', CitizenReport::STATUS_ORDER),
            'by_category'  => $this->counts($reports, 'category', CitizenReport::CATEGORIES),
            'by_concern'   => $this->counts($reports, 'concern'),
            'by_barangay'  => $reports->groupBy('barangay')->map(fn ($g, $name) => [
                'name'     => (string) $name,
                'count'    => $g->count(),
                'resolved' => $g->where('status', CitizenReport::STATUS_RESOLVED)->count(),
            ])->sortBy([['count', 'desc'], ['name', 'asc']])->values(),
            'offices'      => $this->officeRows($reports, $targets, $request),
            'truncated'    => $reports->count() > self::MAX_ROWS,
            'rows'         => $reports->take(self::MAX_ROWS)->map(fn ($r) => [
                'reference' => $r->reference_number,
                'date'      => $day($r->created_at),
                'category'  => $r->category,
                'concern'   => $r->concern,
                'barangay'  => $r->barangay,
                'priority'  => $r->priority,
                'status'    => $r->status,
                'office'    => $r->assignedOffice?->abbreviation,
                'due'       => $day($r->dueAt($targets)),
                'resolved'  => $day($r->resolved_at),
                'overdue'   => $r->overdueDays($targets),
            ])->values(),
        ]]);
    }

    /** [{name, count}] — in a fixed order, or most frequent first. */
    private function counts(Collection $reports, string $column, ?array $order = null): array
    {
        $n = $reports->countBy($column);
        if ($order !== null) {
            return array_map(fn ($name) => ['name' => $name, 'count' => $n[$name] ?? 0], $order);
        }

        return $n->map(fn ($count, $name) => ['name' => (string) $name, 'count' => $count])
            ->sortBy([['count', 'desc'], ['name', 'asc']])->values()->all();
    }
}
