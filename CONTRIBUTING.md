# Contributing to Snowfox Notes

Thank you for wanting to help. Snowfox is a small project, maintained in spare time, so a little preparation on your side goes a long way.

Issues and pull requests are welcome in English or German.

## Before you start

- **Security issues never go into a public issue.** Report them privately as described in [SECURITY.md](SECURITY.md).
- **Bugs:** open an issue with the steps to reproduce, what you expected, what happened, and the version (Settings → System).
- **Larger changes or new features:** please open an issue first and describe the idea. Snowfox deliberately stays small: it runs on plain PHP web hosting, without a database server, cron or SSH. A feature that needs any of those is unlikely to be merged, and it is better to find that out before you write the code.
- **Small fixes** (typos, translations, obvious bugs) can go straight into a pull request.

## Setting up

The easiest way is [Laravel Sail](https://laravel.com/docs/sail) with Docker. You need neither PHP nor Node on your machine. The README explains the first start under [Development → With Laravel Sail](README.md#with-laravel-sail-docker). After that, the `Makefile` covers the everyday commands. `make` on its own lists them all:

```bash
make containers-start   # start the app and Mailpit
make install            # dependencies, migrations, caches – also after switching branches
make install-fresh      # the same with a fresh database full of demo data
make frontend-dev       # Vite with hot reload
```

`make install-fresh` fills the database with the demo collection behind the manual's screenshots. Every demo account's password is `geheim1234`.

Without Docker you need PHP 8.5 with `pdo_sqlite`, `mbstring`, `openssl`, `fileinfo` and `sockets`, plus Node 24. Then `composer setup` and `composer dev` do the same.

## The database: SQLite, on purpose

Snowfox has no database server: no MySQL, no PostgreSQL, and no database container in `compose.yaml`. Everything lives in **one SQLite file**, `database/database.sqlite`. Next to it is `storage/app/private/`, which holds the uploaded files. This is what lets Snowfox run on plain web hosting and turns a backup into a single ZIP. Keep it that way:

- **No other database.** A change that needs MySQL, PostgreSQL, Redis or a queue worker will not be merged. Sessions live in the database, the cache in files, and jobs run right away (`QUEUE_CONNECTION=sync`).
- **Migrations run by themselves.** On web hosting there is often no command line. On the first request after an update, `App\Http\Middleware\PrepareDatabase` creates the file if it is missing and runs the migrations. So migrations have to work on SQLite and run safely on an existing database full of notes. Test them on a copy of real data, not only on an empty database.
- **Raw SQL is SQLite SQL.** Prefer the query builder. Where raw SQL is needed (`whereRaw`, `DB::statement`), it has to work on SQLite. The search uses SQLite's full-text index (the `notes_fts` table, FTS5), so changes to how notes are stored usually touch `App\Services\Search\Search` as well.
- **Tests use SQLite in memory** (`phpunit.xml`), so they never touch your local file.

Locally, you work on the same file:

```bash
make install-fresh                       # start over: fresh database with demo data
make containers-shell                    # then, inside the container:
sqlite3 database/database.sqlite         #   look into the database
```

Open the database from the shell, which runs as the `sail` user. Don't use `docker compose exec`: it runs as root, and the journal files SQLite writes next to the database would then belong to root, so the app could no longer write. Delete `database/database.sqlite` and the next request starts with an empty instance. The setup code for the first account is then in `storage/app/private/setup-code.txt`.

## Making a change

1. Fork the repository and create a branch from `main`.
2. Make your change, together with tests that cover it.
3. Run the checks:

   ```bash
   make check              # Pint, Larastan, PHP tests, TypeScript, ESLint, Prettier and Vitest
   make run-test-browser   # the browser tests in Chromium, if you changed anything in the interface
   ```

4. Open a pull request against `main`. The CI runs the same checks.

## Conventions

**Code and comments are in English, the interface is German first.** Every text in the interface is written in German in the code and is its own translation key:

- PHP and Blade: `__('Notiz löschen')`, with the English text in [lang/en.json](lang/en.json).
- Browser: `t('Notiz löschen')`, with the English text in [resources/js/lang/en.json](resources/js/lang/en.json).
- Always write keys as literals, never `__($variable)`. The tests look for them in the code and fail when a translation is missing, a placeholder doesn't match, or a translation is no longer used.
- Write whole sentences with placeholders, not pieces glued together.

The section "Sprachen" in [docs/technik.md](docs/technik.md) has the details, including plurals and words with two meanings.

**Code style:**

- PHP follows Pint (`make run-pint` fixes it) with `declare(strict_types=1)` in every file.
- Larastan runs at level 8. Fix the cause of an error. Don't add `@phpstan-ignore`, baseline entries or casts that only silence it.
- TypeScript is strict and formatted with Prettier.

**Where the rules live:** permissions are checked in the services (`app/Services`), not in the components that call them. Livewire actions are closed to readers unless a method allows them explicitly. New code that changes notes, folders or files should go through the existing services so these checks apply.

**Security:** the app holds private notes and is meant to be hosted for others. Keep a few things in mind:

- Requests the server sends on its own go through `OutboundAddress`.
- Text from notes or the AI never reaches the page as raw HTML.
- Files are served inline only if they are images or PDFs.

## Commits and pull requests

- Keep a pull request to one topic. Several small ones are easier to review than one big one.
- Write commit messages as a short sentence in the imperative that says what the change does for the people using Snowfox. For example: "Keep requests of the server out of networks only it can reach".
- Describe in the pull request why the change is needed and how you tested it. Screenshots help for anything visible.

## License

Snowfox Notes is licensed under the [GNU Affero General Public License 3.0](LICENSE) or later. By contributing, you agree that your contribution is published under the same license.
