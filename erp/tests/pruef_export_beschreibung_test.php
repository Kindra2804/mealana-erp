<?php
/**
 * Prüft die Datensatzbeschreibung des § 131-Exports gegen die echte Datenbank:
 *  - jede exportierte Spalte hat in PruefExportBeschreibung einen Text,
 *  - keine beschriebene Spalte fehlt im Export (veraltete Beschreibung),
 *  - jede Datei hat eine Abfrage und umgekehrt.
 * Nur lesend (LIMIT 0). Aufruf: php erp/tests/pruef_export_beschreibung_test.php
 */
require_once __DIR__ . '/../src/modules/kasse/PruefExportService.php';

$svc      = new PruefExportService();
$db       = Database::getInstance();
$abfragen = $svc->abfragen([1], '2000-01-01', '2000-01-01', false);
$fehler   = [];

$weg = ['paperless_token', 'paperless_url', 'sync_token'];   // wie PruefExportService::OHNE_SPALTEN

foreach (array_diff(array_keys($abfragen), array_keys(PruefExportBeschreibung::DATEIEN)) as $f) $fehler[] = "Abfrage ohne Beschreibung: $f";
foreach (array_diff(array_keys(PruefExportBeschreibung::DATEIEN), array_keys($abfragen)) as $f) $fehler[] = "Beschreibung ohne Abfrage: $f";

foreach ($abfragen as $datei => [$sql, $param]) {
    $st = $db->prepare("SELECT * FROM ($sql) t LIMIT 0");
    $st->execute($param);
    $spalten = [];
    for ($i = 0; $i < $st->columnCount(); $i++) $spalten[] = $st->getColumnMeta($i)['name'];
    $spalten = array_values(array_diff($spalten, $weg));
    $beschr  = array_keys(PruefExportBeschreibung::DATEIEN[$datei]['spalten'] ?? []);
    foreach (array_diff($spalten, $beschr) as $s) $fehler[] = "$datei.csv: Spalte '$s' ohne Beschreibung";
    foreach (array_diff($beschr, $spalten) as $s) $fehler[] = "$datei.csv: beschriebene Spalte '$s' gibt es nicht (mehr)";
}

// Typen-Text darf nie leer sein
foreach (['int(10) unsigned', 'decimal(10,2)', 'varchar(30)', 'datetime', 'date', "enum('a','b')", 'longtext', 'tinyint(1)', 'char(7)', 'timestamp'] as $t) {
    if (PruefExportBeschreibung::typText($t) === '') $fehler[] = "typText leer für $t";
}

if ($fehler) {
    echo "FEHLER:\n - " . implode("\n - ", $fehler) . "\n";
    exit(1);
}
echo 'OK: ' . count($abfragen) . " Dateien, alle Spalten beschrieben.\n";
