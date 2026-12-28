@extends('layouts.app')

@section('title', ($chapterTitle ?: $chapterSlug) . ' — MangAlfa Reader')

@push('head')
<style>
    :root {
        --reader-max-width: 800px;
        --reader-gap: 0px;
    }
    body { overflow-x: hidden; }
    #pages-container {
        display: flex;
        flex-direction: column;
        gap: var(--reader-gap);
    }
    .reader-image { 
        display: block; 
        width: 100%; 
        max-width: var(--reader-max-width);
        margin: 0 auto;
        user-select: none;
        -webkit-user-drag: none;
        pointer-events: none;
    }
    #reader-dimmer {
        position: fixed;
        inset: 0;
        background: #000;
        opacity: 0;
        pointer-events: none;
        z-index: 35;
        transition: opacity 0.2s ease;
    }

    /* Controls hidden state */
    .reader-controls,
    .reader-top-bar {
        transition: opacity 0.4s ease, transform 0.4s ease;
    }
    .reader-top-bar.hidden-bar {
        opacity: 0;
        pointer-events: none;
        transform: translateY(-100%);
    }
    .reader-controls.hidden-bar {
        opacity: 0;
        pointer-events: none;
        transform: translateY(100%);
    }
    
    .progress-bar { 
        position: fixed; 
        top: 0; left: 0; 
        height: 3px; 
        background: linear-gradient(90deg, #7c3aed, #4a9eff);
        transition: width 0.1s ease;
        z-index: 100;
        box-shadow: 0 0 8px rgba(124, 58, 237, 0.8);
    }

    .img-skeleton {
        background: linear-gradient(90deg, #1a1a2e 25%, #22223b 50%, #1a1a2e 75%);
        background-size: 1000px 100%;
        animation: shimmer 1.5s linear infinite;
        min-height: 400px;
        display: block;
        width: 100%;
        max-width: var(--reader-max-width);
        margin: 0 auto;
    }

    .lazy-img { opacity: 0; transition: opacity 0.3s ease; }
    .lazy-img.loaded { opacity: 1; }

    .reader-container { touch-action: manipulation; -webkit-tap-highlight-color: transparent; }
    .reader-controls { padding-bottom: calc(0.75rem + env(safe-area-inset-bottom)); }

    /* Bottom-sheet chapter modal */
    .bottom-sheet-backdrop {
        opacity: 0;
        transition: opacity 0.25s ease;
    }
    .bottom-sheet-panel {
        transform: translateY(100%);
        transition: transform 0.32s cubic-bezier(0.22, 1, 0.36, 1);
        padding-bottom: env(safe-area-inset-bottom);
        will-change: transform;
    }
    .bottom-sheet.is-open .bottom-sheet-backdrop {
        opacity: 1;
    }
    .bottom-sheet.is-open .bottom-sheet-panel {
        transform: translateY(0);
    }
    .bottom-sheet:not(.is-open) {
        pointer-events: none;
    }
    @media (prefers-reduced-motion: reduce) {
        .bottom-sheet-backdrop,
        .bottom-sheet-panel {
            transition: none;
        }
    }

    @media (max-width: 768px) {
        .reader-image { max-width: 100%; }
    }
</style>
@endpush

@section('content')

<!-- Reading Progress Bar -->
<div class="progress-bar" id="progress-bar" style="width: 0%"></div>

<!-- Night Reading Dimmer Overlay -->
<div id="reader-dimmer" aria-hidden="true"></div>

<!-- Top Bar -->
<div class="reader-top-bar glass fixed top-0 left-0 right-0 z-40 border-b border-purple-900/20 px-4 py-3" id="reader-top-bar" style="margin-top: 56px;">
    <div class="max-w-3xl mx-auto flex items-center justify-between gap-2">
        <a href="{{ route('manga.show', $mangaSlug) }}" class="flex items-center gap-1.5 text-slate-300 hover:text-white transition-colors min-w-0">
            <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            <span class="text-sm truncate max-w-28 sm:max-w-40">{{ $mangaSlug }}</span>
        </a>
        <div class="text-center min-w-0 flex-1">
            @if(!empty($chapterList))
            <button type="button" onclick="openChapterDrawer()" class="inline-flex items-center gap-1 text-xs font-medium text-white hover:text-accent-light transition-colors max-w-full">
                <span class="truncate max-w-36 sm:max-w-52">{{ $chapterTitle ?: $chapterSlug }}</span>
                <svg class="w-3.5 h-3.5 flex-shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
            </button>
            @else
            <p class="text-xs font-medium text-white truncate max-w-48 mx-auto">{{ $chapterTitle ?: $chapterSlug }}</p>
            @endif
            <p class="text-xs text-slate-500" id="page-indicator">Page <span id="current-page">0</span> / {{ count($images) }}</p>
        </div>
        <div class="flex items-center gap-2 flex-shrink-0">
            <button type="button" onclick="toggleSettingsPanel()" id="settings-toggle-btn" class="text-slate-400 hover:text-white p-1 transition-colors" title="Pengaturan reader" aria-label="Pengaturan reader">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>
            </button>
            <button type="button" onclick="toggleFullscreen()" class="text-slate-400 hover:text-white p-1 transition-colors" title="Fullscreen" aria-label="Fullscreen">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"/>
                </svg>
            </button>
        </div>
    </div>
</div>

<!-- Quick Chapter Bottom Sheet Modal -->
@if(!empty($chapterList))
<div id="chapter-drawer" class="bottom-sheet fixed inset-0 z-50 hidden" role="dialog" aria-modal="true" aria-labelledby="chapter-drawer-title" onclick="closeChapterDrawer()">
    <div class="bottom-sheet-backdrop absolute inset-0 bg-black/70 backdrop-blur-sm"></div>
    <div class="relative z-10 flex items-end justify-center h-full">
        <div id="chapter-drawer-panel" class="bottom-sheet-panel w-full max-w-3xl bg-dark-900 border-t border-x border-purple-900/30 rounded-t-3xl shadow-2xl overflow-hidden flex flex-col max-h-[75vh]" onclick="event.stopPropagation()">
            <!-- Drag handle -->
            <div id="chapter-drawer-handle" class="flex justify-center pt-2.5 pb-1 cursor-grab active:cursor-grabbing touch-none select-none" aria-hidden="true">
                <span class="w-10 h-1 rounded-full bg-dark-500"></span>
            </div>
            <div class="flex items-center justify-between px-4 py-3 border-b border-dark-600">
                <div>
                    <h3 id="chapter-drawer-title" class="text-sm font-semibold text-white">Pilih Chapter ({{ count($chapterList) }})</h3>
                    <a href="{{ route('manga.show', $mangaSlug) }}" class="text-[11px] text-accent-light hover:text-accent">← Halaman detail manga</a>
                </div>
                <button type="button" onclick="closeChapterDrawer()" class="p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-dark-700 transition-colors" aria-label="Tutup">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="p-3 border-b border-dark-600/80">
                <div class="relative">
                    <input
                        type="text"
                        id="drawer-chapter-search"
                        placeholder="Cari / lompat chapter (tekan Enter)..."
                        class="w-full bg-dark-800 border border-dark-600 focus:border-accent/60 focus:outline-none rounded-xl pl-3 pr-8 py-2 text-xs text-white placeholder-slate-500"
                        autocomplete="off"
                    >
                    <button
                        type="button"
                        id="drawer-chapter-search-clear"
                        onclick="clearDrawerChapterSearch()"
                        class="hidden absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-500 hover:text-white"
                        aria-label="Hapus pencarian"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
            </div>
            <div class="overflow-y-auto divide-y divide-dark-700/70 flex-1 overscroll-contain" id="drawer-chapter-list">
                @foreach($chapterList as $item)
                @php $isCurrent = $item['slug'] === $chapterSlug; @endphp
                <a href="{{ route('chapter.show', $item['slug']) }}"
                   data-number="{{ $item['number'] ?? '' }}"
                   data-search="{{ strtolower($item['title'] . ' ' . $item['slug'] . ' ' . ($item['number'] ?? '')) }}"
                   data-current="{{ $isCurrent ? '1' : '0' }}"
                   class="drawer-chapter-item flex items-center justify-between px-4 py-3 text-xs transition-colors {{ $isCurrent ? 'bg-accent/20 text-accent-light font-semibold' : 'text-slate-300 hover:bg-dark-800 hover:text-white' }}">
                    <span class="truncate pr-2">{{ $item['title'] }}</span>
                    @if($isCurrent)
                    <span class="text-[10px] px-2 py-0.5 rounded-full bg-accent/30 text-accent-light flex-shrink-0">Aktif</span>
                    @endif
                </a>
                @endforeach
            </div>
            <div id="drawer-chapter-empty" class="hidden py-8 text-center text-xs text-slate-500">
                Tidak ada chapter yang cocok.
            </div>
        </div>
    </div>
</div>
@endif

<!-- Reader Settings Bottom Sheet Modal -->
<div id="reader-settings-panel" class="bottom-sheet fixed inset-0 z-50 hidden" role="dialog" aria-modal="true" aria-labelledby="reader-settings-title" onclick="closeSettingsPanel()">
    <div class="bottom-sheet-backdrop absolute inset-0 bg-black/60 backdrop-blur-sm"></div>
    <div class="relative z-10 flex items-end justify-center h-full">
        <div id="reader-settings-panel-box" class="bottom-sheet-panel w-full max-w-3xl bg-dark-900 border-t border-x border-purple-900/30 rounded-t-3xl shadow-2xl overflow-hidden flex flex-col max-h-[80vh]" onclick="event.stopPropagation()">
            <!-- Drag handle -->
            <div id="reader-settings-handle" class="flex justify-center pt-2.5 pb-1 cursor-grab active:cursor-grabbing touch-none select-none" aria-hidden="true">
                <span class="w-10 h-1 rounded-full bg-dark-500"></span>
            </div>
            <div class="px-5 pt-2.5 pb-5 space-y-5 overflow-y-auto overscroll-contain">
                <div class="flex items-center justify-between">
                    <h3 id="reader-settings-title" class="text-sm font-semibold text-white">Pengaturan Reader</h3>
                    <button type="button" onclick="closeSettingsPanel()" class="p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-dark-700 transition-colors" aria-label="Tutup">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <!-- Width -->
                <div>
                    <p class="text-xs text-slate-400 mb-2">Lebar Gambar</p>
                    <div class="grid grid-cols-4 gap-1.5 text-xs">
                        <button type="button" data-width="640px" onclick="setReaderWidth('640px')" class="setting-width-btn py-2 rounded-xl border border-dark-600 bg-dark-800 text-slate-300 transition-colors">Kecil</button>
                        <button type="button" data-width="800px" onclick="setReaderWidth('800px')" class="setting-width-btn py-2 rounded-xl border border-dark-600 bg-dark-800 text-slate-300 transition-colors">Normal</button>
                        <button type="button" data-width="1000px" onclick="setReaderWidth('1000px')" class="setting-width-btn py-2 rounded-xl border border-dark-600 bg-dark-800 text-slate-300 transition-colors">Lebar</button>
                        <button type="button" data-width="100%" onclick="setReaderWidth('100%')" class="setting-width-btn py-2 rounded-xl border border-dark-600 bg-dark-800 text-slate-300 transition-colors">Penuh</button>
                    </div>
                </div>

                <!-- Gap -->
                <div>
                    <p class="text-xs text-slate-400 mb-2">Jarak Antar Panel</p>
                    <div class="grid grid-cols-3 gap-1.5 text-xs">
                        <button type="button" data-gap="0px" onclick="setReaderGap('0px')" class="setting-gap-btn py-2 rounded-xl border border-dark-600 bg-dark-800 text-slate-300 transition-colors">Rapat</button>
                        <button type="button" data-gap="12px" onclick="setReaderGap('12px')" class="setting-gap-btn py-2 rounded-xl border border-dark-600 bg-dark-800 text-slate-300 transition-colors">Sedang</button>
                        <button type="button" data-gap="24px" onclick="setReaderGap('24px')" class="setting-gap-btn py-2 rounded-xl border border-dark-600 bg-dark-800 text-slate-300 transition-colors">Lebar</button>
                    </div>
                </div>

                <!-- Brightness / Dimmer -->
                <div>
                    <div class="flex items-center justify-between text-xs mb-2">
                        <span class="text-slate-400">Kecerahan Baca Malam</span>
                        <span class="text-accent-light font-medium" id="brightness-label">100%</span>
                    </div>
                    <input type="range" id="brightness-slider" min="40" max="100" step="5" value="100" oninput="setReaderBrightness(this.value)" class="w-full accent-purple-500 cursor-pointer">
                </div>

                <!-- Auto-scroll -->
                <div class="pt-3 border-t border-dark-700 space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs text-slate-400">Auto-Scroll</span>
                        <button type="button" id="autoscroll-toggle-btn" onclick="toggleAutoScroll()" class="px-3 py-1.5 rounded-xl text-xs font-medium bg-dark-800 border border-dark-600 text-slate-300 hover:text-white transition-colors">
                            Mulai
                        </button>
                    </div>
                    <div>
                        <div class="flex items-center justify-between text-xs mb-1.5">
                            <span class="text-slate-500">Kecepatan</span>
                            <span class="text-slate-300" id="autoscroll-speed-label">3</span>
                        </div>
                        <input type="range" id="autoscroll-speed-slider" min="1" max="10" step="1" value="3" oninput="setAutoScrollSpeed(this.value)" class="w-full accent-purple-500 cursor-pointer">
                    </div>
                </div>

                <div class="pt-2 flex justify-end">
                    <button type="button" onclick="resetReaderSettings()" class="text-xs text-slate-500 hover:text-white transition-colors">
                        Reset default
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Floating Auto-Scroll Pill -->
<div id="autoscroll-pill" class="fixed right-4 bottom-24 z-40 hidden">
    <button type="button" onclick="stopAutoScroll()" class="glass border border-accent/50 rounded-full px-3.5 py-2 text-xs font-medium text-white shadow-xl flex items-center gap-2 hover:bg-accent/20 transition-colors">
        <span class="w-2 h-2 rounded-full bg-accent-light animate-pulse"></span>
        Auto-scroll · Berhenti
    </button>
</div>

<!-- Reader Container -->
<div class="reader-container min-h-screen pt-28 pb-[calc(7rem+env(safe-area-inset-bottom))] bg-dark-950" id="reader-container" onclick="handleReaderClick(event)">
    
    @if(!empty($images))
    <div id="pages-container">
        @foreach($images as $index => $image)
        @php
            $imgUrl = $image['chapter_image_link'] ?? $image['image_link'] ?? $image['url'] ?? $image['link'] ?? (is_string($image) ? $image : '');
            $imgPage = $image['chapter_image_page'] ?? $image['page'] ?? ($index + 1);
        @endphp
        <div class="page-wrapper relative" data-page="{{ $imgPage }}" data-index="{{ $index }}">
            <div class="img-skeleton" id="skeleton-{{ $index }}"></div>
            @php
                $finalUrl = needsProxy($imgUrl)
                    ? route('img.proxy', ['url' => $imgUrl])
                    : $imgUrl;
            @endphp
            <img 
                data-src="{{ $finalUrl }}"
                alt="Page {{ $imgPage }}"
                class="reader-image lazy-img"
                id="img-{{ $index }}"
                loading="lazy"
            >
        </div>
        @endforeach
    </div>
    @else
    <div class="flex items-center justify-center min-h-screen">
        <div class="text-center">
            <div class="w-16 h-16 bg-dark-800 rounded-2xl flex items-center justify-center mx-auto mb-4">
                <svg class="w-8 h-8 text-slate-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                </svg>
            </div>
            <p class="text-slate-400 text-sm">No pages found for this chapter.</p>
            <a href="{{ route('manga.show', $mangaSlug) }}" class="mt-4 inline-flex items-center gap-2 text-accent-light text-sm hover:text-accent">← Back to manga</a>
        </div>
    </div>
    @endif
</div>

<!-- Auto-resume Toast -->
<div id="resume-toast" class="fixed left-1/2 -translate-x-1/2 bottom-28 z-50 hidden max-w-sm w-[calc(100%-2rem)]">
    <div class="glass border border-accent/40 rounded-2xl px-4 py-3 shadow-2xl shadow-black/50 flex items-center justify-between gap-3">
        <div class="min-w-0">
            <p class="text-xs font-medium text-white">Melanjutkan dari posisi terakhir (<span id="resume-toast-percent">0</span>%)</p>
        </div>
        <div class="flex items-center gap-2 flex-shrink-0">
            <button type="button" onclick="restartFromTop()" class="text-xs font-medium px-2.5 py-1 rounded-lg bg-dark-700 hover:bg-dark-600 text-accent-light border border-dark-500 transition-colors">
                Ke awal
            </button>
            <button type="button" onclick="hideResumeToast()" class="text-slate-400 hover:text-white p-1" aria-label="Tutup">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
    </div>
</div>

<!-- Bottom Controls -->
<div class="reader-controls glass fixed bottom-0 left-0 right-0 z-40 border-t border-purple-900/20 px-4 py-3" id="reader-controls">
    <div class="max-w-3xl mx-auto">
        <div class="flex items-center justify-between gap-4 mb-2">
            @if($prevSlug)
            <a href="{{ route('chapter.show', $prevSlug) }}" 
               class="flex items-center gap-2 bg-dark-700 hover:bg-dark-600 border border-dark-500 hover:border-accent/40 text-slate-300 hover:text-white px-4 py-2.5 rounded-xl text-sm font-medium transition-all flex-1 justify-center">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                Previous
            </a>
            @else
            <div class="flex-1"></div>
            @endif

            @if(!empty($chapterList))
            <button type="button" onclick="openChapterDrawer()"
               class="flex items-center gap-1.5 text-slate-400 hover:text-accent-light text-xs transition-colors px-2">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                Chapters
            </button>
            @else
            <a href="{{ route('manga.show', $mangaSlug) }}" 
               class="flex items-center gap-1.5 text-slate-500 hover:text-accent-light text-xs transition-colors px-2">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                Chapters
            </a>
            @endif

            @if($nextSlug)
            <a href="{{ route('chapter.show', $nextSlug) }}" 
               id="next-chapter-btn"
               class="flex items-center gap-2 bg-accent hover:bg-accent-dark text-white px-4 py-2.5 rounded-xl text-sm font-medium transition-all hover:shadow-lg hover:shadow-accent/30 flex-1 justify-center">
                Next
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
            </a>
            @else
            <div class="flex-1 text-center text-xs text-slate-600 py-2">End of chapters</div>
            @endif
        </div>

        <div class="flex items-center gap-2">
            <span class="text-xs text-slate-600 w-4">1</span>
            <div class="flex-1 h-1.5 bg-dark-600 rounded-full overflow-hidden">
                <div class="h-full bg-gradient-to-r from-accent to-neon-blue rounded-full transition-all duration-150" id="progress-fill" style="width: 0%"></div>
            </div>
            <span class="text-xs text-slate-600">{{ count($images) }}</span>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
    const totalPages = {{ count($images) }};
    const savedProgress = {{ (int) ($savedProgress ?? 0) }};
    const requestedImages = new Set();
    const loadedImages = new Set();
    const imageAttempts = new Map();
    let autoHideTimer = null;
    let controlsVisible = true;
    let currentProgress = 0;
    let lastSavedProgress = savedProgress;
    let saveProgressTimer = null;
    let resumeToastTimer = null;
    let resumeActive = savedProgress >= 3 && savedProgress < 96 && totalPages > 0;
    let resumeStabilizeUntil = 0;
    let programmaticScrollUntil = 0;

    const topBar     = document.getElementById('reader-top-bar');
    const bottomBar  = document.getElementById('reader-controls');

    // ── Show controls & reset auto-hide timer ──
    function showControls() {
        controlsVisible = true;
        topBar.classList.remove('hidden-bar');
        bottomBar.classList.remove('hidden-bar');
        resetHideTimer();
    }

    // ── Hide controls immediately ──
    function hideControls() {
        controlsVisible = false;
        topBar.classList.add('hidden-bar');
        bottomBar.classList.add('hidden-bar');
        clearTimeout(autoHideTimer);
    }

    // ── Auto-hide after 3 seconds of inactivity ──
    let drawerOpen = false;
    function resetHideTimer() {
        clearTimeout(autoHideTimer);
        if (drawerOpen) return;
        autoHideTimer = setTimeout(() => {
            hideControls();
        }, 3000);
    }

    // Start auto-hide on page load
    resetHideTimer();

    // ── Tap anywhere → show controls (and restart timer) ──
    function handleReaderClick(event) {
        if (!controlsVisible) {
            // Controls hidden → tap shows them
            showControls();
        } else {
            // Controls visible → tap resets the timer
            resetHideTimer();
        }
    }

    // ── Keep controls visible while hovering over them (desktop) ──
    [topBar, bottomBar].forEach(el => {
        el.addEventListener('mouseenter', () => clearTimeout(autoHideTimer));
        el.addEventListener('mouseleave', () => resetHideTimer());
    });

    // ── Intersection Observer for lazy loading ──
    const imageObserver = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                const index = parseInt(entry.target.dataset.index);
                loadImage(index);
                if (index + 1 < totalPages) loadImage(index + 1);
                if (index + 2 < totalPages) loadImage(index + 2);
                imageObserver.unobserve(entry.target);
            }
        });
    }, { rootMargin: '200px 0px' });

    document.querySelectorAll('.page-wrapper').forEach(w => imageObserver.observe(w));

    function loadImage(index) {
        if (loadedImages.has(index) || requestedImages.has(index)) return;
        const img = document.getElementById('img-' + index);
        if (!img || !img.dataset.src) return;

        requestedImages.add(index);
        const attempt = imageAttempts.get(index) || 0;
        const source = new URL(img.dataset.src, window.location.href);
        if (source.pathname === '{{ parse_url(route('img.proxy', [], false), PHP_URL_PATH) }}' && attempt > 0) {
            source.searchParams.set('retry', String(attempt));
        }
        img.src = source.toString();
    }

    function imageLoaded(index) {
        const img      = document.getElementById('img-' + index);
        const skeleton = document.getElementById('skeleton-' + index);
        requestedImages.delete(index);
        loadedImages.add(index);
        if (img) img.classList.add('loaded');
        if (skeleton) skeleton.style.display = 'none';

        if (resumeActive && Date.now() < resumeStabilizeUntil) {
            applyResumeScroll();
        }
    }

    function imageError(index) {
        requestedImages.delete(index);
        const attempts = imageAttempts.get(index) || 0;
        if (attempts < 3) {
            imageAttempts.set(index, attempts + 1);
            const delays = [700, 1600, 3500];
            setTimeout(() => loadImage(index), delays[attempts]);
            return;
        }

        const skeleton = document.getElementById('skeleton-' + index);
        if (skeleton) {
            skeleton.innerHTML = '<div class="flex flex-col items-center justify-center gap-2 py-8 text-slate-400 text-sm"><span>Image failed to load</span><button type="button" class="text-accent-light hover:text-white underline" onclick="retryImage(' + index + ')">Retry</button></div>';
            skeleton.style.animation = 'none';
            skeleton.style.background = '#1a1a2e';
        }
    }

    function retryImage(index) {
        imageAttempts.set(index, 0);
        const skeleton = document.getElementById('skeleton-' + index);
        if (skeleton) {
            skeleton.textContent = '';
            skeleton.style.animation = '';
            skeleton.style.background = '';
        }
        loadImage(index);
    }

    document.querySelectorAll('.reader-image').forEach((img) => {
        const index = Number(img.id.replace('img-', ''));
        img.addEventListener('load', () => imageLoaded(index));
        img.addEventListener('error', () => imageError(index));
    });
    [0, 1, 2].forEach(i => loadImage(i));

    // ── Scroll progress ──
    function computeProgress() {
        const scrollTop = window.pageYOffset || document.documentElement.scrollTop;
        const docHeight = document.documentElement.scrollHeight - window.innerHeight;
        return docHeight > 0 ? Math.max(0, Math.min(100, (scrollTop / docHeight) * 100)) : 0;
    }

    function updateProgress() {
        const progress = computeProgress();
        currentProgress = progress;

        document.getElementById('progress-bar').style.width   = progress + '%';
        document.getElementById('progress-fill').style.width  = progress + '%';
        document.getElementById('current-page').textContent   = totalPages > 0 ? Math.max(1, Math.ceil((progress / 100) * totalPages)) : 0;

        if (progress >= 70) {
            preloadNextChapter();
        }

        if (!resumeActive && Math.abs(progress - lastSavedProgress) >= 2) {
            scheduleSaveProgress();
        }
    }

    window.addEventListener('scroll', () => {
        if (resumeActive && Date.now() > programmaticScrollUntil && Date.now() > resumeStabilizeUntil) {
            resumeActive = false;
        }
        updateProgress();
    }, { passive: true });

    // Cancel auto-resume adjustments immediately on manual interaction
    ['wheel', 'touchmove', 'pointerdown'].forEach(evt => {
        window.addEventListener(evt, () => {
            if (resumeActive) {
                resumeActive = false;
                resumeStabilizeUntil = 0;
            }
        }, { passive: true });
    });

    // ── Auto-resume scroll position ──
    const resumeToast = document.getElementById('resume-toast');
    const resumePercentEl = document.getElementById('resume-toast-percent');

    function applyResumeScroll() {
        const docHeight = document.documentElement.scrollHeight - window.innerHeight;
        if (docHeight <= 0) return;
        const targetY = Math.round((savedProgress / 100) * docHeight);
        programmaticScrollUntil = Date.now() + 250;
        window.scrollTo({ top: targetY, behavior: 'instant' });
        currentProgress = savedProgress;
        updateProgress();
    }

    function showResumeToast() {
        if (!resumeToast || !resumePercentEl) return;
        resumePercentEl.textContent = String(Math.round(savedProgress));
        resumeToast.classList.remove('hidden');
        clearTimeout(resumeToastTimer);
        resumeToastTimer = setTimeout(hideResumeToast, 6500);
    }

    function hideResumeToast() {
        if (resumeToast) resumeToast.classList.add('hidden');
        clearTimeout(resumeToastTimer);
    }

    function restartFromTop() {
        resumeActive = false;
        resumeStabilizeUntil = 0;
        hideResumeToast();
        window.scrollTo({ top: 0, behavior: 'smooth' });
        currentProgress = 0;
        lastSavedProgress = 0;
        sendHistoryProgress(0, false);
    }

    if (resumeActive) {
        resumeStabilizeUntil = Date.now() + 2500;
        showResumeToast();
        requestAnimationFrame(() => {
            applyResumeScroll();
            setTimeout(() => { if (resumeActive) applyResumeScroll(); }, 350);
            setTimeout(() => { if (resumeActive) applyResumeScroll(); }, 1000);
        });
    } else {
        updateProgress();
    }

    // ── Smart Next Chapter Preloading ──
    const nextChapterUrl = "{{ $nextSlug ? route('chapter.show', $nextSlug) : '' }}";
    let nextChapterPrefetched = false;

    function preloadNextChapter() {
        if (!nextChapterUrl || nextChapterPrefetched) return;
        nextChapterPrefetched = true;

        // 1. Prefetch next chapter page in background
        try {
            const link = document.createElement('link');
            link.rel = 'prefetch';
            link.href = nextChapterUrl;
            link.as = 'document';
            document.head.appendChild(link);
        } catch (err) {}

        // 2. Fetch JSON manifest to pre-warm cache and preload top 4 images
        fetch(nextChapterUrl, {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        })
        .then(res => res.ok ? res.json() : null)
        .then(data => {
            if (data && Array.isArray(data.images)) {
                data.images.slice(0, 4).forEach(imgUrl => {
                    if (imgUrl) {
                        const preloader = new Image();
                        preloader.src = imgUrl;
                    }
                });
            }
        })
        .catch(() => {});
    }

    const nextBtn = document.getElementById('next-chapter-btn');
    if (nextBtn) {
        nextBtn.addEventListener('mouseenter', preloadNextChapter, { once: true });
        nextBtn.addEventListener('touchstart', preloadNextChapter, { once: true, passive: true });
    }

    // ── Fullscreen ──
    function toggleFullscreen() {
        if (!document.fullscreenElement) {
            document.documentElement.requestFullscreen?.();
        } else {
            document.exitFullscreen?.();
        }
    }

    // ── Reader Settings (persisted in localStorage) ──
    const SETTINGS_KEY = 'mangalfa_reader_settings';
    const DEFAULT_SETTINGS = { width: '800px', gap: '0px', brightness: 100, autoScrollSpeed: 3 };
    let readerSettings = { ...DEFAULT_SETTINGS };

    try {
        const stored = JSON.parse(localStorage.getItem(SETTINGS_KEY) || '{}');
        if (stored && typeof stored === 'object') {
            readerSettings = { ...DEFAULT_SETTINGS, ...stored };
        }
    } catch (err) {}

    function saveReaderSettings() {
        try {
            localStorage.setItem(SETTINGS_KEY, JSON.stringify(readerSettings));
        } catch (err) {}
    }

    function applyReaderSettings() {
        const root = document.documentElement;
        root.style.setProperty('--reader-max-width', readerSettings.width || '800px');
        root.style.setProperty('--reader-gap', readerSettings.gap || '0px');

        const brightness = Math.max(40, Math.min(100, parseInt(readerSettings.brightness, 10) || 100));
        const dimmer = document.getElementById('reader-dimmer');
        if (dimmer) dimmer.style.opacity = String((100 - brightness) / 100 * 0.85);

        const brightnessSlider = document.getElementById('brightness-slider');
        const brightnessLabel = document.getElementById('brightness-label');
        if (brightnessSlider) brightnessSlider.value = String(brightness);
        if (brightnessLabel) brightnessLabel.textContent = brightness + '%';

        const speed = Math.max(1, Math.min(10, parseInt(readerSettings.autoScrollSpeed, 10) || 3));
        const speedSlider = document.getElementById('autoscroll-speed-slider');
        const speedLabel = document.getElementById('autoscroll-speed-label');
        if (speedSlider) speedSlider.value = String(speed);
        if (speedLabel) speedLabel.textContent = String(speed);

        const activeCls = 'py-2 rounded-xl border border-accent/60 bg-accent/20 text-accent-light font-medium transition-colors';
        const inactiveCls = 'py-2 rounded-xl border border-dark-600 bg-dark-800 text-slate-300 hover:text-white transition-colors';

        document.querySelectorAll('.setting-width-btn').forEach(btn => {
            btn.className = 'setting-width-btn ' + (btn.dataset.width === readerSettings.width ? activeCls : inactiveCls);
        });
        document.querySelectorAll('.setting-gap-btn').forEach(btn => {
            btn.className = 'setting-gap-btn ' + (btn.dataset.gap === readerSettings.gap ? activeCls : inactiveCls);
        });
    }

    function setReaderWidth(val) {
        readerSettings.width = val;
        applyReaderSettings();
        saveReaderSettings();
    }

    function setReaderGap(val) {
        readerSettings.gap = val;
        applyReaderSettings();
        saveReaderSettings();
    }

    function setReaderBrightness(val) {
        readerSettings.brightness = Math.max(40, Math.min(100, parseInt(val, 10) || 100));
        applyReaderSettings();
        saveReaderSettings();
    }

    function setAutoScrollSpeed(val) {
        readerSettings.autoScrollSpeed = Math.max(1, Math.min(10, parseInt(val, 10) || 3));
        applyReaderSettings();
        saveReaderSettings();
    }

    function resetReaderSettings() {
        readerSettings = { ...DEFAULT_SETTINGS };
        stopAutoScroll();
        applyReaderSettings();
        saveReaderSettings();
    }

    applyReaderSettings();

    // ── Auto-scroll ──
    let autoScrollRaf = null;
    let autoScrollActive = false;
    let autoScrollLastTime = 0;

    function updateAutoScrollUI() {
        const toggleBtn = document.getElementById('autoscroll-toggle-btn');
        const pill = document.getElementById('autoscroll-pill');
        if (toggleBtn) {
            toggleBtn.textContent = autoScrollActive ? 'Berhenti' : 'Mulai';
            toggleBtn.className = autoScrollActive
                ? 'px-3 py-1.5 rounded-xl text-xs font-medium bg-accent text-white hover:bg-accent-dark transition-colors'
                : 'px-3 py-1.5 rounded-xl text-xs font-medium bg-dark-800 border border-dark-600 text-slate-300 hover:text-white transition-colors';
        }
        if (pill) pill.classList.toggle('hidden', !autoScrollActive);
    }

    function autoScrollStep(now) {
        if (!autoScrollActive) return;
        if (drawerOpen || document.visibilityState === 'hidden') {
            autoScrollLastTime = now;
            autoScrollRaf = requestAnimationFrame(autoScrollStep);
            return;
        }
        const dt = Math.min(64, now - (autoScrollLastTime || now));
        autoScrollLastTime = now;
        const speed = Math.max(1, Math.min(10, parseInt(readerSettings.autoScrollSpeed, 10) || 3));
        const pxPerSec = 35 + (speed - 1) * 28;
        window.scrollBy(0, (pxPerSec * dt) / 1000);

        const maxScroll = document.documentElement.scrollHeight - window.innerHeight;
        if ((window.pageYOffset || document.documentElement.scrollTop) >= maxScroll - 2) {
            stopAutoScroll();
            return;
        }
        autoScrollRaf = requestAnimationFrame(autoScrollStep);
    }

    function startAutoScroll() {
        if (autoScrollActive) return;
        resumeActive = false;
        resumeStabilizeUntil = 0;
        autoScrollActive = true;
        autoScrollLastTime = performance.now();
        updateAutoScrollUI();
        autoScrollRaf = requestAnimationFrame(autoScrollStep);
    }

    function stopAutoScroll() {
        autoScrollActive = false;
        if (autoScrollRaf) {
            cancelAnimationFrame(autoScrollRaf);
            autoScrollRaf = null;
        }
        updateAutoScrollUI();
    }

    function toggleAutoScroll() {
        autoScrollActive ? stopAutoScroll() : startAutoScroll();
    }

    // ── Quick Chapter Bottom Sheet & Settings Bottom Sheet ──
    const chapterDrawer = document.getElementById('chapter-drawer');
    const chapterDrawerPanel = document.getElementById('chapter-drawer-panel');
    const chapterDrawerHandle = document.getElementById('chapter-drawer-handle');
    const settingsPanel = document.getElementById('reader-settings-panel');
    const settingsPanelBox = document.getElementById('reader-settings-panel-box');
    const settingsPanelHandle = document.getElementById('reader-settings-handle');

    function syncDrawerState() {
        drawerOpen = Boolean(chapterSheet.isOpen() || settingsSheet.isOpen());
        document.body.style.overflow = drawerOpen ? 'hidden' : '';
        if (drawerOpen) {
            clearTimeout(autoHideTimer);
        } else {
            resetHideTimer();
        }
    }

    function createBottomSheet(root, panel, handle, { onBeforeOpen } = {}) {
        let open = false;
        let closeTimer = null;

        function clearInlineTransform() {
            if (panel) {
                panel.style.transition = '';
                panel.style.transform = '';
            }
        }

        function openSheet() {
            if (!root) return;
            clearTimeout(closeTimer);
            open = true;
            clearInlineTransform();
            root.classList.remove('hidden');
            if (typeof onBeforeOpen === 'function') onBeforeOpen();
            requestAnimationFrame(() => {
                requestAnimationFrame(() => {
                    if (open) root.classList.add('is-open');
                });
            });
            syncDrawerState();
        }

        function closeSheet() {
            if (!root || !open) return;
            open = false;
            clearInlineTransform();
            root.classList.remove('is-open');
            clearTimeout(closeTimer);
            closeTimer = setTimeout(() => {
                if (!open) root.classList.add('hidden');
            }, 320);
            syncDrawerState();
        }

        if (handle && panel) {
            let dragStartY = null;
            let dragDeltaY = 0;

            handle.addEventListener('pointerdown', (e) => {
                if (!open) return;
                dragStartY = e.clientY;
                dragDeltaY = 0;
                panel.style.transition = 'none';
                handle.setPointerCapture?.(e.pointerId);
            });

            handle.addEventListener('pointermove', (e) => {
                if (dragStartY === null) return;
                dragDeltaY = Math.max(0, e.clientY - dragStartY);
                panel.style.transform = `translateY(${dragDeltaY}px)`;
            });

            const endDrag = () => {
                if (dragStartY === null) return;
                const shouldClose = dragDeltaY > 90;
                dragStartY = null;
                clearInlineTransform();
                if (shouldClose) closeSheet();
            };

            handle.addEventListener('pointerup', endDrag);
            handle.addEventListener('pointercancel', endDrag);
        }

        return {
            open: openSheet,
            close: closeSheet,
            isOpen: () => open,
        };
    }

    const chapterSheet = createBottomSheet(chapterDrawer, chapterDrawerPanel, chapterDrawerHandle, {
        onBeforeOpen: () => {
            const activeItem = chapterDrawer?.querySelector('.drawer-chapter-item[data-current="1"]');
            if (activeItem) activeItem.scrollIntoView({ block: 'center' });
        },
    });

    const settingsSheet = createBottomSheet(settingsPanel, settingsPanelBox, settingsPanelHandle);

    function openChapterDrawer() {
        if (!chapterDrawer) return;
        settingsSheet.close();
        showControls();
        chapterSheet.open();
    }

    function closeChapterDrawer() {
        chapterSheet.close();
    }

    function toggleSettingsPanel() {
        if (!settingsPanel) return;
        if (!settingsSheet.isOpen()) {
            chapterSheet.close();
            showControls();
            settingsSheet.open();
        } else {
            settingsSheet.close();
        }
    }

    function closeSettingsPanel() {
        settingsSheet.close();
    }

    const drawerSearchInput = document.getElementById('drawer-chapter-search');
    const drawerSearchClear = document.getElementById('drawer-chapter-search-clear');

    function filterDrawerChapters() {
        if (!drawerSearchInput) return;
        const q = drawerSearchInput.value.trim().toLowerCase();
        if (drawerSearchClear) drawerSearchClear.classList.toggle('hidden', q === '');
        let visible = 0;
        document.querySelectorAll('#drawer-chapter-list .drawer-chapter-item').forEach(item => {
            const match = q === '' || (item.dataset.search || '').includes(q);
            item.classList.toggle('hidden', !match);
            if (match) visible++;
        });
        const empty = document.getElementById('drawer-chapter-empty');
        if (empty) empty.classList.toggle('hidden', visible > 0);
    }

    function clearDrawerChapterSearch() {
        if (!drawerSearchInput) return;
        drawerSearchInput.value = '';
        filterDrawerChapters();
        drawerSearchInput.focus();
    }

    if (drawerSearchInput) {
        drawerSearchInput.addEventListener('input', filterDrawerChapters);
        drawerSearchInput.addEventListener('keydown', (e) => {
            if (e.key !== 'Enter') return;
            const q = drawerSearchInput.value.trim().toLowerCase();
            if (!q) return;
            const items = Array.from(document.querySelectorAll('#drawer-chapter-list .drawer-chapter-item'));
            const exact = items.find(item => item.dataset.number && item.dataset.number === q);
            const target = exact || items.find(item => !item.classList.contains('hidden'));
            if (target && target.href) {
                e.preventDefault();
                window.location.href = target.href;
            }
        });
    }

    // ── Keyboard shortcuts ──
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && drawerOpen) {
            closeChapterDrawer();
            closeSettingsPanel();
            return;
        }
        if (document.activeElement && ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName)) {
            return;
        }
        if (['ArrowDown', 'PageDown', 'ArrowUp', 'PageUp'].includes(e.key) && resumeActive) {
            resumeActive = false;
            resumeStabilizeUntil = 0;
        }
        if (e.key === 'ArrowDown' || e.key === 'PageDown') {
            window.scrollBy({ top: window.innerHeight * 0.8, behavior: 'smooth' });
        } else if (e.key === 'ArrowUp' || e.key === 'PageUp') {
            window.scrollBy({ top: -window.innerHeight * 0.8, behavior: 'smooth' });
        } else if (e.key === 'h' || e.key === 'H') {
            controlsVisible ? hideControls() : showControls();
        }
    });

    // ── Save reading progress ──
    const historyPayloadBase = {
        chapter_slug: @json($chapterSlug),
        chapter_title: @json($chapterTitle),
        manga_slug: @json($mangaSlug),
    };

    function sendHistoryProgress(progressValue, useKeepalive = false) {
        const rounded = Math.max(0, Math.min(100, Math.round(progressValue)));
        lastSavedProgress = rounded;
        fetch('{{ route("history.add", [], false) }}', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
            },
            body: JSON.stringify({
                ...historyPayloadBase,
                progress: rounded,
            }),
            keepalive: useKeepalive
        }).catch(() => {});
    }

    function scheduleSaveProgress() {
        if (saveProgressTimer) return;
        saveProgressTimer = setTimeout(() => {
            saveProgressTimer = null;
            if (!resumeActive) {
                sendHistoryProgress(currentProgress, false);
            }
        }, 3000);
    }

    function flushReadingProgress() {
        if (saveProgressTimer) {
            clearTimeout(saveProgressTimer);
            saveProgressTimer = null;
        }
        // Avoid overwriting existing saved progress with 0 during initial auto-resume window
        if (resumeActive && currentProgress < 2) return;
        sendHistoryProgress(currentProgress, true);
    }

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') {
            flushReadingProgress();
        }
    });
    window.addEventListener('pagehide', flushReadingProgress);
    window.addEventListener('beforeunload', flushReadingProgress);
</script>
@endpush
