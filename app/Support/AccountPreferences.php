<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Language;
use App\Models\Folder;
use App\Settings\Branding;

/**
 * Preferences that belong to the account, not the device: they follow the
 * person to every browser. The browser keeps a copy and is the one that
 * applies them (resources/js/stores/prefs.ts, ACCOUNT_KEYS) – the server
 * stores them, hands them to the page before the first paint and uses some of
 * them itself: where the workspace starts, where new notes go, the first day
 * of the calendar's weeks and the template of a daily note.
 *
 * Only known keys with known values get in; anything else is dropped. What
 * depends on the screen – text size, the PDF column, gestures – stays on the
 * device.
 */
final class AccountPreferences
{
    /**
     * Choices with a fixed set of values – the same lists as in resources/js/lib.
     * The accents come from resources/data/accents.json (Branding::palette()).
     *
     * @var array<string, list<string>>
     */
    private const CHOICES = [
        'theme' => ['system', 'light', 'dark'],
        'typeface' => ['system', 'atkinson', 'lexend', 'opendyslexic', 'literata'],
        'lineWidth' => ['narrow', 'medium', 'wide'],
        'leading' => ['normal', 'relaxed', 'loose'],
        'contrast' => ['system', 'more'],
        'motion' => ['system', 'reduce'],
        // The first column of the calendar.
        'weekStart' => ['monday', 'sunday'],
    ];

    /**
     * `synced`: the account has stored its choices once. From then on a key
     * that is missing means "the default" – also the instance's accent – and
     * no longer "whatever the device has".
     */
    private const SWITCHES = ['underlineLinks', 'tourDone', 'listPreview', 'spellcheck', 'synced', ...self::REMINDER_SWITCHES];

    /** What the morning reminder covers and whether it comes by mail – each on unless switched off. */
    private const REMINDER_SWITCHES = ['remindByMail', 'remindTasks', 'remindNotes', 'remindInbox'];

    /** Views the workspace may start with; `folder:ID` is checked against the folders when used. */
    private const START_VIEWS = ['all', 'pinned', 'inbox', 'calendar'];

    /**
     * Rows of the sidebar that can be hidden (`sidebarHidden`, space-separated) – the browser hides them
     * before the first paint. "Alle Notizen" and the trash always stay: the way back to everything.
     */
    public const SIDEBAR_ROWS = ['inbox', 'pinned', 'calendar', 'templates', 'media', 'offline'];

    /**
     * Keeps what is known and valid.
     *
     * @param  array<mixed>  $input
     * @return array<string, string|bool>
     */
    public static function sanitize(array $input): array
    {
        $clean = [];
        foreach ([...self::CHOICES, 'accent' => array_keys(Branding::palette()), 'language' => Language::codes()] as $key => $values) {
            if (isset($input[$key]) && in_array($input[$key], $values, true)) {
                $clean[$key] = $input[$key];
            }
        }
        foreach (self::SWITCHES as $key) {
            if (isset($input[$key]) && is_bool($input[$key])) {
                $clean[$key] = $input[$key];
            }
        }
        $start = $input['startView'] ?? null;
        if (is_string($start) && (in_array($start, self::START_VIEWS, true) || (str_starts_with($start, 'folder:') && Ids::valid(substr($start, 7))))) {
            $clean['startView'] = $start;
        }
        // Null is no value but "back to the default" – PreferencesController removes the key for it.
        if (Ids::valid($input['defaultFolder'] ?? null)) {
            $clean['defaultFolder'] = $input['defaultFolder'];
        }
        // The time of the morning reminder – empty or missing: none.
        if (is_string($input['remindAt'] ?? null) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $input['remindAt']) === 1) {
            $clean['remindAt'] = $input['remindAt'];
        }
        if (Ids::valid($input['dailyTemplate'] ?? null)) {
            $clean['dailyTemplate'] = $input['dailyTemplate'];
        }
        // The latest release whose news the account has seen (resources/js/ui/whats-new.ts).
        if (is_string($input['newsSeen'] ?? null) && preg_match('/^[0-9a-z.-]{1,32}$/', $input['newsSeen']) === 1) {
            $clean['newsSeen'] = $input['newsSeen'];
        }
        if (is_string($input['sidebarHidden'] ?? null)) {
            $hidden = array_intersect(self::SIDEBAR_ROWS, preg_split('/\s+/', $input['sidebarHidden']) ?: []);
            if ($hidden !== []) {
                $clean['sidebarHidden'] = implode(' ', $hidden);
            }
        }

        return $clean;
    }

    /**
     * Where the workspace opens when the address names no view – a folder
     * that is gone falls back to "Alle Notizen".
     *
     * @param  array<string, mixed>  $preferences
     */
    public static function startView(array $preferences): string
    {
        $view = $preferences['startView'] ?? 'all';
        if (! is_string($view)) {
            return 'all';
        }
        $selection = Selection::parse($view);

        return $selection->exists() ? $selection->key() : 'all';
    }

    /**
     * The folder new notes go to when the view names none – null when unset or gone.
     *
     * @param  array<string, mixed>  $preferences
     */
    public static function defaultFolder(array $preferences): ?string
    {
        $id = $preferences['defaultFolder'] ?? null;

        return is_string($id) && Folder::whereKey($id)->exists() ? $id : null;
    }

    /**
     * The template a new daily note starts from (calendar) – null: a blank note.
     *
     * @param  array<string, mixed>  $preferences
     */
    public static function dailyTemplate(array $preferences): ?string
    {
        $id = $preferences['dailyTemplate'] ?? null;

        return Ids::valid($id) ? $id : null;
    }

    /**
     * The morning reminder – null when the account wants none.
     *
     * @param  array<string, mixed>  $preferences
     * @return array{at:string, mail:bool, tasks:bool, notes:bool, inbox:bool}|null
     */
    public static function reminder(array $preferences): ?array
    {
        $at = $preferences['remindAt'] ?? null;
        if (! is_string($at) || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $at) !== 1) {
            return null;
        }
        $on = fn (string $key): bool => ($preferences[$key] ?? true) !== false;

        return ['at' => $at, 'mail' => $on('remindByMail'), 'tasks' => $on('remindTasks'), 'notes' => $on('remindNotes'), 'inbox' => $on('remindInbox')];
    }

    /**
     * Does the calendar start its weeks on Sunday?
     *
     * @param  array<string, mixed>  $preferences
     */
    public static function sundayFirst(array $preferences): bool
    {
        return ($preferences['weekStart'] ?? 'monday') === 'sunday';
    }
}
