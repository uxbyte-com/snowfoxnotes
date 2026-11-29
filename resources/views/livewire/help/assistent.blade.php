<p>
    Der AI-Assistant ist eine KI, die deine Notizen kennt. Du erreichst ihn über den <strong>Funken</strong> unten
    rechts – am Computer und am Tablet. Am Handy holst du ihn mit einem Wisch vom rechten Rand; wer dort lieber
    den Funken hat, stellt unter Einstellungen → AI-Assistant <em>AI-Assistant am Handy</em> auf „Als Knopf“. Er kann suchen, lesen und zusammenfassen – und auf Wunsch Notizen anlegen, ändern, verschieben oder
    ordnen.
</p>

<h3>Einschalten</h3>
<p>
    Der AI-Assistant ist aus, bis ein Admin unter Einstellungen → AI-Assistant einen <strong>Dienst</strong> wählt:
</p>
<ul>
    <li><strong>OpenAI</strong> oder <strong>Mistral</strong> mit einem eigenen Schlüssel des Dienstes. Mistral sitzt in Frankreich, das macht es für den Datenschutz in der EU einfacher. Bei OpenAI wählst du das Modell selbst: Die Namen wechseln dort alle paar Monate, deshalb ist keins fest eingebaut.</li>
    <li><strong>Eigener Server</strong>: alles, was die OpenAI-Schnittstelle spricht, zum Beispiel Ollama, LM Studio oder LocalAI. Du trägst die Adresse ein, etwa <code>http://localhost:11434/v1</code>. Deine Notizen verlassen dann deine eigene Hardware nicht. Damit der AI-Assistant suchen und Änderungen vorschlagen kann, braucht das Modell Werkzeugaufrufe (tool calling). Kann es das nicht, beantwortet er nur Fragen zur offenen Notiz und sagt das im Chat.</li>
</ul>
<p>
    Das <strong>Modell</strong> ist frei wählbar. Nach dem Test des Zugangs schlägt das Feld vor, was der Dienst gerade
    anbietet. Ob ein Konto die KI nutzen darf, legen die Admins pro Konto fest.
</p>

<x-help.figure name="assistent" alt="Das Fenster des AI-Assistant mit Vorschlägen für den Einstieg">
    Der AI-Assistant mit Vorschlägen für den Einstieg. Er weiß, welche Notiz gerade offen ist.
</x-help.figure>

<h3>Was er kann</h3>
<ul>
    <li><strong>Lesen</strong>: Notizen suchen, öffnen und lesen, Ordner und Labels auflisten, PDFs seitenweise lesen (mit Texterkennung).</li>
    <li><strong>Ändern</strong>: Notizen anlegen, ergänzen, umschreiben, verschieben und mit Labels versehen, Ordner anlegen, umbenennen, verschieben, Dinge in den Papierkorb legen.</li>
</ul>
<p>
    Die offene Notiz und – bei einem PDF – die gerade sichtbare Seite kennt er automatisch. Frag einfach: „Fasse
    die offene Notiz in drei Sätzen zusammen“, „Was steht im Mietvertrag zur Kündigung?“, „Lege einen Ordner
    Projekte an und verschiebe alle Notizen mit dem Label projekt hinein“.
</p>

<h3>Erst zeigen, dann ändern</h3>
<p>
    Lesen darf der AI-Assistant sofort. Alles, was etwas <strong>ändert</strong>, schlägt er nur vor: Es erscheint eine
    Karte mit dem, was er tun möchte – bei Textänderungen mit Vorher und Nachher. Erst mit
    <strong>Übernehmen</strong> passiert es, <strong>Verwerfen</strong> lässt alles, wie es ist. Bei mehreren
    Vorschlägen gibt es <strong>Alle übernehmen</strong> und <strong>Alle verwerfen</strong>. Gelöscht wird höchstens
    in den Papierkorb.
</p>
<x-help.tip kind="note">
    Für Leserinnen und Leser bleibt der AI-Assistant ein reiner Leser – er schlägt dann keine Änderungen vor.
</x-help.tip>

<h3>Diktieren</h3>
<p>
    Wählt ein Admin unter Einstellungen → AI-Assistant auch für das <strong>Diktat</strong> einen Dienst, erscheint im
    AI-Assistant ein Mikrofon. Sprich deine Frage oder deinen Text, die Aufnahme wird in Text umgewandelt und landet
    im Eingabefeld.
</p>

<h3>KI direkt im Text</h3>
<ul>
    <li>Markierst du Text, bietet die kleine Leiste den Funken <strong>Mit KI bearbeiten</strong>: <em>Umformulieren</em>, <em>Kürzen</em>, <em>Ausformulieren</em>, <em>Rechtschreibung</em> – oder eine eigene Anweisung. Das Ergebnis siehst du erst als Vorschlag und übernimmst es mit einem Klick.</li>
    <li>Im Notizmenü unter <strong>AI-Assistant</strong>: <em>Titel vorschlagen</em>, <em>Zusammenfassen</em> und <em>Labels vorschlagen</em>.</li>
    <li>Bei Diagrammen: beschreiben statt tippen (siehe <a href="#schreiben">Notizen schreiben</a>).</li>
</ul>

<h3>KI-Text bleibt erkennbar</h3>
<p>
    Oben im AI-Assistant steht, welcher Dienst und welches Modell antwortet. Schreibt der AI-Assistant in eine Notiz –
    eine neue Notiz, ein angehängter Abschnitt, eine Zusammenfassung, ein umformulierter Absatz oder ein Diagramm –,
    steht unter dem Titel <strong>Enthält Text vom AI-Assistant</strong>. Die Markierung reist mit: im Markdown-Export
    als <code>ai_generated: true</code> im Kopf der Datei, im ENEX-Export in den Notizangaben und in jeder Sicherung.
    So verlangt es die KI-Verordnung der EU für Text, den eine KI erzeugt.
</p>

<x-help.tip kind="note">
    Der AI-Assistant ist freiwillig und kommt ohne Garantie: Seine Antworten können falsch sein. Wer die Instanz
    betreibt und OpenAI oder Mistral einschaltet, ist für den Datenschutz bei diesem Dienst verantwortlich – samt
    Vertrag zur Auftragsverarbeitung mit dem Anbieter, wo das Gesetz einen verlangt.
</x-help.tip>

<h3>Datenschutz</h3>
<p>
    Die Schlüssel liegen verschlüsselt auf deinem Server und verlassen ihn nie – der Browser erfährt nur, ob der
    AI-Assistant eingeschaltet ist. Für Antworten gehen aber deine Nachrichten und die Notizen, die der AI-Assistant
    liest, an den gewählten Dienst, beim Diktat die Aufnahme. Beim eigenen Server bleibt alles bei dir. Der
    Gesprächsverlauf bleibt pro Konto erhalten, bis du ihn oben im AI-Assistant mit <strong>Verlauf leeren</strong>
    löschst.
</p>
