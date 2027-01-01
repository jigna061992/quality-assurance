<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps accounts that are not approved, or were deactivated, out of every page and API. Checked on
 * each request, so a deactivation also ends sessions that are already open.
 */
class EnsureAccountIsActive
{
    public const DEACTIVATED = 'Your account has been deactivated. Please contact your administrator.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user->isActive()) {
            abort_unless($user->industryTemplate->is_active, 403, 'Your industry is not active. Please contact your administrator.');

            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            abort(403, $user->isDeactivated() ? self::DEACTIVATED : 'Your account is not approved.');
        }

        if (! $user->isDeactivated()) {
            return redirect()->route('account.status');
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('error', self::DEACTIVATED);
    }
}
