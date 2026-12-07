<?php
/**
 * Auftrag → Karte „Workshop-Teilnehmer“ (eingebunden in auftraege/detail.php, Migration 276).
 * Plätze entstehen beim Speichern des Auftrags (AuftragService → WorkshopService::auftragAbgleichen),
 * hier werden nur die Namen eingetragen.
 */
if (!isset($auftrag) || !class_exists('WorkshopService') || !WorkshopService::modulAktiv()) return;

$wsSvc = new WorkshopService();
$wsTn  = $wsSvc->repo()->findTeilnehmerFuerAuftrag((int) $auftrag['id']);
if (!$wsTn) return;

$wsTermine = [];
$wsDarf = Auth::kann('workshops.verwalten');
$wsOffen = 0;
foreach ($wsTn as $x) {
    if ($x['status'] === 'gebucht' && WorkshopService::name($x['name']) === WorkshopService::NAME_FOLGT) $wsOffen++;
}
?>
<div class="card" style="margin-bottom:12px">
    <div class="card-header" style="display:flex;justify-content:space-between;align-items:center">
        <span>🎓 Workshop-Teilnehmer</span>
        <?php if ($wsOffen): ?><span style="font-size:12px;color:var(--color-warning,#B7791F)"><?= $wsOffen ?> Name<?= $wsOffen > 1 ? 'n' : '' ?> fehlt noch</span><?php endif; ?>
    </div>
    <table class="erp-table" style="width:100%">
        <thead><tr><th>Termin</th><th>Name</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($wsTn as $x):
            $tid = (int) $x['termin_id'];
            if (!isset($wsTermine[$tid])) {
                $t = $wsSvc->repo()->findTermin($tid);
                $wsTermine[$tid] = $t ? ['t' => $t, 'text' => WorkshopService::terminText($wsSvc->repo()->findEinheiten($tid))] : null;
            }
            $wt = $wsTermine[$tid];
            $name = WorkshopService::name($x['name']);
            $aktiv = $x['status'] === 'gebucht';
        ?>
            <tr style="<?= $aktiv ? '' : 'color:#A0AEC0;text-decoration:line-through' ?>">
                <td><?php if ($wt): ?><strong><?= htmlspecialchars($wt['t']['workshop_name']) ?></strong><br>
                    <small><?= htmlspecialchars($wt['text']) ?><?= $wt['t']['status'] === 'abgesagt' ? ' · <span style="color:var(--color-danger)">abgesagt</span>' : '' ?></small><?php endif; ?></td>
                <td>
                    <?php if ($aktiv && $wsDarf && $x['name'] !== null): ?>
                        <input type="text" class="erp-input" style="width:220px<?= $name === WorkshopService::NAME_FOLGT ? ';border-color:#D69E2E;background:#FFFBEA' : '' ?>"
                               value="<?= $name === WorkshopService::NAME_FOLGT ? '' : htmlspecialchars($name) ?>" placeholder="Name eintragen …"
                               data-id="<?= (int) $x['id'] ?>" data-alt="<?= $name === WorkshopService::NAME_FOLGT ? '' : htmlspecialchars($name) ?>" onchange="wsName(this)">
                    <?php else: ?>
                        <?= $x['name'] === null ? '<em>gelöscht (Datenschutz)</em>' : htmlspecialchars($name) ?>
                    <?php endif; ?>
                </td>
                <td style="font-size:12px"><?= $aktiv ? 'angemeldet' : 'abgemeldet' . ($x['storno_grund'] ? ' – ' . htmlspecialchars($x['storno_grund']) : '') ?>
                    <?php if (!$aktiv && ($x['storno_art'] ?? null) === 'abmeldung'): ?><br><span style="color:#B7791F;display:inline-block">Platz noch verrechnet</span><?php endif; ?></td>
                <td style="text-align:right"><?php if ($wsDarf): ?><a href="<?= BASE_PATH ?>/workshops/planung.php?termin=<?= $tid ?>" style="font-size:12px">Planung →</a><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php $wsVerrechnet = count(array_filter($wsTn, fn($x) => $x['status'] === 'storniert' && ($x['storno_art'] ?? null) === 'abmeldung'));
    if ($wsVerrechnet && !in_array($auftrag['lieferstatus'], ['storniert', 'versendet', 'abgeschlossen'], true)): ?>
        <div style="margin:8px 12px 0;padding:8px 12px;background:#FFFBEA;border:1px solid #F6E05E;border-radius:6px;font-size:13px">
            <?= $wsVerrechnet ?> abgemeldete<?= $wsVerrechnet > 1 ? '' : 'r' ?> <?= $wsVerrechnet > 1 ? 'Plätze sind' : 'Platz ist' ?> noch verrechnet.
            Geld zurück bzw. nicht verrechnen:
            <a href="<?= BASE_PATH ?>/auftraege/bearbeiten.php?id=<?= (int) $auftrag['id'] ?>">Auftrag bearbeiten → Menge um <?= $wsVerrechnet ?> verringern</a>
            <span style="color:var(--color-text-muted)">(ist schon eine Rechnung da: Rechnungskorrektur; bereits bezahlt: danach Rechnung erstellen und „Rückerstattung buchen“)</span>
        </div>
    <?php endif; ?>
    <div style="font-size:12px;color:var(--color-text-muted);padding:8px 12px">Plätze kommen und gehen mit den Positionen (Menge ändern = Plätze ändern, Stornieren = Plätze frei). Abgemeldete bleiben verrechnet (Stornogebühr / keine Erstattung), bis die Menge verringert oder per Rechnungskorrektur gutgeschrieben wird. Namen werden 12 Monate nach dem Termin gelöscht.</div>
</div>
<?php if ($wsDarf): ?><script src="<?= BASE_PATH ?>/js/workshop_planung.js?v=<?= filemtime(__DIR__ . '/../js/workshop_planung.js') ?>"></script><?php endif; ?>
