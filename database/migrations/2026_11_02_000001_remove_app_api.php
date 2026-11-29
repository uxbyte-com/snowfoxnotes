<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Takes back the API for native apps (release of 2026-10-30): the device
 * keys and what the change feed kept. Only what an instance actually has –
 * one that never installed that release finds nothing to remove.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('devices');
        Schema::dropIfExists('note_deletions');
        foreach (['notes', 'folders'] as $name) {
            if (! Schema::hasColumn($name, 'changed_at')) {
                continue;
            }
            Schema::table($name, function (Blueprint $table) use ($name): void {
                if (Schema::hasIndex($name, $name.'_changed_at_index')) {
                    $table->dropIndex(['changed_at']);
                }
                $table->dropColumn('changed_at');
            });
        }
    }

    /** Nothing to bring back – the app API is gone from the code as well. */
    public function down(): void {}
};
