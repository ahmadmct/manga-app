<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('manga:clear-cache {--all : Also clear image disk cache}', function () {
    cache()->flush();
    $this->info('Manga API cache cleared.');

    if ($this->option('all')) {
        $dir = storage_path('app/manga_cache');
        if (\Illuminate\Support\Facades\File::exists($dir)) {
            \Illuminate\Support\Facades\File::deleteDirectory($dir);
            $this->info('Manga image disk cache cleared.');
        }
    }
})->purpose('Clear all cached manga API responses (and optionally image disk cache with --all)');

Artisan::command('manga:clear-image-cache', function () {
    $dir = storage_path('app/manga_cache');
    if (\Illuminate\Support\Facades\File::exists($dir)) {
        \Illuminate\Support\Facades\File::deleteDirectory($dir);
        $this->info('Manga image disk cache cleared successfully.');
    } else {
        $this->info('Manga image cache directory is empty.');
    }
})->purpose('Clear local disk cache for manga images');

Schedule::command('app:check-email-command')->everyFifteenMinutes();