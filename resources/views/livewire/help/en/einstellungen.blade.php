<p>
    You reach Settings at the bottom of the sidebar. On the left, the sections are arranged in two groups:
    <strong>Personal</strong> applies only to your account or the device you are using right now,
    <strong>This instance</strong> to everyone who works with this server. What you see depends on your role:
    readers see the personal sections and <em>Data</em>, users also see <em>Backup and import</em>, admins see all
    sections. <em>AI-Assistant</em> appears for admins and for everyone who may use the AI-Assistant.
</p>

<h3>Account</h3>
<p>
    Change your <strong>name</strong> (it appears as the author of new notes and is your sign-in name), change your
    <strong>password</strong> – other devices are signed out when you do – and <strong>sign out</strong>. When you
    sign out, the app deletes what was kept offline on this device; if any of it hasn’t reached the server yet, it
    asks first.
    If the instance runs without HTTPS, the app warns you here: without encryption, your password and notes would
    travel across the network in plain text.
</p>
<p>
    An <strong>email address</strong> is optional. With it you can sign in instead of using your name, and reset a
    forgotten password yourself. You confirm a new address through a link you receive by email – only then are
    links for a new password sent there, and only then does it belong firmly to your account: as long as it is
    unconfirmed, another account can take it over. Names contain no <code>@</code> – that is how sign-in recognizes an
    address.
</p>
<p>
    With <strong>two-factor sign-in</strong>, Snowfox asks for a six-digit code from an authenticator app (such as
    Aegis, Google Authenticator, 1Password or Bitwarden) after your password. Under <em>Set up</em> you scan the QR
    code and enter the first code. After that you get ten <strong>recovery codes</strong> – keep them safe: each one
    replaces the app once, in case your phone is gone. Turning it off and getting new codes require your password.
</p>
<p>
    At the very bottom you can <strong>delete your account</strong>, after entering your password. Your Inbox and
    your connections go with it; the notes stay, because they belong to everyone on this instance. The last admin
    can’t be deleted.
</p>
<x-help.figure name="einstellungen-konto" alt="The Account settings with name, password and sign out">
    Settings → Account.
</x-help.figure>

<h3>Appearance</h3>
<p>
    How the app looks – this applies to your account on all devices (only the name under the icon stays with each
    device), and every change takes effect right away:
</p>
<ul>
    <li><strong>Mode</strong>: Automatic (follows the system), Light or Dark,</li>
    <li><strong>Accent color</strong> for buttons, selection, links and the app icon,</li>
    <li><strong>Name under the icon</strong> on the home screen – handy together with the accent color when several instances sit side by side.</li>
</ul>
<x-help.figure name="einstellungen-darstellung" alt="The Appearance settings with mode, accent color and the name on the home screen">
    Settings → Appearance.
</x-help.figure>

<h3>Reading</h3>
<p>
    How the text of your notes looks. The <strong>preview</strong> at the top shows a sample note with font, size,
    spacing and line width; the dashed edges mark the width of the text column. This applies to your account on
    all devices – only the <strong>font size</strong> is set per device, because a phone often calls for a different
    one than a laptop.
</p>
<ul>
    <li><strong>Font</strong> for the whole app: the system font, <em>Atkinson Hyperlegible</em> (for low vision), <em>Lexend</em> (calm reading), <em>OpenDyslexic</em> (for dyslexia) or <em>Literata</em> (a serif font). Your server delivers all fonts itself,</li>
    <li><strong>Font size</strong> for the text of notes (Small, Normal, Large, Extra large) – on phones too,</li>
    <li><strong>Line spacing</strong> (Normal, Wide, Extra wide),</li>
    <li><strong>Line width</strong> (Narrow, Normal, Wide) – on phones, the full width always applies.</li>
</ul>
<x-help.figure name="einstellungen-lesen" alt="The Reading settings with preview, font and font size">
    Settings → Reading.
</x-help.figure>

<h3>Accessibility</h3>
<ul>
    <li><strong>Contrast</strong>: <em>Increased</em> makes secondary text darker and lines stronger,</li>
    <li><strong>Underline links</strong>, so they aren’t recognizable by color alone,</li>
    <li><strong>Animations</strong>: <em>Reduced</em> turns off animations and smooth transitions.</li>
</ul>
<p><em>Automatic</em> follows the matching accessibility setting of your device in each case.</p>
<x-help.figure name="einstellungen-bedienungshilfen" alt="The Accessibility settings with contrast, underline links and animations">
    Settings → Accessibility.
</x-help.figure>

<h3>Notes and start</h3>
<p>
    Where Snowfox starts – in <em>All notes</em>, <em>Pinned</em>, the <em>Inbox</em> or a folder – and which folder
    new notes land in when none is open. Also whether the list shows a line of text below each title, and whether
    the editor underlines typos. Under <em>Sidebar</em> you switch off entries you do not need – the calendar,
    templates or media, say; <em>All notes</em>, the folders and the trash always stay. This applies to your
    account on all devices.
</p>
<p>
    Under <strong>Reminders</strong> you switch on a message in the morning: at the time you choose, Snowfox tells you
    what is due today – tasks, notes dated today, news in the inbox. With nothing due, nothing comes. It comes
    <em>by e-mail</em> (your account needs a confirmed address for that) and as a <em>push notification</em> on every
    device you switch it on – phone, laptop, tablet, each by itself. On iPhone and iPad push only works once Snowfox
    is on the home screen. <em>Send now</em> shows you right away what it looks like.
</p>

<h3>This device</h3>
<p>This, too, applies only to this device:</p>
<ul>
    <li><strong>Available offline</strong>: Only marked or Everything, plus the “Manage …” overview,</li>
    <li><strong>Show tour again</strong>, <strong>What’s new</strong> – the news of the latest version, which appear once by themselves after an update – and the overview of <strong>keyboard shortcuts</strong>.</li>
</ul>
<x-help.figure name="einstellungen-geraet" alt="The This device settings with Available offline, tour and keyboard shortcuts">
    Settings → This device.
</x-help.figure>

<h3>Connections</h3>
<p>
    This is where you connect your own AI – Claude, for example – to your notes. It works through
    <strong>MCP</strong> (Model Context Protocol), an open standard that many AI apps understand. The AI can then
    search, read notes and PDFs and – if you allow it – create, change and move notes and move them to the Trash. It
    acts with the permissions of your account; whatever it changes appears under your name in the version history.
</p>
<p><strong>With sign-in</strong> – for claude.ai and ChatGPT:</p>
<ol>
    <li>Copy the <strong>address</strong> under “Connect with sign-in”.</li>
    <li>Add it in your AI as a custom connector – in claude.ai under Settings → Connectors, in ChatGPT in the settings for apps and connectors.</li>
    <li>The AI sends you here: sign in, choose <em>Read only</em> or <em>Read and change</em> and tap <strong>Allow</strong>.</li>
</ol>
<x-help.figure name="oauth-zustimmung" alt="The page where you allow an AI app access, with the choice between Read only and Read and change">
    claude.ai wants access: you decide what the app may do. Below the name it says where you go back to afterwards.
</x-help.figure>
<p><strong>With a key</strong> – for Claude Code, Claude Desktop, Cursor and similar apps:</p>
<ol>
    <li>Give the new key a <strong>name</strong>, such as “Claude on the laptop”, and decide whether it may <strong>change</strong> notes.</li>
    <li><strong>Create key</strong> – it is shown exactly once. Copy it right away.</li>
    <li>Choose your app and take over the ready-made command or configuration.</li>
</ol>
<p>
    All connected apps are listed under <em>Connected apps</em>; with <strong>Disconnect</strong>, an app can no
    longer get in. The section is there as soon as an admin has turned on MCP.
</p>
<x-help.figure name="einstellungen-verbindungen" alt="The Connections settings with a new key and the instructions for Claude Code">
    Settings → Connections: a freshly created key with the command for Claude Code.
</x-help.figure>
<x-help.tip kind="note">
    Treat a key like a password: whoever has it can get at all notes on this instance with your permissions.
</x-help.tip>

<h3>MCP server <span class="help-badge">Admin</span></h3>
<p>
    Here admins turn MCP on or off for the whole instance. When it is off, no AI app gets in; the connections are
    kept for later. Below that are the connections of all accounts – each one can be disconnected here.
</p>
<x-help.figure name="einstellungen-mcp" alt="The MCP server settings with the switch and the list of all connections">
    Settings → MCP server.
</x-help.figure>

<h3>Branding <span class="help-badge">Admin</span></h3>
<p>
    This is where you make the instance your own: a custom <strong>name</strong> (in the browser tab, on the sign-in
    page, in emails and in the authenticator app), a <strong>logo</strong> (PNG, JPEG or WebP), a
    <strong>color</strong> for everyone who hasn’t chosen an accent color of their own, a <strong>welcome
    message</strong> on the sign-in page and links to the <strong>legal notice</strong> and the <strong>privacy
    policy</strong>. Anything left empty stays as Snowfox Notes.
</p>
<p>
    Under <strong>Custom CSS</strong>, advanced users can adjust the interface themselves – the rules apply to everyone
    and come after the app’s own styles. If something makes the interface unusable, empty the field and save;
    Settings always stay reachable for that.
</p>

<h3>Members and invites <span class="help-badge">Admin</span></h3>
<p>
    Under <strong>Members</strong>, admins manage the accounts and their roles, under <strong>Invites</strong> the
    invite code and what a self-created account becomes. More on this under
    <a href="#zusammenarbeit">Working together</a>.
</p>
<x-help.figure name="einstellungen-einladungen" alt="The Invites settings with the invite code and the role for new accounts">
    Settings → Invites.
</x-help.figure>

<h3>Email <span class="help-badge">Admin</span></h3>
<p>
    For Snowfox to send emails – links for a new password and for confirming addresses – an admin enters the
    <strong>SMTP server</strong> here: server, encryption (SSL/TLS on port 465 or STARTTLS on 587), username and
    password. You get these details from your web hosting or email provider; often they are the same as for your
    email program. The password is stored encrypted and never shown again.
    With <em>Test email</em> you check whether everything arrives. Without these credentials there is no “Forgot
    password”.
</p>

<h3>Text recognition</h3>
<p>
    Text a PDF contains is always read by the browser itself. Here admins decide who reads <strong>scanned pages</strong>:
    nobody, the browser or <strong>Mistral</strong>. Mistral also needs a key; <strong>Test</strong> checks whether it
    works. Below it you see how far the PDFs have been read.
</p>
<x-help.figure name="einstellungen-texterkennung" alt="The text recognition settings with the choice of who reads scanned pages">
    Settings → Text recognition.
</x-help.figure>

<h3>AI-Assistant</h3>
<p>
    Anyone who may use the AI-Assistant sets here, for this device, how it appears on a phone: with a swipe from the
    right edge or additionally as a button. Admins also choose who answers – at first, everything is off:
</p>
<ul>
    <li><strong>AI-Assistant</strong>: <em>Off</em>, <em>OpenAI</em>, <em>Mistral</em> or <em>Own server</em>, plus the model. <strong>Test</strong> asks the model a short question.</li>
    <li><strong>Dictation</strong>: the same choice for speech to text.</li>
    <li>Below, the <strong>access</strong> for the chosen services: the key for OpenAI or Mistral, and for your own server its address and, if needed, a key. The test asks for the list of models – it costs nothing and shows whether the access is right.</li>
</ul>
<x-help.figure name="einstellungen-assistent" alt="The AI-Assistant settings with the choice of service and the model">
    Settings → AI-Assistant.
</x-help.figure>

<h3>Data</h3>
<p>
    A look at the <strong>collection</strong> – how many folders, notes, labels and files there are and how much space
    is free on the server. Admins set the <strong>trash period</strong> here, can <strong>delete all version
    histories</strong> and, with <strong>Clean up now</strong>, empty the expired Trash, remove orphaned files and
    rebuild the search index.
</p>
<x-help.figure name="einstellungen-daten" alt="The Data settings with collection, trash period and versions">
    Settings → Data.
</x-help.figure>

<h3>Backup and import</h3>
<p>See <a href="#export">Export, printing and backups</a>.</p>

<h3>System <span class="help-badge">Admin</span></h3>
<p>
    Shows the <strong>running version</strong> of the app. Admins install <strong>updates</strong> here: choose the
    new package (the ZIP file of a release), the app checks every single file, and <em>Install now</em> swaps the
    program files – database, files and settings stay untouched. The previous version is kept and can be restored
    with <em>Back to …</em>.
</p>
<p>
    When a <strong>new version is out</strong>, a dot on <em>Settings</em> shows it, and the download link is here.
    For this, Snowfox checks once a day when an admin opens the app – nothing about your instance is sent along.
    Nothing is downloaded or installed by itself. <em>Check for new versions</em> turns this off, <em>Check
    now</em> asks right away.
</p>
<p>
    <strong>Timing</strong> says how reminders come on time and backups run at night too: something has to wake the
    server every few minutes. If your web host has no cron, enter the secret <em>tick address</em> at a free service
    such as cron-job.org; with cron, use the command below it. Without either, both only happen while someone works
    with Snowfox.
</p>
<x-help.figure name="einstellungen-system" alt="The System settings with the running version and the update section">
    Settings → System.
</x-help.figure>
<x-help.tip kind="note">
    An update brings new program code onto the server. So only install packages you built yourself or whose origin
    you know.
</x-help.tip>
