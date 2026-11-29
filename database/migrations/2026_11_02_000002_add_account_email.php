<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An e-mail address per account – voluntary. It serves resetting a forgotten
 * password and, as an alternative to the name, signing in. Only a confirmed
 * address receives reset links (App\Services\EmailAddresses).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Stored in lower case, so the unique index covers every spelling.
            $table->string('email', 254)->nullable()->unique();
            $table->timestamp('email_verified_at')->nullable();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            // One pending link per account – a new request replaces the old one.
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            // Only the SHA-256 – the link itself went out by mail.
            $table->string('token_hash', 64)->unique();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_tokens');
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['email']);
            $table->dropColumn(['email', 'email_verified_at']);
        });
    }
};
