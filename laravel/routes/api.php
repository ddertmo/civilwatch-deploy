<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\Mobile\MobileAuthController;
use App\Http\Controllers\Mobile\MobileReportController;
use App\Http\Controllers\Mobile\MobileNotificationController;
use App\Http\Controllers\Mobile\MobileAnnouncementController;
use App\Http\Controllers\Admin\AdminCitizenReportController;
use App\Http\Controllers\Admin\AdminOfficeController;
use App\Http\Controllers\Admin\AdminSettingsController;
use App\Http\Controllers\Admin\AdminAnnouncementController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — CivilWatch
|--------------------------------------------------------------------------
|
| /api/mobile/*  — Flutter citizen app  (auth guard: 'citizen')
| /api/admin/*   — Admin web panel      (auth guard: 'sanctum' / staff users)
| /api/*         — Legacy admin API     (unchanged)
|
|--------------------------------------------------------------------------
*/

// ═══════════════════════════════════════════════════════════════════════
// HEALTH CHECK
// ═══════════════════════════════════════════════════════════════════════

Route::get('/ping', fn() => response()->json([
    'success' => true,
    'message' => 'CivilWatch API is running.',
]));

// ═══════════════════════════════════════════════════════════════════════
// MOBILE — CITIZEN APP (Flutter)
// ═══════════════════════════════════════════════════════════════════════

Route::prefix('mobile')->name('mobile.')->group(function () {

    // ── Auth (public — no token needed) ───────────────────────────────
    // Per-IP throttles. The controller adds per-phone limits on top (PIN
    // and OTP failures, SMS sends) — see MobileAuthController constants.
    Route::prefix('auth')->name('auth.')->group(function () {
        Route::post('login',      [MobileAuthController::class, 'login'])->middleware('throttle:10,1');
        Route::post('send-otp',   [MobileAuthController::class, 'sendOtp'])->middleware('throttle:5,10');
        Route::post('verify-otp', [MobileAuthController::class, 'verifyOtp'])->middleware('throttle:10,1');
        Route::post('verify-reset-otp', [MobileAuthController::class, 'verifyResetOtp'])->middleware('throttle:10,1');
        Route::post('reset-pin',  [MobileAuthController::class, 'resetPin'])->middleware('throttle:10,1');
        Route::post('register',   [MobileAuthController::class, 'register'])->middleware('throttle:5,1');
    });

    // ── Announcements (public — readable without login) ───────────────
    Route::get('announcements', [MobileAnnouncementController::class, 'index']);

    // ── Report categories the citizen can choose (public) ─────────────
    Route::get('concerns', [AdminSettingsController::class, 'publicConcerns']);

    // ── Public — no login required ────────────────────────────────────
    // NOTE: /community must be registered BEFORE the auth group's /{id}
    Route::get('reports/community', [MobileReportController::class, 'community']);

    // ── Protected — requires citizen Sanctum token ────────────────────
    Route::middleware(['auth:citizen', 'active:citizen'])->group(function () {

        // Auth
        Route::post('auth/logout', [MobileAuthController::class, 'logout']);
        Route::get('auth/me',      [MobileAuthController::class, 'me']);
        Route::put('auth/me',      [MobileAuthController::class, 'updateMe'])->middleware('throttle:20,1');
        Route::post('auth/me/photo',   [MobileAuthController::class, 'updatePhoto'])->middleware('throttle:10,1');
        Route::delete('auth/me/photo', [MobileAuthController::class, 'deletePhoto'])->middleware('throttle:10,1');
        Route::get('reports',           [MobileReportController::class, 'index']);
        Route::post('reports',          [MobileReportController::class, 'store']);
        Route::get('reports/{id}',      [MobileReportController::class, 'show'])->whereNumber('id');

        // Notifications
        Route::get('notifications',                       [MobileNotificationController::class, 'index']);
        Route::post('notifications/mark-all-read',        [MobileNotificationController::class, 'markAllRead']);
        Route::post('notifications/{id}/read',            [MobileNotificationController::class, 'markRead'])->whereNumber('id');
    });
});

// ═══════════════════════════════════════════════════════════════════════
// ADMIN — WEB PANEL API (staff users — email/password → Sanctum token)
// ═══════════════════════════════════════════════════════════════════════

// Writes here are super_admin only — see App\Middleware\EnsureSuperAdmin.
// Reads stay open to every authenticated role (CEO/CENRO need the data).
// Exception: POST citizen-reports/{id}/status is deliberately NOT here — the
// assigned office (CEO/CENRO) drives that transition, so it lives in the
// auth-only group below where updateStatus() enforces office ownership.
Route::prefix('admin')->name('admin.')->middleware(['auth:sanctum', 'staff', 'active', 'superadmin'])->group(function () {

    // Citizen reports management
    Route::get('citizen-reports/summary',        [AdminCitizenReportController::class, 'summary']);
    Route::get('citizen-reports/activities',     [AdminCitizenReportController::class, 'activities']);
    Route::get('citizen-reports/map',            [AdminCitizenReportController::class, 'map']);
    Route::get('citizen-reports',                [AdminCitizenReportController::class, 'index']);
    // Before {id}: that route also accepts text references (CW-…).
    Route::get('citizen-reports/export',         [AdminCitizenReportController::class, 'export'])->middleware('superadmin:all');
    Route::get('citizen-reports/duplicates',     [MonitoringController::class, 'duplicates'])->middleware('superadmin:all');
    Route::get('citizen-reports/related-counts', [MonitoringController::class, 'relatedCounts']);
    Route::get('citizen-reports/{id}/similar',   [MonitoringController::class, 'similar'])->whereNumber('id');
    Route::get('citizen-reports/{id}',         [AdminCitizenReportController::class, 'show']);
    Route::post('citizen-reports/{id}/validate', [AdminCitizenReportController::class, 'validate'])->whereNumber('id');
    Route::post('citizen-reports/{id}/assign', [AdminCitizenReportController::class, 'assign'])->whereNumber('id');

    // Users — stats table on public/users.html
    Route::get('users',          [UserController::class, 'index'])->middleware('superadmin:all');

    // Settings page
    Route::put('settings',                 [AdminSettingsController::class, 'update']);
    Route::get('concern-types',            [AdminSettingsController::class, 'concerns']);
    Route::post('concern-types',           [AdminSettingsController::class, 'storeConcern']);
    Route::post('concern-types/reorder',   [AdminSettingsController::class, 'reorderConcerns']);
    Route::put('concern-types/{id}',       [AdminSettingsController::class, 'updateConcern'])->whereNumber('id');
    Route::delete('concern-types/{id}',    [AdminSettingsController::class, 'destroyConcern'])->whereNumber('id');
    Route::get('audit-logs',               [AdminSettingsController::class, 'logs'])->middleware('superadmin:all');
    Route::get('audit-logs/export',        [AdminSettingsController::class, 'exportLogs'])->middleware('superadmin:all');

    // Government offices
    Route::get('offices',        [AdminOfficeController::class, 'index']);
    Route::post('offices',       [AdminOfficeController::class, 'store']);
    Route::put('offices/{id}',   [AdminOfficeController::class, 'update'])->whereNumber('id');
    Route::delete('offices/{id}',[AdminOfficeController::class, 'destroy'])->whereNumber('id');

    // Announcements
    Route::get('announcements',           [AdminAnnouncementController::class, 'index']);
    Route::post('announcements',          [AdminAnnouncementController::class, 'store']);
    Route::put('announcements/{id}',      [AdminAnnouncementController::class, 'update'])->whereNumber('id');
    Route::delete('announcements/{id}',   [AdminAnnouncementController::class, 'destroy'])->whereNumber('id');
});

// ═══════════════════════════════════════════════════════════════════════
// LEGACY ADMIN API (unchanged — staff email/password workflow)
// ═══════════════════════════════════════════════════════════════════════

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

// `staff` rejects any non-User token (see App\Http\Middleware\EnsureStaff).
Route::middleware(['auth:sanctum', 'staff', 'active'])->group(function () {

    // Auth
    Route::get('/user',   [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Own account + settings every role needs (formats, idle logout)
    Route::get('/settings',          [AdminSettingsController::class, 'show']);
    Route::get('/profile',           [ProfileController::class, 'show']);
    Route::put('/profile',           [ProfileController::class, 'update']);
    Route::put('/profile/password',  [ProfileController::class, 'password']);

    // Users (super_admin only) — creating or changing staff accounts is a
    // privilege escalation, so writes are gated; listing stays readable.
    // Reads are super_admin only as well: the list exposes every staff
    // account's name, email and role.
    Route::get('/users',         [UserController::class, 'index'])->middleware('superadmin:all');
    Route::post('/users',        [UserController::class, 'store'])->middleware('superadmin');
    Route::get('/users/{id}',    [UserController::class, 'show'])->middleware('superadmin:all')->whereNumber('id');
    Route::put('/users/{id}',    [UserController::class, 'update'])->middleware('superadmin')->whereNumber('id');
    Route::delete('/users/{id}', [UserController::class, 'destroy'])->middleware('superadmin')->whereNumber('id');

    // Reports (admin-side) live at /api/admin/citizen-reports — the legacy
    // /api/reports* block against the dropped `reports` table was removed.

    // Analytics
    Route::get('/analytics',                      [AnalyticsController::class, 'full']);
    // Per-day dashboard. super_admin only, reads included: it exposes the
    // city-wide totals and the user counts.
    Route::get('/analytics/daily',                [AnalyticsController::class, 'daily'])->middleware('superadmin:all');
    Route::get('/analytics/performance',          [MonitoringController::class, 'performance']);
    Route::get('/analytics/print',                [MonitoringController::class, 'printable']);
    Route::get('/analytics/summary',              [AnalyticsController::class, 'summary']);
    Route::get('/analytics/status-distribution',  [AnalyticsController::class, 'statusDistribution']);
    Route::get('/analytics/by-category',          [AnalyticsController::class, 'byCategory']);
    Route::get('/analytics/top-issues',           [AnalyticsController::class, 'topIssues']);
    Route::get('/analytics/top-barangays',        [AnalyticsController::class, 'topBarangays']);
    Route::get('/analytics/weekly-trend',         [AnalyticsController::class, 'weeklyTrend']);
    Route::get('/analytics/monthly-trend',        [AnalyticsController::class, 'monthlyTrend']);

    // Notifications (admin-side bell). Read-only view of the shared citizen
    // feed with per-staff read state. The old per-item read and the delete
    // routes were removed: they changed/deleted the citizens' own inboxes,
    // and the panel never called them.
    Route::get('/notifications/unread-count',     [NotificationController::class, 'unreadCount']);
    Route::get('/notifications',                  [NotificationController::class, 'index']);
    Route::post('/notifications/read-all',        [NotificationController::class, 'markAllRead']);

    // Priority management is restricted to authorized personnel of the
    // office currently assigned to the report (no super_admin access).
    Route::post('/admin/citizen-reports/{id}/priority',
        [AdminCitizenReportController::class, 'updatePriority'])->whereNumber('id');

    // "After" photo: the assigned office (or the super admin); the
    // controller checks ownership, like the status route below.
    Route::post('/admin/citizen-reports/{id}/after-photo',
        [AdminCitizenReportController::class, 'afterPhoto'])->whereNumber('id');

    // Status updates are shared: the super admin can drive any transition
    // (from Monitoring) and the assigned office can progress its own reports.
    // It sits outside the super_admin gate for that reason; updateStatus()
    // checks role + office ownership, and offices may only reach Assigned,
    // In Progress or Resolved.
    Route::post('/admin/citizen-reports/{id}/status',
        [AdminCitizenReportController::class, 'updateStatus']);
});
