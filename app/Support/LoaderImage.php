<?php

namespace App\Support;

/** The loading animation chosen under Settings, if any. */
class LoaderImage
{
    /** A web address safe to put in a page or stylesheet, or null to use the built-in animation. */
    public static function custom(): ?string
    {
        $url = trim((string) rescue(fn () => data_get(getSettings(), 'general.loader_url'), '', false));

        return preg_match('~^(https?://|/(?!/))[^\s"\'<>\\\\()]+$~i', $url) ? $url : null;
    }
}
