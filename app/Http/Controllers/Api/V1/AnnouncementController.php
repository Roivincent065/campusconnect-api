<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponseTrait;
use App\Models\Announcement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnnouncementController extends Controller
{
    use ApiResponseTrait;

    /**
     * GET /api/v1/announcements
     * Return active announcements, optionally filtered by category or pinned.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Announcement::with('user:id,name,role')->active();

        if ($request->has('category')) {
            $query->byCategory($request->query('category'));
        }
        if ($request->boolean('pinned')) {
            $query->pinned();
        }

        $announcements = $query
            ->orderByDesc('is_pinned')
            ->orderByDesc('created_at')
            ->get();

        return $this->successResponse($announcements, 'Announcements retrieved successfully.');
    }

    /**
     * POST /api/v1/announcements  [student or admin]
     * Create a new announcement.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
            'category' => ['required', 'string', 'max:100'],
            'priority' => ['nullable', 'in:low,medium,high'],
            'is_pinned' => ['nullable', 'boolean'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);

        $announcement = Announcement::create([
            'user_id' => $request->user()->id, // ALWAYS from token — never from body
            'title' => $validated['title'],
            'body' => $validated['body'],
            'category' => $validated['category'],
            'priority' => $validated['priority'] ?? 'medium',
            'is_pinned' => $validated['is_pinned'] ?? false,
            'expires_at' => $validated['expires_at'] ?? null,
        ]);

        $announcement->load('user:id,name,role');

        return $this->createdResponse($announcement, 'Announcement created successfully.');
    }

    /**
     * GET /api/v1/announcements/{id}
     * Return a single announcement.
     */
    public function show(string $id): JsonResponse
    {
        $a = Announcement::with('user:id,name,role')->find($id);
        if (! $a) {
            return $this->notFoundResponse('Announcement');
        }

        return $this->successResponse($a, 'Announcement retrieved.');
    }

    /**
     * PUT/PATCH /api/v1/announcements/{id}  [admin only]
     * Partially or fully update an announcement.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $a = Announcement::find($id);
        if (! $a) {
            return $this->notFoundResponse('Announcement');
        }

        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'body' => 'sometimes|string',
            'category' => 'sometimes|string|max:100',
            'priority' => 'sometimes|in:low,medium,high',
            'is_pinned' => 'sometimes|boolean',
            'expires_at' => 'sometimes|nullable|date',
        ]);

        $a->update($validated);
        $a->load('user:id,name,role');

        return $this->successResponse($a, 'Announcement updated.');
    }

    /**
     * DELETE /api/v1/announcements/{id}  [owner student or admin]
     * Students may delete their own announcements; admins may delete any.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $a = Announcement::find($id);
        if (! $a) {
            return $this->notFoundResponse('Announcement');
        }

        $user = $request->user();
        if (! $user->isAdmin() && (! $user->isStudent() || $a->user_id !== $user->id)) {
            return $this->forbiddenResponse('You may only delete your own announcements.');
        }

        $title = $a->title;
        $a->delete();

        return $this->successResponse(null, "\"{$title}\" deleted.");
    }
}
