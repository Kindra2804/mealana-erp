<?php
/**
 * Tab „Termine“ in artikel/detail.php (nur Artikeltyp WORKSHOP, nur Vater, nur mit Lizenz „workshops“).
 * Erwartet: $id (Workshop-Artikel). Entwurf: docs/design/workshop_1_termine_mockup.svg
 */
if (!isset($id) || basename($_SERVER['SCRIPT_NAME']) === '_tab_termine.php') { http_response_code(404); exit; }
require_once __DIR__ . '/../../src/modules/workshops/WorkshopService.php';

$wsService  = new WorkshopService();
$wsVorgaben = $wsService->vorgaben($id);
$wsOrte     = $wsService->repo()->findOrte();
$wsTermine  = $wsService->repo()->findTermineFuerWorkshop($id);
$wsDb       = Database::getInstance();
$wsBenutzer = $wsDb->query("SELECT id, formularname FROM benutzer WHERE aktiv = 1 AND username <> 'system' ORDER BY formularname")->fetchAll();
$wsPartner  = $wsDb->query("SELECT id, name FROM partner WHERE aktiv = 1 AND typ = 'fremdrechnung' ORDER BY name")->fetchAll();
require_once __DIR__ . '/../../src/modules/workshops/StornoregelService.php';
$wsRegeln   = (new StornoregelRepository())->findAlle();
$wsRegelName = fn($rid) => $rid ? (current(array_filter($wsRegeln, fn($r) => (int) $r['id'] === (int) $rid))['name'] ?? '?') : 'keine';

// Termine fürs JS (Kalender + Bearbeiten)
$wsTermineJs = [];
foreach ($wsTermine as $t) {
    $wsTermineJs[] = [
        'id'          => (int) $t['id'],
        'artikel_id'  => (int) $t['artikel_id'],
        'nr'          => $t['artikelnummer'],
        'text'        => WorkshopService::terminText($wsService->repo()->findEinheiten((int) $t['id'])),
        'einheiten'   => array_map(fn($e) => ['datum' => substr($e['beginn'], 0, 10), 'von' => substr($e['beginn'], 11, 5), 'bis' => substr($e['ende'], 11, 5)],
                                   $wsService->repo()->findEinheiten((int) $t['id'])),
        'plaetze_max' => (int) $t['plaetze_max'],
        'plaetze_min' => $t['plaetze_min'] !== null ? (int) $t['plaetze_min'] : null,
        'buchungsschluss_stunden' => $t['buchungsschluss_stunden'] !== null ? (int) $t['buchungsschluss_stunden'] : null,
        'ort_id'      => $t['ort_id'] !== null ? (int) $t['ort_id'] : null,
        'ort'         => $t['ort_name'],
        'leitung_art' => $t['leitung_art'],
        'leitung_benutzer_id' => $t['leitung_benutzer_id'] !== null ? (int) $t['leitung_benutzer_id'] : null,
        'leitung_name'        => $t['leitung_name'],
        'leitung_partner_id'  => $t['leitung_partner_id'] !== null ? (int) $t['leitung_partner_id'] : null,
        'honorar_betrag'      => $t['honorar_betrag'],
        'honorar_je'          => $t['honorar_je'],
        'leitung'     => match ($t['leitung_art']) {
            'gast_honorar' => 'Gast: ' . $t['leitung_name'],
            'gast_partner' => 'Gast: ' . $t['partner_name'] . ' (eigene Rechnung)',
            default        => $t['leitung_benutzer_name'] ?: '–',
        },
        'hinweis'     => $t['hinweis'],
        'stornoregel_id' => $t['stornoregel_id'] !== null ? (int) $t['stornoregel_id'] : null,
        'gebucht'     => (int) $t['gebucht'],
        'status'      => WorkshopService::anzeigeStatus($t),
        'beginn'      => $t['beginn'],
    ];
}

$wsBsStunden = $wsVorgaben['buchungsschluss_stunden'];
$wsBsWert    = $wsBsStunden === null ? '' : ($wsBsStunden % 24 === 0 ? (string) intdiv((int) $wsBsStunden, 24) : (string) $wsBsStunden);
$wsBsEinheit = $wsBsStunden !== null && $wsBsStunden % 24 !== 0 ? 'stunden' : 'tage';
$wsDauer     = $wsVorgaben['dauer_minuten'] !== null ? sprintf('%d:%02d', intdiv((int) $wsVorgaben['dauer_minuten'], 60), $wsVorgaben['dauer_minuten'] % 60) : '';
$wsOrtName   = '–';
foreach ($wsOrte as $o) if ((int) $o['id'] === (int) $wsVorgaben['ort_id']) $wsOrtName = $o['name'];
?>
<div id="tab-termine" class="versteckt">
    <!-- Vorgaben -->
    <div class="card" style="margin-bottom:16px">
        <div class="form-section-header" style="display:flex;justify-content:space-between;align-items:center">
            <span>Vorgaben für neue Termine</span>
            <button type="button" class="btn btn-secondary btn-sm" onclick="wsVorgabenUmschalten()">✎ ändern</button>
        </div>
        <div id="ws-vorgaben-anzeige" style="display:flex;flex-wrap:wrap;gap:6px 28px;font-size:13px;padding:4px 0">
            <span>👥 <?= (int) $wsVorgaben['plaetze_max'] ?> Plätze<?= $wsVorgaben['plaetze_min'] !== null ? ' · mind. ' . (int) $wsVorgaben['plaetze_min'] : '' ?></span>
            <span>⏰ Buchungsschluss: <?= $wsBsWert === '' ? 'bis Beginn' : $wsBsWert . ($wsBsEinheit === 'tage' ? ' Tag(e)' : ' Stunde(n)') . ' vorher' ?></span>
            <span>📍 <?= htmlspecialchars($wsOrtName) ?></span>
            <span>🕙 <?= $wsVorgaben['beginn_zeit'] ? substr($wsVorgaben['beginn_zeit'], 0, 5) . ' Uhr' : '–' ?><?= $wsDauer ? ', Dauer ' . $wsDauer . ' h' : '' ?></span>
            <span>🧶 Material <?= $wsVorgaben['material_inklusive'] ? 'inklusive' : 'extra' ?></span>
            <span>💶 vor Ort zahlen <?= $wsVorgaben['vor_ort_zahlen'] ? 'erlaubt' : 'nicht erlaubt' ?></span>
            <span>↩ Storno: <?= htmlspecialchars($wsRegelName($wsVorgaben['stornoregel_id'])) ?></span>
            <span>✉ Erinnerung <?= $wsVorgaben['erinnerung_tage'] === null ? 'keine' : (int) $wsVorgaben['erinnerung_tage'] . ' Tag(e) vorher' ?></span>
            <?php if ($wsVorgaben['hinweis_mitbringen']): ?><span>🎒 „<?= htmlspecialchars($wsVorgaben['hinweis_mitbringen']) ?>“</span><?php endif; ?>
        </div>
        <form id="ws-vorgaben-form" style="display:none" onsubmit="return wsVorgabenSpeichern(event)">
            <input type="hidden" name="aktion" value="vorgaben_speichern">
            <input type="hidden" name="vater_id" value="<?= $id ?>">
            <div style="display:grid;grid-template-columns:repeat(4, minmax(150px, 1fr));gap:10px 16px">
                <label class="form-label">Plätze<input type="number" name="plaetze_max" class="erp-input" min="1" max="999" value="<?= (int) $wsVorgaben['plaetze_max'] ?>" required></label>
                <label class="form-label">Mindestzahl (leer = keine)<input type="number" name="plaetze_min" class="erp-input" min="1" max="999" value="<?= htmlspecialchars((string) $wsVorgaben['plaetze_min']) ?>"></label>
                <label class="form-label">Buchungsschluss (leer = bis Beginn)
                    <span style="display:flex;gap:4px">
                        <input type="number" name="buchungsschluss_wert" class="erp-input" min="0" style="width:80px" value="<?= $wsBsWert ?>">
                        <select name="buchungsschluss_einheit" class="erp-select">
                            <option value="tage" <?= $wsBsEinheit === 'tage' ? 'selected' : '' ?>>Tage vorher</option>
                            <option value="stunden" <?= $wsBsEinheit === 'stunden' ? 'selected' : '' ?>>Stunden vorher</option>
                        </select>
                    </span>
                </label>
                <label class="form-label">Kursort
                    <select name="ort_id" class="erp-select">
                        <option value="">–</option>
                        <?php foreach ($wsOrte as $o): ?>
                            <option value="<?= $o['id'] ?>" <?= (int) $o['id'] === (int) $wsVorgaben['ort_id'] ? 'selected' : '' ?>><?= htmlspecialchars($o['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="form-label">Übliche Startzeit<input type="time" name="beginn_zeit" class="erp-input" value="<?= $wsVorgaben['beginn_zeit'] ? substr($wsVorgaben['beginn_zeit'], 0, 5) : '' ?>"></label>
                <label class="form-label">Übliche Dauer (h:mm)<input type="text" name="dauer" class="erp-input" placeholder="3:00" value="<?= $wsDauer ?>"></label>
                <label class="form-label" style="display:flex;align-items:center;gap:6px;margin-top:18px"><input type="checkbox" name="material_inklusive" value="1" <?= $wsVorgaben['material_inklusive'] ? 'checked' : '' ?>> Material inklusive</label>
                <label class="form-label" style="display:flex;align-items:center;gap:6px;margin-top:18px"><input type="checkbox" name="vor_ort_zahlen" value="1" <?= $wsVorgaben['vor_ort_zahlen'] ? 'checked' : '' ?>> vor Ort zahlen erlaubt</label>
                <label class="form-label">Stornoregel (Mail + Shop)
                    <select name="stornoregel_id" class="erp-select">
                        <option value="">– keine –</option>
                        <?php foreach ($wsRegeln as $r): if (!$r['aktiv'] && (int) $r['id'] !== (int) $wsVorgaben['stornoregel_id']) continue; ?>
                            <option value="<?= $r['id'] ?>" <?= (int) $r['id'] === (int) $wsVorgaben['stornoregel_id'] ? 'selected' : '' ?>><?= htmlspecialchars($r['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="form-label">Erinnerungsmail (Tage vorher, leer = keine)<input type="number" name="erinnerung_tage" class="erp-input" min="1" max="30" value="<?= htmlspecialchars((string) $wsVorgaben['erinnerung_tage']) ?>"></label>
                <label class="form-label" style="grid-column:1 / -1">Bitte mitbringen (kommt in Mail + Shop)<input type="text" name="hinweis_mitbringen" class="erp-input" maxlength="500" value="<?= htmlspecialchars((string) $wsVorgaben['hinweis_mitbringen']) ?>" placeholder="z. B. Häkelnadel 4"></label>
            </div>
            <div style="margin-top:10px;display:flex;gap:8px">
                <button type="submit" class="btn btn-primary btn-sm">Speichern</button>
                <button type="button" class="btn btn-secondary btn-sm" onclick="wsVorgabenUmschalten()">Abbrechen</button>
                <a href="<?= BASE_PATH ?>/workshops/orte.php" class="btn btn-secondary btn-sm" style="margin-left:auto">📍 Kursorte verwalten</a>
                <a href="<?= BASE_PATH ?>/workshops/stornoregeln.php" class="btn btn-secondary btn-sm">↩ Stornoregeln</a>
            </div>
        </form>
    </div>

    <!-- Kalender -->
    <div class="card" style="margin-bottom:16px">
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px">
            <button type="button" class="btn btn-secondary btn-sm" onclick="wsMonat(-1)">◀</button>
            <strong id="ws-monat-titel" style="min-width:140px;text-align:center;font-size:15px"></strong>
            <button type="button" class="btn btn-secondary btn-sm" onclick="wsMonat(1)">▶</button>
            <button type="button" class="btn btn-secondary btn-sm" onclick="wsMonat(0)">Heute</button>
            <span style="margin-left:auto;display:flex;gap:8px">
                <button type="button" class="btn btn-primary btn-sm" onclick="wsTerminNeu()">+ Termin</button>
                <button type="button" class="btn btn-secondary btn-sm" onclick="wsTerminNeu(null, true)">+ Serie …</button>
            </span>
        </div>
        <div id="ws-kalender"></div>
        <div style="font-size:11px;color:var(--color-text-muted);margin-top:6px">
            Grün = findet statt · Orange = Mindestzahl noch nicht erreicht · Rot = ausgebucht · Grau = vorbei/abgesagt · gestrichelt = weiterer Teil eines mehrtägigen Kurses · Klick auf einen Tag legt dort einen Termin an
        </div>
    </div>

    <!-- Liste -->
    <div class="card">
        <div class="form-section-header" style="display:flex;justify-content:space-between;align-items:center">
            <span>Termine</span>
            <label style="font-size:12px;font-weight:normal;display:flex;gap:6px;align-items:center">
                <input type="checkbox" id="ws-vergangene" onchange="wsListe()"> vergangene und abgesagte anzeigen
            </label>
        </div>
        <table class="erp-table" style="width:100%">
            <thead><tr><th>Termin</th><th>Ort</th><th>Leitung</th><th style="text-align:right">Belegt</th><th>Status</th><th></th></tr></thead>
            <tbody id="ws-liste"></tbody>
        </table>
        <div style="margin-top:8px"><a href="<?= BASE_PATH ?>/workshops/planung.php?workshop=<?= $id ?>">→ Teilnehmer und Planung</a></div>
    </div>
</div>

<!-- Modal Termin -->
<div id="ws-backdrop" class="modal-backdrop" onclick="wsModalSchliessen()">
    <div class="modal" style="width:560px;max-height:90vh;overflow-y:auto" onclick="event.stopPropagation()">
        <div class="modal-header" id="ws-modal-titel">Termin</div>
        <form id="ws-termin-form" onsubmit="return wsTerminSpeichern(event)">
            <input type="hidden" name="vater_id" value="<?= $id ?>">
            <input type="hidden" name="termin_id" value="">
            <div style="font-size:11px;font-weight:700;color:var(--color-text-muted);letter-spacing:.5px;margin:4px 0 6px">WANN (EIN ODER MEHRERE TEILE)</div>
            <div id="ws-einheiten"></div>
            <a href="#" onclick="wsEinheitZeile();return false" style="font-size:12px">+ weiteren Teil hinzufügen (mehrtägiger Kurs)</a>

            <div id="ws-serie" style="display:none;margin-top:10px;padding:8px 10px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:6px;font-size:13px">
                <strong>Serie:</strong> insgesamt
                <input type="number" name="serie_anzahl" class="erp-input" min="1" max="52" value="6" style="width:64px;display:inline-block"> Termine,
                alle <input type="number" name="serie_abstand" class="erp-input" min="1" max="365" value="7" style="width:64px;display:inline-block"> Tage
            </div>

            <div style="font-size:11px;font-weight:700;color:var(--color-text-muted);letter-spacing:.5px;margin:14px 0 6px">PLÄTZE + BUCHUNG</div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px 14px">
                <label class="form-label">Plätze<input type="number" name="plaetze_max" class="erp-input" min="1" max="999" required></label>
                <label class="form-label">Mindestzahl (leer = keine)<input type="number" name="plaetze_min" class="erp-input" min="1" max="999"></label>
                <label class="form-label">Buchungsschluss (leer = bis Beginn)
                    <span style="display:flex;gap:4px">
                        <input type="number" name="buchungsschluss_wert" class="erp-input" min="0" style="width:80px">
                        <select name="buchungsschluss_einheit" class="erp-select"><option value="tage">Tage vorher</option><option value="stunden">Stunden vorher</option></select>
                    </span>
                </label>
                <label class="form-label">Kursort
                    <select name="ort_id" class="erp-select">
                        <option value="">–</option>
                        <?php foreach ($wsOrte as $o): ?><option value="<?= $o['id'] ?>"><?= htmlspecialchars($o['name']) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="form-label">Stornoregel
                    <select name="stornoregel_id" class="erp-select">
                        <option value="">wie am Workshop (<?= htmlspecialchars($wsRegelName($wsVorgaben['stornoregel_id'])) ?>)</option>
                        <?php foreach ($wsRegeln as $r): ?><option value="<?= $r['id'] ?>"><?= htmlspecialchars($r['name']) ?><?= $r['aktiv'] ? '' : ' (inaktiv)' ?></option><?php endforeach; ?>
                    </select>
                </label>
            </div>

            <div style="font-size:11px;font-weight:700;color:var(--color-text-muted);letter-spacing:.5px;margin:14px 0 6px">KURSLEITUNG</div>
            <div style="display:flex;flex-direction:column;gap:6px;font-size:13px">
                <label><input type="radio" name="leitung_art" value="eigen" onchange="wsLeitungAnzeigen()"> Eigene Leitung
                    <select name="leitung_benutzer_id" class="erp-select" style="margin-left:6px">
                        <option value="">–</option>
                        <?php foreach ($wsBenutzer as $b): ?><option value="<?= $b['id'] ?>"><?= htmlspecialchars($b['formularname']) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label><input type="radio" name="leitung_art" value="gast_honorar" onchange="wsLeitungAnzeigen()"> Gast-Kursleitung – <strong>wir verkaufen</strong>, Kursleitung bekommt Honorar</label>
                <div id="ws-honorar" style="margin-left:22px;display:flex;gap:6px;align-items:center;flex-wrap:wrap">
                    <input type="text" name="leitung_name" class="erp-input" placeholder="Name der Kursleitung" style="width:200px">
                    Honorar <input type="text" name="honorar_betrag" class="erp-input" placeholder="0,00" style="width:80px"> €
                    <select name="honorar_je" class="erp-select"><option value="termin">pro Termin</option><option value="teilnehmer">pro Teilnehmer</option></select>
                </div>
                <label><input type="radio" name="leitung_art" value="gast_partner" onchange="wsLeitungAnzeigen()" <?= $wsPartner ? '' : 'disabled' ?>>
                    Gast-Kursleitung <strong>auf eigene Rechnung</strong> (wir kassieren nur für sie – Partner-Modul)
                    <?= $wsPartner ? '' : '<span style="color:var(--color-text-muted)">– zuerst einen Partner mit Verkaufsart „Fremdrechnung“ anlegen</span>' ?></label>
                <div id="ws-partner" style="margin-left:22px">
                    <select name="leitung_partner_id" class="erp-select">
                        <option value="">– Partner wählen –</option>
                        <?php foreach ($wsPartner as $p): ?><option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?></option><?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div style="font-size:11px;font-weight:700;color:var(--color-text-muted);letter-spacing:.5px;margin:14px 0 6px">HINWEIS FÜR DIESEN TERMIN (MAIL + SHOP)</div>
            <input type="text" name="hinweis" class="erp-input" maxlength="500" placeholder="z. B. Eingang über den Hof" style="width:100%">

            <div id="ws-modal-fehler" class="error-banner" style="display:none;margin:10px 0 0"></div>
            <div style="display:flex;gap:8px;margin-top:16px;align-items:center">
                <button type="button" id="ws-btn-loeschen" class="btn btn-danger btn-sm" onclick="wsTerminLoeschen()">🗑 Löschen</button>
                <button type="button" id="ws-btn-absagen" class="btn btn-secondary btn-sm" style="color:var(--color-danger)" onclick="wsTerminAbsagen()">✗ Termin absagen</button>
                <button type="button" id="ws-btn-reaktivieren" class="btn btn-secondary btn-sm" onclick="wsTerminReaktivieren()">↺ wieder aufnehmen</button>
                <span style="margin-left:auto"></span>
                <button type="button" class="btn btn-secondary btn-sm" onclick="wsModalSchliessen()">Abbrechen</button>
                <button type="submit" class="btn btn-primary btn-sm">Speichern</button>
            </div>
        </form>
    </div>
</div>

<script>
window.WS_TERMINE  = <?= json_encode($wsTermineJs, JSON_UNESCAPED_UNICODE) ?>;
window.WS_VORGABEN = <?= json_encode([
    'plaetze_max' => (int) $wsVorgaben['plaetze_max'],
    'plaetze_min' => $wsVorgaben['plaetze_min'] !== null ? (int) $wsVorgaben['plaetze_min'] : null,
    'buchungsschluss_stunden' => $wsBsStunden !== null ? (int) $wsBsStunden : null,
    'ort_id' => $wsVorgaben['ort_id'] !== null ? (int) $wsVorgaben['ort_id'] : null,
    'beginn_zeit' => $wsVorgaben['beginn_zeit'] ? substr($wsVorgaben['beginn_zeit'], 0, 5) : '10:00',
    'dauer_minuten' => $wsVorgaben['dauer_minuten'] !== null ? (int) $wsVorgaben['dauer_minuten'] : 180,
]) ?>;
</script>
<script src="<?= BASE_PATH ?>/js/workshop_termine.js?v=<?= filemtime(__DIR__ . '/../js/workshop_termine.js') ?>"></script>
