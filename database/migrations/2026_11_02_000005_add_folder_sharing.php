<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who sees what (App\Services\Access\FolderAccess). A top-level folder is
 * either for everyone – as every folder was before – or restricted: then only
 * its owner and the people it is shared with see it, with all subfolders and
 * notes, reading or writing.
 *
 * Existing folders stay for everyone. The first account becomes their owner,
 * so somebody may change who sees them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('folders', function (Blueprint $table) {
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            // 'everyone' or 'restricted' – only top-level folders carry it, subfolders take their root's.
            $table->string('audience', 12)->default('everyone');
        });

        Schema::create('folder_shares', function (Blueprint $table) {
            $table->string('folder_id', 64);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('can_write')->default(false);
            $table->primary(['folder_id', 'user_id']);
            $table->foreign('folder_id')->references('id')->on('folders')->cascadeOnDelete();
        });

        $first = DB::table('users')->orderBy('id')->value('id');
        if ($first !== null) {
            DB::table('folders')->whereNull('parent_id')->update(['owner_id' => $first]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('folder_shares');
        Schema::table('folders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_id');
            $table->dropColumn('audience');
        });
    }
};
