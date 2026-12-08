<?php
// Demo-Workshops für den Kalender-Test (NUR Dev!). php scripts/workshops_demo_kalender.php [--entfernen]
// Danach je Workshop: php scripts/shop_test_artikel.php --shop=bio-wolle --artikel=WS-DEMO-n [--entfernen]
// Legt Väter WS-DEMO-1..4 (Kopie der Grunddaten von WS-TEST-CL) mit Terminen + einigen Buchungen an.
define('CRON_RUN', true);
$erp = 'D:/ERP/mealana/erp';
require_once "$erp/vendor/autoload.php";
require_once "$erp/src/core/Database.php";
require_once "$erp/src/core/Logger.php";
require_once "$erp/src/modules/workshops/WorkshopService.php";
$db = Database::getInstance();
$_SESSION = ['benutzer' => ['id' => (int) $db->query("SELECT id FROM benutzer WHERE username='system'")->fetchColumn()]];
$entfernen = in_array('--entfernen', $argv, true);

$ids = $db->query("SELECT id FROM artikel WHERE artikelnummer LIKE 'WS-DEMO-%' AND vaterartikel_id IS NULL")->fetchAll(PDO::FETCH_COLUMN);
if ($entfernen || $ids) {
    if (!$entfernen) exit("WS-DEMO-* gibt es schon (" . count($ids) . ") – erst --entfernen.\n");
    foreach ($ids as $v) {
        $alle = $db->query("SELECT id FROM artikel WHERE id=$v OR vaterartikel_id=$v")->fetchAll(PDO::FETCH_COLUMN);
        $in = implode(',', $alle);
        $t = $db->query("SELECT id FROM workshop_termine WHERE vater_id=$v")->fetchAll(PDO::FETCH_COLUMN);
        if ($t) {
            $tin = implode(',', $t);
            $db->exec("DELETE FROM workshop_teilnehmer WHERE termin_id IN ($tin)");
            $db->exec("DELETE FROM workshop_warteliste WHERE termin_id IN ($tin)");
            $db->exec("DELETE FROM workshop_einheiten WHERE termin_id IN ($tin)");
            $db->exec("DELETE FROM workshop_termine WHERE id IN ($tin)");
        }
        $db->exec("DELETE FROM workshop_vorgaben WHERE artikel_id=$v");
        $db->exec("DELETE FROM varianten_kombination_werte WHERE kombination_id IN ($in)");
        $db->exec("DELETE FROM varianten_achse_werte WHERE artikel_id=$v");
        $db->exec("DELETE FROM artikel_achsen WHERE artikel_id=$v");
        foreach (['artikel_preise', 'artikel_shops', 'artikel_kategorien', 'artikel_merkmale', 'artikel_lieferanten', 'artikel_codes', 'lagerbestand'] as $tab) {
            $db->exec("DELETE FROM $tab WHERE artikel_id IN ($in)");
        }
        $db->exec("DELETE FROM artikel WHERE vaterartikel_id=$v");
        $db->exec("DELETE FROM artikel WHERE id=$v");
        echo "entfernt: Vater $v (" . count($alle) . " Artikel)\n";
    }
    exit;
}

$vorlage = $db->query("SELECT * FROM artikel WHERE id=35201")->fetch(PDO::FETCH_ASSOC);
$ws = new WorkshopService();
$heute = new DateTimeImmutable('today');
$tag = fn(string $rel) => $heute->modify($rel)->format('Y-m-d');

$demos = [
    ['nr' => 'WS-DEMO-1', 'name' => 'Socken stricken für Einsteiger', 'preis' => 59, 'plaetze' => 6, 'mitbringen' => 'Nadelspiel 2,5–3 mm',
     'text' => 'An zwei Abenden strickst du deine ersten Socken – vom Anschlag bis zur Ferse. Garn ist dabei.', 'material' => 1,
     'termine' => [[['next tuesday', '18:00', '20:30'], ['next tuesday +1 week', '18:00', '20:30']],
                   [['next tuesday +5 weeks', '18:00', '20:30'], ['next tuesday +6 weeks', '18:00', '20:30']],
                   [['next tuesday +10 weeks', '18:00', '20:30'], ['next tuesday +11 weeks', '18:00', '20:30']]],
     'buchen' => [0 => 4]],
    ['nr' => 'WS-DEMO-2', 'name' => 'Granny Squares häkeln', 'preis' => 39, 'plaetze' => 8, 'mitbringen' => 'Häkelnadel 4 mm',
     'text' => 'Klassische Granny Squares in Lieblingsfarben – und wie man sie zu einer Decke verbindet.', 'material' => 0,
     'serie' => [['next saturday', '10:00', '13:00'], 5, 14], 'buchen' => [0 => 8, 1 => 3]],
    ['nr' => 'WS-DEMO-3', 'name' => 'Spinnen mit der Handspindel', 'preis' => 45, 'plaetze' => 5, 'mitbringen' => null,
     'text' => 'Vom Kammzug zum eigenen Faden: Grundlagen des Spinnens mit der Handspindel. Spindel zum Ausleihen vor Ort.', 'material' => 1,
     'termine' => [[['next sunday +2 weeks', '14:00', '17:00']], [['next sunday +9 weeks', '14:00', '17:00']]], 'buchen' => [0 => 2]],
    ['nr' => 'WS-DEMO-4', 'name' => 'Färben mit Pflanzen', 'preis' => 79, 'plaetze' => 6, 'mitbringen' => 'Schürze, alte Kleidung',
     'text' => 'Wir färben Wolle mit Zwiebelschalen, Krapp und Indigo – jede:r nimmt drei Stränge mit nach Hause.', 'material' => 1,
     'termine' => [[['next friday +3 weeks', '15:00', '19:00'], ['next saturday +3 weeks', '09:00', '13:00']]], 'buchen' => []],
];

foreach ($demos as $d) {
    $row = $vorlage;
    unset($row['id']);
    $row['artikelnummer'] = $d['nr'];
    $row['name'] = $d['name'];
    $row['url_slug'] = null;
    foreach (['beschreibung', 'kurzbeschreibung'] as $k) if (array_key_exists($k, $row)) $row[$k] = $d['text'];
    foreach (['erstellt_am', 'aktualisiert_am'] as $k) if (array_key_exists($k, $row)) $row[$k] = date('Y-m-d H:i:s');
    $sp = array_keys($row);
    $db->prepare("INSERT INTO artikel (" . implode(',', $sp) . ") VALUES (" . implode(',', array_fill(0, count($sp), '?')) . ")")->execute(array_values($row));
    $vid = (int) $db->lastInsertId();
    $db->prepare("INSERT INTO artikel_preise (artikel_id, kundengruppen_id, brutto_vk, netto_vk) VALUES (?, 1, ?, ?)")
       ->execute([$vid, $d['preis'], round($d['preis'] / 1.2, 2)]);
    $r = $ws->speichereVorgaben($vid, ['plaetze_max' => $d['plaetze'], 'buchungsschluss_stunden' => 24, 'ort_id' => $ws->repo()->standardOrtId(),
        'beginn_zeit' => '10:00', 'dauer' => '3:00', 'vor_ort_zahlen' => 1, 'material_inklusive' => $d['material'], 'hinweis_mitbringen' => $d['mitbringen'],
        'erinnerung_tage' => 2]);
    if (!$r['erfolg']) exit("Vorgaben {$d['nr']}: {$r['fehler']}\n");
    $basis = ['plaetze_max' => $d['plaetze'], 'buchungsschluss_stunden' => 24, 'ort_id' => $ws->repo()->standardOrtId(), 'leitung_art' => 'eigen'];
    if (isset($d['serie'])) {
        [$e, $n, $abstand] = $d['serie'];
        $r = $ws->serieAnlegen($vid, $basis + ['einheiten' => [['datum' => $tag($e[0]), 'von' => $e[1], 'bis' => $e[2]]]], $n, $abstand);
        if (!$r['erfolg']) exit("Serie {$d['nr']}: {$r['fehler']}\n");
    } else {
        foreach ($d['termine'] as $teile) {
            $r = $ws->terminAnlegen($vid, $basis + ['einheiten' => array_map(fn($e) => ['datum' => $tag($e[0]), 'von' => $e[1], 'bis' => $e[2]], $teile)]);
            if (!$r['erfolg']) exit("Termin {$d['nr']}: {$r['fehler']}\n");
        }
    }
    $termine = $ws->repo()->findTermineFuerWorkshop($vid);
    foreach ($d['buchen'] as $i => $anzahl) {
        $namen = array_map(fn($k) => "Demo Teilnehmer:in " . ($k + 1), range(0, $anzahl - 1));
        $r = $ws->teilnehmerBuchen((int) $termine[$i]['id'], $namen, ['quelle' => 'manuell']);
        if (!$r['erfolg']) echo "  Buchen {$d['nr']} T$i: {$r['fehler']}\n";
    }
    echo "{$d['nr']} (id $vid): " . count($termine) . " Termine\n";
}
