<h3>Exporting and printing single notes</h3>
<p>
    In the note menu under <strong>⋯ → Export</strong> you download a note <strong>as Markdown</strong> – a text
    file that any other notes app can read – or print it <strong>as PDF</strong>. For several notes at once, use
    <a href="#mehrere">selection mode</a>; several Markdown files then come as a ZIP.
</p>

<x-help.figure name="notiz-menue" alt="The menu of a note with Pin, Offline, Move, Versions and Export">
    The note menu with all actions.
</x-help.figure>

<h3>Importing Markdown files</h3>
<p>
    If you drag Markdown or text files (.md, .markdown, .txt) into the window, they become notes in the folder you
    currently have open. Files exported by this app bring along their title, labels, folder path and date; for
    files from elsewhere, the first heading or the file name becomes the title. Alternatively: Settings → Backup and
    import → <em>Import files</em>.
</p>

<h3>Moving over from Obsidian, Notion or Evernote</h3>
<p>
    Under <strong>Settings → Backup and import → From Obsidian, Notion or Evernote</strong> you bring your notes over
    from another app. First export them there:
</p>
<ul>
    <li><strong>Obsidian:</strong> zip the folder of your vault (in Explorer or Finder: right-click → compress).</li>
    <li><strong>Notion:</strong> Settings → Export all workspace content, format <em>Markdown &amp; CSV</em>, including subpages. A large export in several parts works too.</li>
    <li><strong>Evernote:</strong> export a notebook as <em>ENEX</em>. Put several notebooks into one ZIP – each becomes a folder of its own.</li>
</ul>
<p>
    After the upload, Snowfox tells you what it found; <em>Import now</em> then brings everything over, piece by
    piece, with progress. Folders stay folders, images and attachments come along, links between notes point to the
    new notes, tags become labels, and notes keep their dates. Notion databases become a table, each entry a note of
    its own.
</p>
<x-help.tip kind="note">
    Everything goes into a new folder such as <em>Import from Notion</em> that <strong>only you</strong> see at
    first – share it from the folder menu. If you reload the page in between, it carries on where it stopped.
</x-help.tip>

<h3>Taking your notes to another app</h3>
<p>
    Under <strong>Settings → Backup and import → For other apps</strong> you download everything you see in a shape
    other apps read:
</p>
<ul>
    <li>
        <strong>Markdown</strong> – a folder of text files, the way Obsidian keeps a vault. Folders stay folders,
        images and attachments sit in the folder <em>Attachments</em>, links point to the files, labels become tags.
        Obsidian: unpack the ZIP and open the folder as a vault. Notion: Import → <em>Text &amp; Markdown</em>. Joplin
        and Logseq read the unpacked folder.
    </li>
    <li>
        <strong>ENEX</strong> – Evernote's format. Each folder becomes a file of its own and, on import, a notebook
        of its own; images and attachments are inside. Evernote: unpack the ZIP, then File → Import → <em>ENEX</em>.
        Apple Notes on the Mac: File → <em>Import to Notes</em>.
    </li>
</ul>
<x-help.tip kind="note">
    The trash, versions and PDF annotations stay here – the other apps don't know them. For a backup, take the ZIP
    backup below.
</x-help.tip>

<h3>The full backup</h3>
<p>
    Under <strong>Settings → Backup and import → Everything as ZIP</strong> you download the complete collection:
    notes, folders, labels, templates, versions, PDF annotations, recognized PDF text and all files. The archive is
    written while it downloads – even several gigabytes go through.
</p>

<x-help.figure name="einstellungen-sichern" alt="The Backup and import settings">
    Backup and import: ZIP backup, import backup, Markdown files.
</x-help.figure>

<p>
    <strong>Import backup</strong> (admins only) takes this ZIP, the ZIP from the old server and the JSON file from
    the earlier app. The collection is <strong>added to</strong>, not replaced: whatever already exists here in a
    newer state stays unchanged.
</p>
<h3>Automatic backup <span class="help-badge">Admin</span></h3>
<p>
    Under <strong>Automatic backup</strong> Snowfox stores the whole instance <em>daily</em> or <em>weekly</em> as a
    ZIP on the server by itself – the same archive as <em>Download everything</em>, so the private folders of every
    account are in it too. Under <em>Keep</em> you choose how many there may be; the oldest then go by themselves.
    Every backup can be downloaded or deleted there, <em>Back up now</em> starts one right away.
</p>
<p>
    This runs alongside while someone works with Snowfox – for large collections in several short steps, so a cheap
    web host keeps up too. A backup is finished only once it is in the list.
</p>
<p>
    A backup that only lives on the server does not help when the server breaks. So under <strong>Off-site
    copy</strong> you enter a <strong>WebDAV folder</strong> – at Nextcloud, a storage box or on your NAS. Snowfox
    checks the access when you save, sends every new backup there and tidies up there just as on the server. Best
    create an app password just for this.
</p>
<x-help.tip>
    Check now and then that the backups arrive: <em>Status</em> says when the last backup and copy were made – and
    what went wrong, if something did.
</x-help.tip>
