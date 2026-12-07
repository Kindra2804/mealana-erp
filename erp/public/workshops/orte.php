<?php
/**
 * Workshops → Kursorte (Laden, Veranstaltungen …). Migration 276.
 * Der Standard-Ort wird bei neuen Workshops vorgeschlagen.
 */
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/workshops/WorkshopService.php';

$repo = (new WorkshopService())->repo();
$orte = $repo->findOrte(false);
$bearbeiten = isset($_GET['id']) ? $repo->findOrt((int) $_GET['id']) : null;

$erfolg = $_SESSION['erfolg'] ?? null; unset($_SESSION['erfolg']);
$fehler = $_SESSION['fehler'] ?? null; unset($_SESSION['fehler']);

$pageTitle    = 'Kursorte';
$activeModule = 'verkauf';
$actionBarContent = '<a href="' . BASE_PATH . '/workshops/planung.php" class="btn btn-secondary btn-sm">◀ Workshops</a>';
require_once __DIR__ . '/../includes/shell_top.php';
?>
<?php if ($erfolg): ?><div class="success-banner">✓ <?= htmlspecialchars($erfolg) ?></div><?php endif; ?>
<?php if ($fehler): ?><div class="error-banner">✗ <?= htmlspecialchars($fehler) ?></div><?php endif; ?>

<div style="display:grid;grid-template-columns:2fr 1fr;gap:16px;align-items:start">
    <div class="card">
        <div class="form-section-header">Kursorte</div>
        <table class="erp-table" style="width:100%">
            <thead><tr><th>Name</th><th>Adresse</th><th>Hinweis</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($orte as $o): ?>
                <tr style="<?= $o['aktiv'] ? '' : 'color:#A0AEC0' ?>">
                    <td><strong><?= htmlspecialchars($o['name']) ?></strong>
                        <?= $o['ist_standard'] ? '<span class="chip chip-aktiv" style="margin-left:6px">Standard</span>' : '' ?>
                        <?= $o['aktiv'] ? '' : '<span class="chip chip-inaktiv" style="margin-left:6px">inaktiv</span>' ?></td>
                    <td><?= htmlspecialchars(trim(($o['strasse'] ?? '') . ', ' . ($o['plz'] ?? '') . ' ' . ($o['ort'] ?? ''), ', ')) ?></td>
                    <td style="font-size:12px"><?= htmlspecialchars((string) $o['hinweis']) ?></td>
                    <td style="white-space:nowrap;text-align:right">
                        <a href="?id=<?= $o['id'] ?>">✎</a>
                        <?php if (!$o['ist_standard'] && $o['aktiv']): ?>
                            <form method="post" action="orte_aktion.php" style="display:inline"><input type="hidden" name="aktion" value="standard"><input type="hidden" name="id" value="<?= $o['id'] ?>">
                                <button class="btn btn-secondary btn-sm" style="margin-left:6px">als Standard</button></form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$orte): ?><tr><td colspan="4" style="color:#A0AEC0">Noch keine Kursorte.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="card">
        <div class="form-section-header"><?= $bearbeiten ? 'Kursort bearbeiten' : 'Neuer Kursort' ?></div>
        <form method="post" action="orte_aktion.php" style="display:flex;flex-direction:column;gap:8px">
            <input type="hidden" name="aktion" value="speichern">
            <input type="hidden" name="id" value="<?= $bearbeiten ? (int) $bearbeiten['id'] : '' ?>">
            <label class="form-label">Name *<input type="text" name="name" class="erp-input" maxlength="100" required value="<?= htmlspecialchars((string) ($bearbeiten['name'] ?? '')) ?>" placeholder="z. B. Wollfest Linz"></label>
            <label class="form-label">Straße<input type="text" name="strasse" class="erp-input" maxlength="150" value="<?= htmlspecialchars((string) ($bearbeiten['strasse'] ?? '')) ?>"></label>
            <div style="display:flex;gap:8px">
                <label class="form-label" style="width:90px">PLZ<input type="text" name="plz" class="erp-input" maxlength="10" value="<?= htmlspecialchars((string) ($bearbeiten['plz'] ?? '')) ?>"></label>
                <label class="form-label" style="flex:1">Ort<input type="text" name="ort" class="erp-input" maxlength="100" value="<?= htmlspecialchars((string) ($bearbeiten['ort'] ?? '')) ?>"></label>
            </div>
            <label class="form-label">Hinweis (Mail + Shop)<input type="text" name="hinweis" class="erp-input" maxlength="500" value="<?= htmlspecialchars((string) ($bearbeiten['hinweis'] ?? '')) ?>" placeholder="z. B. Eingang über den Hof"></label>
            <label style="font-size:13px"><input type="checkbox" name="aktiv" value="1" <?= !$bearbeiten || $bearbeiten['aktiv'] ? 'checked' : '' ?>> aktiv (auswählbar)</label>
            <div style="display:flex;gap:8px">
                <button type="submit" class="btn btn-primary btn-sm">Speichern</button>
                <?php if ($bearbeiten): ?>
                    <a href="orte.php" class="btn btn-secondary btn-sm">Abbrechen</a>
                    <button type="submit" name="aktion" value="loeschen" class="btn btn-danger btn-sm" style="margin-left:auto" onclick="return confirm('Kursort löschen?')">Löschen</button>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/shell_bottom.php'; ?>
