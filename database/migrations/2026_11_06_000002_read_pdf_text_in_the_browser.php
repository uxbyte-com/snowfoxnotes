<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The browser now reads the text a PDF carries, and only scanned pages go on to
 * recognition. `text_total` is the page count it found – null until then, which
 * for a waiting PDF means: nobody has looked yet. `text_attempts` counts requests
 * to Mistral that never came back, so a file cannot be paid for over and over.
 *
 * An instance with a Mistral key keeps using it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('files', function (Blueprint $table): void {
            $table->unsignedInteger('text_total')->nullable();
            $table->unsignedTinyInteger('text_attempts')->default(0);
        });

        if (DB::table('app_settings')->where('key', 'secret_mistral')->exists()) {
            DB::table('app_settings')->updateOrInsert(['key' => 'ocr_mode'], ['value' => 'mistral']);
        }
    }

    public function down(): void
    {
        Schema::table('files', function (Blueprint $table): void {
            $table->dropColumn(['text_total', 'text_attempts']);
        });
        DB::table('app_settings')->whereIn('key', ['ocr_mode', 'ocr_private'])->delete();
    }
};
