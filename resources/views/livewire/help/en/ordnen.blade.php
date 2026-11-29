<h3>Folders</h3>
<p>
    Folders can be nested as deep as you like. You create a new one with <strong>New → Folder</strong> – it appears
    in the folder you currently have open, and you can name it right away. Right-clicking a folder (on a phone: long
    press) or the <strong>⋯</strong> after its name opens its menu:
</p>
<ul>
    <li><strong>Rename</strong> – the name becomes editable right in the row; <kbd>Enter</kbd> applies, <kbd>Esc</kbd> cancels.</li>
    <li><strong>New subfolder</strong> and <strong>New note</strong> right inside this folder.</li>
    <li><strong>Move to</strong> – into another folder or to the top level.</li>
    <li><strong>Available offline</strong> – takes the whole folder along, subfolders included (see <a href="#offline">Working offline</a>).</li>
    <li><strong>Icon</strong> and <strong>Color</strong> – top-level folders have a color of their own, subfolders take it over.</li>
    <li><strong>Move to trash</strong> – with all subfolders and notes. From there, everything can be restored with one click.</li>
</ul>

<x-help.figure name="ordner-menue" alt="The menu of a folder with icons and colors">
    The folder menu – here for “Reisen” with icon and color choices.
</x-help.figure>

<h3>Drag and drop</h3>
<p>
    Simply drag notes from the list onto a folder in the sidebar – or onto the Trash. Folders can be rearranged the
    same way: drop one above or below another folder to change the order, or right onto a folder to move it inside.
    If you pause briefly over a collapsed folder while dragging, it expands by itself.
</p>

<h3>Labels</h3>
<p>
    Labels are tags that cut across folders – a note can have many of them. You add them in the line below the
    title: type and confirm with <kbd>Enter</kbd>, a comma or a space. Existing labels are suggested as you type.
    Clicking the small × removes a label again, <kbd>⌫</kbd> in the empty field removes the last one.
</p>
<p>
    Labels are written in lower case, and spaces become hyphens (“Home Stuff” becomes
    <code>#home-stuff</code>). In the sidebar you can rename or delete them through their menu – deleting removes
    only the label, not the notes. Both apply to the notes you are allowed to change – in a folder you can only
    view, notes keep their label.
</p>

<h3>Pinning</h3>
<p>
    You pin important notes with the pin above the text or through the note menu. They then sit at the very top of
    every list and also show up under <strong>Pinned</strong> in the sidebar.
</p>

<h3>Calendar</h3>
<p>
    A note can belong to a day – an appointment, minutes, a journal entry. Below the title, tap <strong>Date</strong>
    and pick the day; the × next to it takes it away again. The note stays in its folder but also shows up in the
    <strong>Calendar</strong> in the sidebar.
</p>
<p>
    At the top you choose how the calendar shows: in the <strong>Month</strong> a dot marks days with notes, a
    coloured dot days with open tasks, and below it is what belongs to the chosen day. The <strong>Week</strong>
    shows all seven days one below the other, <strong>Day</strong> just one, the <strong>Agenda</strong> the next 30
    days that have something on. Clicking a day's name opens it on its own; the arrows leaf on. <strong>Create daily note</strong> creates a new note for that day;
    <strong>New → Note</strong> gives it the day too while the calendar is open. Under <strong>Settings → Notes and
    start</strong> you choose a template for daily notes – “Journal”, say – and whether the week starts on Monday or
    on Sunday.
</p>
<p>
    A <strong>task</strong> gets a day too: write it into the line with a <code>&gt;</code> in front, such as
    <code>- [ ] Send the offer &gt;2026-11-12</code>. Then it shows on that day in the calendar, whichever note it is
    in, and can be ticked off there. Open tasks from past days appear under <strong>Overdue</strong> on today.
</p>
<p>
    You need not remember the date format:
</p>
<ul>
    <li>Typing <code>&gt;</code> in a task, the editor offers <em>Today</em>, <em>Tomorrow</em>, <em>Next Monday</em>,
        <em>In a week</em> or <em>Pick a date …</em>.</li>
    <li><strong>Insert → Task with a day</strong> in the toolbar gives the line you are in a day – if it is no task yet, it
        becomes one.</li>
    <li><strong>/Task with a day</strong> creates a task and asks for the day right away.</li>
    <li>A <strong>click on the marked day</strong> moves it to another day or removes it.</li>
</ul>
<p>
    <code>&gt;today</code> or <code>&gt;tomorrow</code> and a space turn into the date as well.
</p>

<x-help.figure name="kalender" alt="The calendar as a month with today below it">
    The month – below it, what belongs to the chosen day.
</x-help.figure>

<x-help.figure name="kalender-woche" alt="The calendar as a week with tasks on several days">
    The week – all seven days one below the other, tasks to tick off.
</x-help.figure>

<h3>Templates</h3>
<p>
    For notes you keep creating the same way – minutes, weekly plans, checklists – there are templates. Open a
    note that should serve as the model and choose <strong>⋯ → Save as template</strong> in the menu. After that
    you find it under <strong>New → From template</strong>. Templates can contain placeholders that are filled in
    when the note is created (the placeholder names stay German):
</p>
<table class="help-table">
    <thead><tr><th>Placeholder</th><th>becomes</th></tr></thead>
    <tbody>
        <tr><td><code>@{{datum}}</code></td><td>24. August 2026</td></tr>
        <tr><td><code>@{{datum-kurz}}</code></td><td>24.08.2026</td></tr>
        <tr><td><code>@{{iso}}</code></td><td>2026-08-24</td></tr>
        <tr><td><code>@{{zeit}}</code></td><td>15:09</td></tr>
        <tr><td><code>@{{wochentag}}</code></td><td>Monday</td></tr>
        <tr><td><code>@{{kw}}</code></td><td>35 (calendar week)</td></tr>
        <tr><td><code>@{{monat}}</code></td><td>August</td></tr>
        <tr><td><code>@{{jahr}}</code></td><td>2026</td></tr>
    </tbody>
</table>
<p>
    Every placeholder takes days on top or off: <code>@{{datum+7}}</code> is a week later, <code>@{{datum-1}}</code>
    the day before. That is how tasks in a template get their day – <code>- [ ] Review >@{{iso+7}}</code> is in the
    calendar a week later once the note is created. Create a template in the calendar on a given day and the
    placeholders speak of that day: the moving-house template on moving day spreads its tasks over the weeks before.
</p>
<p>
    A <strong>whole folder</strong> can become a template too – for every sprint or project, say: at the folder in
    the sidebar, <strong>menu → Save as template</strong>. Using it creates a new folder with all subfolders and
    notes; links between them point to the new notes.
</p>
<p>
    <strong>Templates</strong> in the sidebar shows them all – each as a small page, the way a note from it looks,
    placeholders filled in. A click opens it large; for a whole folder each of its notes can be looked at. From
    there you start with <em>Create note</em>, give it a description and a category under <em>Describe …</em>, edit
    its content or delete it. And you decide <strong>where</strong> new notes go – such as
    <code>Journal/@{{jahr}}</code>: then every journal entry lands in the folder of its year, created when needed.
    Saving a template under a name that exists already replaces the old one.
</p>
<p>
    The gallery has three parts: <strong>My templates</strong>, <strong>Available</strong> – more than twenty
    ready-made templates that come with Snowfox: for journaling (journal, daily plan, reviews, habits), for work
    (meeting, one-on-one, decision, retro, project, sprint), for learning (flashcards, vocabulary, study notes, exam
    preparation) and personal ones (recipe, trip, moving house, budget …); <em>Add to my templates</em>, then change
    them as you like. When an update brings a better version of one you added, the gallery says <em>New
    version</em> – it is only taken over when you want it. And, if set up, the <strong>Marketplace</strong> with more
    packages. It is only asked once you open it: free packages you add right away, others you buy in the shop and
    then import the file. Search and categories at the top narrow down each part.
</p>

<x-help.figure name="vorlagen" alt="The template gallery with the built-in templates as small pages">
    The gallery – every template the way a note from it looks.
</x-help.figure>
<p>
    <strong>Packages</strong> bring templates as a file: with <em>Import package</em> at the foot of <em>My templates</em> or the marketplace you pick a ZIP
    file, from a shop for instance; importing a newer version of the same package updates its templates instead of
    doubling them. With <em>Pass on as a package</em> you put your own templates and their images into one file – for
    colleagues, another instance or to sell.
</p>
<x-help.tip kind="note">
    Templates are for the whole instance – everyone who writes here can use and change them.
</x-help.tip>
