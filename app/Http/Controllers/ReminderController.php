<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Models\User;
use App\Services\Reminders\Reminders;
use App\Settings\Branding;
use App\Support\AccountPreferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The morning reminder seen from a device: what a push message should show
 * (the message itself is empty – resources/js/sw.ts asks here), switching
 * push on and off for this device, and trying the reminder out.
 */
final class ReminderController extends Controller
{
    /** What the notification says right now – for the service worker woken by a push message. */
    public function current(Request $request, Reminders $reminders, Branding $branding): JsonResponse
    {
        $user = $this->user($request);
        $digest = $reminders->digest($user, AccountPreferences::reminder($user->preferences ?? [])
            ?? ['at' => '', 'mail' => false, 'tasks' => true, 'notes' => true, 'inbox' => true]);

        return response()->json($digest === null
            ? ['title' => $branding->name(), 'body' => __('Für heute steht nichts an.'), 'url' => route('home', ['ansicht' => 'calendar'])]
            : ['title' => $digest->title(), 'body' => $digest->summary(), 'url' => route('home', ['ansicht' => $digest->view()])],
        )->header('Cache-Control', 'no-store');
    }

    /** This device gets push messages from now on. */
    public function subscribe(Request $request): Response
    {
        $endpoint = (string) $request->input('endpoint');
        // Any account may subscribe – so the address must lead to a push service, nowhere else (no SSRF through push).
        abort_if(! PushSubscription::isPushService($endpoint) || strlen($endpoint) > 2000, 422);
        // A device that changed hands (signed out, someone else in) belongs to whoever subscribed last.
        PushSubscription::updateOrCreate(
            ['endpoint_hash' => PushSubscription::hashOf($endpoint)],
            ['endpoint' => $endpoint, 'user_id' => $this->user($request)->id],
        );

        return response()->noContent();
    }

    public function unsubscribe(Request $request): Response
    {
        $this->user($request)->pushSubscriptions()
            ->where('endpoint_hash', PushSubscription::hashOf((string) $request->input('endpoint')))->delete();

        return response()->noContent();
    }

    /** "Jetzt ausprobieren": the reminder right away, whatever the time. */
    public function test(Request $request, Reminders $reminders): JsonResponse
    {
        $user = $this->user($request);
        $sent = $reminders->remind($user, AccountPreferences::reminder($user->preferences ?? []));

        return response()->json($sent === null ? ['empty' => true] : ['empty' => false, ...$sent]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
