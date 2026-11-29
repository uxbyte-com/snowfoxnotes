<p align="center">
  <img src="public/icon-192.png" width="96" height="96" alt="">
</p>

<h1 align="center">Snowfox Notes</h1>

<p align="center"><strong>Own your notes.</strong></p>

<p align="center">
  Eine Notiz-App für deinen eigenen Server. Sie läuft auf einfachem PHP-Webspace, ohne Datenbankserver, ohne Cron und ohne SSH.
</p>

<p align="center">
  <a href="https://snowfoxnotes.com">snowfoxnotes.com</a> · <a href="README.md">English</a> · Deutsch
</p>

![Die drei Spalten von Snowfox Notes: Seitenleiste, Notizliste und Editor](public/help/uebersicht.webp)

## Warum Snowfox

Die meisten Notiz-Apps verwahren deine Notizen für dich. Bei Snowfox bleiben vier Dinge deine:

- **Deine Daten.** Alles liegt auf deinem Server, in einer SQLite-Datei und einem Ordner mit Anhängen. Eine Sicherung ist eine einzige ZIP.
- **Dein Code.** Freie Software unter der AGPL. Du kannst sie lesen, ändern und deine eigene Fassung betreiben.
- **Dein Ausstieg.** Exportiere alles als Ordner mit Markdown-Dateien oder als ENEX. Obsidian, Notion, Joplin, Evernote und Apple Notes können lesen, was du mitnimmst.
- **Dein Aussehen.** Dein Name und Logo, neun Akzentfarben, hell und dunkel, deine Schriften, dein eigenes CSS.

Es gibt kein Tracking und kein Konto bei uns. Nach außen spricht die App nur für das, was unter [Was deinen Server verlässt](#was-deinen-server-verlässt) steht.

## Was die App kann

**Schreiben.** Ein Editor, der sich wie ein Textprogramm anfühlt und schlichtes Markdown speichert: Überschriften, Listen, Aufgaben, Tabellen, Code, Bilder, Anhänge, Mermaid-Diagramme, Verweise zwischen Notizen mit Rückverweisen, ein `/`-Menü für alle Blockarten und ein Versionsverlauf für jede Notiz.

**Ordnen und finden.** Ordner in beliebiger Tiefe, Labels, eine Volltextsuche, die auch in PDFs findet, eine Mediathek, ein Papierkorb und Sammelaktionen.

**Kalender und Aufgaben.** Monat, Woche, Tag und Agenda. Gib einer Notiz ein Datum oder einer Aufgabe direkt im Text einen Termin: `- [ ] Angebot schicken >2026-11-12`. Dazu Tagesnotizen und eine Erinnerung am Morgen per Mail oder Push.

**Lernen.** Blöcke zum Aufdecken funktionieren als Karteikarten: Die Frage bleibt sichtbar, die Antwort verdeckt, bis du klickst. Lern-Vorlagen legen die nächste Wiederholung in den Kalender.

**Vorlagen.** 23 fertige Vorlagen für Arbeit, Journaling, Lernen und Privates, auf Deutsch und Englisch. Eine Vorlage kann eine einzelne Notiz oder eine ganze Ordnerstruktur sein. Platzhalter setzen Daten ein, und mit Paketen gibst du Vorlagen weiter.

**PDFs.** Lesen, mit Stift und Marker beschreiben, Notizen je Seite festhalten. Die Suche findet, was darin steht: Dein Browser liest den Text und auch Scans, ohne dass etwas deinen Server verlässt. Wenn du möchtest, liest stattdessen Mistral die Scans.

**Zusammenarbeiten.** Die Rollen Admin, User und Leser. Ein Ordner der obersten Ebene ist für alle auf der Instanz offen, nur für dich oder für bestimmte Personen freigegeben, je mit Lese- oder Schreibrecht. Erwähnungen mit `@` landen im Posteingang.

**Unterwegs.** Installiere die App als Web-App auf Handy oder Tablet. Halte einzelne Notizen, ganze Ordner oder alles offline bereit und bearbeite ohne Verbindung. Unter Android kannst du direkt in die App teilen.

**Deine KI, wenn du eine willst.** Der AI-Assistant bleibt aus, bis ein Admin wählt, wer antwortet: OpenAI, Mistral oder ein eigener Server wie Ollama oder LM Studio, dann verlassen deine Notizen deine Hardware nicht. Er sucht, fasst zusammen, formuliert um und schlägt Änderungen vor, die erst passieren, wenn du sie übernimmst. Text, den er in eine Notiz schreibt, bleibt als KI-Text markiert, auch im Export. Oder du verbindest über das [Model Context Protocol](#deine-ki-verbinden-mcp) Claude, ChatGPT oder einen anderen Client, der dann mit den Rechten deines Kontos arbeitet. Auch MCP bleibt aus, bis ein Admin es einschaltet.

**Betrieb.** Automatische Sicherungen mit optionaler WebDAV-Kopie, Updates über die Einstellungen, Zwei-Faktor-Anmeldung und ein vollständiges Handbuch mit Screenshots in der App unter `/hilfe`.

<table>
  <tr>
    <td width="50%"><img src="public/help/kalender.webp" alt="Kalender mit Monatsansicht und den Aufgaben des gewählten Tages"></td>
    <td width="50%"><img src="public/help/aufdecken.webp" alt="Eine Sprach-Notiz mit Blöcken zum Aufdecken als Karteikarten"></td>
  </tr>
  <tr>
    <td width="50%"><img src="public/help/pdf.webp" alt="Ein PDF mit handschriftlichen Anmerkungen"></td>
    <td width="50%"><img src="public/help/dunkel.webp" alt="Die App im dunklen Erscheinungsbild"></td>
  </tr>
</table>

## Installieren

Du brauchst PHP 8.5 oder neuer mit `pdo_sqlite`, `mbstring`, `openssl` und `fileinfo`. `curl` und `zip` sind optional, aber empfohlen. Nutze HTTPS: Offline-Modus, die installierbare App und Push funktionieren nur dort.

### Auf Webspace, per FTP

1. Lade `snowfox-notes-release.zip` aus dem [neuesten Release](../../releases/latest) herunter.
2. Entpacke die ZIP und lade den Inhalt hoch. Oder lade die ZIP hoch und entpacke sie im Dateimanager deines Anbieters.
3. Mach `storage/` (mit Unterordnern), `bootstrap/cache/` und `database/` beschreibbar: `chmod 775`.
4. Öffne `https://deine-domain/public/check.php`. Die Seite sagt dir, ob PHP, Erweiterungen, Rechte und HTTPS passen. Zeigt dein Web-Verzeichnis auf `public/`, lautet die Adresse `https://deine-domain/check.php`.
5. Öffne die App. Die Datenbank legt sich beim ersten Aufruf selbst an.

Lass das Web-Verzeichnis auf `public/` zeigen, wenn dein Anbieter das erlaubt. Sonst leitet die mitgelieferte `.htaccess` alles dorthin um und sperrt den Rest.

### Das erste Konto anlegen

Beim ersten Aufruf fragt die App nach Name, Passwort und Zugangscode. Jede Instanz würfelt ihren eigenen Code und legt ihn in `storage/app/private/setup-code.txt` ab, bis das erste Konto steht. So kann ihn nur lesen, wer den Server eingerichtet hat. Mit SSH zeigt ihn auch `php artisan notes:invite-code`. Auf der Anmeldeseite steht er nie. Sonst gehörte die Instanz dem, der zuerst vorbeikommt.

Das erste Konto ist Admin. Unter Einstellungen → Einladungen legst du fest, ob andere sich mit dem Code anmelden können, unter Einstellungen → Mitglieder verwaltest du die Konten.

### Auf einem Server mit SSH

```bash
composer install --no-dev -o
npm ci && npm run build
cp .env.example .env
php artisan key:generate
```

Lass danach das Web-Verzeichnis auf `public/` zeigen. Die Migrationen laufen beim nächsten Aufruf von selbst.

## Aktualisieren

Ein Admin lädt die neue `snowfox-notes-release.zip` unter Einstellungen → System hoch. Jede Datei wird gegen das Manifest des Pakets geprüft, die App tauscht ihre Ordner, und die vorige Fassung bleibt einen Klick entfernt. Darf PHP das Programmverzeichnis nicht ändern, sagt dir das `check.php`. Dann geht das Update auch per FTP: Lade alles hoch außer `.env`, `database/database.sqlite` und `storage/app/private/`. Deine Daten bleiben in beiden Fällen unberührt.

Einmal am Tag prüft die App, ob es eine neue Fassung gibt, und zeigt Admins einen Punkt. Von selbst lädt sie nichts herunter, und Admins können die Prüfung unter Einstellungen → System abschalten.

## Einziehen und ausziehen

**Rein:** Einstellungen → Sichern und Einlesen liest einen Obsidian-Vault als ZIP (oder jeden Ordner mit Markdown-Dateien), einen Notion-Export (Markdown & CSV) und ENEX-Dateien aus Evernote. Ordner, Bilder, Anhänge, Verknüpfungen, Tags und Daten kommen mit.

**Raus:** Unter *Für andere Apps* lädt jedes schreibende Konto alles herunter, was es sieht, als Markdown-Ordner oder ENEX.

**Sichern:** Eine ZIP enthält Notizen, Ordner, Labels, Vorlagen, Versionen, Anmerkungen, erkannten PDF-Text und alle Dateien. Admins können das täglich oder wöchentlich planen, eine Anzahl Archive behalten und eine Kopie in einen WebDAV-Ordner schicken, etwa zu Nextcloud. **Nimm beim Umzug `storage/app/instance-key` mit:** Damit sind Sitzungen und gespeicherte Geheimnisse verschlüsselt.

## Deine KI verbinden (MCP)

Ein Admin schaltet den MCP-Server unter Einstellungen → MCP-Server ein. Danach verbindet jedes Konto seinen eigenen Client:

- **claude.ai und ChatGPT** melden sich über OAuth an. Trage `https://deine-domain/mcp` als eigenen Connector ein.
- **Claude Code, Claude Desktop und Cursor** nutzen einen Zugangsschlüssel aus Einstellungen → Verbindungen:

```bash
claude mcp add --transport http snowfox-notes https://deine-domain/mcp --header "Authorization: Bearer sfn_…"
```

Die KI arbeitet mit Ordnern, Labels, Notizen, PDFs, dem Kalender, Vorlagen und deinem Posteingang, und sie sieht nur, was dein Konto sieht. Ändern darf sie nur, wenn Konto und Schlüssel schreiben dürfen. Jemanden erwähnen kann sie nicht, denn das schickt einem echten Menschen eine Mitteilung.

## Was deinen Server verlässt

Nichts geht ohne einen Grund hinaus, den du abstellen kannst:

| Was | Wann | Wohin |
| --- | --- | --- |
| Gespräche mit dem AI-Assistant | Nur wenn ein Admin dafür OpenAI oder Mistral wählt | Dieser Dienst: deine Nachrichten und die Notizen, die der AI-Assistant liest |
| Diktat | Nur wenn ein Admin dafür OpenAI oder Mistral wählt | Dieser Dienst: die Aufnahme |
| PDFs mit Scan-Seiten | Nur wenn ein Admin für Scans Mistral wählt und einen Schlüssel hinterlegt; PDFs in eingeschränkten Ordnern bleiben hier, außer das ist extra erlaubt | Mistral, als ganze Datei; sie wird dort danach gelöscht |
| Update-Prüfung | Einmal am Tag, wenn ein Admin die App öffnet; abschaltbar | Der Update-Feed (`NOTES_UPDATE_FEED`) |
| Vorlagen-Katalog | Nur wenn einer eingerichtet ist und jemand ihn öffnet | Die Adresse in `NOTES_TEMPLATE_CATALOG` |
| Sicherungen | Nur wenn ein WebDAV-Ordner eingerichtet ist | Dein WebDAV-Server |
| E-Mail | Nur wenn ein Mailkonto eingerichtet ist | Dein Mailserver |
| Push-Erinnerungen | Nur auf Geräten, die sie eingeschaltet haben | Ein leeres Wecksignal über den Push-Dienst des Browsers; der Text läuft nie darüber |
| Deine Notizen über MCP | Nur wenn du einen KI-Client verbindest | Der KI-Anbieter, den du gewählt hast |

## Gut zu wissen

Lieber liest du es hier, als es später zu merken:

- **Keine Ende-zu-Ende-Verschlüsselung.** Notizen liegen als Klartext auf dem Server. Wer den Server betreibt, kann sie lesen.
- **Kein gemeinsames Live-Schreiben.** Schreiben zwei Personen im selben Moment in dieselbe Notiz, gewinnt die letzte Speicherung. Der überschriebene Text landet im Versionsverlauf, verloren geht nichts.
- **Keine nativen Apps.** Snowfox ist eine Web-App, die du auf deinem Gerät installieren kannst.
- **Update-Pakete sind nicht signiert.** Die Prüfung fängt kaputte Uploads ab, beweist aber nicht, wer ein Paket gebaut hat. Ein Admin kann auf diesem Weg beliebigen Code ausführen, vergib die Rolle also mit Bedacht.
- **Trag `APP_URL` in die `.env` ein**, mit der Adresse deiner Instanz. Daraus entstehen die Links in Mails (neues Passwort, Adresse bestätigen). Ohne sie folgen die Links der Adresse der Anfrage, und dann steht nur noch dein Webserver zwischen einem gefälschten Hostnamen und diesen Links.
- **Teilen in die App geht nur unter Android.** Apple unterstützt das für Web-Apps nicht.
- **Eine Instanz ist für eine Familie oder ein kleines Team gebaut**, nicht für Tausende Konten.
- **Der AI-Assistant ist freiwillig und kommt ohne jede Garantie.** Seine Antworten können falsch sein. Schaltet ein Admin OpenAI oder Mistral ein, gehen die Notizen, die der AI-Assistant liest, an diesen Dienst – für den Datenschutz dort ist verantwortlich, wer die Instanz betreibt, samt Vertrag zur Auftragsverarbeitung mit dem Anbieter, wo das Gesetz einen verlangt. Mit einem eigenen Server (Ollama, LM Studio …) muss das Modell Werkzeugaufrufe (tool calling) können, damit Vorschläge für Änderungen klappen.

Mehr dazu in der [Sicherheitsrichtlinie](SECURITY.de.md).

## Entwicklung

```bash
composer setup    # Installation, .env, Schlüssel, Migrationen, Build
composer dev      # Server, Vite und Log in einem Fenster
composer check    # Pint, Larastan (Stufe 8) und Pest, inklusive Browser-Tests
npm run check     # TypeScript, ESLint, Prettier und Vitest
scripts/build-release.sh   # baut snowfox-notes-release.zip
```

Node braucht es nur zum Bauen und Testen. Die Browser-Tests und die Handbuch-Bilder brauchen einmal `npx playwright install chromium`.

Gebaut mit Laravel, Livewire, Alpine, SQLite, TipTap und pdf.js. Die Arbeit macht der Server. Im Browser läuft nur, was dort laufen muss: der Editor, der PDF-Betrachter, Gesten und Menüs.

Die technische Dokumentation steht in [docs/technik.md](docs/technik.md). Die Oberflächentexte stehen deutsch im Code und sind zugleich die Übersetzungsschlüssel. Code und Kommentare sind Englisch.

### Mit Laravel Sail (Docker)

Kein PHP oder Node auf deinem Rechner? [Laravel Sail](https://laravel.com/docs/sail) lässt die App in Docker laufen, mit PHP 8.5 und [Mailpit](https://mailpit.axllent.org) für verschickte Mails. Die Datenbank bleibt SQLite.

```bash
cp .env.example .env   # dann die Zeilen im Block "Laravel Sail" einschalten
docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/app" -w /app composer:2 \
    composer install --ignore-platform-req=ext-sockets
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
touch database/database.sqlite
./vendor/bin/sail artisan migrate
./vendor/bin/sail npm ci --ignore-scripts
./vendor/bin/sail npm run dev
```

Die App läuft dann unter http://localhost:8000 (`APP_PORT`), Mailpit unter http://localhost:8025. Jeder Befehl von oben geht genauso über Sail, zum Beispiel `./vendor/bin/sail composer check`. Starte Befehle über `sail`, nicht über `docker compose exec`: Das läuft als root und hinterlässt in `storage` Dateien, die die App nicht mehr schreiben kann. Ist ein Port schon belegt, setz `APP_PORT`, `VITE_PORT` oder `FORWARD_MAILPIT_DASHBOARD_PORT` in der `.env`. `./vendor/bin/sail down` hält die Container an.

Das `Makefile` hat Abkürzungen für die alltäglichen Befehle, etwa `make run-test`, `make check` oder `make install`. `make` allein listet sie alle auf.

Du willst mithelfen? [CONTRIBUTING.md](CONTRIBUTING.md) erklärt, wie du die App aufsetzt, testest und eine Änderung einreichst (auf Englisch).

## Sicherheit

Melde Schwachstellen bitte nicht in öffentlichen Issues. [SECURITY.de.md](SECURITY.de.md) erklärt, wie du sie meldest und wie das Sicherheitsmodell aussieht.

## Lizenz

Snowfox Notes ist freie Software unter der [GNU Affero General Public License 3.0](LICENSE) oder einer späteren Fassung (`AGPL-3.0-or-later`). Nutzen, ändern und weitergeben ist erlaubt, auch gewerblich. Wer eine **veränderte** Fassung weitergibt oder anderen über das Netz anbietet, muss ihnen deren vollständigen Quellcode unter derselben Lizenz zugänglich machen.

Deshalb verlinkt das Handbuch den Quellcode. Wer eine veränderte Fassung betreibt, setzt `NOTES_SOURCE_URL` in der `.env` auf den eigenen Code.
