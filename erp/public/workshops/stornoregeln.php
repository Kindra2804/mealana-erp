<?php
/**
 * Workshops → Stornoregeln (Migration 278). Benannte Regeln mit Stufen
 * „weniger als X Tage vor Beginn → Y % des Preises“; am Workshop als Vorgabe, je Termin änderbar.
 */
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/workshops/StornoregelService.php';

$repo   = new StornoregelRepository();
$regeln = $repo->findAlle();
$bearbeiten = isset($_GET['id']) ? $repo->find((int) $_GET['id']) : null;
$formdata = $_SESSION['formdata'] ?? null; unset($_SESSION['formdata']);

// Stufen fürs Formular: aus Eingabe (nach Fehler), aus der Regel oder zwei leere Zeilen
if ($formdata) {
    $stufen = array_map(fn($t, $p) => ['weniger_als_tage' => $t, 'prozent' => $p], $formdata['stufe_tage'] ?? [], $formdata['stufe_prozent'] ?? []);
} else {
    $stufen = $bearbeiten ? $bearbeiten['stufen'] : [];
}
while (count($stufen) < 4) $stufen[] = ['weniger_als_tage' => '', 'prozent' => ''];
$wert = fn($k, $standard = '') => htmlspecialchars((string) ($formdata[$k] ?? ($bearbeiten[$k] ?? $standard)));
$pz   = fn($p) => $p === '' ? '' : rtrim(rtrim(number_format((float) $p, 2, ',', ''), '0'), ',');

$erfolg = $_SESSION['erfolg'] ?? null; unset($_SESSION['erfolg']);
$fehler = $_SESSION['fehler'] ?? null; unset($_SESSION['fehler']);

$pageTitle    = 'Stornoregeln';
$activeModule = 'verkauf';
$actionBarContent = '<a href="' . BASE_PATH . '/workshops/planung.php" class="btn btn-secondary btn-sm">◀ Workshops</a>';
require_once __DIR__ . '/../includes/shell_top.php';
?>
<?php if ($erfolg): ?><div class="success-banner">✓ <?= htmlspecialchars($erfolg) ?></div><?php endif; ?>
<?php if ($fehler): ?><div class="error-banner">✗ <?= htmlspecialchars($fehler) ?></div><?php endif; ?>

<div style="display:grid;grid-template-columns:3fr 2fr;gap:16px;align-items:start">
    <div class="card">
        <div class="form-section-header">Stornoregeln</div>
        <table class="erp-table" style="width:100%">
            <thead><tr><th>Name</th><th>So steht es in Mail und Shop</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($regeln as $r): ?>
                <tr style="<?= $r['aktiv'] ? '' : 'color:#A0AEC0' ?>">
                    <td style="white-space:nowrap"><strong><?= htmlspecialchars($r['name']) ?></strong>
                        <?= $r['aktiv'] ? '' : '<span class="chip chip-inaktiv" style="margin-left:6px">inaktiv</span>' ?></td>
                    <td style="font-size:12px"><?= htmlspecialchars(StornoregelService::text($r)) ?></td>
                    <td style="text-align:right"><a href="?id=<?= $r['id'] ?>">✎</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$regeln): ?><tr><td colspan="3" style="color:#A0AEC0">Noch keine Stornoregeln.</td></tr><?php endif; ?>
            </tbody>
        </table>
        <p style="font-size:12px;color:var(--color-text-muted);margin:10px 0 0">
            Beim Abmelden schlägt NAHTLOS die Gebühr nach der Regel vor. Sie können sie ändern (Kulanz) – dann wird der Grund protokolliert.
            Gebucht wird nichts automatisch: Erstattung wie gewohnt über Rechnungskorrektur bzw. Kasse.
        </p>
    </div>

    <div class="card">
        <div class="form-section-header"><?= $bearbeiten ? 'Stornoregel bearbeiten' : 'Neue Stornoregel' ?></div>
        <form method="post" action="stornoregeln_aktion.php" style="display:flex;flex-direction:column;gap:8px">
            <input type="hidden" name="aktion" value="speichern">
            <input type="hidden" name="id" value="<?= $bearbeiten ? (int) $bearbeiten['id'] : '' ?>">
            <label class="form-label" style="display:flex;flex-direction:column;gap:4px">Name *<input type="text" name="name" class="erp-input" style="width:100%" maxlength="100" required value="<?= $wert('name') ?>" placeholder="z. B. Workshops Standard"></label>
            <div class="form-label" style="margin-bottom:0">Stufen (leer lassen, was nicht gebraucht wird)</div>
            <?php foreach ($stufen as $s): ?>
                <div style="display:flex;gap:6px;align-items:center;font-size:13px">
                    weniger als <input type="number" name="stufe_tage[]" class="erp-input" min="1" max="999" style="width:70px" value="<?= htmlspecialchars((string) $s['weniger_als_tage']) ?>">
                    Tage vor Beginn → <input type="text" name="stufe_prozent[]" class="erp-input" style="width:64px" value="<?= htmlspecialchars($pz($s['prozent'])) ?>"> %
                </div>
            <?php endforeach; ?>
            <div style="font-size:12px;color:var(--color-text-muted)">Beispiel: weniger als 60 → 50 %, weniger als 30 → 100 %. Davor ist die Abmeldung kostenlos.</div>
            <label class="form-label" style="display:flex;flex-direction:column;gap:4px">Zusatz (Mail + Shop)<input type="text" name="hinweis" class="erp-input" style="width:100%" maxlength="500" value="<?= $wert('hinweis') ?>" placeholder="z. B. Statt der angemeldeten Person darf gerne jemand anderer kommen."></label>
            <label style="font-size:13px"><input type="checkbox" name="aktiv" value="1" <?= ($formdata ? !empty($formdata['aktiv']) : (!$bearbeiten || $bearbeiten['aktiv'])) ? 'checked' : '' ?>> aktiv (auswählbar)</label>
            <div style="display:flex;gap:8px">
                <button type="submit" class="btn btn-primary btn-sm">Speichern</button>
                <?php if ($bearbeiten): ?>
                    <a href="stornoregeln.php" class="btn btn-secondary btn-sm">Abbrechen</a>
                    <button type="submit" name="aktion" value="loeschen" class="btn btn-danger btn-sm" style="margin-left:auto" onclick="return confirm('Stornoregel löschen?')">Löschen</button>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/shell_bottom.php'; ?>
