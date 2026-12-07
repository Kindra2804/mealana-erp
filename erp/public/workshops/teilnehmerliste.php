<?php
// Workshops: Teilnehmerliste zum Ausdrucken (A4, mit Spalte zum Abhaken)
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/workshops/WorkshopService.php';

$svc = new WorkshopService();
$t   = $svc->repo()->findTermin((int) ($_GET['termin'] ?? 0));
if (!$t) { http_response_code(404); exit('Termin nicht gefunden'); }
$einheiten = $svc->repo()->findEinheiten((int) $t['id']);
$tn        = $svc->repo()->findTeilnehmer((int) $t['id'], false);
$ort       = $t['ort_id'] ? $svc->repo()->findOrt((int) $t['ort_id']) : null;
$vorgaben  = $svc->vorgaben((int) $t['vater_id']);
$leitung   = match ($t['leitung_art']) { 'gast_honorar' => $t['leitung_name'], 'gast_partner' => $t['partner_name'], default => $t['leitung_benutzer_name'] };
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<title>Teilnehmerliste <?= htmlspecialchars($t['workshop_name']) ?></title>
<style>
    @page { size: A4; margin: 15mm; }
    body { font-family: 'Segoe UI', Arial, sans-serif; font-size: 12pt; color: #1a1a1a; margin: 0; }
    .knopfleiste { padding: 10px; background: #EEF2F7; text-align: right; }
    .blatt { padding: 10mm 0; max-width: 180mm; margin: 0 auto; }
    h1 { font-size: 18pt; margin: 0 0 4px; }
    .info { font-size: 11pt; color: #333; margin-bottom: 14px; line-height: 1.5; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 1px solid #999; padding: 7px 8px; text-align: left; vertical-align: middle; }
    th { background: #f0f0f0; font-size: 10pt; }
    td.box { width: 14mm; text-align: center; }
    td.nr { width: 8mm; text-align: right; color: #666; }
    .leer td { height: 9mm; }
    @media print { .knopfleiste { display: none; } .blatt { padding: 0; } }
</style>
</head>
<body>
<div class="knopfleiste"><button onclick="window.print()">🖨 Drucken</button> <button onclick="window.close()">Schließen</button></div>
<div class="blatt">
    <h1><?= htmlspecialchars($t['workshop_name']) ?></h1>
    <div class="info">
        <strong><?= htmlspecialchars(WorkshopService::terminText($einheiten)) ?></strong><br>
        <?php if ($ort): ?>📍 <?= htmlspecialchars(trim($ort['name'] . ', ' . $ort['strasse'] . ', ' . $ort['plz'] . ' ' . $ort['ort'], ', ')) ?><br><?php endif; ?>
        <?php if ($leitung): ?>Kursleitung: <?= htmlspecialchars($leitung) ?><br><?php endif; ?>
        Teilnehmer: <?= count($tn) ?> von <?= (int) $t['plaetze_max'] ?> Plätzen
        <?php if ($vorgaben['hinweis_mitbringen']): ?><br>Mitbringen: <?= htmlspecialchars($vorgaben['hinweis_mitbringen']) ?><?php endif; ?>
        <?php if ($t['hinweis']): ?><br>Hinweis: <?= htmlspecialchars($t['hinweis']) ?><?php endif; ?>
    </div>
    <table>
        <thead><tr><th class="nr">#</th><th>Name</th><th>Auftrag / Bon</th><th>Zahlung</th>
            <?php foreach ($einheiten as $i => $e): ?><th style="text-align:center"><?= count($einheiten) > 1 ? date('d.m.', strtotime($e['beginn'])) : 'da' ?></th><?php endforeach; ?>
        </tr></thead>
        <tbody>
        <?php foreach ($tn as $i => $x):
            $bez = $x['bon_id'] || in_array($x['zahlungsstatus'], ['bezahlt', 'ueberbezahlt'], true);
        ?>
            <tr>
                <td class="nr"><?= $i + 1 ?></td>
                <td><?= htmlspecialchars(WorkshopService::name($x['name'])) ?></td>
                <td><?= htmlspecialchars((string) ($x['auftrag_nr'] ?: $x['bon_nr'] ?: '–')) ?></td>
                <td><?= $x['auftrag_id'] || $x['bon_id'] ? ($bez ? 'bezahlt' : 'offen') : 'ohne Beleg' ?></td>
                <?php foreach ($einheiten as $e): ?><td class="box"><?= count($einheiten) === 1 && $x['anwesend'] ? '✓' : '☐' ?></td><?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
        <?php for ($i = count($tn); $i < max(count($tn) + 2, (int) $t['plaetze_max']); $i++): ?>
            <tr class="leer"><td class="nr"><?= $i + 1 ?></td><td></td><td></td><td></td><?php foreach ($einheiten as $e): ?><td class="box">☐</td><?php endforeach; ?></tr>
        <?php endfor; ?>
        </tbody>
    </table>
    <p style="font-size:9pt;color:#666;margin-top:10px">Gedruckt am <?= date('d.m.Y H:i') ?> · Liste enthält personenbezogene Daten – nach dem Kurs vernichten.</p>
</div>
</body>
</html>
