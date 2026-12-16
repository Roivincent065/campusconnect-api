<?php

use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\V1\AnnouncementController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ChatbotController;
use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ScheduleController;
use App\Http\Middleware\EnsureIsAdmin;
use App\Http\Middleware\EnsureIsFaculty;
use App\Http\Middleware\EnsureIsStudent;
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
    Route::get('announcements', [AnnouncementController::class, 'index'])
        ->middleware('abilities:announcements:read');
    Route::get('announcements/{id}', [AnnouncementController::class, 'show'])
        ->middleware('abilities:announcements:read');
    Route::get('events', [EventController::class, 'index'])
        ->middleware('abilities:events:read');
    Route::get('events/{id}', [EventController::class, 'show'])
        ->middleware('abilities:events:read');
    Route::post('events/{id}/rsvp', [EventController::class, 'rsvp'])
        ->middleware([EnsureIsStudent::class, 'abilities:events:rsvp']);
    Route::get('schedules', [ScheduleController::class, 'index'])
        ->middleware([EnsureIsStudent::class, 'abilities:schedule:read']);
    Route::get('notifications', [NotificationController::class, 'index'])
        ->middleware('abilities:notifications:read');
    Route::get('notifications/{id}', [NotificationController::class, 'show'])
        ->middleware('abilities:notifications:read');
    Route::patch('notifications/{id}/read', [NotificationController::class, 'markAsRead'])
        ->middleware('abilities:notifications:write');
    Route::delete('notifications/{id}', [NotificationController::class, 'destroy'])
        ->middleware('abilities:notifications:write');
    Route::post('chatbot', [ChatbotController::class, 'chat'])
        ->middleware('abilities:chatbot:use');
    Route::get('chatbot/history', [ChatbotController::class, 'history'])
        ->middleware('abilities:chatbot:use');

    // ── ADMIN ONLY — announcement management ────────────────────────
    Route::middleware([EnsureIsAdmin::class, 'abilities:announcements:write'])->group(function () {
        Route::post('announcements', [AnnouncementController::class, 'store']);
        Route::put('announcements/{id}', [AnnouncementController::class, 'update']);
        Route::patch('announcements/{id}', [AnnouncementController::class, 'update']);
        Route::delete('announcements/{id}', [AnnouncementController::class, 'destroy']);
    });

    // ── FACULTY OR ADMIN — event write operations ──────────────────
    Route::middleware([EnsureIsFaculty::class, 'abilities:events:write'])->group(function () {
        Route::post('events', [EventController::class, 'store']);
        Route::put('events/{id}', [EventController::class, 'update']);
        Route::patch('events/{id}', [EventController::class, 'update']);
        Route::delete('events/{id}', [EventController::class, 'destroy']);
    });

});

// ── Module 15: Student CRUD API (/api/students) ──────────────────────────
Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('students', StudentController::class);
});
