<?php
/**
 * Merkmal „Farbfamilie“ (Migration 269) für alle vorhandenen Farben (Kind-Artikel) setzen.
 * Farbname aus der Farb-Achse (Farbe, [Uni], [Mix] …), siehe FarbfamilieService / Farbfamilie.php.
 * Schon gesetzte Farbfamilien bleiben (von Hand gepflegt), außer mit --neu.
 *
 * Aufruf (ohne --ausfuehren = Probelauf, ändert nichts):
 *   php scripts/farbfamilien_setzen.php
 *   php scripts/farbfamilien_setzen.php --ausfuehren
 *   php scripts/farbfamilien_setzen.php --ausfuehren --neu     (auch vorhandene neu ableiten)
 * Liste der nicht erkannten Farben: storage/farbfamilien_nicht_erkannt.csv (zum Nachpflegen per Massenaktion
 * „Merkmal setzen“ oder als neues Stichwort in Farbfamilie.php).
 */
set_time_limit(0);
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/core/Database.php';
require_once __DIR__ . '/../src/core/Logger.php';
require_once __DIR__ . '/../src/modules/merkmale/FarbfamilieService.php';

foreach (array_slice($argv, 1) as $arg) {
    if (!in_array($arg, ['--ausfuehren', '--neu'], true)) {
        fwrite(STDERR, "Unbekannter Schalter: $arg (erlaubt: --ausfuehren, --neu)\n");
        exit(1);
    }
}
$ausfuehren = in_array('--ausfuehren', $argv, true);
$neu        = in_array('--neu', $argv, true);

$db = Database::getInstance();
$ff = new FarbfamilieService();
if (!$ff->aktiv()) {
    fwrite(STDERR, "Merkmal „Farbfamilie“ fehlt – zuerst Migration 269 einspielen.\n");
    exit(1);
}

$kinder = $db->query("
    SELECT k.id, k.artikelnummer, k.name, COALESCE(h.name, '') AS hersteller
    FROM artikel k LEFT JOIN hersteller h ON h.id = k.hersteller_id
    WHERE k.vaterartikel_id IS NOT NULL
    ORDER BY k.artikelnummer")->fetchAll(PDO::FETCH_ASSOC);

echo ($ausfuehren ? 'AUSFÜHREN' : 'PROBELAUF (ändert nichts)') . ($neu ? ', auch vorhandene neu' : '') . "\n";
$stat = ['gesetzt' => 0, 'schon_da' => 0, 'keine_farbe' => 0, 'nicht_erkannt' => 0];
$familien = [];
$nicht = [];

if ($ausfuehren) $db->beginTransaction();
try {
    foreach ($kinder as $k) {
        $id = (int) $k['id'];
        if (!$neu && $ff->hat($id)) { $stat['schon_da']++; continue; }
        $name = $ff->farbname($id);
        if ($name === '') { $stat['keine_farbe']++; continue; }
        $symbole = $ausfuehren ? $ff->setze($id, $name, $neu) : Farbfamilie::erkenne($name);
        if (!$symbole) {
            $stat['nicht_erkannt']++;
            $nicht[] = [$k['artikelnummer'], $k['name'], $name, $k['hersteller']];
            continue;
        }
        $stat['gesetzt']++;
        foreach ($symbole as $s) $familien[$s] = ($familien[$s] ?? 0) + 1;
    }
    if ($ausfuehren) $db->commit();
} catch (Throwable $e) {
    if ($ausfuehren) $db->rollBack();
    fwrite(STDERR, "Fehler, nichts geändert: " . $e->getMessage() . "\n");
    exit(1);
}

arsort($familien);
echo "Farben gesamt: " . count($kinder) . "\n";
echo "  Farbfamilie " . ($ausfuehren ? 'gesetzt' : 'würde gesetzt') . ": {$stat['gesetzt']}\n";
echo "  schon vorhanden (bleibt): {$stat['schon_da']}\n";
echo "  keine Farbe (andere Varianten, z. B. Nadelstärke): {$stat['keine_farbe']}\n";
echo "  Farbname nicht erkannt: {$stat['nicht_erkannt']}\n";
echo "Verteilung: " . implode(', ', array_map(fn($s, $n) => str_replace('ff_', '', $s) . " $n", array_keys($familien), $familien)) . "\n";

$datei = __DIR__ . '/../storage/farbfamilien_nicht_erkannt.csv';
$f = fopen($datei, 'w');
fputs($f, "\xEF\xBB\xBF");
fputcsv($f, ['Artikelnummer', 'Name', 'Farbname', 'Hersteller'], ';');
foreach ($nicht as $z) fputcsv($f, $z, ';');
fclose($f);
echo "Nicht erkannt -> " . realpath($datei) . "\n";

if ($ausfuehren) {
    $jarvis = $db->query("SELECT id FROM benutzer WHERE username = 'system' LIMIT 1")->fetchColumn();
    Logger::log('merkmal.farbfamilien_gesetzt', 'merkmale', (int) $ff->merkmalId(), $stat, $jarvis ? (int) $jarvis : null);
} else {
    echo "Probelauf – nichts geändert. Zum Ausführen --ausfuehren anhängen.\n";
}
