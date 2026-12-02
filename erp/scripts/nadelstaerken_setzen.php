<?php
/**
 * Filter „Nadelstärke (Garn)“ + „Nadelstärke (Nadel)“ (Migration 271) für den Bestand setzen.
 *   Garn:  alle Artikel mit dem Merkmal „Nadelstärke“ (Väter, Farben, Einzelartikel)
 *   Nadel: alle Nadel-Väter (aus den Stärken ihrer Varianten) und Einzelnadeln (aus dem Namen)
 *
 * Aufruf (ohne --ausfuehren = Probelauf: rechnet alles, rollt am Ende zurück):
 *   php scripts/nadelstaerken_setzen.php
 *   php scripts/nadelstaerken_setzen.php --ausfuehren
 * Nadeln ohne erkennbare Stärke: storage/nadelstaerken_ohne.csv (Sets, Zubehör … – meist richtig so).
 * Danach überträgt der Shop-Abgleich die betroffenen Produkte von selbst (Merkmal-Prüfwert ändert sich).
 */
set_time_limit(0);
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/core/Database.php';
require_once __DIR__ . '/../src/core/Logger.php';
require_once __DIR__ . '/../src/modules/merkmale/NadelstaerkeService.php';

foreach (array_slice($argv, 1) as $arg) {
    if ($arg !== '--ausfuehren') { fwrite(STDERR, "Unbekannter Schalter: $arg (erlaubt: --ausfuehren)\n"); exit(1); }
}
$ausfuehren = in_array('--ausfuehren', $argv, true);
$db = Database::getInstance();
$ns = new NadelstaerkeService();
if (!$ns->aktiv()) { fwrite(STDERR, "Merkmale fehlen – zuerst Migration 271 einspielen.\n"); exit(1); }

echo ($ausfuehren ? 'AUSFÜHREN' : 'PROBELAUF (ändert nichts)') . "\n";
$garn = $db->query("SELECT DISTINCT am.artikel_id FROM artikel_merkmale am JOIN merkmale m ON m.id = am.merkmal_id AND m.slug = 'nadelstaerke'")
           ->fetchAll(PDO::FETCH_COLUMN);
$nadeln = $db->query("SELECT a.id, a.artikelnummer, a.name, a.ist_vater FROM artikel a JOIN artikel_typen t ON t.id = a.artikeltyp_id AND t.code = 'NADEL'
                      WHERE a.vaterartikel_id IS NULL ORDER BY a.artikelnummer")->fetchAll(PDO::FETCH_ASSOC);

$db->beginTransaction();
try {
    $gStat = ['mit' => 0, 'ohne' => 0]; $gWerte = [];
    foreach ($garn as $id) {
        $mm = $ns->setzeGarn((int) $id);
        $gStat[$mm ? 'mit' : 'ohne']++;
        foreach ($mm as $x) $gWerte[(string) $x] = ($gWerte[(string) $x] ?? 0) + 1;
    }
    $nStat = ['vater' => 0, 'einzel' => 0, 'ohne' => 0]; $nWerte = []; $ohne = [];
    foreach ($nadeln as $n) {
        $mm = $ns->setzeNadel((int) $n['id']);
        if (!$mm) { $nStat['ohne']++; $ohne[] = [$n['artikelnummer'], $n['name'], $n['ist_vater'] ? 'Vater' : 'Einzel']; continue; }
        $nStat[$n['ist_vater'] ? 'vater' : 'einzel']++;
        foreach ($mm as $x) $nWerte[(string) $x] = ($nWerte[(string) $x] ?? 0) + 1;
    }
    $ausfuehren ? $db->commit() : $db->rollBack();
} catch (Throwable $e) {
    $db->rollBack();
    fwrite(STDERR, "Fehler, nichts geändert: " . $e->getMessage() . "\n");
    exit(1);
}

ksort($gWerte, SORT_NUMERIC); ksort($nWerte, SORT_NUMERIC);
$zeige = fn($w) => implode(', ', array_map(fn($k, $v) => Nadelstaerke::text((float) $k) . " ($v)", array_keys($w), $w));
echo "Garn: {$gStat['mit']} Artikel mit Filterwert, {$gStat['ohne']} ohne lesbare Nadelstärke\n  " . $zeige($gWerte) . "\n";
echo "Nadeln: {$nStat['vater']} Väter + {$nStat['einzel']} Einzelnadeln mit Filterwert, {$nStat['ohne']} ohne erkennbare Stärke\n  " . $zeige($nWerte) . "\n";

$datei = __DIR__ . '/../storage/nadelstaerken_ohne.csv';
$f = fopen($datei, 'w'); fputs($f, "\xEF\xBB\xBF");
fputcsv($f, ['Artikelnummer', 'Name', 'Art'], ';');
foreach ($ohne as $z) fputcsv($f, $z, ';');
fclose($f);
echo "Nadeln ohne Stärke -> " . realpath($datei) . "\n";

if ($ausfuehren) {
    $jarvis = $db->query("SELECT id FROM benutzer WHERE username = 'system' LIMIT 1")->fetchColumn();
    Logger::log('merkmal.nadelstaerken_gesetzt', 'merkmale', 0, ['garn' => $gStat, 'nadel' => $nStat], $jarvis ? (int) $jarvis : null);
} else {
    echo "Probelauf – nichts geändert. Zum Ausführen --ausfuehren anhängen.\n";
}
