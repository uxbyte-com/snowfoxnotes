{{--
    A group of settings: heading and a sentence above, the rows in one card,
    an optional note below. Slots: `actions` sits to the right of the heading,
    `footer` below the card. `padded` gives the card an inner margin – for
    content that is not made of rows, such as the list of accounts.
--}}
@props(['title' => null, 'description' => null, 'padded' => false])
<section {{ $attributes->class('settings-section') }}>
    @if ($title || isset($actions))
        <div class="settings-section__head">
            <div class="settings-section__titles">
                @if ($title)
                    <h3 class="settings-section__title">{{ $title }}</h3>
                @endif
                @if ($description)
                    <p class="settings-section__description">{{ $description }}</p>
                @endif
            </div>
            @isset($actions)
                <div class="settings-section__actions">{{ $actions }}</div>
            @endisset
        </div>
    @endif
    <div @class(['settings-section__card', 'settings-section__card--padded' => $padded])>
        {{ $slot }}
    </div>
    @isset($footer)
        <p class="settings-section__footer">{{ $footer }}</p>
    @endisset
</section>
