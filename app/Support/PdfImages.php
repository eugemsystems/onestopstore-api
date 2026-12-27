<?php

namespace App\Support;

use App\Models\InvoiceQuotation;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Puts a document's product pictures inside the PDF. The server downloads each one itself and
 * hands dompdf a small data URI: dompdf fetching them through our own /proxy-image address
 * means the site calling itself, and a failed fetch prints the product name over the table.
 */
class PdfImages
{
    /** Printed at 45px, so anything larger only makes the file bigger. */
    private const MAX_SIDE = 180;

    /** Changes the items in memory only; nothing is saved. A picture that fails prints "No Image". */
    public static function embed(InvoiceQuotation $document): void
    {
        $done = [];
        foreach ($document->items as $item) {
            $url = $item->image_url;
            if (!empty($url)) {
                $item->setAttribute('image_url', $done[$url] ??= self::dataUri($url));
            }
        }
    }

    private static function dataUri(string $url): ?string
    {
        if (str_starts_with($url, 'data:')) {
            return $url;
        }
        $url = self::source($url);
        if (!preg_match('#^https?://#i', $url)) {
            return null;
        }

        try {
            $response = Http::withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; OneStopProxy/1.0)'])
                ->connectTimeout(5)->timeout(15)->get($url);
            if (!$response->successful()) {
                Log::warning('PDF picture not fetched', ['url' => $url, 'status' => $response->status()]);
                return null;
            }

            return self::encode($response->body());
        } catch (\Throwable $e) {
            Log::warning('PDF picture not fetched', ['url' => $url, 'error' => $e->getMessage()]);
            return null;
        }
    }

    /** The real address behind a /proxy-image link, for the hosts the proxy serves. */
    private static function source(string $url): string
    {
        if (!str_ends_with((string) parse_url($url, PHP_URL_PATH), '/proxy-image')) {
            return $url;
        }
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $real = $query['url'] ?? '';
        $host = is_string($real) ? parse_url($real, PHP_URL_HOST) : null;

        return in_array($host, ['media.takealot.com', 'media.onestopstore.co.zw'], true) ? $real : $url;
    }

    /** A small JPEG on white, whatever came in (dompdf cannot draw WebP). */
    private static function encode(string $bytes): ?string
    {
        $info = @getimagesizefromstring($bytes);
        if (!$info) {
            return null;
        }

        $source = function_exists('imagecreatefromstring') ? @imagecreatefromstring($bytes) : false;
        if (!$source) {
            // No GD: JPEG is the one format dompdf draws without it.
            return $info['mime'] === 'image/jpeg' ? 'data:image/jpeg;base64,' . base64_encode($bytes) : null;
        }

        $scale = min(1, self::MAX_SIDE / max($info[0], $info[1]));
        $width = max(1, (int) round($info[0] * $scale));
        $height = max(1, (int) round($info[1] * $scale));
        $small = imagecreatetruecolor($width, $height);
        imagefill($small, 0, 0, imagecolorallocate($small, 255, 255, 255));
        imagecopyresampled($small, $source, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);

        ob_start();
        imagejpeg($small, null, 85);

        return 'data:image/jpeg;base64,' . base64_encode(ob_get_clean());
    }
}
