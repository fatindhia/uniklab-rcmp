<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureUserIsStaffMember;
use App\Models\User;
use App\Support\Maintenance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class AuthController extends Controller
{
    public function showLogin()
    {
        if (Auth::check()) {
            return redirect()->route('admin.dashboard');
        }

        $devAccounts = static::devLoginEnabled()
            ? User::with('role')
                ->where('is_active', true)
                ->whereHas('role', fn ($r) => $r->whereIn('name', ['lab_staff', 'admin', 'super_admin']))
                ->orderBy('full_name')
                ->get()
                ->groupBy(fn (User $user) => $user->role->label ?? $user->role->name)
            : null;

        return view('auth.login', compact('devAccounts'));
    }

    /**
     * Password-free sign-in from a list, for local development only. All
     * three are required, so no single setting can switch it on anywhere
     * else; see 'dev_login' in config/sso.php for why DEV_LOGIN exists.
     */
    public static function devLoginEnabled(): bool
    {
        return app()->environment('local')
            && config('sso.dev_login') === true
            && ! config('sso.enabled');
    }

    public function devLogin(Request $request)
    {
        abort_unless(static::devLoginEnabled(), 404);

        $data = $request->validate(['staff_id' => ['required', 'string']]);
        $user = User::find($data['staff_id']);

        // Same doors as the real sign-ins, so testing as someone shows exactly
        // what they would get, maintenance closures included.
        if (! $user || ! $user->is_active || ! $user->isStaffMember()) {
            return back()->withErrors(['email' => EnsureUserIsStaffMember::NOT_AUTHORISED_MESSAGE]);
        }

        if (Maintenance::blocksPanel($user)) {
            return back()->withErrors(['email' => Maintenance::PANEL_CLOSED_MESSAGE])->withInput();
        }

        Auth::login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended(route('admin.dashboard'));
    }

    /**
     * Email + password sign-in, for local, Docker and maintenance use. Off
     * while SSO_ENABLED=true, so it can't become a way around Microsoft
     * sign-in in production.
     */
    public function login(Request $request)
    {
        abort_if(config('sso.enabled'), 404);

        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);

        $credentials = $request->validate([
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        // is_active is part of the lookup, not a check after the fact: a
        // deactivated account should fail exactly like a wrong password, with
        // no hint that the address itself is on file.
        $credentials['is_active'] = true;

        // The role check only runs once the password has matched, so telling
        // the person why they were turned away gives nothing away.
        $lacksPanelRole = false;
        $closedForMaintenance = false;
        $signedIn = Auth::attemptWhen($credentials, function (User $user) use (&$lacksPanelRole, &$closedForMaintenance) {
            $lacksPanelRole = ! $user->isStaffMember();
            $closedForMaintenance = ! $lacksPanelRole && Maintenance::blocksPanel($user);

            return ! $lacksPanelRole && ! $closedForMaintenance;
        }, $request->boolean('remember'));

        if ($closedForMaintenance) {
            return back()
                ->withErrors(['email' => Maintenance::PANEL_CLOSED_MESSAGE])
                ->onlyInput('email');
        }

        if ($lacksPanelRole) {
            Log::warning('Local sign-in refused: account holds no admin panel role', [
                'staff_id' => Auth::getLastAttempted()?->staff_id,
                'ip' => $request->ip(),
            ]);

            return back()
                ->withErrors(['email' => EnsureUserIsStaffMember::NOT_AUTHORISED_MESSAGE])
                ->onlyInput('email');
        }

        if (! $signedIn) {
            return back()
                ->withErrors(['email' => 'Those credentials do not match our records.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();
        Auth::user()->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
