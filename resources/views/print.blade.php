<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $notes->count() === 1 ? $notes[0]['note']->displayTitle() : \App\Support\Format::count($notes->count(), 'Notiz', 'Notizen') }}</title>
    <style>
        @page { margin: 18mm 16mm; }
        body { font: 11pt/1.55 -apple-system, BlinkMacSystemFont, 'Segoe UI', system-ui, sans-serif; color: #1c1c1e; max-width: 720px; margin: 2em auto; padding: 0 1em; }
        article + article { break-before: page; }
        h1.title { font-size: 22pt; margin: 0 0 4px; letter-spacing: -0.02em; }
        .meta { color: #6e6e73; font-size: 9pt; margin-bottom: 18px; }
        .meta span + span::before { content: ' · '; }
        img { max-width: 100%; height: auto; }
        pre, code { font-family: ui-monospace, 'SF Mono', Menlo, monospace; font-size: 9.5pt; }
        pre { background: #f2f2f7; padding: 10px 12px; border-radius: 8px; white-space: pre-wrap; }
        blockquote { border-left: 3px solid #d1d1d6; margin-left: 0; padding-left: 12px; color: #3a3a3c; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #d1d1d6; padding: 4px 8px; text-align: left; vertical-align: top; }
        mark { background: #fff3a3; }
        .day { padding: 0 4px; border-radius: 4px; background: #e8f0fb; color: #1d5fae; white-space: nowrap; }
        li:has(> input[type=checkbox]) { list-style: none; margin-left: -1.4em; }
        a { color: inherit; }
        .hint { font: 13px system-ui; color: #6e6e73; margin-bottom: 2em; }
        @media print { .hint { display: none; } body { margin: 0; max-width: none; } }
    </style>
</head>
<body>
    <p class="hint">{{ __('Der Druckdialog öffnet sich gleich – dort „Als PDF sichern“ wählen.') }}</p>
    @foreach ($notes as $entry)
        @php $note = $entry['note']; @endphp
        <article>
            <h1 class="title">{{ trim($note->title) ?: __('Ohne Titel') }}</h1>
            <div class="meta">
                @if ($entry['path'] !== '')
                    <span>{{ $entry['path'] }}</span>
                @endif
                <span>{{ \App\Support\Format::fullDate($note->updated_at) }}</span>
                @if ($note->author)
                    <span>{{ $note->author }}</span>
                @endif
                @foreach ($note->tags() as $tag)
                    <span>#{{ $tag }}</span>
                @endforeach
            </div>
            {!! $entry['html'] !!}
        </article>
    @endforeach
    <script>
        // Print only once the images are there – otherwise they are missing from the PDF.
        window.addEventListener('load', () => setTimeout(() => window.print(), 300))
    </script>
</body>
</html>
