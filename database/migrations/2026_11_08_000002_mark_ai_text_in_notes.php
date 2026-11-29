<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notes remember that the AI-Assistant wrote into them – the machine-readable
 * mark the AI Act asks for (App\Services\Notes\Notes::markAiText).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notes', function (Blueprint $table): void {
            $table->timestamp('ai_text_at', 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('notes', function (Blueprint $table): void {
            $table->dropColumn('ai_text_at');
        });
    }
};
