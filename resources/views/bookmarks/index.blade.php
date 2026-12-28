@extends('layouts.app')

@section('title', 'My Bookmarks — MangAlfa')

@section('content')
<div class="max-w-4xl mx-auto px-4 sm:px-6 py-6 animate-fade-in">

    <div class="flex items-center justify-between mb-6">
        <h1 class="font-display font-700 text-2xl text-white flex items-center gap-2">
            <svg class="w-6 h-6 text-accent-light" fill="currentColor" viewBox="0 0 24 24">
                <path d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z"/>
            </svg>
            My Bookmarks
        </h1>
        @if(!empty($bookmarks))
        <button onclick="clearBookmarks()" class="text-xs text-slate-500 hover:text-red-400 transition-colors px-3 py-1.5 border border-dark-600 hover:border-red-900/50 rounded-xl">
            Clear All
        </button>
        @endif
    </div>

    @if(!empty($bookmarks))
    @php
        $statusMeta = [
            'reading' => ['label' => 'Reading', 'badge' => 'bg-emerald-500/80 text-white'],
            'plan_to_read' => ['label' => 'Plan to Read', 'badge' => 'bg-sky-500/80 text-white'],
            'completed' => ['label' => 'Completed', 'badge' => 'bg-purple-500/80 text-white'],
        ];
    @endphp
    <!-- Filter & Sort Toolbar -->
    <div class="bg-dark-800/50 border border-dark-600 rounded-2xl p-3.5 mb-5 space-y-3">
        <div class="flex flex-wrap items-center gap-1.5 text-xs" id="bookmark-filter-pills">
            <button type="button" data-filter="all" onclick="setBookmarkFilter('all')" class="bm-filter-btn px-3 py-1.5 rounded-xl bg-accent/20 border border-accent/40 text-accent-light font-medium transition-colors">
                Semua (<span id="count-all">{{ count($bookmarks) }}</span>)
            </button>
            <button type="button" data-filter="unread" onclick="setBookmarkFilter('unread')" class="bm-filter-btn px-3 py-1.5 rounded-xl bg-dark-700 border border-dark-600 text-slate-400 hover:text-white font-medium transition-colors">
                Ada Update (<span id="count-unread">0</span>)
            </button>
            <button type="button" data-filter="reading" onclick="setBookmarkFilter('reading')" class="bm-filter-btn px-3 py-1.5 rounded-xl bg-dark-700 border border-dark-600 text-slate-400 hover:text-white font-medium transition-colors">
                Reading (<span id="count-reading">0</span>)
            </button>
            <button type="button" data-filter="plan_to_read" onclick="setBookmarkFilter('plan_to_read')" class="bm-filter-btn px-3 py-1.5 rounded-xl bg-dark-700 border border-dark-600 text-slate-400 hover:text-white font-medium transition-colors">
                Plan to Read (<span id="count-plan_to_read">0</span>)
            </button>
            <button type="button" data-filter="completed" onclick="setBookmarkFilter('completed')" class="bm-filter-btn px-3 py-1.5 rounded-xl bg-dark-700 border border-dark-600 text-slate-400 hover:text-white font-medium transition-colors">
                Completed (<span id="count-completed">0</span>)
            </button>
        </div>

        <div class="flex flex-col sm:flex-row gap-2">
            <div class="relative flex-1">
                <svg class="w-4 h-4 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z"/>
                </svg>
                <input
                    type="text"
                    id="bookmark-search"
                    placeholder="Cari bookmark..."
                    class="w-full bg-dark-900/70 border border-dark-600 focus:border-accent/60 focus:outline-none rounded-xl pl-9 pr-3 py-1.5 text-xs text-white placeholder-slate-500 transition-colors"
                >
            </div>
            <select
                id="bookmark-sort"
                onchange="applyBookmarkFilters()"
                class="bg-dark-900/70 border border-dark-600 focus:border-accent/60 focus:outline-none rounded-xl px-3 py-1.5 text-xs text-slate-200 transition-colors"
            >
                <option value="bookmarked">Urutkan: Terbaru di-bookmark</option>
                <option value="last_read">Urutkan: Terakhir dibaca</option>
                <option value="unread">Urutkan: Update terbanyak</option>
                <option value="title">Urutkan: Judul (A–Z)</option>
            </select>
        </div>
    </div>

    <div class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-5 lg:grid-cols-6 gap-3 md:gap-4" id="bookmarks-grid">
        @foreach($bookmarks as $bookmark)
        @php
            $bmStatus = $bookmark['status'] ?? 'reading';
            $bmMeta = $statusMeta[$bmStatus] ?? $statusMeta['reading'];
            $bmUnread = (int) ($bookmark['unread_count'] ?? 0);
            $bmBookmarkedTs = !empty($bookmark['bookmarked_at']) ? \Carbon\Carbon::parse($bookmark['bookmarked_at'])->timestamp : 0;
            $bmLastReadTs = !empty($bookmark['last_read_at']) ? \Carbon\Carbon::parse($bookmark['last_read_at'])->timestamp : 0;
        @endphp
        <div class="manga-card group relative flex flex-col"
             id="bookmark-{{ $bookmark['slug'] }}"
             data-slug="{{ $bookmark['slug'] }}"
             data-title="{{ strtolower($bookmark['title'] ?? '') }}"
             data-status="{{ $bmStatus }}"
             data-unread="{{ $bmUnread }}"
             data-bookmarked-ts="{{ $bmBookmarkedTs }}"
             data-last-read-ts="{{ $bmLastReadTs }}">
            <a href="{{ route('manga.show', $bookmark['slug']) }}" class="block">
                <div class="relative rounded-xl overflow-hidden bg-dark-800 aspect-[2/3] mb-2">
                    <img
                        src="{{ $bookmark['thumb'] ?? '' }}"
                        alt="{{ $bookmark['title'] ?? '' }}"
                        class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                        loading="lazy"
                        decoding="async"
                        referrerpolicy="no-referrer"
                        onerror="this.src='data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 150%22><rect fill=%22%231a1a2e%22 width=%22100%22 height=%22150%22/></svg>'"
                    >
                    <div class="unread-badge-container absolute bottom-1.5 left-1.5 {{ $bmUnread > 0 ? '' : 'hidden' }}">
                        <span class="text-[10px] px-2 py-1 bg-accent/90 text-white rounded-lg backdrop-blur-sm shadow-lg shadow-accent/20"
                              title="Unread chapters: {{ $bmUnread }}">
                            +{{ $bmUnread }}
                        </span>
                    </div>
                    <div class="status-badge-container absolute bottom-1.5 right-1.5">
                        <span class="status-badge text-[9px] px-1.5 py-0.5 rounded font-medium backdrop-blur-sm {{ $bmMeta['badge'] }}">
                            {{ $bmStatus === 'plan_to_read' ? 'Plan' : ($bmStatus === 'completed' ? 'Done' : 'Reading') }}
                        </span>
                    </div>
                    @if(!empty($bookmark['type']))
                    <div class="absolute top-1.5 right-1.5">
                        <span class="text-[10px] px-1.5 py-0.5 bg-black/60 rounded text-slate-300 backdrop-blur-sm">{{ $bookmark['type'] }}</span>
                    </div>
                    @endif
                </div>
            </a>
            <!-- Remove bookmark button -->
            <button
                onclick="removeBookmark('{{ $bookmark['slug'] }}', '{{ addslashes($bookmark['title'] ?? '') }}', '{{ addslashes($bookmark['thumb'] ?? '') }}', '{{ $bookmark['type'] ?? 'Manga' }}')"
                class="absolute top-1.5 left-1.5 w-6 h-6 bg-black/70 hover:bg-red-900/80 rounded-lg flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity"
                title="Remove bookmark"
            >
                <svg class="w-3 h-3 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
            <a href="{{ route('manga.show', $bookmark['slug']) }}" class="flex-1">
                <h3 class="text-xs font-medium text-slate-300 group-hover:text-white line-clamp-2 transition-colors">{{ $bookmark['title'] ?? 'Unknown' }}</h3>
            </a>
            <select
                onchange="updateBookmarkStatus('{{ $bookmark['slug'] }}', this)"
                class="mt-1.5 w-full bg-dark-800/90 border border-dark-600 hover:border-accent/40 focus:border-accent/60 focus:outline-none rounded-lg px-1.5 py-1 text-[10px] text-slate-300 transition-colors cursor-pointer"
                aria-label="Status baca"
            >
                <option value="reading" {{ $bmStatus === 'reading' ? 'selected' : '' }}>Reading</option>
                <option value="plan_to_read" {{ $bmStatus === 'plan_to_read' ? 'selected' : '' }}>Plan to Read</option>
                <option value="completed" {{ $bmStatus === 'completed' ? 'selected' : '' }}>Completed</option>
            </select>
            @if(!empty($bookmark['bookmarked_at']))
            <p class="text-[10px] text-slate-600 mt-0.5">{{ \Carbon\Carbon::parse($bookmark['bookmarked_at'])->diffForHumans() }}</p>
            @endif
        </div>
        @endforeach
    </div>
    <div id="bookmarks-empty-filter" class="hidden py-16 text-center text-sm text-slate-500">
        Tidak ada bookmark yang sesuai filter.
    </div>
    @else
    <div class="flex flex-col items-center justify-center py-24 text-center">
        <div class="w-20 h-20 bg-dark-800 rounded-2xl flex items-center justify-center mb-5 border border-dark-600">
            <svg class="w-10 h-10 text-slate-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z"/>
            </svg>
        </div>
        <h2 class="text-lg font-semibold text-white mb-2">No bookmarks yet</h2>
        <p class="text-slate-500 text-sm mb-6 max-w-xs">Start bookmarking your favourite manga and they'll appear here for quick access.</p>
        <a href="{{ route('manga.index') }}" class="inline-flex items-center gap-2 bg-accent hover:bg-accent-dark text-white px-5 py-2.5 rounded-xl text-sm font-medium transition-all hover:shadow-lg hover:shadow-accent/30">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
            Browse Manga
        </a>
    </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
let activeBookmarkFilter = 'all';

const statusBadgeMap = {
    reading: { text: 'Reading', cls: 'status-badge text-[9px] px-1.5 py-0.5 rounded font-medium backdrop-blur-sm bg-emerald-500/80 text-white' },
    plan_to_read: { text: 'Plan', cls: 'status-badge text-[9px] px-1.5 py-0.5 rounded font-medium backdrop-blur-sm bg-sky-500/80 text-white' },
    completed: { text: 'Done', cls: 'status-badge text-[9px] px-1.5 py-0.5 rounded font-medium backdrop-blur-sm bg-purple-500/80 text-white' },
};

function setBookmarkFilter(filter) {
    activeBookmarkFilter = filter;
    const activeCls = 'bm-filter-btn px-3 py-1.5 rounded-xl bg-accent/20 border border-accent/40 text-accent-light font-medium transition-colors';
    const inactiveCls = 'bm-filter-btn px-3 py-1.5 rounded-xl bg-dark-700 border border-dark-600 text-slate-400 hover:text-white font-medium transition-colors';
    document.querySelectorAll('.bm-filter-btn').forEach(btn => {
        btn.className = btn.dataset.filter === filter ? activeCls : inactiveCls;
    });
    applyBookmarkFilters();
}

function updateBookmarkCounts() {
    const cards = Array.from(document.querySelectorAll('#bookmarks-grid .manga-card'));
    const counts = { all: cards.length, unread: 0, reading: 0, plan_to_read: 0, completed: 0 };

    cards.forEach(card => {
        const status = card.dataset.status || 'reading';
        const unread = parseInt(card.dataset.unread || '0', 10);
        if (unread > 0) counts.unread++;
        if (Object.prototype.hasOwnProperty.call(counts, status)) counts[status]++;
    });

    Object.keys(counts).forEach(key => {
        const el = document.getElementById('count-' + key);
        if (el) el.textContent = String(counts[key]);
    });
}

function applyBookmarkFilters() {
    const grid = document.getElementById('bookmarks-grid');
    if (!grid) return;

    const searchInput = document.getElementById('bookmark-search');
    const sortSelect = document.getElementById('bookmark-sort');
    const emptyEl = document.getElementById('bookmarks-empty-filter');
    const query = (searchInput?.value || '').trim().toLowerCase();
    const sortBy = sortSelect?.value || 'bookmarked';

    const cards = Array.from(grid.querySelectorAll('.manga-card'));

    // Sort cards
    cards.sort((a, b) => {
        if (sortBy === 'last_read') {
            return parseInt(b.dataset.lastReadTs || '0', 10) - parseInt(a.dataset.lastReadTs || '0', 10);
        }
        if (sortBy === 'unread') {
            const diff = parseInt(b.dataset.unread || '0', 10) - parseInt(a.dataset.unread || '0', 10);
            if (diff !== 0) return diff;
        }
        if (sortBy === 'title') {
            return (a.dataset.title || '').localeCompare(b.dataset.title || '');
        }
        return parseInt(b.dataset.bookmarkedTs || '0', 10) - parseInt(a.dataset.bookmarkedTs || '0', 10);
    });
    cards.forEach(card => grid.appendChild(card));

    // Filter cards
    let visibleCount = 0;
    cards.forEach(card => {
        const status = card.dataset.status || 'reading';
        const unread = parseInt(card.dataset.unread || '0', 10);
        const title = card.dataset.title || '';

        const matchesFilter = activeBookmarkFilter === 'all'
            || (activeBookmarkFilter === 'unread' && unread > 0)
            || status === activeBookmarkFilter;
        const matchesQuery = query === '' || title.includes(query);
        const show = matchesFilter && matchesQuery;

        card.classList.toggle('hidden', !show);
        if (show) visibleCount++;
    });

    updateBookmarkCounts();
    if (emptyEl) emptyEl.classList.toggle('hidden', visibleCount > 0);
}

async function updateBookmarkStatus(slug, selectEl) {
    const newStatus = selectEl.value;
    const card = document.getElementById('bookmark-' + slug);
    const prevStatus = card ? card.dataset.status : 'reading';

    selectEl.disabled = true;
    try {
        const res = await fetch('{{ route("bookmarks.status", [], false) }}', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
            },
            body: JSON.stringify({ slug, status: newStatus })
        });
        if (!res.ok) throw new Error('Failed to update status');

        if (card) {
            card.dataset.status = newStatus;
            const badge = card.querySelector('.status-badge');
            const meta = statusBadgeMap[newStatus] || statusBadgeMap.reading;
            if (badge) {
                badge.textContent = meta.text;
                badge.className = meta.cls;
            }
        }
        applyBookmarkFilters();
    } catch (err) {
        selectEl.value = prevStatus;
        alert('Gagal menyimpan status bookmark.');
    } finally {
        selectEl.disabled = false;
    }
}

function removeBookmark(slug, title, thumb, type) {
    fetch('{{ route("bookmarks.toggle", [], false) }}', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
        },
        body: JSON.stringify({ slug, title, thumb, type })
    })
    .then(r => r.json())
    .then(data => {
        if (!data.bookmarked) {
            const el = document.getElementById('bookmark-' + slug);
            if (el) {
                el.style.transition = 'all 0.3s ease';
                el.style.opacity = '0';
                el.style.transform = 'scale(0.8)';
                setTimeout(() => {
                    el.remove();
                    applyBookmarkFilters();
                }, 300);
            }
        }
    });
}

function clearBookmarks() {
    if (!confirm('Clear all bookmarks?')) return;
    fetch('{{ route("bookmarks.toggle", [], false) }}', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
        },
        body: JSON.stringify({ clear_all: true })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success || data.count === 0) {
            location.reload();
        }
    });
}

async function loadUnreadCounts() {
    const cards = Array.from(document.querySelectorAll('.manga-card[data-slug]'));
    const pendingSlugs = [];

    cards.forEach(card => {
        const badge = card.querySelector('.unread-badge-container');
        if (badge && badge.classList.contains('hidden')) {
            const slug = card.getAttribute('data-slug');
            if (slug) pendingSlugs.push(slug);
        }
    });

    if (pendingSlugs.length === 0) return;

    // Process batches sequentially so the single-threaded dev server isn't flooded
    const chunkSize = 8;
    for (let i = 0; i < pendingSlugs.length; i += chunkSize) {
        const chunk = pendingSlugs.slice(i, i + chunkSize);
        try {
            const res = await fetch('{{ route("bookmarks.unread_counts", [], false) }}?slugs=' + encodeURIComponent(chunk.join(',')), {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                }
            });
            if (!res.ok) continue;
            const data = await res.json();
            if (data && data.unread) {
                Object.keys(data.unread).forEach(slug => {
                    const count = data.unread[slug];
                    if (count > 0) {
                        const card = document.getElementById('bookmark-' + slug);
                        if (card) {
                            card.dataset.unread = String(count);
                            const badge = card.querySelector('.unread-badge-container');
                            if (badge) {
                                badge.innerHTML = `
                                    <span class="text-[10px] px-2 py-1 bg-accent/90 text-white rounded-lg backdrop-blur-sm shadow-lg shadow-accent/20 transition-all duration-300"
                                          title="Unread chapters: ${count}">
                                        +${count}
                                    </span>
                                `;
                                badge.classList.remove('hidden');
                            }
                        }
                    }
                });
                applyBookmarkFilters();
            }
        } catch (err) {
            console.debug('Failed to load unread count batch:', err);
        }
    }
}

function scheduleUnreadCounts() {
    if ('requestIdleCallback' in window) {
        requestIdleCallback(() => loadUnreadCounts(), { timeout: 1500 });
    } else {
        setTimeout(loadUnreadCounts, 300);
    }
}

const bookmarkSearchInput = document.getElementById('bookmark-search');
if (bookmarkSearchInput) {
    bookmarkSearchInput.addEventListener('input', applyBookmarkFilters);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        updateBookmarkCounts();
        scheduleUnreadCounts();
    });
} else {
    updateBookmarkCounts();
    scheduleUnreadCounts();
}
</script>
@endpush
