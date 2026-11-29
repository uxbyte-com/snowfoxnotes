# Snowfox Notes – Technik

Wie die App gebaut ist und warum: für alle, die sie betreiben, verändern oder daran mitbauen. Was sie kann und wie man
sie installiert, steht im [README](../README.de.md).

**Server-first.** Maßgeblich ist der Server, und er rechnet selbst: Laravel, Livewire und SQLite. Im Browser läuft nur,
was dort laufen muss – der Editor (TipTap), der PDF-Betrachter, Gesten und Menüs, gebündelt mit Alpine. Wer unterwegs
etwas braucht, macht Notizen oder ganze Ordner **offline verfügbar** (siehe unten).

## Handbuch

Die App bringt ein ausführliches Handbuch mit Screenshots mit: **`/hilfe`** – erreichbar über „Hilfe“ unten in
der Seitenleiste und in den Einstellungen. Es erklärt jede Funktion, von den ersten Schritten bis zu Offline,
PDFs und Updates. Die Kapitel liegen in `resources/views/livewire/help/`, die Bilder in `public/help/`.

Die Bilder entstehen automatisch: `npm run help:screenshots` startet eine Wegwerf-Instanz mit eigener Datenbank,
füllt sie mit den Beispieldaten aus `database/seeders/ShowcaseSeeder.php`, nimmt alle Ansichten in Chromium auf
und legt sie als WebP in `public/help/` ab. Einzelne Bilder: `npm run help:screenshots -- editor suche`. Nach
Änderungen an der Oberfläche einfach neu laufen lassen – deine eigenen Daten bleiben dabei unberührt.

## Loslegen

```bash
composer setup             # composer install, .env, Schlüssel, Migrationen, npm install, Build
composer dev               # Server, Vite und Log in einem Fenster
composer check             # Pint, Larastan (Stufe 8) und Pest – inklusive Browser-Tests
composer test:browser      # nur die Browser-Tests (brauchen npm run build)
npm run check              # TypeScript, ESLint, Prettier und Vitest
scripts/build-release.sh   # hochladefertiges Paket: snowfox-notes-release.zip (prüft vorher beides)
```

Beim ersten Aufruf legst du das erste Konto an: Name, Passwort (mindestens 8
Zeichen) und der Zugangscode. Jede Instanz würfelt ihren eigenen und legt ihn,
bis das erste Konto steht, in `storage/app/private/setup-code.txt` ab – lesbar nur für
den, der den Server eingerichtet hat (FTP), oder mit `php artisan notes:invite-code`.
Auf der Anmeldeseite steht er bewusst nicht: Sonst gehörte die Instanz dem, der
zuerst vorbeikommt. Wer ihn vorgeben will, setzt `NOTES_DEFAULT_INVITE_CODE`.
Danach liegt er in der Datenbank und wird unter Einstellungen → Einladungen oder
mit `php artisan notes:invite-code --renew` geändert. Die leere Instanz bekommt
dabei einen Ordner und eine Willkommensnotiz.

Ebenso bringt ein Release-Paket keinen `APP_KEY` mit: Fehlt er in der `.env`,
legt die Instanz beim ersten Aufruf ihren eigenen in `storage/app/instance-key`
an ([InstanceKey](../app/Support/InstanceKey.php)). Mit ihm sind Sitzungen,
API-Schlüssel, das SMTP-Passwort und die Zwei-Faktor-Geheimnisse
verschlüsselt – beim Umzug mitnehmen. So enthält das Paket nichts, was nur
einer Instanz gehört, und lässt sich öffentlich verteilen. Bestehende
Installationen behalten ihren Schlüssel aus der `.env`.

Gebraucht werden PHP 8.5 oder neuer (Laravel 13 bringt Symfony 8 mit) mit `pdo_sqlite`, `mbstring`, `openssl`,
`fileinfo`, dazu `curl` für Verbindungen nach außen (etwa die Texterkennung) und `zip` zum Einlesen von
ZIP-Sicherungen. Node braucht es nur zum Bauen und Testen; für die Browser-Tests und die Handbuch-Bilder einmal
`npx playwright install chromium`.

## Auf dem eigenen Server betreiben

### Webspace per FTP, ohne SSH

```bash
scripts/build-release.sh
```

Das Skript packt nach `snowfox-notes-release.zip` alles, was der Server braucht –
`vendor/` ohne Entwicklerpakete, die gebauten Assets, eine `.env` für den
Betrieb –, aber **keine Datenbank** und keinen Schlüssel. Danach:

1. Die ZIP entpacken und den **Inhalt** hochladen (Wurzel oder Unterordner) –
   oder die ZIP hochladen und im Dateimanager des Anbieters entpacken.
2. `storage/` (mit Unterordnern), `bootstrap/cache/` und `database/`
   beschreibbar machen: `chmod 775`.
3. `…/public/check.php` aufrufen. Die Seite sagt, ob PHP, Erweiterungen, Rechte
   und HTTPS passen. Sie ist bewusst in altem PHP geschrieben und ohne
   Laravel – damit sie auch dort erklärt, wo alles andere mit einer leeren
   Seite und Fehler 500 endet.
4. Die App aufrufen. **Die Datenbank legt sich beim ersten Aufruf selbst an**
   ([PrepareDatabase](../app/Http/Middleware/PrepareDatabase.php)). Danach gibt
   `check.php` nichts mehr preis.

**Nur noch HTTPS:** Sobald die App einmal über HTTPS aufgerufen wurde, leitet
sie reine HTTP-Aufrufe dorthin um und schickt HSTS
([ForceHttps](../app/Http/Middleware/ForceHttps.php)). Erst danach – so kann es bei
Anbietern, die HTTPS vor PHP stillschweigend beenden, keine Endlosschleife
geben. Abschalten mit `NOTES_FORCE_HTTPS=false` in der `.env`.

Am besten zeigt das Web-Verzeichnis direkt auf `public/`. Geht das beim
Anbieter nicht, leitet die `.htaccess` in der Wurzel alles dorthin um. Fehlt
`mod_rewrite`, sperren `.htaccess`-Dateien in jedem Unterordner und eine Regel
für `.env` und `*.sqlite` wenigstens das Geheime.

**Aktualisieren über die Einstellungen:** Einstellungen → System →
*Update einspielen* → die neue `snowfox-notes-release.zip` wählen → *Jetzt einspielen*.
Das braucht einmalig eine Fassung mit diesem Knopf (per FTP) und einen
Webspace, auf dem PHP das Programmverzeichnis ändern darf – `check.php` sagt,
ob das zutrifft. Siehe [Updates über die Einstellungen](#updates-über-die-einstellungen).

**Aktualisieren per FTP:** alles hochladen und überschreiben – außer `.env`,
`database/database.sqlite` und `storage/app/private/` (die Dateien). Neue
Migrationen laufen beim nächsten Aufruf von selbst, einmal; eine kleine Datei
merkt sich, zu welchem Stand die Datenbank passt. Das steht auch in
`UPDATE.txt` in der ZIP.

### Updates über die Einstellungen

Unter Einstellungen → System spielen Admins die ZIP aus `scripts/build-release.sh`
ein. Die Pakete sind **nicht signiert**: Wer Admin ist, kann damit beliebigen
PHP-Code auf den Server bringen. Vergib die Admin-Rolle entsprechend sparsam.

- `php artisan release:manifest` (vom Build-Skript aufgerufen) schreibt die
  Fassung in `config/notes.php` und legt `UPDATE-MANIFEST.json` ins Paket:
  jede Datei mit SHA-256.
- Abgelehnt wird, was kein solches Manifest hat, eine veränderte, fehlende
  oder zusätzliche Datei enthält oder aus dem Programmordner hinausschreiben
  will – das fängt kaputte oder abgebrochene Uploads ab.
- Ältere, noch signierte Pakete lassen sich weiter einspielen; ihre
  `UPDATE-SIGNATUR` wird ignoriert.

Hochgeladen wird stückweise wie bei großen Anhängen. Der [Updater](../app/Services/Update/Updater.php)
entpackt nach `storage/app/update/staged`, prüft jede Datei und tauscht dann die
Programmordner per Umbenennen – erst am Ende der Anfrage, damit Laravel nicht
mitten in einer Antwort zwischen zwei Fassungen wechselt. Die bisherige
Fassung liegt danach in `storage/app/update/previous` und kommt mit *Zurück zu …*
wieder. `.env`, Datenbank und `storage/` werden nie angefasst; neue
Migrationen laufen beim nächsten Aufruf von selbst.

Das Paket selbst wird nach der Prüfung gelöscht und nie ausgeliefert – es
trägt eine `.env` für Neuinstallationen. Die Fassung steht in den
Einstellungen; im Entwicklungsstand heißt sie „Entwicklung“ und lässt sich
nicht über die Einstellungen aktualisieren.

### Hinweis auf neue Fassungen

[UpdateCheck](../app/Services/Update/UpdateCheck.php) fragt höchstens einmal am Tag
nach der neuesten Fassung – ohne Cron: wenn ein Admin die App öffnet, nach der
Antwort. Ist sie neuer als die laufende (verglichen am Zeitstempel der
Fassung), sehen Admins einen Punkt an *Einstellungen* und unter System einen
Link zum Download. Heruntergeladen oder eingespielt wird nichts von selbst,
solange die Pakete nicht signiert sind. Entwicklungsfassungen fragen nicht von
selbst.

- Quelle ist `NOTES_UPDATE_FEED`, standardmäßig das neueste GitHub-Release
  dieses Repositorys (`…/releases/latest`): Der Tag ist die Fassung, so wie
  `scripts/build-release.sh` sie ausgibt (ein führendes `v` ist erlaubt).
  Ebenso geht jedes JSON mit `version` und `url`. Leer schaltet es ganz ab –
  wer eine eigene Fassung verteilt, zeigt auf den eigenen Feed.
- Admins schalten es unter Einstellungen → System ab. Gesendet wird nur, was
  jede Anfrage trägt (Adresse des Servers, `User-Agent: Snowfox-Notes`).
- Angenommen werden nur https-Links und Fassungen aus Buchstaben, Ziffern und
  `.+_-`.

### Server mit SSH

Ganz gewöhnlich: `composer install --no-dev -o`, `npm ci && npm run build`,
`.env` anlegen, `php artisan key:generate`, Docroot auf `public/`. Migrationen
laufen auch hier von selbst; `php artisan migrate --force` schadet nicht.

### KI-Apps verbinden (MCP)

Unter `POST /mcp` spricht die App das [Model Context Protocol](https://modelcontextprotocol.io) (Streamable HTTP,
JSON-Antworten, ohne Sitzung). Ein Admin schaltet es unter Einstellungen → MCP-Server ein. Verbunden wird auf zwei Wegen:

- **OAuth 2.1** für claude.ai und ChatGPT: Metadaten nach RFC 9728/8414 unter `/.well-known/…`, Selbstregistrierung
  (RFC 7591) unter `/oauth/register`, Zustimmung unter `/oauth/authorize`, Tokens mit PKCE (S256) unter `/oauth/token`
  – eine Stunde gültig, erneuerbar 90 Tage ([OAuthServer](../app/Services/Mcp/OAuthServer.php)). Jede offene
  Zustimmungsseite trägt ihren eigenen Schlüssel; Fehler zeigt die Seite selbst an, statt zur App zurückzuleiten
  (sonst wäre sie eine offene Weiterleitung). Jede Registrierung räumt auf: abgelaufene Codes, Verbindungen ohne
  gültige Erneuerung und Registrierungen, mit denen sich binnen eines Tages niemand verbunden hat.
- **Zugangsschlüssel** für Claude Code, Claude Desktop, Cursor: unter Einstellungen → Verbindungen
  (`Authorization: Bearer sfn_…`).

Gespeichert wird nur der SHA-256 jedes Schlüssels. Die KI arbeitet mit den Werkzeugen aus [ToolRegistry](../app/Services/Assistant/ToolRegistry.php)
und den Rechten des Kontos – Ordner, Labels, Notizen, PDFs, Kalender, Vorlagen (`listTemplates`, `useTemplate`) und
der eigene Posteingang (`listInbox`, nur lesend). Jemanden erwähnen kann sie bewusst nicht: Das schickt einer echten
Person eine Mitteilung, und das soll ein Mensch auslösen. Ändern darf sie nur, wenn Konto **und** Schlüssel schreiben dürfen. Begrenzt auf 120
Aufrufe je Minute und Konto. Siehe [McpServer](../app/Services/Mcp/McpServer.php).

```bash
claude mcp add --transport http snowfox-notes https://notizen.example.org/mcp --header "Authorization: Bearer sfn_…"
```

### Der AI-Assistant

Der Chat unten rechts, „Mit KI bearbeiten“ und die Diagramm-Hilfe. Jede Instanz startet mit dem AI-Assistant **aus**:
Erst wenn ein Admin unter Einstellungen → AI-Assistant einen Dienst wählt, erscheinen Funken, Chat und KI-Menüs – auch
für Admins. Die Freigabe steckt an einer Stelle, im Gate `ai` (Dienst gewählt, erreichbar, Modell bekannt
**und** das Konto darf KI nutzen); Routen, Livewire-Aktionen mit `#[RequiresAi]` und `data-ai` am `<html>` fragen
alle dieses Gate.

- **Dienste**: OpenAI, Mistral oder ein eigener Server. Alle drei sprechen die OpenAI-Schnittstelle
  (`/chat/completions`, `/audio/transcriptions`, `/models`), deshalb gibt es nur einen Client
  ([AiClient](../app/Services/Ai/AiClient.php)). Für den eigenen Server (Ollama, LM Studio, LocalAI, vLLM) trägt ein
  Admin die Adresse ein, ein Schlüssel ist freiwillig. OpenAI bekommt die Höchstzahl der Tokens als
  `max_completion_tokens`, die anderen als `max_tokens`. Werkzeugaufrufe ohne `index` (Mistral, manche eigenen
  Server) ordnet [ChatStream](../app/Services/Ai/ChatStream.php) nach ihrer Kennung.
- **Modelle** sind freie Namen. Leer heißt: die Voreinstellung des Dienstes aus
  [AiProvider](../app/Enums/AiProvider.php) – die gibt es nur bei Mistral, dessen `-latest`-Namen dem neuesten
  Modell folgen. OpenAI benennt seine Modelle alle paar Monate um; dort wählt der Admin, sonst bleibt der
  AI-Assistant aus. Der Test eines Zugangs fragt `/models` ab (kostet nichts) und füllt damit die Vorschläge.
- **Diktat** wählt seinen Dienst getrennt vom Chat. Der Mistral-Schlüssel ist derselbe wie für die Texterkennung.
- **Kennzeichnung** (KI-Verordnung, Art. 50): Der Chat nennt oben Dienst und Modell und sagt im leeren Zustand, dass
  eine KI antwortet und wohin die Daten gehen. Schreibt der AI-Assistant in eine Notiz – Werkzeug `createNote`,
  `appendToNote`, `updateNote` mit Text, eine Zusammenfassung, ein übernommener Vorschlag aus „Mit KI bearbeiten“ oder
  ein erzeugtes Diagramm –, setzt [Notes::markAiText](../app/Services/Notes/Notes.php) `notes.ai_text_at`. Die
  Markierung bleibt, auch wenn später jemand den Text überarbeitet. Sie reist mit: Markdown-Export
  `ai_generated: true` im Kopf (der eigene Import liest es zurück), ENEX `<application-data key="ai-generated">`,
  ZIP-Sicherung `aiTextAt`. Titel- und Label-Vorschläge zählen als Bearbeitungshilfe und markieren nicht.

Wer auf einer Instanz mit dem früheren DeepSeek-Assistenten aktualisiert, verliert den DeepSeek-Schlüssel
(Migration `choose_ai_services`); der AI-Assistant bleibt aus, bis ein Admin einen neuen Dienst wählt. Ein
hinterlegter OpenAI-Schlüssel hält das Diktat am Laufen.

### Anfragen des Servers (Schutz vor SSRF)

Wo jemand eine Adresse eintragen kann, die der Server dann selbst aufruft, prüft
[OutboundAddress](../app/Support/Network/OutboundAddress.php) sie vorher: der eigene KI-Server, der WebDAV-Ordner
für Sicherungen, der SMTP-Server, der Vorlagen-Katalog und – von jedem Konto aus – die Adresse für Push-Nachrichten.

- **Nie** erreichbar sind link-lokale Adressen (`169.254.0.0/16`, `fe80::/10` – darunter der Metadaten-Dienst jedes
  Cloud-Hosters), `0.0.0.0/8`, Multicast und reservierte Bereiche.
- **Loopback und private Netze** (`127.0.0.0/8`, `10/8`, `172.16/12`, `192.168/16`, `100.64/10`, `::1`, `fc00::/7`)
  sind erlaubt, solange `NOTES_ALLOW_PRIVATE_NETWORKS` an ist (Standard) – auf dem eigenen Server liegen dort Ollama,
  die Nextcloud zu Hause oder der Mailserver. Wer Snowfox für andere betreibt, schaltet es aus.
- **Push-Nachrichten** gehen nur an die Push-Dienste der Browser (Google, Mozilla, Apple, Microsoft), und nur an
  öffentliche Adressen; **Downloads aus einem Vorlagen-Katalog** nur an öffentliche Adressen.
- Jeder Name wird aufgelöst, jede seiner Adressen geprüft. Die Anfrage geht dann genau an die geprüfte Adresse
  (`CURLOPT_RESOLVE`) und folgt keiner Weiterleitung – sonst ließe sich die Prüfung per DNS-Rebinding oder 302
  umgehen. Beim SMTP-Server wird der Name vor jeder Verbindung geprüft.

OpenAI, Mistral und der Update-Feed sind feste Adressen beziehungsweise stehen in der `.env`; sie laufen ohne diese
Prüfung. Gegen Admins schützt das alles nur begrenzt: Wer Update-Pakete einspielen darf, kann ohnehin Code ausführen.

### Konten und Rollen

Jedes Konto hat eine Rolle:

| Rolle | Darf |
| --- | --- |
| **Admin** | alles – auch Konten anlegen, bearbeiten und entfernen, Rollen vergeben, Mistral-Schlüssel, Updates, Papierkorbfrist, Aufräumen, alte Sicherungen einlesen |
| **User** | Notizen, Ordner, Labels, PDFs anlegen und ändern, Markdown einlesen, ZIP-Sicherung laden – aber nichts verwalten |
| **Leser** | lesen, suchen, offline bereithalten, einzelne Notizen sichern und drucken |

Verwaltet wird unter **Einstellungen → Mitglieder** (nur für Admins). Das
erste Konto einer Instanz ist immer Admin; beim Update auf diese Fassung wird
das älteste Konto Admin, alle anderen werden User. Den letzten Admin kann
niemand entfernen oder herabstufen. Wer sich mit dem Zugangscode selbst ein
Konto anlegt, wird Leser – einstellbar auf „User“ oder „Aus“.

Entschieden wird auf dem Server
([LivewireAccessControl](../app/Livewire/Authorization/LivewireAccessControl.php)):
In Livewire ist jede Methode und jedes Feld zunächst nur für schreibende Rollen
offen; für Leser freigegeben wird mit `#[Allow(Role::Reader)]`, Verwaltung
verlangt `#[RequiresRole(Role::Admin)]`. Schreibende Routen
verlangen `can:write`. Neue Funktionen sind damit für Leser gesperrt, bis sie
ausdrücklich freigegeben werden.

### Freigaben: wer welchen Ordner sieht

Ein Ordner der obersten Ebene ist **für alle** (wie bisher) oder **eingeschränkt**: dann sehen ihn nur sein
Eigentümer und die Personen in `folder_shares`, je mit Lese- oder Schreibrecht – Admins nicht. Unterordner und Notizen
erben das ihres obersten Ordners; Notizen außerhalb jedes Ordners sind für alle. Eingestellt wird im Ordnermenü unter
*Freigabe …* ([FolderSharingDialog](../app/Livewire/FolderSharingDialog.php)). Entscheiden darf der Eigentümer, bei
Ordnern ohne Eigentümer ein Admin; beim Update gehören die vorhandenen Ordner dem ersten Konto.

Die Regeln stehen an **einer** Stelle ([FolderAccess](../app/Services/Access/FolderAccess.php)). Jede Frage hat genau
einen Ort, an dem sie gestellt wird: die **Rolle** über Gates und Livewire-Attribute (siehe oben), das **Lesen** über
Scopes, das **Schreiben** über Policies:

- **Lesen:** globale Scopes an `Note`, `Folder` und `Label` ([app/Models/Scopes/](../app/Models/Scopes/)) lassen weg,
  was das angemeldete Konto nicht sehen darf – für jede Abfrage, ob Liste, Suche, MCP, Offline-Paket,
  Posteingang oder Sicherung. Dateien privater Notizen liefert `/files/{id}` anderen nicht aus, die Mediathek zeigt
  sie nicht.
- **Schreiben:** [NotePolicy](../app/Policies/NotePolicy.php) und [FolderPolicy](../app/Policies/FolderPolicy.php). Gefragt
  wird dort, wo die Änderung passiert: Jede öffentliche Methode von [Notes](../app/Services/Notes/Notes.php) und
  [Folders](../app/Services/Notes/Folders.php) beginnt mit `$this->authorize(…)`, egal ob Editor, MCP oder
  Offline-Gerät sie aufruft – ein Test scheitert, wenn eine neue Methode das nicht tut. Fehlt das Recht, endet es in
  `AccessDenied`, das Oberfläche und MCP in einen Satz übersetzen. Labels ändern sich nur an Notizen mit
  Schreibrecht. Sammelaktionen prüfen vorab alle gewählten Notizen und ändern sonst gar nichts. Offline Geschriebenes
  für eine Notiz, die inzwischen nur noch lesbar ist, landet als Version in ihrer Geschichte. Sortieren innerhalb
  eines Ordners fragt niemanden – das ist die Sache jedes Einzelnen.
- **Hausmeister** – Papierkorbfrist, verwaiste Dateien, Suchindex, Texterkennung, Einlesen alter Sicherungen – laufen
  in `FolderAccess::unrestricted()`; sonst hielte das Aufräumen für jemand anderen die Bilder privater Notizen für
  unbenutzt.

**Sicherungen** enthalten, was die Person sieht, die sie herunterlädt. Admins können unter Einstellungen → Sichern
und Einlesen zusätzlich die **ganze Instanz** sichern (`GET /backup/instanz`) – mit allen privaten Ordnern. Jede
vollständige Sicherung wird mit Zeitpunkt und Namen vermerkt und dort angezeigt; der Freigabe-Dialog sagt das offen.

Solange kein Ordner eingeschränkt ist, wird nichts gefiltert. Beim Verschieben behält ein Unterordner, der nach oben
kommt, die Freigabe seines alten obersten Ordners; ein Ordner, der hineingeschoben wird, nimmt die des neuen. Wird ein
Konto entfernt, gehen Ordner, die nur es sah, mit; geteilte gehen an eine Person, mit der sie geteilt sind.

### E-Mail, vergessene Passwörter, Konto löschen

Eine **E-Mail-Adresse** ist freiwillig (Einstellungen → Konto, oder beim Anlegen des Kontos). Gespeichert wird sie
klein geschrieben, angemeldet wird mit Name **oder** Adresse. Eine neue Adresse bekommt einen signierten Link zum
Bestätigen (48 Stunden). Nur an **bestätigte** Adressen gehen Links für ein neues Passwort – ein Tippfehler darf das
Konto niemand Fremdem in die Hand geben ([EmailAddresses](../app/Services/EmailAddresses.php)). Eine unbestätigte
Adresse hält nichts fest: Wer sie als Nächstes einträgt, übernimmt sie. Neue Namen enthalten kein `@`, und keine
Adresse darf der Name eines anderen Kontos sein – die Anmeldung prüft den Namen zuerst.

**Passwort vergessen** (`/passwort-vergessen`) schickt einen Link, der eine Stunde und nur einmal gilt
([PasswordResets](../app/Services/PasswordResets.php)). Gespeichert wird nur sein SHA-256. Die Seite sagt immer dasselbe,
damit niemand herausfindet, welche Konten es gibt – und ebenso schnell: Die Mail geht erst nach der Antwort raus
(`defer()`). Höchstens ein Link pro Minute und Konto, fünf Anfragen pro Minute und IP. Ein neues Passwort beendet alle Sitzungen.

Verschickt wird über den SMTP-Zugang unter **Einstellungen → E-Mail-Versand** (nur Admins; SSL/TLS oder STARTTLS,
das Passwort verschlüsselt mit `APP_KEY`), sonst über die `MAIL_*`-Einträge der `.env`. Ohne beides gibt es kein
„Passwort vergessen“. Gesendet wird sofort in der Anfrage, denn auf Webspace läuft keine Warteschlange
([InstanceMailer](../app/Services/Mail/InstanceMailer.php)).

**Zwei-Faktor-Anmeldung** (Einstellungen → Konto): nach dem Passwort ein Code aus einer Authenticator-App (TOTP nach
RFC 6238, [Totp](../app/Support/Totp.php)) oder einer von zehn Wiederherstellungscodes. Das Geheimnis liegt mit
`APP_KEY` verschlüsselt in der Datenbank, von den Wiederherstellungscodes nur Hashes; der QR-Code entsteht auf dem
Server (`bacon/bacon-qr-code`). Jeder Code gilt nur einmal, nach fünf falschen ist fünf Minuten Pause, zwischen
Passwort und Code dürfen höchstens fünf Minuten liegen ([TwoFactor](../app/Services/TwoFactor.php)). Einschalten
meldet andere Geräte ab. Wer das Handy verliert, bekommt die Anmeldung von einem Admin (Einstellungen → Mitglieder)
oder über `php artisan notes:account:2fa-off "Name"` zurück.

Unter Einstellungen → Konto lässt sich das eigene **Konto löschen**, mit Passwort. Die Notizen bleiben, der letzte
Admin nicht löschbar. Wie beim Abmelden räumt der Browser vorher die Offline-Daten des Kontos vom Gerät.

### Konten und Pflege über die Kommandozeile

```bash
php artisan notes:accounts                               # Konten, Rollen und Zugangscode anzeigen
php artisan notes:account:create "Name" --role=reader    # admin, user oder reader; fragt das Passwort verdeckt ab
php artisan notes:account:role "Name" admin              # Rolle setzen – der Weg zurück, falls sich jemand aussperrt
php artisan notes:account:password "Name"                # Passwort setzen, verdeckt (beendet alle Sitzungen des Kontos)
php artisan notes:account:2fa-off "Name"                # Zwei-Faktor-Anmeldung ausschalten (Handy verloren)
php artisan notes:invite-code --renew                    # neuen Zugangscode vergeben
php artisan notes:account:remove "Name"                  # Konto entfernen, Notizen bleiben (fragt nach, außer mit --force)
php artisan notes:import sicherung.zip                   # Sicherung der alten App einlesen
php artisan notes:maintain                               # Papierkorb, verwaiste Dateien, Suchindex
php artisan notes:backup --if-due                        # automatische Sicherung in einem Zug (für Cron)
```

Ohne SSH geht all das auch in den Einstellungen.

## Aufbau

| Wo | Was |
| --- | --- |
| [app/Livewire/](../app/Livewire/) | `Workspace` (die drei Spalten, Ansicht und offene Notiz in der Adresse, Ziehen und Ablegen), `Sidebar`, `NoteList`, `NoteEditor`, `SignIn` |
| [app/Livewire/Settings/](../app/Livewire/Settings/) | Ein Panel je Bereich der Einstellungen: Konto, Mitglieder, Texterkennung, Daten, Sichern und Einlesen, System |
| [app/Livewire/Authorization/](../app/Livewire/Authorization/) | Wer in Livewire was darf – verweigert, was nicht ausdrücklich erlaubt ist |
| [app/Services/Notes/](../app/Services/Notes/) | Alles, was den Bestand verändert: Notizen, Ordner, Labels, Versionen, Vorlagen, Aufräumen, Notizen zu PDFs |
| [app/Services/Search/](../app/Services/Search/) | Volltextsuche über FTS5 mit Rückfall auf LIKE, Seitentext von PDFs |
| [app/Services/Files/](../app/Services/Files/) | Bilder, Anhänge, PDFs – stückweise hochgeladen; die Mediathek |
| [app/Services/Mcp/](../app/Services/Mcp/) | MCP-Server und OAuth, ein Werkzeug je Klasse |
| [app/Services/Ocr/](../app/Services/Ocr/) | Text in PDFs: was der Browser liest, was Mistral liest, in Etappen |
| [app/Services/Offline/](../app/Services/Offline/) | Offline-Pakete und Abgleich |
| [app/Services/Backup/](../app/Services/Backup/) | Die vollständige Sicherung und das Einlesen alter Sicherungen |
| [app/Services/Import/](../app/Services/Import/) | Notizen aus Obsidian, Notion und Evernote – ein Reader je App, eingelesen in Schritten |
| [app/Services/Export/](../app/Services/Export/) | Notizen als Markdown-Datei und zum Drucken; alles als Markdown-Ordner oder ENEX für andere Apps |
| [app/Services/Update/](../app/Services/Update/) | Update-Pakete prüfen, einspielen, zurückholen |
| [app/Support/](../app/Support/) | Kleine, reine Bausteine: Auswahl, Ablageziele, ids, Farben, Formatierung, Text (Markdown, Verweise, Hervorhebung) |
| [app/Http/Controllers/](../app/Http/Controllers/) | Was außerhalb von Livewire läuft: Dateien, Offline, Export, Sicherung, Texterkennung |
| [resources/js/lib/endpoints.ts](../resources/js/lib/endpoints.ts) | Jede Adresse, die der Browser außerhalb von Livewire aufruft – das Gegenstück zu `routes/web.php` |
| [resources/js/editor/note-editor.ts](../resources/js/editor/note-editor.ts) | TipTap als Alpine-Insel: Leisten, Slash-Menü, `@`, Suche im Text, Speichern |
| [resources/js/lib/markdown/](../resources/js/lib/markdown/) | Markdown ⇄ HTML für den Editor |
| [resources/js/pdf/viewer.ts](../resources/js/pdf/viewer.ts) | PDF-Betrachter mit Stift, Marker, Radierer, Kommentaren |
| [resources/js/components/](../resources/js/components/) | Die Alpine-Komponenten der Ansichten, etwa die Leiste „Notizen“ neben einem PDF |
| [resources/js/lib/pdf-text.ts](../resources/js/lib/pdf-text.ts) | Treibt das Lesen von PDFs Schritt für Schritt an |
| [resources/js/pdf/reading.ts](../resources/js/pdf/reading.ts) | Liest Text und Scans im Browser (pdf.js, Tesseract) |
| [resources/js/offline/](../resources/js/offline/) | Was offline bereitliegt, Warteschlange, Dateivorrat |
| [resources/js/offline.ts](../resources/js/offline.ts) | Die Offline-Ansicht |
| [resources/js/sw.ts](../resources/js/sw.ts) | Service Worker (eigener Build, vom Server unter `/sw.js` ausgeliefert) |
| [resources/js/ui/](../resources/js/ui/) | Menüs, Dialoge, Ziehen und Ablegen, Randgesten, Bildbetrachter, Rundgang |
| [resources/css/](../resources/css/) | Styles nach Bereichen – `base/tokens.css` mit den Design-Tokens (hell/dunkel), dann Spalten, Editor, Einstellungen …; [app.css](../resources/css/app.css) bindet sie in der Reihenfolge der Kaskade ein |

### Wie Livewire und der Browser sich die Arbeit teilen

Der Server rendert Seitenleiste, Liste und die Rahmen des Editors. Getippt
wird im Browser: TipTap hängt hinter `wire:ignore`, wandelt 350 ms nach der
letzten Eingabe in Markdown und liefert es über eine Livewire-Methode ab, die
**nicht neu zeichnet** – sonst spränge der Cursor. Die Liste bekommt ein
Ereignis und zieht sich nach.

Ändert sich die Notiz von außen – eine zurückgeholte Version, eine Änderung
über MCP, ein anderes Gerät –, baut der Server den Editor neu auf: Sein
`wire:key` trägt einen Stempel, der dann hochzählt. Ob ein anderes Gerät
geschrieben hat, fragt der Editor alle 15 Sekunden nach und lädt neu, wenn
bei ihm nichts ungespeichert ist.

**Gleichzeitiges Schreiben:** Jede Notiz zählt ihre Revision. Speichert ein
Gerät auf einer älteren Revision, gewinnt trotzdem, wer gerade tippt – die
überschriebene Fassung landet aber im Versionsverlauf („von einem anderen
Gerät überschrieben“), statt still zu verschwinden.

Die Spaltenwurzeln tragen `wire:ignore.self`: Livewire zieht nur den Inhalt
nach, und Alpine behält die Attribute, mit denen am Handy die Ebenen gestapelt
werden. Menüs und Dialoge hängen außerhalb der Livewire-Bäume an `<body>` und
überstehen jedes Neuzeichnen.

### Speicherung

Notizen liegen als **Markdown** in `notes.markdown`. Bilder und Anhänge stehen
darin nur als Verweis – `![Beschreibung](bild:ID)`, `[Name](datei:ID)` –, die
Bytes liegen unter `storage/app/private/files/`. Große Dateien kommen in
2-MB-Stücken und setzen nach einem Abbruch dort fort, wo sie aufgehört haben:
Auf fremdem Webspace nimmt PHP je Anfrage oft nur 8 MB an. PDFs werden mit
Bereichsabfragen ausgeliefert; pdf.js holt nur die Seiten, die es zeigt.

Die ids haben Vorsatz und Zeitanteil (`nt_…`, `fd_…`) wie früher. So passen
eingelesene Sicherungen und offline vergebene ids ohne Umschlüsseln.

**Einstellungen folgen dem Konto:** Erscheinungsbild, Akzentfarbe, Schrift, Zeilenabstand und -breite,
Bedienungshilfen, der Rundgang, Startansicht, Ordner für neue Notizen, Textvorschau, Rechtschreibprüfung,
Wochenbeginn und Vorlage für Tagesnotizen
speichert der Server je Konto (`users.preferences`, [AccountPreferences](../app/Support/AccountPreferences.php) lässt
nur bekannte Werte durch). Er gibt sie als `<html data-prefs>` mit, und das Startskript setzt sie vor dem ersten
Zeichnen – ein neues Gerät sieht sofort richtig aus. Der Browser hält eine Kopie und schickt Änderungen gebündelt an
`POST /preferences` ([stores/prefs.ts](../resources/js/stores/prefs.ts)); offline geht das nach, sobald das Netz zurück
ist. Beim ersten Besuch nach dem Update übernimmt das Konto die Wahl des Geräts.

Gespeichert wird nur, was jemand **anders als den Standard** gewählt hat (`null` nimmt einen Wert wieder weg).
So folgt, wer „Standard“ wählt, weiter der Instanz – auch wenn ein Admin deren Farbe später ändert. Der Merker
`synced` sagt, dass ein Konto seine Wahl einmal gespeichert hat; ab dann gilt ein fehlender Wert als Standard und
nicht mehr als „was das Gerät noch weiß“.

**Auftritt der Instanz** (Einstellungen → Auftritt, nur Admins, [Branding](../app/Settings/Branding.php)): eigener Name
(Seitentitel, Anmeldeseite, Web-App-Manifest, Mails, Authenticator-App), Logo (PNG, JPEG oder WebP – kein SVG, das
Skripte tragen könnte; liegt unter `storage/app/private/brand/`, ausgeliefert unter `/brand-logo/{stempel}`),
Farbe als Vorgabe für alle Konten, Begrüßung und Links zu Impressum und Datenschutz auf der Anmeldeseite, und
eigenes CSS nach dem der App. Die Farbpalette liegt in `resources/data/accents.json`, die Server und Browser
gemeinsam lesen – so stimmt die Farbe schon vor dem ersten Zeichnen. Ohne Angaben ist alles Snowfox Notes; das
Handbuch bleibt das von Snowfox Notes und sagt, worauf die Instanz läuft. Das Symbol im Web-App-Manifest
(Android) bleibt das Snowfox-Symbol in der gewählten Farbe, weil es feste PNG-Größen verlangt.

**Was am Bildschirm hängt, bleibt beim Gerät:** Schriftgröße, die Notizen neben einem PDF, die Wischgeste am Handy
und der Name unter dem App-Symbol liegen nur im Browser (`localStorage`), Sortierung und aufgeklappte Ordner in der
Sitzung. Die Papierkorbfrist dagegen ist geteilt – die muss der Server kennen.

**Teilen an die App** (Android; Apple unterstützt Web Share Target nicht): Das Web-App-Manifest meldet ein
`share_target` an. Das Teilen-Menü schickt Titel, Text, Link und Dateien per `POST /teilen`
([ShareController](../app/Http/Controllers/ShareController.php)) – vom Betriebssystem und daher ohne CSRF-Token, weshalb
die Route davon ausgenommen ist. Genau deshalb legt diese Anfrage **nichts an**: Dateien werden abgelegt, der Rest
wartet als Entwurf in der Sitzung ([SharedDraft](../app/Support/SharedDraft.php)). Die Notiz entsteht erst auf
`/teilen` mit *Als Notiz speichern* – dort mit CSRF-Schutz. Eine fremde Seite könnte so höchstens einen Entwurf
vorbelegen. Nicht gespeicherte Dateien räumt das übliche Aufräumen nach einer Stunde weg. Nur schreibende Rollen.
Ist die Sitzung abgelaufen, wartet der Entwurf (ohne Dateien – ohne Anmeldung wird nichts abgelegt) bis nach der
Anmeldung.

### Sprachen

Die Oberfläche spricht Deutsch und Englisch. Welche Sprache eine Anfrage bekommt, entscheidet
[Locale](../app/Support/Locale.php): die Wahl des Kontos (Einstellungen → Konto), sonst die der Instanz
(Einstellungen → Auftritt), sonst – auf einer frischen Instanz – die des Browsers, sonst Deutsch. Die Instanz
übernimmt die Sprache, in der ihr erstes Konto angelegt wurde. Adressen (`/einstellungen`, `?ansicht=`) bleiben
deutsch – sie sind Teil von Lesezeichen, nicht der Oberfläche.

**Deutsch ist die Quellsprache.** Jeder Text steht deutsch im Code und ist zugleich sein eigener Schlüssel:

- PHP und Blade: `__('Notiz löschen')`, mit Platzhaltern `__('„:title“ liegt im Papierkorb.', ['title' => $title])`.
  Die englischen Texte stehen in [lang/en.json](../lang/en.json).
- Browser: `t('Notiz löschen')` und `count(n, 'Notiz', 'Notizen')` aus [i18n.ts](../resources/js/lib/i18n.ts),
  Texte in [resources/js/lang/en.json](../resources/js/lang/en.json). Datum und Zahl über `languageTag()`.
- In Blade-Attributen für Alpine: `x-text="open ? @js(__('Schließen')) : @js(__('Öffnen'))"`.
- Ganze Sätze mit Platzhaltern statt zusammengesetzter Stücke – im Englischen stehen die Teile oft anders.
- Mehrzahl über `Format::count($n, 'Notiz', 'Notizen')` (PHP) und `count(n, 'Notiz', 'Notizen')` (Browser) mit
  den deutschen Formen: Nachgeschlagen wird das Paar `"Notiz|Notizen": "note|notes"` – „Notizen“ allein ist als
  Überschrift „Notes“. Enthält eine Form `:count`, ist sie ein ganzer Satz. Für längere Sätze `trans_choice`.
- Ein Wort, das im Deutschen zwei Dinge meint, bekommt einen Kontext: `__('Lesen [Zugriff]')` ist englisch
  „View“, während „Lesen“ der Bereich „Reading“ bleibt. [lang/de.json](../lang/de.json) macht daraus wieder
  „Lesen“, im Browser fällt der Zusatz von selbst weg.
- Schlüssel immer als Literal, nie `__($variable)`: Die Tests ([TranslationsTest](../tests/Feature/TranslationsTest.php),
  [i18n.test.ts](../resources/js/lib/i18n.test.ts)) suchen sie im Code und schlagen an, wenn eine Übersetzung fehlt,
  ein Platzhalter nicht passt oder eine Übersetzung nicht mehr gebraucht wird. Ein Enum übersetzt in seinem
  `label()`: `self::Trash => __('Papierkorb')`.
- Bezeichnungen in `resources/data/*.json` tragen ihre englische Fassung als `en` neben `label`.
- Die Hilfe hat je Sprache eigene Kapitel (`resources/views/livewire/help/en/`), ebenso die Willkommensnotiz.
  Die Bilder der Hilfe zeigen bisher die deutsche Oberfläche.
- Ohne Sitzung: MCP antwortet in der Sprache des Kontos, dem der Schlüssel gehört; Mails gehen in der Sprache
  der Empfängerin; die Kommandozeile spricht die Sprache der Instanz.
- Bewusst deutsch bleiben gespeicherte Platzhalter wie `{{datum}}` und Dateinamen in Sicherungen.

Englisch: amerikanische Schreibweise, Großschreibung nur am Satzanfang („Delete note“), direkt und knapp wie das
deutsche Du. Feste Begriffe:

| Deutsch | Englisch | | Deutsch | Englisch |
|---|---|---|---|---|
| Notiz | note | | Einstellungen | Settings |
| Ordner | folder | | Konto | Account |
| Label | label | | Darstellung | Appearance |
| Alle Notizen | All notes | | Lesen | Reading |
| Angeheftet | Pinned | | Bedienungshilfen | Accessibility |
| Posteingang | Inbox | | Notizen und Start | Notes and start |
| Medien | Media | | Dieses Gerät | This device |
| Papierkorb | Trash | | Verbindungen | Connections |
| Vorlage | template | | Auftritt | Branding |
| Version (einer Notiz) | version | | Mitglieder | Members |
| Freigabe | sharing | | Einladungen | Invites |
| Nur ich | Only me | | Zugangscode | invite code |
| Alle auf dieser Instanz | Everyone on this instance | | E-Mail-Versand | Email |
| Bestimmte Personen | Specific people | | Texterkennung | Text recognition |
| lesen / bearbeiten | view / edit | | Daten | Data |
| Instanz | instance | | Sichern und Einlesen | Backup and import |
| Fassung (der App) | version | | System | System |
| Update einspielen | Install update | | Admin / User / Leser | Admin / User / Reader |
| Anmelden / Abmelden | Sign in / Sign out | | Zwei-Faktor-Anmeldung | two-factor sign-in |
| Wiederherstellungscode | recovery code | | Offline bereithalten | Keep offline |
| Mehrere auswählen | Select multiple | | jemanden rufen (@) | mention |

## Offline verfügbar

Über das Menü einer Notiz oder eines Ordners – oder für mehrere Notizen im
Auswahlmodus – lässt sich festlegen, was **auf diesem Gerät** für unterwegs
bereitliegt. Ein Ordner nimmt seine Unterordner mit. Die Markierung ist
Gerätesache: Am Laptop will man anderes mitnehmen als auf dem Telefon.

- Die Hauptansicht holt eine **Abschrift** der markierten Notizen nach
  IndexedDB – beim Start, alle fünf Minuten und kurz nach dem Speichern einer
  betroffenen Notiz. Bilder, Anhänge und PDFs legt sie in den Vorrat des
  Service Workers.
- Ohne Verbindung liefert der Service Worker statt der Hauptansicht die
  **Offline-Ansicht** aus. Sie arbeitet nur mit der Abschrift: lesen, suchen,
  bearbeiten, neue Notizen anlegen. PDFs lassen sich lesen.
- Was offline geschrieben wird, liegt in einer **Warteschlange**. Sobald der
  Server wieder antwortet, führt der Weg zurück in die volle Ansicht, und die
  liefert die Warteschlange ab.
- **Hat sich eine Notiz inzwischen auf dem Server bewegt, gewinnt der
  Server.** Die offline geschriebene Fassung geht nicht verloren: Sie steht im
  Versionsverlauf („offline geschrieben“) und lässt sich von dort
  zurückholen.

**Alles offline:** Unter Einstellungen → Dieses Gerät (oder in der Übersicht
„Offline verfügbar“) lässt sich statt „Nur Markiertes“ **„Alles“** wählen.
Dann liegt der ganze Bestand bereit – auch Notizen, die später dazukommen –
samt allen Bildern, Anhängen und PDFs. Vor dem Einschalten nennt die App, wie
viel das ist (`GET /offline/scope`). Ein Paket fasst höchstens 5000 Notizen,
bei mehr fehlen die am längsten unveränderten; die App sagt das dann. Die
einzelnen Markierungen bleiben dabei stehen und gelten wieder, sobald
„Alles“ aus ist.

**Abmelden räumt auf:** Offline-Kopie, Dateivorrat und noch nicht gesendete
PDF-Anmerkungen gehören dem Konto, das sie angelegt hat. Beim Abmelden werden
sie vom Gerät gelöscht (mit Warnung, falls noch etwas nicht beim Server ist);
meldet sich auf dem Gerät ein anderes Konto an, verschwinden die Daten des
vorigen, bevor irgendetwas abgeliefert wird
([device-data.ts](../resources/js/offline/device-data.ts)). Die
Geräte-Einstellungen bleiben.

Die Hauptansicht selbst kommt immer vom Server – es gibt keine zweite
Wahrheit auf dem Gerät. Die Übersicht „Offline verfügbar“ in der Seitenleiste
und in den Einstellungen zeigt, was bereitliegt und wie viel Platz es braucht.

## PDFs

**Text in PDFs.** Jedes PDF – als eigenes Dokument oder als Anhang in einer
Notiz – wird einmal gelesen, in zwei Stufen. Zuerst nimmt ein Browser mit
pdf.js den Text heraus, den das PDF enthält
([resources/js/pdf/reading.ts](../resources/js/pdf/reading.ts)). Seiten mit fast
keinem Text, aber einem Bild gelten als Scan und bleiben ohne Zeile in
`file_pages`. Wer sie liest, entscheidet der Modus unter Einstellungen →
Texterkennung (`OcrMode`): niemand, Tesseract im Browser oder Mistral OCR. Eine
Seite mit Zeile ist erledigt, daran hängt die ganze Logik: Fertig ist ein PDF,
sobald jede Seite ihre Zeile hat, und Erkennung setzt von selbst dort wieder an,
wo sie aufgehört hat.

Der Text geht in den Suchindex der Notiz ein, in der das PDF steckt. Die Suche
nennt bei Treffern im PDF die Seite („S. 4“); über MCP liest eine KI PDFs mit
dem Werkzeug `readPdf` (gezielt mit Suchbegriffen oder Seite für Seite).

Auf Webspace läuft nichts im Hintergrund. Solange etwas wartet, fragt der Browser
`POST /ocr/step`. Die Antwort ist entweder eine Datei, die er selbst lesen soll
(`App\Services\Ocr\BrowserReading`), oder der Server hat ein Stück Arbeit
für Mistral erledigt und startet dafür höchstens etwa 15 Sekunden lang neue
Blöcke zu 30 Seiten. Der Browser bekommt nur Dateien, die sein Konto öffnen darf,
und reicht Seiten über `POST /ocr/{id}/pages` ein. Diese Seiten füllen nur
Lücken und ersetzen nie vorhandenen Text. Tesseract läuft nur bei `pointer: fine`,
also nicht auf Handys, und holt seine Dateien aus `public/ocr`
([scripts/copy-ocr-files.mjs](../scripts/copy-ocr-files.mjs)), nie von einem CDN.
Sie liegen bewusst außerhalb von `public/build`, damit sie nicht im Offline-Cache
jedes Geräts landen; Tesseract hält sie selbst in IndexedDB.

Zu Mistral geht eine Datei erst, wenn die erste Stufe durch ist, eine Notiz sie
enthält und keine dieser Notizen in einem eingeschränkten Ordner liegt, außer
ein Admin erlaubt das. Solche Dateien erkennt dann der Browser. Mistral bekommt
die ganze Datei, liest aber nur die Scan-Seiten; die Datei wird danach dort
gelöscht. Lehnt Mistral sie ab, steht sie als „fehlgeschlagen“ in den
Einstellungen; liegt es am Schlüssel oder an der Verbindung, bleibt sie wartend
und die Erkennung ruht ein paar Minuten. `text_attempts` zählt Anfragen, die
nicht zu Ende kamen: Nach dreien gilt die Datei als fehlgeschlagen, damit ein
Server, der lange Anfragen abbricht, nicht immer wieder Kosten erzeugt. Der Text
reist in der ZIP-Sicherung mit.

**Notizen zum PDF.** Neben einem offenen PDF liegt die Leiste „Notizen“: ein
Schnellfeld für Gedanken zur gerade sichtbaren Seite (sie sammeln sich in
„Gedanken zu …“), alle Notizen, die auf das PDF verweisen, mit Sprüngen zu
den Seiten, die sie nennen, und „Neue Notiz dazu“ / „Verknüpfen …“. Eine
eigene Verknüpfungstabelle gibt es nicht: Eine Notiz gehört zu einem PDF, wenn
sie mit `[[pdf-id|Titel]]` darauf verweist – so steht die Beziehung im Text
und überlebt Export und Sicherung.

## Sicherung und Umzug

**Einstellungen → Sichern und Einlesen → Alles als ZIP** schreibt ein Archiv mit
`notizen.json` (Notizen, Ordner, Labels, Vorlagen, Versionen, Anmerkungen,
erkannter PDF-Text) und
allen Dateien unter `dateien/`. Es wird im Fluss geschrieben – auch mehrere
Gigabyte gehen durch, ohne im Speicher oder doppelt auf der Platte zu liegen
– und nutzt ZIP64, wo nötig.

**Automatisch sichern** ([AutoBackup](../app/Services/Backup/AutoBackup.php)):
Admins wählen täglich oder wöchentlich und wie viele Archive bleiben (Standard
7). Es ist dasselbe Archiv wie „Ganze Instanz“, abgelegt in
`storage/app/private/backups`. Webspace hat kein Cron und kurze Zeitlimits,
deshalb schreibt nach den Antworten an angemeldete Personen
([RunDueWork](../app/Http/Middleware/RunDueWork.php)) jeweils ein Schritt von
ein paar Sekunden weiter (`notes.backup.step_seconds`). Der Zustand des Archivs
liegt daneben (`ZipStream::state()` / `resume()`); ein abgebrochener Schritt
wird beim nächsten abgeschnitten, und erst das fertige Archiv bekommt seinen
Namen. Nach einem Fehler wartet der nächste Versuch eine Stunde. Wer Cron hat,
nimmt `php artisan notes:backup --if-due`. Mit einem **WebDAV-Ordner**
([Offsite](../app/Services/Backup/Offsite.php), nur https, Passwort verschlüsselt)
geht jede neue Sicherung auch dorthin, und alte werden dort mit gelöscht.

**Zeitsteuerung** ([Clock](../app/Services/Clock.php)): Erinnerungen und
Sicherungen brauchen jemanden, der den Server weckt. Drei Wege führen hin – die
geheime Takt-Adresse `/takt/{token}` für einen Cron-Dienst (Einstellungen →
System), `php artisan notes:tick` für echtes Cron, und als Rückfall die Anfragen
angemeldeter Personen.

**Sicherung einlesen** nimmt dieses ZIP, das ZIP des alten PHP-Servers und die
JSON-Datei aus „Exportieren“ der alten React-App (Fassung 1 bis 4, auch mit
Notizbüchern und Bildern als Daten-URL). Der Bestand wird **ergänzt**, nicht
ersetzt: Was es hier schon mit jüngerem Stand gibt, bleibt.

**Umzug von der alten App:** In der alten App unter Einstellungen → Daten
„Exportieren“ (bzw. „Alles als ZIP“ mit Server) und die Datei hier einlesen.

### Aus anderen Apps einlesen

Unter Einstellungen → Sichern und Einlesen holt jedes schreibende Konto Notizen
aus **Obsidian** (Vault als ZIP – ebenso jeder Ordner mit Markdown-Dateien),
**Notion** („Markdown & CSV“, auch als ZIP aus mehreren ZIP-Teilen) und
**Evernote** (ENEX, mehrere als ZIP). Der [Importer](../app/Services/Import/Importer.php):

1. nimmt das Paket stückweise wie jeden großen Upload an (`FileKind::Import`,
   nie ausgeliefert, nie in einer Sicherung);
2. erkennt die Quelle und lässt ihren Reader die Notizen **planen** – das ist
   die Vorschau. Jede geplante Notiz bekommt schon hier ihre Id, damit
   Verknüpfungen auf Notizen zeigen können, die erst später entstehen;
3. liest dann in **Schritten** von ein paar Sekunden ein (`notes.import.step_seconds`)
   – der Browser ruft so lange, bis alles da ist. Der Stand liegt als JSON in
   `storage/app/imports/<id>/`; eine abgeschnittene Anfrage wiederholt nichts
   doppelt, ein Neuladen macht dort weiter, Liegengebliebenes ist nach einem
   Tag weg.

Was die Reader übersetzen: Ordner, Bilder (als Bild) und andere Dateien (als
Anhang, einmal je Quelle), Verknüpfungen zwischen Notizen, Tags zu Labels, das
Datum der Notizen. Obsidian: `[[Wikilinks]]`, `![[Einbettungen]]` – gefunden
wie in Obsidian über den Namen –, YAML-Kopf, Callouts, `%%Kommentare%%`.
Notion: die Ids weg aus den Namen, Seiten mit Unterseiten als Ordner,
Datenbanken als Tabelle plus eine Notiz je Eintrag. Evernote: ENML wird
Markdown ([EnmlConverter](../app/Services/Import/EnmlConverter.php)) mit Listen,
Checklisten, Tabellen, Code und Hervorhebungen; das XML wird ohne Netz und
ohne externe Entitäten gelesen.

Alles landet in einem neuen Ordner der obersten Ebene, **„Import aus …“**, der
zunächst nur der importierenden Person gehört: Das ganze Evernote von jemandem
ist nicht automatisch etwas für die ganze Instanz.

### Zu anderen Apps mitnehmen

Der Weg zurück ist genauso einfach: Unter Einstellungen → Sichern und Einlesen →
*Für andere Apps* lädt jedes schreibende Konto alles, was es sieht (ohne
Papierkorb), als ZIP herunter – gestreamt wie die Sicherung
([ExportController](../app/Http/Controllers/ExportController.php), `export/{format}`):

- **Markdown** ([MarkdownExport](../app/Services/Export/MarkdownExport.php)) – ein
  Ordner, wie Obsidian einen Vault ablegt, und wie Notion, Joplin, Logseq oder
  Bear ihn lesen. Ordner werden Verzeichnisse, jede Notiz eine `.md`-Datei mit
  ihrem Titel als Namen, Bilder und Anhänge liegen in `Anhänge/`. Verknüpfungen
  werden **relative Markdown-Links** (keine `[[Wikilinks]]` – die verstehen nur
  manche); Labels, Erstell- und Änderungsdatum und der Tag im Kalender stehen im YAML-Kopf, das
  Änderungsdatum zusätzlich an der Datei. Der Titel steht nur dann im Kopf, wenn
  der Dateiname ihn nicht tragen kann (`?`, `/` …).
- **ENEX** ([EnexExport](../app/Services/Export/EnexExport.php)) – für Evernote,
  Apple Notes und Joplin. ENEX kennt keine Ordner, deshalb wird jeder Ordner
  eine eigene Datei (`Projekte - Haus.enex`) und beim Einlesen ein Notizbuch.
  Der [EnmlWriter](../app/Services/Export/EnmlWriter.php) übersetzt Markdown in
  ENML und lässt nur durch, was ENML erlaubt; Bilder und Anhänge reisen als
  Base64-Ressourcen mit, je Datei vorher auf die Platte geschrieben, weil das
  ZIP Größe und Prüfsumme vor den Daten braucht.

`tests/Feature/AppExportTest.php` liest beide Formate mit den eigenen
Importern wieder ein und vergleicht, was zurückkommt.

### Vorlagen

Eine Vorlage ist entweder **eine Notiz** (Titel, Inhalt, Labels) oder eine
**Struktur**: ein Ordner mit Unterordnern und Notizen, gesichert über das
Ordnermenü und beim Anlegen als neuer Ordner nachgebaut – Verknüpfungen
zwischen ihren Notizen zeigen dann auf die neuen ([Templates](../app/Services/Notes/Templates.php),
Spalte `structure`, geprüft von [TemplateStructure](../app/Services/Notes/TemplateStructure.php)).
Vorlagen gelten für die ganze Instanz.

Die **Galerie** ([TemplateGallery](../app/Livewire/TemplateGallery.php), Ansicht
`templates` in der Seitenleiste) nimmt Listen- und Editorspalte zusammen ein:
*Meine Vorlagen*, *Verfügbar* (die mitgelieferten) und *Marktplatz* (der
Katalog), mit Suche und Kategorien. Jede Kachel zeigt die Vorlage als kleine
Seite – Platzhalter mit heute ausgefüllt, Markdown auf dem Server gerendert
wie für die Druckansicht, rohes HTML maskiert
([TemplatePreview](../app/Services/Notes/TemplatePreview.php)). Ein Klick öffnet
sie groß, bei einer Struktur jede ihrer Notizen, daneben was sich damit tun
lässt. Leser sehen die Galerie nicht. Alte Links auf
`einstellungen?bereich=templates` führen dorthin.

- Platzhalter (`{{datum}}`, `{{kw}}`, `{{jahr}}` …, [Placeholders](../app/Support/Text/Placeholders.php))
  gelten in Titel, Inhalt und **Ordner**: `Journal/{{jahr}}` legt den Ordner
  des Jahres an, wenn er fehlt – außer ein fremder Ordner dieses Namens steht
  im Weg, dann kommt die Notiz dorthin, wohin eine leere käme.
- Jeder Platzhalter nimmt **Tage dazu oder weg** (`{{iso+7}}`, `{{datum-1}}`,
  bis vier Ziffern). So setzen Vorlagen Termine: `- [ ] Wiederholen >{{iso+7}}`
  steht nach dem Anlegen im Kalender. Im Kalender an einem Tag angelegt, zählt
  von diesem Tag aus.
- Wer unter einem vorhandenen Namen sichert, **ersetzt** die Vorlage – der
  Browser fragt vorher (Antwort `'exists'`).
- Den Inhalt einer Vorlage ändert man in einem **Entwurf**: eine Notiz mit dem
  rohen Text samt Platzhaltern (`draft_note_id`); der Editor bietet
  „In Vorlage übernehmen“ oder „Verwerfen“, danach ist der Entwurf weg.
- Bilder bleiben, solange eine Vorlage sie nennt – auch in einer Struktur
  (`Template::allMarkdown()` für das Aufräumen). Die Sicherung nimmt alles mit.

**Pakete** ([TemplatePackages](../app/Services/Notes/TemplatePackages.php)) sind
ZIP-Dateien zum Weitergeben oder Verkaufen:

```text
vorlagen.json        {"format": "snowfox-vorlagen", "version": 1, "id": "anbieter.paket",
                      "name": …, "description": …, "author": …,
                      "templates": [{"key": "tagebuch", "name": …, "category": …, "folder": …,
                                     "title": …, "markdown": …, "tags": […], "structure": {…}}]}
dateien/<id>__<name> die Bilder und Anhänge, im Text als bild:<id> / datei:<id> – wie in der Sicherung
```

Beim Einlesen bekommen die Dateien neue Ids; Vorlagen werden über `id` und
`key` wiedererkannt, eine neuere Fassung des Pakets **ersetzt** sie also. Beim
Weitergeben werden Verknüpfungen auf Notizen außerhalb des Pakets zu Text. Ein
Paket darf in einem einzigen Ordner stecken (wie ein Shop es oft verpackt).

Die **mitgelieferten Vorlagen** sind selbst ein Paket ohne Dateien –
`resources/templates/de.json` und `en.json`, gleiche Schlüssel in beiden
Sprachen (ein Test passt darauf auf, ein anderer, dass jede Aufgabe und jeder
Block zum Aufdecken darin im Editor auch einer ist). Geschrieben werden sie in
[build-templates.mjs](../scripts/build-templates.mjs), beide Sprachen
nebeneinander; `npm run templates` erzeugt daraus die JSON-Dateien. Hat eine hinzugefügte
mitgelieferte Vorlage einen anderen Inhalt als die, die jetzt mitkommt, zeigt
die Galerie **Neue Fassung** – übernommen wird sie nur auf Wunsch, denn
vielleicht hat sie jemand angepasst. *Alle hinzufügen* holt deshalb nur die
fehlenden.

Der **Online-Katalog** ([TemplateCatalog](../app/Services/Notes/TemplateCatalog.php))
ist eine JSON-Liste unter `NOTES_TEMPLATE_CATALOG` (leer: kein Katalog). Die
Instanz fragt ihn **nur**, wenn jemand in der Galerie den Marktplatz öffnet:

```json
{"packages": [
  {"id": "anbieter.journaling", "name": "Journaling", "description": "…", "author": "…",
   "language": "de", "templates": 12, "category": "Journaling", "download": "https://…/journaling.zip"},
  {"id": "anbieter.business", "name": "Business", "price": "19 €", "url": "https://shop…/business",
   "image": "https://…/business.webp", "preview": "## OKRs\n\n- [ ] …", "contents": ["OKR-Quartal", "1:1-Gespräch"]}
]}
```

Für die Galerie kann ein Eintrag zeigen, was drinsteckt: `image` (ein Bild,
https), `preview` (ein Stück Markdown, so gerendert wie eine Vorlage, höchstens
4000 Zeichen) und `contents` (die Namen der Vorlagen). Ohne Bild und ohne
Vorschau zeigt die Kachel nur Name und Beschreibung.

Ohne `price` und mit `download` wird das Paket direkt geladen und eingelesen
(es muss die `id` tragen, die der Katalog nennt); mit `price` führt ein Link in
den Shop – das gekaufte Paket kommt als Datei und wird mit *Paket einlesen*
eingelesen. Alle Adressen müssen https sein (bei `APP_ENV=local` auch
`http://127.0.0.1` und `http://localhost`, um einen Katalog auszuprobieren);
`language` blendet Pakete anderer Sprachen aus.

## Erinnerungen

Jedes Konto kann sich morgens erinnern lassen (Einstellungen → Notizen und Start;
`remindAt` und Schalter in den Konto-Einstellungen,
[Reminders](../app/Services/Reminders/Reminders.php)): einmal am Tag zur gewählten
Uhrzeit, was heute ansteht – offene Aufgaben des Tages, die Zahl der
überfälligen, Notizen mit heutigem Datum, Ungelesenes im Posteingang. Gesammelt
wird *als* dieses Konto, also nur, was es sehen darf; ohne Inhalt geht nichts
raus. `users.reminded_on` sorgt dafür, dass es bei einem Mal am Tag bleibt.

Per **Mail** an die bestätigte Adresse, und per **Web Push** an jedes Gerät, das
es eingeschaltet hat (`push_subscriptions`). Die Push-Nachricht ist leer: Sie
weckt nur den Service Worker, der sich den Text bei `/reminder` holt – so
läuft kein Inhalt über die Dienste von Google, Apple oder Mozilla, und nichts
muss für sie verschlüsselt werden. Signiert wird mit einem P-256-Schlüsselpaar,
das die Instanz beim ersten Gebrauch selbst erzeugt (VAPID,
[Vapid](../app/Services/Push/Vapid.php), der private Teil verschlüsselt) – reines
OpenSSL, keine zusätzliche Bibliothek. Pünktlich wird es mit der
Zeitsteuerung (siehe [Sicherung und Umzug](#sicherung-und-umzug)).

## Blöcke zum Aufdecken

Für Karteikarten, Lösungen und lange Details: eine sichtbare Zeile, darunter ein
verdeckter Teil ([spoiler.ts](../resources/js/editor/extensions/spoiler.ts), auf
Basis von `@tiptap/extension-details`). Gespeichert als zugeklapptes
Obsidian-Callout – `> [!spoiler]- Frage`, die Antwort in Zeilen mit `> ` darunter;
jedes andere zugeklappte Callout (`[!faq]-` …) wird genauso gelesen und als
`spoiler` zurückgeschrieben, offene (`+` oder ohne Zeichen) bleiben Zitate.

Aufdecken wird **nie gespeichert**: Beim Öffnen ist alles wieder zu – sonst
änderte jeder Blick die Notiz, und Lesende könnten gar nicht aufdecken. Die
Vorschau der Notizliste und Auszüge im Posteingang lassen den verdeckten Teil
weg (`Markdown::covered()`), Suche und MCP lesen alles. Druck und
ENEX-Export zeigen ihn offen unter fettem Titel, der Obsidian-Import übernimmt
zugeklappte Callouts, der Notion-Import Toggles (`<details>`).

## Kalender

Eine Notiz kann zu **einem Tag** gehören (`notes.date`, `Y-m-d` ohne Uhrzeit und
Zeitzone – der 4. November ist überall der 4. November). Gesetzt wird er im
Editor unter dem Titel, über MCP (`createNote`/`updateNote` mit `date`) oder beim
Einlesen: aus `date` im Kopf einer Markdown-Datei und aus dem Namen einer
Tagesnotiz (`2026-11-04.md`). Der Markdown-Export schreibt ihn als `date` in
den Kopf, die Sicherung als `date` je Notiz.

**Aufgaben mit Termin** stehen nur im Text: `- [ ] Angebot schicken >2026-11-12`.
[DatedTasks](../app/Support/Text/DatedTasks.php) liest sie beim Anzeigen aus dem
Markdown (Codeblöcke ausgenommen) – es gibt keine zweite Tabelle, die aus dem
Takt geraten könnte, und jede andere App liest sie als normale Aufgabe. Das
Abhaken im Kalender schreibt das Kästchen in der Zeile um, aber nur, solange
die Zeile noch die gezeigte Aufgabe ist. Der Editor hebt `>JJJJ-MM-TT` hervor und
macht aus `>heute ` / `>morgen ` das Datum
([date-tokens.ts](../resources/js/editor/extensions/date-tokens.ts)). Damit niemand
das Format kennen muss, bietet ein `>` in einer Aufgabe die üblichen Tage an
([day-command.ts](../resources/js/editor/extensions/day-command.ts)); das
Kalender-Symbol der Werkzeugleiste, `/Aufgabe mit Termin` und ein Klick auf einen
markierten Tag öffnen die Datumsauswahl
([task-days.ts](../resources/js/editor/task-days.ts)). Im Text landet immer nur
`>JJJJ-MM-TT`.

Die Ansicht `calendar:JJJJ-MM-TT` ([Calendar](../app/Services/Notes/Calendar.php),
`note-list/calendar.blade.php`) zeigt **Monat** (Punkte, darunter der gewählte
Tag), **Woche** (alle sieben Tage), **Tag** oder **Agenda** (die nächsten 30
Tage, nur die mit etwas darin) – jeweils Überfälliges, solange heute dabei ist,
Aufgaben und Notizen. Welche der vier, merkt sich die Sitzung wie die Sortierung
der Liste. Wochenbeginn und die
Vorlage für Tagesnotizen sind Einstellungen des Kontos; die Platzhalter einer
solchen Vorlage nennen den Tag im Kalender, nicht heute. MCP hat dazu das
Werkzeug `listCalendar` für bis zu 92 Tage.

## Geprüft

- `composer check` prüft den Server: Pint (Laravel-Stil, `declare(strict_types=1)`),
  Larastan auf Stufe 8 und Pest. Die Feature-Tests fahren gegen eine Datenbank
  im Speicher: Konten und Zugangscode, Rollen, Papierkorb-Kaskaden,
  Ordnerzyklen, Suche mit Akzenten, Versionsregeln, Offline-Abgleich mit
  Konflikt, stückweiser Upload mit Bereichsabfragen, Sicherung als Rundreise,
  alte Sicherungen, die Druckansicht (HTML aus Notizen wird maskiert), die
  Texterkennung, die Prüfung von Update-Paketen (fremder
  Schlüssel, veränderte und zusätzliche Dateien, Pfade nach oben) und das
  Rendern aller Livewire-Komponenten. Die Unit-Tests prüfen die reinen
  Bausteine und den Tausch der Ordner bei Updates auf einem Wegwerfverzeichnis.
- Die Browser-Tests (`tests/Browser`, Pest mit Playwright) bedienen die gebaute App in einem echten Chromium:
  Anmelden, Schreiben mit Neuladen, Labels, Titel und Text ohne Konflikt, Ordner anlegen und umbenennen,
  Verschieben per Menü und per Ziehen, Papierkorb hin und zurück, Suche ohne Umlaute, Mehrfachauswahl, die
  Rechte von Lesern, jede Seite ohne JavaScript-Fehler (hell und dunkel), schmale Fenster, das Handbuch samt
  Bildern und Sprungmarken sowie die Handyansicht. Jeder Test hat ein Zeitlimit von 30 Sekunden – eine
  eingefrorene Seite lässt die Prüfung scheitern, statt sie hängen zu lassen.
- `npm run check` prüft die Browser-Module: TypeScript (strict), ESLint,
  Prettier und Vitest.
