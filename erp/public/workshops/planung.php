<?php
/**
 * Verkauf → 🎓 Workshops: alle Termine aller Workshops mit Belegung und Teilnehmern (Migration 276).
 * Entwurf: docs/design/workshop_2_planung_mockup.svg
 * Anmeldungen entstehen über Auftrag, Kasse und (Schritt 2) Shop; hier nur ansehen, Namen pflegen,
 * Anwesenheit, abmelden, umbuchen und Plätze ohne Beleg (Gratisplatz, Nachtrag).
 */
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/workshops/WorkshopService.php';
require_once __DIR__ . '/../../src/modules/workshops/WorkshopWartelisteService.php';

$svc  = new WorkshopService();
$repo = $svc->repo();
$wlSvc = new WorkshopWartelisteService();
$wlSvc->ablaufPruefen();   // abgelaufene Angebote → Nächste (sonst erst beim Shop-Sync / Cron)

$offenId     = (int) ($_GET['termin'] ?? 0);
$workshopId  = (int) ($_GET['workshop'] ?? 0);
$zeitraum    = in_array($_GET['zeitraum'] ?? '', ['8w', '6m', 'alle_kommenden', 'vergangen'], true) ? $_GET['zeitraum'] : '8w';

// Direkt auf einen Termin verlinkt (aus dem Artikel): dessen Workshop und Zeitraum passend wählen
if ($offenId && ($t0 = $repo->findTermin($offenId))) {
    if (!isset($_GET['zeitraum']) && $t0['beginn'] && strtotime($t0['beginn']) < time()) $zeitraum = 'vergangen';
    if (!isset($_GET['zeitraum']) && $t0['beginn'] && strtotime($t0['beginn']) > strtotime('+8 weeks')) $zeitraum = 'alle_kommenden';
}
[$von, $bis] = match ($zeitraum) {
    '6m'             => [date('Y-m-d 00:00:00'), date('Y-m-d 00:00:00', strtotime('+6 months'))],
    'alle_kommenden' => [date('Y-m-d 00:00:00'), '2999-01-01'],
    'vergangen'      => [date('Y-m-d 00:00:00', strtotime('-12 months')), date('Y-m-d H:i:s')],
    default          => [date('Y-m-d 00:00:00'), date('Y-m-d 00:00:00', strtotime('+8 weeks'))],
};
$termine = $repo->findTermineZeitraum($von, $bis, $workshopId ?: null);
if ($zeitraum === 'vergangen') $termine = array_reverse($termine);
$workshops = $repo->findWorkshops();

// Kacheln
$kAnzahl = $kGebucht = $kPlaetze = $kMindest = $kVorOrt = 0;
$kVorOrtBetrag = 0.0;
$teilnehmerJe = $wartelisteJe = [];
$kWartend = 0;
foreach ($termine as $t) {
    $tn = $repo->findTeilnehmer((int) $t['id']);
    $teilnehmerJe[$t['id']] = $tn;
    $wartelisteJe[$t['id']] = ((int) $t['wartend'] || (int) $t['reserviert']) ? $wlSvc->liste((int) $t['id']) : [];
    $kWartend += (int) $t['wartend'];
    if ($t['status'] === 'abgesagt') continue;
    $kAnzahl++;
    $kGebucht += (int) $t['gebucht'];
    $kPlaetze += (int) $t['plaetze_max'];
    if (WorkshopService::anzeigeStatus($t) === 'mindestzahl') $kMindest++;
}
// offene Zahlungen (Auftrag noch nicht bezahlt) je Termin
function wsZahlung(array $tn): array
{
    if ($tn['bon_id']) return ['bezahlt', 'Kasse ' . $tn['bon_nr']];
    if ($tn['auftrag_id']) {
        $bez = in_array($tn['zahlungsstatus'], ['bezahlt', 'ueberbezahlt'], true);
        return [$bez ? 'bezahlt' : 'offen', $bez ? 'bezahlt' : ($tn['zahlungsart'] === 'bar' ? 'zahlt vor Ort' : 'offen')];
    }
    return ['ohne', 'ohne Beleg'];
}

$pageTitle    = 'Workshops';
$activeModule = 'verkauf';
$actionBarContent = '<a href="' . BASE_PATH . '/workshops/orte.php" class="btn btn-secondary btn-sm">📍 Kursorte</a>'
                  . '<a href="' . BASE_PATH . '/workshops/stornoregeln.php" class="btn btn-secondary btn-sm">↩ Stornoregeln</a>';
require_once __DIR__ . '/../includes/shell_top.php';

$statusFarbe = ['offen' => '#2F855A', 'mindestzahl' => '#C05621', 'voll' => '#2D5FA6', 'geschlossen' => '#4A5568', 'vorbei' => '#A0AEC0', 'abgesagt' => '#A0AEC0'];
$statusText  = ['offen' => 'findet statt', 'mindestzahl' => 'Mindestzahl fehlt', 'voll' => 'ausgebucht', 'geschlossen' => 'Buchung geschlossen', 'vorbei' => 'vorbei', 'abgesagt' => 'abgesagt'];
?>
<style>
.ws-kacheln { display:flex; gap:12px; margin-bottom:14px; flex-wrap:wrap; }
.ws-kachel { flex:1; min-width:170px; background:#F8FAFC; border:1px solid #E2E8F0; border-radius:6px; padding:10px 14px; }
.ws-kachel .z { font-size:20px; font-weight:700; color:#2D3748; }
.ws-kachel .l { font-size:12px; color:#4A5568; }
.ws-balken { display:inline-block; width:80px; height:9px; border-radius:5px; background:#EDF2F7; vertical-align:middle; overflow:hidden; }
.ws-balken span { display:block; height:100%; border-radius:5px; }
tr.ws-termin { cursor:pointer; }
tr.ws-termin:hover { background:#F8FAFC; }
tr.ws-termin.offen { background:#E8F0FA; }
.ws-detail td { background:#fff; }
.ws-tn td { padding:5px 8px; font-size:13px; }
.ws-tn tr.storniert td { color:#A0AEC0; text-decoration:line-through; }
.ws-name { border:1px solid transparent; background:transparent; padding:2px 4px; border-radius:3px; font:inherit; width:200px; }
.ws-name:hover, .ws-name:focus { border-color:#CBD5E0; background:#fff; }
.ws-wl { margin-top:14px; border-top:1px dashed #E2E8F0; padding-top:10px; }
.ws-wl-form { display:none; gap:6px; flex-wrap:wrap; align-items:center; margin-top:8px; }
.ws-wl-form.offen { display:flex; }
</style>

<div class="ws-kacheln">
    <div class="ws-kachel"><div class="l">Termine</div><div class="z"><?= $kAnzahl ?></div></div>
    <div class="ws-kachel"><div class="l">Teilnehmer gebucht</div><div class="z"><?= $kGebucht ?> / <?= $kPlaetze ?></div></div>
    <div class="ws-kachel"><div class="l">⏳ auf der Warteliste</div><div class="z"><?= $kWartend ?></div></div>
    <div class="ws-kachel" style="<?= $kMindest ? 'background:#FFF4E5;border-color:#F6AD55' : '' ?>"><div class="l">⚠ Mindestzahl fehlt</div><div class="z" style="<?= $kMindest ? 'color:#C05621' : '' ?>"><?= $kMindest ?> Termin<?= $kMindest === 1 ? '' : 'e' ?></div></div>
</div>

<div class="card">
    <form method="get" style="display:flex;gap:10px;align-items:center;margin-bottom:12px;flex-wrap:wrap">
        <select name="workshop" class="erp-select" onchange="this.form.submit()">
            <option value="">Alle Workshops</option>
            <?php foreach ($workshops as $w): ?>
                <option value="<?= $w['id'] ?>" <?= $workshopId === (int) $w['id'] ? 'selected' : '' ?>><?= htmlspecialchars($w['name']) ?><?= $w['aktiv'] ? '' : ' (inaktiv)' ?></option>
            <?php endforeach; ?>
        </select>
        <select name="zeitraum" class="erp-select" onchange="this.form.submit()">
            <option value="8w" <?= $zeitraum === '8w' ? 'selected' : '' ?>>nächste 8 Wochen</option>
            <option value="6m" <?= $zeitraum === '6m' ? 'selected' : '' ?>>nächste 6 Monate</option>
            <option value="alle_kommenden" <?= $zeitraum === 'alle_kommenden' ? 'selected' : '' ?>>alle kommenden</option>
            <option value="vergangen" <?= $zeitraum === 'vergangen' ? 'selected' : '' ?>>vergangene (12 Monate)</option>
        </select>
        <span style="font-size:12px;color:var(--color-text-muted);margin-left:auto">
            Neue Termine legst du am Workshop-Artikel an (Tab „Termine“). Anmeldungen kommen über Auftrag, Kasse und Shop.
        </span>
    </form>

    <?php if (!$termine): ?>
        <p style="color:#94a3b8;text-align:center;padding:24px">
            Keine Termine in diesem Zeitraum.<?= $workshops ? '' : ' Lege zuerst einen Artikel vom Typ „Workshop“ an.' ?>
        </p>
    <?php else: ?>
    <table class="erp-table" style="width:100%">
        <thead><tr>
            <th>Datum</th><th>Workshop</th><th>Ort</th><th>Leitung</th><th>Belegt</th><th>Mindestzahl</th><th>Zahlung</th><th>Status</th>
        </tr></thead>
        <tbody>
        <?php foreach ($termine as $t):
            $st   = WorkshopService::anzeigeStatus($t);
            $tn   = $teilnehmerJe[$t['id']];
            $geb  = (int) $t['gebucht'];
            $max  = max(1, (int) $t['plaetze_max']);
            $proz = min(100, round($geb / $max * 100));
            $balkenFarbe = $geb >= $max ? '#C53030' : ($st === 'mindestzahl' ? '#DD6B20' : '#2F855A');
            $bez = $off = $ohne = 0;
            foreach ($tn as $x) { if ($x['status'] !== 'gebucht') continue; $z = wsZahlung($x)[0]; $z === 'bezahlt' ? $bez++ : ($z === 'offen' ? $off++ : $ohne++); }
            $einheiten = $repo->findEinheiten((int) $t['id']);
            $istOffen  = $offenId === (int) $t['id'];
            $honorar = null;
            if ($t['leitung_art'] === 'gast_honorar' && $t['honorar_betrag'] !== null) {
                $honorar = $t['honorar_je'] === 'teilnehmer' ? (float) $t['honorar_betrag'] * $geb : (float) $t['honorar_betrag'];
            }
        ?>
            <tr class="ws-termin <?= $istOffen ? 'offen' : '' ?>" onclick="wsToggle(<?= $t['id'] ?>)" style="<?= in_array($st, ['vorbei', 'abgesagt']) ? 'color:#A0AEC0' : '' ?>">
                <td style="white-space:nowrap"><strong><?= $istOffen ? '▾' : '▸' ?> <?= htmlspecialchars(WorkshopService::terminText($einheiten)) ?></strong></td>
                <td><?= htmlspecialchars($t['workshop_name']) ?></td>
                <td><?= htmlspecialchars($t['ort_name'] ?? '–') ?></td>
                <td><?= htmlspecialchars(match ($t['leitung_art']) { 'gast_honorar' => 'Gast: ' . $t['leitung_name'], 'gast_partner' => 'Gast: ' . $t['partner_name'], default => $t['leitung_benutzer_name'] ?: '–' }) ?>
                    <?php if ($t['leitung_art'] === 'gast_partner'): ?><div><span style="font-size:10.5px;background:#F3E8FF;color:#6B46C1;border-radius:8px;padding:1px 7px">eigene Rechnung</span></div><?php endif; ?>
                    <?php if ($honorar !== null): ?><div style="font-size:11px;color:var(--color-text-muted)">Honorar <?= number_format($honorar, 2, ',', '.') ?> €</div><?php endif; ?>
                </td>
                <td style="white-space:nowrap"><span class="ws-balken"><span style="width:<?= $proz ?>%;background:<?= $balkenFarbe ?>"></span></span> <?= $geb ?>/<?= (int) $t['plaetze_max'] ?>
                    <?php if ((int) $t['reserviert']): ?><div style="font-size:11px;color:#B7791F">+ <?= (int) $t['reserviert'] ?> reserviert (Warteliste)</div><?php endif; ?>
                    <?php if ((int) $t['wartend']): ?><div><span style="font-size:10.5px;background:#FEFCBF;color:#975A16;border-radius:8px;padding:1px 7px">⏳ <?= (int) $t['wartend'] ?> wartend</span></div><?php endif; ?></td>
                <td><?php if ($t['plaetze_min'] === null): ?><span style="color:#A0AEC0">keine</span>
                    <?php elseif ($geb >= (int) $t['plaetze_min']): ?><span style="color:#2F855A">✓ erreicht</span>
                    <?php else: ?><span style="color:#C05621">⚠ fehlt <?= (int) $t['plaetze_min'] - $geb ?></span><?php endif; ?></td>
                <td style="font-size:12px"><?= $bez ? $bez . ' bezahlt' : '' ?><?= $off ? ($bez ? ' · ' : '') . '<span style="color:#C05621">' . $off . ' offen</span>' : '' ?><?= $ohne ? (($bez || $off) ? ' · ' : '') . $ohne . ' ohne Beleg' : '' ?><?= !$bez && !$off && !$ohne ? '–' : '' ?></td>
                <td style="color:<?= $statusFarbe[$st] ?>"><?= $statusText[$st] ?></td>
            </tr>
            <tr class="ws-detail" id="ws-detail-<?= $t['id'] ?>" style="<?= $istOffen ? '' : 'display:none' ?>">
                <td colspan="8" style="padding:10px 16px 16px">
                    <?php if ($t['status'] === 'abgesagt'): ?>
                        <div class="error-banner" style="margin:0 0 10px">Abgesagt am <?= date('d.m.Y', strtotime($t['abgesagt_am'])) ?>: <?= htmlspecialchars((string) $t['abgesagt_grund']) ?></div>
                    <?php endif; ?>
                    <?php if ($t['hinweis']): ?><div style="font-size:12px;margin-bottom:8px">ℹ <?= htmlspecialchars($t['hinweis']) ?></div><?php endif; ?>
                    <table class="ws-tn" style="width:100%;border-collapse:collapse">
                        <thead><tr style="font-size:11.5px;color:#4A5568;background:#F8FAFC">
                            <th style="text-align:left;padding:5px 8px">Name</th><th style="text-align:left">Auftrag / Bon</th><th style="text-align:left">Zahlung</th>
                            <th style="text-align:center">da</th><th style="text-align:right">Aktion</th>
                        </tr></thead>
                        <tbody>
                        <?php if (!$tn): ?>
                            <tr><td colspan="5" style="color:#A0AEC0;padding:10px 8px">Noch keine Anmeldungen.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($tn as $x):
                            [$zArt, $zText] = wsZahlung($x);
                            $name = WorkshopService::name($x['name']);
                            $storniert = $x['status'] === 'storniert';
                        ?>
                            <tr class="<?= $storniert ? 'storniert' : '' ?>">
                                <td>
                                    <?php if ($storniert || $x['name_geloescht_am']): ?>
                                        <?= $x['name_geloescht_am'] ? '<em style="color:#A0AEC0">(Name gelöscht)</em>' : htmlspecialchars($name) ?>
                                    <?php else: ?>
                                        <input class="ws-name" value="<?= htmlspecialchars($name) ?>" data-id="<?= $x['id'] ?>" data-alt="<?= htmlspecialchars($name) ?>" onchange="wsName(this)" title="Klicken zum Ändern">
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($x['auftrag_id']): ?><a href="<?= BASE_PATH ?>/auftraege/detail.php?id=<?= $x['auftrag_id'] ?>"><?= htmlspecialchars($x['auftrag_nr']) ?></a>
                                    <?php elseif ($x['bon_id']): ?><a href="<?= BASE_PATH ?>/kasse/bon_a4.php?id=<?= (int) $x['bon_id'] ?>" target="_blank"><?= htmlspecialchars((string) $x['bon_nr']) ?></a>
                                    <?php else: ?><span style="color:#A0AEC0"><?= $x['quelle'] === 'manuell' ? 'von Hand' : '–' ?></span><?php endif; ?>
                                </td>
                                <td style="color:<?= $zArt === 'bezahlt' ? '#2F855A' : ($zArt === 'offen' ? '#C05621' : '#718096') ?>"><?= $storniert ? 'abgemeldet ' . date('d.m.', strtotime($x['storniert_am'])) . ($x['storno_grund'] ? ' – ' . htmlspecialchars($x['storno_grund']) : '')
                                    . ($x['storno_gebuehr'] !== null ? ' · Gebühr ' . number_format((float) $x['storno_gebuehr'], 2, ',', '.') . ' €' : '')
                                    . ($x['storno_kulanz_grund'] ? ' <span title="Vorschlag laut Regel: ' . number_format((float) $x['storno_gebuehr_vorschlag'], 2, ',', '.') . ' €">(Kulanz: ' . htmlspecialchars($x['storno_kulanz_grund']) . ')</span>' : '')
                                  : htmlspecialchars($zText) ?></td>
                                <td style="text-align:center"><?php if (!$storniert): ?><input type="checkbox" <?= $x['anwesend'] ? 'checked' : '' ?> onchange="wsAnwesend(<?= $x['id'] ?>, this.checked)"><?php endif; ?></td>
                                <td style="text-align:right;white-space:nowrap">
                                    <?php if (!$storniert && $t['status'] !== 'abgesagt'): ?>
                                        <a href="#" onclick="wsUmbuchen(<?= $x['id'] ?>, <?= $t['vater_id'] ?>, <?= $t['id'] ?>);return false">↔ umbuchen</a>
                                        <a href="#" onclick="wsAbmelden(<?= $x['id'] ?>);return false" style="margin-left:10px;color:var(--color-danger)">✗ abmelden</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php $wl = $wartelisteJe[$t['id']]; $frei = WorkshopService::freiePlaetze($t); $ersteWartend = null;
                          foreach ($wl as $w) if ($w['status'] === 'wartet') { $ersteWartend = (int) $w['id']; break; } ?>
                    <?php if ($wl || ($t['status'] === 'geplant' && $st !== 'vorbei')): ?>
                    <div class="ws-wl">
                        <div style="font-size:12.5px;font-weight:600;color:#4A5568;margin-bottom:4px">⏳ Warteliste
                            <span style="font-weight:400;color:var(--color-text-muted)">– frei: <?= max(0, $frei) ?> · „Platz anbieten“ reserviert <?= WorkshopWartelisteService::ANGEBOT_STUNDEN ?> h, ohne Antwort kommt die Nächste dran</span></div>
                        <?php if ($wl): ?>
                        <table class="ws-tn" style="width:100%;border-collapse:collapse">
                            <tbody>
                            <?php foreach ($wl as $i => $w): ?>
                                <tr>
                                    <td style="width:24px;color:#A0AEC0"><?= $i + 1 ?>.</td>
                                    <td><strong><?= htmlspecialchars($w['name_klar']) ?></strong><?= (int) $w['anzahl'] > 1 ? ' · ' . (int) $w['anzahl'] . ' Plätze' : '' ?>
                                        <?= $w['notiz'] ? '<div style="font-size:11px;color:var(--color-text-muted)">' . htmlspecialchars($w['notiz']) . '</div>' : '' ?></td>
                                    <td style="font-size:12px"><?= htmlspecialchars($w['email_klar']) ?><?= $w['email_klar'] && $w['telefon_klar'] ? '<br>' : '' ?><?= htmlspecialchars($w['telefon_klar']) ?></td>
                                    <td style="font-size:12px;color:var(--color-text-muted)"><?= $w['quelle'] === 'shop' ? 'Shop' : 'von Hand' ?>, <?= date('d.m. H:i', strtotime($w['erstellt_am'])) ?></td>
                                    <td style="font-size:12px"><?php if ($w['status'] === 'angeboten'): ?>
                                        <span style="color:#B7791F">angeboten, reserviert bis <?= date('d.m. H:i', strtotime($w['angebot_bis'])) ?></span>
                                        <?php else: ?>wartet<?php endif; ?></td>
                                    <td style="text-align:right;white-space:nowrap">
                                        <?php if ($w['status'] === 'wartet' && (int) $w['id'] === $ersteWartend && $frei >= (int) $w['anzahl']): ?>
                                            <a href="#" onclick="wsWl('anbieten', <?= $w['id'] ?>, <?= $t['id'] ?>);return false">✉ Platz anbieten</a>
                                        <?php endif; ?>
                                        <a href="#" onclick="wsWl('zusagen', <?= $w['id'] ?>, <?= $t['id'] ?>);return false" style="margin-left:10px">✓ sagt zu</a>
                                        <a href="#" onclick="wsWl('entfernen', <?= $w['id'] ?>, <?= $t['id'] ?>);return false" style="margin-left:10px;color:var(--color-danger)">✗ entfernen</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php else: ?>
                            <div style="font-size:12px;color:#A0AEC0">Niemand auf der Warteliste.</div>
                        <?php endif; ?>
                        <?php if ($t['status'] === 'geplant' && $st !== 'vorbei'): ?>
                            <a href="#" style="font-size:12px" onclick="document.getElementById('ws-wl-form-<?= $t['id'] ?>').classList.toggle('offen');return false">+ auf die Warteliste setzen</a>
                            <div class="ws-wl-form" id="ws-wl-form-<?= $t['id'] ?>">
                                <input class="erp-input" name="name" placeholder="Name *" style="width:170px">
                                <input class="erp-input" name="email" type="email" placeholder="E-Mail" style="width:190px">
                                <input class="erp-input" name="telefon" placeholder="Telefon" style="width:130px">
                                <input class="erp-input" name="anzahl" type="number" min="1" max="20" value="1" style="width:60px" title="Plätze">
                                <input class="erp-input" name="notiz" placeholder="Notiz" style="width:180px">
                                <button type="button" class="btn btn-primary btn-sm" onclick="wsWlEintragen(<?= $t['id'] ?>)">Eintragen</button>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    <div style="display:flex;gap:8px;margin-top:10px;flex-wrap:wrap;align-items:center">
                        <a class="btn btn-secondary btn-sm" href="teilnehmerliste.php?termin=<?= $t['id'] ?>" target="_blank">🖨 Teilnehmerliste</a>
                        <?php if ($t['status'] !== 'abgesagt'): ?>
                            <button type="button" class="btn btn-secondary btn-sm" onclick="wsOhneBeleg(<?= $t['id'] ?>, <?= WorkshopService::freiePlaetze($t) ?>)">+ Platz ohne Beleg</button>
                        <?php endif; ?>
                        <a class="btn btn-secondary btn-sm" href="<?= BASE_PATH ?>/artikel/detail.php?id=<?= $t['vater_id'] ?>&tab=termine">✎ Termin bearbeiten</a>
                        <span style="font-size:11.5px;color:var(--color-text-muted);margin-left:auto">
                            Telefonische Anmeldung: neuer Auftrag mit diesem Termin (<?= htmlspecialchars($t['artikelnummer']) ?>) – „zahlt vor Ort“ = an der Kasse den Auftrag laden.
                        </span>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<script>
window.WS_TERMINE_JE_WORKSHOP = <?= json_encode((function () use ($repo, $termine) {
    $erg = [];
    foreach (array_unique(array_column($termine, 'vater_id')) as $vid) {
        foreach ($repo->findKommendeTermine((int) $vid) as $k) {
            $erg[$vid][] = ['id' => (int) $k['id'], 'text' => WorkshopService::terminText($repo->findEinheiten((int) $k['id'])), 'frei' => WorkshopService::freiePlaetze($k)];
        }
    }
    return $erg;
})(), JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="<?= BASE_PATH ?>/js/workshop_planung.js?v=<?= filemtime(__DIR__ . '/../js/workshop_planung.js') ?>"></script>
<?php require_once __DIR__ . '/../includes/shell_bottom.php'; ?>
