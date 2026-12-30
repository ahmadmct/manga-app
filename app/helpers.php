<?php

if (!function_exists('needsProxy')) {
    function needsProxy(string $url): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https') {
            return false;
        }

        $host = strtolower($parts['host'] ?? '');
        $proxiedHosts = [
            'img.komiku.org',
            'img.mangkomic.me',
        ];

        return in_array($host, $proxiedHosts, true)
            || preg_match('/^image\d+\.komiku\.to$/', $host) === 1;
    }
}

if (!function_exists('extractChapterKey')) {
    /**
     * Extract a normalized chapter number key (e.g. "125", "115.2", "0.1")
     * from a chapter slug or title so read status survives upstream slug changes
     * (such as "dont" -> "don-t" or "chapter-115-2" -> "chapter-115.2").
     */
    function extractChapterKey(?string $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $clean = strtolower(trim($value, "/ \t\n\r"));
        if ($clean === '') {
            return null;
        }

        if (preg_match_all('/(?:^|[\s._-])(?:chapter|chap|ch)[\s._-]*(\d+(?:[.-]\d+)?)(?=$|[\s._-]|[^0-9])/i', $clean, $matches) && !empty($matches[1])) {
            $raw = end($matches[1]);
            $num = str_replace('-', '.', $raw);

            if (str_contains($num, '.')) {
                [$int, $dec] = explode('.', $num, 2);
                $int = ltrim($int, '0') ?: '0';
                $dec = rtrim($dec, '0');
                return $dec === '' ? $int : "{$int}.{$dec}";
            }

            return ltrim($num, '0') ?: '0';
        }

        return null;
    }
}

?>
