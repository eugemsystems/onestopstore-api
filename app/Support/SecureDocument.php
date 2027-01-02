<?php

namespace App\Support;

use Illuminate\Support\Facades\URL;

/** Short-lived links to customer ID documents. A link without a valid signature is refused. */
class SecureDocument
{
    private const ROUTE = '/api/layby-files/';

    public static function url(?string $path, int $minutes = 30): ?string
    {
        $path = ltrim((string) $path, '/');
        if ($path === '') {
            return null;
        }

        return rtrim((string) config('app.url'), '/')
            . URL::temporarySignedRoute('layby-files.show', now()->addMinutes($minutes), ['path' => $path], false);
    }

    /** Signs a stored document link. Any other link is returned unchanged. */
    public static function sign(?string $url): ?string
    {
        $path = self::pathFrom($url);

        return $path === null ? $url : self::url($path);
    }

    public static function pathFrom(?string $url): ?string
    {
        $position = strpos((string) $url, self::ROUTE);
        if ($position === false) {
            return null;
        }

        return strtok(substr($url, $position + strlen(self::ROUTE)), '?') ?: null;
    }
}
