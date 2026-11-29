<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Roles: admin may do everything, user everything but accounts, keys and
 * updates, reader only read.
 *
 * Until now every account could do everything. The oldest account – the one
 * the instance was set up with – becomes admin, all others become users. So
 * nobody loses write access, but accounts and keys are in one hand from now
 * on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 10)->default('user');
        });

        $first = DB::table('users')->orderBy('created_at')->orderBy('id')->value('id');
        if ($first !== null) {
            DB::table('users')->where('id', $first)->update(['role' => 'admin']);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};
