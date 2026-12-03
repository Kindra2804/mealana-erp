<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/lager/LagerService.php';

$service     = new LagerService();
$lagerinhalt = $service->getUebersicht();

$grouped = [];
foreach ($lagerinhalt as $row) {
    $id = $row['artikel_id'];
    if ($row['zeilentyp'] === 'vater' || $row['zeilentyp'] === 'standalone') {
        $grouped[$id]['kopf'] = $row;
    } else {
        $grouped[$id]['kinder'][] = $row;
    }
}

// Suche + Lager-Filter (Handbuch-Durchsicht #15). Die Übersicht lädt ohnehin alles,
// darum wird hier gefiltert: Treffer im Kopf (Name/Nummer) zeigt alle Zeilen,
// sonst nur die passenden Varianten-/Chargenzeilen.
$suche       = trim($_GET['q'] ?? '');
$lagerFilter = trim($_GET['lager'] ?? '');
$alleLager   = [];
foreach ($lagerinhalt as $row) {
    if (!empty($row['lager_name'])) $alleLager[$row['lager_name']] = true;
}
ksort($alleLager);
$enthaelt = fn(?string $text): bool => $suche === '' || ($text !== null && mb_stripos($text, $suche) !== false);
$lagerPasst = fn(array $z): bool => $lagerFilter === '' || ($z['lager_name'] ?? '') === $lagerFilter;
if ($suche !== '' || $lagerFilter !== '') {
    foreach ($grouped as $id => $g) {
        $kopf = $g['kopf'] ?? null;
        if (!$kopf) { unset($grouped[$id]); continue; }
        $kopfTreffer = $enthaelt($kopf['vater_artikelnummer']) || $enthaelt($kopf['artikel_name']);
        $kinder = array_values(array_filter($g['kinder'] ?? [], fn($k) => $lagerPasst($k)
            && ($kopfTreffer || $enthaelt($k['varianten_artikelnummer']) || $enthaelt($k['farbe']) || $enthaelt($k['charge']))));
        if (!$kinder) { unset($grouped[$id]); continue; }
        $grouped[$id]['kinder'] = $kinder;
        $grouped[$id]['kopf']['bestand'] = array_sum(array_map(fn($k) => (float)$k['bestand'], $kinder));
    }
}

// Charge-Status nur zeigen, wenn es eine Charge gibt oder eine nachzutragen ist –
// normale Artikel ohne Chargen bekommen "–" statt "unbekannt".
$chargeStatusText = fn(array $z): string => (!empty($z['charge']) || ($z['charge_status'] ?? '') === 'nachzutragen')
    ? (string)($z['charge_status'] ?? '–') : '–';

$pageTitle        = 'Lagerübersicht';
$activeModule     = 'lager';
$basePath = BASE_PATH;
$actionBarContent = <<<HTML
    <a href="{$basePath}/lager/wareneingang.php" class="btn btn-primary btn-sm">+ Wareneingang</a>
HTML;

require_once __DIR__ . '/../includes/shell_top.php';
?>

<div class="card">
    <form method="get" class="filter-bar" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:12px">
        <input type="search" name="q" class="erp-input" style="width:280px" placeholder="Artikel, Nummer oder Charge …"
               value="<?= htmlspecialchars($suche) ?>" autofocus>
        <select name="lager" class="erp-select" onchange="this.form.submit()">
            <option value="">– alle Lager –</option>
            <?php foreach (array_keys($alleLager) as $ln): ?>
                <option value="<?= htmlspecialchars($ln) ?>" <?= $lagerFilter === $ln ? 'selected' : '' ?>><?= htmlspecialchars($ln) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-secondary btn-sm">Suchen</button>
        <?php if ($suche !== '' || $lagerFilter !== ''): ?>
            <a href="uebersicht.php" class="btn btn-secondary btn-sm">✕ Zurücksetzen</a>
        <?php endif; ?>
        <span style="font-size:12px;color:var(--color-text-muted)"><?= count($grouped) ?> Artikel</span>
    </form>
    <?php if (empty($grouped)): ?>
        <p style="color:var(--color-text-muted);padding:24px 0"><?= ($suche !== '' || $lagerFilter !== '') ? 'Nichts gefunden.' : 'Noch kein Lagerbestand erfasst.' ?></p>
    <?php else: ?>
    <table class="erp-table">
        <thead>
            <tr>
                <th>ARTIKELNUMMER</th>
                <th>NAME / VARIANTE</th>
                <th>LAGER</th>
                <th style="text-align:right">BESTAND</th>
                <th>CHARGE</th>
                <th>CHARGE-STATUS</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($grouped as $gruppe):
            $kopf   = $gruppe['kopf'];
            $kinder = $gruppe['kinder'] ?? []; ?>

            <tr style="background:var(--color-bg-subtle)">
                <td><strong><?= htmlspecialchars($kopf['vater_artikelnummer']) ?></strong></td>
                <td><strong><?= htmlspecialchars($kopf['artikel_name']) ?></strong></td>
                <td><?= $kopf['zeilentyp'] === 'standalone' ? htmlspecialchars($kopf['lager_name']) : '' ?></td>
                <td style="text-align:right"><strong><?= Menge::text($kopf['bestand']) ?></strong></td>
                <td><?= $kopf['zeilentyp'] === 'standalone' ? htmlspecialchars($kopf['charge'] ?? '–') : '' ?></td>
                <td><?= $kopf['zeilentyp'] === 'standalone' ? htmlspecialchars($chargeStatusText($kopf)) : '' ?></td>
            </tr>

            <?php foreach ($kinder as $kind): ?>
                <tr>
                    <td style="padding-left:28px;color:var(--color-text-muted)"><?= htmlspecialchars($kind['varianten_artikelnummer']) ?></td>
                    <td style="padding-left:28px"><?= htmlspecialchars($kind['farbe'] ?? '–') ?></td>
                    <td><?= htmlspecialchars($kind['lager_name']) ?></td>
                    <td style="text-align:right"><?= Menge::text($kind['bestand']) ?></td>
                    <td><?= htmlspecialchars($kind['charge'] ?? '–') ?></td>
                    <td><?= htmlspecialchars($chargeStatusText($kind)) ?></td>
                </tr>
            <?php endforeach; ?>

        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/shell_bottom.php'; ?>
