<p>
    Alle Konten einer Instanz arbeiten im <strong>selben Bestand</strong>: dieselben Ordner, Notizen und Labels – es sei
    denn, ein Ordner ist nur für bestimmte Personen freigegeben (siehe <em>Freigaben</em> unten). Was jemand ändern
    darf, hängt an seiner <strong>Rolle</strong>.
</p>

<table class="help-table">
    <thead><tr><th>Rolle</th><th>darf</th></tr></thead>
    <tbody>
        <tr><td><strong>Admin</strong></td><td>alles – auch Konten anlegen, bearbeiten und entfernen, Rollen vergeben, KI-Schlüssel, Updates, Papierkorbfrist, Aufräumen, alte Sicherungen einlesen</td></tr>
        <tr><td><strong>User</strong></td><td>Notizen, Ordner, Labels und PDFs anlegen und ändern, Markdown einlesen, die ZIP-Sicherung laden – aber nichts verwalten</td></tr>
        <tr><td><strong>Leser</strong></td><td>lesen, suchen, offline bereithalten, einzelne Notizen sichern und drucken, den AI-Assistant fragen</td></tr>
    </tbody>
</table>

<p>
    Leserinnen und Leser sehen die Knöpfe zum Anlegen und Bearbeiten gar nicht erst; Notizen öffnen sich für sie
    schreibgeschützt. Entschieden wird dabei auf dem Server – auch ein manipulierter Browser kann nichts ändern.
</p>

<x-help.figure name="einstellungen-mitglieder" alt="Die Mitgliederverwaltung mit Rollen und KI-Freigabe je Konto">
    Einstellungen → Mitglieder: Rolle und KI-Freigabe je Konto, darunter ein neues Konto anlegen.
</x-help.figure>

<h3>Konten verwalten</h3>
<p>Admins finden unter <strong>Einstellungen → Mitglieder</strong>:</p>
<ul>
    <li>alle Konten mit ihrer Rolle – umschalten genügt,</li>
    <li>das Häkchen <strong>Darf KI nutzen</strong> je Konto (Admins dürfen immer),</li>
    <li>den Stift zum Umbenennen und Passwort-Setzen (meldet das Konto auf allen Geräten ab) und den Papierkorb zum Entfernen – die Notizen eines entfernten Kontos bleiben erhalten,</li>
    <li><strong>Neues Konto</strong> mit Name, Passwort, Rolle und KI-Freigabe.</li>
</ul>
<p>
    Unter <strong>Einstellungen → Einladungen</strong> liegt der <strong>Zugangscode</strong> zum Kopieren oder
    Erneuern, dazu die Rolle, mit der sich neue Konten selbst anlegen – <em>Leser</em>, <em>User</em> oder <em>Aus</em>.
</p>
<x-help.tip kind="warning">
    Den letzten Admin kann niemand entfernen oder herabstufen – so sperrt sich keine Instanz aus.
</x-help.tip>

<h3>Jemanden rufen</h3>
<p>
    Mit <kbd>&#64;</kbd> im Text rufst du eine Person in die Notiz. Sie sieht das in ihrem
    <a href="#finden">Posteingang</a>. Beim Bearbeiten zeigt jede Notiz, wer sie angelegt und wer sie zuletzt
    bearbeitet hat.
</p>

<h3>Freigaben: wer einen Ordner sieht</h3>
<p>
    Jeder Ordner der obersten Ebene ist entweder <strong>für alle</strong> auf der Instanz – so wie bisher – oder nur
    für bestimmte Personen. Im Menü des Ordners wählst du unter <em>Freigabe …</em>:
</p>
<ul>
    <li><strong>Alle auf dieser Instanz</strong>: jedes Konto sieht ihn.</li>
    <li><strong>Nur ich</strong>: in der App sieht ihn niemand sonst – auch Admins nicht. Ein Schloss in der Seitenleiste zeigt das.</li>
    <li><strong>Bestimmte Personen</strong>: du wählst, wer ihn <em>liest</em> und wer ihn <em>bearbeitet</em>.</li>
</ul>
<p>
    Die Freigabe gilt für den Ordner mit allen Unterordnern und Notizen darin – auch für die Suche, Labels, Bilder, den
    Posteingang und die KI. Wer einen Ordner nur lesen darf, kann darin nichts ändern; eine neue Notiz landet dann auf
    der obersten Ebene, und was du dort offline geschrieben hast, liegt danach in den Versionen der Notiz. Ein Label
    umbenennen oder löschen ändert es nur an den Notizen, die du bearbeiten darfst. Entscheiden darf, wem der Ordner gehört: wer ihn angelegt hat – Ordner aus der Zeit vor den
    Freigaben gehören dem ersten Konto der Instanz, Ordner ohne Eigentümer entscheiden Admins.
</p>
<x-help.tip kind="note">
    Schiebst du einen Unterordner aus einem privaten Ordner heraus, bleibt er privat. Schiebst du einen Ordner in einen
    anderen, sieht ihn, wer den neuen Ordner sieht. Notizen auf der obersten Ebene, außerhalb jedes Ordners, sehen
    immer alle. Wird ein Konto gelöscht, gehen Ordner, die nur es sah, mit; geteilte Ordner gehen an eine der Personen,
    mit denen sie geteilt sind. Wer den Server betreibt, kommt technisch an alle Daten – die Freigabe regelt, wer sie in
    der App sieht. Eine Sicherung enthält, was die Person sehen darf, die sie herunterlädt. Admins können zusätzlich die
    <strong>ganze Instanz</strong> sichern, mit allen privaten Ordnern; jede solche Sicherung wird mit Zeitpunkt und Namen
    vermerkt.
</x-help.tip>
