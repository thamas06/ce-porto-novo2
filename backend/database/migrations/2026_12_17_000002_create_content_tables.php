<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resources', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20)->index();
            $table->string('title');
            $table->string('author')->nullable();
            $table->string('theme')->nullable();
            $table->date('date')->nullable();
            $table->text('description')->nullable();
            $table->longText('body')->nullable(); // message écrit saisi directement
            $table->string('cover')->nullable();
            $table->string('file')->nullable();
            $table->string('file_name')->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->unsignedInteger('plays')->default(0);
            $table->dateTime('published_at')->index();
            $table->dateTime('notified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('songs', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('artist')->nullable();
            $table->string('album')->nullable();
            $table->string('category', 40)->default('louange');
            $table->string('cover')->nullable();
            $table->string('file')->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            // Texte simple, ou avec repères [mm:ss] pour un défilement synchronisé.
            $table->longText('lyrics')->nullable();
            $table->unsignedInteger('plays')->default(0);
            $table->dateTime('published_at')->index();
            $table->dateTime('notified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('playlists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('playlist_song', function (Blueprint $table) {
            $table->foreignId('playlist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('song_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->primary(['playlist_id', 'song_id']);
        });

        Schema::create('favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->unsignedBigInteger('item_id');
            $table->timestamps();
            $table->unique(['user_id', 'type', 'item_id']);
        });

        Schema::create('programs', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('type', 30)->default('culte');
            $table->dateTime('starts_at')->index();
            $table->dateTime('ends_at')->nullable();
            $table->string('location')->nullable();
            $table->text('description')->nullable();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('poster')->nullable();
            $table->string('recurrence', 10)->default('none');
            $table->date('recurrence_until')->nullable();
            $table->json('excluded_dates')->nullable();
            $table->unsignedInteger('reminder_minutes')->nullable()->default(60);
            $table->timestamps();
        });

        Schema::create('program_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->constrained()->cascadeOnDelete();
            $table->dateTime('occurrence');
            $table->unique(['program_id', 'occurrence']);
        });

        Schema::create('verses', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->text('text');
            $table->string('reference', 80);
            $table->string('version', 60)->default('Louis Segond');
            $table->text('commentary')->nullable();
            $table->string('commentary_audio')->nullable();
            $table->dateTime('notified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('verse_reactions', function (Blueprint $table) {
            $table->foreignId('verse_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);
            $table->primary(['verse_id', 'user_id']);
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('content');
            $table->string('level', 15)->default('normal');
            $table->string('target', 15)->default('all');
            $table->foreignId('department_id')->nullable()->constrained()->cascadeOnDelete();
            $table->boolean('is_public')->default(false);
            $table->string('image')->nullable();
            $table->string('attachment')->nullable();
            $table->string('attachment_name')->nullable();
            $table->dateTime('published_at')->index();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('notified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('announcement_views', function (Blueprint $table) {
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->dateTime('created_at');
            $table->primary(['announcement_id', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['announcement_views', 'announcements', 'verse_reactions', 'verses', 'program_reminders', 'programs', 'favorites', 'playlist_song', 'playlists', 'songs', 'resources'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
