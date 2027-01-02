<?php

namespace App\Http\Middleware;

use App\Support\StaffPassword;
use App\Support\TwoFactor;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Every page with a login session, for staff and sellers: the login must be from after the last password
 * change, needs a code from the phone, and a temporary password must be replaced first.
 */
class RequireTwoFactor
{
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::guard('web')->user();

        if (!$user || $request->routeIs('admin.logout', 'logout') || !TwoFactor::isTeam($user)) {
            return $next($request);
        }

        $pending = StaffPassword::pending($user);
        $current = StaffPassword::sessionIsCurrent($user, $request->session()->get(StaffPassword::SESSION));
        if (!$current || ($pending && StaffPassword::expired($pending))) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $this->stop($request, 'admin.login', $current ? 'Your temporary password is too old. Ask an administrator for a new one.' : 'Your password was changed. Please sign in again.');
        }

        if (TwoFactor::needed($user) && (int) $request->session()->get(TwoFactor::SESSION) !== (int) $user->getKey()) {
            return $request->routeIs('admin.two-factor*') ? $next($request)
                : $this->stop($request, 'admin.two-factor', 'Two-step login is needed. Open the page again and enter your code.');
        }

        if ($pending && !$request->routeIs('admin.new-password*')) {
            return $this->stop($request, 'admin.new-password', 'Choose a new password first. Open the page again.');
        }

        return $next($request);
    }

    private function stop(Request $request, string $route, string $message)
    {
        // Open admin pages also fetch data in the background. Only a real page may be opened again after the login.
        $isPage = !$request->expectsJson() && !$request->ajax()
            && str_contains((string) $request->header('Accept'), 'text/html')
            && in_array($request->header('Sec-Fetch-Dest', 'document'), ['document', 'iframe'], true);
        if (!$isPage) {
            return response()->json(['message' => $message], 403);
        }
        if ($request->isMethod('GET') && !$request->routeIs('admin.login', 'admin.two-factor*', 'admin.new-password*')) {
            $request->session()->put('url.intended', $request->fullUrl());
        }
        $to = redirect()->route($route);

        return $route === 'admin.login' ? $to->withErrors(['email' => $message]) : $to;
    }
}
