<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Keywords the AI picks out of a note while it is written (App\Services\Notes\Keywords).
 * Unlike labels they are not chosen by anyone and never show in the sidebar –
 * they are shown at the note and found by the search.
 *
 * `notes.keywords_source` remembers which text they were taken from, so an
 * unchanged note is not sent to the AI again. A keyword removed by hand
 * stays as `dismissed`, so the next round does not bring it back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('note_keywords', function (Blueprint $table): void {
            $table->string('note_id', 64);
            $table->string('keyword', 40);
            $table->unsignedSmallInteger('position')->default(0);
            // Taken away by hand: stays, so the AI does not bring it back.
            $table->boolean('dismissed')->default(false);
            $table->primary(['note_id', 'keyword']);
            $table->index('keyword');
        });

        Schema::table('notes', function (Blueprint $table): void {
            $table->string('keywords_source', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('notes', function (Blueprint $table): void {
            $table->dropColumn('keywords_source');
        });
        Schema::dropIfExists('note_keywords');
    }
};
