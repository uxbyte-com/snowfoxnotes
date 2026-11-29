<p>
    PDFs sind in Notizen eigene Dokumente: Du liest sie direkt in der App, schreibst und markierst darauf, heftest
    Kommentare an und sammelst Gedanken dazu – ohne die Originaldatei zu verändern.
</p>

<h3>Ein PDF aufnehmen</h3>
<p>Drei Wege führen zum Ziel:</p>
<ul>
    <li><strong>Neu → PDF hochladen …</strong> in der Seitenleiste,</li>
    <li>der <strong>Hochladen-Knopf</strong> oben in der Liste,</li>
    <li>oder die Datei einfach <strong>ins Fenster ziehen</strong> und über der Liste loslassen.</li>
</ul>
<p>
    Das PDF landet im gerade geöffneten Ordner. Große Dateien werden in Stücken übertragen; ein Fortschritt zeigt
    an, wie weit es ist.
</p>

<x-help.figure name="pdf" alt="Ein geöffnetes PDF mit der Leiste Notizen zu diesem PDF rechts daneben">
    Ein Mietvertrag als PDF. Rechts die Leiste „Notizen zu diesem PDF“.
</x-help.figure>

<h3>Lesen</h3>
<p>
    Über dem Dokument stehen die Seitenzahl („1 von 3“), die Pfeile zum Blättern, <strong>Bearbeiten</strong>, der
    Download und die Zoom-Knöpfe. Ein Klick auf die Prozentzahl setzt den Zoom auf Fensterbreite zurück. Auf
    Tablet und Handy zoomst du mit zwei Fingern.
</p>

<h3>Schreiben, markieren, kommentieren</h3>
<p>
    <strong>Bearbeiten</strong> öffnet die Schreibansicht über dem ganzen Fenster. Oben wählst du das Werkzeug:
</p>
<ul>
    <li><strong>Nur schauen</strong> – blättern und zoomen, ohne versehentlich zu schreiben,</li>
    <li><strong>Stift</strong> – in mehreren Farben und Strichstärken,</li>
    <li><strong>Textmarker</strong> – halbtransparent, zum Hervorheben von Textstellen,</li>
    <li><strong>Radierer</strong> – entfernt ganze Striche mit einem Tipp,</li>
    <li><strong>Kommentar</strong> – heftet eine kleine Notiz an eine Stelle der Seite.</li>
</ul>
<p>
    <strong>Rückgängig</strong> nimmt den letzten Strich der aktuellen Seite zurück, <strong>Fertig</strong> (oder
    <kbd>Esc</kbd>) schließt die Schreibansicht.
</p>

<x-help.figure name="pdf-schreiben" alt="Die Schreibansicht eines PDFs mit Werkzeugen, Farben und Strichstärken">
    Die Schreibansicht mit Werkzeugen, Farben und Strichstärken.
</x-help.figure>

<x-help.tip>
    Mit einem <strong>Eingabestift</strong> (Apple Pencil o. ä.) schreibt nur der Stift – mit dem Finger scrollst du
    weiter ganz normal, und die aufgelegte Hand hinterlässt keine Striche. Ohne Stift schreibt der Finger.
</x-help.tip>

<p>
    Anmerkungen werden Seite für Seite gespeichert. Ist gerade keine Verbindung da, merkt sich das Gerät die
    Striche und schickt sie nach, sobald der Server wieder erreichbar ist.
</p>

<h3>Herunterladen</h3>
<p>
    Der Download-Knopf bietet zwei Varianten: das <strong>Original-PDF</strong> oder das PDF <strong>mit
    Anmerkungen</strong> – deine Striche, Markierungen und Kommentare werden dann fest in eine neue PDF-Datei
    eingezeichnet. Das Original auf dem Server bleibt immer unverändert.
</p>

<h3>Notizen zu einem PDF</h3>
<p>Neben einem geöffneten PDF liegt die Leiste <strong>Notizen zu diesem PDF</strong>:</p>
<ul>
    <li>Ins <strong>Schnellfeld</strong> tippst du einen Gedanken zur gerade sichtbaren Seite und bestätigst mit <em>Notieren</em> (oder <kbd>⌘</kbd> <kbd>Eingabe</kbd>). Alle Gedanken sammeln sich mit Seitenangabe in einer Begleitnotiz „Gedanken zu …“.</li>
    <li><strong>Neue Notiz dazu</strong> legt eine Notiz an, die schon auf das PDF und die aktuelle Seite verweist.</li>
    <li><strong>Verknüpfen …</strong> hängt einen Verweis auf das PDF an eine vorhandene Notiz an.</li>
    <li>Darunter stehen alle Notizen, die auf dieses PDF verweisen. Die kleinen Seiten-Knöpfe („S. 2“) springen direkt zur genannten Seite.</li>
</ul>
<p>
    Am Desktop bleibt die Leiste offen, wenn du sie offen gelassen hast; am Handy öffnest du sie über den Knopf
    oben rechts neben dem Titel.
</p>

<h3>Texterkennung</h3>
<p>
    Damit Suche und AI-Assistant den <em>Inhalt</em> eines PDFs kennen, wird jedes PDF einmal gelesen, auch PDFs, die als Anhang in
    einer Notiz stecken. Text, den ein PDF schon enthält, liest dein Browser selbst aus. Das kostet nichts, geht
    schnell, und nichts verlässt deine Instanz. Das geschieht, solange die App geöffnet ist; die Leiste neben dem
    PDF zeigt den Stand.
</p>
<p>
    Anders ist es bei <strong>Scans</strong>, also Seiten, die nur als Bild vorliegen. Wer sie liest, legt ein Admin
    unter Einstellungen → Texterkennung fest:
</p>
<ul>
    <li><strong>Im Browser</strong> (Standard): An einem Computer liest Tesseract die Seiten, solange die App offen
        ist. Das dauert ein paar Sekunden je Seite, und die Seiten bleiben bei dir. Handys und Tablets überlassen das
        einem Computer. Handschrift erkennt Tesseract kaum.</li>
    <li><strong>Mistral</strong>: Der Dienst Mistral OCR liest die Scan-Seiten, meist besser, auch Tabellen und
        Handschrift. Dafür braucht es einen eigenen Schlüssel, und PDFs mit Scan-Seiten gehen als ganze Datei dorthin.
        PDFs aus Ordnern, die nur bestimmte Personen sehen, bleiben hier und werden im Browser erkannt, außer ein Admin
        erlaubt es ausdrücklich.</li>
    <li><strong>Aus</strong>: Scans bleiben ohne Text.</li>
</ul>
<x-help.tip kind="note">
    Der gelesene Text reist in der ZIP-Sicherung mit – nach einem Umzug muss nichts neu gelesen werden.
</x-help.tip>
