<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OAuth for MCP – so claude.ai and ChatGPT can connect without a copied key.
 *
 * An app registers itself (oauth_clients), the person agrees in the browser
 * (oauth_codes, single-use, ten minutes) and the app gets a connection: a row
 * in access_tokens whose short-lived key and refresh key rotate in place.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('oauth_clients', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->string('name', 100);
            $table->json('redirect_uris');
            // Null for public clients – they prove themselves with PKCE alone.
            $table->string('secret_hash', 64)->nullable();
            $table->timestamp('created_at', 3)->nullable();
            $table->timestamp('updated_at', 3)->nullable();
        });

        Schema::create('oauth_codes', function (Blueprint $table) {
            $table->string('hash', 64)->primary();
            $table->string('client_id', 64);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('redirect_uri', 2000);
            $table->string('code_challenge', 128);
            $table->boolean('can_write')->default(false);
            $table->timestamp('expires_at', 3);
        });

        Schema::table('access_tokens', function (Blueprint $table) {
            // Set for connections made through OAuth; their keys expire and are renewed.
            $table->string('client_id', 64)->nullable();
            $table->timestamp('expires_at', 3)->nullable();
            $table->string('refresh_hash', 64)->nullable()->unique();
            $table->timestamp('refresh_expires_at', 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('access_tokens', function (Blueprint $table) {
            $table->dropUnique(['refresh_hash']);
            $table->dropColumn(['client_id', 'expires_at', 'refresh_hash', 'refresh_expires_at']);
        });
        Schema::dropIfExists('oauth_codes');
        Schema::dropIfExists('oauth_clients');
    }
};
