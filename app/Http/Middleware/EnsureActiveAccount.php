<?php

namespace App\Http\Middleware;

use App\Enums\UserStatus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            abort(401);
        }
        if ($user->status !== UserStatus::ACTIVE || $user->email_verified_at === null || $user->trashed()) {
            abort(403);
        }

        return $next($request);
    }
}
