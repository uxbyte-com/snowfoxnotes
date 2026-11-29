<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Enums\HelpChapter;
use App\Enums\Language;
use App\Enums\Role;
use App\Livewire\Authorization\RequiresRole;
use App\Support\Locale;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * The manual: every chapter on one page, with a table of contents beside it.
 * Static content – the component exists for the shared layout and the access
 * rules; it has no actions.
 *
 * Each language has its own chapters: German in resources/views/livewire/help/,
 * English in resources/views/livewire/help/en/. A chapter without an English
 * version shows up German.
 */
#[Layout('layouts.app')]
#[RequiresRole(Role::Reader)]
final class Help extends Component
{
    public function render(): View
    {
        return view('livewire.help', [
            'chapters' => HelpChapter::cases(),
            'views' => self::chapterViews(Locale::current()),
        ])->title(__('Hilfe – Snowfox Notes'));
    }

    /** @return array<string, string> chapter => the view holding its text in this language */
    public static function chapterViews(Language $language): array
    {
        $views = [];
        foreach (HelpChapter::cases() as $chapter) {
            $translated = 'livewire.help.'.$language->value.'.'.$chapter->value;
            $views[$chapter->value] = $language !== Language::German && view()->exists($translated)
                ? $translated
                : 'livewire.help.'.$chapter->value;
        }

        return $views;
    }
}
