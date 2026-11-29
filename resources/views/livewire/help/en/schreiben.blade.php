<p>
    The editor feels like a regular word processor: whatever you format, you see right away the way it will look
    later. In the background it is saved as <strong>Markdown</strong> – a plain text format that any other app can
    read. That way your notes stay readable twenty years from now.
</p>

<x-help.figure name="editor" alt="A note with headings, a table, a numbered list and a quote">
    A note with headings, a table, a numbered list and a quote. The toolbar is at the top.
</x-help.figure>

<h3>Formatting</h3>
<p>The toolbar above the text shows what you use most, the rest is in two menus:</p>
<ul>
    <li>On the far left, the <strong>block type</strong>: text, three headings, lists, quote, reveal block and code block. The field also shows what applies right now.</li>
    <li><strong>Bold</strong>, <em>italic</em>, underline, strikethrough and the highlighter (<kbd>⌘</kbd> <kbd>B</kbd> / <kbd>I</kbd> / <kbd>U</kbd>), plus inline code and link</li>
    <li>Bulleted list, numbered list and task list</li>
    <li><strong>Insert</strong>: task with a day, image, table, diagram, file, note link and divider</li>
    <li>On the far right, undo and redo</li>
</ul>
<p>
    When you select text, a small bar appears right next to it with the same formats as above, in the same order.
    It adds <strong>Link note</strong>, where the link replaces the selected text, and the spark for
    <a href="#assistent">“Edit with AI”</a>.
</p>
<p>
    Move the pointer over a block and <kbd>+</kbd> and the grip appear to its left. <kbd>+</kbd> adds something on a new
    line below and offers everything <kbd>/</kbd> offers. The grip changes the block itself: you turn it into another
    block type, format it as a whole, duplicate it or delete it. A list counts as one block here.
</p>

<h3>Block types with “/”</h3>
<p>
    Type a slash <kbd>/</kbd> at the start of a line. A picker with all block types opens: text, heading 1 to 3,
    bulleted list, numbered list, task list, quote, reveal block, code block, image, table, diagram, attach file, link note and
    divider. Keep typing to filter the list – <kbd>/</kbd> <kbd>tab</kbd>, for example, finds the table right away.
    Choose with the arrow keys, confirm with <kbd>Enter</kbd>.
</p>

<x-help.figure name="slash" alt="The block picker after typing a slash">
    The block type menu appears as soon as you type “/”.
</x-help.figure>

<h3>Tasks</h3>
<p>
    Task lists have a checkbox in front of every item. Clicking it checks off the task, which is then struck
    through. Handy for packing lists, shopping lists or the next steps of a project.
</p>

<h3>Reveal blocks – flashcards</h3>
<p>
    A <em>reveal block</em> (through <kbd>/</kbd> or the toolbar) has a visible line – a question, say – and a
    covered part below it, the answer. The arrow in front uncovers it and covers it again. That is how you learn
    with your notes: think first, then look. Solutions or long details can be folded away like this too.
</p>
<p>
    Uncovering does not change the note: open it again and everything is covered – for others who read it, too.
    The preview in the note list gives no answer away, search still finds it. Printed and in the Evernote export
    the answers are shown; Obsidian shows the block folded just the same.
</p>
<p>
    With the <a href="#assistent">assistant</a> or through MCP you can have yourself quizzed (“Quiz me on the words
    from lesson 4”) or have flashcards made from a text.
</p>

<x-help.figure name="aufdecken" alt="A study note with three reveal blocks, the first one uncovered">
    Questions whose answers only show after a click on the arrow.
</x-help.figure>

<h3>Tables</h3>
<p>
    When the cursor is in a table, the toolbar shows extra buttons: insert a row above or below, insert a column
    to the left or right, delete a row or column, toggle the header row and delete the whole table.
</p>

<h3>Images and attachments</h3>
<p>
    You add images through the toolbar, through <kbd>/</kbd> <em>Image</em>, by pasting from the clipboard or
    simply by dragging them in. Large photos are scaled down automatically. Clicking an image shows it full size.
    <strong>Attach file</strong> works the same way for any other file – invoices, spreadsheets, presentations.
    Large files are transferred in chunks; if the connection drops, the upload picks up where it left off.
</p>

<h3>Diagrams</h3>
<p>
    With <kbd>/</kbd> <em>Diagram</em> you insert a flowchart. It is described in a simple text language
    (Mermaid), and the app draws the picture from it. Clicking the diagram opens it for editing – with a preview.
    If the AI-Assistant is switched on, you can also just describe the diagram in words
    (“order → paid? → yes: ship, no: send reminder”) and have it drawn for you.
</p>

<x-help.figure name="diagramm" alt="A note with a rendered flowchart">
    A flowchart in a note. Clicking it opens it for editing.
</x-help.figure>

<h3>Linking notes</h3>
<p>
    With <kbd>⌘</kbd> <kbd>⇧</kbd> <kbd>K</kbd> (or <kbd>/</kbd> <em>Link note</em>) you search for another note and
    add a link to it. Clicking the link opens the note. If you rename the target note later, the link updates by
    itself. Below every note you also see which other notes link to it.
</p>

<x-help.figure name="verweis" alt="The dialog for linking a note, with a search field and a match">
    Link note: type a title, pick a match.
</x-help.figure>

<h3>Mentioning someone with “&#64;”</h3>
<p>
    Type <kbd>&#64;</kbd> and a name to mention another person in the note. They get an entry in their
    <a href="#zusammenarbeit">Inbox</a> and find the spot with one click. A click on the mention in the text calls
    someone else instead or removes it – whoever is no longer named in the note loses the inbox entry too.
</p>

<h3>Finding in the text</h3>
<p>
    <kbd>⌘</kbd> <kbd>F</kbd> opens a search bar above the text. All matches are highlighted, <kbd>Enter</kbd>
    jumps to the next one, <kbd>⇧</kbd> <kbd>Enter</kbd> to the previous one. Upper and lower case and accents
    don’t matter.
</p>

<h3>Focused writing</h3>
<p>
    <kbd>⌘</kbd> <kbd>⇧</kbd> <kbd>F</kbd> – or the button with the four corners above the note – hides the sidebar
    and the list. Only the text remains. The same key brings everything back.
</p>

<h3>Saving and editing at the same time</h3>
<p>
    The app saves shortly after your last keystroke. If the server can’t be reached for a moment, your text stays
    put, a notice appears, and the app keeps retrying at growing intervals until it works.
</p>
<p>
    If someone else changes the same note while you have it open, the app loads the new state as soon as you have
    nothing unsaved left. If two people really do write at the same time, the text saved last wins – but the
    overwritten state isn’t lost; it ends up in the <a href="#versionen">version history</a>. A notice above the text
    lets you know.
</p>

<x-help.tip>
    A new title or a new label doesn’t count as a conflict – you can edit title, labels and text in any mix.
</x-help.tip>
