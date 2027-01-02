<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use App\Support\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class AdminTwoFactorController extends Controller
{
    private const PENDING = 'two_factor_new_secret';

    public function show(Request $request)
    {
        $user = Auth::guard('web')->user();
        if (!$user) {
            return redirect()->route('admin.login');
        }
        if (!TwoFactor::needed($user) || (int) $request->session()->get(TwoFactor::SESSION) === (int) $user->getKey()) {
            return redirect()->route('admin.dashboard');
        }
        if (TwoFactor::enrolled($user)) {
            return $this->page(['mode' => 'code']);
        }

        $secret = $request->session()->get(self::PENDING);
        if (!$secret) {
            $secret = TwoFactor::newSecret();
            $request->session()->put(self::PENDING, $secret);
        }

        return $this->page([
            'mode' => 'setup',
            'secret' => trim(chunk_split($secret, 4, ' ')),
            'qr' => QrCode::format('svg')->size(210)->margin(1)->generate(TwoFactor::uri($user, $secret)),
        ]);
    }

    public function submit(Request $request)
    {
        $user = Auth::guard('web')->user();
        if (!$user) {
            return redirect()->route('admin.login');
        }
        $code = (string) $request->input('code');

        if (TwoFactor::enrolled($user)) {
            if (TwoFactor::locked($user)) {
                return back()->withErrors(['code' => 'Too many wrong codes. Wait 5 minutes and try again.']);
            }
            if (!TwoFactor::check($user, $code)) {
                return back()->withErrors(['code' => 'That code is wrong or was already used. Wait for a new one and try again.']);
            }
            $this->passed($request, $user);

            return redirect()->intended(route('admin.dashboard'));
        }

        $codes = TwoFactor::enrol($user, (string) $request->session()->get(self::PENDING), $code);
        if (!$codes) {
            return back()->withErrors(['code' => 'That code is not right. Check that your phone shows the correct time, then try the newest code.']);
        }
        $request->session()->forget(self::PENDING);
        $this->passed($request, $user);
        try {
            ActivityLogger::make()->useLog('auth')->event('two-factor')->by($user)->log("Two-step login set up: {$user->name} ({$user->email})");
        } catch (\Throwable) {
        }

        return $this->page(['mode' => 'saved', 'codes' => $codes, 'next' => $request->session()->pull('url.intended', route('admin.dashboard'))]);
    }

    private function passed(Request $request, $user): void
    {
        $request->session()->regenerate();
        $request->session()->put(TwoFactor::SESSION, (int) $user->getKey());
    }

    private function page(array $data)
    {
        return response()->view('admin.auth.two-factor', $data)->header('Cache-Control', 'no-store, private');
    }
}
