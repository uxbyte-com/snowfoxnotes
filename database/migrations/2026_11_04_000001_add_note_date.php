<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A note can belong to a day – the calendar shows it there. A day without a
 * time, stored as `Y-m-d`, so it stays the same day in every time zone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notes', function (Blueprint $table) {
            $table->date('date')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('notes', function (Blueprint $table) {
            $table->dropIndex(['date']);
            $table->dropColumn('date');
        });
    }
};
