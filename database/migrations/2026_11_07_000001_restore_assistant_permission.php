<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An instance that ran a release without the assistant lost this column.
 * Its keys are gone for good, an admin enters them again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'can_use_ai')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->boolean('can_use_ai')->default(true);
            });
        }
    }

    public function down(): void
    {
        //
    }
};
