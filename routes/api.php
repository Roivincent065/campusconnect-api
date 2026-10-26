<?php

use App\Http\Controllers\Api\V1\AnnouncementController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ChatbotController;
use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ScheduleController;
use App\Http\Middleware\EnsureCanCreateAnnouncement;
use App\Http\Middleware\EnsureIsAdmin;
use App\Http\Middleware\EnsureIsFaculty;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| CampusConnect API Routes
|--------------------------------------------------------------------------
*/

// ── Health Check (public) ────────────────────────────────────────────────
Route::get('/v1/health', function () {
    return response()->json([
        'success' => true,
        'message' => 'CampusConnect API is running.',
        'version' => '1.0.0',
        'timestamp' => now()->toDateTimeString(),
    ]);
});

// ── Authentication — Public (no token needed) ────────────────────────────
Route::prefix('v1/auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

// ── Authentication — Protected (token required) ──────────────────────────
Route::prefix('v1/auth')->middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/logout-all', [AuthController::class, 'logoutAll']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/profile', [AuthController::class, 'updateProfile']);
});

// ── All other protected routes ───────────────────────────────────────────
Route::prefix('v1')->middleware('auth:sanctum')->group(function () {

    // ── READ-ONLY — all authenticated users ───────────────────────
    Route::get('announcements', [AnnouncementController::class, 'index']);
    Route::get('announcements/{id}', [AnnouncementController::class, 'show']);
    Route::post('announcements', [AnnouncementController::class, 'store'])
        ->middleware(EnsureCanCreateAnnouncement::class);
    Route::get('events', [EventController::class, 'index']);
    Route::get('events/{id}', [EventController::class, 'show']);
    Route::post('events/{id}/rsvp', [EventController::class, 'rsvp']);
    Route::get('schedules', [ScheduleController::class, 'index']);
    Route::get('notifications', [NotificationController::class, 'index']);
    Route::get('notifications/{id}', [NotificationController::class, 'show']);
    Route::patch('notifications/{id}/read', [NotificationController::class, 'markAsRead']);
    Route::delete('notifications/{id}', [NotificationController::class, 'destroy']);
    Route::post('chatbot', [ChatbotController::class, 'chat']);
    Route::get('chatbot/history', [ChatbotController::class, 'history']);

    // ── ADMIN ONLY — announcement management ────────────────────────
    Route::middleware(EnsureIsAdmin::class)->group(function () {
        Route::put('announcements/{id}', [AnnouncementController::class, 'update']);
        Route::patch('announcements/{id}', [AnnouncementController::class, 'update']);
    });
    Route::delete('announcements/{id}', [AnnouncementController::class, 'destroy']);

    // ── FACULTY OR ADMIN — event write operations ──────────────────
    Route::middleware(EnsureIsFaculty::class)->group(function () {
        Route::post('events', [EventController::class, 'store']);
        Route::put('events/{id}', [EventController::class, 'update']);
        Route::patch('events/{id}', [EventController::class, 'update']);
        Route::delete('events/{id}', [EventController::class, 'destroy']);
    });

});
