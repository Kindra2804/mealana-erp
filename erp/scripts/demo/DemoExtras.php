<?php

require_once __DIR__ . '/../../src/core/Encryption.php';
require_once __DIR__ . '/../../src/modules/gutscheine/GutscheinService.php';
require_once __DIR__ . '/../../src/modules/haendler/HaendlerService.php';
require_once __DIR__ . '/../../src/modules/partner/MietRechnungService.php';
require_once __DIR__ . '/../../src/modules/verpackung/VerpackungService.php';

/**
 * Demo-Teil 4: Beispiele für Seiten, die sonst leer blieben (Auffälligkeiten #20/#30).
 *
 * Gutscheine, Preis-Aktion, Mengen-Aktion, Inventur, Partner mit Mietfach, Händler-Außenlager,
 * Lagerplätze, Newsletter mit Empfängern, Shop-Bilder (Slider + Kacheln), Shop-Menü und Verpackungen.
 * Läuft NACH DemoVerkauf (Lagerbestand steht dann fest). Datum immer relativ zu heute.
 */
class DemoExtras
{
    private PDO $db;
    private int $buero;
    private int $endkunden;

    public function __construct(private DemoBasis $b)
    {
        $this->db = $b->db;
        $this->buero = $b->ids['mitarbeiter'][0];
        $this->endkunden = (int)$this->db->query("SELECT id FROM kundengruppen ORDER BY ist_standard DESC, id LIMIT 1")->fetchColumn();
        $_SESSION = ['benutzer' => ['id' => $this->buero]];   // Dienste loggen auf den Büro-Benutzer
    }

    public function erzeugen(): void
    {
        $logStart = (int)$this->db->query("SELECT COALESCE(MAX(id), 0) FROM aktivitaeten")->fetchColumn();
        $this->gutscheine();
        $this->preisAktion();
        $this->mengenAktion();
        $this->lagerplaetze();
        $this->inventur();
        $this->partnerUndMietfach();
        $this->haendler();
        $this->newsletter();
        $this->shopBilderUndMenue();
        $this->verpackungen();
        // Die Dienste oben loggen mit „jetzt“ – im Laufband sähe das aus, als wäre alles gerade passiert
        $this->db->prepare("DELETE FROM aktivitaeten WHERE id > ?")->execute([$logStart]);
        $this->b->log('Extras: Gutscheine, Aktionen, Lagerplätze, Inventur, Partner/Mietfach, Händler, Newsletter, Shop-Bilder + Menü, Verpackungen');
    }

    // ── Gutscheine ────────────────────────────────────────────────────────

    private function gutscheine(): void
    {
        $svc = new GutscheinService();
        $faelle = [   // [Betrag, vor Tagen, eingelöst, Empfänger, Kanal]
            [50, 300, 50, 'Maria', 'kasse'], [30, 210, 30, null, 'kasse'], [100, 150, 64.30, 'Familie Huber', 'erp'],
            [25, 90, 0, null, 'kasse'], [40, 45, 12.90, 'Sabine', 'kasse'], [75, 20, 0, 'Oma Rosi', 'erp'],
            [20, 8, 0, null, 'kasse'], [50, 2, 0, 'Lisa', 'erp'],
        ];
        foreach ($faelle as [$betrag, $tage, $eingeloest, $empf, $kanal]) {
            $am = $this->b->vorTagen($tage, 9, 17);
            $status = $eingeloest <= 0 ? 'aktiv' : ($eingeloest >= $betrag ? 'eingeloest' : 'teilweise');
            $id = $this->b->ins('gutscheine', [
                'code' => $svc->generiereEindeutigenCode(), 'betrag' => $betrag, 'restguthaben' => round($betrag - $eingeloest, 2),
                'gueltig_bis' => date('Y-m-d', strtotime($am) + 3650 * 86400), 'status' => $status,
                'empfaenger_name' => $empf, 'versandart' => 'selbst_ausdrucken',
                'grusstext' => $empf ? 'Alles Liebe und viel Freude beim Handarbeiten!' : null,
                'kanal_erstellt' => $kanal, 'ausgestellt_von' => $this->buero, 'erstellt_am' => $am, 'aktualisiert_am' => $am,
            ]);
            $this->b->ins('gutschein_transaktionen', ['gutschein_id' => $id, 'betrag' => $betrag, 'kanal' => $kanal === 'kasse' ? 'kasse' : 'erp',
                'notiz' => 'Gutschein ausgestellt', 'benutzer_id' => $this->buero, 'erstellt_am' => $am]);
            if ($eingeloest > 0) {
                $this->b->ins('gutschein_transaktionen', ['gutschein_id' => $id, 'betrag' => -$eingeloest, 'kanal' => 'kasse',
                    'notiz' => 'Eingelöst an der Kasse', 'benutzer_id' => $this->b->ids['mitarbeiter'][1],
                    'erstellt_am' => $this->b->vorTagen(max(0, $tage - mt_rand(5, 30)), 9, 17)]);
            }
        }
    }

    // ── Aktionen ──────────────────────────────────────────────────────────

    /** „Winter-Sale −20 %“ auf Alpaka & Mohair: Aktions-Kategorie, Zeitraum, Aktionspreise je Vater */
    private function preisAktion(): void
    {
        $quelle = $this->b->ids['kat']['Alpaka & Mohair'];
        $kat = $this->b->ins('kategorien', ['name' => 'Winter-Sale', 'parent_id' => null, 'sortierung' => 90, 'aktiv' => 1, 'ist_aktions_kategorie' => 1]);
        $aktion = $this->b->ins('aktionen', ['name' => 'Winter-Sale −20 %', 'beschreibung' => 'Alpaka & Mohair zum Kuscheln – 20 % günstiger',
            'gestartet' => 1, 'erstellt_am' => $this->b->vorTagen(12)]);
        $this->b->ins('aktionen_kategorien', ['aktion_id' => $aktion, 'kategorie_id' => $kat,
            'gueltig_ab' => date('Y-m-d', strtotime('-7 days')), 'gueltig_bis' => date('Y-m-d', strtotime('+21 days'))]);
        $this->db->prepare("INSERT IGNORE INTO artikel_kategorien (artikel_id, kategorie_id)
                            SELECT artikel_id, ? FROM artikel_kategorien WHERE kategorie_id = ?")->execute([$kat, $quelle]);
        $st = $this->db->prepare("SELECT a.id, p.brutto_vk, p.netto_vk FROM artikel a
            JOIN artikel_kategorien ak ON ak.artikel_id = a.id AND ak.kategorie_id = ?
            JOIN artikel_preise p ON p.artikel_id = a.id AND p.kundengruppen_id = ? AND p.gueltig_ab IS NULL
            WHERE a.vaterartikel_id IS NULL");
        $st->execute([$quelle, $this->endkunden]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $this->b->ins('aktionen_artikel_preise', ['aktion_id' => $aktion, 'artikel_id' => $p['id'], 'kundengruppen_id' => $this->endkunden,
                'brutto_vk' => round($p['brutto_vk'] * 0.8, 1), 'netto_vk' => round($p['netto_vk'] * 0.8, 2)]);
        }
    }

    /** „3 für 2“ auf Sockenwolle in den Shops mit Sockengarn + an der Kasse */
    private function mengenAktion(): void
    {
        $id = $this->b->ins('mengen_aktionen', ['name' => 'Sockenwolle 3 für 2', 'art' => 'kauf_x_zahl_y', 'menge' => 3, 'zahl_menge' => 2,
            'badge_text' => '3 für 2', 'gueltig_ab' => date('Y-m-d', strtotime('-10 days')), 'gueltig_bis' => date('Y-m-d', strtotime('+30 days')),
            'aktiv' => 1, 'an_kasse' => 1, 'erstellt_am' => $this->b->vorTagen(11)]);
        $this->b->ins('mengen_aktion_kategorien', ['aktion_id' => $id, 'kategorie_id' => $this->b->ids['kat']['Sockenwolle']]);
        foreach ([$this->b->ids['shops'][0], $this->b->ids['shops'][2]] as $shop) $this->b->ins('mengen_aktion_shops', ['aktion_id' => $id, 'shop_id' => $shop]);
    }

    // ── Lager ─────────────────────────────────────────────────────────────

    /** Zentrallager: Regale A–D mit je 6 Fächern, Bestand nach Warengruppe einsortiert */
    private function lagerplaetze(): void
    {
        $lager = $this->b->ids['lager']['zentral'];
        $plaetze = [];
        foreach (['A' => 'Garne', 'B' => 'Garne', 'C' => 'Stoffe', 'D' => 'Kurzwaren'] as $regal => $bereich) {
            for ($f = 1; $f <= 6; $f++) {
                $fach = str_pad((string)$f, 2, '0', STR_PAD_LEFT);
                $plaetze[$bereich][] = $this->b->ins('lagerplaetze', ['lager_id' => $lager, 'bereich' => $bereich, 'regal' => $regal, 'fach' => $fach,
                    'bezeichnung' => "$regal-$fach", 'sortierung' => sprintf('%s-%s', $regal, $fach), 'aktiv' => 1]);
            }
        }
        $st = $this->db->prepare("SELECT lb.id, lb.artikel_id, lb.bestand, COALESCE(v.artikeltyp_id, a.artikeltyp_id) typ, COALESCE(a.vaterartikel_id, a.id) vater
            FROM lagerbestand lb JOIN artikel a ON a.id = lb.artikel_id LEFT JOIN artikel v ON v.id = a.vaterartikel_id
            WHERE lb.lager_id = ? AND lb.bestand > 0 ORDER BY vater, a.id");
        $st->execute([$lager]);
        $zaehler = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $bereich = match ((int)$r['typ']) { 1 => 'Garne', 3 => 'Stoffe', default => 'Kurzwaren' };
            // ein Vater-Artikel bleibt beisammen in einem Fach
            $zaehler[$bereich][$r['vater']] ??= count($zaehler[$bereich] ?? []);
            $platz = $plaetze[$bereich][$zaehler[$bereich][$r['vater']] % count($plaetze[$bereich])];
            $this->b->ins('lagerbestand_lagerplaetze', ['lagerbestand_id' => $r['id'], 'lagerplatz_id' => $platz, 'menge' => $r['bestand']]);
            $this->db->prepare("UPDATE artikel SET stammplatz_id = ? WHERE id = ?")->execute([$platz, $r['artikel_id']]);
        }
    }

    /** Abgeschlossene Inventur „Stricknadeln“ im Ladengeschäft vor gut einem Monat (alles gestimmt) */
    private function inventur(): void
    {
        $kat = $this->b->ids['kat']['Stricknadeln'];
        $laden = $this->b->ids['lager']['laden'];
        $start = $this->b->vorTagen(38, 8, 9);
        $lauf = $this->b->ins('inventur_laeufe', ['scope_tabelle' => 'kategorien', 'scope_id' => $kat, 'lager_id' => null,
            'scope_bezeichnung' => 'Stricknadeln', 'blind_modus' => 1, 'status' => 'abgeschlossen', 'notiz' => 'Jahresinventur Kurzwaren',
            'benutzer_id' => $this->buero, 'gestartet_am' => $start, 'beendet_am' => date('Y-m-d H:i:s', strtotime($start) + 5400)]);
        $st = $this->db->prepare("SELECT lb.artikel_id, lb.lager_id, lb.charge, lb.bestand FROM lagerbestand lb
            JOIN artikel_kategorien ak ON ak.artikel_id = lb.artikel_id AND ak.kategorie_id = ? WHERE lb.lager_id = ?");
        $st->execute([$kat, $laden]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $i => $r) {
            $this->b->ins('inventur_positionen', ['inventur_lauf_id' => $lauf, 'artikel_id' => $r['artikel_id'], 'lager_id' => $r['lager_id'],
                'charge' => $r['charge'], 'soll_menge' => $r['bestand'], 'ist_menge' => $r['bestand'], 'status' => 'gezaehlt',
                'gezaehlt_von' => $this->b->ids['mitarbeiter'][2], 'gezaehlt_am' => date('Y-m-d H:i:s', strtotime($start) + 300 + $i * 120),
                'erstellt_am' => $start]);
        }
    }

    // ── Partner, Händler ──────────────────────────────────────────────────

    /** Zwei Partner mit gemietetem Regalfach, Fachmiete monatlich verrechnet */
    private function partnerUndMietfach(): void
    {
        $faecher = [];
        foreach (range(1, 6) as $n) {
            $faecher[] = $this->b->ins('mietfaecher', ['fach_bezeichnung' => 'Fach ' . $n, 'ort_beschreibung' => 'Partnerregal beim Eingang, ' . ($n <= 3 ? 'oben' : 'unten'),
                'laenge_cm' => 60, 'breite_cm' => 40, 'hoehe_cm' => 35, 'standard_preis' => 25, 'aktiv' => 1]);
        }
        $partner = [
            ['name' => 'Farbenspiel – Lisa Muster', 'typ' => 'fremdrechnung', 'kleinunternehmer' => 1, 'strasse' => 'Gartenweg 4', 'plz' => '4040', 'ort' => 'Linz',
             'ku_text' => 'Kleinunternehmerin gem. § 6 Abs. 1 Z 27 UStG – keine Umsatzsteuer ausgewiesen', 'email' => 'lisa@farbenspiel.example',
             'notiz' => 'Handgefärbte Sockenwolle, Kommission im Fach 2', 'fach' => 1, 'monate' => 8],
            ['name' => 'Strickkreis Urfahr', 'typ' => 'spende', 'kleinunternehmer' => 0, 'strasse' => 'Pfarrplatz 2', 'plz' => '4040', 'ort' => 'Linz',
             'ku_text' => null, 'email' => 'strickkreis@example.org', 'zvr_nummer' => '123456789',
             'notiz' => 'Gestrickte Mützen für den guten Zweck', 'fach' => 4, 'monate' => 4],
        ];
        foreach ($partner as $p) {
            $fach = $p['fach']; $monate = $p['monate']; unset($p['fach'], $p['monate']);
            $id = $this->b->ins('partner', $p + ['land' => 'AT', 'aktiv' => 1, 'erstellt_am' => $this->b->vorTagen($monate * 31)]);
            $this->b->ins('mietfach_mietvertraege', ['mietfach_id' => $faecher[$fach], 'partner_id' => $id, 'mietbetrag_monatlich' => 25,
                'mwst_satz' => 20, 'mietbeginn' => date('Y-m-01', strtotime("-$monate months")), 'notiz' => null]);
        }
        // Monat für Monat wie der Cron (2 Tage vor Monatsende), Datum nachziehen; bis auf den laufenden Monat bezahlt
        $svc = new MietRechnungService();
        for ($m = 8; $m >= 0; $m--) {
            $stichtag = date('Y-m-d', strtotime(date('Y-m-01', strtotime("-$m months")) . ' +1 month -3 days'));
            if (strtotime($stichtag) > time()) $stichtag = date('Y-m-d');
            $vorher = (int)$this->db->query("SELECT COALESCE(MAX(id), 0) FROM miet_rechnungen")->fetchColumn();
            $erg = $svc->verrechnen($this->buero, $stichtag);
            foreach ($erg['fehler'] ?? [] as $f) $this->b->log('Fachmiete: ' . $f);
            $st = $this->db->prepare("SELECT id, auftrag_id, rechnung_id, betrag_brutto FROM miet_rechnungen WHERE id > ?");
            $st->execute([$vorher]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $faellig = date('Y-m-d', strtotime($stichtag) + 14 * 86400);
                $this->db->prepare("UPDATE miet_rechnungen SET erstellt_am = ?, faellig_am = ? WHERE id = ?")->execute([$stichtag, $faellig, $r['id']]);
                $this->db->prepare("UPDATE rechnungen SET erstellt_am = ?, faellig_am = ?, leistungsdatum = ? WHERE id = ?")->execute([$stichtag . ' 06:00:00', $faellig, $stichtag, $r['rechnung_id']]);
                $this->db->prepare("UPDATE auftraege SET erstellt_am = ? WHERE id = ?")->execute([$stichtag . ' 06:00:00', $r['auftrag_id']]);
                $bezahlt = date('Y-m-d', strtotime($stichtag) + mt_rand(2, 10) * 86400);
                if (strtotime($bezahlt) >= strtotime('today')) continue;
                $this->b->ins('auftrag_zahlungen', ['auftrag_id' => $r['auftrag_id'], 'betrag' => $r['betrag_brutto'], 'buchungsdatum' => $bezahlt,
                    'zahlungsweg' => 'ueberweisung', 'notiz' => 'Fachmiete', 'erfasst_am' => $bezahlt . ' 09:00:00', 'erfasst_von' => $this->buero]);
                $this->db->prepare("UPDATE auftraege SET zahlungsstatus = 'bezahlt', bezahlt_am = ? WHERE id = ?")->execute([$bezahlt . ' 09:00:00', $r['auftrag_id']]);
                $this->db->prepare("UPDATE miet_rechnungen SET status = 'bezahlt', bezahlt_am = ? WHERE id = ?")->execute([$bezahlt, $r['id']]);
            }
        }
    }

    /** Händler mit Außenlager (Kommission): erste Lieferung vor zwei Monaten */
    private function haendler(): void
    {
        $haendler = array_values(array_filter($this->b->ids['kunden'], fn($k) => $k['haendler']));
        if (!$haendler) return;
        $kunde = $haendler[0]['id'];
        $svc = new HaendlerService();
        $svc->setStandardRabatt(40);   // Händlerpreis = VK − 40 %
        $erg = $svc->lagerAnlegen($kunde);
        if (!$erg['erfolg']) { $this->b->log('Händler: ' . implode(' ', $erg['fehler'])); return; }
        $zentral = $this->b->ids['lager']['zentral'];
        $st = $this->db->prepare("SELECT lb.artikel_id FROM lagerbestand lb JOIN artikel a ON a.id = lb.artikel_id
            JOIN artikel_kategorien ak ON ak.artikel_id = a.id AND ak.kategorie_id = ?
            WHERE lb.lager_id = ? AND lb.bestand >= 10 AND a.partner_id IS NULL GROUP BY lb.artikel_id ORDER BY lb.artikel_id LIMIT 8");
        $st->execute([$this->b->ids['kat']['Sockenwolle'], $zentral]);
        $pos = array_map(fn($id) => ['artikel_id' => $id, 'menge' => 5], $st->fetchAll(PDO::FETCH_COLUMN));
        $r = $svc->buchen($kunde, 'lieferung', $pos, 'Erstausstattung Kommission', $this->buero, $zentral);
        if (!$r['erfolg']) { $this->b->log('Händler-Lieferung: ' . implode(' ', $r['fehler'])); return; }
        $am = $this->b->vorTagen(60, 10, 11);
        $this->db->prepare("UPDATE haendler_belege SET erstellt_am = ? WHERE kunde_id = ?")->execute([$am, $kunde]);
        $this->db->prepare("UPDATE lager_bewegungen SET erstellt_am = ? WHERE erstellt_am >= CURDATE() AND referenz LIKE '%HL-%'")->execute([$am]);
    }

    // ── Newsletter ────────────────────────────────────────────────────────

    private function newsletter(): void
    {
        $shop = $this->b->ids['shops'][0];
        $kunden = array_values(array_filter($this->b->ids['kunden'], fn($k) => !$k['haendler'] && $k['email']));
        shuffle($kunden);
        $empfaenger = [];
        foreach (array_slice($kunden, 0, 160) as $i => $k) {
            $am = $this->b->vorTagen(mt_rand(20, 360), 7, 22);
            $status = $i < 148 ? 'aktiv' : ($i < 154 ? 'abgemeldet' : 'ausstehend');
            $id = $this->b->ins('newsletter_empfaenger', ['shop_id' => $shop, 'email_enc' => Encryption::encrypt(strtolower($k['email'])),
                'email_hash' => Encryption::hash(strtolower($k['email'])), 'vorname_enc' => Encryption::encrypt($k['vorname']),
                'nachname_enc' => Encryption::encrypt($k['nachname']), 'kunden_id' => $k['id'], 'status' => $status,
                'quelle' => $this->b->eins(['shop', 'shop', 'kasse', 'jtl_import']), 'eingetragen_am' => $am,
                'optin_am' => $status !== 'ausstehend' ? date('Y-m-d H:i:s', strtotime($am) + 600) : null,
                'abgemeldet_am' => $status === 'abgemeldet' ? $this->b->vorTagen(mt_rand(1, 15)) : null,
                'token' => bin2hex(random_bytes(16)), 'erstellt_am' => $am]);
            if ($status === 'aktiv' && strtotime($am) < strtotime('-16 days')) $empfaenger[] = $id;
        }
        $artikel = $this->db->query("SELECT a.id FROM artikel a JOIN artikel_kategorien ak ON ak.artikel_id = a.id
            WHERE a.vaterartikel_id IS NULL AND ak.kategorie_id = " . (int)$this->b->ids['kat']['Merino & Schurwolle'] . " LIMIT 4")->fetchAll(PDO::FETCH_COLUMN);
        $bausteine = [
            ['typ' => 'text', 'ueberschrift' => 'Hallo {vorname}!', 'text' => "Die Tage werden kürzer – Zeit für Wolle! Unsere neuen Merino-Farben sind da, und für kalte Abende haben wir ein paar Lieblinge herausgesucht."],
            ['typ' => 'artikel', 'ueberschrift' => 'Neu im Sortiment', 'artikel_ids' => array_map('intval', $artikel), 'spalten' => 2],
            ['typ' => 'knopf', 'text' => 'Zum Shop', 'link' => 'https://shop.garnstube.example'],
        ];
        $start = $this->b->vorTagen(14, 9, 10);
        $nl = $this->b->ins('newsletter', ['shop_id' => $shop, 'titel' => 'Herbst-Neuheiten Merino', 'betreff' => 'Neue Merino-Farben für kuschelige Abende',
            'vorschautext' => 'Frisch eingetroffen: 6 neue Farben', 'bausteine' => json_encode($bausteine, JSON_UNESCAPED_UNICODE),
            'status' => 'versendet', 'versand_start_am' => $start, 'versand_ende_am' => date('Y-m-d H:i:s', strtotime($start) + 5400),
            'versand_von' => $this->buero, 'klicks' => (int)(count($empfaenger) * 0.18), 'klicks_am' => $this->b->vorTagen(10),
            'erstellt_von' => $this->buero, 'erstellt_am' => $this->b->vorTagen(16)]);
        foreach ($empfaenger as $i => $e) {
            $this->b->ins('newsletter_versand', ['newsletter_id' => $nl, 'empfaenger_id' => $e, 'status' => 'gesendet', 'versuche' => 1,
                'gesendet_am' => date('Y-m-d H:i:s', strtotime($start) + intdiv($i, 100) * 3600 + ($i % 100) * 30)]);
        }
        $this->db->prepare("UPDATE newsletter_empfaenger SET letzter_newsletter_am = ? WHERE newsletter_empfaenger.id IN (SELECT empfaenger_id FROM newsletter_versand WHERE newsletter_id = ?)")
            ->execute([$start, $nl]);
        $this->b->ins('newsletter', ['shop_id' => $shop, 'titel' => 'Adventkalender 2026', 'betreff' => 'Unser Adventkalender ist da',
            'bausteine' => json_encode([['typ' => 'text', 'ueberschrift' => 'Hallo {vorname}!', 'text' => '24 Türchen voller Wolle …']], JSON_UNESCAPED_UNICODE),
            'status' => 'entwurf', 'erstellt_von' => $this->buero, 'erstellt_am' => $this->b->vorTagen(1)]);
    }

    // ── Shop-Startseite + Menü ────────────────────────────────────────────

    private function shopBilderUndMenue(): void
    {
        $shop = $this->b->ids['shops'][0];
        $kat = $this->b->ids['kat'];
        $slides = [
            ['startseite', 'Winter-Sale', 'Nur für kurze Zeit', 'Alpaka & Mohair −20 %', 'Weiche Garne für kalte Tage – jetzt zum Aktionspreis.', 'Zum Sale', $kat['Alpaka & Mohair'], '#7a5c8e', 'hell'],
            ['startseite', 'Sockenwolle', 'Für warme Füße', '3 Knäuel kaufen, 2 bezahlen', 'Bei aller Sockenwolle – Farben bunt mischen erlaubt.', 'Sockenwolle ansehen', $kat['Sockenwolle'], '#c8574a', 'hell'],
            ['startseite', 'Merino', 'Neu eingetroffen', 'Merino in 6 neuen Farben', 'Superweich und waschmaschinenfest.', 'Entdecken', $kat['Merino & Schurwolle'], '#3f7cc0', 'hell'],
            ['kachel', 'Kachel Garne', null, 'Garne', null, null, $kat['Garne'], '#5d7240', 'hell'],
            ['kachel', 'Kachel Stoffe', null, 'Stoffe', null, null, $kat['Stoffe'], '#3b6b52', 'hell'],
            ['kachel', 'Kachel Kurzwaren', null, 'Kurzwaren', null, null, $kat['Kurzwaren'], '#a47b52', 'hell'],
            ['kachel', 'Kachel Bücher', null, 'Bücher & Anleitungen', null, null, $kat['Bücher & Anleitungen'], '#8e2a4f', 'hell'],
        ];
        $ordner = realpath(__DIR__ . '/../../public') . '/uploads/slider/';
        foreach ($slides as $i => [$pos, $bez, $kicker, $titel, $text, $knopf, $ziel, $farbe, $schrift]) {
            $id = $this->b->ins('shop_slides', ['shop_id' => $shop, 'position' => $pos, 'art' => 'gestaltet', 'bezeichnung' => $bez,
                'kicker' => $kicker, 'titel' => $titel, 'text' => $text, 'button1_text' => $knopf ?? ($pos === 'kachel' ? null : 'Mehr'),
                'button1_ziel_typ' => 'kategorie', 'button1_ziel_id' => $ziel, 'text_position' => 'links', 'schrift' => $schrift,
                'alt_text' => $titel, 'sichtbar' => 'immer', 'sortierung' => $i, 'ist_aktiv' => 1, 'erstellt_am' => $this->b->vorTagen(30)]);
            @mkdir($ordner . $id, 0775, true);
            $datei = 'desktop_demo_' . $id . '.jpg';
            $this->slideBild($ordner . $id . '/' . $datei, $pos === 'kachel' ? 800 : 1600, $pos === 'kachel' ? 800 : 600, $farbe);
            $this->db->prepare("UPDATE shop_slides SET bild_desktop = ? WHERE id = ?")->execute([$datei, $id]);
        }

        $sort = 0;
        foreach (['Garne', 'Stoffe', 'Kurzwaren', 'Bücher & Anleitungen'] as $name) {
            $this->b->ins('shop_menue_punkte', ['shop_id' => $shop, 'parent_id' => null, 'sortierung' => $sort++, 'typ' => 'kategorie',
                'ziel_id' => $kat[$name], 'unterkategorien_auto' => $name !== 'Bücher & Anleitungen' ? 1 : 0, 'nur_mit_artikeln' => 1, 'spalten' => 1, 'ist_aktiv' => 1]);
        }
        $this->b->ins('shop_menue_punkte', ['shop_id' => $shop, 'parent_id' => null, 'sortierung' => $sort++, 'typ' => 'hersteller_alle',
            'bezeichnung' => 'Marken', 'unterkategorien_auto' => 0, 'nur_mit_artikeln' => 1, 'spalten' => 3, 'ist_aktiv' => 1]);
        $this->b->ins('shop_menue_punkte', ['shop_id' => $shop, 'parent_id' => null, 'sortierung' => $sort, 'typ' => 'url',
            'url' => 'https://shop.garnstube.example/kontakt/', 'bezeichnung' => 'Kontakt', 'unterkategorien_auto' => 0, 'nur_mit_artikeln' => 0, 'spalten' => 1, 'ist_aktiv' => 1]);
    }

    /** Einfaches Bild: Farbverlauf mit ein paar „Knäueln“ rechts */
    // ── Verpackungen (Migration 280) ──────────────────────────────────────

    /**
     * Vier Verpackungen im Zentrallager (eine unter dem Meldebestand → rot), Verbrauch für jeden
     * versendeten Auftrag (Karton nach Anzahl Positionen) → Liste und ARA-Auswertung sind gefüllt.
     */
    private function verpackungen(): void
    {
        $this->b->einstellung('verpackung_aktiv', '1');
        $this->b->einstellung('verpackung_pflicht', '1');
        $this->b->einstellung('verpackung_kasse', '1');
        $svc = new VerpackungService();
        $zentral = $this->b->ids['lager']['zentral'];
        $vp = [];
        //        Schlüssel   Name                                  Material    g    Melde Bestand
        foreach ([['kuvert', 'Luftpolsterkuvert C4',               'verbund',   22,  50,  140],
                  ['s',      'Karton S 25×17×10',                  'papier',   140,  30,   85],
                  ['m',      'Karton M 35×25×15',                  'papier',   260,  30,   22],
                  ['l',      'Karton L 45×35×25',                  'papier',   480,  15,   40]] as [$k, $name, $mat, $g, $melde, $bestand]) {
            $id = $svc->speichern(['name' => $name, 'ara_material' => $mat, 'gewicht_g' => $g, 'meldebestand' => $melde, 'aktiv' => 1])['id'];
            $this->b->ins('lagerbestand', ['artikel_id' => $id, 'lager_id' => $zentral, 'bestand' => $bestand, 'charge_status' => 'unbekannt']);
            $vp[$k] = ['id' => $id, 'kg' => $g / 1000, 'mat' => $mat];
        }
        $st = $this->db->query("SELECT a.id, a.versand_datum, COUNT(p.id) AS pos FROM auftraege a
            JOIN auftrag_positionen p ON p.auftrag_id = a.id
            WHERE a.lieferart = 'versand' AND a.versand_datum IS NOT NULL GROUP BY a.id");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $a) {
            $k = match (true) { $a['pos'] <= 1 => 'kuvert', $a['pos'] <= 3 => 's', $a['pos'] <= 6 => 'm', default => 'l' };
            $this->b->ins('verpackung_verbrauch', ['artikel_id' => $vp[$k]['id'], 'menge' => 1, 'lager_id' => $zentral,
                'auftrag_id' => $a['id'], 'gewicht_kg' => $vp[$k]['kg'], 'ara_material' => $vp[$k]['mat'],
                'benutzer_id' => $this->b->ids['mitarbeiter'][2], 'erstellt_am' => $a['versand_datum']]);
        }
    }

    private function slideBild(string $pfad, int $w, int $h, string $hex): void
    {
        [$r, $g, $bl] = sscanf($hex, '#%02x%02x%02x');
        $img = imagecreatetruecolor($w, $h);
        for ($x = 0; $x < $w; $x++) {
            $f = 0.55 + 0.45 * $x / $w;
            imageline($img, $x, 0, $x, $h, imagecolorallocate($img, (int)($r * $f), (int)($g * $f), (int)($bl * $f)));
        }
        for ($i = 0; $i < 5; $i++) {
            $d = (int)($h * (0.35 + 0.1 * ($i % 3)));
            $cx = (int)($w * (0.6 + 0.08 * $i)); $cy = (int)($h * (0.35 + 0.15 * ($i % 3)));
            $hell = 1.15 + 0.1 * $i;
            $c = imagecolorallocate($img, min(255, (int)($r * $hell + 30)), min(255, (int)($g * $hell + 30)), min(255, (int)($bl * $hell + 30)));
            imagefilledellipse($img, $cx, $cy, $d, $d, $c);
            $linie = imagecolorallocatealpha($img, 255, 255, 255, 90);
            for ($k = -3; $k <= 3; $k++) imagearc($img, $cx + $k * (int)($d / 9), $cy, (int)($d * 0.9), $d, 250, 290, $linie);
        }
        imagejpeg($img, $pfad, 85);
        imagedestroy($img);
    }
}
