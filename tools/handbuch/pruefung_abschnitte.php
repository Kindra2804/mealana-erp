<?php
/**
 * Online-Handbuch, Kapitel „Finanzprüfung“: Datensatzbeschreibung und E 131-Text aus dem Programm
 * übernehmen, damit Handbuch und Export nie auseinanderlaufen.
 *
 *   php tools/handbuch/pruefung_abschnitte.php
 *
 * Schreibt
 *  - in docs/handbuch-online/kapitel/finanzpruefung.md zwischen <!-- DATENSATZ:START/ENDE --> und
 *    <!-- E131:START/ENDE --> (alles dazwischen wird ersetzt),
 *  - docs/handbuch-online/dateien/Datensatzbeschreibung.txt und E131_Beschreibung_Muster.txt
 *    (kopiert bauen.py nach website/handbuch/dateien/).
 * Quelle: erp/src/modules/kasse/PruefExportBeschreibung.php + erp/templates/pruefung/e131_beschreibung.txt.
 * Datentypen liest es aus der lokalen Datenbank (nur information_schema, keine Daten).
 * Nach Änderungen an der Beschreibung: dieses Skript, dann bauen.py, dann hochladen.
 */
$repo = dirname(__DIR__, 2);
require $repo . '/erp/config/bootstrap.php';
require_once $repo . '/erp/src/modules/kasse/PruefExportService.php';

$db    = Database::getInstance();
$typen = PruefExportBeschreibung::spaltenTypen($db);
$h     = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);

// --- Datensatzbeschreibung als aufklappbare Tabellen je Datei ---
$md = '';
$spaltenJeDatei = [];
foreach (PruefExportBeschreibung::DATEIEN as $datei => $d) {
    $spaltenJeDatei[$datei] = array_keys($d['spalten']);
    $md .= '<details markdown="1"><summary><code>' . $datei . '.csv</code> – ' . $h($d['titel']) . "</summary>\n\n";
    $md .= $d['inhalt'] . "\n\n";
    $md .= "| Spalte | Bedeutung | Typ |\n|---|---|---|\n";
    foreach ($d['spalten'] as $sp => $text) {
        $zelle = str_replace('|', '\\|', $text);
        $md .= '| `' . $sp . '` | ' . $zelle . ' | ' . PruefExportBeschreibung::typFuer($typen, $datei, $sp) . " |\n";
    }
    $md .= "\n</details>\n\n";
}

// --- E 131 als Muster (ohne Firmendaten) ---
$e131 = strtr((string)file_get_contents($repo . '/erp/templates/pruefung/e131_beschreibung.txt'), [
    '{{VERSION}}' => APP_VERSION,
    '{{FIRMA}}'   => '(Ihr Unternehmen – im Export automatisch eingesetzt)',
    '{{KASSEN}}'  => '(Ihre Kassen mit RKSV-Kassen-ID – im Export automatisch eingesetzt)',
    '{{DATUM}}'   => date('d.m.Y'),
]);
$e131Md = "<details markdown=\"1\"><summary>Wortlaut der E 131-Beschreibung anzeigen</summary>\n\n<pre class=\"e131\">"
        . $h($e131) . "</pre>\n\n</details>\n";

$kapitel = $repo . '/docs/handbuch-online/kapitel/finanzpruefung.md';
$text = file_get_contents($kapitel);
$ersetze = function (string $text, string $marke, string $inhalt): string {
    $neu = preg_replace('/(<!-- ' . $marke . ':START -->)(.*?)(<!-- ' . $marke . ':ENDE -->)/s',
        '$1' . "\n" . str_replace(['\\', '$'], ['\\\\', '\\$'], $inhalt) . '$3', $text, 1, $n);
    if (!$n) { fwrite(STDERR, "Marke $marke nicht gefunden\n"); exit(1); }
    return $neu;
};
$text = $ersetze($text, 'DATENSATZ', $md);
$text = $ersetze($text, 'E131', $e131Md);
file_put_contents($kapitel, $text);

$ordner = $repo . '/docs/handbuch-online/dateien';
if (!is_dir($ordner)) mkdir($ordner, 0777, true);
file_put_contents($ordner . '/Datensatzbeschreibung.txt', "\xEF\xBB\xBF" . PruefExportBeschreibung::alsText($spaltenJeDatei, $typen));
file_put_contents($ordner . '/E131_Beschreibung_Muster.txt', "\xEF\xBB\xBF" . str_replace(["\r\n", "\n"], ["\n", "\r\n"], $e131));

echo "Kapitel finanzpruefung.md aktualisiert (" . count(PruefExportBeschreibung::DATEIEN) . " Dateien), Downloads in docs/handbuch-online/dateien/\n";
