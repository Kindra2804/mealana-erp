<?php
require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../../src/core/Database.php';

$db   = Database::getInstance();
$modus = $_GET['modus'] ?? (isset($_GET['pickliste_id']) ? 'pickliste' : 'auftrag');

// ─── Auftrag/Aufträge laden ───────────────────────────────────────────────────

$auftraege = [];

if ($modus === 'pickliste_nr') {
    $plNr = trim($_GET['pickliste_nr'] ?? '');
    $pl   = $db->prepare("SELECT * FROM picklisten WHERE nummer = ?")->execute([$plNr])
        ? $db->prepare("SELECT * FROM picklisten WHERE nummer = ?") : null;
    $stmt = $db->prepare("SELECT * FROM picklisten WHERE nummer = ?");
    $stmt->execute([$plNr]);
    $pickliste = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$pickliste) {
        $_SESSION['fehler'] = "Pickliste '{$plNr}' nicht gefunden.";
        header('Location: index.php');
        exit;
    }
    $modus = 'pickliste';
    $_GET['pickliste_id'] = $pickliste['id'];
}

if ($modus === 'pickliste') {
    $picklisteId = (int)($_GET['pickliste_id'] ?? 0);
    $stmt = $db->prepare("SELECT * FROM picklisten WHERE id = ?");
    $stmt->execute([$picklisteId]);
    $pickliste = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$pickliste) {
        $_SESSION['fehler'] = 'Pickliste nicht gefunden.';
        header('Location: index.php');
        exit;
    }
    $ids = $db->prepare("SELECT auftrag_id FROM pickliste_auftraege WHERE pickliste_id = ?");
    $ids->execute([$picklisteId]);
    $auftragIds = $ids->fetchAll(PDO::FETCH_COLUMN);
    if (empty($auftragIds)) {
        $_SESSION['fehler'] = 'Pickliste hat keine Aufträge.';
        header('Location: index.php');
        exit;
    }
    $in = implode(',', array_map('intval', $auftragIds));
    $auftraege = $db->query("SELECT * FROM auftraege WHERE id IN ({$in}) ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    // Widerruf aus dem Shop (Migration 227): diese Aufträge der Pickliste überspringen
    $widerrufNr = array_column(array_filter($auftraege, fn($a) => !empty($a['widerruf_status'])), 'auftrag_nr');
    $auftraege  = array_values(array_filter($auftraege, fn($a) => empty($a['widerruf_status'])));
    if (empty($auftraege)) {
        $_SESSION['fehler'] = 'Widerruf beantragt, nicht packen: ' . implode(', ', $widerrufNr);
        header('Location: index.php');
        exit;
    }
} else {
    // Einzelner Auftrag
    if (!empty($_GET['auftrag_id'])) {
        $aId = (int)$_GET['auftrag_id'];
    } else {
        $nr   = trim($_GET['auftrag_nr'] ?? '');
        $stmt = $db->prepare("SELECT id FROM auftraege WHERE auftrag_nr = ?");
        $stmt->execute([$nr]);
        $row  = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $_SESSION['fehler'] = "Auftrag '{$nr}' nicht gefunden.";
            header('Location: index.php');
            exit;
        }
        $aId = (int)$row['id'];
    }
    $stmt = $db->prepare("SELECT * FROM auftraege WHERE id = ?");
    $stmt->execute([$aId]);
    $auftrag = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$auftrag) {
        $_SESSION['fehler'] = 'Auftrag nicht gefunden.';
        header('Location: index.php');
        exit;
    }
    // Widerruf aus dem Shop (Migration 227): nicht packen, bis im Auftrag entschieden ist
    if (!empty($auftrag['widerruf_status'])) {
        $_SESSION['fehler'] = "Auftrag {$auftrag['auftrag_nr']}: Widerruf beantragt — nicht packen. Bitte im Auftrag klären.";
        header('Location: index.php');
        exit;
    }
    // Dropshipping: der Lieferant schickt direkt an den Kunden — hier nichts zu packen
    $dsStmt = $db->prepare("SELECT 1 FROM bestellungen WHERE auftrag_id = ? AND typ = 'dropshipping' AND status <> 'storniert' LIMIT 1");
    $dsStmt->execute([$aId]);
    if ($dsStmt->fetchColumn()) {
        $_SESSION['fehler'] = "Auftrag {$auftrag['auftrag_nr']} geht per Dropshipping — der Lieferant verschickt, Versand im Auftrag eintragen.";
        header('Location: index.php');
        exit;
    }
    $auftraege = [$auftrag];

    // Pickliste automatisch erkennen, auch wenn der Auftrag über "Direkt verpacken"
    // statt über die Pickliste selbst aufgerufen wurde (Bugfix 2026-07-03: Picklisten
    // schlossen sich sonst nie, wenn ihr letzter Auftrag über diesen Weg abgeschlossen wurde).
    $plStmt = $db->prepare("
        SELECT pl.* FROM picklisten pl
        JOIN pickliste_auftraege pa ON pa.pickliste_id = pl.id
        WHERE pa.auftrag_id = ? AND pl.status IN ('offen','gedruckt')
        LIMIT 1
    ");
    $plStmt->execute([$aId]);
    $pickliste = $plStmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

// Nur den ersten Auftrag aktiv anzeigen (bei Pickliste: einer nach dem anderen)
$aktuellerAuftrag = $auftraege[0];
$auftragId        = (int)$aktuellerAuftrag['id'];

// Restbetrag offen (z.B. nach Umstellung Abholung → Versand kamen Versandkosten dazu):
// vor dem Versand nachfragen -- Babsi entscheidet, ob erst nach Zahlung verschickt wird.
// Rechnung/Nachnahme werden ohnehin erst nach dem Versand bezahlt -> keine Frage.
$restOffen = 0.0;
if (!in_array($aktuellerAuftrag['zahlungsart'], ['rechnung', 'nachnahme'], true)
    && in_array($aktuellerAuftrag['zahlungsstatus'], ['ausstehend', 'teilbezahlt'], true)) {
    $ro = $db->prepare("
        SELECT a.bruttobetrag - a.gutschein_betrag
             - (SELECT COALESCE(SUM(z.betrag), 0) FROM auftrag_zahlungen z WHERE z.auftrag_id = a.id)
        FROM auftraege a WHERE a.id = ?
    ");
    $ro->execute([$auftragId]);
    $restOffen = max(0.0, round((float)$ro->fetchColumn(), 2));
}

// Positionen laden — nur noch offene Restmengen (menge - menge_geliefert)
$lagerId    = 1; // Packplatz bucht immer aus Standardlager
$positionen = $db->prepare("
    SELECT ap.*,
           ap.menge - COALESCE(ap.menge_geliefert, 0) AS menge,
           a.artikelnummer, a.name,
           a.gewicht_versand,
           (SELECT bezeichnung FROM lagerplaetze WHERE id = a.stammplatz_id)     AS stammplatz,
           (SELECT bezeichnung FROM lagerplaetze WHERE id = a.nachfuellplatz_id) AS nachfuellplatz,
           COALESCE(a.charge_pflicht, 0) AS charge_pflicht,
           (SELECT CONCAT('uploads/artikel/', ap.artikel_id, '/', bi.dateiname) FROM artikel_bilder bi
            WHERE bi.artikel_id = ap.artikel_id
            ORDER BY bi.position ASC LIMIT 1) AS bild_pfad,
           EXISTS (
               SELECT 1 FROM lagerbestand lb
               WHERE lb.artikel_id = ap.artikel_id AND lb.lager_id = {$lagerId}
                 AND lb.charge IS NOT NULL AND lb.bestand > 0
           ) AS hat_chargen
    FROM auftrag_positionen ap
    LEFT JOIN artikel a ON a.id = ap.artikel_id
    LEFT JOIN lagerplaetze lp_sort ON lp_sort.id = a.stammplatz_id
    WHERE ap.auftrag_id = ?
      AND ap.menge - COALESCE(ap.menge_geliefert, 0) > 0
    -- Laufweg wie auf der Pickliste: nach Stammplatz, Positionen ohne Platz am Ende
    ORDER BY (lp_sort.id IS NULL), lp_sort.lager_id, lp_sort.sortierung, ap.sort_order, ap.id
");
$positionen->execute([$auftragId]);
$positionen = $positionen->fetchAll(PDO::FETCH_ASSOC);

// Lieferadresse dekodieren
$lieferAdr = !empty($aktuellerAuftrag['lieferadresse_snapshot'])
    ? json_decode($aktuellerAuftrag['lieferadresse_snapshot'], true)
    : json_decode($aktuellerAuftrag['kunden_snapshot'] ?? '{}', true);

// Berechnetes Gesamtgewicht
$gewichtBerechnet = 0;
foreach ($positionen as $pos) {
    $gewichtBerechnet += (float)($pos['gewicht_versand'] ?? 0) * (float)$pos['menge'];
}
$gewichtBerechnet = round($gewichtBerechnet, 3);

// Verpackungen (Migration 280): Abfrage beim Abschließen, nur wenn eingeschaltet
require_once __DIR__ . '/../../../src/modules/verpackung/VerpackungService.php';
$vpListe   = VerpackungService::aktiv() ? (new VerpackungService())->alle(true) : [];
$vpPflicht = VerpackungService::pflicht() && $vpListe;

// Picklisten-Kontext für Navigations-Button
$picklisteParam = $pickliste ? '?pickliste_id=' . $pickliste['id'] : '';

$pageTitle = 'Verpacken: ' . $aktuellerAuftrag['auftrag_nr'];
$backUrl   = BASE_PATH . '/packplatz/warenausgang/index.php';
$headerSub = 'Warenausgang › ' . $aktuellerAuftrag['auftrag_nr'];
require_once __DIR__ . '/../shell_top.php';
?>

<div style="display:grid;grid-template-columns:1fr 320px;gap:16px;align-items:start">

    <!-- LINKE SEITE: Scan + Tabelle -->
    <div>

        <!-- Scan-Bar -->
        <div class="pp-scan-bar">
            <div>
                <div class="pp-scan-label">Vorwahl</div>
                <input type="number" id="vorwahl" class="pp-vorwahl" value="1" min="1" max="99">
            </div>
            <div style="flex:1">
                <div class="pp-scan-label">EAN / Artikelnummer scannen</div>
                <input type="text" id="scan-field" class="pp-scan-input" style="width:100%"
                    placeholder="Barcode scannen ..."
                    autocomplete="off" autofocus>
            </div>
            <div id="scan-bild-box">
                <div class="pp-scan-bild-placeholder">📷</div>
            </div>
        </div>

        <!-- Positions-Tabelle -->
        <div style="background:#16213e;border-radius:10px;overflow:hidden">
            <table class="pp-table" id="pos-tabelle">
                <thead>
                    <tr>
                        <th style="width:100px">Art.-Nr.</th>
                        <th>Bezeichnung</th>
                        <th style="width:140px">EAN</th>
                        <th style="width:120px;text-align:center">Gescannt / Ges.</th>
                        <th style="width:50px"></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($positionen as $i => $pos): ?>
                    <tr id="pos-row-<?= $i ?>" data-idx="<?= $i ?>"
                        data-ean="<?= htmlspecialchars($pos['ean'] ?? '') ?>"
                        data-artnr="<?= htmlspecialchars($pos['artikelnummer'] ?? '') ?>"
                        data-gesamt="<?= (int)$pos['menge'] ?>"
                        data-gescannt="0"
                        data-bild="<?= htmlspecialchars($pos['bild_pfad'] ?? '') ?>"
                        data-name="<?= htmlspecialchars($pos['name'] ?? $pos['bezeichnung_snapshot'] ?? '') ?>">
                        <td style="font-size:13px;font-family:monospace"><?= htmlspecialchars($pos['artikelnummer'] ?? '—') ?></td>
                        <td>
                            <div style="font-weight:600"><?= htmlspecialchars($pos['name'] ?? $pos['bezeichnung_snapshot'] ?? '—') ?></div>
                            <?php if (!empty($pos['stammplatz']) || !empty($pos['nachfuellplatz'])): ?>
                                <div style="font-size:12px;color:#1e40af;font-family:monospace">📍 <?= htmlspecialchars($pos['stammplatz'] ?? '—') ?><?= !empty($pos['nachfuellplatz']) ? ' <span style="color:#64748b">· Nachfüller ' . htmlspecialchars($pos['nachfuellplatz']) . '</span>' : '' ?></div>
                            <?php endif; ?>
                            <?php if (empty($pos['ean'])): ?>
                                <div style="font-size:11px;color:#e94560;margin-top:2px;cursor:pointer" onclick="event.stopPropagation();eanNacherfassenOeffnen(<?= $i ?>)" title="Doppelklick oder hier klicken zum Nachtragen">⚠ Kein EAN — nachtragen</div>
                            <?php endif; ?>
                        </td>
                        <td id="ean-zelle-<?= $i ?>" style="font-family:monospace;font-size:13px;color:#aaa;<?= empty($pos['ean']) ? 'cursor:pointer' : '' ?>"
                            <?= empty($pos['ean']) ? 'ondblclick="eanNacherfassenOeffnen(' . $i . ')" title="Doppelklick zum EAN nachtragen"' : '' ?>>
                            <?= htmlspecialchars($pos['ean'] ?? '—') ?>
                        </td>
                        <td style="text-align:center">
                            <span class="pp-menge-cell">
                                <span id="gescannt-<?= $i ?>">0</span> / <?= (int)$pos['menge'] ?>
                            </span>
                        </td>
                        <td>
                            <button type="button" class="pp-btn pp-btn-secondary"
                                style="padding:5px 10px;font-size:14px"
                                onclick="manuellesPlus(<?= $i ?>)" title="Manuell +1">+</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Bottom-Bar -->
        <div style="display:flex;justify-content:space-between;align-items:center;margin-top:16px;padding:16px;background:#16213e;border-radius:10px">
            <?php if ($aktuellerAuftrag['lieferart'] !== 'abholung'): ?>
            <button type="button" class="pp-btn pp-btn-warning" onclick="teillieferung()" id="btn-teillieferung">
                Teillieferung
            </button>
            <?php else: ?>
            <div></div>
            <?php endif; ?>
            <button type="button" class="pp-btn pp-btn-success" id="btn-verpacken" disabled
                    data-lieferart="<?= htmlspecialchars($aktuellerAuftrag['lieferart']) ?>"
                    onclick="verpackenStarten(this.dataset.lieferart)">
                <?= $aktuellerAuftrag['lieferart'] === 'abholung' ? '✓ Bereit zur Abholung' : '✓ Verpacken' ?>
            </button>
        </div>

    </div>

    <!-- RECHTE SEITE: Auftrags-Info -->
    <div>
        <div class="pp-auftrag-info">
            <div style="font-size:15px;font-weight:700;margin-bottom:10px;color:#e94560">
                <?= htmlspecialchars($aktuellerAuftrag['auftrag_nr']) ?>
            </div>
            <div>📅 <?= date('d.m.Y', strtotime($aktuellerAuftrag['erstellt_am'])) ?></div>
            <div>💳 <?= htmlspecialchars($aktuellerAuftrag['zahlungsart']) ?>
                — <?= htmlspecialchars($aktuellerAuftrag['zahlungsstatus']) ?>
            </div>
            <?php if ($restOffen > 0): ?>
                <div style="margin:6px 0;padding:6px 10px;background:#0f2a4a;border:1px solid #2563eb;border-radius:6px;color:#93c5fd;font-weight:600">
                    <span style="display:inline-block;width:18px;height:18px;line-height:18px;border-radius:50%;background:#2563eb;color:#fff;text-align:center">!</span>
                    Restbetrag offen: € <?= number_format($restOffen, 2, ',', '.') ?>
                </div>
            <?php endif; ?>
            <div>🚚 <?= htmlspecialchars($aktuellerAuftrag['lieferart']) ?></div>
            <?php if ($lieferAdr): ?>
                <div style="margin-top:10px;border-top:1px solid #0f3460;padding-top:10px">
                    <strong><?= htmlspecialchars(trim(($lieferAdr['vorname'] ?? '') . ' ' . ($lieferAdr['nachname'] ?? ''))) ?></strong><br>
                    <?php if (!empty($lieferAdr['firma'])): ?><?= htmlspecialchars($lieferAdr['firma']) ?><br><?php endif; ?>
                    <?= htmlspecialchars(($lieferAdr['strasse'] ?? '') . ' ' . ($lieferAdr['hausnummer'] ?? '')) ?><br>
                    <?= htmlspecialchars(($lieferAdr['plz'] ?? '') . ' ' . ($lieferAdr['ort'] ?? '')) ?><br>
                    <?= htmlspecialchars($lieferAdr['land'] ?? '') ?>
                </div>
            <?php endif; ?>
            <?php if (!empty($aktuellerAuftrag['notiz_versand'])): ?>
                <div style="margin-top:10px;border-top:1px solid #0f3460;padding-top:10px;color:#f39c12">
                    ⚠ <?= htmlspecialchars($aktuellerAuftrag['notiz_versand']) ?>
                </div>
            <?php endif; ?>
            <?php if (!empty($aktuellerAuftrag['notiz_intern'])): ?>
                <div style="margin-top:6px;font-size:12px;color:#888">
                    Intern: <?= htmlspecialchars($aktuellerAuftrag['notiz_intern']) ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($pickliste && count($auftraege) > 1): ?>
            <div style="margin-top:16px;padding:12px 16px;background:#16213e;border-radius:8px">
                <div style="font-size:12px;color:#aaa;margin-bottom:8px">Pickliste <?= htmlspecialchars($pickliste['nummer']) ?></div>
                <?php foreach ($auftraege as $i => $a): ?>
                    <div style="font-size:13px;padding:4px 0;color:<?= $a['id'] === $auftragId ? '#e94560' : '#aaa' ?>;font-weight:<?= $a['id'] === $auftragId ? '700' : '400' ?>">
                        <?= $i === 0 ? '▶ ' : '' ?><?= htmlspecialchars($a['auftrag_nr']) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

</div>

<!-- OVERLAY: Verpacken (Gewicht + Tracking) -->
<div class="pp-overlay" id="overlay-verpacken">
    <div class="pp-overlay-box" style="min-width:480px">
        <div class="pp-overlay-titel">📦 Paket fertig</div>

        <div style="margin-bottom:20px">
            <label style="display:block;font-size:13px;color:#aaa;margin-bottom:6px">Gewicht (kg) — bitte Paket wiegen:</label>
            <input type="number" id="overlay-gewicht" class="pp-overlay-input"
                value="<?= $gewichtBerechnet ?>"
                step="0.001" min="0.001" style="margin-bottom:0">
            <div style="font-size:11px;color:#555;margin-top:4px">
                Berechnet aus Artikelgewichten: <?= $gewichtBerechnet ?> kg
            </div>
        </div>

        <?php if ($vpListe) { $vpPraefix = 'vp'; require __DIR__ . '/_verpackung_auswahl.php'; } ?>

        <div style="margin-bottom:16px">
            <label style="display:block;font-size:13px;color:#aaa;margin-bottom:6px">Versanddienstleister:</label>
            <select id="overlay-dl" class="pp-overlay-input" style="cursor:pointer">
                <option value="post_at" selected>🇦🇹 Österreichische Post (PLC)</option>
                <option value="dhl">DHL</option>
                <option value="dpd">DPD</option>
                <option value="gls">GLS</option>
                <option value="manuell">✋ Manuell (kein PLC)</option>
            </select>
        </div>

        <div>
            <label style="display:block;font-size:13px;color:#aaa;margin-bottom:6px">Trackingnummer scannen:</label>
            <input type="text" id="overlay-tracking" class="pp-overlay-input"
                placeholder="Barcode vom Label scannen ..."
                autocomplete="off">
        </div>

        <div style="display:flex;gap:12px;justify-content:center;margin-top:24px">
            <button class="pp-btn pp-btn-secondary" onclick="overlaySchliessen()">Abbrechen</button>
            <button class="pp-btn pp-btn-success" id="btn-tracking-ok" onclick="verpackenAbschliessen(false)" disabled>
                ✓ Abschließen
            </button>
        </div>
    </div>
</div>

<!-- OVERLAY: Teillieferung -->
<div class="pp-overlay" id="overlay-teillieferung">
    <div class="pp-overlay-box" style="min-width:480px">
        <div class="pp-overlay-titel">📦 Teillieferung</div>
        <div style="color:#aaa;font-size:14px;margin-bottom:20px">
            Nur die gescannten Positionen werden jetzt versendet.<br>
            Fehlende Artikel bleiben im Auftrag und kommen erneut auf die Pickliste.
        </div>
        <?php if ($vpListe) { $vpPraefix = 'vptl'; require __DIR__ . '/_verpackung_auswahl.php'; } ?>
        <div>
            <label style="display:block;font-size:13px;color:#aaa;margin-bottom:6px">Gewicht (kg):</label>
            <input type="number" id="overlay-tl-gewicht" class="pp-overlay-input"
                value="<?= $gewichtBerechnet ?>" step="0.001" min="0.001" style="margin-bottom:16px">
            <label style="display:block;font-size:13px;color:#aaa;margin-bottom:6px">Versanddienstleister:</label>
            <select id="overlay-tl-dl" class="pp-overlay-input" style="cursor:pointer;margin-bottom:16px">
                <option value="post_at" selected>🇦🇹 Österreichische Post (PLC)</option>
                <option value="dhl">DHL</option>
                <option value="dpd">DPD</option>
                <option value="gls">GLS</option>
                <option value="manuell">✋ Manuell (kein PLC)</option>
            </select>
            <label style="display:block;font-size:13px;color:#aaa;margin-bottom:6px">Trackingnummer scannen:</label>
            <input type="text" id="overlay-tl-tracking" class="pp-overlay-input"
                placeholder="Barcode vom Label scannen ..." autocomplete="off">
        </div>
        <div style="display:flex;gap:12px;justify-content:center;margin-top:24px">
            <button class="pp-btn pp-btn-secondary" onclick="document.getElementById('overlay-teillieferung').classList.remove('aktiv')">Abbrechen</button>
            <button class="pp-btn pp-btn-warning" id="btn-tl-ok" onclick="verpackenAbschliessen(true)" disabled>
                Teillieferung abschließen
            </button>
        </div>
    </div>
</div>

<!-- OVERLAY: Charge-Auswahl -->
<div class="pp-overlay" id="overlay-charge">
    <div class="pp-overlay-box" style="min-width:520px;max-width:640px">
        <div class="pp-overlay-titel" id="charge-popup-titel">Charge auswählen</div>
        <div id="charge-popup-body" style="max-height:360px;overflow-y:auto;margin-bottom:16px"></div>
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;padding:10px 0;border-top:1px solid #0f3460">
            <span style="color:#aaa;font-size:13px">Benötigt: <strong id="charge-popup-benoetigt">0</strong></span>
            <span style="font-size:14px">Gewählt: <strong id="charge-popup-gewaehlt" style="color:#00b4d8">0</strong></span>
        </div>
        <div style="display:flex;gap:12px;justify-content:center">
            <button class="pp-btn pp-btn-secondary" onclick="chargeAbbrechen()">Abbrechen</button>
            <button class="pp-btn pp-btn-success" id="btn-charge-ok" onclick="chargeBestaetigen()" disabled>
                ✓ Bestätigen
            </button>
        </div>
    </div>
</div>

<!-- OVERLAY: EAN nacherfassen -->
<div class="pp-overlay" id="overlay-ean">
    <div class="pp-overlay-box" style="min-width:360px">
        <div class="pp-overlay-titel">🏷 EAN nachtragen</div>
        <div id="ean-overlay-artikelname" style="color:#aaa;font-size:13px;margin-bottom:14px"></div>
        <input type="text" id="ean-overlay-input" class="pp-overlay-input" style="width:100%;font-size:20px;text-align:center;letter-spacing:2px"
            placeholder="EAN scannen / eingeben" autocomplete="off">
        <div id="ean-overlay-fehler" style="color:#ef5350;font-size:13px;margin-top:10px;display:none"></div>
        <div style="display:flex;gap:12px;justify-content:center;margin-top:20px">
            <button class="pp-btn pp-btn-secondary" onclick="eanNacherfassenSchliessen()">Abbrechen</button>
            <button class="pp-btn pp-btn-success" onclick="eanNacherfassenSpeichern()">✓ Speichern</button>
        </div>
    </div>
</div>

<!-- OVERLAY: Abholung -->
<div class="pp-overlay" id="overlay-abholung">
    <div class="pp-overlay-box" style="min-width:400px">
        <div class="pp-overlay-titel">🏪 Bereit zur Abholung</div>
        <div style="color:#aaa;font-size:14px;margin-bottom:20px;line-height:1.6">
            Alle Artikel wurden kommissioniert und sind bereit.<br>
            Der Abholzettel wird erstellt und eine Benachrichtigung an den Kunden gesendet.
        </div>
        <div style="display:flex;gap:12px;justify-content:center;margin-top:24px">
            <button class="pp-btn pp-btn-secondary" onclick="overlaySchliessen()">Abbrechen</button>
            <button class="pp-btn pp-btn-success" onclick="abholungAbschliessen()">✓ Abschließen</button>
        </div>
    </div>
</div>

<script>
const POSITIONEN = <?= json_encode(array_map(fn($p, $i) => [
    'idx'          => $i,
    'ean'          => $p['ean'] ?? '',
    'artnr'        => $p['artikelnummer'] ?? '',
    'gesamt'       => (int)$p['menge'],
    'name'         => $p['name'] ?? $p['bezeichnung_snapshot'] ?? '',
    'bild'         => $p['bild_pfad'] ?? '',
    'artikel_id'   => (int)$p['artikel_id'],
    'charge_pflicht' => (bool)$p['charge_pflicht'],
    'hat_chargen'  => (bool)$p['hat_chargen'],
], $positionen, array_keys($positionen))) ?>;
const LAGER_ID = <?= $lagerId ?>;
const AUFTRAG_ID    = <?= $auftragId ?>;
const REST_OFFEN    = <?= json_encode($restOffen) ?>; // > 0 -> "wirklich versenden?"
const PICKLISTE_ID  = <?= $pickliste ? $pickliste['id'] : 'null' ?>;
const IS_VERSAND    = <?= json_encode($aktuellerAuftrag['lieferart'] === 'versand') ?>;
const IS_ABHOLUNG   = <?= json_encode($aktuellerAuftrag['lieferart'] === 'abholung') ?>;
const VP_PFLICHT    = <?= json_encode((bool)$vpPflicht) ?>; // Verpackung muss gewählt sein (Migration 280)
</script>
<script src="<?= BASE_PATH ?>/js/packplatz_scan.js?v=<?= filemtime(__DIR__ . '/../../js/packplatz_scan.js') ?>"></script>

<?php require_once __DIR__ . '/../shell_bottom.php'; ?>
