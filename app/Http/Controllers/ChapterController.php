<?php

namespace App\Http\Controllers;

use App\Models\ReadingHistory;
use App\Services\MangaApiService;
use Illuminate\Http\Request;

class ChapterController extends Controller
{
    public function __construct(protected MangaApiService $api) {}

    public function show(Request $request, string $chapterSlug)
    {
        $chapterSlug = trim($chapterSlug, '/');
        $data = $this->api->getChapter($chapterSlug);

        if (isset($data['error']) || empty($data)) {
            abort(404);
        }

        $chapter = $data['chapter'] ?? $data;
        $images = $chapter['chapter_image'] ?? $chapter['images'] ?? [];
        $chapterTitle = $chapter['chapter_title'] ?? $chapterSlug;

        // Try to parse manga slug from chapter slug
        // typical format: manga-name-chapter-X-bahasa-indonesia
        $mangaSlug = $this->extractMangaSlug($chapterSlug);
        $mangaSlug = $this->resolveMangaSlug($chapter, $chapterSlug, $mangaSlug);

        // Resolve prev/next chapter slugs and normalized chapter list (for quick jump dropdown)
        [$prevSlug, $nextSlug, $chapterList] = $this->resolvePrevNextChapterSlugs($chapter, $chapterSlug, $mangaSlug);
        
        // Handle prefetch / JSON request for seamless next-chapter preloading
        if ($request->wantsJson() || $request->ajax()) {
            $formattedImages = [];
            foreach ($images as $img) {
                $rawUrl = $img['chapter_image_link'] ?? $img['image_link'] ?? $img['url'] ?? $img['link'] ?? (is_string($img) ? $img : '');
                if ($rawUrl) {
                    $formattedImages[] = needsProxy($rawUrl) ? route('img.proxy', ['url' => $rawUrl]) : $rawUrl;
                }
            }

            return response()->json([
                'success'      => true,
                'chapterSlug'  => $chapterSlug,
                'chapterTitle' => $chapterTitle,
                'mangaSlug'    => $mangaSlug,
                'images'       => $formattedImages,
                'prevSlug'     => $prevSlug,
                'nextSlug'     => $nextSlug,
            ]);
        }

        // Save to reading history (only on actual page view) and preserve prior scroll progress
        $savedProgress = $this->saveToHistory($chapterSlug, $chapterTitle, $mangaSlug);

        return view('chapter.show', compact('chapter', 'images', 'chapterSlug', 'chapterTitle', 'mangaSlug', 'prevSlug', 'nextSlug', 'savedProgress', 'chapterList'));
    }

    private function extractMangaSlug(string $chapterSlug): string
    {
        // Remove chapter number suffix patterns (including decimal chapters like 20.2)
        $slug = preg_replace('/-chapter-[\d\w.-]+(-bahasa-indonesia)?$/i', '', $chapterSlug);
        return $slug ?: $chapterSlug;
    }

    private function resolveMangaSlug(array $chapter, string $chapterSlug, string $candidate): string
    {
        $currentSlug = trim((string) ($chapter['chapter_endpoint'] ?? $chapterSlug), '/');
        $detail = $this->api->getMangaDetail($candidate);
        $manga = $detail['manga_detail'] ?? $detail;
        $chapters = is_array($manga)
            ? ($manga['chapter_list'] ?? $manga['chapters'] ?? $manga['chapter'] ?? [])
            : [];

        foreach (is_array($chapters) ? $chapters : [] as $item) {
            $endpoint = is_array($item) ? trim((string) ($item['chapter_endpoint'] ?? $item['endpoint'] ?? ''), '/') : '';
            if ($endpoint !== '' && $endpoint === $currentSlug) {
                return $candidate;
            }
        }

        // Some APIs use a short chapter prefix (e.g. sword-king) that is
        // different from the manga endpoint. Resolve the real manga via search.
        $results = $this->api->searchManga(str_replace('-', ' ', $candidate));
        $items = $results['manga_list'] ?? $results['mangas'] ?? $results['results'] ?? $results;

        foreach (is_array($items) ? $items : [] as $item) {
            if (!is_array($item)) {
                continue;
            }

            $endpoint = trim((string) ($item['manga_endpoint'] ?? $item['endpoint'] ?? $item['slug'] ?? ''), '/');
            if ($endpoint === '') {
                continue;
            }

            $resolvedDetail = $this->api->getMangaDetail($endpoint);
            $resolvedManga = $resolvedDetail['manga_detail'] ?? $resolvedDetail;
            $resolvedChapters = is_array($resolvedManga)
                ? ($resolvedManga['chapter_list'] ?? $resolvedManga['chapters'] ?? $resolvedManga['chapter'] ?? [])
                : [];

            foreach (is_array($resolvedChapters) ? $resolvedChapters : [] as $resolvedChapter) {
                $resolvedEndpoint = is_array($resolvedChapter)
                    ? trim((string) ($resolvedChapter['chapter_endpoint'] ?? $resolvedChapter['endpoint'] ?? ''), '/')
                    : '';
                if ($resolvedEndpoint === $currentSlug) {
                    return $endpoint;
                }
            }
        }

        return $candidate;
    }

    private function saveToHistory(string $chapterSlug, string $chapterTitle, string $mangaSlug): int
    {
        $history = session('reading_history', []);
        $savedProgress = 0;

        foreach ($history as $item) {
            if (is_array($item) && trim((string) ($item['chapter_slug'] ?? ''), '/') === $chapterSlug) {
                $savedProgress = max(0, min(100, (int) ($item['progress'] ?? 0)));
                break;
            }
        }

        // Remove duplicate
        $history = array_filter($history, fn($h) => trim((string) ($h['chapter_slug'] ?? ''), '/') !== $chapterSlug);

        array_unshift($history, [
            'chapter_slug' => $chapterSlug,
            'chapter_title' => $chapterTitle,
            'manga_slug' => $mangaSlug,
            'progress' => $savedProgress,
            'read_at' => now()->toDateTimeString(),
        ]);

        session(['reading_history' => array_slice(array_values($history), 0, 50)]);

        if (auth()->check()) {
            $existing = ReadingHistory::where('user_id', auth()->id())
                ->where('chapter_slug', $chapterSlug)
                ->first();

            if ($existing) {
                $savedProgress = max(0, min(100, (int) ($existing->progress ?? 0)));
                $existing->update([
                    'manga_slug' => $mangaSlug,
                    'chapter_title' => $chapterTitle,
                ]);
            } else {
                ReadingHistory::create([
                    'user_id' => auth()->id(),
                    'manga_slug' => $mangaSlug,
                    'chapter_slug' => $chapterSlug,
                    'chapter_title' => $chapterTitle,
                    'progress' => 0,
                ]);
            }
        }

        return $savedProgress;
    }

    /**
     * @return array{0:string,1:string,2:array<int,array{slug:string,title:string,number:float|null}>} [prevSlug, nextSlug, chapterList]
     */
    private function resolvePrevNextChapterSlugs(array $chapter, string $chapterSlug, string $mangaSlug): array
    {
        $prevChapter = $chapter['prev_chapter'] ?? $chapter['previous_chapter'] ?? $chapter['chapter_prev'] ?? null;
        $nextChapter = $chapter['next_chapter'] ?? $chapter['chapter_next'] ?? null;

        $prevSlug = is_array($prevChapter)
            ? ($prevChapter['chapter_endpoint'] ?? $prevChapter['endpoint'] ?? '')
            : (is_string($prevChapter) ? $prevChapter : '');

        $nextSlug = is_array($nextChapter)
            ? ($nextChapter['chapter_endpoint'] ?? $nextChapter['endpoint'] ?? '')
            : (is_string($nextChapter) ? $nextChapter : '');

        $prevSlug = trim($prevSlug, '/');
        $nextSlug = trim($nextSlug, '/');

        // Fallback: derive missing directions and quick chapter list from manga detail.
        $detail = $this->api->getMangaDetail($mangaSlug);
        $manga = $detail['manga_detail'] ?? $detail;
        $chapters = $manga['chapter_list'] ?? $manga['chapters'] ?? $manga['chapter'] ?? [];

        if (!is_array($chapters) || $chapters === []) {
            return [$prevSlug, $nextSlug, []];
        }

        $currentSlug = trim((string) ($chapter['chapter_endpoint'] ?? $chapterSlug), '/');
        $currentIndex = null;
        $entries = [];
        $chapterList = [];

        foreach (array_values($chapters) as $i => $ch) {
            if (!is_array($ch)) {
                continue;
            }

            $slug = trim((string) ($ch['chapter_endpoint'] ?? $ch['endpoint'] ?? ''), '/');
            $title = (string) ($ch['chapter_title'] ?? $ch['title'] ?? $slug);
            $number = $this->extractChapterNumber($title . ' ' . $slug);
            $entries[] = [
                'index' => $i,
                'slug' => $slug,
                'number' => $number,
            ];
            if ($slug !== '') {
                $chapterList[] = [
                    'slug' => $slug,
                    'title' => $title ?: $slug,
                    'number' => $number,
                ];
            }
            if ($slug !== '' && $slug === $currentSlug) {
                $currentIndex = $i;
            }
        }

        if ($currentIndex === null) {
            return [$prevSlug, $nextSlug, $chapterList];
        }

        $current = collect($entries)->firstWhere('index', $currentIndex);
        $currentNumber = $current['number'] ?? null;

        // Prefer numeric chapter ordering. This works whether the API returns
        // chapters oldest -> newest or newest -> oldest.
        if ($currentNumber !== null) {
            $numbered = collect($entries)->filter(fn ($entry) => $entry['number'] !== null);

            if ($nextSlug === '') {
                $nextSlug = (string) ($numbered->filter(fn ($entry) => $entry['number'] > $currentNumber)
                    ->sortBy('number')->first()['slug'] ?? '');
            }
            if ($prevSlug === '') {
                $prevSlug = (string) ($numbered->filter(fn ($entry) => $entry['number'] < $currentNumber)
                    ->sortByDesc('number')->first()['slug'] ?? '');
            }
        } else {
            // Last-resort positional fallback for non-numeric chapter labels.
            $position = collect($entries)->search(fn ($entry) => $entry['index'] === $currentIndex);
            if ($nextSlug === '' && isset($entries[$position + 1])) {
                $nextSlug = $entries[$position + 1]['slug'];
            }
            if ($prevSlug === '' && $position !== false && $position > 0) {
                $prevSlug = $entries[$position - 1]['slug'];
            }
        }

        return [$prevSlug, $nextSlug, $chapterList];
    }

    private function extractChapterNumber(string $value): ?float
    {
        if (preg_match('/(?:chapter|chap|ch)[\s._-]*(\d+(?:\.\d+)?)/i', $value, $matches)) {
            return (float) $matches[1];
        }

        return null;
    }
}
