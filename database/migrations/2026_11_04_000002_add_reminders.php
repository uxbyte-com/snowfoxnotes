<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reminders in the morning (App\Services\Reminders\Reminders): the devices an
 * account gets push messages on, and the day it was last reminded – so a
 * reminder goes out once a day, however often the clock ticks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // The push service's address for this device – long, so it is found by its hash.
            $table->text('endpoint');
            $table->char('endpoint_hash', 64)->unique();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->date('reminded_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('reminded_on');
        });
        Schema::dropIfExists('push_subscriptions');
    }
};
