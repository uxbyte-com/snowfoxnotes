<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Version reasons are stored in English now (App\Enums\VersionReason); only
 * "konflikt" was ever written in German.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('note_versions')->where('reason', 'konflikt')->update(['reason' => 'conflict']);
    }

    public function down(): void
    {
        DB::table('note_versions')->where('reason', 'conflict')->update(['reason' => 'konflikt']);
    }
};
