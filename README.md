<p align="center">
  <img src="public/icon-192.png" width="96" height="96" alt="">
</p>

<h1 align="center">Snowfox Notes</h1>

<p align="center"><strong>Own your notes.</strong></p>

<p align="center">
  A notes app for your own server. It runs on plain PHP web hosting, with no database server, no Cron and no SSH.
</p>

<p align="center">
  <a href="https://snowfoxnotes.com">snowfoxnotes.com</a> · English · <a href="README.de.md">Deutsch</a>
</p>

![The three columns of Snowfox Notes: sidebar, note list and editor](public/help/uebersicht.webp)

<sub>The screenshots show the German interface. The app speaks German and English.</sub>

## Why Snowfox

Most notes apps hold your notes for you. With Snowfox, four things stay yours:

- **Your data.** Everything lives on your server, in one SQLite file and one folder of attachments. A backup is a single ZIP.
- **Your code.** Free software under the AGPL. You can read it, change it and run your own version.
- **Your way out.** Export everything as a folder of Markdown files or as ENEX. Obsidian, Notion, Joplin, Evernote and Apple Notes can read what you take with you.
- **Your look.** Your name and logo, nine accent colors, light and dark, your choice of fonts, your own CSS.

There is no tracking and no account with us. The app only talks to the outside world for the things listed under [What leaves your server](#what-leaves-your-server).

## What it does

**Writing.** An editor that feels like a word processor and saves plain Markdown: headings, lists, tasks, tables, code, images, attachments, Mermaid diagrams, links between notes with backlinks, a `/` menu for every block type, and a version history for every note.

**Organizing and finding.** Folders nested as deep as you like, labels, full-text search that also reaches into PDFs, a media library, a trash, and bulk actions.

**Calendar and tasks.** Month, week, day and agenda views. Give a note a date, or a task a due date right in the text: `- [ ] Send the offer >2026-11-12`. Daily notes, and a morning reminder by email or push.

**Learning.** Reveal blocks work as flashcards: a question stays visible, the answer stays covered until you click. Learning templates schedule the next review in the calendar.

**Templates.** 23 ready-made templates for work, journaling, learning and personal life, in German and English. A template can be a single note or a whole folder structure. Placeholders fill in dates, and packages let you pass templates on.

**PDFs.** Read them, write on them with a pen or highlighter, and keep notes per page. Search finds what is in them: your browser reads their text, and scans too, without anything leaving your server. If you prefer, Mistral can read the scans instead.

**Working together.** Admin, User and Reader roles. A top-level folder is open to everyone on the instance, private to you, or shared with specific people, each with read or write access. `@` mentions land in an inbox.

**On the go.** Install it as a web app on your phone or tablet. Keep single notes, whole folders or everything offline, and edit without a connection. On Android you can share straight into the app.

**Your AI, if you want one.** The AI-Assistant stays off until an admin chooses who answers: OpenAI, Mistral, or a server of your own such as Ollama or LM Studio, so your notes never leave your hardware. It searches, summarizes and rewrites, and it proposes changes that only happen once you accept them. Text it writes into a note stays marked as AI text, in exports too. Or connect Claude, ChatGPT or another client through the [Model Context Protocol](#connect-your-ai-mcp); it works with your account's rights, and MCP also stays off until an admin turns it on.

**Running it.** Automatic backups with an optional WebDAV copy, updates from the settings page, two-factor sign-in, and a full manual with screenshots built into the app at `/hilfe`.

<table>
  <tr>
    <td width="50%"><img src="public/help/kalender.webp" alt="Calendar with month view and the tasks of the selected day"></td>
    <td width="50%"><img src="public/help/aufdecken.webp" alt="A language note with reveal blocks used as flashcards"></td>
  </tr>
  <tr>
    <td width="50%"><img src="public/help/pdf.webp" alt="A PDF with handwritten annotations"></td>
    <td width="50%"><img src="public/help/dunkel.webp" alt="The app in dark mode"></td>
  </tr>
</table>

## Install

You need PHP 8.5 or newer with `pdo_sqlite`, `mbstring`, `openssl` and `fileinfo`. `curl` and `zip` are optional but recommended. Use HTTPS: offline mode, the installable app and push only work there.

### On web hosting, by FTP

1. Download `snowfox-notes-release.zip` from the [latest release](../../releases/latest).
2. Unpack it and upload the contents. Or upload the ZIP and unpack it in your provider's file manager.
3. Make `storage/` (with its subfolders), `bootstrap/cache/` and `database/` writable: `chmod 775`.
4. Open `https://your-domain/public/check.php`. It tells you whether PHP, extensions, permissions and HTTPS are in order. If your web root points at `public/`, the address is `https://your-domain/check.php`.
5. Open the app. The database creates itself on the first request.

Point your web root at `public/` if your provider lets you. If not, the included `.htaccess` forwards everything there and locks the rest.

### Create the first account

The first visit asks for a name, a password and the invite code. Each instance rolls its own code and keeps it in `storage/app/private/setup-code.txt` until the first account exists, so only the person who set up the server can read it. With SSH, `php artisan notes:invite-code` shows it too. It is never shown on the sign-in page. Otherwise the instance would belong to whoever came by first.

The first account is an admin. Under Settings → Invites you decide whether others can sign up with the code, and under Settings → Members you manage accounts.

### On a server with SSH

```bash
composer install --no-dev -o
npm ci && npm run build
cp .env.example .env
php artisan key:generate
```

Then point the web root at `public/`. Migrations run by themselves on the next request.

## Update

An admin uploads the new `snowfox-notes-release.zip` under Settings → System. Each file is checked against the package's manifest, the app swaps its folders, and the previous version stays one click away. Where PHP may not change the program folder, `check.php` tells you, and an update by FTP works too: upload everything except `.env`, `database/database.sqlite` and `storage/app/private/`. Your data is never touched either way.

Once a day the app checks whether there is a new version and shows admins a dot. It never downloads anything by itself, and admins can turn the check off under Settings → System.

## Moving in and out

**In:** Settings → Backup and import reads an Obsidian vault as a ZIP (or any folder of Markdown files), a Notion export (Markdown & CSV) and Evernote ENEX files. Folders, images, attachments, links between notes, tags and dates come along.

**Out:** Under *For other apps*, everyone with write access can download what they can see, as a Markdown folder or as ENEX.

**Backup:** One ZIP holds your notes, folders, labels, templates, versions, annotations, recognized PDF text and all files. Admins can schedule this daily or weekly, keep a number of archives, and send a copy to a WebDAV folder such as Nextcloud. **Keep `storage/app/instance-key`** when you move: it encrypts sessions and stored secrets.

## Connect your AI (MCP)

An admin turns on the MCP server under Settings → MCP server. After that, every account can connect its own client:

- **claude.ai and ChatGPT** sign in with OAuth. Add `https://your-domain/mcp` as a custom connector.
- **Claude Code, Claude Desktop and Cursor** use an access key from Settings → Connections:

```bash
claude mcp add --transport http snowfox-notes https://your-domain/mcp --header "Authorization: Bearer sfn_…"
```

The AI can work with folders, labels, notes, PDFs, the calendar, templates and your inbox, and it only sees what your account sees. It changes something only if both your account and the key are allowed to write. It cannot mention people, because that sends a real person a message.

## What leaves your server

Nothing leaves without a reason you can switch off:

| What | When | Goes to |
| --- | --- | --- |
| Chats with the AI-Assistant | Only if an admin chooses OpenAI or Mistral for it | That service: your messages and the notes the AI-Assistant reads |
| Dictation | Only if an admin chooses OpenAI or Mistral for it | That service: the recording |
| PDFs with scanned pages | Only if an admin chooses Mistral for scans and stores a key; PDFs in restricted folders stay here unless allowed separately | Mistral, as a whole file; it is deleted there afterwards |
| Update check | Once a day when an admin opens the app; can be turned off | The update feed (`NOTES_UPDATE_FEED`) |
| Template catalog | Only if one is configured and someone opens it | The address in `NOTES_TEMPLATE_CATALOG` |
| Backups | Only if a WebDAV folder is configured | Your WebDAV server |
| Email | Only if a mail account is configured | Your mail server |
| Push reminders | Only on devices that turned them on | An empty wake-up signal through the browser's push service; the text never passes through it |
| Your notes via MCP | Only if you connect an AI client | The AI provider you chose |

## Good to know

Better you read this here than find out later:

- **Not end-to-end encrypted.** Notes are stored as plain text on the server. Whoever runs the server can read them.
- **No live co-editing.** If two people write in the same note at the same moment, the last save wins. The overwritten text ends up in the version history, and nothing is lost.
- **No native apps.** Snowfox is a web app you can install on your device.
- **Update packages are not signed.** The check catches broken uploads but does not prove who made a package. An admin can run any code this way, so hand out the role carefully.
- **Set `APP_URL` in the `.env`** to the address of your instance. Links in mails (a new password, confirming an address) are built from it. Without it they follow the address of the request, and then only your web server stands between a forged host name and those links.
- **Sharing into the app works on Android only.** Apple doesn't support it for web apps.
- **One instance is built for a family or small team**, not for thousands of accounts.
- **The AI-Assistant is optional and comes without any guarantee.** Its answers can be wrong. If an admin switches on OpenAI or Mistral, notes the AI-Assistant reads go to that service – the operator of the instance is responsible for data protection there, including a data processing agreement with the provider where the law asks for one. With a server of your own (Ollama, LM Studio …), the model has to support tool calling for proposed changes to work.

More on this in the [security policy](SECURITY.md).

## Development

```bash
composer setup    # install, .env, key, migrations, build
composer dev      # server, Vite and logs in one window
composer check    # Pint, Larastan (level 8) and Pest, including browser tests
npm run check     # TypeScript, ESLint, Prettier and Vitest
scripts/build-release.sh   # builds snowfox-notes-release.zip
```

Node is only needed to build and test. The browser tests and the manual's screenshots need `npx playwright install chromium` once.

Built with Laravel, Livewire, Alpine, SQLite, TipTap and pdf.js. The server does the work. The browser only runs what has to run there: the editor, the PDF viewer, gestures and menus.

The technical documentation is in [docs/technik.md](docs/technik.md). It is written in German, and so are the interface texts in the code, which double as translation keys. Code and comments are in English.

### With Laravel Sail (Docker)

No PHP or Node on your machine? [Laravel Sail](https://laravel.com/docs/sail) runs the app in Docker with PHP 8.5 and [Mailpit](https://mailpit.axllent.org) for sent mails. The database stays SQLite.

```bash
cp .env.example .env   # then switch on the lines in the "Laravel Sail" block
docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/app" -w /app composer:2 \
    composer install --ignore-platform-req=ext-sockets
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
touch database/database.sqlite
./vendor/bin/sail artisan migrate
./vendor/bin/sail npm ci --ignore-scripts
./vendor/bin/sail npm run dev
```

The app is then at http://localhost:8000 (`APP_PORT`), Mailpit at http://localhost:8025. Every command from above runs the same way through Sail, for example `./vendor/bin/sail composer check`. Use `sail` for commands, not `docker compose exec`: that runs as root and leaves files in `storage` the app can no longer write. If a port is already taken, set `APP_PORT`, `VITE_PORT` or `FORWARD_MAILPIT_DASHBOARD_PORT` in `.env`. `./vendor/bin/sail down` stops the containers.

The `Makefile` has shortcuts for the everyday commands, such as `make run-test`, `make check` or `make install`. `make` on its own lists them all.

Want to help? [CONTRIBUTING.md](CONTRIBUTING.md) explains how to set up, test and send a change.

## Security

Please don't report vulnerabilities in public issues. [SECURITY.md](SECURITY.md) explains how to report them and what the security model is.

## License

Snowfox Notes is free software under the [GNU Affero General Public License 3.0](LICENSE) or later (`AGPL-3.0-or-later`). You may use, change and pass it on, also commercially. If you pass on a **modified** version or offer it to others over a network, you must give them its complete source code under the same license.

The manual links to the source code for that reason. If you run a modified version, set `NOTES_SOURCE_URL` in your `.env` to your own code.
