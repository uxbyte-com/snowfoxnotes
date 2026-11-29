<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The text in PDFs – read once by text recognition (Mistral OCR) and stored
 * here, so search and assistant find it without reading again.
 *
 * It belongs to the file, not the note: a PDF can be a document of its own
 * or sit in a note as an attachment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('files', function (Blueprint $table) {
            // null: no PDF · pending: waiting · done: recognised · failed: did not work
            $table->string('text_status', 12)->nullable()->index();
            // This many pages are read already – large PDFs go in stages.
            $table->unsignedInteger('text_pages')->default(0);
            $table->string('text_error', 500)->nullable();
            // The copy at Mistral while recognition runs.
            $table->string('text_remote', 120)->nullable();
            $table->timestamp('text_at', 3)->nullable();
        });

        Schema::create('file_pages', function (Blueprint $table) {
            $table->string('file_id', 64);
            $table->unsignedInteger('page');
            $table->longText('text');
            $table->primary(['file_id', 'page']);
        });

        // What is there already gets its turn too – as soon as a key is stored.
        DB::table('files')->where('complete', true)
            ->where(fn ($q) => $q->where('kind', 'pdf')
                ->orWhere(fn ($a) => $a->where('kind', 'attachment')->where(fn ($m) => $m->where('mime', 'application/pdf')->orWhere('name', 'like', '%.pdf'))))
            ->update(['text_status' => 'pending']);
    }

    public function down(): void
    {
        Schema::dropIfExists('file_pages');
        Schema::table('files', function (Blueprint $table) {
            $table->dropIndex(['text_status']);
            $table->dropColumn(['text_status', 'text_pages', 'text_error', 'text_remote', 'text_at']);
        });
    }
};
