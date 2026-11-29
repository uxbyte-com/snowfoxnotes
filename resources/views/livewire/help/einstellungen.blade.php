<p>
    Die Einstellungen erreichst du unten in der Seitenleiste. Links stehen die Bereiche in zwei Gruppen:
    <strong>Persönlich</strong> gilt nur für dein Konto oder das Gerät, an dem du gerade sitzt,
    <strong>Diese Instanz</strong> für alle, die mit diesem Server arbeiten. Was du siehst, hängt von deiner Rolle ab:
    Leserinnen und Leser sehen die persönlichen Bereiche und <em>Daten</em>, Nutzerinnen und Nutzer zusätzlich
    <em>Sichern und Einlesen</em>, Admins alle Bereiche. <em>AI-Assistant</em> erscheint für Admins und für alle, die den
    AI-Assistant nutzen dürfen.
</p>

<h3>Konto</h3>
<p>
    Deinen <strong>Namen</strong> ändern (er steht als Urheber in neuen Notizen und ist dein Anmeldename), dein
    <strong>Passwort</strong> ändern – andere Geräte werden dabei abgemeldet – und dich <strong>abmelden</strong>.
    Beim Abmelden löscht die App, was offline auf diesem Gerät bereitlag; ist davon noch etwas nicht beim Server
    angekommen, fragt sie vorher nach.
    Läuft die Instanz ohne HTTPS, warnt die App hier: Ohne Verschlüsselung gingen Passwort und Notizen im Klartext
    durchs Netz.
</p>
<p>
    Eine <strong>E-Mail-Adresse</strong> ist freiwillig. Mit ihr meldest du dich wahlweise statt mit dem Namen an und
    setzt ein vergessenes Passwort selbst zurück. Eine neue Adresse bestätigst du über einen Link, den du per Mail
    bekommst – erst dann gehen Links für ein neues Passwort dorthin, und erst dann gehört sie fest zu deinem Konto:
    Solange sie unbestätigt ist, kann ein anderes Konto sie übernehmen. Namen enthalten kein <code>@</code> – daran
    erkennt die Anmeldung eine Adresse.
</p>
<p>
    Mit der <strong>Zwei-Faktor-Anmeldung</strong> fragt Snowfox nach dem Passwort noch nach einem sechsstelligen Code
    aus einer Authenticator-App (etwa Aegis, Google Authenticator, 1Password oder Bitwarden). Unter
    <em>Einrichten</em> scannst du den QR-Code und gibst den ersten Code ein. Danach bekommst du zehn
    <strong>Wiederherstellungscodes</strong> – bewahre sie gut auf: Jeder ersetzt einmal die App, falls dein Handy weg
    ist. Ausschalten und neue Codes verlangen dein Passwort.
</p>
<p>
    Ganz unten kannst du dein <strong>Konto löschen</strong>, nach Eingabe deines Passworts. Dein Posteingang und
    deine Verbindungen verschwinden mit; die Notizen bleiben, denn sie gehören allen auf dieser Instanz. Den letzten
    Admin kann man nicht löschen.
</p>
<x-help.figure name="einstellungen-konto" alt="Die Einstellungen Konto mit Name, Passwort und Abmelden">
    Einstellungen → Konto.
</x-help.figure>

<h3>Darstellung</h3>
<p>
    Wie die App aussieht – das gilt für dein Konto auf allen Geräten (nur der Name unter dem Symbol bleibt beim
    jeweiligen Gerät), und jede Änderung wirkt sofort:
</p>
<ul>
    <li><strong>Modus</strong>: Automatisch (folgt dem System), Hell oder Dunkel,</li>
    <li><strong>Akzentfarbe</strong> für Buttons, Auswahl, Links und das App-Symbol,</li>
    <li><strong>Name unter dem Symbol</strong> auf dem Home-Bildschirm – zusammen mit der Akzentfarbe praktisch, wenn mehrere Instanzen nebeneinander liegen.</li>
</ul>
<x-help.figure name="einstellungen-darstellung" alt="Die Einstellungen Darstellung mit Modus, Akzentfarbe und dem Namen auf dem Home-Bildschirm">
    Einstellungen → Darstellung.
</x-help.figure>

<h3>Lesen</h3>
<p>
    Wie der Text deiner Notizen aussieht. Die <strong>Vorschau</strong> oben zeigt eine Beispielnotiz mit Schrift,
    Größe, Abstand und Zeilenbreite; die gestrichelten Ränder markieren die Breite der Textspalte. Das gilt für
    dein Konto auf allen Geräten – nur die <strong>Schriftgröße</strong> stellst du je Gerät ein, denn auf dem Handy
    passt oft eine andere als am Laptop.
</p>
<ul>
    <li><strong>Schriftart</strong> für die ganze App: die Schrift des Systems, <em>Atkinson Hyperlegible</em> (für schwache Augen), <em>Lexend</em> (ruhiges Lesen), <em>OpenDyslexic</em> (bei Legasthenie) oder <em>Literata</em> (Serifenschrift). Alle Schriften liefert dein Server selbst aus,</li>
    <li><strong>Schriftgröße</strong> für den Text der Notizen (Klein, Normal, Groß, Sehr groß) – auch am Handy,</li>
    <li><strong>Zeilenabstand</strong> (Normal, Weit, Sehr weit),</li>
    <li><strong>Zeilenbreite</strong> (Schmal, Normal, Breit) – am Handy gilt immer die volle Breite.</li>
</ul>
<x-help.figure name="einstellungen-lesen" alt="Die Einstellungen Lesen mit Vorschau, Schriftart und Schriftgröße">
    Einstellungen → Lesen.
</x-help.figure>

<h3>Bedienungshilfen</h3>
<ul>
    <li><strong>Kontrast</strong>: <em>Erhöht</em> macht Nebentexte dunkler und Linien kräftiger,</li>
    <li><strong>Links unterstreichen</strong>, damit man sie nicht nur an der Farbe erkennt,</li>
    <li><strong>Animationen</strong>: <em>Reduziert</em> schaltet Animationen und weiche Übergänge ab.</li>
</ul>
<p><em>Automatisch</em> folgt jeweils der passenden Bedienungshilfe deines Geräts.</p>
<x-help.figure name="einstellungen-bedienungshilfen" alt="Die Einstellungen Bedienungshilfen mit Kontrast, Links unterstreichen und Animationen">
    Einstellungen → Bedienungshilfen.
</x-help.figure>

<h3>Notizen und Start</h3>
<p>
    Wo Snowfox startet – bei <em>Alle Notizen</em>, <em>Angeheftet</em>, im <em>Posteingang</em> oder in einem Ordner –
    und in welchem Ordner neue Notizen landen, wenn gerade keiner offen ist. Dazu, ob die Liste unter jedem Titel eine
    Zeile Text zeigt, und ob der Editor Tippfehler unterstreicht. Unter <em>Seitenleiste</em> schaltest du Einträge ab,
    die du nicht brauchst – etwa Kalender, Vorlagen oder Mediathek; <em>Alle Notizen</em>, die Ordner und der
    Papierkorb bleiben immer. Das gilt für dein Konto auf allen Geräten.
</p>
<p>
    Unter <strong>Erinnerungen</strong> schaltest du eine Nachricht am Morgen ein: Zur gewählten Uhrzeit sagt Snowfox
    dir, was heute ansteht – fällige Aufgaben, Notizen mit dem heutigen Datum, Neues im Posteingang. Steht nichts an,
    kommt auch nichts. Sie kommt <em>per E-Mail</em> (dafür braucht dein Konto eine bestätigte Adresse) und als
    <em>Push-Mitteilung</em> auf jedes Gerät, auf dem du sie einschaltest – Handy, Laptop, Tablet, jedes für sich. Auf
    iPhone und iPad geht Push erst, wenn Snowfox auf dem Home-Bildschirm liegt. <em>Jetzt schicken</em> zeigt dir
    gleich, wie sie aussieht.
</p>

<h3>Dieses Gerät</h3>
<p>Auch das gilt nur für dieses Gerät:</p>
<ul>
    <li><strong>Offline verfügbar</strong>: Nur Markiertes oder Alles, dazu die Übersicht „Verwalten …“,</li>
    <li><strong>Rundgang erneut zeigen</strong>, <strong>Was ist neu</strong> – die Neuerungen der letzten Version, die nach einem Update einmal von selbst erscheinen – und die Übersicht der <strong>Tastenkürzel</strong>.</li>
</ul>
<x-help.figure name="einstellungen-geraet" alt="Die Einstellungen Dieses Gerät mit Offline verfügbar, Rundgang und Tastenkürzeln">
    Einstellungen → Dieses Gerät.
</x-help.figure>

<h3>Verbindungen</h3>
<p>
    Hier verbindest du deine eigene KI – etwa Claude – mit deinen Notizen. Das läuft über <strong>MCP</strong>
    (Model Context Protocol), einen offenen Standard, den viele KI-Apps verstehen. Die KI kann dann suchen, Notizen und
    PDFs lesen und – wenn du es erlaubst – Notizen anlegen, ändern, verschieben und in den Papierkorb legen. Sie handelt
    dabei mit den Rechten deines Kontos; was sie ändert, steht unter deinem Namen im Versionsverlauf.
</p>
<p><strong>Mit Anmeldung</strong> – für claude.ai und ChatGPT:</p>
<ol>
    <li>Kopiere die <strong>Adresse</strong> unter „Mit Anmeldung verbinden“.</li>
    <li>Füge sie in deiner KI als eigenen Konnektor ein – in claude.ai unter Einstellungen → Konnektoren, in ChatGPT unter den Einstellungen für Apps und Konnektoren.</li>
    <li>Die KI schickt dich hierher: Melde dich an, wähle <em>Nur lesen</em> oder <em>Lesen und ändern</em> und tippe auf <strong>Erlauben</strong>.</li>
</ol>
<x-help.figure name="oauth-zustimmung" alt="Die Seite, auf der man einer KI-App den Zugriff erlaubt, mit der Wahl zwischen Nur lesen und Lesen und ändern">
    claude.ai möchte zugreifen: Du entscheidest, was die App darf. Unter dem Namen steht, wohin es danach zurückgeht.
</x-help.figure>
<p><strong>Mit Schlüssel</strong> – für Claude Code, Claude Desktop, Cursor und ähnliche Apps:</p>
<ol>
    <li>Gib dem neuen Schlüssel einen <strong>Namen</strong>, etwa „Claude am Laptop“, und lege fest, ob er Notizen <strong>ändern</strong> darf.</li>
    <li><strong>Schlüssel erstellen</strong> – er erscheint genau einmal. Kopiere ihn sofort.</li>
    <li>Wähle deine App und übernimm den fertigen Befehl oder die Konfiguration.</li>
</ol>
<p>
    Alle verbundenen Apps stehen unter <em>Verbundene Apps</em>; mit <strong>Trennen</strong> kommt eine App nicht mehr
    herein. Den Bereich gibt es, sobald ein Admin MCP eingeschaltet hat.
</p>
<x-help.figure name="einstellungen-verbindungen" alt="Die Einstellungen Verbindungen mit einem neuen Schlüssel und der Anleitung für Claude Code">
    Einstellungen → Verbindungen: ein frisch erstellter Schlüssel mit dem Befehl für Claude Code.
</x-help.figure>
<x-help.tip kind="note">
    Behandle einen Schlüssel wie ein Passwort: Wer ihn hat, kommt mit deinen Rechten an alle Notizen dieser Instanz.
</x-help.tip>

<h3>MCP-Server <span class="help-badge">Admin</span></h3>
<p>
    Hier schalten Admins MCP für die ganze Instanz ein oder aus. Ist es aus, kommt keine KI-App herein; die Verbindungen
    bleiben für später erhalten. Darunter stehen die Verbindungen aller Konten – jede lässt sich hier trennen.
</p>
<x-help.figure name="einstellungen-mcp" alt="Die Einstellungen MCP-Server mit dem Schalter und der Liste aller Verbindungen">
    Einstellungen → MCP-Server.
</x-help.figure>

<h3>Auftritt <span class="help-badge">Admin</span></h3>
<p>
    Hier machst du die Instanz zu deiner: ein eigener <strong>Name</strong> (im Browser-Tab, auf der Anmeldeseite, in
    Mails und in der Authenticator-App), ein <strong>Logo</strong> (PNG, JPEG oder WebP), eine <strong>Farbe</strong>
    für alle, die keine eigene Akzentfarbe gewählt haben, eine <strong>Begrüßung</strong> auf der Anmeldeseite und Links
    zu <strong>Impressum</strong> und <strong>Datenschutz</strong>. Leer gelassen bleibt alles bei Snowfox Notes.
</p>
<p>
    Unter <strong>Eigenes CSS</strong> passen Fortgeschrittene die Oberfläche selbst an – die Regeln gelten für alle
    und kommen nach dem Stil der App. Macht etwas die Oberfläche unbedienbar, leere das Feld und speichere; die
    Einstellungen bleiben dafür immer erreichbar.
</p>

<h3>Mitglieder und Einladungen <span class="help-badge">Admin</span></h3>
<p>
    Unter <strong>Mitglieder</strong> verwalten Admins die Konten und ihre Rollen, unter <strong>Einladungen</strong>
    den Zugangscode und was ein selbst angelegtes Konto wird. Mehr dazu unter
    <a href="#zusammenarbeit">Zusammenarbeit</a>.
</p>
<x-help.figure name="einstellungen-einladungen" alt="Die Einstellungen Einladungen mit Zugangscode und der Rolle für neue Konten">
    Einstellungen → Einladungen.
</x-help.figure>

<h3>E-Mail-Versand <span class="help-badge">Admin</span></h3>
<p>
    Damit Snowfox Mails verschickt – Links für ein neues Passwort und zum Bestätigen von Adressen –, trägt ein Admin
    hier den <strong>SMTP-Server</strong> ein: Server, Verschlüsselung (SSL/TLS auf Port 465 oder STARTTLS auf 587),
    Benutzername und Passwort. Die Daten bekommst du von deinem Webspace- oder Mail-Anbieter; oft sind es dieselben
    wie für dein Mailprogramm. Das Passwort wird verschlüsselt gespeichert und nie wieder angezeigt.
    Mit <em>Testmail</em> prüfst du, ob alles ankommt. Ohne Zugangsdaten gibt es kein „Passwort vergessen“.
</p>

<h3>Texterkennung</h3>
<p>
    Text, den ein PDF enthält, liest der Browser immer selbst. Hier legen Admins fest, wer <strong>Scan-Seiten</strong>
    liest: niemand, der Browser oder <strong>Mistral</strong>. Für Mistral kommt ein Schlüssel dazu;
    <strong>Testen</strong> prüft, ob er funktioniert. Darunter steht, wie weit die PDFs gelesen sind.
</p>
<x-help.figure name="einstellungen-texterkennung" alt="Die Einstellungen Texterkennung mit der Wahl, wer Scan-Seiten liest">
    Einstellungen → Texterkennung.
</x-help.figure>

<h3>AI-Assistant</h3>
<p>
    Wer den AI-Assistant nutzen darf, legt hier für dieses Gerät fest, wie er am Handy erscheint: per Wisch vom rechten
    Rand oder zusätzlich als Knopf. Admins wählen außerdem, wer antwortet – anfangs ist alles aus:
</p>
<ul>
    <li><strong>AI-Assistant</strong>: <em>Aus</em>, <em>OpenAI</em>, <em>Mistral</em> oder <em>Eigener Server</em>, dazu das Modell. <strong>Testen</strong> stellt dem Modell eine kurze Frage.</li>
    <li><strong>Diktat</strong>: dieselbe Auswahl für Sprache zu Text.</li>
    <li>Darunter die <strong>Zugänge</strong> der gewählten Dienste: der Schlüssel für OpenAI oder Mistral, beim eigenen Server die Adresse und, falls nötig, ein Schlüssel. Der Test fragt die Liste der Modelle ab – das kostet nichts und zeigt, ob der Zugang stimmt.</li>
</ul>
<x-help.figure name="einstellungen-assistent" alt="Die Einstellungen AI-Assistant mit der Wahl des Dienstes und dem Modell">
    Einstellungen → AI-Assistant.
</x-help.figure>

<h3>Daten</h3>
<p>
    Ein Blick auf den <strong>Bestand</strong> – wie viele Ordner, Notizen, Labels und Dateien es gibt und wie viel
    Platz auf dem Server frei ist. Admins stellen hier die <strong>Papierkorbfrist</strong> ein, können alle
    <strong>Versionsverläufe löschen</strong> und mit <strong>Jetzt aufräumen</strong> den abgelaufenen Papierkorb
    leeren, verwaiste Dateien entfernen und den Suchindex neu aufbauen.
</p>
<x-help.figure name="einstellungen-daten" alt="Die Einstellungen Daten mit Bestand, Papierkorbfrist und Versionen">
    Einstellungen → Daten.
</x-help.figure>

<h3>Sichern und Einlesen</h3>
<p>Siehe <a href="#export">Export, Drucken und Sicherungen</a>.</p>

<h3>System <span class="help-badge">Admin</span></h3>
<p>
    Zeigt die <strong>laufende Fassung</strong> der App. Admins spielen hier <strong>Updates</strong> ein: das neue
    Paket (die ZIP-Datei eines Releases) wählen, die App prüft jede einzelne Datei, und
    <em>Jetzt einspielen</em> tauscht die Programmdateien – Datenbank, Dateien und Einstellungen bleiben unberührt.
    Die vorige Fassung bleibt aufbewahrt und lässt sich mit <em>Zurück zu …</em> wiederherstellen.
</p>
<p>
    Ist eine <strong>neue Fassung erschienen</strong>, zeigt ein Punkt an <em>Einstellungen</em> das an, und hier steht
    der Link zum Download. Dafür fragt Snowfox einmal am Tag nach, wenn ein Admin die App öffnet – mitgeschickt wird
    dabei nichts über deine Instanz. Geladen und eingespielt wird nichts von selbst. <em>Nach neuen Fassungen
    schauen</em> schaltet das ab, <em>Jetzt nachsehen</em> fragt sofort.
</p>
<p>
    Unter <strong>Zeitsteuerung</strong> steht, wie Erinnerungen pünktlich kommen und Sicherungen auch nachts laufen:
    Etwas muss den Server alle paar Minuten wecken. Hat dein Webspace kein Cron, trägst du die geheime
    <em>Takt-Adresse</em> bei einem kostenlosen Dienst wie cron-job.org ein; mit Cron nimmst du den Befehl darunter.
    Ohne beides geschieht das nur, während jemand mit Snowfox arbeitet.
</p>
<x-help.figure name="einstellungen-system" alt="Die Einstellungen System mit der laufenden Fassung und dem Update-Bereich">
    Einstellungen → System.
</x-help.figure>
<x-help.tip kind="note">
    Ein Update bringt neuen Programmcode auf den Server. Spiel deshalb nur Pakete ein, die du selbst gebaut hast oder
    deren Herkunft du kennst.
</x-help.tip>
