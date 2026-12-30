<?php

namespace App\Http\Controllers;

use App\Models\Bookmark;
use App\Models\ReadingHistory;
use App\Services\MangaApiService;
use Illuminate\Http\Request;

class MangaController extends Controller
{
    public function __construct(protected MangaApiService $api) {}

    public function index(Request $request)
    {
        $page = (int) $request->get('page', 1);
        $perPage = (int) $request->get('per_page', 24);
        $data = $this->api->getLatestMangaPerPage($page, $perPage);
        $manga = $data['manga_list'] ?? [];
        $perPage = (int) ($data['per_page'] ?? $perPage);

        $genresData = $this->api->getGenres();
        $genres = $genresData['genres'] ?? [];

        return view('manga.index', compact('manga', 'page', 'perPage', 'genres'));
    }

    public function show(string $slug)
    {
        $slug = trim($slug, '/');
        $data = $this->api->getMangaDetail($slug);

        if (isset($data['error']) || empty($data) || (isset($data['status']) && $data['status'] === false)) {
            abort(404);
        }

        $manga = $data['manga_detail'] ?? $data;
        if (empty($manga) || (!is_array($manga)) || empty($manga['title'])) {
            abort(404);
        }

        $chapters = $manga['chapter_list'] ?? $manga['chapters'] ?? $manga['chapter'] ?? [];

        // Add to recently viewed
        $this->addToRecentlyViewed($manga, $slug);

        $isBookmarked = auth()->check()
            ? Bookmark::where('user_id', auth()->id())->where('manga_slug', $slug)->exists()
            : in_array($slug, array_column(session('bookmarks', []), 'slug'));
        $readChapterSlugs = [];
        $readChapterKeys = [];
        $lastRead = null;

        $historyMangaSlugs = [$slug];
        if (!empty($chapters)) {
            $sampleCh = reset($chapters);
            $sampleEndpoint = trim((string) ($sampleCh['chapter_endpoint'] ?? $sampleCh['endpoint'] ?? ''), '/');
            $samplePrefix = $sampleEndpoint !== ''
                ? preg_replace('/-chapter-[\d\w.-]+(-bahasa-indonesia)?$/i', '', $sampleEndpoint)
                : '';
            if (is_string($samplePrefix) && $samplePrefix !== '' && $samplePrefix !== $slug) {
                $historyMangaSlugs[] = $samplePrefix;
            }
        }

        if (auth()->check()) {
            $histories = ReadingHistory::where('user_id', auth()->id())
                ->whereIn('manga_slug', $historyMangaSlugs)
                ->latest('updated_at')
                ->get();

            $readChapterSlugs = $histories->pluck('chapter_slug')
                ->map(fn ($chapterSlug) => trim((string) $chapterSlug, '/'))
                ->all();
            $lastRead = $histories->first();
        } else {
            $histories = collect(session('reading_history', []))
                ->filter(fn ($item) => is_array($item) && in_array($item['manga_slug'] ?? '', $historyMangaSlugs, true));

            $readChapterSlugs = $histories->pluck('chapter_slug')
                ->map(fn ($chapterSlug) => trim((string) $chapterSlug, '/'))
                ->all();
            $lastRead = $histories->first();
        }

        foreach ($readChapterSlugs as $readSlug) {
            $key = extractChapterKey($readSlug);
            if ($key !== null) {
                $readChapterKeys[$key] = true;
            }
        }
        $readChapterKeys = array_keys($readChapterKeys);

        // Resolve continueSlug against current upstream chapter list so old slugs
        // (e.g. "dont" vs "don-t") still open cleanly without 404.
        $continueSlug = '';
        if (!empty($chapters)) {
            $firstChapter = end($chapters);
            $firstSlug = trim((string) ($firstChapter['chapter_endpoint'] ?? $firstChapter['endpoint'] ?? ''), '/');
            $lastReadSlug = $lastRead ? trim((string) ($lastRead['chapter_slug'] ?? $lastRead->chapter_slug ?? ''), '/') : '';

            if ($lastReadSlug !== '') {
                $lastReadKey = extractChapterKey($lastReadSlug);
                $matchedSlug = null;

                foreach ($chapters as $chItem) {
                    $chSlug = trim((string) ($chItem['chapter_endpoint'] ?? $chItem['endpoint'] ?? ''), '/');
                    if ($chSlug === '') {
                        continue;
                    }
                    if ($chSlug === $lastReadSlug) {
                        $matchedSlug = $chSlug;
                        break;
                    }
                    if ($matchedSlug === null && $lastReadKey !== null && extractChapterKey($chSlug) === $lastReadKey) {
                        $matchedSlug = $chSlug;
                    }
                }

                $continueSlug = $matchedSlug ?? $lastReadSlug;
            } else {
                $continueSlug = $firstSlug;
            }
        }

        return view('manga.show', compact('manga', 'chapters', 'slug', 'isBookmarked', 'readChapterSlugs', 'readChapterKeys', 'lastRead', 'continueSlug'));
    }

    public function genre(string $genre, Request $request)
    {
        $page = (int) $request->get('page', 1);
        $perPage = (int) $request->get('per_page', 24);
        $data = $this->api->getMangaByGenrePerPage($genre, $page, $perPage);
        $manga = $data['manga_list'] ?? [];
        $perPage = (int) ($data['per_page'] ?? $perPage);
        $genresData = $this->api->getGenres();
        $genres = $genresData['genres'] ?? [];

        return view('manga.genre', compact('manga', 'genre', 'page', 'perPage', 'genres'));
    }

    private function addToRecentlyViewed(array $manga, string $slug): void
    {
        $history = session('recently_viewed', []);
        
        // Remove existing entry if present
        $history = array_filter($history, fn($h) => ($h['slug'] ?? '') !== $slug);
        
        // Add to beginning
        array_unshift($history, [
            'slug' => $slug,
            'title' => $manga['title'] ?? 'Unknown',
            'thumb' => $manga['thumb'] ?? $manga['image'] ?? '',
            'type' => $manga['type'] ?? 'Manga',
            'viewed_at' => now()->toDateTimeString(),
        ]);

        // Keep only last 20
        session(['recently_viewed' => array_slice(array_values($history), 0, 20)]);
    }
}
