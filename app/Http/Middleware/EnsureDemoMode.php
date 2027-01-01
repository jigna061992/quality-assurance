<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Outside the demo these pages do not exist, whatever their links and buttons show.
 */
class EnsureDemoMode
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(self::isOn(), 404);

        return $next($request);
    }

    public static function isOn(): bool
    {
        return config('demo.enabled') && ! app()->isProduction();
    }
}
