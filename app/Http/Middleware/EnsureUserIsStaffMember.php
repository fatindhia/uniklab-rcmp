<?php

namespace App\Http\Middleware;

use App\Support\Maintenance;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the whole admin panel to active accounts holding a panel role, and,
 * while maintenance mode closes it to Lab Staff & Admin, to Super Admins.
 *
 * Checked on every request, not only at sign-in, so deactivating someone or
 * taking their role away in Manage Staff takes effect on their next click —
 * including a session resumed from a "keep me signed in" cookie, which never
 * passes through the login form at all. The same goes for someone already
 * signed in when the Super Admin closes the panel for maintenance.
 */
class EnsureUserIsStaffMember
{
    public const NOT_AUTHORISED_MESSAGE = 'You are not authorised to access the administrator system. Please contact the system administrator if you require access.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && (! $user->is_active || ! $user->isStaffMember())) {
            return $this->signOut($request, self::NOT_AUTHORISED_MESSAGE, 403);
        }

        if (Maintenance::blocksPanel($user)) {
            return $this->signOut($request, Maintenance::PANEL_CLOSED_MESSAGE, 503);
        }

        return $next($request);
    }

    private function signOut(Request $request, string $message, int $jsonStatus): Response
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            abort($jsonStatus, $message);
        }

        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
