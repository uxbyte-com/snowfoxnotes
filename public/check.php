<?php
/**
 * Setup check page: tells whether the server brings everything along.
 *
 * **Deliberately old-fashioned** – no `match`, no arrow functions, nothing
 * from PHP 8, and no Laravel. It is the tool for the case that the server
 * cannot run the app, so it has to run where everything else ends with a
 * blank page and error 500. Hence it is excluded from Pint (pint.json).
 *
 * After setup it reveals nothing any more – checked first, before anything
 * else runs: as soon as the app has set up its database (the stamp file of
 * App\Http\Middleware\PrepareDatabase, wherever DB_DATABASE points) or an
 * account exists in the default database. Deleting the file would not help:
 * every update brings it back.
 */
$base = dirname(__DIR__);

$done = is_file($base . '/storage/app/database-stamp') || is_file($base . '/storage/app/datenbank-stand');
$dbFile = $base . '/database/database.sqlite';
if (!$done && is_file($dbFile) && extension_loaded('pdo_sqlite')) {
    try {
        $pdo = new PDO('sqlite:' . $dbFile);
        $count = $pdo->query('SELECT COUNT(*) FROM users');
        $done = $count !== false && (int) $count->fetchColumn() > 0;
    } catch (Exception $e) {
        $done = false;
    }
}
if ($done) {
    header('Content-Type: text/html; charset=utf-8');
    exit('<!doctype html><meta charset="utf-8"><title>Snowfox Notes</title><p style="font-family:system-ui;margin:3rem">Die Einrichtung ist abgeschlossen. Diese Seite gibt nichts mehr aus.</p>');
}

@ini_set('display_errors', '1');
@error_reporting(E_ALL);

define('NOTIZEN_MIN_PHP', '8.5.0');

$checks = array();
$phpOk = version_compare(PHP_VERSION, NOTIZEN_MIN_PHP, '>=');
$checks[] = array(
    'PHP ' . NOTIZEN_MIN_PHP . ' oder neuer',
    $phpOk,
    $phpOk
        ? 'Gefunden: ' . PHP_VERSION
        : 'Gefunden: ' . PHP_VERSION . '. Zu alt – Laravel lässt sich damit nicht einmal einlesen, jede Anfrage endet mit Fehler 500. Die Fassung stellst du bei den meisten Anbietern im Kundenmenü je Domain um.',
);

$extensions = array(
    'pdo_sqlite' => 'Ohne SQLite kann nichts gespeichert werden.',
    'mbstring' => 'Wird von Laravel gebraucht.',
    'openssl' => 'Wird für Sitzungen und verschlüsselte Schlüssel gebraucht.',
    'fileinfo' => 'Erkennt die Art hochgeladener Dateien.',
    'ctype' => 'Wird von Laravel gebraucht.',
    'tokenizer' => 'Wird von Laravel gebraucht.',
    'xml' => 'Wird von Laravel gebraucht.',
    'curl' => 'Für den AI-Assistant, das Diktat und die Texterkennung mit Mistral. Ohne cURL läuft die App, nur ohne diese Dienste.',
    'zip' => 'Zum Einlesen von ZIP-Sicherungen. Die JSON-Sicherung geht auch ohne.',
);
foreach ($extensions as $name => $hint) {
    $has = extension_loaded($name);
    $checks[] = array('Erweiterung ' . $name, $has || $name === 'curl' || $name === 'zip', $has ? 'Vorhanden.' : $hint);
}

$sqlite = class_exists('SQLite3') ? SQLite3::version() : null;
$fts = false;
if (extension_loaded('pdo_sqlite')) {
    try {
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec('CREATE VIRTUAL TABLE t USING fts5(a)');
        $fts = true;
    } catch (Exception $e) {
        $fts = false;
    }
}
$checks[] = array('Volltextsuche (FTS5)', true, $fts ? 'Vorhanden.' : 'Fehlt – die Suche fällt auf eine langsamere Variante zurück. Kein Hindernis.');

foreach (array('storage', 'storage/app', 'storage/framework', 'storage/logs', 'bootstrap/cache', 'database') as $dir) {
    $path = $base . '/' . $dir;
    $ok = is_dir($path) && is_writable($path);
    $checks[] = array('Verzeichnis ' . $dir . '/ beschreibbar', $ok, $ok ? 'In Ordnung.' : 'Rechte auf 775 setzen (per FTP-Programm: „Dateiattribute“).');
}

$checks[] = array('Datei-Uploads', (bool) ini_get('file_uploads'), 'Grenze je Anfrage: ' . ini_get('upload_max_filesize') . ' (Formular) · ' . ini_get('post_max_size') . ' (gesamt). Große Dateien kommen trotzdem durch – sie werden in 2-MB-Stücken übertragen.');

// Links in mails (a new password) are built from APP_URL – without it from the request, whose host can be forged.
$env = is_file($base . '/.env') ? (string) file_get_contents($base . '/.env') : '';
$appUrl = preg_match('/^APP_URL=\s*"?([^"\r\n]*)"?\s*$/m', $env, $m) === 1 ? trim($m[1]) : '';
$here = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'example.org');
$checks[] = array('Adresse der Instanz (APP_URL)', true, $appUrl !== '' && $appUrl !== 'http://localhost'
    ? 'Gesetzt: ' . htmlspecialchars($appUrl, ENT_QUOTES)
    : 'Fehlt – bitte in die .env eintragen, etwa APP_URL=' . htmlspecialchars($here, ENT_QUOTES) . '. Sonst bauen Links in Mails (neues Passwort) ihre Adresse aus der Anfrage, und die lässt sich fälschen.');

// Updates from the settings swap directories by renaming – PHP must be allowed to write in the app directory for that.
$selfUpdate = is_writable($base) && is_writable($base . '/app') && is_writable($base . '/vendor') && extension_loaded('zip');
$checks[] = array('Updates über die Einstellungen', true, $selfUpdate
    ? 'Möglich – künftige Pakete lassen sich unter Einstellungen → System einspielen.'
    : 'Nicht möglich (PHP darf das Programmverzeichnis nicht ändern oder zip fehlt). Kein Hindernis – Updates gehen dann per FTP.');

$env = is_file($base . '/.env');
$checks[] = array('Datei .env vorhanden', $env, $env ? 'In Ordnung.' : 'Fehlt – das Paket aus scripts/build-release.sh bringt sie mit.');

$https = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
$checks[] = array('Verschlüsselte Verbindung', $https, $https ? 'Vorhanden.' : 'Ohne HTTPS wandern Passwort und Notizen im Klartext durchs Netz, und die App lässt sich nicht installieren.');

$allOk = true;
foreach ($checks as $check) {
    if (!$check[1]) {
        $allOk = false;
    }
}
header('Content-Type: text/html; charset=utf-8');
?><!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Snowfox Notes – Prüfung</title>
<style>
body { font: 15px/1.5 -apple-system, system-ui, sans-serif; max-width: 720px; margin: 3rem auto; padding: 0 1rem; color: #1c1c1e; }
li { list-style: none; margin: 0 0 12px; padding-left: 28px; position: relative; }
li::before { position: absolute; left: 0; font-weight: 700; }
li.ok::before { content: '✓'; color: #248a3d; }
li.nein::before { content: '✗'; color: #d70015; }
small { color: #6e6e73; display: block; }
</style>
</head>
<body>
<h1>Snowfox Notes – Prüfung</h1>
<ul>
<?php foreach ($checks as $check) { ?>
    <li class="<?php echo $check[1] ? 'ok' : 'nein'; ?>"><?php echo htmlspecialchars($check[0]); ?><small><?php echo htmlspecialchars($check[2]); ?></small></li>
<?php } ?>
</ul>
<p id="ocr-check"></p>
<p><?php echo $allOk ? 'Alles bereit. <a href="./">Zur App</a> – beim ersten Aufruf richtet sie ihre Datenbank selbst ein.' : 'Bitte die rot markierten Punkte beheben und die Seite neu laden.'; ?></p>
<script>
// Whether this host hands out the files for reading scans. Only the browser can tell: it is the one asking.
(function () {
    var out = document.getElementById('ocr-check');
    var files = ['ocr/worker.min.js', 'ocr/tesseract-core-simd-lstm.wasm.js', 'ocr/deu.traineddata.gz', 'ocr/eng.traineddata.gz'];
    Promise.all(files.map(function (file) {
        return fetch(file, { method: 'HEAD' }).then(function (response) { return response.ok ? null : file; }, function () { return file; });
    })).then(function (results) {
        var missing = results.filter(Boolean);
        out.textContent = missing.length === 0
            ? '✓ Die Texterkennung im Browser findet ihre Dateien.'
            : 'Hinweis: Dieser Server liefert ' + missing.join(', ') + ' nicht aus. Die App läuft trotzdem, nur Scans lassen sich dann nicht im Browser lesen.';
    });
})();
</script>
</body>
</html>
