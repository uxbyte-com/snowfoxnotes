<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * The app runs on shared webspace without a queue worker and caches in files;
 * the stock queue and cache tables of the Laravel skeleton were never used.
 *
 * An installation whose .env still points cache or queue at the database
 * keeps its tables – dropping them would break it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (config('cache.default') !== 'database') {
            Schema::dropIfExists('cache');
            Schema::dropIfExists('cache_locks');
        }
        if (config('queue.default') !== 'database') {
            Schema::dropIfExists('jobs');
            Schema::dropIfExists('job_batches');
            Schema::dropIfExists('failed_jobs');
        }
    }

    public function down(): void
    {
        // The tables held nothing worth restoring; `php artisan make:cache-table` recreates them if ever needed.
    }
};
