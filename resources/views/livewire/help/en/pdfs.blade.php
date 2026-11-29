<p>
    PDFs are documents of their own here: you read them right in the app, write and highlight on them, pin
    comments to them and collect thoughts about them – without changing the original file.
</p>

<h3>Adding a PDF</h3>
<p>There are three ways:</p>
<ul>
    <li><strong>New → Upload PDF …</strong> in the sidebar,</li>
    <li>the <strong>upload button</strong> at the top of the list,</li>
    <li>or simply <strong>drag the file into the window</strong> and drop it over the list.</li>
</ul>
<p>
    The PDF lands in the folder you currently have open. Large files are transferred in chunks; a progress
    indicator shows how far along it is.
</p>

<x-help.figure name="pdf" alt="An open PDF with the Notes on this PDF panel beside it">
    A rental contract as a PDF. On the right, the “Notes on this PDF” panel.
</x-help.figure>

<h3>Reading</h3>
<p>
    Above the document you find the page number (“1 of 3”), the arrows for turning pages, <strong>Edit</strong>, the
    download and the zoom buttons. Clicking the percentage resets the zoom to the window width. On tablets and
    phones you zoom with two fingers.
</p>

<h3>Writing, highlighting, commenting</h3>
<p>
    <strong>Edit</strong> opens the writing view across the whole window. At the top you pick the tool:
</p>
<ul>
    <li><strong>View only</strong> – scroll and zoom without writing by accident,</li>
    <li><strong>Pen</strong> – in several colors and stroke widths,</li>
    <li><strong>Highlighter</strong> – semi-transparent, for marking passages,</li>
    <li><strong>Eraser</strong> – removes whole strokes with one tap,</li>
    <li><strong>Comment</strong> – pins a small note to a spot on the page.</li>
</ul>
<p>
    <strong>Undo</strong> takes back the last stroke on the current page, <strong>Done</strong> (or
    <kbd>Esc</kbd>) closes the writing view.
</p>

<x-help.figure name="pdf-schreiben" alt="The writing view of a PDF with tools, colors and stroke widths">
    The writing view with tools, colors and stroke widths.
</x-help.figure>

<x-help.tip>
    With a <strong>stylus</strong> (Apple Pencil or similar), only the stylus writes – your finger keeps scrolling as
    usual, and a resting hand leaves no strokes. Without a stylus, your finger writes.
</x-help.tip>

<p>
    Annotations are saved page by page. If there is no connection at the moment, the device remembers the strokes
    and sends them along as soon as the server can be reached again.
</p>

<h3>Downloading</h3>
<p>
    The download button offers two variants: the <strong>original PDF</strong> or the PDF <strong>with
    annotations</strong> – your strokes, highlights and comments are then drawn permanently into a new PDF file.
    The original on the server always stays unchanged.
</p>

<h3>Notes on a PDF</h3>
<p>Next to an open PDF sits the <strong>Notes on this PDF</strong> panel:</p>
<ul>
    <li>In the <strong>quick field</strong> you type a thought about the page currently in view and confirm with <em>Add</em> (or <kbd>⌘</kbd> <kbd>Enter</kbd>). All thoughts are collected, with page numbers, in a companion note “Thoughts on …”.</li>
    <li><strong>New note on this</strong> creates a note that already links to the PDF and the current page.</li>
    <li><strong>Link …</strong> adds a link to the PDF to an existing note.</li>
    <li>Below that are all notes that link to this PDF. The small page buttons (“p. 2”) jump straight to the page they mention.</li>
</ul>
<p>
    On a desktop, the panel stays open if you left it open; on a phone you open it with the button at the top right
    next to the title.
</p>

<h3>Text recognition</h3>
<p>
    For search and the AI-Assistant to know the <em>content</em> of a PDF, every PDF is read once, including PDFs attached to a note. Text
    a PDF already contains is read by your browser itself. That costs nothing, it’s quick, and nothing leaves your
    instance. It happens while the app is open; the panel next to the PDF shows the progress.
</p>
<p>
    <strong>Scans</strong> are different: pages that exist only as an image. An admin decides under Settings → Text
    recognition who reads them:
</p>
<ul>
    <li><strong>In the browser</strong> (default): on a computer, Tesseract reads the pages while the app is open. It
        takes a few seconds per page, and the pages stay with you. Phones and tablets leave this to a computer.
        Tesseract can hardly read handwriting.</li>
    <li><strong>Mistral</strong>: the Mistral OCR service reads the scanned pages, usually better, tables and
        handwriting included. It needs a key of your own, and PDFs with scanned pages go there as a whole file. PDFs
        from folders only certain people can see stay here and are recognized in the browser, unless an admin
        explicitly allows it.</li>
    <li><strong>Off</strong>: scans stay without text.</li>
</ul>
<x-help.tip kind="note">
    The text travels along in the ZIP backup – after a move, nothing needs to be read again.
</x-help.tip>
