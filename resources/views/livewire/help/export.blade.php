<h3>Einzelne Notizen sichern und drucken</h3>
<p>
    Im Notizmenü unter <strong>⋯ → Sichern</strong> lädst du eine Notiz <strong>als Markdown</strong> – eine
    Textdatei, die jede andere Notiz-App lesen kann – oder druckst sie <strong>als PDF</strong>. Für mehrere Notizen
    auf einmal nimmst du den <a href="#mehrere">Auswahlmodus</a>; mehrere Markdown-Dateien kommen dann als ZIP.
</p>

<x-help.figure name="notiz-menue" alt="Das Menü einer Notiz mit Anheften, Offline, Verschieben, Versionen und Sichern">
    Das Notizmenü mit allen Aktionen.
</x-help.figure>

<h3>Markdown-Dateien einlesen</h3>
<p>
    Ziehst du Markdown- oder Textdateien (.md, .markdown, .txt) ins Fenster, werden sie zu Notizen im gerade geöffneten Ordner.
    Dateien, die diese App exportiert hat, bringen Titel, Labels, Ordnerpfad und Datum mit; bei fremden Dateien
    wird die erste Überschrift oder der Dateiname zum Titel. Alternativ: Einstellungen → Sichern und Einlesen →
    <em>Dateien einlesen</em>.
</p>

<h3>Aus Obsidian, Notion oder Evernote umziehen</h3>
<p>
    Unter <strong>Einstellungen → Sichern und Einlesen → Aus Obsidian, Notion oder Evernote</strong> holst du deine
    Notizen aus einer anderen App. Zuerst exportierst du sie dort:
</p>
<ul>
    <li><strong>Obsidian:</strong> den Ordner deines Vaults als ZIP packen (im Explorer bzw. Finder: Rechtsklick → komprimieren).</li>
    <li><strong>Notion:</strong> Einstellungen → Workspace exportieren, Format <em>Markdown &amp; CSV</em>, mit Unterseiten. Auch ein großer Export aus mehreren Teilen geht.</li>
    <li><strong>Evernote:</strong> ein Notizbuch exportieren, Format <em>ENEX</em>. Mehrere Notizbücher packst du als ZIP – jedes wird ein eigener Ordner.</li>
</ul>
<p>
    Nach dem Hochladen sagt Snowfox, was es gefunden hat; <em>Jetzt einlesen</em> holt dann alles herüber, Stück für
    Stück, mit Fortschritt. Ordner bleiben Ordner, Bilder und Anhänge kommen mit, Verknüpfungen zwischen den Notizen
    zeigen auf die neuen Notizen, Tags werden Labels, und die Notizen behalten ihr Datum. Notion-Datenbanken werden
    eine Tabelle, jeder Eintrag eine eigene Notiz.
</p>
<x-help.tip kind="note">
    Alles landet in einem neuen Ordner wie <em>Import aus Notion</em>, den zuerst <strong>nur du</strong> siehst –
    im Ordnermenü gibst du ihn frei. Lädst du die Seite zwischendurch neu, geht es dort weiter, wo es stand.
</x-help.tip>

<h3>Zu einer anderen App mitnehmen</h3>
<p>
    Unter <strong>Einstellungen → Sichern und Einlesen → Für andere Apps</strong> lädst du alles, was du siehst, in
    einer Form herunter, die andere Apps lesen:
</p>
<ul>
    <li>
        <strong>Markdown</strong> – ein Ordner voller Textdateien, so wie Obsidian einen Vault ablegt. Ordner bleiben
        Ordner, Bilder und Anhänge liegen im Ordner <em>Anhänge</em>, Verknüpfungen zeigen auf die Dateien, Labels
        werden Tags. Obsidian: das ZIP entpacken und den Ordner als Vault öffnen. Notion: Importieren →
        <em>Text &amp; Markdown</em>. Joplin und Logseq lesen den entpackten Ordner.
    </li>
    <li>
        <strong>ENEX</strong> – das Format von Evernote. Jeder Ordner wird eine eigene Datei und beim Einlesen ein
        eigenes Notizbuch; Bilder und Anhänge stecken mit drin. Evernote: das ZIP entpacken, dann Datei → Importieren →
        <em>ENEX</em>. Apple Notes am Mac: Ablage → <em>In Notizen importieren</em>.
    </li>
</ul>
<x-help.tip kind="note">
    Papierkorb, Versionen und PDF-Anmerkungen bleiben hier – die anderen Apps kennen sie nicht. Als Sicherung nimmst
    du deshalb die ZIP-Sicherung unten.
</x-help.tip>

<h3>Die vollständige Sicherung</h3>
<p>
    Unter <strong>Einstellungen → Sichern und Einlesen → Alles als ZIP</strong> lädst du den kompletten Bestand
    herunter: Notizen, Ordner, Labels, Vorlagen, Versionen, PDF-Anmerkungen, erkannten PDF-Text und alle Dateien.
    Das Archiv wird direkt beim Herunterladen geschrieben – auch mehrere Gigabyte gehen durch.
</p>

<x-help.figure name="einstellungen-sichern" alt="Die Einstellungen Sichern und Einlesen">
    Sichern und Einlesen: ZIP-Sicherung, Sicherung einlesen, Markdown-Dateien.
</x-help.figure>

<p>
    <strong>Sicherung einlesen</strong> (nur Admins) nimmt dieses ZIP, das ZIP des alten Servers und die JSON-Datei
    der früheren App. Der Bestand wird <strong>ergänzt</strong>, nicht ersetzt: Was es hier schon mit jüngerem Stand
    gibt, bleibt unverändert.
</p>
<h3>Automatisch sichern <span class="help-badge">Admin</span></h3>
<p>
    Unter <strong>Automatisch sichern</strong> legt Snowfox die ganze Instanz <em>täglich</em> oder
    <em>wöchentlich</em> selbst als ZIP auf dem Server ab – dasselbe Archiv wie <em>Vollständig herunterladen</em>,
    also auch mit den privaten Ordnern aller Konten. Unter <em>Behalten</em> wählst du, wie viele es sein dürfen; die
    ältesten gehen dann von selbst. Jede Sicherung lässt sich dort herunterladen oder löschen,
    <em>Jetzt sichern</em> startet sofort eine.
</p>
<p>
    Das läuft nebenbei, während jemand mit Snowfox arbeitet – bei großen Beständen in mehreren kurzen Schritten, so
    dass auch ein günstiger Webspace mitkommt. Fertig ist eine Sicherung erst, wenn sie in der Liste steht.
</p>
<p>
    Eine Sicherung, die nur auf dem Server liegt, hilft nicht, wenn der Server kaputtgeht. Unter <strong>Kopie außer
    Haus</strong> trägst du deshalb einen <strong>WebDAV-Ordner</strong> ein – bei Nextcloud, einer Storage Box oder
    auf deinem NAS. Snowfox prüft den Zugang beim Speichern, schickt jede neue Sicherung dorthin und räumt dort genauso
    auf wie auf dem Server. Am besten legst du dafür ein eigenes App-Passwort an.
</p>
<x-help.tip>
    Prüfe ab und zu, ob die Sicherungen ankommen: Unter <em>Stand</em> steht, wann zuletzt gesichert und kopiert
    wurde – und was schiefging, falls etwas schiefging.
</x-help.tip>
