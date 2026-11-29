<p>
    The AI-Assistant is an AI that knows your notes. You reach it through the <strong>spark</strong> at the bottom
    right – on a computer and on a tablet. On a phone you bring it in with a swipe from the right edge; if you would
    rather have the spark there too, set <em>AI-Assistant on the phone</em> to “As a button” under Settings → AI-Assistant. It
    can search, read and summarize – and, if you ask, create, change, move or organize notes.
</p>

<h3>Switching it on</h3>
<p>
    The AI-Assistant is off until an admin chooses a <strong>service</strong> under Settings → AI-Assistant:
</p>
<ul>
    <li><strong>OpenAI</strong> or <strong>Mistral</strong>, with a key of your own from that service. Mistral is based in France, which makes data protection in the EU simpler. With OpenAI you choose the model yourself: the names change there every few months, so none is built in.</li>
    <li><strong>Own server</strong>: anything that speaks the OpenAI interface, such as Ollama, LM Studio or LocalAI. You enter its address, for example <code>http://localhost:11434/v1</code>. Your notes then stay on your own hardware. For the AI-Assistant to search and propose changes, the model needs tool calling. Without it, the AI-Assistant only answers questions about the open note and says so in the chat.</li>
</ul>
<p>
    You can choose any <strong>model</strong>. Once the access is tested, the field suggests what the service offers
    right now. Whether an account may use the AI is set by the admins per account.
</p>

<x-help.figure name="assistent" alt="The AI-Assistant window with suggestions to get started">
    The AI-Assistant with suggestions to get started. It knows which note is currently open.
</x-help.figure>

<h3>What it can do</h3>
<ul>
    <li><strong>Read</strong>: search, open and read notes, list folders and labels, read PDFs page by page (with text recognition).</li>
    <li><strong>Change</strong>: create, extend, rewrite, move and label notes, create, rename and move folders, move things to the Trash.</li>
</ul>
<p>
    It automatically knows the open note and – for a PDF – the page currently in view. Just ask: “Summarize the
    open note in three sentences”, “What does the rental contract say about giving notice?”, “Create a folder
    Projects and move all notes with the label project into it”.
</p>

<h3>Show first, then change</h3>
<p>
    The AI-Assistant may read right away. Anything that <strong>changes</strong> something, it only proposes: a card
    appears with what it wants to do – for text changes with before and after. Only <strong>Apply</strong> makes
    it happen, <strong>Discard</strong> leaves everything as it is. With several proposals there are
    <strong>Apply all</strong> and <strong>Discard all</strong>. At most, things are deleted into the Trash.
</p>
<x-help.tip kind="note">
    For readers, the AI-Assistant stays a pure reader – it doesn’t propose any changes then.
</x-help.tip>

<h3>Dictation</h3>
<p>
    If an admin also chooses a service for <strong>dictation</strong> under Settings → AI-Assistant, a microphone
    appears in the AI-Assistant. Speak your question or your text, the recording is turned into text and lands in the
    input field.
</p>

<h3>AI right in the text</h3>
<ul>
    <li>When you select text, the small bar offers the spark <strong>Edit with AI</strong>: <em>Rephrase</em>, <em>Shorten</em>, <em>Expand</em>, <em>Spelling</em> – or an instruction of your own. You see the result as a proposal first and apply it with one click.</li>
    <li>In the note menu under <strong>AI-Assistant</strong>: <em>Suggest title</em>, <em>Summarize</em> and <em>Suggest labels</em>.</li>
    <li>For diagrams: describe instead of type (see <a href="#schreiben">Writing notes</a>).</li>
</ul>

<h3>AI text stays recognizable</h3>
<p>
    The top of the AI-Assistant shows which service and which model answers. When the AI-Assistant writes into a note –
    a new note, an appended section, a summary, a rewritten paragraph or a diagram –, the note shows
    <strong>Contains text by the AI-Assistant</strong> below its title. The mark travels along: in the Markdown export
    as <code>ai_generated: true</code> in the file’s header, in the ENEX export in the note attributes, and in every
    backup. This is what the EU AI Act asks for text that an AI generates.
</p>

<x-help.tip kind="note">
    The AI-Assistant is optional and comes without any guarantee: its answers can be wrong. Whoever runs the instance
    and switches on OpenAI or Mistral is responsible for data protection with that service – including a data
    processing agreement with the provider where the law asks for one.
</x-help.tip>

<h3>Privacy</h3>
<p>
    The keys are stored encrypted on your server and never leave it – the browser only learns whether the
    AI-Assistant is switched on. To get answers, though, your messages and the notes the AI-Assistant reads go to the
    chosen service, and for dictation the recording. With your own server, everything stays with you. The
    conversation history is kept per account until you delete it with <strong>Clear history</strong> at the top of
    the AI-Assistant.
</p>
