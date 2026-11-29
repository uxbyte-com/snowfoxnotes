<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Times as the browser and old backups write them: milliseconds since 1970.
 *
 * Carbon reads such a value as UTC, and Eloquent stores a date's wall-clock
 * time without converting it – a UTC instance would land one or two hours
 * early. So the value is moved into the app's time zone first.
 */
final class Milliseconds
{
    public static function toDate(int $milliseconds): Carbon
    {
        return Carbon::createFromTimestampMs($milliseconds)->setTimezone((string) config('app.timezone'));
    }
}
