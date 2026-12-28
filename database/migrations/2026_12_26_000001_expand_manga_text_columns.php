<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookmarks', function (Blueprint $table) {
            $table->text('manga_title')->change();
            $table->text('manga_thumb')->nullable()->change();
        });

        Schema::table('reading_histories', function (Blueprint $table) {
            $table->text('manga_title')->nullable()->change();
            $table->text('manga_thumb')->nullable()->change();
            $table->text('chapter_title')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('bookmarks', function (Blueprint $table) {
            $table->string('manga_title', 255)->change();
            $table->string('manga_thumb', 255)->nullable()->change();
        });

        Schema::table('reading_histories', function (Blueprint $table) {
            $table->string('manga_title', 255)->nullable()->change();
            $table->string('manga_thumb', 255)->nullable()->change();
            $table->string('chapter_title', 255)->nullable()->change();
        });
    }
};
