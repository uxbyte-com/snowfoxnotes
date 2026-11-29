<?php

declare(strict_types=1);

namespace App\View\Composers;

use App\Services\Ocr\OcrQueue;
use App\Settings\Branding;
use App\Support\AccountPreferences;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\ComponentAttributeBag;
use Illuminate\View\View;

/**
 * What the browser needs to know before any script runs, as attributes on
 * `<html>` (resources/js/lib/dom-contract.ts: HtmlData): the app root, the
 * account's role, whether it may use the AI, how many PDFs wait for text, and
 * the preferences that follow the account.
 */
final readonly class ClientBootstrap
{
    public function __construct(private OcrQueue $ocr, private Branding $branding) {}

    public function compose(View $view): void
    {
        $user = Auth::user();
        $attributes = [
            'data-base' => rtrim(url('/'), '/'),
            'data-theme' => 'light',
            // How the instance presents itself – the sign-in page too (App\Settings\Branding).
            'data-brand-name' => e($this->branding->name()),
            'data-brand-accent' => $this->branding->accent(),
        ];
        if (($logo = $this->branding->logoUrl()) !== null) {
            $attributes['data-brand-logo'] = $logo;
        }
        if ($user !== null) {
            $attributes += [
                'data-role' => $user->role->value,
                // Whose offline data lies on the device – another account's is wiped first (resources/js/offline/device-data.ts).
                'data-account' => (string) $user->getAuthIdentifier(),
                'data-ai' => $user->can('ai') ? '1' : '0',
                'data-pdf-text' => $user->canWrite() && $this->ocr->hasWork() ? '1' : '0',
                // Read by the start script before the first paint (layouts/partials/theme-boot) and by stores/prefs.ts.
                // Encoded here: the attribute bag would only put a backslash before the JSON's quotes.
                'data-prefs' => e((string) json_encode((object) AccountPreferences::sanitize($user->preferences ?? []))),
            ];
        }
        $view->with('htmlAttributes', new ComponentAttributeBag($attributes));
    }
}
