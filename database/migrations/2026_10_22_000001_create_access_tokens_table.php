<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Access keys for MCP: an AI app connects with one and acts as the account it
 * belongs to. Only a hash of the key is stored – the key itself is shown once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_tokens', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('hash', 64)->unique();
            // The end of the key, so its owner recognises it in the list.
            $table->string('hint', 8);
            $table->boolean('can_write')->default(false);
            $table->timestamp('last_used_at', 3)->nullable();
            $table->timestamp('created_at', 3)->nullable();
            $table->timestamp('updated_at', 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_tokens');
    }
};
