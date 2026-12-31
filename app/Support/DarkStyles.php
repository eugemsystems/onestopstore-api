<?php

namespace App\Support;

/**
 * The admin pages write their colours by hand, mostly for a white background. This adds a
 * dark counterpart next to each one, using CSS light-dark(), so the page follows whichever
 * theme is switched on without any view having to change:
 *
 *   background:#fff  =>  background:#fff;background:light-dark(#fff,#161b2c)
 *
 * Only <style> blocks and style="" attributes are touched. Scripts, text areas and pages that
 * export to an image or PDF are left exactly as they are.
 */
class DarkStyles
{
    /** The old navy blues, painted as fills, take the store's red in both themes. */
    private const REBRAND = [
        '#062a6a' => '#631c21', '#0d47a1' => '#b83740', '#11529c' => '#ab333b', '#0f3d8c' => '#93282f',
        '#1565c0' => '#cc464f', '#0d6efd' => '#ee545e',
        '#0a2d6b' => '#463233', '#1a5cb8' => '#c03a43', '#1a6bcc' => '#cc424b', '#2563eb' => '#ee525c',
    ];

    public static function apply(string $html): string
    {
        // html2canvas cannot read light-dark(), so pages that take pictures of themselves stay as written.
        if (str_contains($html, 'html2canvas')) {
            return $html;
        }

        $parts = preg_split('#(<script\b.*?</script>|<textarea\b.*?</textarea>)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $html;
        }

        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) {
                continue;
            }
            $part = preg_replace_callback('#(<style\b[^>]*>)(.*?)(</style>)#is', fn ($m) => $m[1]
                . (preg_replace_callback('#\{([^{}]*)\}#', fn ($b) => '{' . self::block($b[1]) . '}', $m[2]) ?? $m[2])
                . $m[3], $part) ?? $part;
            $parts[$i] = preg_replace_callback('#(\sstyle=")([^"]*)(")#i', fn ($m) => $m[1] . self::block($m[2]) . $m[3], $part) ?? $part;
        }

        return implode('', $parts);
    }

    /** One set of declarations: a rule body or a style attribute. */
    private static function block(string $css): string
    {
        // Entities carry semicolons; a block holding any is left alone rather than split wrongly.
        if (str_contains($css, '&') && preg_match('/&#?\w+;/', $css)) {
            return $css;
        }

        $css = preg_replace_callback(
            '/(?<![\w-])(background(?:-color)?\s*:)([^;{}]+)/i',
            fn ($m) => $m[1] . strtr($m[2], self::REBRAND),
            $css
        ) ?? $css;

        // Dark text on a bright fill (a yellow badge, say) is right in both themes.
        $keepText = false;
        if (preg_match_all('/(?<![\w-])background(?:-color)?\s*:\s*(#[0-9a-f]{3,8}\b)/i', $css, $fills)) {
            foreach ($fills[1] as $fill) {
                [, , $light, $chroma] = self::hsl($fill);
                $keepText = $keepText || ($chroma > 0.35 && $light > 0.4 && $light < 0.8);
            }
        }

        $added = preg_replace_callback(
            '/(?<![\w-])(background(?:-color)?|color|border(?:-(?:top|right|bottom|left))?(?:-color)?)(\s*:\s*)([^;{}]+)/i',
            function ($m) use ($keepText) {
                $property = strtolower($m[1]);
                $kind = str_starts_with($property, 'background') ? 'fill' : ($property === 'color' ? 'text' : 'line');
                if (($kind === 'text' && $keepText) || str_contains($m[3], 'light-dark(')) {
                    return $m[0];
                }

                $important = preg_match('/\s*!important\s*$/i', $m[3]) ? ' !important' : '';
                $value = rtrim(preg_replace('/\s*!important\s*$/i', '', $m[3]));
                $changed = false;
                $dark = preg_replace_callback(
                    '/#[0-9a-f]{3,8}\b|(?<![\w#-])(?:white|black)(?![\w-])/i',
                    function ($c) use ($kind, &$changed) {
                        $other = self::counterpart($c[0], $kind);
                        if ($other === null) {
                            return $c[0];
                        }
                        $changed = true;

                        return "light-dark({$c[0]},{$other})";
                    },
                    $value
                );

                return $changed ? "{$m[1]}{$m[2]}{$value}{$important};{$m[1]}:{$dark}{$important}" : $m[0];
            },
            $css
        );

        return $added ?? $css;
    }

    /** The dark-theme colour for a light-theme one, or null when it already works on dark. */
    private static function counterpart(string $colour, string $kind): ?string
    {
        [$hue, $sat, $light, $chroma] = self::hsl($colour);
        // Slate greys carry a blue cast but are meant as greys.
        $grey = $chroma < 0.045 || ($hue >= 200 && $hue <= 230 && $chroma < 0.08);

        if ($kind === 'fill') {
            if ($light < 0.84) {
                return null;
            }
            if (!$grey) {
                return sprintf('hsl(%d 45%% 17%%)', $hue);
            }

            return $light >= 0.985 ? '#241e1e' : ($light >= 0.94 ? '#2d2526' : '#3c3233');
        }

        if ($kind === 'line') {
            return $light >= 0.78 ? ($grey ? '#433738' : sprintf('hsl(%d 40%% 30%%)', $hue)) : null;
        }

        if ($light >= 0.56) {
            return null;
        }
        if ($chroma < 0.2 || ($light < 0.3 && $hue >= 200 && $hue <= 250)) {
            return $light < 0.32 ? '#f2edee' : '#bdb4b5';
        }

        return sprintf('hsl(%d %d%% 74%%)', $hue, min(85, (int) round($sat * 100)));
    }

    /** @return array{0:int,1:float,2:float,3:float} hue, saturation, lightness, chroma */
    private static function hsl(string $colour): array
    {
        $hex = strtolower(ltrim($colour, '#'));
        $hex = ['white' => 'ffffff', 'black' => '000000'][$hex] ?? $hex;
        if (strlen($hex) === 3 || strlen($hex) === 4) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if (strlen($hex) < 6) {
            return [0, 0.0, 0.7, 0.5];
        }

        [$r, $g, $b] = array_map(fn ($i) => hexdec(substr($hex, $i, 2)) / 255, [0, 2, 4]);
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $chroma = $max - $min;
        $light = ($max + $min) / 2;
        $sat = $chroma == 0 ? 0.0 : $chroma / (1 - abs(2 * $light - 1));
        $hue = $chroma == 0 ? 0 : match ($max) {
            $r => fmod(($g - $b) / $chroma + 6, 6),
            $g => ($b - $r) / $chroma + 2,
            default => ($r - $g) / $chroma + 4,
        } * 60;

        return [(int) round($hue), min(1.0, $sat), $light, $chroma];
    }
}
