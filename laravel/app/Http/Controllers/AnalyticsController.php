<?php

namespace App\Http\Controllers;

use App\Models\Citizen;
use App\Models\CitizenReport;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Analytics for the admin/office dashboards.
 *
 * Every endpoint is scoped to the caller (super admin → all reports; CEO /
 * CENRO → their office only, via CitizenReport::scopeVisibleTo) and computed
 * with grouped queries: one query per chart instead of one COUNT per bucket
 * (the old summary ran 8 queries, the trends 5-6, and full() ~24 plus a JSON
 * encode/decode of every sub-response). Response shapes are unchanged, except
 * that status_distribution now includes 'Approved' (it was silently missing).
 */
class AnalyticsController extends Controller
{
    private const MAX_DAYS = 366;

    // GET /api/analytics/summary
    public function summary(Request $request): JsonResponse
    {
        return $this->ok($this->summaryData($request));
    }

    // GET /api/analytics/status-distribution
    public function statusDistribution(Request $request): JsonResponse
    {
        return $this->ok($this->statusData($request));
    }

    // GET /api/analytics/by-category
    public function byCategory(Request $request): JsonResponse
    {
        return $this->ok($this->categoryData($request));
    }

    // GET /api/analytics/top-issues
    public function topIssues(Request $request): JsonResponse
    {
        return $this->ok($this->topData($request, 'concern'));
    }

    // GET /api/analytics/top-barangays
    public function topBarangays(Request $request): JsonResponse
    {
        return $this->ok($this->topData($request, 'barangay'));
    }

    // GET /api/analytics/weekly-trend  (last 5 weeks)
    public function weeklyTrend(Request $request): JsonResponse
    {
        return $this->ok($this->weeklyData($request));
    }

    // GET /api/analytics/monthly-trend (last 6 months)
    public function monthlyTrend(Request $request): JsonResponse
    {
        return $this->ok($this->monthlyData($request));
    }

    // GET /api/analytics — all chart data in one request (Analytics pages)
    public function full(Request $request): JsonResponse
    {
        return $this->ok([
            'summary'             => $this->summaryData($request),
            'status_distribution' => $this->statusData($request),
            'by_category'         => $this->categoryData($request),
            'top_issues'          => $this->topData($request, 'concern'),
            'top_barangays'       => $this->topData($request, 'barangay'),
            'weekly_trend'        => $this->weeklyData($request),
            'monthly_trend'       => $this->monthlyData($request),
        ]);
    }

    /**
     * GET /api/analytics/daily — per-day dashboard (super_admin only).
     *
     *   ?days=30                        last N days, today included (1–366)
     *   ?from=YYYY-MM-DD&to=YYYY-MM-DD  explicit range (max 366 days)
     *
     * Days are calendar days in config('app.report_timezone').
     */
    public function daily(Request $request): JsonResponse
    {
        $request->validate([
            'days' => 'nullable|integer|between:1,' . self::MAX_DAYS,
            'from' => 'nullable|date_format:Y-m-d',
            'to'   => 'nullable|date_format:Y-m-d',
        ]);

        $tz    = $this->tz();
        $today = CarbonImmutable::now($tz)->startOfDay();
        $day   = fn (string $key) => CarbonImmutable::createFromFormat('!Y-m-d', $request->input($key), $tz);

        $to   = $request->filled('to') ? $day('to')->min($today) : $today;
        $from = $request->filled('from')
            ? $day('from')
            : $to->subDays((int) ($request->input('days') ?: 30) - 1);

        if ($from > $to) {
            return $this->invalid('The start date must be on or before the end date, and not in the future.');
        }
        $length = (int) round($from->diffInDays($to)) + 1;
        if ($length > self::MAX_DAYS) {
            return $this->invalid('Choose a range of at most ' . self::MAX_DAYS . ' days.');
        }

        return $this->ok($this->dailyData($request, $from, $to, $today));
    }

    // ── Builders ────────────────────────────────────────────────────────

    private function summaryData(Request $request): array
    {
        $c = CitizenReport::statusCounts($request->user());

        return [
            'total_reports'      => $c['total'],
            // Kept as before: "pending" on the analytics cards = waiting for
            // the admin (Submitted + Pending Validation).
            'pending_validation' => $c['pending_validation'] + $c['submitted'],
            'approved'           => $c['approved'],
            'assigned'           => $c['assigned'],
            'in_progress'        => $c['in_progress'],
            'resolved'           => $c['resolved'],
            'rejected'           => $c['rejected'],
            'overdue'            => $this->overdueCount($request),
        ];
    }

    private function overdueCount(Request $request): int
    {
        $targets = Setting::targetDays();

        return $this->scoped($request)
            ->whereIn('status', CitizenReport::OFFICE_OPEN_STATUSES)
            ->whereNotNull('assigned_at')
            // Nothing assigned within the shortest target can be overdue yet.
            ->where('assigned_at', '<', now()->subDays(min($targets)))
            ->get(['id', 'status', 'priority', 'assigned_at'])
            ->filter(fn ($r) => $r->overdueDays($targets) > 0)
            ->count();
    }

    private function statusData(Request $request): array
    {
        $rows = $this->scoped($request)
            ->select('status', DB::raw('COUNT(*) as count'))
            ->groupBy('status')
            ->pluck('count', 'status');

        $labels = CitizenReport::STATUS_ORDER; // includes Approved
        $data   = array_map(fn ($s) => (int) ($rows[$s] ?? 0), $labels);

        return ['labels' => $labels, 'data' => $data, 'percentages' => $this->percentages($data)];
    }

    private function categoryData(Request $request): array
    {
        $rows = $this->scoped($request)
            ->select('category', DB::raw('COUNT(*) as count'))
            ->groupBy('category')
            ->pluck('count', 'category');

        $labels = [];
        $data   = [];
        foreach (CitizenReport::CATEGORIES as $c) {
            $n = (int) ($rows[$c] ?? 0);
            if ($n > 0) {
                $labels[] = $c;
                $data[]   = $n;
            }
        }

        return ['labels' => $labels, 'data' => $data, 'percentages' => $this->percentages($data)];
    }

    private function topData(Request $request, string $column): array
    {
        $rows = $this->scoped($request)
            ->select($column, DB::raw('COUNT(*) as count'))
            ->whereNotNull($column)
            ->groupBy($column)
            ->orderByDesc('count')
            ->limit(10)
            ->get();

        return [
            'labels' => $rows->pluck($column)->toArray(),
            'data'   => $rows->pluck('count')->map(fn ($n) => (int) $n)->toArray(),
        ];
    }

    private function dailyData(Request $request, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $today): array
    {
        $days = [];
        for ($d = $from; $d <= $to; $d = $d->addDay()) {
            $days[$d->format('Y-m-d')] = ['concerns' => [], 'new_citizens' => 0];
        }

        // One light query for the range (two columns, no models); the day is
        // worked out in PHP because SQLite and MySQL disagree on timezones.
        $overall = [];
        foreach ($this->inRange($this->scoped($request), $from, $to)->toBase()->get(['concern', 'created_at']) as $row) {
            $key     = $this->localDay($row->created_at);
            $concern = trim((string) $row->concern) ?: 'Unspecified';
            $days[$key]['concerns'][$concern] = ($days[$key]['concerns'][$concern] ?? 0) + 1;
            $overall[$concern] = ($overall[$concern] ?? 0) + 1;
        }
        foreach ($this->inRange(Citizen::query(), $from, $to)->toBase()->pluck('created_at') as $createdAt) {
            $days[$this->localDay($createdAt)]['new_citizens']++;
        }

        $rows    = [];
        $busiest = null;
        foreach ($days as $date => $info) {
            $breakdown = $this->ranked($info['concerns']);
            $row = [
                'date'          => $date,
                'total'         => array_sum($info['concerns']),
                // Every concern that shares the day's highest count, so a tie
                // is shown as a tie instead of picking one arbitrarily.
                'most_frequent' => $this->leaders($breakdown),
                'breakdown'     => $breakdown,
                'new_citizens'  => $info['new_citizens'],
            ];
            $rows[] = $row;
            if ($row['total'] > 0 && ($busiest === null || $row['total'] > $busiest['total'])) {
                $busiest = ['date' => $date, 'total' => $row['total']];
            }
        }

        $inRange  = array_sum(array_column($rows, 'total'));
        $ranked   = $this->ranked($overall);
        $citizens = Citizen::count();
        $staff    = User::count();

        return [
            'range'  => [
                'from'     => $from->format('Y-m-d'),
                'to'       => $to->format('Y-m-d'),
                'days'     => count($rows),
                'timezone' => $this->tz(),
            ],
            'totals' => [
                'reports'           => $this->scoped($request)->count(),
                'reports_in_range'  => $inRange,
                'reports_today'     => $this->inRange($this->scoped($request), $today, $today)->count(),
                'reports_yesterday' => $this->inRange($this->scoped($request), $today->subDay(), $today->subDay())->count(),
                'average_per_day'   => round($inRange / count($rows), 1),
                'users'             => $citizens + $staff,
                'citizens'          => $citizens,
                'active_citizens'   => Citizen::where('is_active', true)->count(),
                'staff'             => $staff,
                'new_citizens_in_range' => array_sum(array_column($rows, 'new_citizens')),
            ],
            'busiest_day'   => $busiest,
            'most_frequent' => $this->leaders($ranked),
            'top_concerns'  => array_slice($ranked, 0, 10),
            'days'          => $rows,
        ];
    }

    /**
     * Limit a query to whole local days. Bounds are converted to UTC first:
     * the query builder formats dates as-is, without converting the timezone.
     */
    private function inRange(Builder $query, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $query
            ->where('created_at', '>=', $from->utc())
            ->where('created_at', '<', $to->addDay()->utc());
    }

    /** Local calendar day of a raw UTC database timestamp. */
    private function localDay(string $utc): string
    {
        return CarbonImmutable::parse($utc, 'UTC')->setTimezone($this->tz())->format('Y-m-d');
    }

    /** [concern => n] → [{concern, count}], highest first, then A–Z. */
    private function ranked(array $counts): array
    {
        uksort($counts, fn ($a, $b) => [$counts[$b], (string) $a] <=> [$counts[$a], (string) $b]);

        return array_map(
            fn ($concern, $count) => ['concern' => (string) $concern, 'count' => $count],
            array_keys($counts),
            array_values($counts),
        );
    }

    /** The entries of a ranked list that share the highest count. */
    private function leaders(array $ranked): array
    {
        return array_values(array_filter($ranked, fn ($r) => $r['count'] === $ranked[0]['count']));
    }

    private function tz(): string
    {
        return config('app.report_timezone', 'Asia/Manila');
    }

    private function weeklyData(Request $request): array
    {
        $weeks   = 5;
        $buckets = [];
        for ($i = $weeks - 1; $i >= 0; $i--) {
            $start = now($this->tz())->startOfWeek()->subWeeks($i);
            $buckets[] = [$start, (clone $start)->endOfWeek()];
        }

        $counts = $this->bucketCounts($request, $buckets);

        return [
            'labels' => array_map(fn ($b) => $b[0]->format('M d') . '–' . $b[1]->format('M d'), $buckets),
            'data'   => $counts,
        ];
    }

    private function monthlyData(Request $request): array
    {
        $months  = 6;
        $buckets = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $start = now($this->tz())->startOfMonth()->subMonths($i);
            $buckets[] = [$start, (clone $start)->endOfMonth()];
        }

        $counts = $this->bucketCounts($request, $buckets);

        return [
            'labels' => array_map(fn ($b) => $b[0]->format('M Y'), $buckets),
            'data'   => $counts,
        ];
    }

    /**
     * One range query (index-friendly: created_at BETWEEN, no YEAR()/MONTH()
     * wrappers), then counts per [start, end] bucket in PHP. Only the
     * created_at column of the window is fetched, so it stays light.
     *
     * @param  array<int, array{0: CarbonInterface, 1: CarbonInterface}>  $buckets
     * @return int[]
     */
    private function bucketCounts(Request $request, array $buckets): array
    {
        $from = $buckets[0][0];
        $to   = $buckets[count($buckets) - 1][1];

        $stamps = $this->scoped($request)
            // UTC bounds: the buckets are local (Philippine) weeks / months.
            ->whereBetween('created_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->pluck('created_at');

        $counts = array_fill(0, count($buckets), 0);
        foreach ($stamps as $ts) {
            foreach ($buckets as $i => [$start, $end]) {
                if ($ts >= $start && $ts <= $end) {
                    $counts[$i]++;
                    break;
                }
            }
        }

        return $counts;
    }

    private function percentages(array $data): array
    {
        $total = array_sum($data);

        return array_map(fn ($n) => $total > 0 ? round(($n / $total) * 100, 1) . '%' : '0%', $data);
    }

    private function scoped(Request $request): Builder
    {
        return CitizenReport::query()->visibleTo($request->user());
    }

    private function invalid(string $message): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], 422);
    }

    private function ok(array $data): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data]);
    }
}
