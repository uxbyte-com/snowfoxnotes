<?php

declare(strict_types=1);

use App\Enums\FolderAudience;
use App\Enums\SettingKey;
use App\Mail\Reminder;
use App\Models\Folder;
use App\Models\Mention;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\Access\FolderAccess;
use App\Services\Clock;
use App\Services\Notes\Mentions;
use App\Services\Notes\Notes;
use App\Services\Push\Vapid;
use App\Services\Reminders\Reminders;
use App\Settings\InstanceSettings;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/*
 * The morning reminder: once a day at the chosen time, what is due today –
 * by mail and as an empty push message that makes the device ask what to show.
 */

beforeEach(function (): void {
    $this->travelTo(now()->setDate(2026, 11, 4)->setTime(6, 0));
    $this->signIn();
    $this->user->forceFill(['email' => 'dennis@example.org', 'email_verified_at' => now(), 'preferences' => ['remindAt' => '07:30']])->save();
    config(['mail.default' => 'smtp']);
    Mail::fake();
});

it('reminds once a day at the chosen time – with what is due today, as the account sees it', function (): void {
    app(Notes::class)->create(null, 'Projekt', "- [ ] Angebot schicken >2026-11-04\n- [x] Erledigt >2026-11-04\n- [ ] Alt >2026-11-01\n- [ ] Morgen >2026-11-05");
    app(Notes::class)->create(null, 'Elternabend', 'Um acht', date: '2026-11-04');
    // A private folder of someone else – its task is none of this account's business.
    $secret = Folder::factory()->create(['audience' => FolderAudience::Restricted, 'owner_id' => User::factory()->create()->id]);
    FolderAccess::unrestricted(fn () => app(Notes::class)->create($secret->id, 'Fremd', '- [ ] Nicht meins >2026-11-04'));
    app(FolderAccess::class)->forget();
    $reminders = app(Reminders::class);

    expect($reminders->sendDue())->toBe(0);
    $this->travelTo(now()->setTime(7, 30));
    expect($reminders->sendDue())->toBe(1)
        ->and($reminders->sendDue())->toBe(0);

    Mail::assertSent(Reminder::class, function (Reminder $mail): bool {
        return $mail->hasTo('dennis@example.org')
            && $mail->digest->tasks === ['Angebot schicken']
            && $mail->digest->overdue === 1
            && $mail->digest->notes === ['Elternabend']
            && $mail->digest->title() === 'Heute: 1 Aufgabe · 1 überfällig · 1 Notiz';
    });
    expect($this->user->refresh()->reminded_on?->format('Y-m-d'))->toBe('2026-11-04');
});

it('sends nothing on a day without anything – and nothing to whoever switched it off', function (): void {
    $this->travelTo(now()->setTime(8, 0));
    expect(app(Reminders::class)->sendDue())->toBe(0);
    Mail::assertNothingSent();

    $this->user->forceFill(['preferences' => [], 'reminded_on' => null])->save();
    app(Notes::class)->create(null, 'Projekt', '- [ ] Angebot schicken >2026-11-04');
    expect(app(Reminders::class)->sendDue())->toBe(0);
});

it('leaves out what the account switched off, and mail when it wants push only', function (): void {
    app(Notes::class)->create(null, 'Projekt', '- [ ] Angebot schicken >2026-11-04');
    $other = User::factory()->create(['name' => 'Uwe']);
    app(Mentions::class)->call(app(Notes::class)->create(null, 'Plan', 'Text'), $other->id, $this->user->id);

    $digest = app(Reminders::class)->digest($this->user, ['at' => '07:30', 'mail' => true, 'tasks' => false, 'notes' => true, 'inbox' => true]);
    expect($digest?->tasks)->toBe([])->and($digest?->mentions)->toBe([['from' => 'Uwe', 'title' => 'Plan']])
        ->and($digest?->view())->toBe('inbox');

    $this->user->forceFill(['preferences' => ['remindAt' => '07:30', 'remindByMail' => false]])->save();
    $this->travelTo(now()->setTime(9, 0));
    expect(app(Reminders::class)->sendDue())->toBe(1);
    Mail::assertNothingSent();
});

it('wakes every device with an empty, signed push message – and forgets the dead ones', function (): void {
    Http::fake([
        'fcm.googleapis.com/*' => Http::response('', 201),
        'updates.push.services.mozilla.com/*' => Http::response('', 410),
    ]);
    $this->post(route('push.subscribe'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc'])->assertNoContent();
    $this->post(route('push.subscribe'), ['endpoint' => 'https://updates.push.services.mozilla.com/wpush/v2/xyz'])->assertNoContent();
    $this->post(route('push.subscribe'), ['endpoint' => 'http://unsicher.example.org/x'])->assertStatus(422);
    app(Notes::class)->create(null, 'Projekt', '- [ ] Angebot schicken >2026-11-04');

    expect(app(Reminders::class)->remind($this->user))->toBe(['mail' => true, 'push' => 1]);

    Http::assertSent(function (HttpRequest $request): bool {
        if ($request->url() !== 'https://fcm.googleapis.com/fcm/send/abc') {
            return false;
        }
        // "vapid t=<header.claims.signature>, k=<public key>" – the signature checks out with the public key.
        preg_match('/^vapid t=([^.]+)\.([^.]+)\.([^,]+), k=(.+)$/', $request->header('Authorization')[0] ?? '', $parts);
        $claims = json_decode(base64_decode(strtr($parts[2] ?? '', '-_', '+/')), true);
        $raw = base64_decode(strtr($parts[3] ?? '', '-_', '+/'));
        $point = base64_decode(strtr($parts[4] ?? '', '-_', '+/'));
        $der = fn (string $n): string => "\x02".chr(strlen(ltrim($n, "\0")) + (ord(ltrim($n, "\0")[0]) > 127 ? 1 : 0)).(ord(ltrim($n, "\0")[0]) > 127 ? "\0" : '').ltrim($n, "\0");
        $signature = (fn (string $body): string => "\x30".chr(strlen($body)).$body)($der(substr($raw, 0, 32)).$der(substr($raw, 32)));
        $spki = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$point;
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki), 64, "\n").'-----END PUBLIC KEY-----';

        return $request->body() === ''
            && $request->header('TTL')[0] === '43200'
            && ($claims['aud'] ?? '') === 'https://fcm.googleapis.com'
            && openssl_verify($parts[1].'.'.$parts[2], $signature, $pem, OPENSSL_ALGO_SHA256) === 1;
    });
    expect(PushSubscription::count())->toBe(1);
});

it('tells the woken device what to show – the digest of the signed-in account', function (): void {
    $this->getJson(route('reminder.current'))->assertOk()->assertJson(['body' => 'Für heute steht nichts an.']);

    app(Notes::class)->create(null, 'Projekt', "- [ ] Angebot schicken >2026-11-04\n- [ ] Belege sammeln >2026-11-04");
    $this->getJson(route('reminder.current'))->assertOk()->assertJson([
        'title' => 'Heute: 2 Aufgaben',
        'body' => 'Angebot schicken · Belege sammeln',
        'url' => route('home', ['ansicht' => 'calendar']),
    ]);
    $this->postJson(route('reminder.test'))->assertOk()->assertJson(['empty' => false, 'mail' => true]);
});

it('ticks from outside only with the right token – reminders and backup alike', function (): void {
    $clock = app(Clock::class);
    $this->get('/takt/'.str_repeat('a', 40))->assertNotFound();

    app(Notes::class)->create(null, 'Projekt', '- [ ] Angebot schicken >2026-11-04');
    $this->travelTo(now()->setTime(7, 45));
    auth()->logout();
    $this->get(route('tick', $clock->token()))->assertOk()->assertSee('ok');

    Mail::assertSent(Reminder::class);
    expect($clock->lastTick())->toBe(now()->getTimestamp());
    $old = $clock->token();
    expect($clock->renewToken())->not->toBe($old)->and($clock->accepts($old))->toBeFalse();
});

it('keeps the time of the reminder only in a valid shape', function (): void {
    $this->postJson(route('preferences'), ['remindAt' => '25:00', 'remindTasks' => false])->assertOk()
        ->assertJson(['remindAt' => '07:30', 'remindTasks' => false]);
    $this->postJson(route('preferences'), ['remindAt' => '06:45'])->assertOk()->assertJson(['remindAt' => '06:45']);
});

it('makes the push key pair once and keeps the private half encrypted', function (): void {
    $vapid = app(Vapid::class);
    $public = $vapid->publicKey();

    expect(strlen((string) base64_decode(strtr($public, '-_', '+/'))))->toBe(65)
        ->and($vapid->publicKey())->toBe($public)
        ->and((string) app(InstanceSettings::class)->get(SettingKey::VapidPrivate))->not->toContain('PRIVATE KEY')
        ->and(Mention::count())->toBe(0);
});
