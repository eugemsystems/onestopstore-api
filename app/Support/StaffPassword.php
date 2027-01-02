<?php

namespace App\Support;

use App\Enums\RoleEnum;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * One action that cancels the passwords of staff, administrators or sellers. Everyone gets a temporary
 * password of their own, and can do nothing until they choose a new one. Customers are never touched.
 */
class StaffPassword
{
    public const SESSION = 'staff_password_mark';
    public const DAYS = 7;
    public const GROUPS = [
        'everyone' => 'All staff and administrators',
        'staff' => 'Staff and developers, not administrators',
        'admins' => 'Administrators only',
        'sellers' => 'Sellers only',
    ];
    private const TABLE = 'staff_temporary_passwords';

    public static function mark($user): string
    {
        return hash('sha256', (string) $user->password);
    }

    /** The open request to choose a new password, or null. It closes by itself when the password changes. */
    public static function pending($user): ?object
    {
        $row = DB::table(self::TABLE)->where('user_id', $user->getKey())->first();

        return $row && hash_equals($row->password_mark, self::mark($user)) ? $row : null;
    }

    public static function expired(object $pending): bool
    {
        return now()->greaterThan($pending->expires_at);
    }

    /** False for a login from before the password was changed, such as one on a lost or stolen device. */
    public static function sessionIsCurrent($user, ?string $mark): bool
    {
        return $mark !== null
            ? hash_equals(self::mark($user), $mark)
            : !DB::table(self::TABLE)->where('user_id', $user->getKey())->exists();
    }

    /** Accounts that were locked or switched off stay that way. */
    public static function people(string $group): Collection
    {
        $users = User::with('roles')->where('status', 1)->where('password', 'not like', '!%')->orderBy('name')
            ->whereHas('roles', fn ($q) => $q->where('name', '!=', RoleEnum::CONSUMER))->get();

        return $users->filter(fn ($u) => match ($group) {
            'everyone' => AccessGuard::isStaff($u),
            'staff' => AccessGuard::isStaff($u) && !$u->hasRole(RoleEnum::ADMIN),
            'admins' => $u->hasRole(RoleEnum::ADMIN),
            'sellers' => AccessGuard::isVendor($u) && !AccessGuard::isStaff($u),
            default => false,
        })->values();
    }

    /**
     * @param  User|null  $keep  The person who does this on the website: their password stays, but they must change it too.
     * @return array<int, array{name: string, email: string, role: string, password: string|null}>
     */
    public static function reset(iterable $users, bool $phoneCodesToo = false, ?User $keep = null): array
    {
        $list = [];
        foreach ($users as $user) {
            $self = $keep && $keep->is($user);
            $plain = $self ? null : self::generate();
            DB::transaction(function () use ($user, $plain, $self, $phoneCodesToo) {
                if (!$self) {
                    $user->forceFill(['password' => Hash::make($plain), 'remember_token' => null])->saveQuietly();
                    if ($phoneCodesToo) {
                        TwoFactor::reset($user);
                    }
                }
                DB::table(self::TABLE)->updateOrInsert(['user_id' => $user->getKey()], [
                    'password_mark' => self::mark($user), 'expires_at' => now()->addDays(self::DAYS), 'created_at' => now(),
                ]);
                DB::table('password_reset_tokens')->where('email', $user->email)->delete();
                self::signOutApps($user);
            });
            $list[] = ['name' => (string) $user->name, 'email' => (string) $user->email, 'role' => $user->getRoleNames()->implode(', '), 'password' => $plain];
        }

        return $list;
    }

    /** Login tokens only. Tokens that connect our own systems have other names and keep working. */
    public static function signOutApps($user): void
    {
        $user->tokens()->whereIn('name', ['auth_token', 'admin_auth'])->delete();
    }

    /** Why this new password is not good enough, or null. */
    public static function problem($user, string $new): ?string
    {
        $plain = mb_strtolower($new);
        $names = array_filter(preg_split('/[^a-z0-9]+/', mb_strtolower($user->name . ' ' . strtok((string) $user->email, '@'))), fn ($w) => strlen($w) > 3);

        return match (true) {
            mb_strlen($new) < 10 => 'Use at least 10 characters.',
            strlen($new) > 72 => 'Use at most 72 characters.',
            Hash::check($new, $user->password) => 'Choose a password that is different from the one you just used.',
            count(array_unique(mb_str_split($plain))) < 5 => 'That password is too easy to guess.',
            (bool) preg_match('/passw[o0]rd|qwerty|12345|raines|onestop/', $plain) => 'Do not use the shop name, "password" or 12345 in it.',
            (bool) array_filter($names, fn ($w) => str_contains($plain, $w)) => 'Do not use your own name or email in it.',
            default => null,
        };
    }

    private static function generate(): string
    {
        $letters = 'abcdefghjkmnpqrstuvwxyz23456789';   // no l, 1, o, 0 or i
        $out = '';
        for ($i = 0; $i < 12; $i++) {
            $out .= ($i && $i % 4 === 0 ? '-' : '') . $letters[random_int(0, strlen($letters) - 1)];
        }

        return $out;
    }
}
