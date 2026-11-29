{{--
    Sets colour scheme, accent, reading settings and app icon before the first paint so nothing flashes.
    Reads what resources/js/lib/theme.ts and lib/app-icon.ts store; the keys keep their German names.

    Signed in, the account's preferences on <html data-prefs> decide (App\Support\AccountPreferences) –
    once the account has stored them (`synced`), a missing key means the default, not the device's copy.
    The default accent is the instance's (data-brand-accent), a logo of its own replaces the icon
    (data-brand-logo, App\Settings\Branding). Text size stays the device's own.
--}}
<script>
    (function () {
        var root = document.documentElement
        var base = root.dataset.base || ''
        // The stamp of each icon colour (resources/data/app-icons.json) – a changed icon must not come from the cache.
        var icons = @json(\App\Support\AppIcons::versions());
        // Both schemes of every accent (resources/data/accents.json) – the account's colour is right from the first paint.
        var palette = @json(\App\Settings\Branding::palette());
        var brandAccent = root.dataset.brandAccent || 'blue'
        var logo = root.dataset.brandLogo
        var setIcon = function (id) {
            var image = logo || base + '/favicon-' + id + '.svg?v=' + icons[id]
            root.style.setProperty('--app-icon', 'url("' + image + '")')
        }
        setIcon(brandAccent)
        try {
            var account = JSON.parse(root.dataset.prefs || '{}') || {}
            var synced = account.synced === true
            // The account's choice once it has stored its own – before that, what this device remembers.
            var from = function (key, local, fallback) {
                var value = synced ? account[key] : (account[key] !== undefined ? account[key] : local)
                return value !== undefined && value !== null ? value : fallback
            }

            var choice = from('theme', localStorage.getItem('notizen-theme') || undefined, 'system')
            var dark = choice === 'dark' || (choice !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches)
            root.dataset.theme = dark ? 'dark' : 'light'
            root.style.colorScheme = dark ? 'dark' : 'light'
            document.querySelector('meta[name="theme-color"]').setAttribute('content', dark ? '#161b22' : '#ffffff')

            var cached = JSON.parse(localStorage.getItem('notizen-accent') || 'null')
            var accentId = from('accent', cached && cached.id, brandAccent)
            var scheme = (palette[accentId] || palette[brandAccent] || palette.blue)[dark ? 'dark' : 'light']
            root.style.setProperty('--accent', scheme.accent)
            root.style.setProperty('--accent-text', scheme.accentText)
            root.style.setProperty('--accent-selection', scheme.accentSelection)
            root.style.setProperty('--accent-quiet', scheme.accentQuiet)

            // Reading and accessibility (resources/js/lib/reading.ts); `font`/`width` is the older shape.
            var reading = JSON.parse(localStorage.getItem('notizen-lesen') || 'null') || {}
            root.dataset.typeface = from('typeface', reading.typeface, 'system')
            root.dataset.font = reading.fontSize || reading.font || 'medium'
            root.dataset.width = from('lineWidth', reading.lineWidth || reading.width, 'medium')
            root.dataset.leading = from('leading', reading.leading, 'normal')
            root.dataset.contrast = from('contrast', reading.contrast, 'system')
            root.dataset.motion = from('motion', reading.motion, 'system')
            root.dataset.links = from('underlineLinks', reading.underlineLinks, false) ? 'underline' : 'plain'
            root.dataset.list = from('listPreview', undefined, true) ? 'preview' : 'compact'
            root.dataset.hide = from('sidebarHidden', undefined, '')

            // The icon wears the accent colour – unless the instance has a logo of its own.
            if (Object.prototype.hasOwnProperty.call(icons, accentId)) {
                setIcon(accentId)
                if (!logo) {
                    var stamp = '?v=' + icons[accentId]
                    document.querySelector('link[rel="apple-touch-icon"]').setAttribute('href', base + '/apple-touch-icon-' + accentId + '.png' + stamp)
                    document.querySelector('link[rel="icon"]').setAttribute('href', base + '/favicon-' + accentId + '.svg' + stamp)
                }
                document.querySelector('link[rel="manifest"]').setAttribute('href', base + '/manifest-' + accentId + '.webmanifest?v=' + icons[accentId])
            }
            var symbol = JSON.parse(localStorage.getItem('notizen-symbol') || 'null')
            if (symbol && symbol.name) {
                document.querySelector('meta[name="apple-mobile-web-app-title"]').setAttribute('content', symbol.name)
            }
        } catch (error) {
            root.dataset.theme = 'light'
        }
    })()
</script>
