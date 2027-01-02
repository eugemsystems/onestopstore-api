<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RoleEnum;
use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use App\Support\StaffPassword;
use App\Support\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AdminStaffPasswordController extends Controller
{
    /** The page where an administrator cancels passwords. */
    public function index()
    {
        $this->adminOnly();

        return $this->resetPage();
    }

    public function reset(Request $request)
    {
        $me = $this->adminOnly();
        $request->validate(['group' => 'required|in:' . implode(',', array_keys(StaffPassword::GROUPS)), 'code' => 'required|string']);

        // A computer that was left open is not enough for this.
        if (TwoFactor::needed($me) ? !TwoFactor::check($me, $request->input('code')) : !Hash::check($request->input('code'), $me->password)) {
            return back()->withErrors(['code' => TwoFactor::locked($me) ? 'Too many wrong codes. Wait 5 minutes and try again.' : 'That code is wrong or was already used. Wait for a new one and try again.']);
        }

        $request->session()->put(StaffPassword::SESSION, StaffPassword::mark($me));
        $group = $request->input('group');
        $list = StaffPassword::reset(StaffPassword::people($group), $request->boolean('phone_codes'), $me);
        $this->log($me, 'Passwords cancelled for: ' . StaffPassword::GROUPS[$group] . ' (' . count($list) . " accounts) by {$me->email}");

        return $this->resetPage($list);
    }

    /** The page that everyone with a temporary password must get past. */
    public function choose()
    {
        $user = Auth::guard('web')->user();
        if (!$user) {
            return redirect()->route('admin.login');
        }

        return StaffPassword::pending($user)
            ? response()->view('admin.auth.new-password')->header('Cache-Control', 'no-store, private')
            : redirect()->route('admin.dashboard');
    }

    public function save(Request $request)
    {
        $user = Auth::guard('web')->user();
        if (!$user) {
            return redirect()->route('admin.login');
        }
        if (!StaffPassword::pending($user)) {
            return redirect()->route('admin.dashboard');
        }
        $request->validate(['password' => 'required|string|confirmed'], ['password.confirmed' => 'The two passwords are not the same.']);
        $new = (string) $request->input('password');
        if ($problem = StaffPassword::problem($user, $new)) {
            return back()->withErrors(['password' => $problem]);
        }

        $user->forceFill(['password' => Hash::make($new), 'remember_token' => null])->saveQuietly();
        StaffPassword::signOutApps($user);
        $request->session()->regenerate();
        $request->session()->put(StaffPassword::SESSION, StaffPassword::mark($user));
        $this->log($user, "New password chosen: {$user->name} ({$user->email})");

        return redirect()->intended(route('admin.dashboard'));
    }

    private function adminOnly()
    {
        $user = Auth::guard('web')->user();
        abort_unless($user && $user->hasRole(RoleEnum::ADMIN), 403);

        return $user;
    }

    private function resetPage(?array $list = null)
    {
        $groups = [];
        foreach (StaffPassword::GROUPS as $key => $name) {
            $groups[$key] = ['name' => $name, 'count' => StaffPassword::people($key)->count()];
        }

        return response()->view('admin.users.passwords', [
            'groups' => $groups,
            'list' => $list,
            'waiting' => StaffPassword::people('everyone')->concat(StaffPassword::people('sellers'))->filter(fn ($u) => StaffPassword::pending($u))->pluck('email'),
        ])->header('Cache-Control', 'no-store, private');
    }

    private function log($user, string $text): void
    {
        try {
            ActivityLogger::make()->useLog('auth')->event('password')->by($user)->log($text);
        } catch (\Throwable) {
        }
    }
}
