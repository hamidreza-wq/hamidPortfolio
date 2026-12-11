<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs an administrator out after SESSION_LIFETIME minutes without using
 * the dashboard.
 *
 * Laravel's own session lifetime is renewed by every request, including the
 * Mailbox's once-a-minute background check for new mail, which would keep an
 * unattended dashboard signed in forever. So activity is tracked here, and
 * background requests (PASSIVE routes) read the clock without resetting it.
 */
class EnforceAdminIdleTimeout
{
    public const PASSIVE = ['admin.mailbox.poll'];

    private const KEY = 'admin.last_active_at';

    public function handle(Request $request, Closure $next): Response
    {
        $now = now()->getTimestamp();
        $last = (int) $request->session()->get(self::KEY, $now);
        $limit = max(1, (int) config('session.lifetime', 120)) * 60;

        if ($now - $last > $limit) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['signed_out' => true, 'message' => 'Signed out after a period without activity.'], 401)
                : redirect()->guest(route('login'))->with('status', 'You were signed out after a period without activity.');
        }

        if (! in_array($request->route()?->getName(), self::PASSIVE, true) || ! $request->session()->has(self::KEY)) {
            $request->session()->put(self::KEY, $now);
        }

        return $next($request);
    }
}
