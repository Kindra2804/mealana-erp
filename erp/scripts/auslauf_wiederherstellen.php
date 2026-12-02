<?php
/**
 * Holt Auslauf-Markierungen von Kind-Artikeln aus einer Sicherung zurück (Fehler bis 1.0.34, behoben 2026-12-02).
 *
 * Der Fehler: Beim Speichern eines Vaters (Stammdaten) setzte ArtikelService::update() ALLE Kinder auf die
 * Auslauf-Markierung des Vaters. War der Vater kein Auslauf, verloren einzeln markierte Farben ihre Markierung.
 *
 * Vorgehen:
 *   1. Eine tägliche Sicherung von VOR dem ersten betroffenen Speichern in eine eigene Datenbank einspielen, z.B.:
 *        C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE mealana_vorher CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci"
 *        C:\xampp\mysql\bin\mysql.exe -u root mealana_vorher < E:\ERP-Sicherung\taeglich\<datei>.sql
 *   2. Probelauf (ändert nichts):  php scripts/auslauf_wiederherstellen.php --quelle=mealana_vorher
 *   3. Ausführen:                  php scripts/auslauf_wiederherstellen.php --quelle=mealana_vorher --ausfuehren
 *   4. Danach die Hilfs-Datenbank wieder löschen:  DROP DATABASE mealana_vorher
 *
 * Zurückgesetzt wird ein Kind nur, wenn ALLES zutrifft:
 *   - in der Sicherung Auslauf, jetzt nicht (gleiche ID + gleiche Artikelnummer)
 *   - der Vater ist jetzt kein Auslauf und wurde NACH der Sicherung gespeichert (artikel.bearbeiten)
 *   - die Markierung kam in der Sicherung nicht nur vom Vater (auslauf_mit_vater bei Auslauf-Vater)
 * Kinder, bei denen seit der Sicherung jemand den Auslauf selbst bearbeitet hat (Kind gespeichert,
 * „Auslauf entfernen“ einzeln oder als Massenaktion), werden NICHT angefasst, sondern zum Prüfen gelistet.
 */

set_time_limit(0);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/core/Database.php';
require_once __DIR__ . '/../src/core/Logger.php';

foreach (array_slice($argv, 1) as $arg) {
    if (!preg_match('/^--(quelle=.+|ausfuehren)$/', $arg)) {
        fwrite(STDERR, "Unbekannter Schalter: $arg (erlaubt: --quelle=<datenbank> und --ausfuehren mit ue)\n");
        exit(1);
    }
}
$opt = getopt('', ['quelle:', 'ausfuehren']);
$ausfuehren = isset($opt['ausfuehren']);
$quelle = $opt['quelle'] ?? '';
if (!preg_match('/^[A-Za-z0-9_]+$/', $quelle)) {
    fwrite(STDERR, "Bitte --quelle=<Name der Datenbank mit der eingespielten Sicherung> angeben.\n");
    exit(1);
}

$db = Database::getInstance();
$aktuell = $db->query("SELECT DATABASE()")->fetchColumn();
if ($quelle === $aktuell) {
    fwrite(STDERR, "--quelle darf nicht die laufende Datenbank ($aktuell) sein.\n");
    exit(1);
}

// Zeitpunkt der Sicherung = letzter Protokolleintrag darin
$sicherungZeit = $db->query("SELECT MAX(erstellt_am) FROM `$quelle`.aktivitaeten")->fetchColumn();
if (!$sicherungZeit) {
    fwrite(STDERR, "In $quelle.aktivitaeten steht nichts – Sicherung richtig eingespielt?\n");
    exit(1);
}
echo ($ausfuehren ? "AUSFÜHREN" : "PROBELAUF (ändert nichts)") . "\n";
echo "Sicherung: $quelle, Stand $sicherungZeit\n\n";

// Kandidaten
$st = $db->prepare("
    SELECT k.id, k.artikelnummer, k.name, k.vaterartikel_id, v.artikelnummer AS vater_nr,
           COALESCE(h.name, '(ohne Hersteller)') AS hersteller, alt.auslauf_mit_vater AS alt_mit_vater
    FROM artikel k
    JOIN `$quelle`.artikel alt  ON alt.id = k.id AND alt.artikelnummer = k.artikelnummer
    JOIN artikel v              ON v.id = k.vaterartikel_id
    JOIN `$quelle`.artikel altv ON altv.id = v.id
    LEFT JOIN hersteller h      ON h.id = k.hersteller_id
    WHERE k.ist_auslaufartikel = 0
      AND alt.ist_auslaufartikel = 1
      AND v.ist_auslaufartikel = 0
      AND NOT (alt.auslauf_mit_vater = 1 AND altv.ist_auslaufartikel = 1)
      AND EXISTS (SELECT 1 FROM aktivitaeten a
                  WHERE a.aktion = 'artikel.bearbeiten' AND a.referenz_id = v.id AND a.erstellt_am > :zeit)
    ORDER BY hersteller, v.artikelnummer, k.artikelnummer
");
$st->execute(['zeit' => $sicherungZeit]);
$kandidaten = $st->fetchAll(PDO::FETCH_ASSOC);

// Seit der Sicherung bewusst bearbeitete Artikel (Kind selbst oder Massenaktion)
$selbstBearbeitet = [];
$st = $db->prepare("
    SELECT aktion, referenz_id, details FROM aktivitaeten
    WHERE erstellt_am > :zeit
      AND aktion IN ('artikel.auslauf.entfernen', 'artikel.masse.auslauf_entfernen', 'artikel.bearbeiten')
");
$st->execute(['zeit' => $sicherungZeit]);
$masseIds = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $z) {
    if ($z['aktion'] === 'artikel.masse.auslauf_entfernen') {
        foreach ((json_decode((string) $z['details'], true)['ids'] ?? []) as $mid) $masseIds[(int) $mid] = true;
    } else {
        $selbstBearbeitet[(int) $z['referenz_id']] = $z['aktion'];
    }
}

$zurueck = [];
$pruefen = [];
foreach ($kandidaten as $k) {
    $id = (int) $k['id'];
    if (isset($selbstBearbeitet[$id])) {
        $pruefen[] = $k + ['grund' => 'Kind selbst bearbeitet (' . $selbstBearbeitet[$id] . ')'];
    } elseif (isset($masseIds[$id]) || isset($masseIds[(int) $k['vaterartikel_id']])) {
        $pruefen[] = $k + ['grund' => 'Massenaktion „Auslauf entfernen“'];
    } else {
        $zurueck[] = $k;
    }
}

$ausgeben = function (array $liste, bool $mitGrund) {
    $herst = null;
    foreach ($liste as $k) {
        if ($k['hersteller'] !== $herst) {
            $herst = $k['hersteller'];
            echo "  -- $herst --\n";
        }
        echo "    {$k['artikelnummer']}  {$k['name']}" . ($mitGrund ? "  [{$k['grund']}]" : '') . "\n";
    }
};

echo "Auslauf wird zurückgesetzt bei " . count($zurueck) . " Kind-Artikeln:\n";
$ausgeben($zurueck, false);
echo "\nNicht angefasst, bitte selbst prüfen (" . count($pruefen) . "):\n";
$ausgeben($pruefen, true);

if (!$ausfuehren) {
    echo "\nProbelauf – nichts geändert. Zum Ausführen --ausfuehren anhängen.\n";
    exit(0);
}

$upd = $db->prepare("UPDATE artikel SET ist_auslaufartikel = 1, auslauf_mit_vater = :mv WHERE id = :id AND ist_auslaufartikel = 0");
$db->beginTransaction();
try {
    $n = 0;
    foreach ($zurueck as $k) {
        $upd->execute(['id' => (int) $k['id'], 'mv' => (int) $k['alt_mit_vater']]);
        $n += $upd->rowCount();
    }
    $db->commit();
} catch (Throwable $e) {
    $db->rollBack();
    fwrite(STDERR, "Fehler, nichts geändert: " . $e->getMessage() . "\n");
    exit(1);
}

$jarvis = $db->query("SELECT id FROM benutzer WHERE username = 'system' LIMIT 1")->fetchColumn();
Logger::log('artikel.auslauf.wiederhergestellt', 'artikel', 0, [
    'quelle' => $quelle, 'sicherung' => $sicherungZeit,
    'ids' => array_map(fn($k) => (int) $k['id'], $zurueck),
], $jarvis ? (int) $jarvis : null);

echo "\nFertig: $n Kind-Artikel wieder als Auslauf markiert.\n";
