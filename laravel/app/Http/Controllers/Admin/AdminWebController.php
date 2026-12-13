<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\AuditLog;
use App\Models\CitizenReport;
use App\Models\GovernmentOffice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminWebController extends Controller
{
    // ─────────────────────────────────────────────────────────────────────
    // Auth
    // ─────────────────────────────────────────────────────────────────────

    public function showLogin(): View
    {
        return view('admin.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        // Map password → password_hash field via Auth
        if (! Auth::attempt(['email' => $credentials['email'], 'password' => $credentials['password']])) {
            AuditLog::record('failed', 'Failed sign-in for ' . $credentials['email']);

            return back()->withErrors(['email' => 'Invalid email or password.'])->withInput();
        }

        if (! Auth::user()->is_active) {
            Auth::logout();
            return back()->withErrors(['email' => 'Your account has been deactivated.']);
        }

        Auth::user()->update(['last_login_at' => now()]);
        AuditLog::record('login', 'Signed in', Auth::user());
        $request->session()->regenerate();

        return redirect()->route('admin.dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        AuditLog::record('logout', 'Signed out', Auth::user());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('admin.login');
    }

    // ─────────────────────────────────────────────────────────────────────
    // Dashboard
    // ─────────────────────────────────────────────────────────────────────

    public function dashboard(Request $request): View
    {
        // Shared with the API summary: one grouped query, office-scoped.
        $stats = CitizenReport::statusCounts($request->user());

        $recentReports = CitizenReport::with('assignedOffice')
            ->visibleTo($request->user())
            ->orderBy('created_at', 'desc')
            ->limit(8)
            ->get();

        $announcements = Announcement::published()
            ->orderBy('published_at', 'desc')
            ->limit(5)
            ->get();

        return view('admin.dashboard', compact('stats', 'recentReports', 'announcements'));
    }

    // ─────────────────────────────────────────────────────────────────────
    // Citizen Reports
    // ─────────────────────────────────────────────────────────────────────

    public function reportsIndex(Request $request): View
    {
        $query = CitizenReport::with(['citizen', 'assignedOffice'])
            ->visibleTo($request->user())
            ->orderBy('created_at', 'desc');

        if ($request->filled('status'))   $query->where('status', $request->status);
        if ($request->filled('category')) $query->where('category', $request->category);
        if ($request->filled('barangay')) $query->where('barangay', $request->barangay);
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn($q) => $q->where('reference_number', 'like', "%{$s}%")
                                      ->orWhere('concern', 'like', "%{$s}%")
                                      ->orWhere('barangay', 'like', "%{$s}%"));
        }

        $reports = $query->paginate(25)->withQueryString();
        return view('admin.citizen-reports.index', compact('reports'));
    }

    public function reportsShow(Request $request, int $id): View
    {
        $report  = CitizenReport::with(['citizen', 'assignedOffice', 'activities'])
            ->visibleTo($request->user())
            ->findOrFail($id);
        // Reports sent to an office without a staff login would be stuck there.
        $offices = GovernmentOffice::where('is_active', true)->whereIn('abbreviation', CitizenReport::OFFICE_ROLES)->orderBy('name')->get();
        return view('admin.citizen-reports.show', compact('report', 'offices'));
    }

    public function reportsValidate(int $id): RedirectResponse
    {
        $report = CitizenReport::findOrFail($id);
        if (! in_array($report->status, [CitizenReport::STATUS_SUBMITTED, CitizenReport::STATUS_PENDING_VALIDATION])) {
            return back()->with('error', 'Only Submitted or Pending Validation reports can be approved.');
        }
        try {
            $report->transitionTo(CitizenReport::STATUS_APPROVED); // also sets is_public
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
        AuditLog::recordStatus($report);
        return back()->with('success', 'Report approved and published to community map.');
    }

    public function reportsAssign(Request $request, int $id): RedirectResponse
    {
        $request->validate(['office_id' => 'required|exists:government_offices,id']);
        $report = CitizenReport::findOrFail($id);
        if ($report->status !== CitizenReport::STATUS_APPROVED) {
            return back()->with('error', 'Only approved reports can be assigned to an office.');
        }
        if ($report->assigned_office_id !== null) {
            return back()->with('error', 'This report is already assigned to an office.');
        }
        $office = GovernmentOffice::findOrFail($request->office_id);
        if (! $office->isAssignable()) {
            return back()->with('error', 'That office cannot receive reports (inactive, or it has no staff login).');
        }
        try {
            // Office + status in one locked write (see CitizenReport::transitionTo).
            $report->transitionTo(CitizenReport::STATUS_ASSIGNED, null, $office->name, [
                'assigned_office_id' => $office->id,
            ]);
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', 'This report was changed by someone else. Please reload it.');
        }
        AuditLog::record('assign', "Assigned report {$report->reference_number} to {$office->abbreviation}");
        return back()->with('success', "Report assigned to {$office->name}.");
    }

    public function reportsStatus(Request $request, int $id): RedirectResponse
    {
        $request->validate([
            'status'      => 'required|in:' . implode(',', CitizenReport::STATUS_ORDER),
            'description' => $request->status === CitizenReport::STATUS_REJECTED
                ? 'required|string|max:500'
                : 'nullable|string|max:500',
        ]);
        $report = CitizenReport::findOrFail($id);

        if ($request->status === CitizenReport::STATUS_REJECTED
            && ! in_array($report->status, CitizenReport::REJECTABLE_STATUSES, true)) {
            return back()->with('error', 'A report can only be rejected before it is assigned to an office.');
        }

        // Same workflow rules as the API (CitizenReport::TRANSITIONS).
        if ($report->status !== $request->status && ! $report->canTransitionTo($request->status)) {
            return back()->with('error', "A report cannot move from '{$report->status}' to '{$request->status}'.");
        }

        try {
            if ($report->transitionTo($request->status, $request->description)) {
                AuditLog::recordStatus($report);
            }
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', 'Status updated to: ' . $request->status);
    }

    // ─────────────────────────────────────────────────────────────────────
    // Map
    // ─────────────────────────────────────────────────────────────────────

    public function map(Request $request): View
    {
        // Same filters as the API map: office-scoped, public only, bounded.
        $reports = CitizenReport::with('assignedOffice')
            ->visibleTo($request->user())
            ->where('is_public', true)
            ->latest()
            ->limit(2000)
            ->whereNotNull('lat')
            ->whereNotNull('lng')
            ->whereIn('status', [
                CitizenReport::STATUS_APPROVED,
                CitizenReport::STATUS_ASSIGNED,
                CitizenReport::STATUS_IN_PROGRESS,
                CitizenReport::STATUS_RESOLVED,
            ])
            ->get()
            ->map(fn($r) => [
                'id'              => $r->id,
                'referenceNumber' => $r->reference_number,
                'category'        => $r->category,
                'concern'         => $r->concern,
                'status'          => $r->status,
                'barangay'        => $r->barangay,
                'lat'             => $r->lat,
                'lng'             => $r->lng,
                'assignedOffice'  => $r->assignedOffice?->name,
            ]);

        return view('admin.map', compact('reports'));
    }

    // ─────────────────────────────────────────────────────────────────────
    // Offices
    // ─────────────────────────────────────────────────────────────────────

    public function officesIndex(): View
    {
        $offices = GovernmentOffice::where('is_active', true)->orderBy('name')->get();
        return view('admin.offices.index', compact('offices'));
    }

    /** Same rules as the panel (AdminOfficeController). */
    private function validateOffice(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'name'         => 'required|string|max:255',
            'abbreviation' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9-]+$/',
                Rule::unique('government_offices', 'abbreviation')->ignore($id)],
            'handles'      => ['required', Rule::in(['Infrastructure', 'Environment', 'Both'])],
            'phone'        => 'nullable|string|max:30',
            'email'        => 'nullable|email|max:191',
            'address'      => 'nullable|string|max:500',
        ]);
    }

    public function officesStore(Request $request): RedirectResponse
    {
        $office = GovernmentOffice::create($this->validateOffice($request));
        AuditLog::record('office', "Added office {$office->abbreviation}");
        return back()->with('success', 'Office created successfully.');
    }

    public function officesUpdate(Request $request, int $id): RedirectResponse
    {
        $office    = GovernmentOffice::findOrFail($id);
        $validated = $this->validateOffice($request, $id);
        if ($refusal = $office->codeRefusal($validated['abbreviation'])) {
            return back()->with('error', $refusal);
        }
        $office->update($validated);
        AuditLog::record('office', "Changed office {$office->abbreviation}");
        return back()->with('success', 'Office updated.');
    }

    public function officesDestroy(int $id): RedirectResponse
    {
        $office = GovernmentOffice::findOrFail($id);
        if ($refusal = $office->deactivationRefusal()) {
            return back()->with('error', $refusal);
        }
        $office->update(['is_active' => false]);
        AuditLog::record('office', "Deactivated office {$office->abbreviation}");
        return back()->with('success', 'Office deactivated.');
    }

    // ─────────────────────────────────────────────────────────────────────
    // Announcements
    // ─────────────────────────────────────────────────────────────────────

    public function announcementsIndex(): View
    {
        $announcements = Announcement::orderBy('created_at', 'desc')->get();
        return view('admin.announcements.index', compact('announcements'));
    }

    public function announcementsStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title'        => 'required|string|max:255',
            'body'         => 'required|string|max:5000',
            'is_published' => 'boolean',
        ]);
        $validated['published_at'] = now();
        $announcement = Announcement::create($validated);
        AuditLog::record('announcement', "Added announcement: {$announcement->title}");
        return back()->with('success', 'Announcement posted.');
    }

    public function announcementsUpdate(Request $request, int $id): RedirectResponse
    {
        $announcement = Announcement::findOrFail($id);
        $validated    = $request->validate([
            'title'        => 'required|string|max:255',
            'body'         => 'required|string|max:5000',
            'is_published' => 'boolean',
        ]);
        $announcement->applyChanges($validated);
        return back()->with('success', 'Announcement updated.');
    }

    public function announcementsDestroy(int $id): RedirectResponse
    {
        $announcement = Announcement::findOrFail($id);
        $announcement->delete();
        AuditLog::record('announcement', "Deleted announcement: {$announcement->title}");
        return back()->with('success', 'Announcement deleted.');
    }
}
