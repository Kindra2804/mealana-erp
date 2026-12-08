<?php
/**
 * Workshops Schritt 4: JTL-Workshops auf den Artikeltyp „Workshop“ umstellen (Jacky 2026-12-08).
 *
 *   php scripts/workshops_aus_jtl.php              → Probelauf (zeigt nur, was passieren würde)
 *   php scripts/workshops_aus_jtl.php --ausfuehren → umstellen (vorher DB-Sicherung!)
 *
 * Erfasst werden aktive Väter/Einzelartikel mit Nummer „WS-…“ (JTL) oder „Kürzel-WS-…“ (neues Schema, z. B. MEA-WS-HT;
 * nur großes WS direkt nach dem ersten Teil – Indra-Schilder wie ID-W05-15-ws-HO-Pa bleiben draußen),
 * die noch nicht Typ Workshop sind.
 * Aus JTL kamen sie als Vater + Kind je Termin; alle Termine liegen in der Vergangenheit. Darum:
 *  - Termine (Kinder mit Datum im Achsenwert): Vater wird Workshop, seine alte Achse (Datum/Termin)
 *    fällt weg, die alten Termin-Kinder werden deaktiviert (bleiben für die Auftragshistorie).
 *    Babsi trägt neue Termine im Reiter „🎓 Termine“ ein. Größter JTL-Bestand eines Termins wird
 *    als „max. Plätze“ vorgeschlagen (JTL hat die Plätze als Lagerbestand geführt).
 *  - Einzelartikel (ohne Kinder, Datum im Namen): wird Workshop, Datum fliegt aus dem Namen.
 *  - Projekte (Kinder ohne Datum, z. B. Upcycling-Nähevent mit Einkaufsbeutel/Projekttasche …):
 *    jedes Kind wird ein eigener Workshop (neue Nummer <Vater>-01 …, alte Nummer als JTL-Nummer
 *    gespeichert, Bild vom Event übernommen, wenn es keins hat); das Event selbst wird deaktiviert.
 *  - Lagerbestand auf den umgestellten Artikeln wird per Korrektur auf 0 gesetzt (Workshops haben
 *    keinen Lagerstand – die freien Plätze rechnet das Modul).
 * Erneut aufrufen ist ungefährlich: Umgestellte sind danach Typ Workshop bzw. inaktiv.
 */
define('CRON_RUN', true);
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/core/Database.php';
require_once __DIR__ . '/../src/core/Logger.php';
require_once __DIR__ . '/../src/modules/workshops/WorkshopService.php';
require_once __DIR__ . '/../src/modules/lager/LagerService.php';

$ausfuehren = in_array('--ausfuehren', $argv, true);
$db = Database::getInstance();
$jarvis = (int) $db->query("SELECT id FROM benutzer WHERE username = 'system'")->fetchColumn();
$_SESSION['benutzer']['id'] = $jarvis;   // Logger/Services ohne Sitzung

$typId = (int) $db->query("SELECT id FROM artikel_typen WHERE ist_workshop = 1 ORDER BY id LIMIT 1")->fetchColumn();
if (!$typId) exit("Artikeltyp „Workshop“ fehlt (Migration 276).\n");

const DATUM = '/\d{1,2}\.\d{1,2}\.(\d{2,4})?/';

/** Datum (+ Uhrzeit) aus dem Namen entfernen: „Musterweben 24.10.2025 / 14Uhr“ → „Musterweben“ */
function ohneDatum(string $name): string
{
    $n = preg_replace('/\s*\d{1,2}\.\d{1,2}\.(\d{2,4})?(\s*[\/,-]?\s*\d{1,2}(:\d{2})?\s*(Uhr)?(\s*-\s*\d{1,2}(:\d{2})?)?)?/u', '', $name);
    return trim(preg_replace('/\s{2,}/', ' ', $n), " \t-/,");
}

$kandidaten = $db->query("
    SELECT a.id, a.artikelnummer, a.name
    FROM artikel a JOIN artikel_typen at ON at.id = a.artikeltyp_id
    WHERE a.vaterartikel_id IS NULL AND a.aktiv = 1 AND CAST(a.artikelnummer AS BINARY) REGEXP '^([A-Z0-9]+-)?WS-' AND at.ist_workshop = 0   -- groß geschrieben, am Anfang: nicht „ID-W05-15-ws-…“ (ws = weiß)
    ORDER BY a.artikelnummer
")->fetchAll();

$kinderSt = $db->prepare("
    SELECT k.id, k.artikelnummer, k.name, k.aktiv,
           (SELECT GROUP_CONCAT(w.wert SEPARATOR ' / ') FROM varianten_kombination_werte kw
              JOIN varianten_achse_werte w ON w.id = kw.wert_id WHERE kw.kombination_id = k.id) AS wert
    FROM artikel k WHERE k.vaterartikel_id = ? ORDER BY k.artikelnummer
");
$bestandSt = $db->prepare("SELECT lager_id, charge, bestand FROM lagerbestand WHERE artikel_id = ? AND bestand <> 0");
$lager = new LagerService();
$ws    = new WorkshopService();

/** Bestand auf 0 (Probelauf: nur zählen) */
$bestandNull = function (int $artikelId) use ($bestandSt, $lager, $ausfuehren, $jarvis): array {
    $bestandSt->execute([$artikelId]);
    $zeilen = $bestandSt->fetchAll();
    $max = 0.0;
    foreach ($zeilen as $z) {
        $max = max($max, (float) $z['bestand']);
        if ($ausfuehren) {
            $r = $lager->bestandKorrigieren($artikelId, (int) $z['lager_id'], $z['charge'], 0, 'sonstiges',
                'Workshop-Umstellung: Plätze aus JTL sind kein Lagerbestand', $jarvis);
            if (!$r['erfolg']) throw new RuntimeException("Bestand Artikel $artikelId: " . $r['fehler']);
        }
    }
    return [count($zeilen), $max];
};

echo ($ausfuehren ? "AUSFÜHREN" : "PROBELAUF (nichts wird geändert – mit --ausfuehren umstellen)") . "\n";
echo count($kandidaten) . " Artikel gefunden\n\n";
$zaehler = ['termine' => 0, 'einzel' => 0, 'projekte' => 0, 'fehler' => 0];

foreach ($kandidaten as $v) {
    $vid = (int) $v['id'];
    $kinderSt->execute([$vid]);
    $kinder = $kinderSt->fetchAll();
    $mitDatum = array_filter($kinder, fn($k) => preg_match(DATUM, (string) ($k['wert'] !== null && $k['wert'] !== '' ? $k['wert'] : $k['name'])));
    $art = !$kinder ? 'einzel' : ($mitDatum ? 'termine' : 'projekte');
    $neuName = ohneDatum($v['name']);

    try {
        if ($art === 'termine') {
            $aktiveKinder = count(array_filter($kinder, fn($k) => $k['aktiv']));
            echo "🎓 {$v['artikelnummer']} „{$v['name']}“" . ($neuName !== $v['name'] ? " → „{$neuName}“" : '') . "\n";
            echo "   Workshop; " . count($kinder) . " alte Termin(e), davon $aktiveKinder aktiv → deaktivieren\n";
            $maxPlaetze = 0;
            $bestandZeilen = 0;
            foreach ($kinder as $k) {
                [$n, $m] = $bestandNull((int) $k['id']);
                $bestandZeilen += $n;
                $maxPlaetze = max($maxPlaetze, (int) $m);
            }
            if ($bestandZeilen) echo "   Lagerbestand ($bestandZeilen Zeile(n)) → 0" . ($maxPlaetze ? ", max. Plätze-Vorschlag $maxPlaetze" : '') . "\n";
            if ($ausfuehren) {
                $db->beginTransaction();
                $db->prepare("UPDATE artikel SET artikeltyp_id = ?, name = ? WHERE id = ?")->execute([$typId, $neuName, $vid]);
                $db->prepare("DELETE FROM artikel_achsen WHERE artikel_id = ?")->execute([$vid]);
                $db->prepare("UPDATE artikel SET aktiv = 0 WHERE vaterartikel_id = ?")->execute([$vid]);
                if ($maxPlaetze > 0 && !$ws->repo()->findVorgaben($vid)) {
                    $ws->repo()->speichereVorgaben($vid, array_diff_key(['plaetze_max' => $maxPlaetze] + $ws->vorgaben($vid), ['artikel_id' => 1]) + ['artikel_id' => $vid]);
                }
                $db->commit();
            }
        } elseif ($art === 'einzel') {
            echo "🎓 {$v['artikelnummer']} „{$v['name']}“" . ($neuName !== $v['name'] ? " → „{$neuName}“" : '') . "\n   Workshop (Einzelartikel)\n";
            [$n] = $bestandNull($vid);
            if ($n) echo "   Lagerbestand ($n Zeile(n)) → 0\n";
            if ($ausfuehren) {
                $db->prepare("UPDATE artikel SET artikeltyp_id = ?, name = ? WHERE id = ?")->execute([$typId, $neuName, $vid]);
            }
        } else {
            echo "📦 {$v['artikelnummer']} „{$v['name']}“ → " . count($kinder) . " eigene Workshops, Event deaktivieren\n";
            $bildSt = $db->prepare("SELECT dateiname, alt_text FROM artikel_bilder WHERE artikel_id = ? ORDER BY position LIMIT 1");
            $bildSt->execute([$vid]);
            $eventBild = $bildSt->fetch();
            $nr = 0;
            foreach ($kinder as $k) {
                do {
                    $nr++;
                    $neueNr = $v['artikelnummer'] . '-' . str_pad((string) $nr, 2, '0', STR_PAD_LEFT);
                    $st = $db->prepare("SELECT COUNT(*) FROM artikel WHERE artikelnummer = ? AND id <> ?");
                    $st->execute([$neueNr, $k['id']]);
                } while ((int) $st->fetchColumn() > 0);
                $kName = $neuName . ' – ' . trim((string) $k['wert']);
                echo "   {$k['artikelnummer']} → $neueNr „{$kName}“\n";
                [$n] = $bestandNull((int) $k['id']);
                if ($n) echo "     Lagerbestand ($n Zeile(n)) → 0\n";
                if (!$ausfuehren) continue;
                $db->beginTransaction();
                $db->prepare("UPDATE artikel SET vaterartikel_id = NULL, ist_vater = 0, artikeltyp_id = ?, artikelnummer = ?, name = ?, aktiv = 1 WHERE id = ?")
                   ->execute([$typId, $neueNr, $kName, $k['id']]);
                $db->prepare("DELETE FROM varianten_kombination_werte WHERE kombination_id = ?")->execute([$k['id']]);
                $hat = $db->prepare("SELECT COUNT(*) FROM artikel_externe_referenzen WHERE artikel_id = ? AND datenquelle = 'jtl_nr'");
                $hat->execute([$k['id']]);
                if (!$hat->fetchColumn()) {
                    $db->prepare("INSERT INTO artikel_externe_referenzen (artikel_id, datenquelle, externe_id) VALUES (?, 'jtl_nr', ?)")
                       ->execute([$k['id'], $k['artikelnummer']]);
                }
                // Bild vom Event, wenn das Projekt keins hat
                $hb = $db->prepare("SELECT COUNT(*) FROM artikel_bilder WHERE artikel_id = ?");
                $hb->execute([$k['id']]);
                if ($eventBild && !$hb->fetchColumn()) {
                    $quelle = __DIR__ . "/../public/uploads/artikel/$vid/" . $eventBild['dateiname'];
                    $ziel   = __DIR__ . "/../public/uploads/artikel/{$k['id']}";
                    if (is_file($quelle)) {
                        if (!is_dir($ziel)) mkdir($ziel, 0775, true);
                        copy($quelle, "$ziel/" . $eventBild['dateiname']);
                        $db->prepare("INSERT INTO artikel_bilder (artikel_id, dateiname, alt_text, position) VALUES (?, ?, ?, 0)")
                           ->execute([$k['id'], $eventBild['dateiname'], $eventBild['alt_text']]);
                    }
                }
                $db->commit();
                Logger::log('workshop.jtl_umstellung', 'artikel', (int) $k['id'], ['art' => 'projekt', 'alt' => $k['artikelnummer'], 'neu' => $neueNr, 'event' => $vid], $jarvis);
            }
            if ($ausfuehren) {
                $db->prepare("UPDATE artikel SET aktiv = 0 WHERE id = ?")->execute([$vid]);
            }
        }
        if ($ausfuehren) {
            WorkshopService::shopWorkshopMarkieren($vid);
            Logger::log('workshop.jtl_umstellung', 'artikel', $vid, ['art' => $art, 'name_alt' => $v['name'], 'name_neu' => $neuName], $jarvis);
        }
        $zaehler[$art]++;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        $zaehler['fehler']++;
        echo "   ✗ FEHLER: " . $e->getMessage() . "\n";
    }
}

echo "\nWorkshops mit alten Terminen: {$zaehler['termine']} · Einzelartikel: {$zaehler['einzel']} · Events mit Projekten: {$zaehler['projekte']} · Fehler: {$zaehler['fehler']}\n";
if (!$ausfuehren) echo "Probelauf – nichts geändert.\n";
