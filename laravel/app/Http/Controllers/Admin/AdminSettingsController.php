<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ConcernType;
use App\Models\Setting;
use App\Support\Csv;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Settings page: settings, report categories and system logs. */
class AdminSettingsController extends Controller
{
    // ── Settings ────────────────────────────────────────────────────────

    // GET /api/settings — every staff role (names, formats, idle logout)
    public function show(): JsonResponse
    {
        return response()->json(['success' => true, 'data' => Setting::allValues()]);
    }

    // PUT /api/admin/settings — super admin; send only what changes
    public function update(Request $request): JsonResponse
    {
        $new     = $request->validate(Setting::rules());
        $before  = Setting::allValues();
        Setting::put($new);
        $after   = Setting::allValues();
        $changed = array_keys(array_filter($after, fn ($v, $k) => $v !== $before[$k], ARRAY_FILTER_USE_BOTH));

        if ($changed) {
            $text = fn ($v) => is_bool($v) ? ($v ? 'on' : 'off') : (string) $v;
            AuditLog::record('settings', 'Changed ' . implode(', ', array_map(
                fn ($k) => str_replace('_', ' ', $k) . ' to ' . $text($after[$k]),
                $changed,
            )));
        }

        return response()->json(['success' => true, 'message' => 'Settings saved.', 'data' => $after]);
    }

    // ── Report categories (concern types) ───────────────────────────────

    // GET /api/mobile/concerns — public, the app's report form
    public function publicConcerns(): JsonResponse
    {
        $types = ConcernType::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();

        return response()->json(['success' => true, 'data' => collect(ConcernType::CATEGORIES)->mapWithKeys(
            fn ($c) => [$c => $types->where('category', $c)
                ->map(fn ($t) => ['name' => $t->name, 'description' => $t->description ?? ''])->values()],
        )]);
    }

    // GET /api/admin/concern-types
    public function concerns(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data'    => ConcernType::orderBy('category')->orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    // POST /api/admin/concern-types
    public function storeConcern(Request $request): JsonResponse
    {
        $data = $request->validate($this->concernRules($request));
        $data['sort_order'] = (int) ConcernType::where('category', $data['category'])->max('sort_order') + 1;
        $type = ConcernType::create($data + ['is_active' => true]);
        AuditLog::record('category', "Added category {$type->category} / {$type->name}");

        return response()->json(['success' => true, 'message' => 'Category added.', 'data' => $type], 201);
    }

    // PUT /api/admin/concern-types/{id}
    public function updateConcern(Request $request, int $id): JsonResponse
    {
        $type = ConcernType::findOrFail($id);
        $data = $request->validate($this->concernRules($request, $type));
        unset($data['category']); // moving between categories would reroute it to another office

        if (($data['is_active'] ?? true) === false && $this->isLastActive($type)) {
            return $this->lastActiveError($type);
        }

        $type->update($data);
        AuditLog::record('category', "Changed category {$type->category} / {$type->name}"
            . (array_key_exists('is_active', $data) ? ($type->is_active ? ' (active)' : ' (inactive)') : ''));

        return response()->json(['success' => true, 'message' => 'Category saved.', 'data' => $type]);
    }

    // DELETE /api/admin/concern-types/{id}
    public function destroyConcern(int $id): JsonResponse
    {
        $type = ConcernType::findOrFail($id);
        if ($this->isLastActive($type)) {
            return $this->lastActiveError($type);
        }
        $type->delete();
        AuditLog::record('category', "Deleted category {$type->category} / {$type->name}");

        return response()->json(['success' => true, 'message' => 'Category deleted. Existing reports keep it.']);
    }

    // POST /api/admin/concern-types/reorder { category, ids: [...] }
    public function reorderConcerns(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(ConcernType::CATEGORIES)],
            'ids'      => 'required|array',
            'ids.*'    => 'integer|distinct',
        ]);
        $existing = ConcernType::where('category', $data['category'])->pluck('id')->sort()->values()->all();
        $ids = array_map('intval', $data['ids']);
        $sorted = $ids;
        sort($sorted);
        if ($sorted !== $existing) {
            return response()->json(['success' => false, 'message' => 'The list changed meanwhile. Please reload the page.'], 409);
        }

        DB::transaction(function () use ($ids) {
            foreach ($ids as $i => $id) {
                ConcernType::whereKey($id)->update(['sort_order' => $i]);
            }
        });
        AuditLog::record('category', "Reordered {$data['category']} categories");

        return response()->json(['success' => true, 'message' => 'Order saved.']);
    }

    private function concernRules(Request $request, ?ConcernType $type = null): array
    {
        $category = $type?->category ?? $request->input('category');

        return [
            'category'    => [$type ? 'sometimes' : 'required', Rule::in(ConcernType::CATEGORIES)],
            'name'        => [$type ? 'sometimes' : 'required', 'required', 'string', 'max:100',
                Rule::unique('concern_types', 'name')->where('category', $category)->ignore($type?->id)],
            'description' => 'nullable|string|max:255',
            'is_active'   => 'sometimes|boolean',
        ];
    }

    /** Without any active type, citizens could not report in that category. */
    private function isLastActive(ConcernType $type): bool
    {
        return $type->is_active
            && ConcernType::where('category', $type->category)->where('is_active', true)->count() <= 1;
    }

    private function lastActiveError(ConcernType $type): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => "{$type->category} needs at least one active category, or citizens could not report there.",
        ], 422);
    }

    // ── System logs ─────────────────────────────────────────────────────

    // GET /api/admin/audit-logs
    public function logs(Request $request): JsonResponse
    {
        $query = $this->logQuery($request);
        $page  = $query->orderByDesc('id')->paginate(max(1, min((int) $request->input('per_page', 10), 100)));

        return response()->json(['success' => true, 'data' => [
            'data'         => $page->getCollection()->map(fn ($l) => $l->toApiArray())->values(),
            'current_page' => $page->currentPage(),
            'last_page'    => $page->lastPage(),
            'total'        => $page->total(),
            'from'         => $page->firstItem() ?? 0,
            'to'           => $page->lastItem() ?? 0,
            'actions'      => AuditLog::ACTIONS,
            'users'        => AuditLog::query()->distinct()->orderBy('user_name')->pluck('user_name'),
        ]]);
    }

    // GET /api/admin/audit-logs/export
    public function exportLogs(Request $request): StreamedResponse
    {
        $query = $this->logQuery($request);
        AuditLog::record('export', 'Exported the system logs (CSV)');
        $tz = config('app.report_timezone');

        return Csv::download('civilwatch-logs-' . CarbonImmutable::now($tz)->format('Y-m-d') . '.csv',
            ['Date and time', 'User', 'Role', 'Activity', 'Details', 'IP address'],
            (function () use ($query, $tz) {
                foreach ($query->lazyByIdDesc(500) as $l) {
                    yield [$l->created_at?->timezone($tz)->format('Y-m-d H:i:s'), $l->user_name, $l->role,
                        AuditLog::ACTIONS[$l->action] ?? $l->action, $l->details, $l->ip];
                }
            })());
    }

    private function logQuery(Request $request): Builder
    {
        $request->validate([
            'search' => 'nullable|string|max:100',
            'action' => ['nullable', Rule::in(array_keys(AuditLog::ACTIONS))],
            'user'   => 'nullable|string|max:120',
        ]);

        return AuditLog::query()
            ->when($request->filled('action'), fn ($q) => $q->where('action', $request->input('action')))
            ->when($request->filled('user'), fn ($q) => $q->where('user_name', $request->input('user')))
            ->when($request->filled('search'), function ($q) use ($request) {
                // Explicit escape character: MySQL and SQLite have different defaults.
                $like = '%' . preg_replace('/[!%_]/', '!$0', $request->input('search')) . '%';
                $q->where(fn ($w) => $w->whereRaw("details like ? escape '!'", [$like])
                    ->orWhereRaw("user_name like ? escape '!'", [$like])
                    ->orWhereRaw("ip like ? escape '!'", [$like]));
            });
    }
}
