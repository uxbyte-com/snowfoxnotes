{{-- The manual: table of contents on the left, all chapters in one scrolling card on the right (resources/js/components/help-page.ts). Chapter texts per language – see App\Livewire\Help. --}}
<div class="help" x-data="helpPage">
    <aside class="help__nav">
        <header class="pane__header">
            <a href="{{ route('home') }}" class="back-button back-button--always" wire:navigate>
                <x-icon name="chevronLeft" />
                <span>{{ __('Notizen') }}</span>
            </a>
        </header>
        <h1 class="help__heading">{{ __('Hilfe') }}</h1>
        <nav class="help__toc" aria-label="{{ __('Inhalt') }}">
            @foreach ($chapters as $chapter)
                <a href="#{{ $chapter->value }}" class="help__toc-link"
                   x-bind:class="{ 'help__toc-link--on': current === @js($chapter->value) }"
                   x-on:click.prevent="jump(@js($chapter->value))">
                    <x-icon :name="$chapter->icon()" class="help__toc-icon" />
                    <span>{{ $chapter->title() }}</span>
                </a>
            @endforeach
        </nav>
    </aside>

    <main class="help__content" x-ref="content">
        <header class="pane__header help__phone-header">
            <a href="{{ route('home') }}" class="back-button back-button--always" wire:navigate>
                <x-icon name="chevronLeft" />
                <span>{{ __('Notizen') }}</span>
            </a>
        </header>

        <article class="help-article">
            <header class="help-article__intro">
                <p class="help-article__kicker">{{ __('Handbuch') }}</p>
                <h1>{{ __('So funktioniert Snowfox Notes') }}</h1>
                <p class="help-article__lead">
                    {{ __('Snowfox Notes ist deine Notiz-App auf dem eigenen Server: Ordner, Labels, ein Editor, der sich wie ein normales Textprogramm anfühlt, PDFs zum Beschreiben, ein AI-Assistant, wenn du einen möchtest – und alles auch unterwegs. Diese Seite erklärt jede Funktion der Reihe nach. Du kannst sie von vorn lesen oder über das Inhaltsverzeichnis direkt zu einem Thema springen.') }}
                </p>
            </header>

            <details class="help__toc-inline">
                <summary>{{ __('Inhalt') }}</summary>
                <ol>
                    @foreach ($chapters as $chapter)
                        <li><a href="#{{ $chapter->value }}" x-on:click.prevent="jump(@js($chapter->value))">{{ $chapter->title() }}</a></li>
                    @endforeach
                </ol>
            </details>

            @foreach ($chapters as $chapter)
                <section id="{{ $chapter->value }}" class="help-chapter" data-help-chapter>
                    <h2>
                        <x-icon :name="$chapter->icon()" class="help-chapter__icon" />
                        {{ $chapter->title() }}
                    </h2>
                    @include($views[$chapter->value])
                </section>
            @endforeach

            <footer class="help-article__end">
                {!! __('Noch eine Frage offen? Der <strong>AI-Assistant</strong> (der Funken unten rechts, falls eingeschaltet) kennt deine Notizen – und mit <kbd>⌘</kbd> <kbd>/</kbd> siehst du jederzeit alle Tastenkürzel.') !!}
                <p class="help-article__license">
                    @if ($branding->isRenamed())
                        {{ __(':name läuft mit Snowfox Notes.', ['name' => $branding->name()]) }}
                    @endif
                    {!! __('Snowfox Notes ist freie Software unter der :license.', ['license' => '<a href="https://www.gnu.org/licenses/agpl-3.0.html" target="_blank" rel="noopener noreferrer">GNU AGPL 3.0</a>']) !!}
                    <a href="{{ config('notes.source_url') }}" target="_blank" rel="noopener noreferrer">{{ __('Zum Quellcode') }}</a>
                </p>
                @include('layouts.partials.legal-links')
            </footer>
        </article>
    </main>
</div>
