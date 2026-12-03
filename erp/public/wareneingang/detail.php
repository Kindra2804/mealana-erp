<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/wareneingang/WareneingangService.php';
require_once __DIR__ . '/../../src/modules/bestellungen/BestellungService.php';
require_once __DIR__ . '/../../src/core/Database.php';

$service       = new WareneingangService();
$bestService   = new BestellungService();

$bestellungId  = (int)($_GET['bestellung_id'] ?? 0);
if (!$bestellungId) { header('Location: ' . BASE_PATH . '/wareneingang/index.php'); exit; }

$bestellung = $bestService->getById($bestellungId);
if (!$bestellung || !in_array($bestellung['status'], ['offen', 'teilgeliefert'])) {
    header('Location: ' . BASE_PATH . '/wareneingang/index.php');
    exit;
}

$positionen = $service->getPositionenMitArtikel($bestellungId);
$lager      = $service->getAlleLager();
$nr         = BestellungService::bestellnummer($bestellungId, $bestellung['bestelldatum']);

$erfolg = $_SESSION['erfolg'] ?? '';
$fehler = $_SESSION['fehler'] ?? [];
unset($_SESSION['erfolg'], $_SESSION['fehler']);

// Vorausgewählter Artikel nach EAN-Scan vom Index
$scanArtikelId = (int)($_GET['scan_artikel_id'] ?? 0);
$scanEan       = $_GET['scan_ean'] ?? '';

$pageTitle    = 'Wareneingang — ' . $nr;
$activeModule = 'einkauf';
$actionBarContent = '<a href="' . BASE_PATH . '/wareneingang/index.php" class="btn btn-secondary btn-sm">← Wareneingang</a>'
    . ' <a href="' . BASE_PATH . '/bestellungen/detail.php?id=' . $bestellungId . '" class="btn btn-secondary btn-sm">Bestellung</a>';
require_once __DIR__ . '/../includes/shell_top.php';

// Aktuell gescannter Artikel (aus Session oder GET-Parameter)
$aktivArtikelId  = $scanArtikelId ?: ($_SESSION['we_aktiv_artikel'] ?? 0);
$aktivPositionId = 0;
$aktivArtikel    = null;

foreach ($positionen as $p) {
    if ($aktivArtikelId && $p['artikel_id'] == $aktivArtikelId && !$p['gestrichen'] && $p['menge_eingegangen'] < $p['menge_bestellt']) {
        $aktivPositionId = $p['id'];
        $aktivArtikel    = $p;
        break;
    }
}

$chargen = $aktivArtikelId ? $service->getChargenFuerArtikel($aktivArtikelId) : [];

// Lagerplätze: "gehört in" anzeigen, fehlenden Stammplatz direkt hier vergeben
require_once __DIR__ . '/../../src/modules/lager/LagerService.php';
$lagerplatzOptionen = [];
foreach ((new LagerService())->getAlleLagerplaetze(0, 1) as $lpOpt) {
    $lagerplatzOptionen[$lpOpt['lager_name']][] = $lpOpt;
}
function wePlatzText(array $p): string
{
    if (empty($p['stammplatz'])) return '';
    return '📍 Gehört in <strong style="font-family:monospace">' . htmlspecialchars($p['stammplatz']) . '</strong>'
        . (!empty($p['nachfuellplatz']) ? ' · Nachfüller <span style="font-family:monospace">' . htmlspecialchars($p['nachfuellplatz']) . '</span>' : '');
}
?>

<?php if ($erfolg): ?>
    <div id="msg-banner" class="card" style="border-left:3px solid var(--color-success);margin-bottom:8px;padding:8px 14px;color:var(--color-success)"><?= htmlspecialchars($erfolg) ?></div>
<?php endif; ?>

<!-- Lager-Auswahl -->
<div class="card" style="margin-bottom:10px;display:flex;align-items:center;gap:12px">
    <label style="font-size:13px;font-weight:500;white-space:nowrap">Ziellager:</label>
    <select id="lager-select" class="erp-select" style="min-width:200px">
        <?php foreach ($lager as $l): ?>
            <option value="<?= $l['id'] ?>"><?= htmlspecialchars($l['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <span style="font-size:12px;color:var(--color-text-muted)"><?= htmlspecialchars($nr) ?> — <?= htmlspecialchars($bestellung['lieferant_name']) ?></span>
</div>

<!-- Scan-Bereich -->
<div class="card" style="margin-bottom:10px">
    <div style="display:flex;gap:14px;align-items:flex-start">

        <!-- Artikelbild -->
        <div id="artikel-bild-box" style="width:90px;height:90px;background:#f0f0f0;border-radius:6px;flex-shrink:0;display:flex;align-items:center;justify-content:center;color:#ccc;font-size:28px">
            <?php if ($aktivArtikel && $aktivArtikel['hauptbild']): ?>
                <img src="<?= BASE_PATH ?>/uploads/artikel/<?= $aktivArtikelId ?>/<?= htmlspecialchars($aktivArtikel['hauptbild']) ?>"
                     style="width:90px;height:90px;object-fit:cover;border-radius:6px">
            <?php else: ?>
                📦
            <?php endif; ?>
        </div>

        <div style="flex:1">
            <!-- EAN-Scan Eingabe -->
            <div style="display:flex;gap:8px;margin-bottom:10px">
                <input type="text" id="ean-scan" class="erp-input" style="flex:1;font-size:15px"
                       placeholder="EAN scannen oder eingeben..."
                       value="<?= htmlspecialchars($scanEan) ?>"
                       autofocus autocomplete="off">
                <button class="btn btn-secondary btn-sm" onclick="eanSuchen()">Suchen</button>
            </div>

            <!-- Artikel-Info -->
            <div id="artikel-info">
                <?php if ($aktivArtikel): ?>
                    <div style="font-weight:600;font-size:14px"><?= htmlspecialchars($aktivArtikel['artikel_name']) ?><?= $aktivArtikel['variante_name'] ? ' — ' . htmlspecialchars($aktivArtikel['variante_name']) : '' ?></div>
                    <div style="font-size:12px;color:var(--color-text-muted)">Bestellt: <?= (int)$aktivArtikel['menge_bestellt'] ?> &nbsp;|&nbsp; Offen: <?= (int)($aktivArtikel['menge_bestellt'] - $aktivArtikel['menge_eingegangen']) ?></div>
                    <div style="font-size:13px;color:#1e40af;margin-top:2px"><?= wePlatzText($aktivArtikel) ?></div>
                <?php else: ?>
                    <div style="color:var(--color-text-muted);font-size:13px">Artikel scannen um Buchung zu starten</div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Buchungs-Formular -->
    <div id="buchungs-form" style="margin-top:14px;padding-top:14px;border-top:1px solid var(--color-border);display:<?= $aktivArtikel ? 'block' : 'none' ?>">
        <form method="post" action="<?= BASE_PATH ?>/wareneingang/speichern.php" id="eingang-form">
            <input type="hidden" name="bestellung_id" value="<?= $bestellungId ?>">
            <input type="hidden" name="position_id"   id="position_id" value="<?= $aktivPositionId ?>">
            <input type="hidden" name="artikel_id"    id="artikel_id"  value="<?= $aktivArtikelId ?>">

            <div style="display:flex;gap:12px;align-items:flex-end">
                <div>
                    <label style="font-size:12px;color:var(--color-text-muted);display:block;margin-bottom:3px">Menge</label>
                    <input type="number" name="menge" id="menge-input" min="1" step="1" class="erp-input" style="width:100px;font-size:18px;font-weight:600;text-align:center" required placeholder="0">
                </div>
                <div style="flex:1">
                    <label style="font-size:12px;color:var(--color-text-muted);display:block;margin-bottom:3px">
                        Charge <?= $aktivArtikel && $aktivArtikel['charge_pflicht'] ? '(Pflicht)' : '(optional)' ?>
                    </label>
                    <div style="display:flex;gap:6px">
                        <select id="charge-select" name="charge" class="erp-select" style="flex:1" onchange="chargeGeaendert(this)">
                            <option value="">– keine / zu erfassen –</option>
                            <?php foreach ($chargen as $c): ?>
                                <option value="<?= htmlspecialchars($c) ?>"><?= htmlspecialchars($c) ?></option>
                            <?php endforeach; ?>
                            <option value="__neu__">+ Neue Charge...</option>
                        </select>
                        <input type="text" id="charge-neu" name="charge_neu" class="erp-input" style="display:none;flex:1" placeholder="Neue Charge eingeben">
                    </div>
                </div>
                <div>
                    <input type="hidden" name="lager_id" id="lager_id_hidden">
                    <button type="submit" class="btn btn-primary" style="padding:10px 24px;font-size:15px">Buchen</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Positionen Übersicht -->
<div class="card">
    <strong style="font-size:13px;display:block;margin-bottom:8px">Positionen</strong>
    <table class="erp-table" id="positionen-tabelle">
        <thead>
            <tr><th>Artikel</th><th style="width:150px">Lagerplatz</th><th>Bestellt</th><th>Eingeg.</th><th>Offen</th><th></th><th></th></tr>
        </thead>
        <tbody>
            <?php foreach ($positionen as $p):
                $offen = (float)$p['menge_bestellt'] - (float)$p['menge_eingegangen'];
                $posChip = $p['gestrichen'] ? ['Gestrichen', 'chip-grau']
                         : ($offen <= 0 ? ['Geliefert', 'chip-aktiv']
                         : ($p['menge_eingegangen'] > 0 ? ['Teilweise', 'chip-auslauf'] : ['Ausständig', 'chip-info']));
                $klickbar = !$p['gestrichen'] && $offen > 0;
            ?>
                <tr data-artikel-id="<?= $p['artikel_id'] ?>"
                    data-position-id="<?= $p['id'] ?>"
                    data-charge-pflicht="<?= $p['charge_pflicht'] ?>"
                    data-hauptbild="<?= htmlspecialchars($p['hauptbild'] ?? '') ?>"
                    data-artikel-name="<?= htmlspecialchars($p['artikel_name'] . ($p['variante_name'] ? ' — ' . $p['variante_name'] : '')) ?>"
                    data-offen="<?= $offen ?>"
                    data-platz="<?= htmlspecialchars(wePlatzText($p)) ?>"
                    <?= $klickbar ? 'style="cursor:pointer" onclick="positionWaehlen(this)"' : ($p['gestrichen'] ? 'style="opacity:.4;text-decoration:line-through"' : 'style="opacity:.6"') ?>>
                    <td><?= htmlspecialchars($p['artikel_name']) ?><?= $p['variante_name'] ? ' <span style="font-size:11px;color:var(--color-text-muted)">— ' . htmlspecialchars($p['variante_name']) . '</span>' : '' ?></td>
                    <td onclick="event.stopPropagation()" style="font-size:12px;white-space:nowrap">
                        <?php if (!empty($p['stammplatz'])): ?>
                            <strong style="font-family:monospace"><?= htmlspecialchars($p['stammplatz']) ?></strong>
                            <?= !empty($p['nachfuellplatz']) ? '<span style="color:var(--color-text-muted);font-family:monospace">/ ' . htmlspecialchars($p['nachfuellplatz']) . '</span>' : '' ?>
                        <?php elseif ($lagerplatzOptionen): ?>
                            <button class="btn btn-secondary btn-sm" style="padding:2px 8px;font-size:11px"
                                    onclick="wePlatzVergeben(<?= (int)$p['artikel_id'] ?>, '<?= htmlspecialchars($p['artikel_name'] . ($p['variante_name'] ? ' — ' . $p['variante_name'] : ''), ENT_QUOTES) ?>')">+ Platz</button>
                        <?php else: ?>–<?php endif; ?>
                    </td>
                    <td><?= Menge::text($p['menge_bestellt']) ?></td>
                    <td><?= Menge::text($p['menge_eingegangen']) ?></td>
                    <td><?= $p['gestrichen'] ? '—' : Menge::text($offen) ?></td>
                    <td><span class="chip <?= $posChip[1] ?>"><?= $posChip[0] ?></span></td>
                    <td onclick="event.stopPropagation()">
                        <a href="<?= BASE_PATH ?>/wareneingang/artikel_bearbeiten_vorbereiten.php?artikel_id=<?= $p['artikel_id'] ?>&bestellung_id=<?= $bestellungId ?>"
                           class="btn btn-secondary btn-sm" style="padding:2px 8px;font-size:11px" title="Artikel bearbeiten">Bearbeiten</a>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <!-- Abschliessen -->
    <div style="margin-top:14px;text-align:right">
        <button class="btn btn-primary" onclick="abschliessenDialog()" id="btn-abschliessen">Bestellung abschliessen</button>
    </div>
</div>

<!-- Dialog: Abschliessen -->
<div id="abschluss-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:1000;align-items:center;justify-content:center">
    <div style="background:#fff;border-radius:8px;padding:24px;width:420px;box-shadow:0 4px 24px rgba(0,0,0,.2)">
        <div id="abschluss-inhalt"></div>
    </div>
</div>

<!-- Dialog: Stammplatz vergeben (Artikel hat noch keinen Lagerplatz) -->
<div id="we-platz-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:1000;align-items:center;justify-content:center">
    <div style="background:#fff;border-radius:8px;padding:20px;width:380px;box-shadow:0 4px 24px rgba(0,0,0,.2)">
        <div style="font-weight:700;font-size:14px;margin-bottom:4px;color:var(--color-nav)">Lagerplatz vergeben</div>
        <div id="we-platz-artikel" style="font-size:12px;color:var(--color-text-muted);margin-bottom:10px"></div>
        <?php foreach (['stammplatz_id' => 'Stammplatz (Verkaufsfach)', 'nachfuellplatz_id' => 'Nachfüllplatz (optional)'] as $feld => $label): ?>
        <label style="font-size:12px;display:block;margin-top:8px"><?= $label ?></label>
        <select id="we-<?= $feld ?>" class="erp-select" style="width:100%">
            <option value="">— keiner —</option>
            <?php foreach ($lagerplatzOptionen as $lagerName => $plaetze): ?>
                <optgroup label="<?= htmlspecialchars($lagerName) ?>">
                <?php foreach ($plaetze as $lpOpt): ?><option value="<?= (int)$lpOpt['id'] ?>"><?= htmlspecialchars($lpOpt['bezeichnung']) ?></option><?php endforeach; ?>
                </optgroup>
            <?php endforeach; ?>
        </select>
        <?php endforeach; ?>
        <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:16px">
            <button class="btn btn-secondary btn-sm" onclick="document.getElementById('we-platz-modal').style.display='none'">Abbrechen</button>
            <button class="btn btn-primary btn-sm" onclick="wePlatzSpeichern()">Speichern</button>
        </div>
    </div>
</div>

<script>window.WE_BESTELLUNG_ID = <?= (int)$bestellungId ?>;</script>
<script src="<?= BASE_PATH ?>/js/wareneingang_detail.js"></script>

<?php require_once __DIR__ . '/../includes/shell_bottom.php'; ?>
