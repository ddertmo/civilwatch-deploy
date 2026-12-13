<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CitizenReport;
use App\Models\GovernmentOffice;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/** The signed-in staff user's own account (office Settings pages). */
class ProfileController extends Controller
{
    // GET /api/profile
    public function show(Request $request): JsonResponse
    {
        $user   = $request->user();
        $abbr   = CitizenReport::officeAbbreviationFor($user);
        $office = $abbr ? GovernmentOffice::where('abbreviation', $abbr)->first() : null;

        return response()->json(['success' => true, 'data' => [
            'name'          => $user->name,
            'email'         => $user->email,
            'role'          => $user->role,
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'office'        => $office ? $office->only(['name', 'abbreviation', 'phone', 'email', 'address']) : null,
        ]]);
    }

    // PUT /api/profile { name }
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => 'required|string|max:120']);
        $request->user()->update($data);
        AuditLog::record('user', 'Changed own display name');

        return response()->json(['success' => true, 'message' => 'Profile saved.', 'data' => ['name' => $data['name']]]);
    }

    // PUT /api/profile/password { current_password, password, password_confirmation }
    public function password(Request $request): JsonResponse
    {
        $user = $request->user();

        // A stolen session must not be able to guess the password forever.
        $key = 'own-password:' . $user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['success' => false, 'message' => 'Too many attempts. Please try again later.'], 429);
        }

        $request->validate([
            'current_password' => 'required|string',
            'password'         => ['required', 'confirmed', 'different:current_password', ...Setting::passwordRules()],
        ]);

        if (! Hash::check($request->input('current_password'), $user->password_hash)) {
            RateLimiter::hit($key, 900);

            return response()->json(['success' => false, 'message' => 'Your current password is not correct.'], 422);
        }
        RateLimiter::clear($key);

        $user->update(['password_hash' => Hash::make($request->input('password'))]);
        // Sign out every other device; this one stays signed in.
        $user->tokens()->where('id', '!=', $user->currentAccessToken()->id)->delete();
        AuditLog::record('password', 'Changed own password');

        return response()->json(['success' => true, 'message' => 'Password changed. Other devices were signed out.']);
    }
}
