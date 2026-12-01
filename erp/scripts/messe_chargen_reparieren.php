<?php
/**
 * Messe-Chargen reparieren (Fehler bis 1.0.31, behoben in 1.0.32)
 *
 * Problem: Artikel MIT Chargen, aber OHNE Chargenpflicht gingen in „Messe vorbereiten“ ohne Charge zur Messe.
 * Der Warenausgang nahm still die größte Charge im Laden, im Messe-Lager kam die Ware ohne Charge an, und die
 * Rückkehr buchte sie ohne Charge zurück. Ergebnis im Laden: Charge X fehlt, dafür Bestand „ohne Charge“.
 *
 * Dieses Skript schiebt den zurückgekommenen Bestand ohne Charge wieder in die Charge (über
 * LagerService::chargeNachtragen → mit Lagerbewegung „Charge nachgetragen“).
 * Ziel-Charge: hat der Artikel im Quell-Lager nur EINE Charge → die; sonst die Charge mit dem größten Fehlbestand
 * gegenüber dem letzten JTL-Abgleich (Basis). Nicht eindeutig → wird nur angezeigt (Lager → Charge nachtragen).
 *
 *   php scripts/messe_chargen_reparieren.php                       → betroffene Messen auflisten
 *   php scripts/messe_chargen_reparieren.php --sync=24             → Plan für Messe Nr. 24 (ändert nichts)
 *   php scripts/messe_chargen_reparieren.php --sync=24 --ausfuehren
 *
 * Danach: einen offenen ERP→JTL-Export, der VOR der Reparatur erstellt wurde, „Verwerfen“ und neu erstellen.
 */
define('CRON_RUN', true);
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/core/Database.php';
require_once __DIR__ . '/../src/core/Logger.php';
require_once __DIR__ . '/../src/modules/lager/LagerService.php';

$opt = getopt('', ['sync:', 'ausfuehren']);
$db  = Database::getInstance();
$systemId = (int)$db->query("SELECT id FROM benutzer WHERE username = 'system'")->fetchColumn();
$_SESSION = ['benutzer' => ['id' => $systemId]];   // Logger ohne Browser-Sitzung

// Quell-Lager einer Umbuchungszeile = Lager der Ausgangsbewegung „Messe Nr. N: zur Messe“
$quellLager = $db->prepare("
    SELECT lager_id FROM lager_bewegungen
    WHERE artikel_id = ? AND referenz = ? AND bewegungstyp = 'ausgang' ORDER BY id LIMIT 1
");

if (!isset($opt['sync'])) {
    $rows = $db->query("
        SELECT s.id, s.variante, s.rueckkehr_am, l.name AS messe_lager, COUNT(*) AS zeilen
        FROM kassen_messe_sync s
        JOIN kassen_messe_umbuchungen u ON u.sync_id = s.id AND u.charge IS NULL
        JOIN lager l ON l.id = s.lager_id
        WHERE EXISTS (SELECT 1 FROM lagerbestand lb WHERE lb.artikel_id = u.artikel_id AND lb.charge IS NOT NULL)
        GROUP BY s.id, s.variante, s.rueckkehr_am, l.name
        ORDER BY s.id
    ")->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) { echo "Keine betroffenen Messen gefunden.\n"; exit(0); }
    echo "Messen mit Artikeln ohne Charge (obwohl der Artikel Chargen hat):\n";
    foreach ($rows as $r) {
        printf("  Messe Nr. %d  %-12s  %-20s  %s  %d Zeile(n)\n", $r['id'], $r['variante'], $r['messe_lager'],
            $r['rueckkehr_am'] ? 'zurück am ' . substr($r['rueckkehr_am'], 0, 10) : 'NOCH AUF DER MESSE', $r['zeilen']);
    }
    echo "\nPlan ansehen: php scripts/messe_chargen_reparieren.php --sync=<Nr>\n";
    exit(0);
}

$syncId = (int)$opt['sync'];
$sync = $db->query("SELECT * FROM kassen_messe_sync WHERE id = $syncId")->fetch(PDO::FETCH_ASSOC);
if (!$sync) { echo "Messe Nr. $syncId nicht gefunden.\n"; exit(1); }
if (!$sync['rueckkehr_am']) { echo "Messe Nr. $syncId ist noch nicht zurück – erst nach der Rückkehr reparieren.\n"; exit(1); }

// Letzte JTL-Basis (für Artikel mit mehreren Chargen)
$basisLauf = (int)$db->query("SELECT MAX(id) FROM jtl_abgleich_laeufe WHERE status = 'abgeschlossen'")->fetchColumn();
$basis = $db->prepare("SELECT charge, bestand FROM jtl_abgleich_bestand WHERE lauf_id = ? AND art = 'basis' AND artikel_id = ? AND lager_id = ? AND charge <> ''");

$zeilen = $db->query("
    SELECT u.artikel_id, u.menge_raus, u.menge_rueck, a.artikelnummer, a.name
    FROM kassen_messe_umbuchungen u JOIN artikel a ON a.id = u.artikel_id
    WHERE u.sync_id = $syncId AND u.charge IS NULL ORDER BY a.artikelnummer
")->fetchAll(PDO::FETCH_ASSOC);

$lagerSvc = new LagerService();
$plan = 0; $erledigt = 0; $manuell = [];
foreach ($zeilen as $z) {
    $artId = (int)$z['artikel_id'];
    $quellLager->execute([$artId, 'Messe Nr. ' . $syncId . ': zur Messe']);
    $lagerId = (int)$quellLager->fetchColumn();
    if (!$lagerId) { $manuell[] = "{$z['artikelnummer']}: Quell-Lager nicht gefunden"; continue; }

    $ohne = $db->query("SELECT id, bestand FROM lagerbestand WHERE artikel_id = $artId AND lager_id = $lagerId AND charge IS NULL AND bestand > 0")->fetch(PDO::FETCH_ASSOC);
    $menge = $ohne ? min((float)$ohne['bestand'], (float)$z['menge_rueck']) : 0;
    if ($menge <= 0) continue;   // nichts ohne Charge zurückgekommen bzw. schon repariert

    $chargen = $db->query("SELECT charge, bestand FROM lagerbestand WHERE artikel_id = $artId AND lager_id = $lagerId AND charge IS NOT NULL AND charge <> ''")->fetchAll(PDO::FETCH_KEY_PAIR);
    $ziel = null; $grund = '';
    if (count($chargen) === 1) {
        $ziel = array_key_first($chargen); $grund = 'einzige Charge';
    } elseif (count($chargen) > 1 && $basisLauf) {
        $basis->execute([$basisLauf, $artId, $lagerId]);
        $fehl = [];
        foreach ($basis->fetchAll(PDO::FETCH_KEY_PAIR) as $c => $b) $fehl[$c] = (float)$b - (float)($chargen[$c] ?? 0);
        arsort($fehl);
        $top = array_slice($fehl, 0, 2, true); $k = array_keys($top);
        if ($k && $top[$k[0]] >= $menge && (count($k) < 2 || $top[$k[1]] < $menge)) { $ziel = $k[0]; $grund = 'größter Fehlbestand ggü. JTL-Basis'; }
    }
    if ($ziel === null) {
        $manuell[] = sprintf("%s %s: %s Stk ohne Charge, Chargen im Lager: %s", $z['artikelnummer'], $z['name'], rtrim(rtrim(number_format($menge, 3, '.', ''), '0'), '.'), implode(', ', array_keys($chargen)) ?: '–');
        continue;
    }
    $plan++;
    printf("%-22s %-40s %5s Stk  ohne Charge → Charge %-10s (%s)\n", $z['artikelnummer'], mb_substr($z['name'], 0, 40),
        rtrim(rtrim(number_format($menge, 3, '.', ''), '0'), '.'), $ziel, $grund);
    if (isset($opt['ausfuehren'])) {
        $r = $lagerSvc->chargeNachtragen((int)$ohne['id'], (string)$ziel, $menge, $systemId);
        if ($r['erfolg'] ?? false) $erledigt++; else echo "   FEHLER: " . implode(' ', (array)($r['fehler'] ?? '?')) . "\n";
    }
}

if ($manuell) {
    echo "\nNicht eindeutig – bitte von Hand unter Lager → Charge nachtragen:\n";
    foreach ($manuell as $m) echo "  $m\n";
}
echo "\n" . (isset($opt['ausfuehren']) ? "Repariert: $erledigt von $plan." : "$plan Artikel würden repariert (Probelauf, nichts geändert). Ausführen mit --ausfuehren") . "\n";
if (isset($opt['ausfuehren']) && $erledigt) {
    Logger::log('messe.chargen_repariert', 'kassen_messe_sync', $syncId, ['artikel' => $erledigt], $systemId, 'info');
    echo "Jetzt im ERP: Lager → JTL-Abgleich → offenen Export „Verwerfen“ und einen neuen erstellen.\n";
}
