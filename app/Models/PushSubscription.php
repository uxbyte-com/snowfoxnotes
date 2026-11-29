<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A device that gets push messages for an account (App\Services\Push\PushSender).
 * Only the push service's address is kept: the messages carry no content –
 * the device fetches what to show from this server (App\Http\Controllers\ReminderController).
 *
 * @property int $id
 * @property int $user_id
 * @property string $endpoint
 * @property string $endpoint_hash
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'endpoint', 'endpoint_hash'])]
class PushSubscription extends Model
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The push services of the browsers – Chrome, Edge and most others go
     * through Google, Firefox through Mozilla, Safari through Apple, Edge on
     * Windows through Microsoft. A subscription to anywhere else is none:
     * any account may subscribe, and the server sends to the address.
     */
    private const PUSH_SERVICES = [
        'fcm.googleapis.com',
        'android.googleapis.com',
        'push.services.mozilla.com',
        'push.apple.com',
        'notify.windows.com',
    ];

    public static function isPushService(string $endpoint): bool
    {
        if (! str_starts_with($endpoint, 'https://')) {
            return false;
        }
        $host = strtolower((string) parse_url($endpoint, PHP_URL_HOST));
        foreach (self::PUSH_SERVICES as $service) {
            if ($host === $service || str_ends_with($host, '.'.$service)) {
                return true;
            }
        }

        return false;
    }

    public static function hashOf(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }
}
