<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

class ImageProxyController extends Controller
{
    private array $refererMap = [
        'img.komiku.org'    => 'https://komiku.org/',
        'img.mangkomic.me'  => 'https://mangkomic.me/',
    ];

    public function proxy(Request $request)
    {
        $url = $request->query('url');

        if (!$url || !filter_var($url, FILTER_VALIDATE_URL)) {
            abort(400, 'Invalid URL');
        }

        // 1. Hotlinking Protection (Anti-Leech)
        $this->validateHotlinking($request);

        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        $isKomikuImageHost = preg_match('/^image\d+\.komiku\.to$/', $host) === 1;
        $isLegacyAllowedHost = isset($this->refererMap[$host]);

        if (($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user'])
            || isset($parts['pass'])
            || (isset($parts['port']) && $parts['port'] !== 443)
            || (!$isKomikuImageHost && !$isLegacyAllowedHost)) {
            abort(403, 'Host not allowed');
        }

        // The API rotates pages through image2, image3, image4, etc. In
        // practice some of those aliases time out while image2 serves the
        // same page paths, so normalize the rotating aliases to the stable one.
        if ($isKomikuImageHost) {
            $url = preg_replace('/^https:\/\/image\d+\.komiku\.to(?=\/)/i', 'https://image2.komiku.to', $url);
            $host = 'image2.komiku.to';
        }

        // 2. Local Disk Cache Check
        $cacheHash = sha1($url);
        $cacheSubDir = storage_path('app/manga_cache/' . substr($cacheHash, 0, 2));
        $cachePath = $cacheSubDir . '/' . $cacheHash;

        if (file_exists($cachePath) && filesize($cachePath) > 0) {
            $mimeType = @mime_content_type($cachePath) ?: 'image/jpeg';
            return response()->file($cachePath, [
                'Content-Type'  => $mimeType,
                'Cache-Control' => 'public, max-age=2592000, stale-while-revalidate=86400, immutable',
                'X-Proxy-Cache' => 'HIT',
                'X-Proxied'     => '1',
            ]);
        }

        // 3. Fetch from remote upstream
        $referer = $this->refererMap[$host] ?? 'https://komiku.to/';
        try {
            $response = Http::withHeaders([
                'Referer'         => $referer,
                'User-Agent'      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                'Accept'          => 'image/avif,image/webp,image/apng,image/*,*/*;q=0.8',
                'Accept-Encoding' => 'identity',
            ])->retry(3, 300, throw: false)->timeout(20)->get($url);
        } catch (\Throwable $e) {
            abort(502, 'Image source unavailable');
        }

        if (!$response || !$response->successful()) {
            abort(502, 'Image source unavailable');
        }

        $contentType = strtolower(trim(explode(';', $response->header('Content-Type') ?? '')[0]));
        if (!str_starts_with($contentType, 'image/')) {
            abort(502, 'Image source returned a non-image response');
        }

        // 4. Save to Disk Cache atomically
        $body = $response->body();
        if (!empty($body)) {
            File::ensureDirectoryExists($cacheSubDir);
            $tempPath = $cachePath . '.' . uniqid('tmp_', true);
            if (@file_put_contents($tempPath, $body) !== false) {
                @rename($tempPath, $cachePath);
            }
        }

        return response($body, 200, [
            'Content-Type'  => $contentType,
            'Cache-Control' => 'public, max-age=2592000, stale-while-revalidate=86400, immutable',
            'X-Proxy-Cache' => 'MISS',
            'X-Proxied'     => '1',
        ]);
    }

    /**
     * Prevent external websites from leeching image proxy bandwidth.
     */
    private function validateHotlinking(Request $request): void
    {
        // Block browser cross-site embeds
        $secFetchSite = strtolower((string) $request->header('sec-fetch-site', ''));
        if ($secFetchSite === 'cross-site') {
            abort(403, 'Hotlinking is not allowed');
        }

        // Check referer domain if present
        $referer = (string) $request->header('referer', '');
        if ($referer !== '') {
            $refererHost = parse_url($referer, PHP_URL_HOST);
            if ($refererHost) {
                $refererHost = strtolower($refererHost);
                $currentHost = strtolower($request->getHost());
                $appUrl = (string) config('app.url', '');
                $appHost = strtolower((string) (parse_url($appUrl, PHP_URL_HOST) ?? ''));

                $isAllowed = ($refererHost === $currentHost)
                    || ($appHost !== '' && $refererHost === $appHost)
                    || str_ends_with($refererHost, '.' . $currentHost)
                    || ($appHost !== '' && str_ends_with($refererHost, '.' . $appHost))
                    || in_array($refererHost, ['localhost', '127.0.0.1'], true);

                if (!$isAllowed) {
                    abort(403, 'Hotlinking is not allowed');
                }
            }
        }
    }
}
