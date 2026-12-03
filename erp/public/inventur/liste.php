<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/inventur/InventurService.php';

$service = new InventurService();
$fehler  = $_SESSION['fehler'] ?? null;
$erfolg  = $_SESSION['erfolg'] ?? null;
unset($_SESSION['fehler'], $_SESSION['erfolg']);

$laeufe = $service->getAlle();

$scopeLabels = [
    'lager'        => 'Ganzes Lager',
    'lagerplaetze' => 'Lagerplatz',
    'kategorien'   => 'Kategorie',
    'artikel'      => 'Einzelner Artikel',
    'mietfaecher'  => 'Mietfach',
];
$statusLabels = [
    'laufend'      => ['label' => 'Läuft',       'class' => 'chip-aktiv'],
    'pausiert'     => ['label' => 'Pausiert',    'class' => 'chip-auslauf'],
    'abgeschlossen' => ['label' => 'Abgeschlossen', 'class' => 'chip-inaktiv'],
    'abgebrochen'  => ['label' => 'Abgebrochen', 'class' => 'chip-inaktiv'],
];

$pageTitle        = 'Inventur';
$activeModule     = 'lager';
$actionBarContent = '<a href="' . BASE_PATH . '/inventur/neu.php" class="btn btn-primary btn-sm">+ Neue Inventur starten</a>';

require_once __DIR__ . '/../includes/shell_top.php';
?>

<?php if ($fehler): ?>
<div class="card" style="border-left:3px solid var(--color-danger);margin-bottom:12px;padding:10px 16px;color:var(--color-danger)">
    <?= htmlspecialchars(is_array($fehler) ? implode(', ', $fehler) : $fehler) ?>
</div>
<?php endif; ?>
<?php if ($erfolg): ?>
<div class="card" style="border-left:3px solid var(--color-success);margin-bottom:12px;padding:10px 16px;color:var(--color-success)">
    <?= htmlspecialchars($erfolg) ?>
</div>
<?php endif; ?>

<div class="card">
    <table class="erp-table">
        <thead>
            <tr>
                <th>Umfang</th>
                <th>Ziel</th>
                <th>Status</th>
                <th>Fortschritt</th>
                <th>Gestartet</th>
                <th>Von</th>
                <th style="width:220px"></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($laeufe as $l): ?>
            <?php $sl = $statusLabels[$l['status']] ?? ['label' => $l['status'], 'class' => '']; ?>
            <tr>
                <td><?= $scopeLabels[$l['scope_tabelle']] ?? htmlspecialchars($l['scope_tabelle']) ?></td>
                <td><strong><?= htmlspecialchars($l['scope_bezeichnung']) ?></strong>
                    <?php if ($l['vorgaenger_lauf_id']): ?>
                        <span style="font-size:11px;color:var(--color-text-muted)">(Fortsetzung von #<?= $l['vorgaenger_lauf_id'] ?>)</span>
                    <?php endif; ?>
                </td>
                <td><span class="chip <?= $sl['class'] ?>"><?= $sl['label'] ?></span></td>
                <td>
                    <?php if (in_array($l['status'], ['laufend', 'pausiert'], true)):
                        $fs = $service->getFortschritt($l);
                    ?>
                        <?php if ($fs['prozent'] === null): ?>
                            <span style="font-size:12px;color:var(--color-text-muted)"><?= $fs['gezaehlt'] ?> erfasst</span>
                        <?php else: ?>
                            <div style="display:flex;align-items:center;gap:6px">
                                <div style="width:60px;height:6px;background:var(--color-border);border-radius:3px;overflow:hidden">
                                    <div style="width:<?= $fs['prozent'] ?>%;height:100%;background:var(--color-nav)"></div>
                                </div>
                                <span style="font-size:12px;color:var(--color-text-muted)"><?= $fs['prozent'] ?>% (<?= $fs['gezaehlt'] ?>/<?= $fs['gesamt'] ?>)</span>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <span style="font-size:12px;color:var(--color-text-muted)">–</span>
                    <?php endif; ?>
                </td>
                <td><?= date('d.m.Y H:i', strtotime($l['gestartet_am'])) ?></td>
                <td><?= htmlspecialchars($l['benutzer_name'] ?? '—') ?></td>
                <td style="white-space:nowrap">
                    <?php if ($l['status'] === 'laufend'): ?>
                        <a href="<?= BASE_PATH ?>/inventur/zaehlen.php?lauf_id=<?= $l['id'] ?>" class="btn btn-primary btn-sm">Zählen</a>
                        <a href="<?= BASE_PATH ?>/inventur/abschluss_vorschau.php?lauf_id=<?= $l['id'] ?>" class="btn btn-secondary btn-sm">Prüfen …</a>
                    <?php elseif ($l['status'] === 'pausiert'): ?>
                        <form method="post" action="<?= BASE_PATH ?>/inventur/fortsetzen.php" style="display:inline">
                            <input type="hidden" name="id" value="<?= $l['id'] ?>">
                            <button type="submit" class="btn btn-primary btn-sm">Fortsetzen</button>
                        </form>
                        <a href="<?= BASE_PATH ?>/inventur/abschluss_vorschau.php?lauf_id=<?= $l['id'] ?>" class="btn btn-secondary btn-sm">Prüfen …</a>
                    <?php elseif ($l['status'] === 'abgebrochen'): ?>
                        <form method="post" action="<?= BASE_PATH ?>/inventur/fortsetzen.php" style="display:inline">
                            <input type="hidden" name="id" value="<?= $l['id'] ?>">
                            <button type="submit" class="btn btn-secondary btn-sm">Fortsetzen</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($laeufe)): ?>
            <tr><td colspan="7" style="text-align:center;color:var(--color-text-muted);padding:24px">Noch keine Inventur durchgeführt.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php require_once __DIR__ . '/../includes/shell_bottom.php'; ?>
