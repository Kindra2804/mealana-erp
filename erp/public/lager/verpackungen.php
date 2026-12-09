<?php
/**
 * Lager → 📦 Verpackungen (Migration 280): Kartons/Kuverts/Sackerl anlegen, Bestand + Meldebestand,
 * Verbrauch im Zeitraum mit ARA-Summe je Material. Nur sichtbar, wenn Einstellungen → Packplatz
 * „Verpackungen erfassen“ an ist.
 *
 * Verpackungen sind normale Artikel (Typ VERPACKUNG, Systemartikel) – Preis (für Sackerl an der
 * Kasse), Lieferant, EAN und Artikelgruppe pflegt man über „Artikel öffnen“; Wareneingang und
 * Bestellung beim Lieferanten laufen wie bei jedem Artikel.
 */
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/verpackung/VerpackungService.php';

$service = new VerpackungService();
$alleAnzeigen = ($_GET['alle'] ?? '') === '1';
$verpackungen = $service->alle(!$alleAnzeigen);

$von = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['von'] ?? '') ? $_GET['von'] : date('Y') . '-01-01';
$bis = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['bis'] ?? '') ? $_GET['bis'] : date('Y-m-d');
$auswertung = $service->auswertung($von, $bis);

// CSV der Auswertung (z.B. für die ARA-Meldung oder die Steuerberatung)
if (($_GET['csv'] ?? '') === '1') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="verpackungen_' . $von . '_' . $bis . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Artikelnummer', 'Verpackung', 'Quelle', 'Stück', 'Material', 'Gewicht gesamt (kg)'], ';');
    foreach ($auswertung['zeilen'] as $z) {
        fputcsv($out, [$z['artikelnummer'], $z['name'], $z['quelle'] === 'kasse' ? 'Kasse' : 'Packplatz',
            (int)$z['menge'], VerpackungService::MATERIALIEN[$z['ara_material']] ?? '',
            number_format((float)$z['kg'], 3, ',', '')], ';');
    }
    fputcsv($out, [], ';');
    foreach ($auswertung['ara'] as $m => $kg) {
        fputcsv($out, ['', 'Summe ' . (VerpackungService::MATERIALIEN[$m] ?? $m), '', '', '', number_format($kg, 3, ',', '')], ';');
    }
    fclose($out);
    exit;
}

$erfolg = $_SESSION['erfolg'] ?? null; unset($_SESSION['erfolg']);
$fehler = $_SESSION['fehler'] ?? [];  unset($_SESSION['fehler']);
$fehler = (array)$fehler;

$pageTitle        = 'Verpackungen';
$activeModule     = 'lager';
$actionBarContent = <<<HTML
    <a class="btn btn-secondary btn-sm" href="wareneingang.php">📥 Wareneingang buchen</a>
    <button class="btn btn-primary btn-sm" onclick="vpModalOeffnen(null)">+ Neue Verpackung</button>
HTML;
require_once __DIR__ . '/../includes/shell_top.php';

$materialName = fn(?string $m) => $m ? (VerpackungService::MATERIALIEN[$m] ?? $m) : '';
?>

<?php if (!VerpackungService::aktiv()): ?>
    <div class="card" style="border-left:3px solid #2563eb">
        Die Abfrage beim Verpacken ist ausgeschaltet. Einschalten unter
        <a href="<?= BASE_PATH ?>/einstellungen/index.php?tab=system#verpackungen">Einstellungen → System → Verpackungen</a>.
    </div>
<?php endif; ?>
<?php if ($erfolg): ?><div class="card" style="border-left:3px solid var(--color-success)"><?= htmlspecialchars($erfolg) ?></div><?php endif; ?>
<?php foreach ($fehler as $f): ?><div class="card" style="border-left:3px solid var(--color-danger)"><?= htmlspecialchars($f) ?></div><?php endforeach; ?>

<div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
        <div style="font-weight:700">Verpackungen am Lager</div>
        <a href="?alle=<?= $alleAnzeigen ? '0' : '1' ?>" style="font-size:12px"><?= $alleAnzeigen ? 'Nur aktive zeigen' : 'Auch inaktive zeigen' ?></a>
    </div>
    <?php if (!$verpackungen): ?>
        <p style="color:var(--color-text-muted)">Noch keine Verpackungen angelegt. Lege z.B. „Karton S“, „Karton M“, „Luftpolsterkuvert C4“ an – mit Gewicht und Material für die ARA-Meldung.</p>
    <?php else: ?>
    <table class="erp-table">
        <thead><tr>
            <th>Nr.</th><th>Verpackung</th><th>Material</th><th style="text-align:right">Gewicht</th>
            <th style="text-align:right">Bestand</th><th style="text-align:right">Meldebestand</th>
            <th style="text-align:right">Verbrauch 90 Tage</th><th></th>
        </tr></thead>
        <tbody>
        <?php foreach ($verpackungen as $v):
            $bestand = (float)$v['bestand'];
            $melde   = $v['meldebestand'] !== null ? (int)$v['meldebestand'] : null;
            $knapp   = $melde !== null && $bestand <= $melde;
            $json = htmlspecialchars(json_encode([
                'id' => (int)$v['id'], 'artikelnummer' => $v['artikelnummer'], 'name' => $v['name'],
                'ara_material' => $v['ara_material'] ?? '',
                'gewicht_g' => $v['gewicht_artikel'] !== null ? rtrim(rtrim(number_format((float)$v['gewicht_artikel'] * 1000, 1, '.', ''), '0'), '.') : '',
                'meldebestand' => $melde ?? '', 'aktiv' => (int)$v['aktiv'],
            ]), ENT_QUOTES);
        ?>
            <tr style="<?= (int)$v['aktiv'] ? '' : 'opacity:.5' ?>">
                <td><?= htmlspecialchars($v['artikelnummer']) ?></td>
                <td><?= htmlspecialchars($v['name']) ?><?= (int)$v['aktiv'] ? '' : ' <span class="chip chip-inaktiv">inaktiv</span>' ?></td>
                <td><?= htmlspecialchars($materialName($v['ara_material'])) ?: '<span style="color:var(--color-text-muted)">–</span>' ?></td>
                <td style="text-align:right"><?= $v['gewicht_artikel'] !== null ? number_format((float)$v['gewicht_artikel'] * 1000, 0, ',', '.') . ' g' : '<span style="color:var(--color-text-muted)">–</span>' ?></td>
                <td style="text-align:right;<?= $knapp ? 'color:var(--color-danger);font-weight:700' : '' ?>"
                    title="<?= $knapp ? 'Meldebestand erreicht – nachbestellen' : '' ?>"><?= Menge::text($bestand) ?></td>
                <td style="text-align:right"><?= $melde ?? '–' ?></td>
                <td style="text-align:right"><?= Menge::text((float)$v['verbrauch_90']) ?></td>
                <td style="text-align:right;white-space:nowrap">
                    <button class="btn btn-secondary btn-sm" onclick="vpModalOeffnen(<?= $json ?>)" title="Bearbeiten">✎</button>
                    <a class="btn btn-secondary btn-sm" href="<?= BASE_PATH ?>/artikel/detail.php?id=<?= (int)$v['id'] ?>"
                       title="Artikel öffnen: Preis (z.B. Sackerl an der Kasse), Lieferant, EAN, Lager">Artikel öffnen</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p style="font-size:12px;color:var(--color-text-muted);margin-top:8px">
        Rot = Meldebestand erreicht. Nachbestellen wie bei jedem Artikel (Bestellung beim Lieferanten bzw. Bestellvorschläge).
    </p>
    <?php endif; ?>
</div>

<div class="card">
    <div style="font-weight:700;margin-bottom:10px">Verbrauch und ARA-Mengen</div>
    <form method="GET" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:12px">
        <?php if ($alleAnzeigen): ?><input type="hidden" name="alle" value="1"><?php endif; ?>
        <label>von <input type="date" name="von" value="<?= $von ?>" class="erp-input"></label>
        <label>bis <input type="date" name="bis" value="<?= $bis ?>" class="erp-input"></label>
        <button class="btn btn-secondary btn-sm">Anzeigen</button>
        <a class="btn btn-secondary btn-sm" href="?von=<?= $von ?>&bis=<?= $bis ?>&csv=1">⬇ CSV</a>
    </form>
    <?php if (!$auswertung['zeilen']): ?>
        <p style="color:var(--color-text-muted)">Im gewählten Zeitraum wurden keine Verpackungen verwendet.</p>
    <?php else: ?>
    <div style="display:grid;grid-template-columns:2fr 1fr;gap:20px;align-items:start">
        <table class="erp-table">
            <thead><tr><th>Verpackung</th><th>Quelle</th><th style="text-align:right">Stück</th><th style="text-align:right">Gewicht</th></tr></thead>
            <tbody>
            <?php foreach ($auswertung['zeilen'] as $z): ?>
                <tr>
                    <td><?= htmlspecialchars($z['artikelnummer'] . ' ' . $z['name']) ?></td>
                    <td><?= $z['quelle'] === 'kasse' ? 'Kasse' : 'Packplatz' ?></td>
                    <td style="text-align:right"><?= Menge::text((float)$z['menge']) ?></td>
                    <td style="text-align:right"><?= (float)$z['kg'] > 0 ? number_format((float)$z['kg'], 2, ',', '.') . ' kg' : '–' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <div>
            <table class="erp-table">
                <thead><tr><th>ARA-Material</th><th style="text-align:right">Summe</th></tr></thead>
                <tbody>
                <?php foreach ($auswertung['ara'] as $m => $kg): ?>
                    <tr><td><?= htmlspecialchars($materialName($m)) ?></td><td style="text-align:right"><?= number_format($kg, 2, ',', '.') ?> kg</td></tr>
                <?php endforeach; ?>
                <?php if (!$auswertung['ara']): ?><tr><td colspan="2" style="color:var(--color-text-muted)">–</td></tr><?php endif; ?>
                </tbody>
            </table>
            <?php if ($auswertung['ohne_angaben']): ?>
                <div class="systemwaechter-hinweis" style="margin-top:10px">
                    <span class="systemwaechter-zeichen">!</span>
                    <span>Ohne Gewicht oder Material, darum nicht in der Summe:
                        <?= htmlspecialchars(implode(', ', $auswertung['ohne_angaben'])) ?>.</span>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Modal: Verpackung anlegen / bearbeiten -->
<div id="vp-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:1000;overflow-y:auto">
    <div style="background:#fff;max-width:460px;margin:60px auto;border-radius:8px;padding:20px">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">
            <div id="vp-modal-titel" style="font-weight:700;font-size:15px">Neue Verpackung</div>
            <button onclick="vpModalSchliessen()" style="background:none;border:none;font-size:20px;cursor:pointer;color:#666">×</button>
        </div>
        <form method="POST" action="verpackungen_speichern.php">
            <input type="hidden" name="id" id="vp-id">
            <label class="erp-label">Name *</label>
            <input type="text" name="name" id="vp-name" class="erp-input" style="width:100%;margin-bottom:10px" placeholder="z.B. Karton M 30×20×15" required>
            <label class="erp-label">Artikelnummer</label>
            <input type="text" name="artikelnummer" id="vp-nr" class="erp-input" style="width:100%;margin-bottom:10px" maxlength="30"
                   placeholder="leer = <?= htmlspecialchars($service->naechsteNummer()) ?>">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:10px">
                <div>
                    <label class="erp-label">Material (ARA)</label>
                    <select name="ara_material" id="vp-material" class="erp-select" style="width:100%">
                        <option value="">– bitte wählen –</option>
                        <?php foreach (VerpackungService::MATERIALIEN as $k => $n): ?>
                            <option value="<?= $k ?>"><?= htmlspecialchars($n) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="erp-label">Gewicht je Stück (ganze g)</label>
                    <input type="text" name="gewicht_g" id="vp-gewicht" class="erp-input" style="width:100%" inputmode="decimal" placeholder="z.B. 180">
                </div>
            </div>
            <label class="erp-label">Meldebestand <span style="font-weight:400;color:var(--color-text-muted)">(ab hier nachbestellen)</span></label>
            <input type="number" name="meldebestand" id="vp-melde" class="erp-input" style="width:100%;margin-bottom:10px" min="0" step="1">
            <label style="display:flex;gap:6px;align-items:center;margin-bottom:14px">
                <input type="checkbox" name="aktiv" id="vp-aktiv" value="1" checked> aktiv (wird am Packplatz angeboten)
            </label>
            <p style="font-size:12px;color:var(--color-text-muted);margin:0 0 14px">
                Preis (z.B. für Sackerl an der Kasse), Lieferant und EAN danach über „Artikel öffnen“.
                Bestand kommt über den Wareneingang.
            </p>
            <div style="display:flex;gap:8px;justify-content:flex-end">
                <button type="button" class="btn btn-secondary btn-sm" onclick="vpModalSchliessen()">Abbrechen</button>
                <button class="btn btn-primary btn-sm">Speichern</button>
            </div>
        </form>
    </div>
</div>
<script src="<?= BASE_PATH ?>/js/verpackungen.js?v=<?= filemtime(__DIR__ . '/../js/verpackungen.js') ?>"></script>

<?php require_once __DIR__ . '/../includes/shell_bottom.php'; ?>
