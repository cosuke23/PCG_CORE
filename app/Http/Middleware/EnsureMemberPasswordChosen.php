<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * A member signed in with an emailed temporary password (users.must_change_password,
 * set by HR's "Email new password"): nothing opens until they choose their own
 * (ChoosePasswordController::memberEdit).
 */
class EnsureMemberPasswordChosen
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user && ($user->must_change_password ?? false) && !$request->routeIs('member.password.*')) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Choose your own password first.'], 403);
            }

            return redirect()->route('member.password.edit');
        }

        return $next($request);
    }
}
