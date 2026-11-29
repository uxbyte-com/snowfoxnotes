#!/usr/bin/env bash
#
# Builds an upload-ready package as snowfox-notes-release.zip in the project root –
# for webspace without SSH.
#
# It contains everything the server needs: vendor/ without dev packages, the
# built assets, an .env for production and the .htaccess files that forward
# to public/ and lock everything else. The database is missing on purpose –
# it creates itself on the first request.
#
# Nothing in it belongs to one instance, so it can be published: every
# instance makes its own key (storage/app/instance-key) and its own invite
# code (storage/app/private/setup-code.txt until the first account exists).
#
# Usage:  scripts/build-release.sh
# Then:   unpack the ZIP and upload its content via FTP – or upload the ZIP and
#         unpack it in the provider's file manager.
#
# For an update: do NOT overwrite .env, database/database.sqlite and
# storage/app/ on the server (see UPDATE.txt in the ZIP) – or install it
# through the settings page.
#
# Environment: NOTES_RELEASE_VERSION overrides the version (the older
# NOTIZEN_RELEASE_VERSION still works). SKIP_CHECKS=1 skips the preflight checks.
set -euo pipefail
cd "$(dirname "$0")/.."

ROOT="$(pwd)"
ZIP="$ROOT/snowfox-notes-release.zip"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

# What the server needs at runtime – nothing else goes into the package.
INCLUDE=(
  app bootstrap config lang public routes
  database/migrations database/factories database/seeders
  resources/views resources/data resources/templates
  storage
  artisan composer.json composer.lock .env.example README.md LICENSE
)

# Built first: the checks then test exactly what goes into the package.
echo "→ Building assets"
npm run build >/dev/null
# The service worker is a separate build; without it the app has no offline mode.
test -f public/build/sw.js || { echo "public/build/sw.js is missing – the service worker build failed." >&2; exit 1; }
# Without these, scans could not be read in the browser.
test -f public/ocr/deu.traineddata.gz || { echo "public/ocr is incomplete – copying the Tesseract files failed." >&2; exit 1; }

if [ "${SKIP_CHECKS:-0}" != "1" ]; then
  echo "→ Checks (composer check, npm run check)"
  composer check >/dev/null
  npm run check >/dev/null
fi

echo "→ Collecting files"
for entry in "${INCLUDE[@]}"; do
  mkdir -p "$STAGE/$(dirname "$entry")"
  rsync -a \
    --exclude 'storage/logs/*.log' --exclude 'storage/framework/sessions/*' \
    --exclude 'storage/framework/views/*' --exclude 'storage/framework/cache/data/*' \
    --exclude 'storage/app/private/*' --exclude 'storage/app/update' \
    --exclude 'storage/app/database-stamp' --exclude 'storage/app/database.lock' \
    --exclude 'storage/app/datenbank-stand' --exclude 'storage/app/datenbank.lock' \
    --exclude 'storage/app/instance-key' --exclude 'storage/app/private/setup-code.txt' \
    --exclude 'public/hot' --exclude 'bootstrap/cache/*.php' \
    --exclude 'storage/framework/testing' \
    --exclude 'seeders/showcase' --exclude 'seeders/ShowcaseSeeder.php' \
    "$ROOT/$entry" "$STAGE/$(dirname "$entry")/"
done
cp "$ROOT/database/.gitignore" "$STAGE/database/.gitignore" 2>/dev/null || true

echo "→ Composer without dev packages"
(cd "$STAGE" && composer install --no-dev --optimize-autoloader --no-interaction --quiet)
# package:discover boots the app there, and an app without APP_KEY makes its
# instance key – it must not travel with the package.
rm -f "$STAGE/storage/app/instance-key"

# Empty directories Laravel needs.
mkdir -p "$STAGE/storage/framework/"{sessions,views,cache/data} "$STAGE/storage/logs" "$STAGE/storage/app/private" "$STAGE/bootstrap/cache"

echo "→ .env for production – without key and invite code"
# Both are made by each instance itself (app/Support/InstanceKey.php, app/Support/SetupCode.php):
# a published package would otherwise hand every instance the same.
cp "$STAGE/.env.example" "$STAGE/.env"
sed -i.bak -e "s|^APP_KEY=.*|# APP_KEY is made on the first request and kept in storage/app/instance-key.|" \
  -e "s|^APP_ENV=.*|APP_ENV=production|" -e "s|^APP_DEBUG=.*|APP_DEBUG=false|" \
  -e "s|^APP_URL=.*|# APP_URL is taken from the request – in a sub-directory too.|" \
  -e "s|^LOG_LEVEL=.*|LOG_LEVEL=warning|" "$STAGE/.env"
if grep -Eq "^(APP_KEY|NOTES_DEFAULT_INVITE_CODE)=" "$STAGE/.env"; then
  echo "The .env would carry a key or an invite code." >&2
  exit 1
fi
rm -f "$STAGE/.env.bak"

echo "→ Forwarding to public/ and locks"
cat > "$STAGE/.htaccess" <<'HTACCESS'
# Snowfox Notes – forwards everything to public/. If the web root points to public/
# anyway (better, when the provider allows it), this file is not needed.
Options -Indexes

<IfModule mod_rewrite.c>
  RewriteEngine On
  RewriteRule ^(.*)$ public/$1 [L]
</IfModule>

# Without mod_rewrite: at least serve nothing secret.
<FilesMatch "^\.env|\.sqlite|composer\.(json|lock)|artisan$|^UPDATE|^README">
  Require all denied
</FilesMatch>
HTACCESS

for dir in app bootstrap config database resources routes storage vendor; do
  printf 'Require all denied\n' > "$STAGE/$dir/.htaccess"
done

cat > "$STAGE/UPDATE.txt" <<TEXT
Snowfox Notes – Hochladen und Aktualisieren
============================================

Erstes Mal
  1. Den Inhalt dieses Ordners per FTP hochladen.
  2. Rechte auf 775 setzen für: storage/ (samt Unterordnern), bootstrap/cache/, database/
  3. https://…/public/check.php aufrufen (bzw. /check.php, wenn das Web-
     Verzeichnis auf public/ zeigt). Die Seite sagt, was fehlt.
  4. Die App aufrufen. Sie legt dabei ihren eigenen Schlüssel und Zugangscode an.
     Den Code fürs erste Konto findest du dann per FTP in
     storage/app/private/setup-code.txt – die Datei verschwindet, sobald das Konto
     steht; später unter Einstellungen → Einladungen zu ändern.
  5. Läuft die Seite über HTTPS, leitet sie ab dem ersten HTTPS-Aufruf alles
     dorthin um. Muss sie über reines HTTP erreichbar bleiben: in der .env
     NOTES_FORCE_HTTPS=false setzen.

Aktualisieren – über die Einstellungen (empfohlen)
  Einstellungen → System → Update einspielen → diese ZIP wählen → „Jetzt einspielen“.
  .env, Datenbank und Dateien bleiben unberührt; die vorige Fassung lässt sich
  zurückholen.
  Ob das auf deinem Webspace geht, sagt check.php („Updates über die Einstellungen“).

Aktualisieren – per FTP
  Alles hochladen und überschreiben – AUSSER:
    .env                        (deine Einstellungen für den Server)
    database/database.sqlite    (deine Notizen)
    storage/app/                (Bilder, Anhänge, PDFs und der Schlüssel der Instanz)

Umziehen
  storage/app/instance-key gehört zur Instanz: Ohne ihn sind gespeicherte
  API-Schlüssel, das SMTP-Passwort und die Zwei-Faktor-Anmeldungen verloren.
  Die Datenbank zieht sich beim ersten Aufruf selbst nach.
TEXT

echo "→ Version and manifest"
# Version: date, time, git revision – "+" means: with uncommitted changes.
RELEASE_VERSION="${NOTES_RELEASE_VERSION:-${NOTIZEN_RELEASE_VERSION:-}}"
if [ -z "$RELEASE_VERSION" ]; then
  RELEASE_VERSION="$(date +%Y-%m-%d.%H%M)-$(git rev-parse --short HEAD 2>/dev/null || echo no-git)"
  git diff --quiet HEAD 2>/dev/null || RELEASE_VERSION="$RELEASE_VERSION+"
fi
php "$ROOT/artisan" release:manifest "$STAGE" "$RELEASE_VERSION"

# Packed including the hidden files (.env, .htaccess). The working directory
# goes away afterwards (trap above).
for secret in storage/app/instance-key storage/app/private/setup-code.txt; do
  if [ -e "$STAGE/$secret" ]; then
    echo "$secret would be in the package." >&2
    exit 1
  fi
done
rm -f "$ZIP"
(cd "$STAGE" && zip -rqX "$ZIP" .)

echo "✓ Done: snowfox-notes-release.zip ($(du -sh "$ZIP" | cut -f1))"
# Instances learn of it through the update feed (config/notes.php): the tag is the version.
echo "  Publish: gh release create $RELEASE_VERSION snowfox-notes-release.zip"
