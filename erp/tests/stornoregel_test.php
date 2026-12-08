<?php
// Prüffälle Stornoregeln (reine Funktionen, keine DB): php erp/tests/stornoregel_test.php
require_once __DIR__ . '/../src/modules/workshops/StornoregelService.php';

$stufen = [['weniger_als_tage' => 60, 'prozent' => 50], ['weniger_als_tage' => 30, 'prozent' => 100]];
$faelle = [
    // [Tage vorher, Preis, erwartete Gebühr]
    [90, 80.0, 0.0], [60, 80.0, 0.0], [59, 80.0, 40.0], [30, 80.0, 40.0], [29, 80.0, 80.0], [0, 80.0, 80.0], [-1, 80.0, 80.0],
    [45, 33.33, 16.67],
];
$fehler = 0;
foreach ($faelle as [$tage, $preis, $soll]) {
    $ist = StornoregelService::gebuehr($stufen, $tage, $preis);
    if (abs($ist - $soll) > 0.001) { $fehler++; echo "FEHLER: $tage Tage, $preis € → $ist statt $soll\n"; }
}
if (StornoregelService::gebuehr([], 1, 50) !== 0.0) { $fehler++; echo "FEHLER: ohne Stufen nicht kostenlos\n"; }
$jetzt = strtotime('2027-01-01 12:00');
if (StornoregelService::tageBis('2027-01-31 10:00', $jetzt) !== 29) { $fehler++; echo "FEHLER: tageBis\n"; }
$txt = StornoregelService::text(['stufen' => $stufen, 'hinweis' => 'Ersatzperson ok.']);
$soll = 'Stornobedingungen: Abmeldung kostenlos bis 60 Tage vor Beginn; bei weniger als 60 Tagen 50 %, bei weniger als 30 Tagen 100 % des Preises. Ersatzperson ok.';
if ($txt !== $soll) { $fehler++; echo "FEHLER Text:\n$txt\n"; }
echo $fehler ? "$fehler Fehler\n" : "Alle Prüffälle ok\n";
exit($fehler ? 1 : 0);
