<p>
    Der Editor fühlt sich an wie ein normales Textprogramm: Was du formatierst, siehst du sofort so, wie es später
    aussieht. Gespeichert wird im Hintergrund als <strong>Markdown</strong> – ein schlichtes Textformat, das jede
    andere App lesen kann. So bleiben deine Notizen auch in zwanzig Jahren noch lesbar.
</p>

<x-help.figure name="editor" alt="Eine Notiz mit Überschriften, Tabelle, nummerierter Liste und Zitat">
    Eine Notiz mit Überschriften, Tabelle, nummerierter Liste und Zitat. Oben die Symbolleiste.
</x-help.figure>

<h3>Formatieren</h3>
<p>Die Symbolleiste über dem Text zeigt das Häufigste direkt, der Rest liegt in zwei Menüs:</p>
<ul>
    <li>Ganz links die <strong>Blockart</strong>: Text, drei Überschriften, Listen, Zitat, Block zum Aufdecken und Codeblock. Das Feld zeigt auch, was gerade gilt.</li>
    <li><strong>Fett</strong>, <em>kursiv</em>, unterstrichen, durchgestrichen und der Textmarker (<kbd>⌘</kbd> <kbd>B</kbd> / <kbd>I</kbd> / <kbd>U</kbd>), dazu Code im Text und Link</li>
    <li>Aufzählung, nummerierte Liste und Aufgabenliste</li>
    <li><strong>Einfügen</strong>: Aufgabe mit Termin, Bild, Tabelle, Diagramm, Datei, Notiz-Verweis und Trennlinie</li>
    <li>Rechts außen Widerrufen und Wiederholen</li>
</ul>
<p>
    Markierst du Text, erscheint direkt daneben eine kleine Leiste mit denselben Formaten wie oben, in derselben
    Reihenfolge. Dazu kommen <strong>Notiz verlinken</strong>, der Verweis ersetzt dabei den markierten Text, und der
    Funken für <a href="#assistent">„Mit KI bearbeiten“</a>.
</p>
<p>
    Fährst du mit dem Zeiger über einen Block, erscheinen links davon <kbd>+</kbd> und der Griff. Das <kbd>+</kbd> fügt
    in einer neuen Zeile darunter etwas hinzu und bietet alles, was auch <kbd>/</kbd> bietet. Der Griff ändert den Block
    selbst: Du wandelst ihn in eine andere Blockart um, formatierst ihn als Ganzes, duplizierst oder löschst ihn. Eine
    Liste zählt dabei als ein Block.
</p>

<h3>Blockarten mit „/“</h3>
<p>
    Tippe am Anfang einer Zeile einen Schrägstrich <kbd>/</kbd>. Es öffnet sich eine Auswahl aller Blockarten:
    Text, Überschrift 1 bis 3, Aufzählung, nummerierte Liste, Aufgabenliste, Zitat, Zum Aufdecken, Codeblock, Bild, Tabelle,
    Diagramm, Datei anhängen, Notiz verlinken und Trennlinie. Tippst du weiter, wird die Liste gefiltert –
    <kbd>/</kbd> <kbd>tab</kbd> findet zum Beispiel sofort die Tabelle. Mit den Pfeiltasten wählen,
    mit <kbd>Eingabe</kbd> übernehmen.
</p>

<x-help.figure name="slash" alt="Die Blockauswahl nach Eingabe eines Schrägstrichs">
    Das Menü der Blockarten erscheint, sobald du „/“ tippst.
</x-help.figure>

<h3>Aufgaben</h3>
<p>
    Aufgabenlisten haben ein Kästchen vor jedem Punkt. Ein Klick darauf hakt die Aufgabe ab, sie wird dann
    durchgestrichen. Praktisch für Packlisten, Einkaufszettel oder die nächsten Schritte eines Projekts.
</p>

<h3>Zum Aufdecken – Karteikarten</h3>
<p>
    Ein Block <em>Zum Aufdecken</em> (über <kbd>/</kbd> oder die Symbolleiste) hat eine sichtbare Zeile – etwa eine
    Frage – und darunter einen verdeckten Teil, die Antwort. Der Pfeil davor deckt sie auf und wieder zu. So lernst
    du mit deinen Notizen: erst überlegen, dann nachsehen. Auch Lösungen oder lange Details lassen sich so wegklappen.
</p>
<p>
    Aufdecken ändert die Notiz nicht: Öffnest du sie wieder, ist alles verdeckt – auch für andere, die sie lesen.
    In der Notizliste verrät die Vorschau keine Antwort, die Suche findet sie trotzdem. Beim Drucken und im
    Evernote-Export stehen die Antworten offen da; Obsidian zeigt den Block genauso zugeklappt.
</p>
<p>
    Mit dem <a href="#assistent">Assistenten</a> oder über MCP kannst du dich abfragen lassen („Frag mich die
    Vokabeln aus Lektion 4 ab“) oder dir Karteikarten aus einem Text machen lassen.
</p>

<x-help.figure name="aufdecken" alt="Eine Lern-Notiz mit drei Blöcken zum Aufdecken, der erste aufgedeckt">
    Fragen, deren Antworten erst ein Klick auf den Pfeil zeigt.
</x-help.figure>

<h3>Tabellen</h3>
<p>
    Steht der Cursor in einer Tabelle, zeigt die Symbolleiste zusätzliche Knöpfe: Zeile darüber oder darunter,
    Spalte links oder rechts einfügen, Zeile oder Spalte löschen, die Kopfzeile umschalten und die ganze Tabelle
    löschen.
</p>

<h3>Bilder und Anhänge</h3>
<p>
    Bilder fügst du über die Symbolleiste, über <kbd>/</kbd> <em>Bild</em>, durch Einfügen aus der Zwischenablage
    oder einfach durch Hineinziehen ein. Große Fotos werden dabei automatisch verkleinert. Ein Klick auf ein Bild
    zeigt es groß. <strong>Datei anhängen</strong> funktioniert genauso für jede andere Datei – Rechnungen,
    Tabellen, Präsentationen. Große Dateien werden in Stücken übertragen; bricht die Verbindung ab, geht es dort
    weiter, wo es aufgehört hat.
</p>

<h3>Diagramme</h3>
<p>
    Über <kbd>/</kbd> <em>Diagramm</em> fügst du ein Ablaufdiagramm ein. Es wird in einer einfachen Textsprache
    (Mermaid) beschrieben, die App zeichnet daraus das Bild. Ein Klick auf das Diagramm öffnet es zum Bearbeiten –
    mit Vorschau. Ist der AI-Assistant eingeschaltet, kannst du das Diagramm auch einfach in Worten beschreiben
    („Bestellung → bezahlt? → ja: versenden, nein: erinnern“) und dir zeichnen lassen.
</p>

<x-help.figure name="diagramm" alt="Eine Notiz mit einem gezeichneten Ablaufdiagramm">
    Ein Ablaufdiagramm in einer Notiz. Ein Klick darauf öffnet es zum Bearbeiten.
</x-help.figure>

<h3>Notizen verlinken</h3>
<p>
    Mit <kbd>⌘</kbd> <kbd>⇧</kbd> <kbd>K</kbd> (oder <kbd>/</kbd> <em>Notiz verlinken</em>) suchst du eine andere
    Notiz und setzt einen Verweis darauf. Ein Klick auf den Verweis öffnet die Notiz. Benennst du die Ziel-Notiz
    später um, passt sich der Verweis von selbst an. Unter jeder Notiz siehst du außerdem, welche anderen Notizen
    auf sie verweisen.
</p>

<x-help.figure name="verweis" alt="Der Dialog zum Verlinken einer Notiz mit Suchfeld und Treffer">
    Notiz verlinken: Titel tippen, Treffer wählen.
</x-help.figure>

<h3>Jemanden rufen mit „&#64;“</h3>
<p>
    Tippst du <kbd>&#64;</kbd> und einen Namen, kannst du eine andere Person in die Notiz rufen. Sie bekommt einen
    Eintrag in ihrem <a href="#zusammenarbeit">Posteingang</a> und findet die Stelle mit einem Klick. Ein Klick auf
    die Erwähnung im Text ruft stattdessen jemand anderen oder entfernt sie – wer nicht mehr in der Notiz steht,
    verliert auch den Eintrag im Posteingang.
</p>

<h3>Im Text finden</h3>
<p>
    <kbd>⌘</kbd> <kbd>F</kbd> öffnet eine Suchleiste über dem Text. Alle Fundstellen werden markiert,
    <kbd>Eingabe</kbd> springt zur nächsten, <kbd>⇧</kbd> <kbd>Eingabe</kbd> zur vorherigen. Groß- und
    Kleinschreibung sowie Akzente spielen keine Rolle.
</p>

<h3>Konzentriert schreiben</h3>
<p>
    <kbd>⌘</kbd> <kbd>⇧</kbd> <kbd>F</kbd> – oder der Knopf mit den vier Ecken über der Notiz – blendet Seitenleiste
    und Liste aus. Es bleibt nur der Text. Dieselbe Taste holt alles zurück.
</p>

<h3>Speichern und gleichzeitiges Bearbeiten</h3>
<p>
    Die App speichert kurz nach deiner letzten Eingabe. Ist der Server einmal nicht erreichbar, bleibt dein Text
    erhalten, ein Hinweis erscheint, und es wird in wachsenden Abständen erneut versucht, bis es klappt.
</p>
<p>
    Ändert jemand anderes dieselbe Notiz, während du sie offen hast, lädt die App den neuen Stand, sobald du nichts
    Ungespeichertes mehr hast. Schreiben zwei Personen wirklich gleichzeitig, gewinnt der zuletzt gespeicherte
    Text – der überschriebene Stand geht aber nicht verloren, sondern landet im
    <a href="#versionen">Versionsverlauf</a>. Ein Hinweis über dem Text sagt dir dann Bescheid.
</p>

<x-help.tip>
    Ein neuer Titel oder ein neues Label gilt nicht als Konflikt – du kannst Titel, Labels und Text bunt gemischt
    bearbeiten.
</x-help.tip>
