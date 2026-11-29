<?php

declare(strict_types=1);

namespace App\Services\Push;

use App\Models\PushSubscription;
use App\Models\User;
use App\Support\Network\OutboundAddress;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Wakes an account's devices. The message itself is empty: it only tells the
 * service worker to ask this server what to show (resources/js/sw.ts,
 * App\Http\Controllers\ReminderController). So no text ever passes through
 * the push services of Google, Apple or Mozilla, and nothing has to be
 * encrypted for them.
 */
final readonly class PushSender
{
    /** A device that is off for longer than this gets no stale morning message. */
    private const TTL_SECONDS = 43200;

    private const TIMEOUT_SECONDS = 10;

    public function __construct(private Vapid $vapid) {}

    /** @return int how many devices took the message */
    public function wake(User $user): int
    {
        $sent = 0;
        foreach ($user->pushSubscriptions()->get() as $subscription) {
            $sent += $this->send($subscription) ? 1 : 0;
        }

        return $sent;
    }

    private function send(PushSubscription $subscription): bool
    {
        // Only to a push service over https – an address of anything else is no subscription.
        if (! PushSubscription::isPushService($subscription->endpoint)) {
            $subscription->delete();

            return false;
        }
        try {
            $response = Http::withOptions(OutboundAddress::options($subscription->endpoint, false))->withHeaders([
                'Authorization' => $this->vapid->authorization($subscription->endpoint),
                'TTL' => (string) self::TTL_SECONDS,
                'Urgency' => 'normal',
            ])->timeout(self::TIMEOUT_SECONDS)->withBody('', 'application/octet-stream')->post($subscription->endpoint);
        } catch (Throwable) {
            return false;
        }
        // The device unsubscribed or the browser was reset – the address is dead for good.
        if (in_array($response->status(), [404, 410], true)) {
            $subscription->delete();

            return false;
        }

        return $response->successful();
    }
}
