# Security policy

English · [Deutsch](SECURITY.de.md)

Snowfox Notes holds people's private notes, so security reports are welcome. Thank you for taking the time.

## Reporting a vulnerability

**Please don't open a public issue.** Report it privately through GitHub instead: [Report a vulnerability](../../security/advisories/new).

Please include:

- what an attacker can do, and which role or access they need for it
- the steps to reproduce it, ideally on a fresh instance
- the version, shown under Settings → System
- your name for the credits, if you'd like to be named

Please test on your own instance only, and don't access other people's data.

## What happens next

Snowfox is a small project, maintained in spare time. Our aim:

- to confirm your report within 7 days
- to tell you within 30 days what we plan to do
- to publish a fix as soon as we can, then a security advisory that credits you, if you wish

Please give us the chance to publish a fix before you talk about the issue in public.

## Supported versions

Only the latest release gets security fixes. Admins see a notice in the app when there is a new one.

## What counts as a vulnerability

These are the things we most want to hear about:

- Seeing or changing notes, folders or files without permission: bypassing roles, folder sharing or the Reader role
- Bypassing sign-in, two-factor sign-in, password reset or the invite code
- Flaws in OAuth or the access keys of the MCP server, or an AI client getting more rights than its account and key
- Cross-site scripting through notes, imports, templates, template packages, file names or PDFs
- Paths that escape the program folder in update packages, backups or imports
- Stored secrets leaking, such as the instance key, API keys, the SMTP password or two-factor secrets
- Data that remains on a device after signing out

## What doesn't

Some things are limits of the design, not vulnerabilities. They are listed under the security model below. Also out of scope:

- Anything that already requires the Admin role, unless it crosses a boundary named below
- Attacks that require control of the server or of the victim's unlocked device
- Volume attacks and rate limits on shared hosting
- A vulnerable dependency with no way to reach it through Snowfox
- Hardening suggestions without a concrete attack, such as missing headers. Those are welcome as a normal issue

## Security model

**Whoever runs the server can read everything.** Notes and files are stored unencrypted on the server. There is no end-to-end encryption. Secrets are encrypted with the instance's key: API keys, the SMTP and WebDAV passwords, two-factor secrets and the private push key. Passwords are hashed. Of access keys, password reset links and recovery codes, only hashes are stored.

**The Admin role is trusted.** Update packages are not signed. The manifest catches damaged packages but does not prove who built one, so an admin can run any code on the server this way. Admins can also add CSS that applies to all users.

**Restricted folders are hidden from admins in the app, but not from the instance.** An admin doesn't see other people's restricted folders. An admin can however download a backup of the whole instance, which includes them. Every such backup is logged with time and name, is shown in the settings, and the sharing dialog says so openly. If an admin could get at a restricted folder in any other way, please report it.

**Access control has one place for each question.** Roles are checked through gates and Livewire attributes, and new Livewire methods are closed to Readers until they are explicitly opened. Reading is filtered by global scopes, for every query. Writing is checked by policies, at the service methods that make the change, no matter whether the editor, MCP or an offline device calls them.

**MCP is off by default.** It works with the rights of the connected account, and it writes only if both account and key are allowed to. What a connected AI reads goes to its provider. Whether you trust that provider is up to you.

**PDFs are read in the browser by default.** Text and scans stay on the instance and the devices of its users. Only if an admin chooses Mistral do PDFs with scanned pages go there, as a whole file, and they are deleted there afterwards. PDFs in restricted folders stay out of this unless an admin allows them separately. A browser can hand in the text of PDFs its account may open. That text only fills pages without text and never replaces any, but it is not verified against the file.

**Offline copies live on the device.** Notes kept offline are stored unencrypted in the browser. Signing out removes them, and so does another account signing in on the same device.

**There is no full Content Security Policy yet.** Alpine would need its CSP build first. Escaping is what protects against XSS, so please report any gap in it.

**Backups are not encrypted.** A backup ZIP holds notes and files in the clear. Keep it as safe as the server itself.

## Running your own instance safely

- Use HTTPS. Once the app has been opened over HTTPS, it redirects there and sends HSTS.
- Point the web root at `public/` if your provider allows it.
- Hand out the Admin role sparingly, and turn on two-factor sign-in for admin accounts.
- Install updates soon after they are released.
- Treat `storage/app/instance-key`, `.env` and your backups as secrets.
- Only install update packages and template packages from sources you trust.
