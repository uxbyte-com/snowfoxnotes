<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Clock;
use Illuminate\Http\Response;

/**
 * The tick address for a cron service (cron-job.org and the like) – for
 * webspace without cron of its own. Called every few minutes, it sends the
 * morning reminders that are due and carries the automatic backup on. The
 * token is the only key: without it the address does not exist.
 */
final class TickController extends Controller
{
    public function __invoke(Clock $clock, string $token): Response
    {
        abort_unless($clock->accepts($token), 404);
        $clock->tick((float) config('notes.backup.step_seconds'));

        return response('ok', 200, ['Content-Type' => 'text/plain', 'Cache-Control' => 'no-store']);
    }
}
