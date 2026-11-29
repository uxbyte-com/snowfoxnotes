<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The shared collection.
 *
 * Formerly everything lay as JSON in a single table because the server only
 * passed rows between devices. Now it is the source of truth and does the
 * work itself – hence proper tables with columns.
 *
 * Ids are strings with a prefix (`nt_…`, `fd_…`), as before. That way backups
 * of the old app can be read in without re-keying, and a device can hand out
 * an id offline that is valid on the server afterwards.
 *
 * Timestamps carry milliseconds (precision 3): the list sorts by them, and
 * with seconds notes created in quick succession would tie.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('folders', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->string('parent_id', 64)->nullable()->index();
            $table->string('name', 200);
            // Only top-level folders carry a colour of their own; subfolders inherit it.
            $table->string('color', 20)->default('blue');
            $table->string('icon', 30)->nullable();
            $table->integer('position')->default(0);
            // Id of the folder whose deletion took this one along.
            $table->string('trashed_with', 64)->nullable();
            $table->timestamp('created_at', 3)->nullable();
            $table->timestamp('updated_at', 3)->nullable();
            $table->timestamp('deleted_at', 3)->nullable()->index();
        });

        Schema::create('notes', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->string('folder_id', 64)->nullable()->index();
            $table->string('title', 500)->default('');
            $table->longText('markdown')->default('');
            // Names instead of references: they stay readable when the account goes.
            $table->string('author', 40)->default('');
            $table->string('edited_by', 40)->default('');
            $table->boolean('pinned')->default(false);
            $table->string('trashed_with_folder', 64)->nullable();
            // A PDF is a note that carries a file instead of text.
            $table->string('pdf_file_id', 64)->nullable();
            $table->unsignedInteger('pdf_pages')->nullable();
            // Counts every change of content. A device that wrote offline tells
            // by it whether the note has moved on in the meantime.
            $table->unsignedInteger('revision')->default(1);
            $table->timestamp('created_at', 3)->nullable();
            $table->timestamp('updated_at', 3)->nullable()->index();
            $table->timestamp('deleted_at', 3)->nullable()->index();
        });

        Schema::create('labels', function (Blueprint $table) {
            $table->string('name', 32)->primary();
            $table->timestamp('created_at', 3)->nullable();
        });

        Schema::create('note_label', function (Blueprint $table) {
            $table->string('note_id', 64);
            $table->string('label', 32);
            $table->primary(['note_id', 'label']);
            $table->index('label');
        });

        Schema::create('templates', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->string('name', 200);
            $table->string('title', 500)->default('');
            $table->longText('markdown')->default('');
            $table->json('tags')->nullable();
            $table->timestamp('created_at', 3)->nullable();
            $table->timestamp('updated_at', 3)->nullable();
        });

        Schema::create('note_versions', function (Blueprint $table) {
            $table->id();
            $table->string('note_id', 64)->index();
            $table->string('title', 500)->default('');
            $table->longText('markdown');
            // When this state was current – not when it was saved.
            $table->timestamp('saved_at', 3);
            // Why it exists: quiet period, large change, conflict, restore.
            $table->string('reason', 20)->default('auto');
        });

        /*
         * Images, attachments and PDFs. The bytes are on disk
         * (storage/app/private/files); this only says what they are.
         * Large files arrive in pieces – `received` keeps count.
         */
        Schema::create('files', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->string('kind', 12); // image | attachment | pdf
            $table->string('name', 200)->default('');
            $table->string('mime', 120)->default('application/octet-stream');
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedBigInteger('received')->default(0);
            $table->boolean('complete')->default(false);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->foreignId('owner_id')->nullable();
            $table->timestamp('created_at', 3)->nullable();
            $table->timestamp('updated_at', 3)->nullable();
        });

        // Strokes and comments per PDF page, in fractions of the page.
        Schema::create('annotations', function (Blueprint $table) {
            $table->string('note_id', 64);
            $table->unsignedInteger('page');
            $table->json('strokes');
            $table->json('comments');
            $table->timestamp('updated_at', 3)->nullable();
            $table->primary(['note_id', 'page']);
        });

        Schema::create('mentions', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->string('note_id', 64)->index();
            $table->foreignId('from_user_id')->nullable();
            $table->foreignId('to_user_id')->index();
            $table->string('title', 200)->default('');
            $table->string('excerpt', 400)->default('');
            $table->timestamp('seen_at')->nullable();
            $table->timestamps();
        });

        // Shared settings: invite code, trash period, AI keys.
        Schema::create('app_settings', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->text('value');
        });

        /*
         * Full-text search. If the web host's SQLite lacks FTS5, the table
         * simply does not exist – the search then falls back to LIKE.
         */
        if (DB::getDriverName() === 'sqlite') {
            try {
                DB::statement('CREATE VIRTUAL TABLE IF NOT EXISTS notes_fts USING fts5(note_id UNINDEXED, title, body)');
            } catch (Throwable) {
                // No FTS5 – no harm done.
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP TABLE IF EXISTS notes_fts');
        }
        foreach (['app_settings', 'mentions', 'annotations', 'files', 'note_versions', 'templates', 'note_label', 'labels', 'notes', 'folders'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
