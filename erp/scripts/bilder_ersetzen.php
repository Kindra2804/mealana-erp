<?php
/**
 * Ersetzt vorhandene Artikelbilder durch reparierte Fassungen (2026-12-08, schwarze JTL-Hintergründe).
 *
 * Hintergrund: Der JTL-Bildexport hat transparente Hintergründe schwarz gemacht. Die reparierten Bilder
 * (Hintergrund weiß) liegen in einem Ordner mit denselben Dateinamen wie im JTL-Export (z.B. CI-430927-0020-1.jpg).
 * Der JTL-Bilder-Import überspringt Artikel, die schon Bilder haben – darum dieses Skript.
 *
 * Zuordnung je Datei:
 *   1. JTL-CSV (Bildexport) → Artikelnummer + kArtikel der Datei
 *   2. ERP-Artikel über die JTL-Nummer (artikel_externe_referenzen 'jtl_nr'), sonst kArtikel ('jtl'), sonst Artikelnummer
 *   3. Unter den Bildern des Artikels das, das dem ORIGINAL (schwarz) am ähnlichsten ist (Bildvergleich 16×16 Grau),
 *      weil der Import die Bilder unter Zufallsnamen speichert. Nur eindeutige Treffer werden ersetzt.
 * Ersetzen: alte Datei nach storage/sicherungen/bilder_<Zeitpunkt>/ kopieren, neue Fassung über BildVerarbeitung
 * (wie beim Upload) unter demselben Namen speichern, Bild für alle Shops neu markieren (sync_status = pending →
 * der normale Abgleich lädt es neu hoch).
 *
 * Aufruf:
 *   Probelauf:  php scripts/bilder_ersetzen.php --repariert=<Ordner> --original=<Ordner mit JTL-Bildern> --csv=<JTL-Bildexport.csv>
 *   Ausführen:  … --ausfuehren
 */

set_time_limit(0);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/core/Database.php';
require_once __DIR__ . '/../src/core/Logger.php';
require_once __DIR__ . '/../src/modules/import/JtlCsvReader.php';
require_once __DIR__ . '/../src/modules/artikel/BildVerarbeitung.php';

$opt = getopt('', ['repariert:', 'original:', 'csv:', 'ausfuehren']);
$ausfuehren = isset($opt['ausfuehren']);
foreach (['repariert', 'original', 'csv'] as $pflicht) {
    if (empty($opt[$pflicht])) {
        fwrite(STDERR, "Bitte --repariert=<Ordner> --original=<Ordner> --csv=<Datei> angeben (dazu --ausfuehren zum Ändern).\n");
        exit(1);
    }
}
$ordnerNeu = rtrim($opt['repariert'], '\\/');
$ordnerAlt = rtrim($opt['original'], '\\/');

const AEHNLICH_MAX = 22.0;   // mittlere Grauwert-Abweichung (0–255), bis zu der ein ERP-Bild als „dasselbe Bild“ gilt
const ABSTAND_MIN  = 6.0;    // das zweitbeste Bild muss mindestens so viel schlechter sein (sonst nicht eindeutig)
const EXAKT        = 2.0;    // bis hierher praktisch dasselbe Bild: gilt immer; mehrere so exakte = Doppel, alle ersetzen

$db = Database::getInstance();
$jarvisId = (int)$db->query("SELECT id FROM benutzer WHERE username = 'system'")->fetchColumn();
$uploads = __DIR__ . '/../public/uploads/artikel/';

// 1. CSV: Dateiname → [Artikelnummer, kArtikel]
$jeDatei = [];
foreach (JtlCsvReader::lese($opt['csv']) as $row) {
    for ($i = 1; $i <= 20; $i++) {
        $d = trim($row["Bild $i"] ?? '');
        if ($d !== '') $jeDatei[mb_strtolower($d)] = [trim($row['Artikelnummer'] ?? ''), trim($row['Interner Schlüssel'] ?? '')];
    }
}

$sucheRef = $db->prepare("SELECT artikel_id FROM artikel_externe_referenzen WHERE datenquelle = ? AND externe_id = ? AND artikel_id IS NOT NULL LIMIT 1");
$sucheNr  = $db->prepare("SELECT id FROM artikel WHERE artikelnummer = ? LIMIT 1");
$bilder   = $db->prepare("SELECT id, dateiname FROM artikel_bilder WHERE artikel_id = ? ORDER BY position, id");
$markiere = $db->prepare("UPDATE artikel_bilder_shops SET sync_status = 'pending' WHERE bild_id = ?");
$umbenennen = $db->prepare("UPDATE artikel_bilder SET dateiname = ? WHERE id = ?");

/** 16×16-Graustufen-Fingerabdruck eines Bildes (GD), null wenn nicht lesbar. */
function fingerabdruck(string $pfad): ?array
{
    $roh = @file_get_contents($pfad);
    $bild = $roh !== false ? @imagecreatefromstring($roh) : false;
    if (!$bild) return null;
    $klein = imagecreatetruecolor(16, 16);
    imagecopyresampled($klein, $bild, 0, 0, 0, 0, 16, 16, imagesx($bild), imagesy($bild));
    $werte = [];
    for ($y = 0; $y < 16; $y++) for ($x = 0; $x < 16; $x++) {
        $c = imagecolorat($klein, $x, $y);
        $werte[] = (($c >> 16 & 255) * 299 + ($c >> 8 & 255) * 587 + ($c & 255) * 114) / 1000;
    }
    imagedestroy($bild); imagedestroy($klein);
    return $werte;
}
function abstand(array $a, array $b): float
{
    $s = 0; foreach ($a as $i => $v) $s += abs($v - $b[$i]); return $s / count($a);
}

$sicherung = __DIR__ . '/../storage/sicherungen/bilder_' . date('Y-m-d_His') . '/';
$zaehler = ['ersetzt' => 0, 'nicht_in_csv' => 0, 'kein_artikel' => 0, 'keine_bilder' => 0, 'kein_treffer' => 0, 'unklar' => 0, 'fehler' => 0];
$offen = [];

$dateien = array_values(array_filter(scandir($ordnerNeu), fn($f) => is_file("$ordnerNeu/$f") && $f[0] !== '_' && preg_match('/\.(jpe?g|png)$/i', $f)));
foreach ($dateien as $datei) {
    $ref = $jeDatei[mb_strtolower($datei)] ?? null;
    if (!$ref) { $zaehler['nicht_in_csv']++; $offen[] = "$datei: nicht in der CSV"; continue; }
    [$nr, $kArtikel] = $ref;

    $artikelId = null;
    foreach ([['jtl_nr', $nr], ['jtl', $kArtikel]] as [$quelle, $wert]) {
        if ($wert === '') continue;
        $sucheRef->execute([$quelle, $wert]);
        if ($id = $sucheRef->fetchColumn()) { $artikelId = (int)$id; break; }
    }
    if (!$artikelId && $nr !== '') { $sucheNr->execute([$nr]); $artikelId = ((int)$sucheNr->fetchColumn()) ?: null; }
    if (!$artikelId) { $zaehler['kein_artikel']++; $offen[] = "$datei: kein Artikel zu $nr"; continue; }

    $bilder->execute([$artikelId]);
    $kandidaten = $bilder->fetchAll();
    if (!$kandidaten) { $zaehler['keine_bilder']++; $offen[] = "$datei: Artikel $artikelId hat keine Bilder"; continue; }

    $vorlage = fingerabdruck("$ordnerAlt/$datei");
    if (!$vorlage) { $zaehler['fehler']++; $offen[] = "$datei: Original nicht lesbar"; continue; }
    $werte = [];
    foreach ($kandidaten as $k) {
        $fa = fingerabdruck($uploads . $artikelId . '/' . $k['dateiname']);
        if ($fa) $werte[] = [abstand($vorlage, $fa), $k];
    }
    usort($werte, fn($a, $b) => $a[0] <=> $b[0]);
    if (!$werte || $werte[0][0] > AEHNLICH_MAX) {
        $zaehler['kein_treffer']++;
        $offen[] = sprintf('%s: kein passendes Bild bei Artikel %d (bestes %.1f) – evtl. schon ersetzt', $datei, $artikelId, $werte[0][0] ?? -1);
        continue;
    }
    if ($werte[0][0] > EXAKT && isset($werte[1]) && $werte[1][0] - $werte[0][0] < ABSTAND_MIN) {
        $zaehler['unklar']++;
        $offen[] = sprintf('%s: nicht eindeutig bei Artikel %d (%.1f / %.1f)', $datei, $artikelId, $werte[0][0], $werte[1][0]);
        continue;
    }
    // Ziel: der beste Treffer, bei exaktem Treffer auch gleiche Doppel desselben Artikels
    $ziele = [$werte[0][1]];
    if ($werte[0][0] <= EXAKT) $ziele = array_column(array_filter($werte, fn($w) => $w[0] <= EXAKT), 1);

    if (!$ausfuehren) { $zaehler['ersetzt']++; continue; }

    foreach ($ziele as $bild) try {
        $ordner = $uploads . $artikelId . '/';
        $alt = $ordner . $bild['dateiname'];
        @mkdir($sicherung . $artikelId, 0755, true);
        copy($alt, $sicherung . $artikelId . '/' . $bild['dateiname']);

        $mime = preg_match('/\.png$/i', $datei) ? 'image/png' : 'image/jpeg';
        $tmp = $ordner . 'ersetzen_' . bin2hex(random_bytes(4)) . '.jpg';
        $neuName = BildVerarbeitung::verkleinereUndSpeichere("$ordnerNeu/$datei", $mime, $tmp);
        if ($neuName === false) throw new RuntimeException('Verarbeitung fehlgeschlagen');

        // Gleiche Endung → unter altem Namen ablegen; sonst neuen Namen behalten und in der DB eintragen
        $zielName = pathinfo($neuName, PATHINFO_EXTENSION) === pathinfo($bild['dateiname'], PATHINFO_EXTENSION)
            ? $bild['dateiname'] : preg_replace('/^ersetzen_/', 'bild_' . time() . '_', $neuName);
        @unlink($alt);
        rename($ordner . $neuName, $ordner . $zielName);
        if ($zielName !== $bild['dateiname']) $umbenennen->execute([$zielName, $bild['id']]);

        $markiere->execute([$bild['id']]);
        Logger::log('artikel.bild_ersetzt', 'artikel_bilder', (int)$bild['id'], ['artikel_id' => $artikelId, 'quelle' => $datei, 'grund' => 'schwarzer JTL-Hintergrund'], $jarvisId);
    } catch (Throwable $e) {
        $zaehler['fehler']++; $offen[] = "$datei: " . $e->getMessage();
    }
    $zaehler['ersetzt']++;
}

echo ($ausfuehren ? "AUSGEFÜHRT" : "PROBELAUF (nichts geändert)") . " – " . count($dateien) . " Dateien\n";
foreach ($zaehler as $k => $v) printf("  %-14s %d\n", $k, $v);
if ($ausfuehren && $zaehler['ersetzt']) echo "Sicherung der alten Dateien: " . realpath($sicherung) . "\n";
if ($offen) echo "\nNicht ersetzt:\n  " . implode("\n  ", $offen) . "\n";
