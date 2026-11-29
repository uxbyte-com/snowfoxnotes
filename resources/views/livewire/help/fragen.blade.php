<dl class="help-faq">
    <dt>Muss ich irgendwo auf „Speichern“ drücken?</dt>
    <dd>Nein. Jede Änderung wird kurz nach dem Tippen auf deinem Server gespeichert.</dd>

    <dt>Wo liegen meine Daten?</dt>
    <dd>
        Ausschließlich auf dem Server, auf dem diese Instanz läuft: Notizen in einer Datenbank, Bilder, Anhänge und
        PDFs als Dateien daneben. Nur wenn ein Admin für Scans Mistral wählt, gehen PDFs mit Scan-Seiten zum Lesen dorthin. Nutzt du den AI-Assistant, gehen die dafür nötigen Inhalte an den
        Dienst, den ein Admin gewählt hat – beim eigenen Server bleiben sie bei dir. Und wenn du eine KI über MCP verbindest, liest sie, was du ihr erlaubst.
    </dd>

    <dt>Ich habe aus Versehen etwas gelöscht.</dt>
    <dd>
        Schau in den <a href="#versionen">Papierkorb</a> – von dort lässt sich alles wiederherstellen, bis die Frist
        abläuft. Hast du nur Text überschrieben, hilft der <a href="#versionen">Versionsverlauf</a>.
    </dd>

    <dt>Oben steht „Nicht gespeichert – der Server ist gerade nicht erreichbar“.</dt>
    <dd>
        Keine Sorge: Dein Text bleibt im Editor und wird in wachsenden Abständen erneut gesendet, bis es klappt.
        Schließe die Seite in der Zeit möglichst nicht.
    </dd>

    <dt>Oben steht „Diese Notiz wurde zwischendurch woanders geändert“.</dt>
    <dd>
        Jemand (oder du auf einem anderen Gerät) hat dieselbe Notiz gleichzeitig bearbeitet. Dein Text gilt, der andere
        Stand liegt im Versionsverlauf und lässt sich von dort zurückholen.
    </dd>

    <dt>Ich sehe keine Knöpfe zum Anlegen oder Bearbeiten.</dt>
    <dd>Dein Konto hat die Rolle <strong>Leser</strong>. Ein Admin kann das unter Einstellungen → Mitglieder ändern.</dd>

    <dt>Der AI-Assistant fehlt oder antwortet nicht.</dt>
    <dd>
        Entweder ist er noch aus (Einstellungen → AI-Assistant, nur Admins: einen Dienst wählen) oder dein Konto darf die
        KI nicht nutzen (Häkchen „Darf KI nutzen“ unter Einstellungen → Mitglieder). Mit „Testen“ prüft ein Admin, ob
        Zugang und Modell funktionieren.
    </dd>

    <dt>Die Suche findet nichts in meinem PDF.</dt>
    <dd>
        Dafür muss das PDF gelesen sein, und die Leiste daneben zeigt, wie weit das ist. Text im PDF geht in Sekunden.
        Scans dauern länger und brauchen, wenn sie im Browser erkannt werden, die geöffnete App an einem Computer.
        Steht die Texterkennung auf „Aus“, bleiben Scans ohne Text.
    </dd>

    <dt>Eine Notiz fehlt in der Offline-Ansicht.</dt>
    <dd>
        Offline liegt nur bereit, was du auf diesem Gerät als <em>Offline verfügbar</em> markiert hast – oder alles,
        wenn du unter Einstellungen → Dieses Gerät „Alles“ gewählt hast.
    </dd>

    <dt>Das App-Symbol auf dem Home-Bildschirm hat sich nicht geändert.</dt>
    <dd>Ein bereits abgelegtes Symbol bleibt, wie es ist. Entferne es und füge die App neu zum Home-Bildschirm hinzu.</dd>

    <dt>Ich habe mein Passwort vergessen.</dt>
    <dd>
        Hast du unter Einstellungen → Konto eine bestätigte E-Mail-Adresse, klick auf der Anmeldeseite auf
        <em>Passwort vergessen?</em> – du bekommst einen Link, der eine Stunde gilt. Sonst setzt dir ein Admin unter
        Einstellungen → Mitglieder ein neues. Sperrt sich der einzige Admin aus, hilft auf dem Server die
        Kommandozeile: <code>php artisan notes:account:password "Name"</code> fragt das neue Passwort verdeckt ab.
    </dd>

    <dt>Mein Handy mit der Authenticator-App ist weg.</dt>
    <dd>
        Melde dich mit einem deiner Wiederherstellungscodes an und richte die Zwei-Faktor-Anmeldung unter Einstellungen →
        Konto neu ein. Hast du keine Codes mehr, schaltet ein Admin sie unter Einstellungen → Mitglieder für dich aus.
        Betrifft es den einzigen Admin, hilft auf dem Server: <code>php artisan notes:account:2fa-off "Name"</code>.
    </dd>

    <dt>Wie ziehe ich auf einen anderen Server um?</dt>
    <dd>
        Lade unter Einstellungen → Sichern und Einlesen die ZIP-Sicherung herunter, richte die neue Instanz ein und lies
        die Sicherung dort als Admin wieder ein. Notizen, Ordner, Dateien, Versionen und Anmerkungen kommen mit.
    </dd>

    <dt>Funktioniert die App in jedem Browser?</dt>
    <dd>
        In allen aktuellen Browsern – Safari, Chrome, Edge und Firefox, am Rechner wie am Handy. Für die Offline-Ansicht
        und die Installation als App sollte die Instanz über HTTPS erreichbar sein.
    </dd>
</dl>
