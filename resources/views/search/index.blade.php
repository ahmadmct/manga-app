@extends('layouts.app')

@section('title', $query ? "Search: {$query} — MangAlfa" : 'Search Manga — MangAlfa')

@section('content')
<div class="max-w-4xl mx-auto px-4 sm:px-6 py-6 animate-fade-in">

    <!-- Search Header -->
    <div class="mb-6">
        <h1 class="font-display font-700 text-2xl text-white mb-4" id="search-heading">
            @if($query)
                Results for <span class="text-accent-light">"{{ $query }}"</span>
            @else
                Search Manga
            @endif
        </h1>

        <!-- Search Form -->
        <form action="{{ route('search') }}" method="GET" class="relative" id="search-form">
            <input 
                type="text" 
                name="q" 
                id="search-input"
                value="{{ $query }}"
                placeholder="Search by title, author, or keyword..."
                autofocus
                autocomplete="off"
                class="w-full bg-dark-800 border border-purple-900/30 focus:border-accent rounded-2xl px-5 py-4 pl-12 pr-12 text-base text-white placeholder-slate-500 focus:outline-none focus:ring-1 focus:ring-accent transition-all"
            >
            <svg class="absolute left-4 top-1/2 -translate-y-1/2 w-5 h-5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
            </svg>
            
            <!-- Clear Button -->
            <button type="button" id="clear-search-btn" class="{{ $query ? '' : 'hidden' }} absolute right-4 top-1/2 -translate-y-1/2 text-slate-500 hover:text-white transition-colors p-1" title="Clear">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
            
            <!-- Loading Spinner -->
            <div id="search-page-spinner" class="hidden absolute right-11 top-1/2 -translate-y-1/2">
                <svg class="animate-spin w-5 h-5 text-accent-light" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                </svg>
            </div>
        </form>
    </div>

    <!-- Default State: Popular Suggestions & Genres (visible when query is empty) -->
    <div id="default-search-view" class="{{ $query ? 'hidden' : '' }}">
        <div class="mb-8">
            <p class="text-xs text-slate-500 mb-3 font-medium uppercase tracking-wider">Popular Searches</p>
            <div class="flex flex-wrap gap-2">
                @foreach(['One Piece', 'Solo Leveling', 'Jujutsu Kaisen', 'Naruto', 'Bleach', 'Demon Slayer', 'Chainsaw Man', 'Nano Machine'] as $suggestion)
                <button type="button" onclick="applySuggestion('{{ $suggestion }}')"
                        class="px-3.5 py-2 bg-dark-800 hover:bg-dark-700 border border-dark-600 hover:border-accent/40 rounded-xl text-xs text-slate-300 hover:text-accent-light transition-all flex items-center gap-1.5 cursor-pointer">
                    <svg class="w-3.5 h-3.5 text-accent-light" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/>
                    </svg>
                    {{ $suggestion }}
                </button>
                @endforeach
            </div>
        </div>

        @if(!empty($genres))
        <div class="mb-6">
            <p class="text-xs text-slate-500 mb-3 font-medium uppercase tracking-wider">Browse by Genre</p>
            <div class="flex flex-wrap gap-2">
                @foreach(array_slice($genres, 0, 24) as $genre)
                @php
                    $genreId = $genre['genre_id'] ?? $genre['name'] ?? $genre;
                    $genreName = $genre['genre_name'] ?? $genre['name'] ?? $genre;
                @endphp
                <a href="{{ route('manga.genre', $genreId) }}"
                   class="px-3 py-1.5 bg-dark-700 hover:bg-accent/20 border border-dark-500 hover:border-accent/40 rounded-full text-xs text-slate-300 hover:text-accent-light transition-all">
                    {{ $genreName }}
                </a>
                @endforeach
            </div>
        </div>
        @endif
    </div>

    <!-- Dynamic Results Container -->
    <div id="dynamic-results-view" class="{{ $query ? '' : 'hidden' }}">
        <div class="mb-3 flex items-center justify-between" id="results-count-bar">
            <p class="text-sm text-slate-400" id="results-count-text">
                @if($query && !empty($results))
                <span class="text-white font-medium">{{ count($results) }}</span> results found
                @endif
            </p>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-4" id="results-grid">
            @if($query && !empty($results))
                @foreach($results as $manga)
                @php
                    $slug = trim(($manga['endpoint'] ?? $manga['manga_endpoint'] ?? Str::slug($manga['title'] ?? 'manga')), '/');
                @endphp
                <a href="{{ route('manga.show', $slug) }}" class="manga-card group block animate-slide-up">
                    <div class="relative rounded-xl overflow-hidden bg-dark-800 aspect-[2/3] mb-2 border border-purple-900/20">
                        <img 
                            src="{{ $manga['thumb'] ?? $manga['image'] ?? '' }}" 
                            alt="{{ $manga['title'] ?? '' }}"
                            class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                            loading="lazy"
                        >
                        @if(!empty($manga['type']))
                        <div class="absolute top-2 right-2">
                            <span class="text-[10px] px-1.5 py-0.5 rounded font-semibold bg-black/70 text-slate-200 backdrop-blur-sm">{{ $manga['type'] }}</span>
                        </div>
                        @endif
                    </div>
                    <h3 class="text-xs font-medium text-slate-300 group-hover:text-white line-clamp-2 transition-colors">{{ $manga['title'] ?? 'Unknown Title' }}</h3>
                    @if(!empty($manga['chapter']) || !empty($manga['updated_on']))
                    <p class="text-[11px] text-accent-light mt-0.5 truncate">{{ $manga['chapter'] ?? $manga['updated_on'] }}</p>
                    @endif
                </a>
                @endforeach
            @endif
        </div>

        <div id="no-results-view" class="{{ ($query && empty($results)) ? '' : 'hidden' }} text-center py-16">
            <div class="w-16 h-16 bg-dark-800 rounded-2xl flex items-center justify-center mx-auto mb-4 border border-purple-900/20">
                <svg class="w-8 h-8 text-slate-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
            </div>
            <h3 class="text-lg font-semibold text-white mb-2">No results found</h3>
            <p class="text-slate-500 text-sm">Try a different keyword or check your spelling.</p>
        </div>
    </div>

</div>
@endsection

@push('scripts')
<script>
    const searchInput = document.getElementById('search-input');
    const searchHeading = document.getElementById('search-heading');
    const clearBtn = document.getElementById('clear-search-btn');
    const pageSpinner = document.getElementById('search-page-spinner');
    const defaultView = document.getElementById('default-search-view');
    const dynamicView = document.getElementById('dynamic-results-view');
    const resultsGrid = document.getElementById('results-grid');
    const noResultsView = document.getElementById('no-results-view');
    const resultsCountText = document.getElementById('results-count-text');
    let searchDebounce = null;

    function applySuggestion(keyword) {
        if (!searchInput) return;
        searchInput.value = keyword;
        triggerLiveSearch(keyword);
    }

    clearBtn?.addEventListener('click', function() {
        if (!searchInput) return;
        searchInput.value = '';
        clearBtn.classList.add('hidden');
        defaultView.classList.remove('hidden');
        dynamicView.classList.add('hidden');
        searchHeading.textContent = 'Search Manga';
        window.history.replaceState({}, '', '{{ route("search") }}');
        searchInput.focus();
    });

    searchInput?.addEventListener('input', function() {
        const query = this.value.trim();
        if (query.length > 0) {
            clearBtn.classList.remove('hidden');
        } else {
            clearBtn.classList.add('hidden');
            defaultView.classList.remove('hidden');
            dynamicView.classList.add('hidden');
            searchHeading.textContent = 'Search Manga';
            window.history.replaceState({}, '', '{{ route("search") }}');
            return;
        }

        if (query.length < 2) return;

        clearTimeout(searchDebounce);
        searchDebounce = setTimeout(() => {
            triggerLiveSearch(query);
        }, 300);
    });

    function triggerLiveSearch(query) {
        if (pageSpinner) pageSpinner.classList.remove('hidden');

        fetch(`{{ route('search', [], false) }}?q=${encodeURIComponent(query)}`, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        })
        .then(r => r.ok ? r.json() : null)
        .then(data => {
            if (pageSpinner) pageSpinner.classList.add('hidden');
            if (!data) return;

            window.history.replaceState({}, '', `{{ route('search') }}?q=${encodeURIComponent(query)}`);
            searchHeading.innerHTML = `Results for <span class="text-accent-light">"${escapeHtml(query)}"</span>`;

            defaultView.classList.add('hidden');
            dynamicView.classList.remove('hidden');

            const results = data.results || [];
            if (results.length > 0) {
                noResultsView.classList.add('hidden');
                resultsGrid.classList.remove('hidden');
                resultsCountText.innerHTML = `<span class="text-white font-medium">${results.length}</span> results found`;
                resultsGrid.innerHTML = results.map(renderMangaCard).join('');
            } else {
                resultsGrid.classList.add('hidden');
                noResultsView.classList.remove('hidden');
                resultsCountText.innerHTML = `<span class="text-white font-medium">0</span> results found`;
            }
        })
        .catch(() => {
            if (pageSpinner) pageSpinner.classList.add('hidden');
        });
    }

    function renderMangaCard(manga) {
        const rawSlug = manga.slug || manga.endpoint || manga.manga_endpoint || '';
        const slug = String(rawSlug).replace(/^\/+|\/+$/g, '');
        const url = manga.url || `/manga/${slug}`;
        const thumb = manga.thumb || manga.image || '';
        const title = manga.title || 'Unknown Title';
        const type = manga.type || '';
        const chapter = manga.chapter || manga.updated_on || '';

        return `
            <a href="${url}" class="manga-card group block animate-slide-up">
                <div class="relative rounded-xl overflow-hidden bg-dark-800 aspect-[2/3] mb-2 border border-purple-900/20">
                    ${thumb ? `<img src="${thumb}" alt="${escapeHtml(title)}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300" loading="lazy">` : ''}
                    ${type ? `<div class="absolute top-2 right-2"><span class="text-[10px] px-1.5 py-0.5 rounded font-semibold bg-black/70 text-slate-200 backdrop-blur-sm">${escapeHtml(type)}</span></div>` : ''}
                </div>
                <h3 class="text-xs font-medium text-slate-300 group-hover:text-white line-clamp-2 transition-colors">${escapeHtml(title)}</h3>
                ${chapter ? `<p class="text-[11px] text-accent-light mt-0.5 truncate">${escapeHtml(chapter)}</p>` : ''}
            </a>
        `;
    }

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }
</script>
@endpush
