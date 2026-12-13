<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminAnnouncementController extends Controller
{
    public function index(): JsonResponse
    {
        $announcements = Announcement::orderBy('created_at', 'desc')->get()
            ->map(fn($a) => $this->staffArray($a));

        return response()->json(['success' => true, 'data' => $announcements]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title'        => 'required|string|max:255',
            'body'         => 'required|string|max:5000',
            'is_published' => 'boolean',
            'published_at' => 'nullable|date',
        ]);

        $validated['published_at'] = $validated['published_at'] ?? now();
        $validated['is_published'] = $validated['is_published'] ?? true;

        $announcement = Announcement::create($validated);
        AuditLog::record('announcement', "Added announcement: {$announcement->title}");

        return response()->json([
            'success' => true,
            'message' => 'Announcement posted.',
            'data'    => $this->staffArray($announcement),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $announcement = Announcement::findOrFail($id);

        $validated = $request->validate([
            'title'        => 'sometimes|required|string|max:255',
            'body'         => 'sometimes|required|string|max:5000',
            'is_published' => 'boolean',
            'published_at' => 'nullable|date',
        ]);

        $announcement->applyChanges($validated);

        return response()->json([
            'success' => true,
            'message' => 'Announcement updated.',
            'data'    => $this->staffArray($announcement->fresh()),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $announcement = Announcement::findOrFail($id);
        $announcement->delete();
        AuditLog::record('announcement', "Deleted announcement: {$announcement->title}");

        return response()->json(['success' => true, 'message' => 'Announcement deleted.']);
    }

    private function staffArray(Announcement $a): array
    {
        return $a->toApiArray() + ['isPublished' => $a->is_published];
    }
}
