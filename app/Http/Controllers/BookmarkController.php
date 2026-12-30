<?php

namespace App\Http\Controllers;

use App\Models\Bookmark;
use App\Models\ReadingHistory;
use App\Services\MangaApiService;
use Illuminate\Http\Request;

class BookmarkController extends Controller
{
    public const STATUSES = ['reading', 'plan_to_read', 'completed'];

    public function __construct(protected MangaApiService $api) {}

    public function index()
    {
        $bookmarks = $this->bookmarkItems();
        $slugs = array_values(array_filter(array_map(fn ($b) => (string) ($b['slug'] ?? ''), $bookmarks)));

        // Get latest reading history specifically for the bookmarked manga
        $historyBySlug = $this->latestReadingHistoryBySlugs($slugs);

        // Enrich bookmarks with status, last_read_at, and "unread count" if detail is already cached.
        // If not cached, the page still loads instantly and client-side script fetches them asynchronously.
        $bookmarks = array_values(array_map(function ($bookmark) use ($historyBySlug) {
            if (!is_array($bookmark)) {
                return $bookmark;
            }

            $status = (string) ($bookmark['status'] ?? 'reading');
            $bookmark['status'] = in_array($status, self::STATUSES, true) ? $status : 'reading';

            $slug = (string) ($bookmark['slug'] ?? '');
            if ($slug === '' || !isset($historyBySlug[$slug])) {
                return $bookmark;
            }

            $lastRead = $historyBySlug[$slug];
            $bookmark['last_read_at'] = $lastRead['read_at'] ?? null;
            $cachedDetail = $this->api->getCachedMangaDetail($slug);
            if ($cachedDetail) {
                $unread = $this->calculateUnread($cachedDetail, $lastRead['chapter_slug'] ?? null);
                if ($unread !== null && $unread > 0) {
                    $bookmark['unread_count'] = $unread;
                }
            }

            return $bookmark;
        }, $bookmarks));

        return view('bookmarks.index', compact('bookmarks'));
    }

    public function updateStatus(Request $request)
    {
        $validated = $request->validate([
            'slug' => 'required|string|max:255',
            'status' => 'required|string|in:' . implode(',', self::STATUSES),
        ]);

        $slug = trim($validated['slug'], '/');
        $status = $validated['status'];

        if (auth()->check()) {
            $updated = Bookmark::where('user_id', auth()->id())
                ->where('manga_slug', $slug)
                ->update(['status' => $status]);

            if ($updated === 0) {
                return response()->json(['success' => false, 'message' => 'Bookmark not found'], 404);
            }

            return response()->json([
                'success' => true,
                'slug' => $slug,
                'status' => $status,
            ]);
        }

        $bookmarks = session('bookmarks', []);
        $found = false;
        foreach ($bookmarks as &$item) {
            if (is_array($item) && trim((string) ($item['slug'] ?? ''), '/') === $slug) {
                $item['status'] = $status;
                $found = true;
                break;
            }
        }
        unset($item);

        if (!$found) {
            return response()->json(['success' => false, 'message' => 'Bookmark not found'], 404);
        }

        session(['bookmarks' => $bookmarks]);

        return response()->json([
            'success' => true,
            'slug' => $slug,
            'status' => $status,
        ]);
    }

    public function unreadCounts(Request $request)
    {
        $slugsInput = $request->input('slugs');
        if (is_string($slugsInput)) {
            $slugs = array_filter(array_map('trim', explode(',', $slugsInput)));
        } elseif (is_array($slugsInput)) {
            $slugs = array_filter(array_map('trim', $slugsInput));
        } else {
            $bookmarks = $this->bookmarkItems();
            $slugs = array_column($bookmarks, 'slug');
        }

        $slugs = array_values(array_unique(array_slice($slugs, 0, 30)));
        if (empty($slugs)) {
            return response()->json(['unread' => []]);
        }

        $latestHistory = $this->latestReadingHistoryBySlugs($slugs);
        $slugsWithHistory = array_keys($latestHistory);

        if (empty($slugsWithHistory)) {
            return response()->json(['unread' => []]);
        }

        $details = $this->api->getMultipleMangaDetails($slugsWithHistory);

        $unreadMap = [];
        foreach ($slugsWithHistory as $slug) {
            if (!isset($details[$slug])) {
                continue;
            }

            $lastRead = $latestHistory[$slug] ?? null;
            $unread = $this->calculateUnread($details[$slug], $lastRead['chapter_slug'] ?? null);
            if ($unread !== null && $unread > 0) {
                $unreadMap[$slug] = $unread;
            }
        }

        return response()->json([
            'unread' => $unreadMap,
        ]);
    }

    public function toggle(Request $request)
    {
        if ($request->boolean('clear_all')) {
            if (auth()->check()) {
                Bookmark::where('user_id', auth()->id())->delete();
            }

            session()->forget('bookmarks');

            return response()->json([
                'success' => true,
                'bookmarked' => false,
                'count' => 0,
            ]);
        }

        $slug = trim((string) $request->input('slug'));
        $title = $request->input('title') ?: 'Unknown';
        $thumb = $this->normalizeThumbUrl($request->input('thumb'));
        $type = $request->input('type') ?: 'Manga';

        if (auth()->check()) {
            $bookmark = Bookmark::where('user_id', auth()->id())
                ->where('manga_slug', $slug)
                ->first();

            if ($bookmark) {
                $bookmark->delete();
                $bookmarked = false;
            } else {
                Bookmark::create([
                    'user_id' => auth()->id(),
                    'manga_slug' => $slug,
                    'manga_title' => $title,
                    'manga_thumb' => $thumb,
                    'manga_type' => $type,
                    'status' => 'reading',
                ]);
                $bookmarked = true;
            }

            return response()->json([
                'bookmarked' => $bookmarked,
                'count' => Bookmark::where('user_id', auth()->id())->count(),
            ]);
        }

        $bookmarks = session('bookmarks', []);
        $existing = array_search($slug, array_column($bookmarks, 'slug'));

        if ($existing !== false) {
            // Remove bookmark
            array_splice($bookmarks, $existing, 1);
            $bookmarked = false;
        } else {
            // Add bookmark
            array_unshift($bookmarks, [
                'slug' => $slug,
                'title' => $title,
                'thumb' => $thumb,
                'type' => $type,
                'status' => 'reading',
                'bookmarked_at' => now()->toDateTimeString(),
            ]);
            $bookmarked = true;
        }

        session(['bookmarks' => $bookmarks]);

        return response()->json([
            'bookmarked' => $bookmarked,
            'count' => count($bookmarks),
        ]);
    }

    public function addHistory(Request $request)
    {
        if ($request->boolean('clear_all')) {
            if (auth()->check()) {
                ReadingHistory::where('user_id', auth()->id())->delete();
            }

            session()->forget('reading_history');

            return response()->json(['success' => true]);
        }

        $chapterSlug = trim((string) $request->input('chapter_slug', ''), '/');
        if ($chapterSlug === '') {
            return response()->json(['success' => false, 'message' => 'Missing chapter_slug'], 422);
        }

        $mangaSlug = trim((string) $request->input('manga_slug', ''), '/');
        $chapterTitle = $request->input('chapter_title');
        $mangaTitle = $request->input('manga_title');
        $thumb = $this->normalizeThumbUrl($request->input('thumb'));
        $hasProgress = $request->has('progress') && is_numeric($request->input('progress'));
        $progress = $hasProgress ? max(0, min(100, (int) round((float) $request->input('progress')))) : null;

        $history = session('reading_history', []);
        $existingSession = null;
        foreach ($history as $item) {
            if (is_array($item) && trim((string) ($item['chapter_slug'] ?? ''), '/') === $chapterSlug) {
                $existingSession = $item;
                break;
            }
        }

        $history = array_filter($history, fn($h) => trim((string) ($h['chapter_slug'] ?? ''), '/') !== $chapterSlug);
        array_unshift($history, [
            'chapter_slug' => $chapterSlug,
            'chapter_title' => $chapterTitle ?: ($existingSession['chapter_title'] ?? null),
            'manga_slug' => $mangaSlug ?: ($existingSession['manga_slug'] ?? ''),
            'manga_title' => $mangaTitle ?: ($existingSession['manga_title'] ?? null),
            'thumb' => $thumb ?: ($existingSession['thumb'] ?? null),
            'progress' => $progress ?? (int) ($existingSession['progress'] ?? 0),
            'read_at' => now()->toDateTimeString(),
        ]);

        session(['reading_history' => array_slice(array_values($history), 0, 50)]);

        if (auth()->check()) {
            $existing = ReadingHistory::where('user_id', auth()->id())
                ->where('chapter_slug', $chapterSlug)
                ->first();

            if ($existing) {
                $updates = [];
                if ($mangaSlug !== '') $updates['manga_slug'] = $mangaSlug;
                if ($mangaTitle) $updates['manga_title'] = $mangaTitle;
                if ($thumb) $updates['manga_thumb'] = $thumb;
                if ($chapterTitle) $updates['chapter_title'] = $chapterTitle;
                if ($progress !== null) $updates['progress'] = $progress;
                if (!empty($updates)) {
                    $existing->update($updates);
                } else {
                    $existing->touch();
                }
            } else {
                ReadingHistory::create([
                    'user_id' => auth()->id(),
                    'chapter_slug' => $chapterSlug,
                    'manga_slug' => $mangaSlug,
                    'manga_title' => $mangaTitle ?: null,
                    'manga_thumb' => $thumb ?: null,
                    'chapter_title' => $chapterTitle ?: null,
                    'progress' => $progress ?? 0,
                ]);
            }
        }

        return response()->json(['success' => true, 'progress' => $progress]);
    }

    public function markAllRead(Request $request)
    {
        $mangaSlug = trim((string) $request->input('manga_slug', ''), '/');
        $mangaTitle = $request->input('manga_title');
        $thumb = $this->normalizeThumbUrl($request->input('thumb'));
        $chapters = $request->input('chapters', []);

        if ($mangaSlug === '' || !is_array($chapters) || empty($chapters)) {
            return response()->json(['success' => false, 'message' => 'Invalid payload'], 422);
        }

        $cleanChapters = [];
        foreach ($chapters as $chapter) {
            if (!is_array($chapter)) continue;
            $slug = trim((string) ($chapter['slug'] ?? ''), '/');
            if ($slug === '') continue;
            $cleanChapters[$slug] = [
                'slug' => $slug,
                'title' => isset($chapter['title']) ? (string) $chapter['title'] : $slug,
            ];
        }

        if (empty($cleanChapters)) {
            return response()->json(['success' => false, 'message' => 'No valid chapters'], 422);
        }

        $now = now();
        $markedCount = 0;

        if (auth()->check()) {
            $userId = auth()->id();
            $existingSlugs = ReadingHistory::where('user_id', $userId)
                ->whereIn('chapter_slug', array_keys($cleanChapters))
                ->pluck('chapter_slug')
                ->map(fn ($s) => trim((string) $s, '/'))
                ->flip()
                ->all();

            $rows = [];
            $offset = 0;
            foreach ($cleanChapters as $slug => $ch) {
                if (isset($existingSlugs[$slug])) {
                    $offset++;
                    continue;
                }
                $ts = $now->copy()->subSeconds($offset++);
                $rows[] = [
                    'user_id' => $userId,
                    'manga_slug' => $mangaSlug,
                    'manga_title' => $mangaTitle ?: null,
                    'manga_thumb' => $thumb ?: null,
                    'chapter_slug' => $slug,
                    'chapter_title' => $ch['title'],
                    'progress' => 100,
                    'created_at' => $ts,
                    'updated_at' => $ts,
                ];
            }

            foreach (array_chunk($rows, 200) as $chunk) {
                ReadingHistory::insert($chunk);
            }
            $markedCount = count($rows);
        } else {
            $history = session('reading_history', []);
            $existingMap = [];
            foreach ($history as $item) {
                if (is_array($item) && !empty($item['chapter_slug'])) {
                    $existingMap[trim((string) $item['chapter_slug'], '/')] = true;
                }
            }

            foreach ($cleanChapters as $slug => $ch) {
                if (isset($existingMap[$slug])) continue;
                array_unshift($history, [
                    'chapter_slug' => $slug,
                    'chapter_title' => $ch['title'],
                    'manga_slug' => $mangaSlug,
                    'manga_title' => $mangaTitle ?: null,
                    'thumb' => $thumb ?: null,
                    'progress' => 100,
                    'read_at' => $now->toDateTimeString(),
                ]);
                $markedCount++;
            }

            session(['reading_history' => array_slice(array_values($history), 0, 200)]);
        }

        return response()->json([
            'success' => true,
            'marked' => $markedCount,
            'total' => count($cleanChapters),
        ]);
    }

    public function history()
    {
        $history = $this->historyItems();
        return view('history.index', compact('history'));
    }

    private function historyItems(): array
    {
        if (!auth()->check()) {
            return array_map(function ($item) {
                if (is_array($item)) {
                    $item['thumb'] = $this->normalizeThumbUrl($item['thumb'] ?? null);
                }
                return $item;
            }, session('reading_history', []));
        }

        return ReadingHistory::where('user_id', auth()->id())
            ->latest('updated_at')
            ->limit(50)
            ->get()
            ->map(fn (ReadingHistory $history) => [
                'chapter_slug' => $history->chapter_slug,
                'chapter_title' => $history->chapter_title,
                'manga_slug' => $history->manga_slug,
                'manga_title' => $history->manga_title,
                'thumb' => $this->normalizeThumbUrl($history->manga_thumb),
                'read_at' => $history->updated_at?->toDateTimeString() ?? now()->toDateTimeString(),
            ])
            ->all();
    }

    private function calculateUnread(?array $detail, ?string $lastReadChapterSlug): ?int
    {
        if (!$detail || empty($lastReadChapterSlug) || isset($detail['error'])) {
            return null;
        }

        $manga = $detail['manga_detail'] ?? $detail;
        $chapters = is_array($manga)
            ? ($manga['chapter_list'] ?? $manga['chapters'] ?? $manga['chapter'] ?? [])
            : [];

        if (!is_array($chapters) || empty($chapters)) {
            return null;
        }

        $lastReadSlug = trim((string) $lastReadChapterSlug, '/');
        $lastReadKey = extractChapterKey($lastReadSlug);
        $idx = null;
        $keyMatchIdx = null;

        foreach (array_values($chapters) as $i => $ch) {
            if (!is_array($ch)) {
                continue;
            }
            $chSlug = trim((string) ($ch['chapter_endpoint'] ?? $ch['endpoint'] ?? ''), '/');
            if ($chSlug !== '' && $chSlug === $lastReadSlug) {
                $idx = $i;
                break;
            }
            if ($keyMatchIdx === null && $lastReadKey !== null && $chSlug !== '' && extractChapterKey($chSlug) === $lastReadKey) {
                $keyMatchIdx = $i;
            }
        }

        $idx = $idx ?? $keyMatchIdx;
        if ($idx === null) {
            return null;
        }

        return max(0, (int) $idx);
    }

    private function latestReadingHistoryBySlugs(array $slugs): array
    {
        if (empty($slugs)) {
            return [];
        }

        if (auth()->check()) {
            $histories = ReadingHistory::where('user_id', auth()->id())
                ->whereIn('manga_slug', $slugs)
                ->orderBy('updated_at', 'desc')
                ->get();

            $bySlug = [];
            foreach ($histories as $h) {
                if (!isset($bySlug[$h->manga_slug])) {
                    $bySlug[$h->manga_slug] = [
                        'chapter_slug' => $h->chapter_slug,
                        'chapter_title' => $h->chapter_title,
                        'manga_slug' => $h->manga_slug,
                        'read_at' => $h->updated_at?->toDateTimeString(),
                    ];
                }
            }
            return $bySlug;
        }

        $history = session('reading_history', []);
        $bySlug = [];
        foreach ($history as $h) {
            if (is_array($h) && !empty($h['manga_slug']) && in_array($h['manga_slug'], $slugs)) {
                if (!isset($bySlug[$h['manga_slug']])) {
                    $bySlug[$h['manga_slug']] = $h;
                }
            }
        }

        return $bySlug;
    }

    private function bookmarkItems(): array
    {
        if (!auth()->check()) {
            return array_map(function ($item) {
                if (is_array($item)) {
                    $item['thumb'] = $this->normalizeThumbUrl($item['thumb'] ?? null);
                    $status = (string) ($item['status'] ?? 'reading');
                    $item['status'] = in_array($status, self::STATUSES, true) ? $status : 'reading';
                }
                return $item;
            }, session('bookmarks', []));
        }

        return Bookmark::where('user_id', auth()->id())
            ->latest('updated_at')
            ->get()
            ->map(fn (Bookmark $bookmark) => [
                'slug' => $bookmark->manga_slug,
                'title' => $bookmark->manga_title,
                'thumb' => $this->normalizeThumbUrl($bookmark->manga_thumb),
                'type' => $bookmark->manga_type,
                'status' => in_array($bookmark->status, self::STATUSES, true) ? $bookmark->status : 'reading',
                'bookmarked_at' => $bookmark->created_at?->toDateTimeString() ?? now()->toDateTimeString(),
            ])
            ->all();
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
