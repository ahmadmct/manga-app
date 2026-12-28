@extends('layouts.app')

@section('title', ($chapterTitle ?: $chapterSlug) . ' — MangAlfa Reader')

@push('head')
<style>
    body { overflow-x: hidden; }
    .reader-image { 
        display: block; 
        width: 100%; 
        max-width: 800px;
        margin: 0 auto;
        user-select: none;
        -webkit-user-drag: none;
        pointer-events: none;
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
        max-width: 800px;
        margin: 0 auto;
    }

    .lazy-img { opacity: 0; transition: opacity 0.3s ease; }
    .lazy-img.loaded { opacity: 1; }

    .reader-container { touch-action: manipulation; -webkit-tap-highlight-color: transparent; }
    .reader-controls { padding-bottom: calc(0.75rem + env(safe-area-inset-bottom)); }

    @media (max-width: 768px) {
        .reader-image { max-width: 100%; }
    }
</style>
@endpush

@section('content')

<!-- Reading Progress Bar -->
<div class="progress-bar" id="progress-bar" style="width: 0%"></div>

<!-- Top Bar -->
<div class="reader-top-bar glass fixed top-0 left-0 right-0 z-40 border-b border-purple-900/20 px-4 py-3" id="reader-top-bar" style="margin-top: 56px;">
    <div class="max-w-3xl mx-auto flex items-center justify-between">
        <a href="{{ route('manga.show', $mangaSlug) }}" class="flex items-center gap-2 text-slate-300 hover:text-white transition-colors">
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            <span class="text-sm truncate max-w-40">{{ $mangaSlug }}</span>
        </a>
        <div class="text-center">
            <p class="text-xs font-medium text-white truncate max-w-48">{{ $chapterTitle ?: $chapterSlug }}</p>
            <p class="text-xs text-slate-500" id="page-indicator">Page <span id="current-page">0</span> / {{ count($images) }}</p>
        </div>
        <button onclick="toggleFullscreen()" class="text-slate-400 hover:text-white transition-colors">
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"/>
            </svg>
        </button>
    </div>
</div>

<!-- Reader Container -->
<div class="reader-container min-h-screen pt-28 pb-[calc(7rem+env(safe-area-inset-bottom))] bg-dark-950" id="reader-container" onclick="handleReaderClick(event)">
    
    @if(!empty($images))
    <div id="pages-container" class="space-y-0">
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

            <a href="{{ route('manga.show', $mangaSlug) }}" 
               class="flex items-center gap-1.5 text-slate-500 hover:text-accent-light text-xs transition-colors px-2">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                Chapters
            </a>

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
    function resetHideTimer() {
        clearTimeout(autoHideTimer);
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

    // ── Keyboard shortcuts ──
    document.addEventListener('keydown', e => {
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
