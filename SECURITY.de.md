# Sicherheitsrichtlinie

[English](SECURITY.md) · Deutsch

In Snowfox Notes liegen private Notizen von Menschen, darum sind Sicherheitsmeldungen willkommen. Danke, dass du dir die Zeit nimmst.

## Eine Schwachstelle melden

**Bitte öffne kein öffentliches Issue.** Melde sie stattdessen vertraulich über GitHub: [Schwachstelle melden](../../security/advisories/new).

Bitte schreib dazu:

- was ein Angreifer tun kann und welche Rolle oder welchen Zugang er dafür braucht
- die Schritte zum Nachstellen, am besten auf einer frischen Instanz
- die Fassung, sie steht unter Einstellungen → System
- deinen Namen für die Danksagung, falls du genannt werden möchtest

Teste bitte nur auf deiner eigenen Instanz und greife nicht auf Daten anderer zu.

## Wie es weitergeht

Snowfox ist ein kleines Projekt, das in der Freizeit gepflegt wird. Unser Ziel:

- deine Meldung innerhalb von 7 Tagen zu bestätigen
- dir innerhalb von 30 Tagen zu sagen, was wir vorhaben
- so bald wie möglich einen Fix zu veröffentlichen, danach ein Security Advisory, das dich auf Wunsch nennt

Gib uns bitte die Gelegenheit, einen Fix zu veröffentlichen, bevor du öffentlich über das Problem sprichst.

## Unterstützte Fassungen

Sicherheitsfixes bekommt nur das neueste Release. Admins sehen in der App einen Hinweis, wenn es ein neues gibt.

## Was als Schwachstelle zählt

Davon wollen wir am dringendsten hören:

- Notizen, Ordner oder Dateien ohne Berechtigung sehen oder ändern: Rollen, Ordner-Freigaben oder die Leser-Rolle umgehen
- Anmeldung, Zwei-Faktor-Anmeldung, Passwort-Zurücksetzen oder den Zugangscode umgehen
- Fehler in OAuth oder den Zugangsschlüsseln des MCP-Servers, oder ein KI-Client bekommt mehr Rechte als sein Konto und sein Schlüssel
- Cross-Site-Scripting über Notizen, Importe, Vorlagen, Vorlagen-Pakete, Dateinamen oder PDFs
- Pfade, die in Update-Paketen, Sicherungen oder Importen aus dem Programmordner hinausführen
- Gespeicherte Geheimnisse, die nach außen gelangen, etwa der Instanzschlüssel, API-Schlüssel, das SMTP-Passwort oder Zwei-Faktor-Geheimnisse
- Daten, die nach dem Abmelden auf einem Gerät bleiben

## Was nicht zählt

Manches ist eine Grenze der Bauweise und keine Schwachstelle. Das steht unten im Sicherheitsmodell. Außerdem nicht dazu gehören:

- Alles, was bereits die Admin-Rolle voraussetzt, außer es überschreitet eine unten genannte Grenze
- Angriffe, die Kontrolle über den Server oder das entsperrte Gerät des Opfers voraussetzen
- Angriffe über schiere Menge und Rate-Limits auf geteiltem Webspace
- Eine verwundbare Abhängigkeit, die sich über Snowfox nicht erreichen lässt
- Vorschläge zur Härtung ohne konkreten Angriff, etwa fehlende Header. Die sind als normales Issue willkommen

## Sicherheitsmodell

**Wer den Server betreibt, kann alles lesen.** Notizen und Dateien liegen unverschlüsselt auf dem Server, eine Ende-zu-Ende-Verschlüsselung gibt es nicht. Geheimnisse sind mit dem Schlüssel der Instanz verschlüsselt: API-Schlüssel, SMTP- und WebDAV-Passwort, Zwei-Faktor-Geheimnisse und der private Push-Schlüssel. Passwörter liegen als Hash vor. Von Zugangsschlüsseln, Links zum Zurücksetzen des Passworts und Wiederherstellungscodes werden nur Hashes gespeichert.

**Der Admin-Rolle wird vertraut.** Update-Pakete sind nicht signiert. Das Manifest fängt beschädigte Pakete ab, beweist aber nicht, wer eines gebaut hat. Ein Admin kann auf diesem Weg also beliebigen Code auf dem Server ausführen. Außerdem können Admins CSS hinzufügen, das für alle gilt.

**Eingeschränkte Ordner sind in der App vor Admins verborgen, aber nicht vor der Instanz.** Admins sehen eingeschränkte Ordner anderer nicht, können aber eine Sicherung der ganzen Instanz herunterladen, die sie enthält. Jede solche Sicherung wird mit Zeitpunkt und Namen vermerkt und in den Einstellungen angezeigt, und der Freigabe-Dialog sagt das offen. Kommt ein Admin auf einem anderen Weg an einen eingeschränkten Ordner, melde das bitte.

**Für jede Frage der Zugriffsrechte gibt es genau einen Ort.** Rollen prüfen Gates und Livewire-Attribute, und neue Livewire-Methoden sind für Leser gesperrt, bis sie ausdrücklich freigegeben werden. Das Lesen filtern globale Scopes bei jeder Abfrage. Das Schreiben prüfen Policies, in den Service-Methoden, die die Änderung vornehmen, egal ob Editor, MCP oder ein Offline-Gerät sie aufruft.

**MCP ist standardmäßig aus.** Es arbeitet mit den Rechten des verbundenen Kontos und schreibt nur, wenn Konto und Schlüssel es dürfen. Was eine verbundene KI liest, geht an ihren Anbieter. Ob du dem vertraust, entscheidest du.

**PDFs werden standardmäßig im Browser gelesen.** Text und Scans bleiben auf der Instanz und den Geräten ihrer Nutzer. Nur wenn ein Admin Mistral wählt, gehen PDFs mit Scan-Seiten als ganze Datei dorthin und werden dort danach gelöscht. PDFs in eingeschränkten Ordnern bleiben außen vor, außer ein Admin erlaubt sie gesondert. Ein Browser kann den Text von PDFs einreichen, die sein Konto öffnen darf. Dieser Text füllt nur Seiten ohne Text und ersetzt nie welchen, wird aber nicht gegen die Datei geprüft.

**Offline-Kopien liegen auf dem Gerät.** Offline bereitgehaltene Notizen liegen unverschlüsselt im Browser. Abmelden entfernt sie, ebenso die Anmeldung eines anderen Kontos auf demselben Gerät.

**Eine vollständige Content Security Policy gibt es noch nicht.** Alpine bräuchte dafür zuerst seinen CSP-Build. Vor XSS schützt das Maskieren, melde darum bitte jede Lücke darin.

**Sicherungen sind nicht verschlüsselt.** Eine Sicherungs-ZIP enthält Notizen und Dateien im Klartext. Verwahre sie so sicher wie den Server selbst.

## Die eigene Instanz sicher betreiben

- Nutze HTTPS. Sobald die App einmal über HTTPS aufgerufen wurde, leitet sie dorthin um und schickt HSTS.
- Lass das Web-Verzeichnis auf `public/` zeigen, wenn dein Anbieter das erlaubt.
- Vergib die Admin-Rolle sparsam und schalte für Admin-Konten die Zwei-Faktor-Anmeldung ein.
- Spiele Updates bald nach ihrem Erscheinen ein.
- Behandle `storage/app/instance-key`, `.env` und deine Sicherungen als Geheimnisse.
- Installiere Update- und Vorlagen-Pakete nur aus Quellen, denen du vertraust.
