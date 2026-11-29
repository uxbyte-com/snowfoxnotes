<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Deliberately empty: accounts come from the setup in the browser (with the
 * invite code) or `php artisan notes:account:create`; the first account
 * creates the welcome note itself.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void {}
}
