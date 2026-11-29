<?php

declare(strict_types=1);
use App\Services\Update\Updater;

/*
 * Settings of this app that are not Laravel's own. The release script
 * (`php artisan release:manifest`) hard-codes `version` into the package; in
 * development it stays at its default.
 *
 * The NOTIZEN_* environment names are read as a fallback because deployed
 * .env files and older build scripts still set them.
 */
return [
    // Which build is running – date and git revision; 'dev' outside a release.
    'version' => env('NOTES_VERSION', env('NOTIZEN_VERSION', Updater::DEVELOPMENT_VERSION)),

    // Where the source code of this instance is – shown to everyone in the manual (AGPL-3.0, section 13).
    // Whoever runs a modified Snowfox points it to their own code.
    'source_url' => env('NOTES_SOURCE_URL', 'https://github.com/uxbyte-com/snowfoxnotes'),

    // Where the instance asks once a day whether a newer version is out (App\Services\Update\UpdateCheck):
    // GitHub's latest release of a repository, or any JSON with `version` and `url`. Empty switches it off.
    'update_feed' => env('NOTES_UPDATE_FEED', 'https://api.github.com/repos/uxbyte-com/snowfoxnotes/releases/latest'),

    // The marketplace of template packages in the template gallery (App\Services\Notes\TemplateCatalog):
    // a JSON list on a website, asked only when someone opens it. Empty: no catalog.
    'template_catalog' => env('NOTES_TEMPLATE_CATALOG', ''),

    'update_check' => [
        'interval_seconds' => 86400,
        // The check runs after the response, but a hanging feed should still not keep PHP busy.
        'timeout_seconds' => 5,
    ],

    // The invite code a fresh instance starts with until an admin rotates it. Unset, every
    // instance draws its own; for the first account it waits in storage/app/private/setup-code.txt (App\Support\SetupCode).
    'default_invite_code' => env('NOTES_DEFAULT_INVITE_CODE'),

    // In production: redirect to HTTPS and send HSTS once HTTPS has been seen working (App\Http\Middleware\ForceHttps).
    'force_https' => (bool) env('NOTES_FORCE_HTTPS', true),

    // Proxies in front of the app whose X-Forwarded-For is believed – addresses or ranges, comma separated
    // (App\Http\Middleware\TrustProxies). Empty: the visitor's address is the one the connection comes from.
    'trusted_proxies' => env('NOTES_TRUSTED_PROXIES', ''),

    // Requests the server sends on its own (App\Support\Network\OutboundAddress). Link-local addresses – the cloud
    // metadata service among them – are never reached. Loopback and private networks are, for an own AI server, a
    // WebDAV folder or a mail server at home; whoever hosts Snowfox for others switches that off.
    'outbound' => [
        'private_networks' => (bool) env('NOTES_ALLOW_PRIVATE_NETWORKS', true),
    ],

    'files' => [
        'disk' => env('NOTES_FILES_DISK', 'local'),
        'directory' => 'files',
        // Upper bound per file.
        'max_bytes' => 1024 * 1024 * 1024,
        // Keep this much disk free – a full disk also takes the database down.
        'disk_reserve_bytes' => 50 * 1024 * 1024,
        // Files younger than this are never pruned: their reference may still sit unsaved in an editor.
        'prune_grace_minutes' => 60,
    ],

    'ocr' => [
        // Pages per request – small enough for the tight time limits of shared hosting.
        'batch_pages' => 30,
        // Mistral accepts no larger documents.
        'max_bytes' => 50 * 1024 * 1024,
        // Requests to Mistral a file may leave unfinished before it counts as failed.
        'max_attempts' => 3,
        // What a browser may hand in at once, and what it may claim at all.
        'pages_per_request' => 25,
        'max_page_chars' => 200_000,
        'max_pages' => 20_000,
        // How long recognition rests after a provider-side failure …
        'pause_on_error_seconds' => 300,
        // … and after the provider rejected the key – until a new one arrives.
        'pause_on_bad_key_seconds' => 86400,
        // Two tabs, one worker: the lock a recognition step holds.
        'lock_seconds' => 300,
    ],

    // Notes from other apps (App\Services\Import\Importer).
    'import' => [
        // Working directories – the state between steps and what an export needs unpacked.
        'directory' => storage_path('app/imports'),
        // How long one step imports – well below the time limits of shared hosting.
        'step_seconds' => 8,
        'max_notes' => 20000,
        // An import nobody finished is cleared away after this.
        'keep_hours' => 24,
    ],

    // The automatic backup of the whole instance (App\Services\Backup\AutoBackup).
    'backup' => [
        // Where the archives lie – private, never served by the web server.
        'directory' => storage_path('app/private/backups'),
        // How long one step writes – well below the time limits of shared hosting.
        'step_seconds' => 8,
        // After a failed attempt, the next one waits this long instead of trying on every visit.
        'retry_seconds' => 3600,
    ],

    'trash' => [
        // The trash is purged at most this often.
        'purge_interval_seconds' => 3600,
    ],

    'versions' => [
        'max_per_note' => 25,
        // Quiet time between two snapshots of the same note.
        'quiet_seconds' => 180,
        // A change of at least this share of the text counts as large and is snapshotted at once.
        'large_change_ratio' => 0.25,
    ],
];
