<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Two-step login (authenticator app codes, RFC 6238) for everyone who can open the admin system:
 * staff, administrators, developers and sellers. Customers of the shop never need it.
 */
class TwoFactor
{
    public const SESSION = 'two_factor_ok';
    private const TABLE = 'user_two_factor';
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function needed($user): bool
    {
        return config('two_factor.required', true)
            && self::isTeam($user);
    }

    /** Everyone who can open the admin system. */
    public static function isTeam($user): bool
    {
        return AccessGuard::isStaff($user) || AccessGuard::isVendor($user);
    }

    public static function enrolled($user): bool
    {
        return DB::table(self::TABLE)->where('user_id', $user->getKey())->exists();
    }

    public static function newSecret(): string
    {
        $secret = '';
        foreach (str_split(random_bytes(32)) as $byte) {
            $secret .= self::ALPHABET[ord($byte) & 31];
        }

        return $secret;
    }

    public static function uri($user, string $secret): string
    {
        $issuer = (string) config('two_factor.issuer', 'Admin');

        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $user->email)
            . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
    }

    /** Saves the secret once the first code proves the app works. Returns the recovery codes, or null. */
    public static function enrol($user, string $secret, ?string $code): ?array
    {
        $step = self::matchingStep($secret, $code);
        if ($step === null) {
            return null;
        }

        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $codes[] = strtolower(Str::random(5)) . '-' . strtolower(Str::random(5));
        }

        // insertOrIgnore: a second set-up can never replace the first one.
        $saved = DB::table(self::TABLE)->insertOrIgnore([
            'user_id' => $user->getKey(),
            'secret' => Crypt::encryptString($secret),
            'recovery_codes' => json_encode(array_map(fn ($c) => hash('sha256', $c), $codes)),
            'last_step' => $step,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $saved ? $codes : null;
    }

    /** True when the code is right. Each code works once, and wrong tries are limited. */
    public static function check($user, ?string $code): bool
    {
        $code = strtolower(trim((string) $code));
        $key = 'two-factor:' . $user->getKey();
        if ($code === '' || self::locked($user)) {
            return false;
        }
        RateLimiter::hit($key, 300);

        $row = DB::table(self::TABLE)->where('user_id', $user->getKey())->first();
        if (!$row) {
            return false;
        }

        $ok = false;
        $digits = str_replace(' ', '', $code);
        if (preg_match('/^\d{6}$/', $digits)) {
            $step = self::matchingStep(Crypt::decryptString($row->secret), $digits);
            $ok = $step !== null && DB::table(self::TABLE)->where('user_id', $row->user_id)
                ->where('last_step', '<', $step)->update(['last_step' => $step, 'updated_at' => now()]) === 1;
        } elseif (preg_match('/^[a-z0-9]{5}-[a-z0-9]{5}$/', $code)) {
            $left = json_decode($row->recovery_codes, true) ?: [];
            $at = array_search(hash('sha256', $code), $left, true);
            if ($at !== false) {
                unset($left[$at]);
                $ok = DB::table(self::TABLE)->where('user_id', $row->user_id)->where('recovery_codes', $row->recovery_codes)
                    ->update(['recovery_codes' => json_encode(array_values($left)), 'updated_at' => now()]) === 1;
            }
        }

        if ($ok) {
            RateLimiter::clear($key);
        }

        return $ok;
    }

    public static function locked($user): bool
    {
        return RateLimiter::tooManyAttempts('two-factor:' . $user->getKey(), 6);
    }

    /**
     * For apps that only have a password box: the code may be sent as "otp", or typed straight after
     * the password. Returns [is the password right, the code or null].
     */
    public static function splitPassword($user, ?string $typed, ?string $otp = null): array
    {
        $typed = (string) $typed;
        if (Hash::check($typed, $user->password)) {
            return [true, $otp];
        }
        if (self::needed($user) && preg_match('/^(.+?)\s*(\d{6})$/su', $typed, $m) && Hash::check($m[1], $user->password)) {
            return [true, $m[2]];
        }

        return [false, null];
    }

    /** What to tell an app login that may not go on yet, or null when it may. */
    public static function refusal($user, ?string $code): ?string
    {
        if (!self::needed($user)) {
            return null;
        }
        if (!self::enrolled($user)) {
            return 'Set up two-step login first: open ' . route('admin.login') . ' in a browser and sign in there once.';
        }
        if (trim((string) $code) === '') {
            return 'Type the 6-digit code from your authenticator app straight after your password, in the same box.';
        }
        if (self::locked($user)) {
            return 'Too many wrong codes. Wait 5 minutes and try again.';
        }

        return self::check($user, $code) ? null : 'The 6-digit code is wrong or was already used. Wait for a new one and try again.';
    }

    public static function reset($user): bool
    {
        RateLimiter::clear('two-factor:' . $user->getKey());

        return DB::table(self::TABLE)->where('user_id', $user->getKey())->delete() > 0;
    }

    private static function matchingStep(string $secret, ?string $code): ?int
    {
        $code = str_replace(' ', '', (string) $code);
        if (!preg_match('/^\d{6}$/', $code)) {
            return null;
        }
        $now = intdiv(time(), 30);
        foreach ([$now, $now - 1, $now + 1] as $step) {
            if (hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    public static function code(string $secret, int $step): string
    {
        $bits = '';
        foreach (str_split($secret) as $char) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }
        $key = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $key .= chr(bindec($byte));
            }
        }
        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $offset = ord($hash[19]) & 15;
        $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7fffffff;

        return str_pad((string) ($number % 1000000), 6, '0', STR_PAD_LEFT);
    }
}
