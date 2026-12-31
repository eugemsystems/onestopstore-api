<?php

namespace App\Support;

use App\Models\User;

/** Finds the customer saved in our system for a WhatsApp number. */
class CustomerNames
{
    private const DIGITS = "regexp_replace(phone::text, '[^0-9]', '', 'g')";

    /** The last nine digits, so +263 77…, 077… and 77… are all the same number. */
    private static function key(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        return strlen($digits) >= 9 ? substr($digits, -9) : null;
    }

    /**
     * @param  iterable<string>  $phones
     * @return array<string,string> WhatsApp number => name in our system, only for numbers we know
     */
    public static function forPhones(iterable $phones): array
    {
        $keys = [];
        foreach ($phones as $phone) {
            if ($key = self::key($phone)) {
                $keys[$phone] = $key;
            }
        }
        if (!$keys) {
            return [];
        }

        $wanted = array_values(array_unique($keys));
        $users = User::query()
            ->whereRaw('right(' . self::DIGITS . ', 9) in (' . implode(',', array_fill(0, count($wanted), '?')) . ')', $wanted)
            ->whereRaw('length(' . self::DIGITS . ') >= 9')
            ->orderByDesc('id')
            ->get(['id', 'name', 'phone', 'country_code'])
            ->filter(fn (User $u) => trim((string) $u->name) !== '')
            ->groupBy(fn (User $u) => self::key($u->phone));

        $names = [];
        foreach ($keys as $phone => $key) {
            if (!$matches = $users->get($key)) {
                continue;
            }
            // Shared by several accounts: prefer the right country code, then the newest.
            $full = preg_replace('/\D/', '', $phone);
            $exact = $matches->first(fn (User $u) => str_ends_with($full, preg_replace('/\D/', '', $u->country_code . $u->phone)));
            $names[$phone] = trim(($exact ?? $matches->first())->name);
        }

        return $names;
    }
}
