<?php

namespace App\Mcp\Http;

use Laravel\Mcp\Server\Http\Controllers\OAuthRegisterController;

/**
 * laravel/mcp only compares redirect addresses as plain prefixes. This adds
 * `https://*.example.com` entries to mcp.redirect_domains, matching any subdomain
 * (not example.com itself, which needs its own entry).
 */
class WildcardOAuthRegisterController extends OAuthRegisterController
{
    protected function allowedDomains(): array
    {
        $domains = parent::allowedDomains();

        foreach ((array) request()->input('redirect_uris', []) as $uri) {
            $parts = is_string($uri) ? parse_url($uri) : false;
            if (!$parts || empty($parts['host'])) {
                continue;
            }
            $host = strtolower($parts['host']);

            foreach (config('mcp.redirect_domains', []) as $allowed) {
                if (!str_starts_with($allowed, 'https://*.')) {
                    continue;
                }
                $suffix = preg_quote(rtrim(substr($allowed, strlen('https://*.')), '/'), '/');
                if (preg_match('/^(?:[a-z0-9-]+\.)+' . $suffix . '$/D', $host)) {
                    // The parent still requires the address to start with this exact origin,
                    // so a user@ part or a backslash trick is refused.
                    $domains[] = 'https://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . '/';
                }
            }
        }

        return $domains;
    }
}
