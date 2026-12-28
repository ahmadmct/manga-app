@extends('layouts.app')

@section('title', ucfirst(str_replace('-', ' ', $genre)) . ' Manga — MangAlfa')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 py-6 animate-fade-in">
    <div class="flex items-center justify-between gap-3 mb-6">
        <div class="flex items-center gap-3">
            <a href="{{ route('manga.index') }}" class="text-slate-500 hover:text-white transition-colors" title="Back to all manga">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            </a>
            <div>
                <div class="flex items-center gap-2">
                    <h1 class="font-display font-700 text-2xl text-white capitalize">{{ str_replace('-', ' ', $genre) }}</h1>
                    <span class="badge-new text-white text-xs px-2 py-0.5 rounded-full bg-accent">Genre</span>
                </div>
                <p class="text-xs text-slate-400 mt-0.5">Daftar komik dengan genre {{ str_replace('-', ' ', $genre) }}</p>
            </div>
        </div>
        <form method="GET" class="flex items-center gap-2">
            <input type="hidden" name="page" value="1">
            <label for="per_page" class="text-xs text-slate-500">Per page</label>
            <select id="per_page" name="per_page" onchange="this.form.submit()"
                class="bg-dark-800 border border-dark-600 rounded-xl px-2.5 py-2 text-sm text-slate-200 focus:outline-none focus:border-accent focus:ring-1 focus:ring-accent transition-all">
                @foreach([6, 12, 24, 36, 48, 60] as $opt)
                    <option value="{{ $opt }}" {{ ($perPage ?? 24) == $opt ? 'selected' : '' }}>{{ $opt }}</option>
                @endforeach
            </select>
        </form>
    </div>

    <!-- Genre Filter Section -->
    @if(!empty($genres))
    @php
        $validGenres = array_values(array_filter($genres, fn($g) => ($g['count'] ?? 0) > 0));
        usort($validGenres, fn($a, $b) => ($b['count'] ?? 0) <=> ($a['count'] ?? 0));
    @endphp
    <div class="mb-8 bg-dark-900/60 border border-purple-900/20 rounded-2xl p-4">
        <div class="flex items-center justify-between gap-2 mb-3">
            <div class="flex items-center gap-2">
                <svg class="w-4 h-4 text-accent-light" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/>
                </svg>
                <h2 class="text-xs font-semibold text-slate-300 uppercase tracking-wider">Pilih Genre Lainnya</h2>
                <span class="text-[11px] text-slate-500">({{ count($validGenres) }} Genre Tersedia)</span>
            </div>
            
            <button type="button" id="toggle-all-genres-btn" class="text-xs text-accent-light hover:text-white font-medium flex items-center gap-1 transition-colors cursor-pointer">
                <span id="toggle-btn-text">Lihat Semua</span>
                <svg id="toggle-btn-icon" class="w-3.5 h-3.5 transition-transform duration-200" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                </svg>
            </button>
        </div>

        <!-- Genre Search Input (shown when expanded) -->
        <div id="genre-search-box" class="hidden mb-3">
            <div class="relative max-w-xs">
                <input 
                    type="text" 
                    id="genre-filter-input" 
                    placeholder="Cari nama genre..." 
                    class="w-full bg-dark-800 border border-purple-900/40 rounded-xl px-3 py-1.5 pl-8 text-xs text-white placeholder-slate-500 focus:outline-none focus:border-accent"
                >
                <svg class="absolute left-2.5 top-2 w-3.5 h-3.5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
            </div>
        </div>

        <!-- Genre Chips -->
        <div class="flex flex-wrap gap-2" id="genres-container">
            <a href="{{ route('manga.index') }}" 
               class="genre-chip px-3 py-1.5 rounded-xl text-xs font-medium border transition-all cursor-pointer bg-dark-800 text-slate-300 border-dark-600 hover:border-accent/40 hover:text-white">
                Semua Komik
            </a>

            @foreach($validGenres as $idx => $g)
            @php
                $gId = $g['genre_id'] ?? $g['endpoint'] ?? $g['name'] ?? '';
                $gName = $g['genre_name'] ?? $g['name'] ?? '';
                $count = $g['count'] ?? 0;
                $formattedCount = $count >= 1000 ? round($count / 1000, 1) . 'k' : $count;
                $isActive = (strtolower($genre) === strtolower($gId)) || (strtolower($genre) === strtolower($gName));
                $isExtra = $idx >= 18 && !$isActive;
            @endphp
            <a href="{{ route('manga.genre', $gId) }}" 
               data-genre-name="{{ strtolower($gName) }}"
               class="genre-chip px-3 py-1.5 rounded-xl text-xs font-medium border transition-all cursor-pointer {{ $isExtra ? 'extra-genre hidden' : '' }} {{ $isActive ? 'bg-accent text-white border-accent shadow-md shadow-accent/30' : 'bg-dark-800 text-slate-300 border-dark-600 hover:border-accent/40 hover:text-white' }}">
                {{ $gName }}
                @if($count > 0)
                <span class="text-[10px] {{ $isActive ? 'text-white/80' : 'text-slate-500' }} ml-0.5">({{ $formattedCount }})</span>
                @endif
            </a>
            @endforeach
        </div>
    </div>
    @endif

    @if(!empty($manga))
    <div class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-5 lg:grid-cols-6 gap-3 md:gap-4 mb-8">
        @foreach($manga as $item)
        @php $slug = trim(($item['endpoint'] ?? $item['manga_endpoint'] ?? Str::slug($item['title'] ?? 'manga')), '/'); @endphp
        <a href="{{ route('manga.show', $slug) }}" class="manga-card group block">
            <div class="relative rounded-xl overflow-hidden bg-dark-800 aspect-[2/3] mb-2 border border-purple-900/20">
                <img src="{{ $item['thumb'] ?? $item['image'] ?? '' }}" alt="{{ $item['title'] ?? '' }}"
                    class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300" loading="lazy"
                    onerror="this.src='data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 150%22><rect fill=%22%231a1a2e%22 width=%22100%22 height=%22150%22/></svg>'">
                @if(!empty($item['type']))
                <div class="absolute top-1.5 right-1.5">
                    <span class="text-[10px] px-1.5 py-0.5 bg-black/70 rounded text-slate-200 backdrop-blur-sm">{{ $item['type'] }}</span>
                </div>
                @endif
                @if(!empty($item['chapter']))
                <div class="absolute bottom-0 left-0 right-0 bg-gradient-to-t from-black/90 to-transparent px-1.5 pb-1 pt-4">
                    <p class="text-[10px] text-accent-light truncate">{{ $item['chapter'] }}</p>
                </div>
                @endif
            </div>
            <h3 class="text-xs font-medium text-slate-300 group-hover:text-white line-clamp-2 transition-colors">{{ $item['title'] ?? 'Unknown' }}</h3>
        </a>
        @endforeach
    </div>

    <div class="flex items-center justify-center gap-2">
        @if($page > 1)
        <a href="{{ route('manga.genre', [$genre, 'page' => $page - 1, 'per_page' => ($perPage ?? 24)]) }}" class="px-4 py-2 bg-dark-800 hover:bg-dark-700 border border-dark-600 rounded-xl text-sm text-slate-300 hover:text-white transition-all flex items-center gap-2">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            Previous
        </a>
        @endif
        <span class="px-4 py-2 bg-accent/20 border border-accent/30 rounded-xl text-sm text-accent-light">{{ $page }}</span>
        <a href="{{ route('manga.genre', [$genre, 'page' => $page + 1, 'per_page' => ($perPage ?? 24)]) }}" class="px-4 py-2 bg-dark-800 hover:bg-dark-700 border border-dark-600 rounded-xl text-sm text-slate-300 hover:text-white transition-all flex items-center gap-2">
            Next
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
        </a>
    </div>
    @else
    <div class="text-center py-20">
        <p class="text-slate-500 text-sm">No manga found for this genre.</p>
        <a href="{{ route('manga.index') }}" class="mt-4 inline-flex text-accent-light text-sm hover:text-accent">← Browse all manga</a>
    </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
    const toggleGenresBtn = document.getElementById('toggle-all-genres-btn');
    const toggleBtnText = document.getElementById('toggle-btn-text');
    const toggleBtnIcon = document.getElementById('toggle-btn-icon');
    const genreSearchBox = document.getElementById('genre-search-box');
    const genreFilterInput = document.getElementById('genre-filter-input');
    let genresExpanded = false;

    toggleGenresBtn?.addEventListener('click', function () {
        genresExpanded = !genresExpanded;
        const extraGenres = document.querySelectorAll('.extra-genre');

        if (genresExpanded) {
            extraGenres.forEach(el => el.classList.remove('hidden'));
            genreSearchBox.classList.remove('hidden');
            toggleBtnText.textContent = 'Ciutkan';
            toggleBtnIcon.classList.add('rotate-180');
            genreFilterInput?.focus();
        } else {
            extraGenres.forEach(el => el.classList.add('hidden'));
            genreSearchBox.classList.add('hidden');
            toggleBtnText.textContent = 'Lihat Semua';
            toggleBtnIcon.classList.remove('rotate-180');
            if (genreFilterInput) genreFilterInput.value = '';
            document.querySelectorAll('.genre-chip').forEach(el => el.classList.remove('hidden'));
        }
    });

    genreFilterInput?.addEventListener('input', function () {
        const val = this.value.trim().toLowerCase();
        document.querySelectorAll('.genre-chip[data-genre-name]').forEach(chip => {
            const name = chip.getAttribute('data-genre-name') || '';
            if (!val || name.includes(val)) {
                chip.classList.remove('hidden');
            } else {
                chip.classList.add('hidden');
            }
        });
    });
</script>
@endpush
