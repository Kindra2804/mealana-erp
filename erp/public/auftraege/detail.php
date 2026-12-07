<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/auftraege/AuftragService.php';
require_once __DIR__ . '/../../src/modules/dokumente/DokumentService.php';
require_once __DIR__ . '/../../src/modules/konfigurator/KonfiguratorRepository.php';
require_once __DIR__ . '/../../src/modules/lager/AbholortService.php';
require_once __DIR__ . '/../../src/modules/shop/WiderrufService.php';

$id = (int)($_GET['id'] ?? 0);
if (!$id) {
    header('Location: ' . BASE_PATH . '/auftraege/liste.php');
    exit;
}

$service   = new AuftragService();
$auftrag   = $service->getById($id);
if (!$auftrag) {
    header('Location: ' . BASE_PATH . '/auftraege/liste.php');
    exit;
}

$positionen      = $service->getPositionen($id);
$konfigProPosition = (new KonfiguratorRepository())->findAuswahlFuerReferenzIds(
    'auftrag_positionen',
    array_column($positionen, 'id')
);
$statuslog       = $service->getStatuslog($id);
$dokumentService = new DokumentService();
$dokumente       = $dokumentService->getDokumente($id);
$vorhandeneRechnung = $dokumentService->getRechnung($id);

$db = Database::getInstance();

// Alle (Teil-)Rechnungen + ob es ausgelieferte, noch nicht verrechnete Ware gibt
$rechnungenStmt = $db->prepare("SELECT id, rechnung_nr, bruttobetrag, storniert, dateiname, erstellt_am FROM rechnungen WHERE auftrag_id = ? ORDER BY id");
$rechnungenStmt->execute([$id]);
$rechnungenAlle = $rechnungenStmt->fetchAll(PDO::FETCH_ASSOC);
require_once __DIR__ . '/../../src/modules/auftraege/AuftragAbschluss.php';
$abschlussKriterien = AuftragAbschluss::kriterien($id);
$preisanzeige = $db->query("SELECT wert FROM system_einstellungen WHERE schluessel = 'preisanzeige_auftrag'")->fetchColumn() ?: 'brutto';

$zahlungen   = $service->getZahlungen($id);
$summeBezahlt = array_sum(array_column($zahlungen, 'betrag'));

// Gutschein(e), die für diesen Auftrag ausgestellt wurden (z.B. Kasse-Retoure statt Bar) --
// gutscheine.auftrag_id_ursprung verlinkt bereits dorthin, keine eigene Repository-Methode nötig.
$ausgestellteGutscheine = $db->prepare("
    SELECT id, code, betrag, status, versendet_am, zustellung_am, kanal_line_item_id
    FROM gutscheine
    WHERE auftrag_id_ursprung = :id
    ORDER BY id DESC
");
$ausgestellteGutscheine->execute(['id' => $id]);
$ausgestellteGutscheine = $ausgestellteGutscheine->fetchAll(PDO::FETCH_ASSOC);
// Gekaufte (Shop-Gutscheinartikel, an eine Bestellzeile gebunden) vs. als Erstattung
// ausgestellte Gutscheine (Kasse-Retoure) -- beide hängen über auftrag_id_ursprung am Auftrag
$gekaufteGutscheine     = array_values(array_filter($ausgestellteGutscheine, fn($g) => !empty($g['kanal_line_item_id'])));
$ausgestellteGutscheine = array_values(array_filter($ausgestellteGutscheine, fn($g) => empty($g['kanal_line_item_id'])));

// Über die Kasse retournierte Positionen verkleinern den Auftrag effektiv — ohne das würde
// "Offen" nach einer Kasse-Retoure fälschlich einen Restbetrag zeigen, obwohl wirtschaftlich
// nichts mehr offen ist (Rückerstattung ist schon in $summeBezahlt als negativer Posten drin).
$retourGesamtbetrag = 0.0;
foreach ($positionen as $pos) {
    $retMenge = (int)($pos['menge_retourniert'] ?? 0);
    if ($retMenge <= 0) continue;
    $retourGesamtbetrag += Positionsrechnung::ausPosition($pos, $retMenge)['brutto'];
}
// Versendete, nicht erlassene Mahngebühren (Verkauf → Mahnwesen) sind zusätzlich zu zahlen
$mahngebuehrenStmt = $db->prepare("SELECT COALESCE(SUM(gebuehr), 0) FROM mahnungen WHERE auftrag_id = ? AND status = 'versendet' AND gebuehr_erlassen_am IS NULL");
$mahngebuehrenStmt->execute([$id]);
$mahngebuehren = (float)$mahngebuehrenStmt->fetchColumn();

$offenBetrag  = ((float)$auftrag['bruttobetrag'] - $retourGesamtbetrag) + $mahngebuehren - $summeBezahlt;
// Sobald es Belege gibt, zählt der Saldo aus Rechnungen/Bons − Korrekturen − Zahlungen
// (inkl. erstatteter Versandkosten). Vorher: Auftragsbetrag − retournierte Ware, was nach
// einer Stornorechnung mit Versand "überbezahlt 5,-" zeigte (Klicktest 2026-10-07).
$saldoAusBelegen = AuftragAbschluss::saldoAussagekraeftig($id);
// Retoure offen: was konkret fehlt (Korrektur, Einlagerung, Rückzahlung) -- Klicktest 2026-10-07
$retoureDetails  = $auftrag['lieferstatus'] === 'retoure_offen' ? AuftragAbschluss::retoureDetails($id) : null;
if ($saldoAusBelegen) {
    $offenBetrag = AuftragAbschluss::saldo($id);
}

$lieferungen = $db->prepare("
    SELECT al.id, al.tracking_nr, al.versanddienstleister, al.versand_datum, al.ist_teillieferung, al.bestellung_id,
           b.formularname AS benutzer
    FROM auftrag_lieferungen al
    LEFT JOIN benutzer b ON b.id = al.benutzer_id
    WHERE al.auftrag_id = ?
    ORDER BY al.versand_datum ASC
");
$lieferungen->execute([$id]);
$lieferungen = $lieferungen->fetchAll(PDO::FETCH_ASSOC);

// Positions-Split je Lieferung (Migration 141) — welche Menge/Charge ging in welche Teillieferung.
$lieferungPositionenNachLieferung = [];
if (!empty($lieferungen)) {
    $lpStmt = $db->prepare("
        SELECT alp.lieferung_id, alp.menge, alp.charge, p.bezeichnung
        FROM auftrag_lieferung_positionen alp
        JOIN auftrag_positionen p ON p.id = alp.auftrag_position_id
        WHERE alp.lieferung_id IN (" . implode(',', array_fill(0, count($lieferungen), '?')) . ")
        ORDER BY alp.id
    ");
    $lpStmt->execute(array_column($lieferungen, 'id'));
    foreach ($lpStmt->fetchAll(PDO::FETCH_ASSOC) as $lp) {
        $lieferungPositionenNachLieferung[$lp['lieferung_id']][] = $lp;
    }
}

// Offener Widerruf aus dem Shop: Antrag (widerrufene Artikel) live aus dem Shop holen
$widerrufAntrag = null; $widerrufFehler = null;
if (($auftrag['widerruf_status'] ?? null) === 'beantragt') {
    ['antrag' => $widerrufAntrag, 'fehler' => $widerrufFehler] = (new WiderrufService())->offenerAntrag((int)$auftrag['id']);
}

$erfolg = $_SESSION['erfolg'] ?? null;
$fehler = $_SESSION['fehler'] ?? [];
// Gerade erstelltes Dokument (Rechnung, Rechnungskorrektur, AB …): im neuen Tab öffnen
$dokumentOeffnen = $_SESSION['dokument_oeffnen'] ?? null;
unset($_SESSION['erfolg'], $_SESSION['fehler'], $_SESSION['dokument_oeffnen']);

$zahlungsLabels = [
    'ausstehend'  => ['label' => 'Ausstehend',  'class' => 'chip-auslauf'],
    'bezahlt'     => ['label' => 'Bezahlt',      'class' => 'chip-aktiv'],
    'teilbezahlt' => ['label' => 'Teilbezahlt',  'class' => 'chip-auslauf'],
    'erstattet'   => ['label' => 'Erstattet',    'class' => 'chip-inaktiv'],
    'storniert'   => ['label' => 'Storniert',    'class' => 'chip-inaktiv'],
];
$lieferLabels = [
    'neu'             => ['label' => 'Neu',             'class' => 'chip-aktiv'],
    'in_bearbeitung'  => ['label' => 'In Bearbeitung',  'class' => 'chip-auslauf'],
    'versandbereit'   => ['label' => 'Versandbereit',   'class' => 'chip-auslauf'],
    'teilgeliefert'   => ['label' => 'Teilgeliefert',   'class' => 'chip-auslauf'],
    'zurueckgestellt' => ['label' => 'Zurückgestellt',  'class' => 'chip-inaktiv'],
    'versendet'       => ['label' => 'Versendet',       'class' => 'chip-aktiv'],
    'abgeschlossen'   => ['label' => 'Abgeschlossen',   'class' => 'chip-inaktiv'],
    'retoure_offen'   => ['label' => 'Retoure offen',   'class' => 'chip-auslauf'],
    'storniert'       => ['label' => 'Storniert',       'class' => 'chip-inaktiv'],
    'kommissioniert'  => ['label' => 'Kommissioniert',  'class' => 'chip-auslauf'],
    'abholbereit'     => ['label' => 'Abholbereit',     'class' => 'chip-aktiv'],
];
$kanalLabels = [
    'woocommerce' => ['label' => 'WooCommerce', 'class' => 'chip-aktiv'],
    'manuell'     => ['label' => 'Manuell',     'class' => 'chip-auslauf'],
    'kasse'       => ['label' => 'Kasse',        'class' => 'chip-inaktiv'],
    'jtl_archiv'  => ['label' => 'Archiv',       'class' => 'chip-inaktiv'],
    'haendler'    => ['label' => 'Händler',      'class' => 'chip-auslauf'],
];

$zl  = $zahlungsLabels[$auftrag['zahlungsstatus']] ?? ['label' => $auftrag['zahlungsstatus'], 'class' => ''];
$ll  = $lieferLabels[$auftrag['lieferstatus']]     ?? ['label' => $auftrag['lieferstatus'],   'class' => ''];
$kl  = $kanalLabels[$auftrag['kanal']]             ?? ['label' => $auftrag['kanal'],          'class' => ''];
if ($auftrag['kanal'] === 'woocommerce' && !empty($auftrag['shop_name'])) {
    $kl = ['label' => $auftrag['shop_name'], 'class' => $kl['class']];
}

$istStorniert = in_array($auftrag['lieferstatus'], ['storniert']);
$sperrZustände = ['versendet', 'abgeschlossen', 'storniert', 'retoure_offen'];

// Kassen-Auftrag: eigene Logik, keine normalen Dokumente erlaubt
$istKasse  = ($auftrag['kanal'] === 'kasse');
$kasseBon  = null;
if ($istKasse) {
    $stmtBon = $db->prepare("SELECT id, bon_nr FROM kassen_bons WHERE auftrag_id = :aid AND typ='verkauf' LIMIT 1");
    $stmtBon->execute([':aid' => $id]);
    $kasseBon = $stmtBon->fetch() ?: null;
}
// Web-Auftrag der an der Kasse bezahlt wurde → Bon ist der Beleg
$kassenBonId = (int)($auftrag['kassen_bon_id'] ?? 0);
if (!$kasseBon && $kassenBonId) {
    $stmtBon = $db->prepare("SELECT id, bon_nr FROM kassen_bons WHERE id = ? LIMIT 1");
    $stmtBon->execute([$kassenBonId]);
    $kasseBon  = $stmtBon->fetch() ?: null;
    $istKasse  = true; // gleiche Sperr-Logik für Dokumente
}
$istGesperrt = in_array($auftrag['lieferstatus'], $sperrZustände);

// Weitere Kassenbons, die diesen Auftrag nur ergänzend berühren (z.B. Retoure/Extra-Kauf
// zu einem bereits anderweitig fakturierten Auftrag) — NICHT der Bon, der schon oben als
// $kasseBon/primärer Beleg gilt (sonst doppelt gelistet).
$stmtZusatzBons = $db->prepare("
    SELECT id, bon_nr, bruttobetrag, erstellt_am
    FROM kassen_bons
    WHERE (web_auftrag_id = :aid
           OR id IN (SELECT bon_id FROM kassen_bon_auftraege WHERE auftrag_id = :aid2))  -- Sammelabholung
      AND typ = 'verkauf' AND id != :ausgenommen
    ORDER BY erstellt_am
");
$stmtZusatzBons->execute([':aid' => $id, ':aid2' => $id, ':ausgenommen' => $kassenBonId ?: 0]);
$zusatzBons = $stmtZusatzBons->fetchAll();

// Adress-Snapshots dekodieren
$rgnAdr  = json_decode($auftrag['rechnungsadresse_snapshot'] ?? $auftrag['kunden_snapshot'] ?? '{}', true) ?: [];
$liefAdr = json_decode($auftrag['lieferadresse_snapshot'] ?? '{}', true) ?: [];
$hatLiefAdr = !empty($liefAdr['strasse']);

function formatAdr(array $a): string {
    $zeilen = [];
    $name = trim(($a['vorname'] ?? '') . ' ' . ($a['nachname'] ?? ''));
    if (!empty($a['firmenname'])) $zeilen[] = '<strong>' . htmlspecialchars($a['firmenname']) . '</strong>';
    if ($name) $zeilen[] = htmlspecialchars($name);
    if (!empty($a['strasse'])) $zeilen[] = htmlspecialchars($a['strasse']);
    $plzOrt = trim(($a['plz'] ?? '') . ' ' . ($a['ort'] ?? ''));
    if ($plzOrt) $zeilen[] = htmlspecialchars($plzOrt);
    if (!empty($a['land']) && $a['land'] !== 'AT') $zeilen[] = htmlspecialchars($a['land']);
    return implode('<br>', $zeilen);
}

$pageTitle        = 'Auftrag ' . htmlspecialchars($auftrag['auftrag_nr']);
$activeModule     = 'verkauf';
$actionBarContent = '<a href="' . BASE_PATH . '/auftraege/liste.php" class="btn btn-secondary btn-sm">← Liste</a>';
if (!$istGesperrt) {
    $actionBarContent .= '<a href="' . BASE_PATH . '/auftraege/bearbeiten.php?id=' . $auftrag['id'] . '" class="btn btn-secondary btn-sm">Bearbeiten</a>';
}
// Lizenzverkauf (nur in der eigenen Installation mit Lizenz-Generator)
if (!$istStorniert && Lizenz::generatorAktiv() && (new LizenzGenerator())->auftragHatLizenz((int)$auftrag['id'])) {
    $actionBarContent .= '<a href="' . BASE_PATH . '/lizenz/ausstellen.php?auftrag_id=' . $auftrag['id'] . '" class="btn btn-primary btn-sm">🔑 Lizenzdatei erstellen</a>';
}
if (!$istStorniert) {
    $actionBarContent .= '<div class="actionbar-sep"></div><div class="actionbar-right"><button type="button" class="btn btn-danger btn-sm" onclick="storniereAuftrag()">Stornieren</button></div>';
}
require_once __DIR__ . '/../includes/shell_top.php';
?>

<?php if ($erfolg): ?>
    <div class="banner banner-success" id="erfolg-banner"><?= htmlspecialchars($erfolg) ?></div>
<?php endif; ?>
<?php if ($dokumentOeffnen): ?>
    <div class="card" style="margin-bottom:12px;padding:8px 14px;border-left:3px solid #16a34a">
        📄 Dokument erstellt — <a href="<?= htmlspecialchars($dokumentOeffnen) ?>" target="_blank">PDF öffnen</a>
    </div>
    <script>try { window.open(<?= json_encode($dokumentOeffnen) ?>, '_blank'); } catch (e) {}</script>
<?php endif; ?>
<?php if (!empty($fehler)): ?>
    <div class="card" style="border-left:3px solid var(--color-danger);margin-bottom:12px">
        <?php foreach ($fehler as $f): ?>
            <p style="color:var(--color-danger);margin:4px 0"><?= htmlspecialchars($f) ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if (!empty($auftrag['widerruf_status'])): // Widerrufsbutton im Shop (Migration 227) ?>
    <?php $wBeantragt = $auftrag['widerruf_status'] === 'beantragt'; ?>
    <div class="card" style="border-left:4px solid var(--color-danger);margin-bottom:12px;padding:12px 16px">
        <strong style="color:var(--color-danger)"><?= $wBeantragt ? 'Widerruf beantragt' : 'Widerrufen' ?></strong>
        — der Kunde hat am <?= date('d.m.Y, H:i', strtotime($auftrag['widerruf_am'])) ?> Uhr über den Widerrufsbutton im Shop widerrufen.
        <?php if ($wBeantragt): ?>
            <?php if ($widerrufAntrag): ?>
                <div style="margin-top:8px">
                    <?= $widerrufAntrag['teilweise'] ? '<strong>Teilwiderruf</strong> — nur diese Artikel:' : 'Widerrufen werden <strong>alle Artikel</strong>:' ?>
                    <?= htmlspecialchars(implode(', ', array_map(fn($p) => ($p['menge'] + 0) . '× ' . $p['name'] . ($p['sku'] ? ' (' . $p['sku'] . ')' : ''), $widerrufAntrag['positionen']))) ?>
                </div>
            <?php elseif ($widerrufFehler): ?>
                <div style="margin-top:8px;color:var(--color-danger)">Antrag konnte nicht aus dem Shop geladen werden: <?= htmlspecialchars($widerrufFehler) ?></div>
            <?php endif; ?>
            <div style="margin-top:6px;color:var(--color-text-muted)">
                Der Auftrag ist am Packplatz und für die Abholung an der Kasse gesperrt, bis hier entschieden ist.
                <?php if ($widerrufAntrag && $widerrufAntrag['teilweise']): ?>
                    Teilwiderruf: bitte <strong>zuerst</strong> die genannten Positionen über „Bearbeiten“ aus dem Auftrag nehmen, dann bestätigen.
                <?php elseif (in_array($auftrag['lieferstatus'], ['versendet', 'abgeschlossen', 'retoure_offen'], true)): ?>
                    Die Ware ist schon versendet: nach dem Bestätigen die Retoure abwarten.
                <?php else: ?>
                    Bestätigen storniert den Auftrag und gibt die Ware frei.
                <?php endif; ?>
                Der Kunde bekommt die Entscheidung vom Shop per Mail.
            </div>
            <div style="display:flex;gap:10px;align-items:flex-start;margin-top:10px;flex-wrap:wrap">
                <form method="post" action="<?= BASE_PATH ?>/auftraege/widerruf_aktion.php"
                      onsubmit="return confirm('Widerruf bestätigen? Der Kunde bekommt eine Bestätigung per Mail.')">
                    <input type="hidden" name="auftrag_id" value="<?= (int)$auftrag['id'] ?>">
                    <input type="hidden" name="aktion" value="bestaetigen">
                    <button type="submit" class="btn btn-primary btn-sm">✓ Widerruf bestätigen</button>
                </form>
                <form method="post" action="<?= BASE_PATH ?>/auftraege/widerruf_aktion.php" style="display:flex;gap:6px;align-items:flex-start"
                      onsubmit="return confirm('Widerruf ablehnen? Der Grund geht per Mail an den Kunden.')">
                    <input type="hidden" name="auftrag_id" value="<?= (int)$auftrag['id'] ?>">
                    <input type="hidden" name="aktion" value="ablehnen">
                    <input type="text" name="grund" required placeholder="Grund der Ablehnung (geht an den Kunden)" style="width:320px" class="form-control">
                    <button type="submit" class="btn btn-secondary btn-sm">Ablehnen</button>
                </form>
            </div>
        <?php else: ?>
            <div style="margin-top:6px;color:var(--color-text-muted)">
                Widerruf bestätigt. <?= $auftrag['lieferstatus'] === 'storniert' ? 'Der Auftrag ist storniert.' : 'Ware schon versendet: Retoure abwarten und am Packplatz einlagern.' ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- Kopf-Übersicht -->
<div class="card" style="margin-bottom:12px">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(155px,1fr));gap:16px;padding:16px">

        <div>
            <div style="font-size:11px;color:var(--color-text-muted);text-transform:uppercase;margin-bottom:4px">Auftrag</div>
            <div style="font-size:18px;font-weight:700"><?= htmlspecialchars($auftrag['auftrag_nr']) ?></div>
            <div style="margin-top:4px"><span class="chip <?= $kl['class'] ?>"><?= $kl['label'] ?></span></div>
        </div>

        <div>
            <div style="font-size:11px;color:var(--color-text-muted);text-transform:uppercase;margin-bottom:4px">Kunde</div>
            <div style="font-weight:600"><?= htmlspecialchars($auftrag['kunden_name']) ?></div>
            <?php if ($auftrag['kunden_email']): ?>
                <div style="font-size:12px;color:var(--color-text-muted)"><?= htmlspecialchars($auftrag['kunden_email']) ?></div>
            <?php endif; ?>
        </div>

        <?php if (!empty($rgnAdr)): ?>
        <div>
            <div style="font-size:11px;color:var(--color-text-muted);text-transform:uppercase;margin-bottom:4px">Rechnungsadresse</div>
            <div style="font-size:12px;line-height:1.6"><?= formatAdr($rgnAdr) ?></div>
        </div>
        <?php endif; ?>

        <?php if ($hatLiefAdr): ?>
        <div>
            <div style="font-size:11px;color:var(--color-text-muted);text-transform:uppercase;margin-bottom:4px">Lieferadresse</div>
            <div style="font-size:12px;line-height:1.6"><?= formatAdr($liefAdr) ?></div>
        </div>
        <?php endif; ?>

        <div>
            <div style="font-size:11px;color:var(--color-text-muted);text-transform:uppercase;margin-bottom:4px">Zahlung</div>
            <span class="chip <?= $zl['class'] ?>"><?= $zl['label'] ?></span>
            <div style="font-size:12px;color:var(--color-text-muted);margin-top:4px">
                <?= htmlspecialchars(ucfirst($auftrag['zahlungsart'])) ?>
                <?php if ($auftrag['bezahlt_am']): ?>
                    · <?= date('d.m.Y', strtotime($auftrag['bezahlt_am'])) ?>
                <?php endif; ?>
            </div>
            <?php if (!$istStorniert && $auftrag['zahlungsart'] === 'nachnahme'): ?>
                <form method="post" action="<?= BASE_PATH ?>/auftraege/zahlungsart_aendern.php"
                      onsubmit="return confirm('Zahlungsart auf Vorkasse (Überweisung) umstellen? Der EasyPak-Export enthält dann keinen Nachnahme-Aufschlag mehr.')">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <input type="hidden" name="zahlungsart" value="vorkasse">
                    <button type="submit" class="btn btn-secondary btn-sm" style="margin-top:6px;font-size:11px">
                        💳 Zahlung eingegangen – kein Nachnahme
                    </button>
                </form>
            <?php endif; ?>
            <?php if (!$istStorniert && !empty($zahlungen)): ?>
                <div style="margin-top:10px;padding:10px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px">
                    <div style="font-size:11px;font-weight:600;color:var(--color-text-muted);margin-bottom:6px;text-transform:uppercase;letter-spacing:.5px">Zahlungsverlauf</div>
                    <?php foreach ($zahlungen as $z): $istErstattung = (float)$z['betrag'] < 0; ?>
                        <div style="display:flex;justify-content:space-between;font-size:12px;padding:2px 0;border-bottom:1px solid #e2e8f0">
                            <span style="color:var(--color-text-muted)"><?= date('d.m.Y', strtotime($z['buchungsdatum'])) ?><?= $z['notiz'] ? ' · ' . htmlspecialchars($z['notiz']) : '' ?></span>
                            <span style="font-weight:600;color:<?= $istErstattung ? '#dc2626' : '#059669' ?>"><?= $istErstattung ? '' : '+' ?><?= number_format((float)$z['betrag'], 2, ',', '.') ?> €</span>
                        </div>
                    <?php endforeach; ?>
                    <?php if ($mahngebuehren > 0): ?>
                        <div style="display:flex;justify-content:space-between;font-size:12px;padding:2px 0;border-bottom:1px solid #e2e8f0">
                            <a href="<?= BASE_PATH ?>/auftraege/mahnwesen.php" style="color:#d97706">Mahngebühren (offen)</a>
                            <span style="font-weight:600;color:#d97706"><?= number_format($mahngebuehren, 2, ',', '.') ?> €</span>
                        </div>
                    <?php endif; ?>
                    <div style="display:flex;justify-content:space-between;font-size:12px;padding:4px 0">
                        <?php if ($offenBetrag < -0.004): ?>
                            <span style="color:#d97706;font-weight:600"><?= $saldoAusBelegen ? 'Rückerstattung offen' : 'Überbezahlt' ?></span>
                            <span style="font-weight:600;color:#d97706"><?= number_format(abs($offenBetrag), 2, ',', '.') ?> € Guthaben</span>
                        <?php elseif ($offenBetrag > 0.004): ?>
                            <span style="color:var(--color-text-muted)">Offen</span>
                            <span style="font-weight:600;color:#dc2626"><?= number_format($offenBetrag, 2, ',', '.') ?> €</span>
                        <?php else: ?>
                            <?php if ($retoureDetails && $retoureDetails['korrektur']): ?>
                                <span style="color:#2563eb;font-weight:600">Bezahlt — Korrektur für Retoure ausständig</span>
                                <span style="font-weight:600;color:#2563eb"><?= number_format(array_sum(array_column($retoureDetails['korrektur'], 'betrag')), 2, ',', '.') ?> € an Kunden</span>
                            <?php else: ?>
                            <span style="color:#059669;font-weight:600">Vollständig bezahlt</span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
            <?php if (!empty($gekaufteGutscheine)): ?>
                <div style="margin-top:6px;padding:10px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px">
                    <div style="font-size:11px;font-weight:600;color:var(--color-text-muted);margin-bottom:6px;text-transform:uppercase;letter-spacing:.5px">Gekaufte Gutscheine</div>
                    <?php foreach ($gekaufteGutscheine as $g): ?>
                        <div style="display:flex;justify-content:space-between;align-items:center;font-size:12px;padding:2px 0">
                            <a href="<?= BASE_PATH ?>/gutscheine/detail.php?id=<?= $g['id'] ?>">🎁 <?= htmlspecialchars($g['code']) ?></a>
                            <span style="font-weight:600"><?= number_format((float)$g['betrag'], 2, ',', '.') ?> €</span>
                        </div>
                        <div style="font-size:11px;color:var(--color-text-muted)">
                            <?php if ($g['versendet_am']): ?>
                                ✉ versendet am <?= date('d.m.Y H:i', strtotime($g['versendet_am'])) ?>
                            <?php elseif ($g['zustellung_am']): ?>
                                ⏰ Zustellung geplant am <?= date('d.m.Y', strtotime($g['zustellung_am'])) ?>
                            <?php else: ?>
                                noch nicht versendet
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if (!empty($ausgestellteGutscheine)): ?>
                <div style="margin-top:6px;padding:10px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px">
                    <div style="font-size:11px;font-weight:600;color:var(--color-text-muted);margin-bottom:6px;text-transform:uppercase;letter-spacing:.5px">Als Gutschein erstattet</div>
                    <?php foreach ($ausgestellteGutscheine as $g): ?>
                        <div style="display:flex;justify-content:space-between;align-items:center;font-size:12px;padding:2px 0">
                            <a href="<?= BASE_PATH ?>/gutscheine/detail.php?id=<?= $g['id'] ?>">🎁 <?= htmlspecialchars($g['code']) ?></a>
                            <span style="font-weight:600"><?= number_format((float)$g['betrag'], 2, ',', '.') ?> €</span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if (!$istStorniert && $saldoAusBelegen && $offenBetrag < -0.004): ?>
                <!-- Guthaben des Kunden (nach Rechnungskorrektur/Stornorechnung): Rückerstattung buchen -->
                <div style="margin-top:6px;padding:10px;background:#fffbeb;border:1px solid #fcd34d;border-radius:6px">
                    <div style="font-size:11px;font-weight:600;color:#92400e;margin-bottom:6px;text-transform:uppercase;letter-spacing:.5px">Rückerstattung buchen</div>
                    <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
                        <input type="number" id="re-betrag" class="erp-input" style="width:100px" step="0.01" min="0.01"
                               value="<?= number_format(abs($offenBetrag), 2, '.', '') ?>">
                        <input type="date" id="re-datum" class="erp-input" style="width:140px" value="<?= date('Y-m-d') ?>">
                        <select id="re-weg" class="erp-select" style="width:130px">
                            <?php foreach (['ueberweisung' => 'Überweisung', 'paypal' => 'PayPal', 'sonstig' => 'Sonstige'] as $w => $l): ?>
                                <option value="<?= $w ?>" <?= ($auftrag['zahlungsart'] === 'paypal') === ($w === 'paypal') && $w !== 'sonstig' ? 'selected' : '' ?>><?= $l ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button class="btn btn-primary btn-sm" onclick="rueckerstattungBuchen(<?= $id ?>)">↩ Rückerstattung buchen</button>
                    </div>
                    <div style="font-size:11px;color:var(--color-text-muted);margin-top:4px">
                        Bar zurück: an der Kasse (Auftrag laden → Auszahlung bar oder als Gutschein).
                    </div>
                </div>
            <?php endif; ?>
            <?php if (!$istStorniert && in_array($auftrag['zahlungsstatus'], ['ausstehend','teilbezahlt'])): ?>
                <div style="margin-top:6px;padding:10px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px">
                    <div style="font-size:11px;font-weight:600;color:var(--color-text-muted);margin-bottom:6px;text-transform:uppercase;letter-spacing:.5px">Zahlung buchen</div>
                    <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
                        <input type="number" id="zahl-betrag" class="erp-input" style="width:100px"
                               value="<?= $offenBetrag > 0 ? number_format($offenBetrag, 2, '.', '') : '' ?>"
                               step="0.01" min="0.01" placeholder="Betrag">
                        <input type="date" id="zahl-datum" class="erp-input" style="width:140px"
                               value="<?= date('Y-m-d') ?>">
                        <?php $standardWeg = ['paypal' => 'paypal', 'nachnahme' => 'nachnahme'][$auftrag['zahlungsart']] ?? 'ueberweisung'; ?>
                        <select id="zahl-weg" class="erp-select" style="width:130px" title="Erscheint in der Zahlungsinfo auf der Rechnung">
                            <?php foreach (['ueberweisung' => 'Überweisung', 'paypal' => 'PayPal', 'nachnahme' => 'Nachnahme', 'sonstig' => 'Sonstige'] as $w => $l): ?>
                                <option value="<?= $w ?>" <?= $w === $standardWeg ? 'selected' : '' ?>><?= $l ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" id="zahl-notiz" class="erp-input" style="flex:1;min-width:80px"
                               placeholder="Notiz (optional)">
                        <button class="btn btn-primary btn-sm" onclick="zahlungBuchen(<?= $id ?>)">✓ Buchen</button>
                    </div>
                    <div style="font-size:11px;color:var(--color-text-muted);margin-top:4px">
                        Bar- oder Kartenzahlung bitte an der Kasse kassieren (RKSV — Zahlbeleg).
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div>
            <div style="font-size:11px;color:var(--color-text-muted);text-transform:uppercase;margin-bottom:4px">Lieferstatus</div>
            <span class="chip <?= $ll['class'] ?>"><?= $ll['label'] ?></span>
            <?php if ($retoureDetails): ?>
                <div style="margin:6px 0;padding:8px 10px;background:#eff6ff;border:1px solid #93c5fd;border-radius:6px;font-size:12px">
                    <div style="font-weight:600;color:#1e40af;margin-bottom:4px">Retoure offen — noch zu erledigen:</div>
                    <?php foreach ($retoureDetails['korrektur'] as $k): ?>
                        <div>• <?= Menge::text($k['menge']) ?>× <?= htmlspecialchars($k['bezeichnung']) ?> zurück — <strong>Rechnungskorrektur</strong> fehlt (<?= number_format($k['betrag'], 2, ',', '.') ?> €)</div>
                    <?php endforeach; ?>
                    <?php foreach ($retoureDetails['ruecklagerung'] as $r): ?>
                        <div>• <?= (int)$r['menge'] ?>× <?= htmlspecialchars($r['bezeichnung']) ?> — am Packplatz noch <strong>einzubuchen</strong> (Rücklagerungen<?= $r['quelle'] ? ', ' . htmlspecialchars($r['quelle']) : '' ?>)</div>
                    <?php endforeach; ?>
                    <?php if ($retoureDetails['erstattung'] > 0): ?>
                        <div>• <strong>Rückerstattung</strong> von <?= number_format($retoureDetails['erstattung'], 2, ',', '.') ?> € an den Kunden offen (siehe Zahlung)</div>
                    <?php endif; ?>
                    <?php if ($retoureDetails['korrektur']): ?>
                        <a href="<?= BASE_PATH ?>/auftraege/gutschrift_erstellen.php?auftrag_id=<?= $id ?>" class="btn btn-secondary btn-sm" style="margin-top:6px">Rechnungskorrektur erstellen</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if (($auftrag['lieferart'] ?? '') === 'abholung'): ?>
                <span class="chip sc-aktion" title="Selbstabholung">🏬 Abholung</span>
                <?php // Abholort nur bei Selbstabholung (Migration 210); leer = Standard, beim Packen automatisch aus dem Lager
                      $abholorte = (new AbholortService())->alle();
                      $abholortAktiv = (int)($auftrag['abholort_id'] ?: ($abholorte[0]['id'] ?? 0)); ?>
                <?php if ($abholorte && !$istKasse): ?>
                    <div style="margin-top:6px;display:flex;align-items:center;gap:6px;font-size:12px">
                        <label for="abholort-select" style="color:var(--color-text-muted)">Abholort</label>
                        <select id="abholort-select" class="erp-select" style="font-size:12px" onchange="abholortSetzen(this.value)"
                                title="Automatisch aus dem Lager beim Packen, hier von Hand änderbar">
                            <?php foreach ($abholorte as $ao): ?>
                                <option value="<?= $ao['id'] ?>" <?= (int)$ao['id'] === $abholortAktiv ? 'selected' : '' ?>><?= htmlspecialchars($ao['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <span class="chip" title="Versand">📦 Versand<?= (float)$auftrag['versandkosten'] > 0 ? ' · ' . number_format((float)$auftrag['versandkosten'], 2, ',', '.') . ' €' : '' ?></span>
            <?php endif; ?>
            <?php $versandartAenderbar = !in_array($auftrag['kanal'], ['kasse', 'jtl_archiv', 'haendler'], true)
                && !in_array($auftrag['lieferstatus'], ['versendet', 'abgeschlossen', 'retoure_offen', 'storniert'], true); ?>
            <?php if ($versandartAenderbar): ?>
                <button class="btn btn-secondary btn-sm" style="margin-left:4px" onclick="versandartDialog()"
                        title="Kunde will doch Versand statt Abholung (oder umgekehrt)">⇄ Versandart ändern</button>
            <?php endif; ?>
            <?php if ($auftrag['versand_datum']): ?>
                <div style="margin-top:5px;font-size:12px;color:var(--color-text-muted)">
                    📅 <?= date('d.m.Y H:i', strtotime($auftrag['versand_datum'])) ?>
                </div>
            <?php endif; ?>
            <?php if (!$istStorniert): ?>
                <div style="margin-top:8px">
                    <select class="erp-select" style="font-size:12px" id="lieferstatus-select">
                        <?php foreach ($lieferLabels as $val => $info): ?>
                            <?php // abgeschlossen / Retoure offen setzt nur AuftragAbschluss (Beleg-Regel), nie von Hand
                                  if (in_array($val, ['storniert', 'abgeschlossen', 'retoure_offen'], true) && $auftrag['lieferstatus'] !== $val) continue; ?>
                            <option value="<?= $val ?>" <?= $auftrag['lieferstatus'] === $val ? 'selected' : '' ?>><?= $info['label'] ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-secondary btn-sm" style="margin-top:4px;width:100%"
                        onclick="lieferstatusAktualisieren()">Status setzen</button>
                </div>
            <?php endif; ?>
        </div>

    </div>

    <!-- Tracking -->
    <?php if (!$istStorniert): ?>
        <?php
        $dlLabels = [
            'post_at' => 'Österreichische Post',
            'dhl'     => 'DHL',
            'dpd'     => 'DPD',
            'gls'     => 'GLS',
        ];
        $trackingUrls = [
            'post_at' => 'https://www.post.at/sv/sendungsdetails?snr=',
            'dhl'     => 'https://www.dhl.de/de/privatkunden/pakete-empfangen/verfolgen.html?piececode=',
            'dpd'     => 'https://tracking.dpd.de/status/de_DE/parcel/',
            'gls'     => 'https://gls-group.eu/track/',
            'manuell' => '',
        ];
        // Fallback auf alte Einzelspalte falls noch kein History-Eintrag
        $trackingNr  = $auftrag['tracking_nr'] ?: ($auftrag['versand_tracking'] ?? '');
        ?>
        <?php if (!empty($lieferungen)): ?>
        <!-- Lieferhistory-Tabelle -->
        <div style="border-top:1px solid var(--color-border);padding:12px 16px">
            <div style="font-size:11px;color:var(--color-text-muted);text-transform:uppercase;margin-bottom:8px">
                Lieferungen / Tracking
            </div>
            <table style="width:100%;border-collapse:collapse;font-size:12px">
                <thead>
                    <tr style="color:var(--color-text-muted);border-bottom:1px solid var(--color-border)">
                        <th style="text-align:left;padding:4px 8px 6px 0;font-weight:600">#</th>
                        <th style="text-align:left;padding:4px 8px 6px 0;font-weight:600">Datum</th>
                        <th style="text-align:left;padding:4px 8px 6px 0;font-weight:600">Dienstleister</th>
                        <th style="text-align:left;padding:4px 8px 6px 0;font-weight:600">Tracking-Nr.</th>
                        <th style="text-align:left;padding:4px 8px 6px 0;font-weight:600">Typ</th>
                        <th style="text-align:left;padding:4px 0 6px 0;font-weight:600">Positionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($lieferungen as $i => $lf): ?>
                    <tr style="border-bottom:1px solid var(--color-border-light,#f0f0f0)">
                        <td style="padding:5px 8px 5px 0;color:var(--color-text-muted)"><?= $i + 1 ?></td>
                        <td style="padding:5px 8px 5px 0;white-space:nowrap"><?= date('d.m.Y H:i', strtotime($lf['versand_datum'])) ?></td>
                        <td style="padding:5px 8px 5px 0"><?= htmlspecialchars($dlLabels[$lf['versanddienstleister']] ?? ($lf['versanddienstleister'] ?: '—')) ?></td>
                        <td style="padding:5px 8px 5px 0;font-family:monospace;font-weight:600">
                            <?php $tUrl = ($trackingUrls[$lf['versanddienstleister']] ?? '') . urlencode($lf['tracking_nr']); ?>
                            <?php if ($tUrl): ?>
                                <a href="<?= htmlspecialchars($tUrl) ?>" target="_blank" rel="noopener"
                                   style="color:var(--color-nav);text-decoration:none;font-family:monospace;font-weight:600">
                                    <?= htmlspecialchars($lf['tracking_nr']) ?>
                                </a>
                            <?php else: ?>
                                <?= htmlspecialchars($lf['tracking_nr']) ?>
                            <?php endif; ?>
                        </td>
                        <td style="padding:5px 8px 5px 0">
                            <?php if ($lf['ist_teillieferung']): ?>
                                <span style="font-size:10px;background:#fef3c7;color:#92400e;padding:2px 6px;border-radius:10px">Teillieferung</span>
                            <?php else: ?>
                                <span style="font-size:10px;background:#dcfce7;color:#166534;padding:2px 6px;border-radius:10px">Vollständig</span>
                            <?php endif; ?>
                            <?php if (!empty($lf['bestellung_id'])): ?>
                                <span style="font-size:10px;background:#dbeafe;color:#1e40af;padding:2px 6px;border-radius:10px" title="Lieferant hat direkt an den Kunden geschickt">Strecke</span>
                            <?php endif; ?>
                        </td>
                        <td style="padding:5px 0;font-size:11px;color:var(--color-text-muted)">
                            <?php foreach (($lieferungPositionenNachLieferung[$lf['id']] ?? []) as $lp): ?>
                                <div><?= (float)$lp['menge'] == (int)$lp['menge'] ? (int)$lp['menge'] : $lp['menge'] ?>× <?= htmlspecialchars($lp['bezeichnung']) ?><?= $lp['charge'] ? ' — Charge ' . htmlspecialchars($lp['charge']) : '' ?></div>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php elseif (!empty($trackingNr)): ?>
        <!-- Fallback: Einzelnes Tracking aus alter Spalte (kein History-Eintrag) -->
        <div style="border-top:1px solid var(--color-border);padding:12px 16px">
            <div style="font-size:11px;color:var(--color-text-muted);text-transform:uppercase;margin-bottom:6px">Tracking</div>
            <div style="display:flex;gap:16px;align-items:center;flex-wrap:wrap">
                <?php if ($auftrag['versanddienstleister']): ?>
                <span style="font-size:13px;color:var(--color-text-muted)"><?= htmlspecialchars($dlLabels[$auftrag['versanddienstleister']] ?? $auftrag['versanddienstleister']) ?></span>
                <?php endif; ?>
                <?php $tUrlFb = ($trackingUrls[$auftrag['versanddienstleister'] ?? ''] ?? '') . urlencode($trackingNr); ?>
                <?php if ($tUrlFb): ?>
                    <a href="<?= htmlspecialchars($tUrlFb) ?>" target="_blank" rel="noopener"
                       style="font-size:14px;font-weight:600;font-family:monospace;color:var(--color-nav);text-decoration:none">
                        <?= htmlspecialchars($trackingNr) ?>
                    </a>
                <?php else: ?>
                    <span style="font-size:14px;font-weight:600;font-family:monospace"><?= htmlspecialchars($trackingNr) ?></span>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Tracking manuell hinzufügen (immer sichtbar wenn nicht storniert) -->
        <div style="border-top:1px solid var(--color-border);padding:10px 16px">
            <details style="font-size:12px">
                <summary style="cursor:pointer;color:var(--color-text-muted);user-select:none">
                    <?= !empty($lieferungen) ? '+ Weiteres Tracking hinzufügen' : 'Tracking eingeben' ?>
                </summary>
                <div style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap;margin-top:10px">
                    <div class="form-group" style="margin:0;flex:1;min-width:120px">
                        <label class="form-label" style="font-size:11px">Tracking-Nr.</label>
                        <input type="text" class="erp-input" id="tracking-nr" value="" placeholder="z.B. 12345678">
                    </div>
                    <div class="form-group" style="margin:0;flex:1;min-width:120px">
                        <label class="form-label" style="font-size:11px">Versanddienstleister</label>
                        <select class="erp-select" id="versand-dl">
                            <option value="">—</option>
                            <option value="post_at">Österreichische Post</option>
                            <option value="dhl">DHL</option>
                            <option value="dpd">DPD</option>
                            <option value="gls">GLS</option>
                        </select>
                    </div>
                    <button class="btn btn-secondary btn-sm" onclick="trackingSpeichern()">Speichern</button>
                </div>
            </details>
        </div>
    <?php endif; ?>
</div>

<?php // Dropshipping (Strecke) — Karte erscheint nur, wenn möglich oder schon bestellt
require __DIR__ . '/_dropshipping_karte.php'; ?>

<!-- Positionen -->
<div class="card" style="margin-bottom:12px">
    <div class="card-header">Positionen</div>
    <?php
    $tabellenSpalten = 6; // Bild, Artikel, EAN, Menge, Geliefert, Rabatt — immer fix
    if (in_array($preisanzeige, ['brutto', 'beides'])) $tabellenSpalten += 2; // EP-Brutto + Gesamt-Brutto
    if (in_array($preisanzeige, ['netto', 'beides'])) $tabellenSpalten += 2; // EP-Netto + Gesamt-Netto
    $tfootColspan = $tabellenSpalten - 1; // alles außer der letzten Wertspalte
    ?>
    <table class="erp-table">
        <thead>
            <tr>
                <th style="width:50px"></th>
                <th>Artikel</th>
                <th>EAN</th>
                <th style="text-align:center">Menge</th>
                <th style="text-align:center">Geliefert</th>
                <?php if (in_array($preisanzeige, ['brutto', 'beides'])): ?>
                    <th style="text-align:right">Einzelpreis (Brutto)</th>
                <?php endif; ?>
                <?php if (in_array($preisanzeige, ['netto', 'beides'])): ?>
                    <th style="text-align:right">Einzelpreis (Netto)</th>
                <?php endif; ?>
                <th style="text-align:right">Rabatt</th>
                <?php if (in_array($preisanzeige, ['brutto', 'beides'])): ?>
                    <th style="text-align:right">Gesamt (Brutto)</th>
                <?php endif; ?>
                <?php if (in_array($preisanzeige, ['netto', 'beides'])): ?>
                    <th style="text-align:right">Gesamt (Netto)</th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($positionen as $p): ?>
                <tr>
                    <td>
                        <?php if (!empty($p['bild_pfad'])): ?>
                            <img src="<?= BASE_PATH ?>/<?= htmlspecialchars($p['bild_pfad']) ?>" style="width:36px;height:36px;object-fit:cover;border-radius:3px">
                        <?php else: ?>
                            <div style="width:36px;height:36px;background:var(--color-bg);border-radius:3px;border:1px solid var(--color-border)"></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span style="font-weight:600"><?= htmlspecialchars($p['bezeichnung']) ?></span>
                        <?php if ($p['charge']): ?>
                            <span style="font-size:11px;color:var(--color-text-muted)"> · Charge: <?= htmlspecialchars($p['charge']) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($p['konfig_freitext'])): ?>
                            <div style="font-size:11px;color:var(--color-text-muted)">
                                🔧 <?= htmlspecialchars(str_replace("\n", ' · ', $p['konfig_freitext'])) ?>
                            </div>
                        <?php elseif (!empty($konfigProPosition[$p['id']])): ?>
                            <div style="font-size:11px;color:var(--color-text-muted)">
                                🔧 <?= htmlspecialchars(implode(' · ', array_map(
                                    fn($k) => $k['achse_name'] . ': ' . $k['wert'],
                                    $konfigProPosition[$p['id']]
                                ))) ?>
                            </div>
                        <?php endif; ?>
                        <?php if ((int)($p['menge_retourniert'] ?? 0) > 0): ?>
                            <div style="font-size:11px;color:var(--color-danger)">↩ <?= (int)$p['menge_retourniert'] ?> retourniert</div>
                        <?php endif; ?>
                    </td>
                    <td style="font-size:12px;color:var(--color-text-muted)"><?= htmlspecialchars($p['ean'] ?? '—') ?></td>
                    <td style="text-align:center">
                        <?php if ((int)$p['menge'] < 0): ?>
                            <span style="color:var(--color-danger);font-weight:600">↩ <?= abs((int)$p['menge']) ?></span>
                        <?php else: ?>
                            <?= (int)$p['menge'] ?>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:center">
                        <?php
                        $gesamt = (int)$p['menge'];
                        if ($gesamt < 0):
                            // Kasse-Retour-Zeile (K1-Auftrag) — kein Liefer-Tracking, "geliefert" ergibt hier keinen Sinn
                        ?>
                            <span style="color:var(--color-text-muted)">—</span>
                        <?php else:
                            $geliefert = (int)$p['menge_geliefert'];
                            $farbe     = $geliefert >= $gesamt ? 'var(--color-success)' : ($geliefert > 0 ? 'var(--color-warning)' : 'var(--color-text-muted)');
                        ?>
                            <span style="color:<?= $farbe ?>;font-weight:600"><?= $geliefert ?> / <?= $gesamt ?></span>
                        <?php endif; ?>
                    </td>
                    <?php if (in_array($preisanzeige, ['brutto', 'beides'])): ?>
                        <td style="text-align:right"><?= number_format(Positionsrechnung::ausPosition($p)['einzel_brutto'], 2, ',', '.') ?> €</td>
                    <?php endif; ?>
                    <?php if (in_array($preisanzeige, ['netto', 'beides'])): ?>
                        <td style="text-align:right"><?= number_format((float)$p['einzelpreis_netto'], 4, ',', '.') ?> €</td>
                    <?php endif; ?>
                    <td style="text-align:right">
                        <?= $p['rabatt_prozent'] > 0 ? number_format($p['rabatt_prozent'], 1, ',', '.') . ' %' : '—' ?>
                    </td>
                    <?php if (in_array($preisanzeige, ['brutto', 'beides'])): ?>
                        <td style="text-align:right;font-weight:600"><?= number_format(Positionsrechnung::ausPosition($p)['brutto'], 2, ',', '.') ?> €</td>
                    <?php endif; ?>
                    <?php if (in_array($preisanzeige, ['netto', 'beides'])): ?>
                        <td style="text-align:right;font-weight:600"><?= number_format((float)$p['gesamtpreis_netto'], 2, ',', '.') ?> €</td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <!-- NACH der </table> -->
    <div style="display:flex;justify-content:flex-end;padding:12px 16px;border-top:1px solid var(--color-border)">
        <table style="min-width:220px">
            <tr>
                <td style="color:var(--color-text-muted);padding:2px 16px 2px 0">Netto</td>
                <td style="text-align:right;font-weight:600"><?= number_format($auftrag['nettobetrag'], 2, ',', '.') ?> €</td>
            </tr>
            <tr>
                <td style="color:var(--color-text-muted);padding:2px 16px 2px 0">MwSt.</td>
                <td style="text-align:right"><?= number_format($auftrag['steuerbetrag'], 2, ',', '.') ?> €</td>
            </tr>
            <?php if ($auftrag['versandkosten'] > 0): ?>
                <tr>
                    <td style="color:var(--color-text-muted);padding:2px 16px 2px 0">Versandkosten</td>
                    <td style="text-align:right"><?= number_format($auftrag['versandkosten'], 2, ',', '.') ?> €</td>
                </tr>
            <?php endif; ?>
            <tr style="font-size:15px;border-top:1px solid var(--color-border)">
                <td style="padding:6px 16px 2px 0;font-weight:700">Gesamt (Brutto)</td>
                <td style="text-align:right;font-weight:700"><?= number_format($auftrag['bruttobetrag'], 2, ',', '.') ?> €</td>
            </tr>
        </table>
    </div>

</div>

<?php require __DIR__ . '/../workshops/_auftrag_karte.php'; // Workshop-Teilnehmer (nur wenn vorhanden) ?>

<!-- Notizen -->
<?php if ($auftrag['notiz_intern'] || $auftrag['notiz_versand']): ?>
    <div class="card" style="margin-bottom:12px">
        <div class="card-header">Notizen</div>
        <div style="padding:12px 16px;display:grid;grid-template-columns:1fr 1fr;gap:16px">
            <?php if ($auftrag['notiz_intern']): ?>
                <div>
                    <div style="font-size:11px;color:var(--color-text-muted);margin-bottom:4px">INTERN</div><?= nl2br(htmlspecialchars($auftrag['notiz_intern'])) ?>
                </div>
            <?php endif; ?>
            <?php if ($auftrag['notiz_versand']): ?>
                <div>
                    <div style="font-size:11px;color:var(--color-text-muted);margin-bottom:4px">VERSAND / PACKERL</div><?= nl2br(htmlspecialchars($auftrag['notiz_versand'])) ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<!-- Statuslog -->
<?php if (!empty($statuslog)): ?>
    <div class="card">
        <div class="card-header" style="cursor:pointer;display:flex;justify-content:space-between;align-items:center"
             onclick="toggleAbschnitt('verlauf-body', this)">
            <span>Verlauf</span>
            <span class="toggle-arrow" style="font-size:11px;color:var(--color-text-muted)">▼</span>
        </div>
        <div id="verlauf-body" style="display:none">
        <table class="erp-table">
            <thead>
                <tr>
                    <th>Zeitpunkt</th>
                    <th>Benutzer</th>
                    <th>Änderung</th>
                    <th>Notiz</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($statuslog as $log):
                    $changes = json_decode($log['felder_geaendert'] ?? '{}', true) ?: [];
                    $changeTexts = [];
                    foreach ($changes as $feld => $werte) {
                        $changeTexts[] = ucfirst(str_replace('_', ' ', $feld)) . ': ' . ($werte[0] ?? '—') . ' → ' . ($werte[1] ?? '—');
                    }
                ?>
                    <tr>
                        <td style="white-space:nowrap;font-size:12px"><?= date('d.m.Y H:i', strtotime($log['erstellt_am'])) ?></td>
                        <td style="font-size:12px"><?= htmlspecialchars($log['erstellt_von_name']) ?></td>
                        <td style="font-size:12px"><?= htmlspecialchars(implode(', ', $changeTexts)) ?></td>
                        <td style="font-size:12px;color:var(--color-text-muted)"><?= htmlspecialchars($log['notiz'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div><!-- /verlauf-body -->
    </div>
<?php endif; ?>

<!-- Dokumente -->
<div style="margin-top:24px;">
    <h3 style="margin-bottom:10px;">Dokumente</h3>

    <?php if (!empty($zusatzBons)): ?>
    <div style="margin-bottom:14px;">
        <div style="font-size:11px;font-weight:600;color:var(--color-text-muted);margin-bottom:6px;text-transform:uppercase;letter-spacing:.5px">
            Zusätzliche Kassenbons zu diesem Auftrag (Retoure/Zusatzkauf)
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <?php foreach ($zusatzBons as $zb): ?>
                <a href="<?= BASE_PATH ?>/kasse/bon_druck.php?id=<?= $zb['id'] ?>" target="_blank"
                   class="btn btn-secondary btn-sm">
                    Bon <?= htmlspecialchars($zb['bon_nr']) ?> (€ <?= number_format((float)$zb['bruttobetrag'], 2, ',', '.') ?>)
                </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($istKasse): ?>
    <!-- Kassen-Auftrag: Kassenbon ist der Beleg, keine zusätzlichen Dokumente erlaubt -->
    <div style="background:#fff8e1; border:1px solid #f0c040; border-radius:6px;
                padding:12px 16px; margin-bottom:14px; font-size:0.92em; color:#7a5f00;">
        Dieser Auftrag wurde an der Kasse erstellt. Der Kassenbon ist der steuerliche Beleg —
        eine zusätzliche Rechnung würde zur Doppelbesteuerung führen und ist daher gesperrt.
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center; margin-bottom:14px;">
        <?php if ($kasseBon): ?>
            <a href="<?= BASE_PATH ?>/kasse/bon_druck.php?id=<?= $kasseBon['id'] ?>" target="_blank"
               class="btn btn-secondary btn-sm">
                Kassenbon <?= htmlspecialchars($kasseBon['bon_nr']) ?> drucken
            </a>
            <a href="<?= BASE_PATH ?>/kasse/bon_a4.php?id=<?= $kasseBon['id'] ?>" target="_blank"
               class="btn btn-secondary btn-sm">
                Als A4 drucken
            </a>
        <?php else: ?>
            <span style="color:#aaa; font-size:0.9em;">Kassenbon nicht gefunden.</span>
        <?php endif; ?>
    </div>

    <?php else: ?>
    <!-- Erzeugen-Buttons (normale Aufträge) -->
    <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center; margin-bottom:14px;">
        <?php foreach ($rechnungenAlle as $re): ?>
            <span style="display:inline-flex; align-items:center; gap:6px; padding:3px 8px;
                         border:1px solid #ccc; border-radius:4px; font-size:12px; line-height:inherit; color:<?= $re['storniert'] ? '#aaa' : '#555' ?>;"
                  title="<?= $re['storniert'] ? 'storniert' : 'Erstellt ' . date('d.m.Y', strtotime($re['erstellt_am'])) ?>">
                <?= $re['storniert'] ? '&#10007;' : '&#10003;' ?> <?= htmlspecialchars($re['rechnung_nr']) ?>
                · <?= number_format((float)$re['bruttobetrag'], 2, ',', '.') ?> €
                <a href="<?= BASE_PATH ?>/auftraege/rechnung_nachdruck.php?id=<?= $re['id'] ?>" target="_blank"
                   title="Nachdruck mit aktueller Zahlungsinfo" style="text-decoration:none">🖨</a>
            </span>
        <?php endforeach; ?>
        <?php if (!$abschlussKriterien['belegt']): ?>
            <form method="post" action="<?= BASE_PATH ?>/auftraege/dokument_erstellen.php" style="display:inline;">
                <input type="hidden" name="auftrag_id" value="<?= $id ?>">
                <input type="hidden" name="typ" value="rechnung">
                <button type="submit" class="btn btn-primary btn-sm"
                        title="Rechnung über die ausgelieferte, noch nicht verrechnete Ware"><?= $rechnungenAlle ? 'Teilrechnung erstellen' : 'Rechnung erstellen' ?></button>
            </form>
        <?php endif; ?>
        <?php if ($rechnungenAlle || $dokumentService->kassenbonBelege($id)): ?>
            <a href="<?= BASE_PATH ?>/auftraege/gutschrift_erstellen.php?auftrag_id=<?= $id ?>"
               class="btn btn-secondary btn-sm">Rechnungskorrektur / Storno</a>
        <?php endif; ?>
        <form method="post" action="<?= BASE_PATH ?>/auftraege/dokument_erstellen.php" style="display:inline;">
            <input type="hidden" name="auftrag_id" value="<?= $id ?>">
            <input type="hidden" name="typ" value="auftragsbestaetigung">
            <button type="submit" class="btn btn-secondary btn-sm">Auftragsbestätigung</button>
        </form>
        <form method="post" action="<?= BASE_PATH ?>/auftraege/dokument_erstellen.php" style="display:inline;">
            <input type="hidden" name="auftrag_id" value="<?= $id ?>">
            <input type="hidden" name="typ" value="lieferschein">
            <button type="submit" class="btn btn-secondary btn-sm">Lieferschein</button>
        </form>
        <?php if (($auftrag['lieferart'] ?? '') === 'abholung'): ?>
        <form method="post" action="<?= BASE_PATH ?>/auftraege/dokument_erstellen.php" style="display:inline;">
            <input type="hidden" name="auftrag_id" value="<?= $id ?>">
            <input type="hidden" name="typ" value="abholzettel">
            <button type="submit" class="btn btn-secondary btn-sm">Abholzettel</button>
        </form>
        <?php endif; ?>
    </div>
    <div style="margin-top:6px;font-size:11px;color:var(--color-text-muted)">
        📧 <strong>Auftragsbestätigung</strong> und <strong>Rechnung</strong> senden beim Erstellen automatisch eine E-Mail an den Kunden.
        Lieferschein und Abholzettel werden nur als PDF erstellt (kein automatisches Mail).
    </div>
    <?php endif; ?>

    <!-- Bereits erzeugte Dokumente (nur bei normalen Aufträgen) -->
    <?php if (!$istKasse && !empty($dokumente)): ?>
        <table class="erp-table" style="max-width:700px;">
            <thead>
                <tr>
                    <th>Typ</th>
                    <th>Dateiname</th>
                    <th>Erstellt am</th>
                    <th>Von</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php
                $typLabels = [
                    'rechnung'             => 'Rechnung',
                    'auftragsbestaetigung' => 'Auftragsbestätigung',
                    'lieferschein'         => 'Lieferschein',
                    'abholzettel'          => 'Abholzettel',
                    'gutschrift'           => 'Rechnungskorrektur',
                    'mahnung'              => 'Mahnung',
                ];
                foreach ($dokumente as $dok): ?>
                <tr>
                    <td><?= htmlspecialchars($typLabels[$dok['typ']] ?? $dok['typ']) ?></td>
                    <td><?= htmlspecialchars($dok['dateiname']) ?></td>
                    <td><?= htmlspecialchars(date('d.m.Y H:i', strtotime($dok['erstellt_am']))) ?></td>
                    <td><?= htmlspecialchars($dok['erstellt_von_name'] ?? '—') ?></td>
                    <td>
                        <a href="<?= BASE_PATH ?>/auftraege/dokument_download.php?auftrag_id=<?= $id ?>&datei=<?= urlencode($dok['dateiname']) ?>"
                           class="btn btn-secondary btn-sm" target="_blank">
                            PDF &darr;
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p style="color:#888; font-size:0.9em;">Noch keine Dokumente erstellt.</p>
    <?php endif; ?>
</div>

<script>
    window.AUFTRAG_ID = <?= $id ?>;
    window.STATUS_AJAX_URL = '<?= BASE_PATH ?>/auftraege/status_ajax.php';
    window.VERSANDART = <?= json_encode([
        'lieferart'        => $auftrag['lieferart'],
        'versandklasse_id' => $auftrag['versandklasse_id'] ? (int)$auftrag['versandklasse_id'] : null,
        'versandkosten'    => (float)$auftrag['versandkosten'],
        'zahlungsstatus'   => $auftrag['zahlungsstatus'],
        'lieferstatus'     => $auftrag['lieferstatus'],
        'klassen'          => $db->query("SELECT id, name, preis_brutto FROM versandklassen ORDER BY sortierung")->fetchAll(PDO::FETCH_ASSOC),
    ], JSON_UNESCAPED_UNICODE) ?>;
    window.STORNO_URL = '<?= BASE_PATH ?>/auftraege/stornieren.php';
    window.ABHOLORT_URL = '<?= BASE_PATH ?>/auftraege/abholort_setzen.php';

    function toggleAbschnitt(bodyId, header) {
        const body   = document.getElementById(bodyId);
        const arrow  = header.querySelector('.toggle-arrow');
        const hidden = body.style.display === 'none';
        body.style.display = hidden ? '' : 'none';
        if (arrow) arrow.textContent = hidden ? '▲' : '▼';
    }
</script>
<script src="<?= BASE_PATH ?>/js/auftraege_detail.js?v=<?= filemtime(__DIR__ . '/../js/auftraege_detail.js') ?>"></script>

<?php require_once __DIR__ . '/../includes/shell_bottom.php'; ?>