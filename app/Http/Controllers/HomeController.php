<?php

namespace App\Http\Controllers;

use App\Services\MangaApiService;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function __construct(protected MangaApiService $api) {}

    public function index(Request $request)
    {
        $latestData = $this->api->getLatestManga(1);
        // dd($latestData);
        $popularData = $this->api->getPopularManga(1);
        $genresData = $this->api->getGenres();
        $recommendedData = $this->api->getRecommendedManga(1);

        $latestManga = $latestData['manga_list'] ?? [];
        $popularManga = $popularData['manga_list'] ?? [];
        $recommendedManga = $recommendedData['manga_list'] ?? [];
        $genres = $genresData['genres'] ?? [];

        // Reading history / continue reading
        $readingHistory = auth()->check()
            ? \App\Models\ReadingHistory::where('user_id', auth()->id())
                ->latest('updated_at')
                ->limit(6)
                ->get()
                ->map(fn ($h) => [
                    'chapter_slug' => $h->chapter_slug,
                    'chapter_title' => $h->chapter_title,
                    'manga_slug' => $h->manga_slug,
                    'manga_title' => $h->manga_title,
                    'thumb' => $this->normalizeThumbUrl($h->manga_thumb),
                    'read_at' => $h->updated_at?->toDateTimeString() ?? now()->toDateTimeString(),
                ])
                ->all()
            : array_map(function ($item) {
                if (is_array($item)) {
                    $item['thumb'] = $this->normalizeThumbUrl($item['thumb'] ?? null);
                }
                return $item;
            }, session('reading_history', []));

        // Bookmarks / saved manga
        $bookmarks = auth()->check()
            ? \App\Models\Bookmark::where('user_id', auth()->id())
                ->latest('updated_at')
                ->limit(6)
                ->get()
                ->map(fn ($b) => [
                    'slug' => $b->manga_slug,
                    'title' => $b->manga_title,
                    'thumb' => $this->normalizeThumbUrl($b->manga_thumb),
                    'type' => $b->manga_type,
                ])
                ->all()
            : array_map(function ($item) {
                if (is_array($item)) {
                    $item['thumb'] = $this->normalizeThumbUrl($item['thumb'] ?? null);
                }
                return $item;
            }, array_slice(session('bookmarks', []), 0, 6));

        // Attach cached unread counts without blocking home page load
        $bookmarkSlugs = array_values(array_filter(array_map(fn ($b) => (string) ($b['slug'] ?? ''), $bookmarks)));
        if (!empty($bookmarkSlugs)) {
            $historyBySlug = [];
            if (auth()->check()) {
                $histories = \App\Models\ReadingHistory::where('user_id', auth()->id())
                    ->whereIn('manga_slug', $bookmarkSlugs)
                    ->orderBy('updated_at', 'desc')
                    ->get();
                foreach ($histories as $h) {
                    if (!isset($historyBySlug[$h->manga_slug])) {
                        $historyBySlug[$h->manga_slug] = $h->chapter_slug;
                    }
                }
            } else {
                foreach (session('reading_history', []) as $h) {
                    if (is_array($h) && !empty($h['manga_slug']) && in_array($h['manga_slug'], $bookmarkSlugs, true)) {
                        if (!isset($historyBySlug[$h['manga_slug']])) {
                            $historyBySlug[$h['manga_slug']] = $h['chapter_slug'] ?? null;
                        }
                    }
                }
            }

            foreach ($bookmarks as &$bookmark) {
                if (!is_array($bookmark)) {
                    continue;
                }
                $slug = (string) ($bookmark['slug'] ?? '');
                $lastReadSlug = $historyBySlug[$slug] ?? null;
                if ($slug === '' || !$lastReadSlug) {
                    continue;
                }
                $cachedDetail = $this->api->getCachedMangaDetail($slug);
                if (!$cachedDetail || isset($cachedDetail['error'])) {
                    continue;
                }
                $manga = $cachedDetail['manga_detail'] ?? $cachedDetail;
                $chapters = is_array($manga)
                    ? ($manga['chapter_list'] ?? $manga['chapters'] ?? $manga['chapter'] ?? [])
                    : [];
                if (!is_array($chapters) || empty($chapters)) {
                    continue;
                }
                $lastReadClean = trim((string) $lastReadSlug, '/');
                foreach (array_values($chapters) as $i => $ch) {
                    if (!is_array($ch)) {
                        continue;
                    }
                    $chSlug = trim((string) ($ch['chapter_endpoint'] ?? $ch['endpoint'] ?? ''), '/');
                    if ($chSlug !== '' && $chSlug === $lastReadClean) {
                        if ($i > 0) {
                            $bookmark['unread_count'] = $i;
                        }
                        break;
                    }
                }
            }
            unset($bookmark);
        }

        return view('home', compact(
            'latestManga',
            'popularManga',
            'recommendedManga',
            'genres',
            'readingHistory',
            'bookmarks'
        ));
    }

    private function normalizeThumbUrl(mixed $url): ?string
    {
        if (!is_string($url)) {
            return null;
        }

        $trimmed = trim($url);
        if ($trimmed === '') {
            return $trimmed;
        }

        return preg_replace(
            '/^https?:\/\/thumbnail\.komiku\.org(?=\/)/i',
            'https://thumbnail.komiku.to',
            $trimmed
        );
    }
}
