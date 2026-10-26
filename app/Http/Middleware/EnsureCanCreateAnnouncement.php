<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCanCreateAnnouncement
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || (!$user->isStudent() && !$user->isAdmin())) {
            return response()->json([
                'success' => false,
                'message' => 'Student or administrator access required.',
            ], 403);
        }

        return $next($request);
    }
}
