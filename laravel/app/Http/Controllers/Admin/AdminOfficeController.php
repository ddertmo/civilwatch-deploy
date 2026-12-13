<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CitizenReport;
use App\Models\GovernmentOffice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminOfficeController extends Controller
{
    /**
     * Only offices that have a staff login role can work on reports (see
     * CitizenReport::OFFICE_ROLES: ceo → CEO, cenro → CENRO). A report
     * assigned to any other office could never be progressed, so the list
     * (used by the Assign Office page) and assigning are limited to them.
     * Other offices can be added as contacts; letting one work on reports
     * needs a matching role in users.role + OFFICE_ROLES.
     */
    private function staffedAbbreviations(): array
    {
        return array_values(CitizenReport::OFFICE_ROLES);
    }

    public function index(Request $request): JsonResponse
    {
        // Settings page: every office, with what it needs to manage them.
        if ($request->boolean('all') && $request->user()->isSuperAdmin()) {
            $offices = GovernmentOffice::orderBy('name')->get()->map(fn ($o) => $o->toApiArray() + [
                'handlesValue' => $o->handles,
                'isActive'     => $o->is_active,
                'isStaffed'    => $o->isStaffed(),
                'openReports'  => $o->openReports(),
            ]);

            return response()->json(['success' => true, 'data' => $offices]);
        }

        $offices = GovernmentOffice::where('is_active', true)
            ->whereIn('abbreviation', $this->staffedAbbreviations())
            ->orderBy('name')
            ->get()
            ->map(fn($o) => $o->toApiArray());

        return response()->json(['success' => true, 'data' => $offices]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'         => 'required|string|max:255',
            'abbreviation' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9-]+$/', Rule::unique('government_offices', 'abbreviation')],
            'phone'        => 'nullable|string|max:30',
            'email'        => 'nullable|email|max:191',
            'address'      => 'nullable|string|max:500',
            'handles'      => ['required', Rule::in(['Infrastructure', 'Environment', 'Both'])],
        ]);

        $office = GovernmentOffice::create($validated);
        AuditLog::record('office', "Added office {$office->abbreviation}");

        return response()->json([
            'success' => true,
            'message' => 'Office created.',
            'data'    => $office->toApiArray(),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $office = GovernmentOffice::findOrFail($id);

        $validated = $request->validate([
            'name'         => 'sometimes|string|max:255',
            'abbreviation' => ['sometimes', 'string', 'max:20', 'regex:/^[A-Za-z0-9-]+$/', Rule::unique('government_offices', 'abbreviation')->ignore($id)],
            'phone'        => 'nullable|string|max:30',
            'email'        => 'nullable|email|max:191',
            'address'      => 'nullable|string|max:500',
            'handles'      => ['sometimes', Rule::in(['Infrastructure', 'Environment', 'Both'])],
            'is_active'    => 'boolean',
        ]);

        if ($refusal = $office->codeRefusal($validated['abbreviation'] ?? null)) {
            return $this->refuse($refusal);
        }
        if (($validated['is_active'] ?? true) === false && ($refusal = $office->deactivationRefusal())) {
            return $this->refuse($refusal);
        }

        $office->update($validated);
        AuditLog::record('office', "Changed office {$office->abbreviation}"
            . (array_key_exists('is_active', $validated) ? ($office->is_active ? ' (active)' : ' (inactive)') : ''));

        return response()->json([
            'success' => true,
            'message' => 'Office updated.',
            'data'    => $office->fresh()->toApiArray(),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $office = GovernmentOffice::findOrFail($id);
        if ($refusal = $office->deactivationRefusal()) {
            return $this->refuse($refusal);
        }
        $office->update(['is_active' => false]); // soft deactivate
        AuditLog::record('office', "Deactivated office {$office->abbreviation}");

        return response()->json(['success' => true, 'message' => 'Office deactivated.']);
    }

    private function refuse(string $message): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], 422);
    }
}
