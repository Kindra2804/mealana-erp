<?php
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/../src/core/Database.php';

if (!Auth::kann('dashboard.zugriff')) {
    header('Location: ' . BASE_PATH . Auth::startseiteFuerBenutzer());
    exit;
}

$db = Database::getInstance();

// ── Aufträge ────────────────────────────────────────────────────────────────
$auftraegeOffen = (int)$db->query("
    SELECT COUNT(*) FROM auftraege
    WHERE zahlungsstatus NOT IN ('storniert')
      AND lieferstatus NOT IN ('storniert', 'abgeschlossen')
")->fetchColumn();

$auftraegeHeuteNeu = (int)$db->query("
    SELECT COUNT(*) FROM auftraege WHERE DATE(erstellt_am) = CURDATE()
")->fetchColumn();

$picklistenOffen = (int)$db->query("
    SELECT COUNT(*) FROM picklisten WHERE status IN ('offen','gedruckt')
")->fetchColumn();

$bestandsWarnungen = (int)$db->query("
    SELECT COUNT(DISTINCT artikel_id) FROM lagerbestand
    WHERE mindestbestand > 0 AND bestand <= mindestbestand
")->fetchColumn();

// ── Fehlbestand-Zähler (gleiche Logik wie picklisten.php) ───────────────────
// Lieferbereite Aufträge: bezahlt/bar/rechnung + nicht auf offener Pickliste
$lieferbereitRaw = $db->query("
    SELECT a.id
    FROM auftraege a
    WHERE a.lieferstatus IN ('neu','in_bearbeitung','versandbereit','teilgeliefert')
      AND a.zahlungsstatus != 'storniert'
      AND (a.zahlungsstatus = 'bezahlt' OR a.zahlungsart IN ('bar','rechnung','nachnahme'))
      AND a.id NOT IN (
          SELECT pa.auftrag_id FROM pickliste_auftraege pa
          JOIN picklisten pl ON pl.id = pa.pickliste_id
          WHERE pl.status IN ('offen','gedruckt')
      )
")->fetchAll(PDO::FETCH_COLUMN);

$fehlbestandAuftraege = 0;
if (!empty($lieferbereitRaw)) {
    // Positionen für diese Aufträge laden
    $ids      = implode(',', array_map('intval', $lieferbereitRaw));
    $positionen = $db->query("
        SELECT p.auftrag_id, p.artikel_id,
               p.menge - COALESCE(p.menge_geliefert, 0) AS menge
        FROM auftrag_positionen p
        WHERE p.auftrag_id IN ($ids)
          AND p.menge - COALESCE(p.menge_geliefert, 0) > 0
        ORDER BY p.auftrag_id
    ")->fetchAll(PDO::FETCH_ASSOC);

    $posByAuftrag = [];
    foreach ($positionen as $p) {
        $posByAuftrag[$p['auftrag_id']][] = $p;
    }

    // Verfügbarer Bestand (Lager minus offene Reservierungen)
    $bestand = $db->query("
        SELECT artikel_id, COALESCE(SUM(bestand), 0) AS ist
        FROM lagerbestand GROUP BY artikel_id
    ")->fetchAll(PDO::FETCH_KEY_PAIR);

    $res = $db->query("
        SELECT artikel_id, SUM(menge) AS res
        FROM reservierungen WHERE status='offen' GROUP BY artikel_id
    ")->fetchAll(PDO::FETCH_ASSOC);

    $verfuegbar = $bestand;
    foreach ($res as $r) {
        $verfuegbar[$r['artikel_id']] = max(0, ($verfuegbar[$r['artikel_id']] ?? 0) - (int)$r['res']);
    }

    // Greedy-Allocation: ältester Auftrag zuerst (Reihenfolge aus Query)
    $allocated = [];
    foreach ($lieferbereitRaw as $aid) {
        $pos   = $posByAuftrag[$aid] ?? [];
        $ok    = 0;
        $total = count($pos);
        foreach ($pos as $p) {
            $artId     = (int)$p['artikel_id'];
            $needed    = (int)$p['menge'];
            $available = ($verfuegbar[$artId] ?? 0) - ($allocated[$artId] ?? 0);
            if ($available >= $needed) {
                $ok++;
            }
        }
        if ($ok === $total && $total > 0) {
            // Vollständig lieferbar → allokieren
            foreach ($pos as $p) {
                $allocated[(int)$p['artikel_id']] = ($allocated[(int)$p['artikel_id']] ?? 0) + (int)$p['menge'];
            }
        } elseif ($total > 0) {
            $fehlbestandAuftraege++;
        }
    }
}

// ── Umsatz Kasse HEUTE pro Kasse (eigener Umsatz: ohne Fremdrechnung/Spende, siehe PartnerBon) ──
$kassenumsatzHeuteRows = $db->query("
    SELECT k.name, k.kasse_nr, k.aktiv,
           COALESCE(SUM(CASE WHEN b.typ='verkauf' AND b.storniert=0
                             AND DATE(b.erstellt_am)=CURDATE()
                        THEN b.bruttobetrag - b.fremd_betrag - b.spende_betrag ELSE 0 END), 0) AS umsatz_heute
    FROM kassen k
    LEFT JOIN kassen_bons b ON b.kasse_id = k.id
    GROUP BY k.id, k.name, k.kasse_nr, k.aktiv
    ORDER BY k.kasse_nr
")->fetchAll(PDO::FETCH_ASSOC);

$kasseUmsatzHeuteGesamt = array_sum(array_column($kassenumsatzHeuteRows, 'umsatz_heute'));

$kasseUmsatzGestern = (float)$db->query("
    SELECT COALESCE(SUM(bruttobetrag - fremd_betrag - spende_betrag), 0) FROM kassen_bons
    WHERE typ='verkauf' AND storniert=0 AND DATE(erstellt_am)=DATE_SUB(CURDATE(),INTERVAL 1 DAY)
")->fetchColumn();

// ── Umsatz Online-Shops HEUTE pro Shop ──────────────────────────────────────
// auftraege.kanal='woocommerce' für JEDEN Shop (Unterscheidung über shop_id,
// siehe Migration 067) -- storniert zählt nicht als Umsatz, analog zu Kasse.
$onlineUmsatzHeuteRows = $db->query("
    SELECT s.id AS shop_id, s.name,
           COALESCE(SUM(CASE WHEN a.zahlungsstatus != 'storniert' AND a.partner_id IS NULL
                             AND DATE(a.erstellt_am) = CURDATE()
                        THEN a.bruttobetrag ELSE 0 END), 0) AS umsatz_heute,
           -- Partner-Aufträge (Online-Partner, z.B. A-INDRA): nie KG-Umsatz, nur als Info
           COALESCE(SUM(CASE WHEN a.zahlungsstatus != 'storniert' AND a.partner_id IS NOT NULL
                             AND DATE(a.erstellt_am) = CURDATE()
                        THEN a.bruttobetrag ELSE 0 END), 0) AS fremd_heute
    FROM shops s
    LEFT JOIN auftraege a ON a.shop_id = s.id AND a.kanal = 'woocommerce'
    WHERE s.ist_aktiv = 1
    GROUP BY s.id, s.name
    ORDER BY s.name
")->fetchAll(PDO::FETCH_ASSOC);

$onlineUmsatzHeuteGesamt = array_sum(array_column($onlineUmsatzHeuteRows, 'umsatz_heute'));

$onlineUmsatzGestern = (float)$db->query("
    SELECT COALESCE(SUM(bruttobetrag), 0) FROM auftraege
    WHERE kanal = 'woocommerce' AND zahlungsstatus != 'storniert' AND partner_id IS NULL
      AND DATE(erstellt_am) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)
")->fetchColumn();

// ── Umsatz Manuell HEUTE (Telefon-/Laden-Bestellungen ohne Kassenbon) ───────
// Dritter auftraege.kanal-Wert neben 'kasse'/'woocommerce' -- echter Fund beim
// Bau der Statistik-Seite (project_statistik.md): ohne diesen Kanal fehlte ein
// Teil des tatsächlichen Umsatzes in den Dashboard-Kacheln. Kein Pro-Shop-Bezug
// (anders als Online), darum eine einzelne Summe statt einer Zeile pro Shop.
$manuellUmsatzHeute = (float)$db->query("
    SELECT COALESCE(SUM(bruttobetrag), 0) FROM auftraege
    WHERE kanal = 'manuell' AND zahlungsstatus != 'storniert' AND partner_id IS NULL AND DATE(erstellt_am) = CURDATE()
")->fetchColumn();

$manuellUmsatzGestern = (float)$db->query("
    SELECT COALESCE(SUM(bruttobetrag), 0) FROM auftraege
    WHERE kanal = 'manuell' AND zahlungsstatus != 'storniert' AND partner_id IS NULL
      AND DATE(erstellt_am) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)
")->fetchColumn();

$umsatzHeuteGesamt = $kasseUmsatzHeuteGesamt + $onlineUmsatzHeuteGesamt + $manuellUmsatzHeute;
$umsatzGestern      = $kasseUmsatzGestern + $onlineUmsatzGestern + $manuellUmsatzGestern;
$trendHeute = $umsatzGestern > 0
    ? round(($umsatzHeuteGesamt - $umsatzGestern) / $umsatzGestern * 100, 1)
    : null;

// ── Umsatz Kasse MONAT ───────────────────────────────────────────────────────
$kasseUmsatzMonat = (float)$db->query("
    SELECT COALESCE(SUM(bruttobetrag - fremd_betrag - spende_betrag), 0) FROM kassen_bons
    WHERE typ='verkauf' AND storniert=0
      AND YEAR(erstellt_am)=YEAR(CURDATE()) AND MONTH(erstellt_am)=MONTH(CURDATE())
")->fetchColumn();

$kasseUmsatzVormonat = (float)$db->query("
    SELECT COALESCE(SUM(bruttobetrag - fremd_betrag - spende_betrag), 0) FROM kassen_bons
    WHERE typ='verkauf' AND storniert=0
      AND YEAR(erstellt_am)=YEAR(DATE_SUB(CURDATE(),INTERVAL 1 MONTH))
      AND MONTH(erstellt_am)=MONTH(DATE_SUB(CURDATE(),INTERVAL 1 MONTH))
")->fetchColumn();

// ── Umsatz Online-Shops MONAT ────────────────────────────────────────────────
$onlineUmsatzMonat = (float)$db->query("
    SELECT COALESCE(SUM(bruttobetrag), 0) FROM auftraege
    WHERE kanal = 'woocommerce' AND zahlungsstatus != 'storniert' AND partner_id IS NULL
      AND YEAR(erstellt_am)=YEAR(CURDATE()) AND MONTH(erstellt_am)=MONTH(CURDATE())
")->fetchColumn();

$onlineUmsatzVormonat = (float)$db->query("
    SELECT COALESCE(SUM(bruttobetrag), 0) FROM auftraege
    WHERE kanal = 'woocommerce' AND zahlungsstatus != 'storniert' AND partner_id IS NULL
      AND YEAR(erstellt_am)=YEAR(DATE_SUB(CURDATE(),INTERVAL 1 MONTH))
      AND MONTH(erstellt_am)=MONTH(DATE_SUB(CURDATE(),INTERVAL 1 MONTH))
")->fetchColumn();

// ── Umsatz Manuell MONAT ──────────────────────────────────────────────────────
$manuellUmsatzMonat = (float)$db->query("
    SELECT COALESCE(SUM(bruttobetrag), 0) FROM auftraege
    WHERE kanal = 'manuell' AND zahlungsstatus != 'storniert' AND partner_id IS NULL
      AND YEAR(erstellt_am)=YEAR(CURDATE()) AND MONTH(erstellt_am)=MONTH(CURDATE())
")->fetchColumn();

$manuellUmsatzVormonat = (float)$db->query("
    SELECT COALESCE(SUM(bruttobetrag), 0) FROM auftraege
    WHERE kanal = 'manuell' AND zahlungsstatus != 'storniert' AND partner_id IS NULL
      AND YEAR(erstellt_am)=YEAR(DATE_SUB(CURDATE(),INTERVAL 1 MONTH))
      AND MONTH(erstellt_am)=MONTH(DATE_SUB(CURDATE(),INTERVAL 1 MONTH))
")->fetchColumn();

$umsatzMonatGesamt    = $kasseUmsatzMonat + $onlineUmsatzMonat + $manuellUmsatzMonat;
$umsatzVormonatGesamt = $kasseUmsatzVormonat + $onlineUmsatzVormonat + $manuellUmsatzVormonat;
$trendMonat = $umsatzVormonatGesamt > 0
    ? round(($umsatzMonatGesamt - $umsatzVormonatGesamt) / $umsatzVormonatGesamt * 100, 1)
    : null;

$monatsName = date('F Y'); // z.B. "June 2026" → wir formatieren auf Deutsch unten

// ── Offene Forderungen ───────────────────────────────────────────────────────
// tage_ueberfaellig = Tage NACH der Fälligkeit (kann negativ sein, solange die
// 14-Tage-Frist noch läuft) — steuert nur die Ampelfarbe/den Aging-Balken.
// alter_tage = echtes Alter des Auftrags seit Bestellung — das zeigen wir in der
// "Tage"-Spalte an, sonst wirkt die Liste bei jungen Vorkasse-Aufträgen wie eingefroren
// (Jacky-Bugmeldung 2026-07-05: "5+ Tage alt, wird aber mit <1 angezeigt").
$forderungenRows = $db->query("
    SELECT a.id, a.auftrag_nr, a.bruttobetrag, a.erstellt_am,
           a.zahlungsstatus, a.kunden_snapshot,
           COALESCE(SUM(z.betrag), 0) AS bezahlt,
           r.faellig_am,
           DATEDIFF(CURDATE(), COALESCE(r.faellig_am, DATE_ADD(a.erstellt_am, INTERVAL 14 DAY))) AS tage_ueberfaellig,
           DATEDIFF(CURDATE(), a.erstellt_am) AS alter_tage,
           (SELECT COUNT(*) FROM mahnungen m WHERE m.auftrag_id = a.id AND m.typ = 'erinnerung') AS erinnerung_gesendet,
           a.zahlungsart,
           (SELECT COALESCE(SUM(m.gebuehr), 0) FROM mahnungen m WHERE m.auftrag_id = a.id AND m.status = 'versendet' AND m.gebuehr_erlassen_am IS NULL) AS mahngebuehren,
           (SELECT MAX(CASE m.typ WHEN 'mahnung2' THEN 2 WHEN 'mahnung1' THEN 1 END) FROM mahnungen m WHERE m.auftrag_id = a.id AND m.status = 'versendet') AS mahnstufe,
           (SELECT COUNT(*) FROM mahnungen m WHERE m.auftrag_id = a.id AND m.status = 'vorgeschlagen') AS mahnung_vorschlag
    FROM auftraege a
    LEFT JOIN auftrag_zahlungen z ON z.auftrag_id = a.id
    LEFT JOIN rechnungen r ON r.auftrag_id = a.id AND r.storniert = 0
    WHERE a.zahlungsstatus IN ('ausstehend','teilbezahlt')
      AND a.lieferstatus != 'storniert'
      AND a.kanal != 'jtl_archiv'
    GROUP BY a.id, r.faellig_am
    HAVING (a.bruttobetrag + mahngebuehren - bezahlt) > 0.01
    ORDER BY alter_tage DESC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

$forderungenGesamt = (float)$db->query("
    SELECT COALESCE(SUM(a.bruttobetrag - COALESCE(z.bezahlt,0)), 0)
    FROM auftraege a
    LEFT JOIN (SELECT auftrag_id, SUM(betrag) AS bezahlt FROM auftrag_zahlungen GROUP BY auftrag_id) z
           ON z.auftrag_id = a.id
    WHERE a.zahlungsstatus IN ('ausstehend','teilbezahlt') AND a.lieferstatus != 'storniert' AND a.kanal != 'jtl_archiv'
")->fetchColumn();

$forderungenAnzahl = (int)$db->query("
    SELECT COUNT(*) FROM auftraege a
    LEFT JOIN (SELECT auftrag_id, SUM(betrag) AS bezahlt FROM auftrag_zahlungen GROUP BY auftrag_id) z
           ON z.auftrag_id = a.id
    WHERE a.zahlungsstatus IN ('ausstehend','teilbezahlt') AND a.lieferstatus != 'storniert' AND a.kanal != 'jtl_archiv'
      AND (a.bruttobetrag - COALESCE(z.bezahlt,0)) > 0.01
")->fetchColumn();

// >30 Tage = dieselbe Alters-Schwelle, ab der cron/mahnwesen.php Vorkasse-Aufträge
// automatisch storniert (siehe Kommentar oben — der Cron rechnet mit dem Bestellalter,
// nicht mit r.faellig_am).
$forderungenUeberfaellig30 = (int)$db->query("
    SELECT COUNT(*) FROM auftraege a
    LEFT JOIN (SELECT auftrag_id, SUM(betrag) AS bezahlt FROM auftrag_zahlungen GROUP BY auftrag_id) z
           ON z.auftrag_id = a.id
    WHERE a.zahlungsstatus IN ('ausstehend','teilbezahlt')
      AND a.lieferstatus != 'storniert'
      AND a.kanal != 'jtl_archiv'
      AND (a.bruttobetrag - COALESCE(z.bezahlt,0)) > 0.01
      AND DATEDIFF(CURDATE(), a.erstellt_am) >= 30
")->fetchColumn();

$forderungen14bis29 = (int)$db->query("
    SELECT COUNT(*) FROM auftraege a
    LEFT JOIN (SELECT auftrag_id, SUM(betrag) AS bezahlt FROM auftrag_zahlungen GROUP BY auftrag_id) z
           ON z.auftrag_id = a.id
    WHERE a.zahlungsstatus IN ('ausstehend','teilbezahlt')
      AND a.lieferstatus != 'storniert'
      AND a.kanal != 'jtl_archiv'
      AND (a.bruttobetrag - COALESCE(z.bezahlt,0)) > 0.01
      AND DATEDIFF(CURDATE(), a.erstellt_am) BETWEEN 14 AND 29
")->fetchColumn();

// Mahnungen zur Freigabe (Rechnungskunden, Verkauf → Mahnwesen)
$mahnungenAktiv = (int)$db->query("SELECT COUNT(*) FROM mahnungen WHERE status = 'vorgeschlagen'")->fetchColumn();

// Widerrufe aus den Shops: ungeklärt (Cron-Zähler) + Entscheidung offen (Verkauf → Widerrufe)
$widerrufeOffen = (int)$db->query("SELECT (SELECT COALESCE(SUM(widerrufe_ungeklaert), 0) FROM shops WHERE ist_aktiv = 1)
                                        + (SELECT COUNT(*) FROM auftraege WHERE widerruf_status = 'beantragt')")->fetchColumn();

// ── Offene Lieferantenrechnungen (Kreditoren) ───────────────────────────────
// offener_betrag = Rechnungsbetrag minus Summe aller Zahlungen (Überweisung + Guthaben-
// Verrechnung, siehe bestellung_zahlungen) — analog zu den offenen Kunden-Forderungen oben.
$lieferRow = $db->query("
    SELECT COUNT(*) AS anzahl, COALESCE(SUM(offener_betrag), 0) AS summe,
           SUM(CASE WHEN faellig_am < CURDATE() THEN 1 ELSE 0 END) AS ueberfaellig
    FROM (
        SELECT
            b.rechnung_betrag - COALESCE((SELECT SUM(bz.betrag) FROM bestellung_zahlungen bz WHERE bz.bestellung_id = b.id), 0) AS offener_betrag,
            DATE_ADD(b.rechnung_datum, INTERVAL COALESCE(l.zahlungsziel_tage, 0) DAY) AS faellig_am
        FROM bestellungen b
        JOIN lieferanten l ON l.id = b.lieferant_id
        WHERE b.rechnung_nummer IS NOT NULL
    ) x
    WHERE offener_betrag > 0.01
")->fetch(PDO::FETCH_ASSOC);

$lieferRechnungenAnzahl     = (int)$lieferRow['anzahl'];
$lieferRechnungenSumme      = (float)$lieferRow['summe'];
$lieferRechnungenUeberfaellig = (int)$lieferRow['ueberfaellig'];

// ── Letzte offene Aufträge ───────────────────────────────────────────────────
$letzteAuftraege = $db->query("
    SELECT a.id, a.auftrag_nr, a.kanal, a.zahlungsstatus, a.lieferstatus,
           a.bruttobetrag, a.erstellt_am, a.kunden_snapshot
    FROM auftraege a
    WHERE a.zahlungsstatus NOT IN ('storniert')
      AND a.lieferstatus NOT IN ('storniert', 'abgeschlossen')
    ORDER BY a.erstellt_am ASC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

// ── Bestandswarnungen (Top 5 für Tabelle) ───────────────────────────────────
$warnungenListe = $db->query("
    SELECT ar.name, ar.artikelnummer,
           COALESCE(SUM(lb.bestand), 0) AS bestand_gesamt,
           lb.mindestbestand
    FROM lagerbestand lb
    JOIN artikel ar ON ar.id = lb.artikel_id
    WHERE lb.mindestbestand > 0 AND lb.bestand <= lb.mindestbestand
    GROUP BY ar.id, ar.name, ar.artikelnummer, lb.mindestbestand
    ORDER BY bestand_gesamt ASC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

// ── Log: letzte 3 Aktivitäten ───────────────────────────────────────────────
$logEintraege = $db->query("
    SELECT a.aktion, a.referenz_tabelle, a.erstellt_am,
           b.formularname AS benutzer
    FROM aktivitaeten a
    LEFT JOIN benutzer b ON b.id = a.benutzer_id
    ORDER BY a.erstellt_am DESC
    LIMIT 3
")->fetchAll(PDO::FETCH_ASSOC);

// ── Hilfsfunktionen ──────────────────────────────────────────────────────────
function kundenName(?string $snapshot, string $fallback = '— Laufkunde —'): string
{
    if (!$snapshot) return $fallback;
    $d = json_decode($snapshot, true);
    if (!$d) return $fallback;
    if (!empty($d['firmenname'])) return $d['firmenname'];
    if (!empty($d['firma'])) return $d['firma'];
    $name = trim(($d['vorname'] ?? '') . ' ' . ($d['nachname'] ?? ''));
    return $name ?: ($d['name'] ?? '') ?: $fallback;
}

function eur(float $betrag): string
{
    return '€ ' . number_format($betrag, 2, ',', '.');
}

function trendChip(?float $pct): string
{
    if ($pct === null) return '<span style="color:#94a3b8;font-size:12px">— kein Vergleich</span>';
    $farbe = $pct >= 0 ? '#16a34a' : '#dc2626';
    $bg    = $pct >= 0 ? '#f0fdf4' : '#fef2f2';
    $pfeil = $pct >= 0 ? '↑' : '↓';
    return '<span style="background:' . $bg . ';color:' . $farbe . ';padding:2px 8px;border-radius:10px;font-size:12px;font-weight:600">'
        . $pfeil . ' ' . abs($pct) . '%</span>';
}

$monatsNamenDE = [
    'Januar',
    'Februar',
    'März',
    'April',
    'Mai',
    'Juni',
    'Juli',
    'August',
    'September',
    'Oktober',
    'November',
    'Dezember'
];
$aktuellerMonat = $monatsNamenDE[(int)date('n') - 1] . ' ' . date('Y');
$vormonatName   = $monatsNamenDE[(int)date('n', strtotime('-1 month')) - 1];

// ── Kanal-Balken: max über Kasse, Online UND Manuell für relative Breiten ───
$maxKasseUmsatz = max([
    1,
    ...array_column($kassenumsatzHeuteRows, 'umsatz_heute'),
    ...array_column($onlineUmsatzHeuteRows, 'umsatz_heute'),
    $manuellUmsatzHeute,
]);

// ── Seite aufbauen ───────────────────────────────────────────────────────────
$pageTitle    = 'Dashboard';
$activeModule = 'dashboard';
require_once __DIR__ . '/includes/shell_top.php';
?>
<style>
    .db-grid-kpi {
        display: grid;
        grid-template-columns: repeat(5, 1fr);
        gap: 14px;
        margin-bottom: 16px;
    }

    .db-grid-mid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 14px;
        margin-bottom: 16px;
    }

    .db-grid-bot {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 14px;
        margin-bottom: 16px;
    }

    .db-card {
        background: white;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 16px;
        box-shadow: 0 1px 4px rgba(0, 0, 0, .06);
    }

    .db-card-label {
        font-size: 10px;
        font-weight: 700;
        letter-spacing: .7px;
        color: #64748b;
        text-transform: uppercase;
        margin-bottom: 6px;
    }

    .db-card-value {
        font-size: 28px;
        font-weight: 800;
        color: #1e3a5f;
        line-height: 1.1;
    }

    .db-card-sub {
        font-size: 12px;
        color: #64748b;
        margin-top: 4px;
    }

    .db-sep {
        border: none;
        border-top: 1px solid #f1f5f9;
        margin: 10px 0;
    }

    .db-chip {
        display: inline-block;
        padding: 2px 10px;
        border-radius: 10px;
        font-size: 11px;
        font-weight: 600;
    }

    .db-chip-red {
        background: #fef2f2;
        color: #dc2626;
        border: 1px solid #fca5a5;
    }

    .db-chip-amber {
        background: #fff7ed;
        color: #f59e0b;
        border: 1px solid #fcd34d;
    }

    .db-chip-green {
        background: #f0fdf4;
        color: #16a34a;
        border: 1px solid #86efac;
    }

    .db-chip-blue {
        background: #eff6ff;
        color: #2563eb;
        border: 1px solid #bfdbfe;
    }

    .db-chip-gray {
        background: #f1f5f9;
        color: #64748b;
        border: 1px solid #e2e8f0;
    }

    /* Platzhalter Card */
    .db-card-placeholder {
        background: #f8fafc;
        border: 1px dashed #cbd5e1;
        border-radius: 8px;
        padding: 16px;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        min-height: 140px;
        gap: 8px;
    }

    /* Kanal-Balken */
    .db-bar-row {
        display: flex;
        align-items: center;
        gap: 8px;
        margin-bottom: 8px;
    }

    .db-bar-label {
        width: 140px;
        font-size: 12px;
        color: #475569;
        flex-shrink: 0;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .db-bar-track {
        flex: 1;
        height: 12px;
        background: #e2e8f0;
        border-radius: 6px;
        overflow: hidden;
    }

    .db-bar-fill {
        height: 100%;
        border-radius: 6px;
    }

    .db-bar-amt {
        width: 80px;
        text-align: right;
        font-size: 12px;
        font-weight: 600;
        color: #1e3a5f;
        flex-shrink: 0;
    }

    /* Monat-Balken */
    .db-mbar-row {
        display: grid;
        grid-template-columns: 80px 1fr 90px;
        gap: 8px;
        align-items: center;
        margin-bottom: 10px;
    }

    .db-mbar-name {
        font-size: 12px;
        color: #64748b;
    }

    .db-mbar-fill {
        height: 18px;
        border-radius: 4px;
    }

    .db-mbar-val {
        font-size: 12px;
        font-weight: 600;
        color: #1e3a5f;
    }

    /* Tabellen */
    .db-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 12px;
    }

    .db-table th {
        background: #f8fafc;
        color: #64748b;
        font-size: 10px;
        font-weight: 700;
        letter-spacing: .5px;
        text-transform: uppercase;
        padding: 6px 8px;
        text-align: left;
        border-bottom: 1px solid #e2e8f0;
    }

    .db-table td {
        padding: 8px 8px;
        border-bottom: 1px solid #f1f5f9;
        color: #1e3a5f;
        vertical-align: middle;
    }

    .db-table tr:last-child td {
        border-bottom: none;
    }

    .db-table tr:hover td {
        background: #f8fafc;
    }

    /* Mahnwesen-Aktionen */
    .db-aktion-btn {
        border: none;
        border-radius: 4px;
        padding: 4px 8px;
        font-size: 11px;
        font-weight: 600;
        cursor: pointer;
        white-space: nowrap;
    }

    .db-aktion-rot {
        background: #fee2e2;
        color: #dc2626;
    }

    .db-aktion-rot:hover {
        background: #fecaca;
    }

    .db-aktion-orange {
        background: #ffedd5;
        color: #c2410c;
    }

    .db-aktion-orange:hover {
        background: #fed7aa;
    }

    .db-aktion-erledigt {
        color: #16a34a;
        font-size: 11px;
        font-weight: 600;
        white-space: nowrap;
    }

    .db-aktion-btn:disabled {
        opacity: .5;
        cursor: default;
    }

    /* Aging-Balken */
    .db-aging-track {
        display: inline-block;
        width: 120px;
        height: 8px;
        background: #e2e8f0;
        border-radius: 4px;
        vertical-align: middle;
        overflow: hidden;
    }

    .db-aging-fill {
        height: 100%;
        border-radius: 4px;
        display: block;
    }

    /* Warning strip */
    .db-warn-strip {
        background: #fffbeb;
        border: 1px solid #fcd34d;
        border-radius: 6px;
        padding: 8px 14px;
        margin-bottom: 14px;
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: 13px;
    }

    /* Log bar */
    .db-log-bar {
        background: #1e293b;
        border-radius: 6px;
        padding: 8px 14px;
        display: flex;
        align-items: center;
        gap: 16px;
        font-size: 11px;
        font-family: Consolas, monospace;
    }
</style>

<?php if ($bestandsWarnungen > 0): ?>
    <div class="db-warn-strip">
        <span style="font-size:16px">⚠</span>
        <span style="color:#92400e">
            <strong><?= $bestandsWarnungen ?> Artikel</strong> unter Mindestbestand —
            <a href="<?= BASE_PATH ?>/lager/uebersicht.php" style="color:#b45309">Details im Lager →</a>
        </span>
    </div>
<?php endif; ?>

<!-- ── KPI KARTEN ──────────────────────────────────────────────────────────── -->
<div class="db-grid-kpi">

    <!-- Card 1: Aufträge -->
    <div class="db-card">
        <div class="db-card-label">Aufträge</div>
        <div class="db-card-value"><?= $auftraegeOffen ?></div>
        <div class="db-card-sub">
            offen &nbsp;·&nbsp;
            <span style="color:#16a34a;font-weight:600">+<?= $auftraegeHeuteNeu ?> heute</span>
        </div>
        <hr class="db-sep">
        <div style="font-size:12px;color:#64748b;margin-bottom:5px">
            Picklisten offen: <strong style="color:#f59e0b"><?= $picklistenOffen ?></strong>
        </div>
        <?php if ($fehlbestandAuftraege > 0): ?>
            <div style="margin-bottom:5px">
                <a href="<?= BASE_PATH ?>/lager/picklisten.php" style="text-decoration:none">
                    <span class="db-chip db-chip-red">⚠ Fehlbestand: <?= $fehlbestandAuftraege ?> →</span>
                </a>
            </div>
        <?php endif; ?>
        <?php if ($bestandsWarnungen > 0): ?>
            <div style="margin-bottom:5px">
                <a href="<?= BASE_PATH ?>/lager/uebersicht.php" style="text-decoration:none">
                    <span class="db-chip db-chip-amber">⚠ Bestandswarn.: <?= $bestandsWarnungen ?> →</span>
                </a>
            </div>
        <?php endif; ?>
        <div style="margin-top:6px">
            <a href="<?= BASE_PATH ?>/auftraege/liste.php" style="font-size:11px;color:#2563eb">→ Alle Aufträge</a>
        </div>
    </div>

    <!-- Card 2: Umsatz Heute -->
    <div class="db-card">
        <div class="db-card-label">Umsatz Heute</div>
        <div style="display:flex;align-items:baseline;gap:8px">
            <div class="db-card-value"><?= eur($umsatzHeuteGesamt) ?></div>
            <?= trendChip($trendHeute) ?>
        </div>
        <div class="db-card-sub" style="margin-bottom:6px">
            Gestern: <?= eur($umsatzGestern) ?>
        </div>
        <div style="font-size:10px;color:#94a3b8;font-weight:700;margin-bottom:4px">KANAL</div>
        <?php foreach ($kassenumsatzHeuteRows as $row):
            $pct = $maxKasseUmsatz > 0 ? round($row['umsatz_heute'] / $maxKasseUmsatz * 100) : 0;
        ?>
            <div class="db-bar-row">
                <div class="db-bar-label" title="<?= htmlspecialchars($row['name']) ?>">
                    🛒 <?= htmlspecialchars($row['name']) ?>
                </div>
                <div class="db-bar-track">
                    <div class="db-bar-fill" style="width:<?= $pct ?>%;background:<?= $row['aktiv'] ? '#2563eb' : '#cbd5e1' ?>"></div>
                </div>
                <div class="db-bar-amt"><?= eur((float)$row['umsatz_heute']) ?></div>
            </div>
        <?php endforeach; ?>
        <?php foreach ($onlineUmsatzHeuteRows as $row):
            $pct = $maxKasseUmsatz > 0 ? round($row['umsatz_heute'] / $maxKasseUmsatz * 100) : 0;
        ?>
            <div class="db-bar-row">
                <div class="db-bar-label" title="<?= htmlspecialchars($row['name']) ?>">
                    🌐 <?= htmlspecialchars($row['name']) ?>
                </div>
                <div class="db-bar-track">
                    <div class="db-bar-fill" style="width:<?= $pct ?>%;background:#16a34a"></div>
                </div>
                <div class="db-bar-amt"><?= eur((float)$row['umsatz_heute']) ?><?php if ((float)$row['fremd_heute'] > 0): ?>
                    <div style="font-size:10px;color:#64748b;font-weight:400" title="Partner-Aufträge, kein eigener Umsatz">+ <?= eur((float)$row['fremd_heute']) ?> Fremd</div><?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
        <?php $pctManuell = $maxKasseUmsatz > 0 ? round($manuellUmsatzHeute / $maxKasseUmsatz * 100) : 0; ?>
        <div class="db-bar-row">
            <div class="db-bar-label">📞 Manuell</div>
            <div class="db-bar-track">
                <div class="db-bar-fill" style="width:<?= $pctManuell ?>%;background:#f59e0b"></div>
            </div>
            <div class="db-bar-amt"><?= eur($manuellUmsatzHeute) ?></div>
        </div>
    </div>

    <!-- Card 3: Umsatz Monat -->
    <div class="db-card">
        <div class="db-card-label">Umsatz <?= $aktuellerMonat ?></div>
        <div style="display:flex;align-items:baseline;gap:8px">
            <div class="db-card-value"><?= eur($umsatzMonatGesamt) ?></div>
            <?= trendChip($trendMonat) ?>
        </div>
        <div class="db-card-sub"><?= $vormonatName ?>: <?= eur($umsatzVormonatGesamt) ?></div>
        <hr class="db-sep">
        <?php
        $maxMon = max(1, $umsatzMonatGesamt, $umsatzVormonatGesamt);
        $pctAkt  = round($umsatzMonatGesamt  / $maxMon * 100);
        $pctVor  = round($umsatzVormonatGesamt / $maxMon * 100);
        ?>
        <div class="db-mbar-row">
            <div class="db-mbar-name"><?= $vormonatName ?></div>
            <div class="db-mbar-track" style="background:#e2e8f0;border-radius:4px;height:18px;overflow:hidden">
                <div class="db-mbar-fill" style="width:<?= $pctVor ?>%;background:#7ec8e3"></div>
            </div>
            <div class="db-mbar-val"><?= eur($umsatzVormonatGesamt) ?></div>
        </div>
        <div class="db-mbar-row">
            <div class="db-mbar-name" style="font-weight:700;color:#1e3a5f"><?= date('F') ?></div>
            <div class="db-mbar-track" style="background:#e2e8f0;border-radius:4px;height:18px;overflow:hidden">
                <div class="db-mbar-fill" style="width:<?= $pctAkt ?>%;background:#1e3a5f"></div>
            </div>
            <div class="db-mbar-val"><?= eur($umsatzMonatGesamt) ?></div>
        </div>
        <div style="font-size:10px;color:#94a3b8;margin-top:4px">Basis: Kassenbons + Aufträge (Kasse + Online + Manuell)</div>
    </div>

    <!-- Card 4: Offene Forderungen -->
    <div class="db-card">
        <div class="db-card-label">Kunden-Rechnungen</div>
        <div class="db-card-value"><?= eur($forderungenGesamt) ?></div>
        <div class="db-card-sub"><?= $forderungenAnzahl ?> offene Rechnungen</div>
        <hr class="db-sep">
        <?php if ($forderungenUeberfaellig30 > 0): ?>
            <div style="margin-bottom:4px">
                <span class="db-chip db-chip-red">⚠ <?= $forderungenUeberfaellig30 ?> × &gt;30 Tage</span>
            </div>
        <?php endif; ?>
        <?php if ($mahnungenAktiv > 0): ?>
            <div style="margin-bottom:4px">
                <a href="<?= BASE_PATH ?>/auftraege/mahnwesen.php" class="db-chip db-chip-amber" style="text-decoration:none">✉ Mahnungen zur Freigabe: <?= $mahnungenAktiv ?></a>
            </div>
        <?php endif; ?>
        <?php if ($widerrufeOffen > 0): ?>
            <div style="margin-bottom:4px">
                <a href="<?= BASE_PATH ?>/auftraege/widerrufe.php" class="db-chip db-chip-red" style="text-decoration:none">↩ Widerrufe offen: <?= $widerrufeOffen ?></a>
            </div>
        <?php endif; ?>
        <div style="margin-top:8px">
            <a href="<?= BASE_PATH ?>/auftraege/liste.php?zahlung=offen" style="font-size:11px;color:#2563eb">→ Unbezahlte Aufträge</a>
        </div>
    </div>

    <!-- Card 5: Offene Lieferantenrechnungen -->
    <div class="db-card">
        <div class="db-card-label">Lieferanten-Rechnungen</div>
        <div class="db-card-value"><?= eur($lieferRechnungenSumme) ?></div>
        <div class="db-card-sub"><?= $lieferRechnungenAnzahl ?> offene Rechnungen</div>
        <hr class="db-sep">
        <?php if ($lieferRechnungenUeberfaellig > 0): ?>
            <div style="margin-bottom:4px">
                <span class="db-chip db-chip-red">⚠ <?= $lieferRechnungenUeberfaellig ?> überfällig</span>
            </div>
        <?php endif; ?>
        <div style="margin-top:8px">
            <a href="<?= BASE_PATH ?>/buchhaltung/lieferantenrechnungen.php" style="font-size:11px;color:#2563eb">→ Kreditoren-Übersicht</a>
        </div>
    </div>

</div><!-- /db-grid-kpi -->

<!-- ── MITTLERE REIHE: Kanal-Umsatz + Monatsvergleich ──────────────────────── -->
<?php $offeneWerteKompakt = true;
require __DIR__ . '/includes/offene_werte_kacheln.php'; ?>

<?php // Preisschilder, die nicht mehr stimmen (10 Min. zwischengespeichert)
if (Auth::kann('artikel.anzeigen')) {
    require_once __DIR__ . '/../src/modules/schilder/PreisschildService.php';
    try {
        $schilderVeraltet = (new PreisschildService())->anzahlVeraltetGemerkt();
    } catch (Throwable $e) {
        $schilderVeraltet = 0;
    }
    if ($schilderVeraltet > 0): ?>
        <a href="<?= BASE_PATH ?>/schilder/veraltet.php" class="db-card" style="display:block;margin-bottom:16px;text-decoration:none;font-size:13px;color:#b45309">
            🔁 <strong><?= $schilderVeraltet ?> Preisschild<?= $schilderVeraltet === 1 ? '' : 'er' ?></strong> im Laden stimm<?= $schilderVeraltet === 1 ? 't' : 'en' ?> nicht mehr (Preis, Aktion oder Badges geändert) → nachdrucken
        </a>
<?php endif;
} ?>

<div class="db-grid-mid">

    <!-- Umsatz Heute nach Kanal (Detail) -->
    <div class="db-card">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">
            <div style="font-weight:700;font-size:13px;color:#1e3a5f">Umsatz Heute nach Kanal</div>
            <div style="font-size:12px;color:#64748b">Gesamt: <strong><?= eur($umsatzHeuteGesamt) ?></strong></div>
        </div>
        <?php foreach ($kassenumsatzHeuteRows as $row):
            $pct = $maxKasseUmsatz > 0 ? round((float)$row['umsatz_heute'] / $maxKasseUmsatz * 100) : 0;
            $farbe = $row['aktiv'] ? '#1e3a5f' : '#94a3b8';
        ?>
            <div class="db-bar-row" style="margin-bottom:12px">
                <div class="db-bar-label" style="width:160px;font-size:13px">
                    🛒 <?= htmlspecialchars($row['name']) ?>
                </div>
                <div class="db-bar-track" style="height:16px">
                    <div class="db-bar-fill" style="width:<?= $pct ?>%;background:<?= $farbe ?>"></div>
                </div>
                <div class="db-bar-amt" style="font-size:13px"><?= eur((float)$row['umsatz_heute']) ?></div>
            </div>
        <?php endforeach; ?>
        <?php foreach ($onlineUmsatzHeuteRows as $row):
            $pct = $maxKasseUmsatz > 0 ? round((float)$row['umsatz_heute'] / $maxKasseUmsatz * 100) : 0;
        ?>
            <div class="db-bar-row" style="margin-bottom:12px">
                <div class="db-bar-label" style="width:160px;font-size:13px">
                    🌐 <?= htmlspecialchars($row['name']) ?>
                </div>
                <div class="db-bar-track" style="height:16px">
                    <div class="db-bar-fill" style="width:<?= $pct ?>%;background:#16a34a"></div>
                </div>
                <div class="db-bar-amt" style="font-size:13px"><?= eur((float)$row['umsatz_heute']) ?><?php if ((float)$row['fremd_heute'] > 0): ?>
                    <div style="font-size:11px;color:#64748b;font-weight:400" title="Partner-Aufträge, kein eigener Umsatz">+ <?= eur((float)$row['fremd_heute']) ?> Fremd</div><?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
        <?php $pctManuellDetail = $maxKasseUmsatz > 0 ? round($manuellUmsatzHeute / $maxKasseUmsatz * 100) : 0; ?>
        <div class="db-bar-row" style="margin-bottom:12px">
            <div class="db-bar-label" style="width:160px;font-size:13px">📞 Manuell</div>
            <div class="db-bar-track" style="height:16px">
                <div class="db-bar-fill" style="width:<?= $pctManuellDetail ?>%;background:#f59e0b"></div>
            </div>
            <div class="db-bar-amt" style="font-size:13px"><?= eur($manuellUmsatzHeute) ?></div>
        </div>
    </div>

    <!-- Monatsvergleich -->
    <div class="db-card">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">
            <div style="font-weight:700;font-size:13px;color:#1e3a5f">
                <?= $aktuellerMonat ?> vs. <?= $vormonatName ?>
            </div>
            <?= trendChip($trendMonat) ?>
        </div>
        <?php $maxMon2 = max(1, $umsatzMonatGesamt, $umsatzVormonatGesamt); ?>
        <div style="margin-bottom:14px">
            <div class="db-mbar-row" style="grid-template-columns:90px 1fr 110px;margin-bottom:8px">
                <div class="db-mbar-name"><?= $vormonatName ?></div>
                <div style="background:#e2e8f0;border-radius:4px;height:22px;overflow:hidden">
                    <div style="width:<?= round($umsatzVormonatGesamt / $maxMon2 * 100) ?>%;height:100%;background:#7ec8e3;border-radius:4px"></div>
                </div>
                <div class="db-mbar-val"><?= eur($umsatzVormonatGesamt) ?></div>
            </div>
            <div class="db-mbar-row" style="grid-template-columns:90px 1fr 110px">
                <div class="db-mbar-name" style="font-weight:700;color:#1e3a5f"><?= date('F') ?></div>
                <div style="background:#e2e8f0;border-radius:4px;height:22px;overflow:hidden">
                    <div style="width:<?= round($umsatzMonatGesamt / $maxMon2 * 100) ?>%;height:100%;background:#1e3a5f;border-radius:4px"></div>
                </div>
                <div class="db-mbar-val"><?= eur($umsatzMonatGesamt) ?></div>
            </div>
        </div>
        <div style="font-size:11px;color:#94a3b8;margin-top:6px">
            Basis: Kassenbons + Aufträge (Kasse + Online + Manuell)
        </div>
    </div>

</div><!-- /db-grid-mid -->

<!-- ── UNTERE REIHE: Offene Aufträge + Forderungen Aging ───────────────────── -->
<div class="db-grid-bot">

    <!-- Offene Aufträge -->
    <div class="db-card" style="padding:0">
        <div style="padding:14px 16px 10px;display:flex;justify-content:space-between;align-items:center">
            <div style="font-weight:700;font-size:13px;color:#1e3a5f">Offene Aufträge</div>
            <a href="<?= BASE_PATH ?>/auftraege/liste.php" style="font-size:11px;color:#2563eb">alle <?= $auftraegeOffen ?> →</a>
        </div>
        <table class="db-table">
            <thead>
                <tr>
                    <th>Auftrag</th>
                    <th>Kunde</th>
                    <th style="text-align:right">Betrag</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($letzteAuftraege as $a):
                    $zStatus = match ($a['zahlungsstatus']) {
                        'bezahlt'      => ['label' => 'bezahlt',    'class' => 'db-chip-green'],
                        'teilbezahlt'  => ['label' => 'teilbez.',   'class' => 'db-chip-amber'],
                        'ausstehend'   => ['label' => 'offen',      'class' => 'db-chip-red'],
                        'storniert'    => ['label' => 'storniert',  'class' => 'db-chip-gray'],
                        default        => ['label' => $a['zahlungsstatus'], 'class' => 'db-chip-gray'],
                    };
                ?>
                    <tr>
                        <td><a href="<?= BASE_PATH ?>/auftraege/detail.php?id=<?= $a['id'] ?? '' ?>" style="color:#2563eb;font-weight:600;text-decoration:none">
                                <?= htmlspecialchars($a['auftrag_nr']) ?>
                            </a></td>
                        <td style="max-width:130px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                            <?php if ($a['kanal'] === 'kasse'): ?>
                                <span style="color:#94a3b8">🛒 Kasse</span>
                            <?php else: ?>
                                <?= htmlspecialchars(kundenName($a['kunden_snapshot'])) ?>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:right;font-weight:600"><?= eur((float)$a['bruttobetrag']) ?></td>
                        <td><span class="db-chip <?= $zStatus['class'] ?>"><?= $zStatus['label'] ?></span></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($letzteAuftraege)): ?>
                    <tr>
                        <td colspan="4" style="text-align:center;color:#94a3b8;padding:20px">Keine offenen Aufträge</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Kunden-Rechnungen Aging -->
    <div class="db-card" style="padding:0">
        <div style="padding:14px 16px 10px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:6px">
            <div style="font-weight:700;font-size:13px;color:#1e3a5f">Offene Kundenrechnungen</div>
            <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
                <?php if ($forderungen14bis29 > 0): ?>
                    <a href="<?= BASE_PATH ?>/auftraege/liste.php?zahlung=offen&amp;alter=14bis29" class="db-chip db-chip-amber" style="text-decoration:none">14+ Tage: <?= $forderungen14bis29 ?> Stk.</a>
                <?php endif; ?>
                <?php if ($forderungenUeberfaellig30 > 0): ?>
                    <a href="<?= BASE_PATH ?>/auftraege/liste.php?zahlung=offen&amp;alter=ab30" class="db-chip db-chip-red" style="text-decoration:none">30+ Tage: <?= $forderungenUeberfaellig30 ?> Stk.</a>
                <?php endif; ?>
                <a href="<?= BASE_PATH ?>/auftraege/liste.php?zahlung=offen" style="font-size:11px;color:#2563eb;line-height:20px">alle (<?= $forderungenAnzahl ?>) →</a>
            </div>
        </div>
        <table class="db-table">
            <thead>
                <tr>
                    <th>Kunde</th>
                    <th style="text-align:right">Betrag</th>
                    <th style="text-align:center">Tage</th>
                    <th>Aging</th>
                    <th>Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($forderungenRows as $f):
                    // Alter_tage = echtes Bestellalter — dieselbe Kennzahl, die auch
                    // cron/mahnwesen.php für die 14-/30-Tage-Schwellen verwendet (Erinnerung/
                    // Storno hängen dort NICHT an r.faellig_am, sondern rein am Bestelldatum).
                    // Ampelfarbe richtet sich deshalb nach denselben Schwellen, damit die
                    // Dashboard-Anzeige vorwegnimmt, was der Cronjob als Nächstes tun wird.
                    $tage = (int)$f['alter_tage'];
                    // Rechnung: Mahnwesen rechnet ab Fälligkeit (MahnwesenService) — Tage = Tage nach
                    // Fälligkeit, Ampel nach Mahnstufe statt nach Bestellalter
                    $istRechnung = $f['zahlungsart'] === 'rechnung';
                    if ($istRechnung) $tage = (int)$f['tage_ueberfaellig'];
                    if ($istRechnung) {
                        $stufe = (int)$f['mahnstufe'];
                        [$agingFarbe, $agingPct] = $stufe >= 2 ? ['#dc2626', 100] : ($stufe === 1 ? ['#f59e0b', 66]
                            : ($f['erinnerung_gesendet'] > 0 ? ['#fb923c', 33] : ($tage > 0 ? ['#fb923c', 20] : ['#86efac', 10])));
                    } elseif ($tage >= 30) {
                        $agingFarbe = '#dc2626';
                        $agingPct = min(100, 33 + $tage);
                    } elseif ($tage >= 14) {
                        $agingFarbe = '#f59e0b';
                        $agingPct = 50;
                    } elseif ($tage >= 7) {
                        $agingFarbe = '#fb923c';
                        $agingPct = 25;
                    } else {
                        $agingFarbe = '#86efac';
                        $agingPct = 10;
                    }
                    $offen = (float)$f['bruttobetrag'] + (float)$f['mahngebuehren'] - (float)$f['bezahlt'];
                ?>
                    <tr>
                        <td style="max-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                            <?= htmlspecialchars(kundenName($f['kunden_snapshot'], 'Unbekannt')) ?>
                        </td>
                        <td style="text-align:right;font-weight:600"><?= eur($offen) ?></td>
                        <td style="text-align:center;font-weight:700;color:<?= $istRechnung ? $agingFarbe : ($tage >= 30 ? '#dc2626' : ($tage >= 14 ? '#f59e0b' : '#64748b')) ?>"
                            <?= $istRechnung ? 'title="Tage nach Fälligkeit der Rechnung"' : '' ?>>
                            <?= $istRechnung && $tage <= 0 ? '–' : $tage ?>
                        </td>
                        <td>
                            <span class="db-aging-track">
                                <span class="db-aging-fill" style="width:<?= min(100, $agingPct) ?>%;background:<?= $agingFarbe ?>"></span>
                            </span>
                        </td>
                        <td>
                            <?php if ($istRechnung): ?>
                                <?php if ($f['mahnung_vorschlag'] > 0): ?>
                                    <a href="<?= BASE_PATH ?>/auftraege/mahnwesen.php" class="db-aktion-btn db-aktion-orange" style="text-decoration:none">→ Mahnung freigeben</a>
                                <?php elseif ($f['mahnstufe']): ?>
                                    <span class="db-aktion-erledigt">✓ <?= (int)$f['mahnstufe'] ?>. Mahnung</span>
                                <?php elseif ($f['erinnerung_gesendet'] > 0): ?>
                                    <span class="db-aktion-erledigt">✓ Erinnerung</span>
                                <?php elseif ($tage > 0): ?>
                                    <button type="button" class="db-aktion-btn db-aktion-orange" data-auftrag-id="<?= $f['id'] ?>" data-aktion="erinnerung">→ Erinnerung senden</button>
                                <?php endif; ?>
                            <?php elseif ($tage >= 30): ?>
                                <button type="button" class="db-aktion-btn db-aktion-rot" data-auftrag-id="<?= $f['id'] ?>" data-aktion="stornierung">⚠ Stornieren?</button>
                            <?php elseif ($tage >= 14 && $f['erinnerung_gesendet'] > 0): ?>
                                <span class="db-aktion-erledigt">✓ Mail gesendet</span>
                            <?php elseif ($tage >= 14): ?>
                                <button type="button" class="db-aktion-btn db-aktion-orange" data-auftrag-id="<?= $f['id'] ?>" data-aktion="erinnerung">→ Erinnerung senden</button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($forderungenRows)): ?>
                    <tr>
                        <td colspan="5" style="text-align:center;color:#16a34a;padding:20px">✓ Alle Rechnungen beglichen</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

</div><!-- /db-grid-bot -->

<!-- ── LOG BAR (Platzhalter — wird mit Shell-Footer ausgebaut) ─────────────── -->
<div class="db-log-bar">
    <span style="color:#7ec8e3;font-weight:700">▶ LOG</span>
    <?php foreach ($logEintraege as $log):
        $aktion = $log['aktion'] ?? '';
        $farbe  = str_contains($aktion, 'loeschen') ? '#f87171'
            : (str_contains($aktion, 'anlegen')  ? '#4ade80' : '#60a5fa');
    ?>
        <span>
            <span style="color:<?= $farbe ?>">●</span>
            <span style="color:#64748b"><?= date('H:i', strtotime($log['erstellt_am'])) ?></span>
            <span style="color:#a0aec0"><?= htmlspecialchars($aktion) ?></span>
            <span style="color:#64748b">(<?= htmlspecialchars($log['benutzer'] ?? '—') ?>)</span>
        </span>
    <?php endforeach; ?>
    <?php if (empty($logEintraege)): ?>
        <span style="color:#4a5568">Keine Aktivitäten</span>
    <?php endif; ?>
</div>

<script src="<?= BASE_PATH ?>/js/dashboard.js"></script>

<?php require_once __DIR__ . '/includes/shell_bottom.php'; ?>