<p>
    All accounts on an instance work in the <strong>same collection</strong>: the same folders, notes and labels –
    unless a folder is shared only with specific people (see <em>Sharing</em> below). What someone may change
    depends on their <strong>role</strong>.
</p>

<table class="help-table">
    <thead><tr><th>Role</th><th>may</th></tr></thead>
    <tbody>
        <tr><td><strong>Admin</strong></td><td>do everything – including creating, editing and removing accounts, assigning roles, AI keys, updates, the trash period, cleaning up, importing old backups</td></tr>
        <tr><td><strong>User</strong></td><td>create and change notes, folders, labels and PDFs, import Markdown, download the ZIP backup – but not manage anything</td></tr>
        <tr><td><strong>Reader</strong></td><td>read, search, keep things offline, export and print single notes, ask the AI-Assistant</td></tr>
    </tbody>
</table>

<p>
    Readers don’t even see the buttons for creating and editing; notes open read-only for them. The decision is
    made on the server – even a tampered-with browser can’t change anything.
</p>

<x-help.figure name="einstellungen-mitglieder" alt="Member management with role and AI access per account">
    Settings → Members: role and AI access per account, below that creating a new account.
</x-help.figure>

<h3>Managing accounts</h3>
<p>Under <strong>Settings → Members</strong>, admins find:</p>
<ul>
    <li>all accounts with their role – switching it is all it takes,</li>
    <li>the checkbox <strong>May use AI</strong> per account (admins always may),</li>
    <li>the pen for renaming and setting a password (signs the account out on all devices) and the trash can for removing – the notes of a removed account are kept,</li>
    <li><strong>New account</strong> with name, password, role and AI access.</li>
</ul>
<p>
    Under <strong>Settings → Invites</strong> you find the <strong>invite code</strong> to copy or renew, plus the
    role that new accounts get when people sign up themselves – <em>Reader</em>, <em>User</em> or <em>Off</em>.
</p>
<x-help.tip kind="warning">
    Nobody can remove or demote the last admin – so no instance locks itself out.
</x-help.tip>

<h3>Mentioning someone</h3>
<p>
    With <kbd>&#64;</kbd> in the text you mention a person in the note. They see it in their
    <a href="#finden">Inbox</a>. While editing, every note shows who created it and who last edited it.
</p>

<h3>Sharing: who sees a folder</h3>
<p>
    Every top-level folder is either <strong>for everyone</strong> on the instance – as before – or only for
    specific people. In the folder’s menu, under <em>Sharing …</em>, you choose:
</p>
<ul>
    <li><strong>Everyone on this instance</strong>: every account sees it.</li>
    <li><strong>Only me</strong>: nobody else sees it in the app – not even admins. A lock in the sidebar shows this.</li>
    <li><strong>Specific people</strong>: you choose who can <em>view</em> it and who can <em>edit</em> it.</li>
</ul>
<p>
    Sharing applies to the folder with all subfolders and notes in it – including search, labels, images, the
    Inbox and the AI. Anyone who may only view a folder can’t change anything in it; a new note then lands on the top
    level, and whatever you wrote there offline ends up in the note’s versions. Renaming or deleting a label changes
    it only on the notes you may edit. The decision is up to whoever owns the folder: the person who created it –
    folders from before sharing existed belong to the instance’s first account, and admins decide for folders
    without an owner.
</p>
<x-help.tip kind="note">
    If you move a subfolder out of a private folder, it stays private. If you move a folder into another one,
    whoever sees the new folder sees it. Notes on the top level, outside any folder, are always visible to everyone.
    When an account is deleted, folders only it could see go with it; shared folders pass to one of the people they
    are shared with. Whoever runs the server can technically get at all data – sharing controls who sees it in the
    app. A backup contains what the person downloading it may see. Admins can additionally back up the
    <strong>whole instance</strong>, with all private folders; every such backup is logged with time and name.
</x-help.tip>
