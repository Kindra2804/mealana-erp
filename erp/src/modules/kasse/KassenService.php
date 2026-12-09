<?php

require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Logger.php';
require_once __DIR__ . '/../lager/LagerService.php';
require_once __DIR__ . '/BfrService.php';
require_once __DIR__ . '/PartnerBon.php';
require_once __DIR__ . '/../inventur/InventurService.php';
require_once __DIR__ . '/../konfigurator/KonfiguratorService.php';
require_once __DIR__ . '/../preise/PreisService.php';
require_once __DIR__ . '/../auftraege/AuftragRepository.php';
require_once __DIR__ . '/../auftraege/AuftragAbschluss.php';

class KassenService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ── Kasse ────────────────────────────────────────────────────────────────

    public function getKasse(int $kasseId = 1): ?array
    {
        // lager_name für den Kassenkopf (bon.php zeigte sonst immer den Ersatztext „Hauptlager“)
        $stmt = $this->db->prepare("SELECT k.*, l.name AS lager_name FROM kassen k LEFT JOIN lager l ON l.id = k.lager_id
                                    WHERE k.id = :id AND k.aktiv = 1");
        $stmt->execute([':id' => $kasseId]);
        return $stmt->fetch() ?: null;
    }

    public function getAlleKassen(): array
    {
        return $this->db->query("SELECT * FROM kassen WHERE aktiv = 1 ORDER BY id")->fetchAll();
    }

    // ── Artikel-Lookup für Scan ───────────────────────────────────────────────

    /**
     * Sucht einen Artikel per EAN (exakt) oder Artikelnummer (exakt/LIKE).
     * Gibt Preisdaten (Standard-Kundengruppe) und Lagerbestand im angegebenen Lager zurück.
     */
    /**
     * Lager, aus dem ein Artikel an der Kasse gebucht wird: Partnerware (artikel.partner_id)
     * immer aus dem Lager ihres Partners (Jacky 2026-10-01), alles andere aus dem Kassenlager.
     */
    public function lagerFuerArtikel(int $artikelId, int $kassenLagerId): int
    {
        static $cache = [];
        if (!array_key_exists($artikelId, $cache)) {
            $stmt = $this->db->prepare("
                SELECT l.id FROM artikel a
                JOIN lager l ON l.partner_id = a.partner_id AND l.lager_beziehung = 'partner_bestand'
                WHERE a.id = ?
            ");
            $stmt->execute([$artikelId]);
            $cache[$artikelId] = ($id = $stmt->fetchColumn()) ? (int)$id : null;
        }
        return $cache[$artikelId] ?? $kassenLagerId;
    }

    public function findArtikelByCode(string $code, int $lagerId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT
                a.id,
                a.name                AS bezeichnung,
                a.artikelnummer,
                a.vaterartikel_id,
                a.ist_vater,
                a.ist_konfigurierbar,
                a.keine_lagerbestandsfuehrung,
                a.charge_pflicht,
                a.ueberverkauf_erlaubt,
                a.aktiv,
                -- Partnerware: im Warenkorb kennzeichnen (Fremdrechnung/Spende = eigener Bon-Abschnitt)
                a.partner_modus,
                (SELECT pp.name FROM partner pp WHERE pp.id = a.partner_id) AS partner_name,
                sk.satz               AS steuer_prozent,
                COALESCE(
                    (SELECT ap.brutto_vk
                     FROM artikel_preise ap
                     INNER JOIN kundengruppen kg ON kg.id = ap.kundengruppen_id AND kg.ist_standard = 1
                     WHERE ap.artikel_id = a.id
                       AND (ap.gueltig_ab IS NULL OR ap.gueltig_ab <= CURDATE())
                       AND (ap.gueltig_bis IS NULL OR ap.gueltig_bis >= CURDATE())
                     ORDER BY ap.gueltig_ab DESC LIMIT 1
                    ), 0
                )                     AS brutto_vk,
                COALESCE(
                    (SELECT SUM(lb.bestand)
                     FROM lagerbestand lb
                     WHERE lb.artikel_id = a.id AND lb.lager_id = :lager_id
                    ), 0
                )                     AS bestand_physisch,
                COALESCE(
                    (SELECT SUM(r.menge)
                     FROM reservierungen r
                     WHERE r.artikel_id = a.id AND r.lager_id = :lager_id2
                       AND r.status = 'offen'
                    ), 0
                )                     AS bestand_reserviert,
                (SELECT ac2.code
                 FROM artikel_codes ac2
                 WHERE ac2.artikel_id = a.id AND ac2.typ = 'GTIN13'
                 LIMIT 1
                )                     AS ean,
                (SELECT ab.dateiname
                 FROM artikel_bilder ab
                 WHERE ab.artikel_id = a.id
                 ORDER BY ab.position ASC LIMIT 1
                )                     AS bild_dateiname
            FROM artikel a
            LEFT JOIN steuerklassen sk ON sk.id = a.steuerklasse_id
            WHERE a.aktiv = 1" . self::verpackungFilter() . "
              AND (
                  EXISTS (SELECT 1 FROM artikel_codes ac WHERE ac.artikel_id = a.id AND ac.code = :code AND ac.typ = 'GTIN13')
                  OR a.artikelnummer = :code2
                  -- alte JTL-Etiketten im Laden: JTL-Nummer vom Import (neues Nummernschema)
                  OR EXISTS (SELECT 1 FROM artikel_externe_referenzen r WHERE r.artikel_id = a.id AND r.datenquelle = 'jtl_nr' AND r.externe_id = :code3)
              )
            ORDER BY (a.artikelnummer = :code4) DESC
            LIMIT 1
        ");
        $stmt->execute([':code' => $code, ':code2' => $code, ':code3' => $code, ':code4' => $code, ':lager_id' => $lagerId, ':lager_id2' => $lagerId]);
        $artikel = $stmt->fetch();
        if (!$artikel) return null;

        // Partnerware: Bestand + Chargen stehen im Partner-Lager, nicht im Kassenlager
        $partnerLager = $this->lagerFuerArtikel((int)$artikel['id'], $lagerId);
        if ($partnerLager !== $lagerId) {
            $stmt->execute([':code' => $code, ':code2' => $code, ':code3' => $code, ':code4' => $code, ':lager_id' => $partnerLager, ':lager_id2' => $partnerLager]);
            $artikel = $stmt->fetch();
            $lagerId = $partnerLager;
            $artikel['partner_lager_id'] = $partnerLager;
        }

        $artikel['bestand_verkaufbar'] = max(0, (float)$artikel['bestand_physisch'] - (float)$artikel['bestand_reserviert']);
        $artikel = $this->mitEffektivPreis($artikel);

        // Bei Vater-Artikel: Kinder zurückgeben statt Artikel selbst
        if ($artikel['ist_vater']) {
            $artikel['kinder'] = $this->getKinderFuerKasse((int)$artikel['id'], $lagerId);
            $artikel['typ']    = 'vater';
        } elseif ($artikel['ist_konfigurierbar']) {
            // Konfigurator-Artikel: KEIN Preis aus obiger Inline-Subquery verwenden (die kennt
            // weder Sale-Overrides noch Aktionspreise) -- das JS nutzt ausschließlich
            // konfiguration.basis_brutto aus KonfiguratorService::getKonfiguration(), das über
            // PreisService::getEffektiverPreis() geht.
            $artikel['typ']           = 'konfigurator';
            $artikel['konfiguration'] = (new KonfiguratorService())->getKonfiguration((int)$artikel['id']);
        } else {
            $artikel['typ']    = 'artikel';
            $hatChargen = $this->hatChargen((int)$artikel['id'], $lagerId);
            $artikel['hat_chargen'] = $hatChargen;
            if ($artikel['charge_pflicht'] || $hatChargen) {
                $artikel['fifo_charge']   = $this->getFifoCharge((int)$artikel['id'], $lagerId);
                $artikel['alle_chargen']  = $this->getAlleChargenFuerKasse((int)$artikel['id'], $lagerId, (bool)$artikel['charge_pflicht']);
            }
        }

        return $artikel;
    }

    private function getKinderFuerKasse(int $vaterId, int $lagerId): array
    {
        $stmt = $this->db->prepare("
            SELECT
                a.id,
                a.name                AS bezeichnung,
                a.artikelnummer,
                a.charge_pflicht,
                sk.satz               AS steuer_prozent,
                COALESCE(
                    (SELECT ap.brutto_vk
                     FROM artikel_preise ap
                     INNER JOIN kundengruppen kg ON kg.id = ap.kundengruppen_id AND kg.ist_standard = 1
                     WHERE ap.artikel_id = a.id
                       AND (ap.gueltig_ab IS NULL OR ap.gueltig_ab <= CURDATE())
                       AND (ap.gueltig_bis IS NULL OR ap.gueltig_bis >= CURDATE())
                     ORDER BY ap.gueltig_ab DESC LIMIT 1
                    ), 0
                )                     AS brutto_vk,
                COALESCE(
                    (SELECT SUM(lb.bestand) FROM lagerbestand lb
                     WHERE lb.artikel_id = a.id AND lb.lager_id = :lid), 0
                )                     AS lagerbestand,
                (SELECT ac.code FROM artikel_codes ac
                 WHERE ac.artikel_id = a.id AND ac.typ = 'GTIN13' LIMIT 1) AS ean
            FROM artikel a
            LEFT JOIN steuerklassen sk ON sk.id = a.steuerklasse_id
            WHERE a.vaterartikel_id = :vater_id AND a.aktiv = 1
            ORDER BY a.name
        ");
        $stmt->execute([':vater_id' => $vaterId, ':lid' => $lagerId]);
        return array_map(fn($k) => $this->mitEffektivPreis($k), $stmt->fetchAll());
    }

    /** FIFO: Älteste Charge mit Bestand > 0 im Lager */
    public function getFifoCharge(int $artikelId, int $lagerId): ?string
    {
        $stmt = $this->db->prepare("
            SELECT charge FROM lagerbestand
            WHERE artikel_id = :aid AND lager_id = :lid
              AND charge IS NOT NULL AND bestand > 0
            ORDER BY erstellt_am ASC
            LIMIT 1
        ");
        $stmt->execute([':aid' => $artikelId, ':lid' => $lagerId]);
        $row = $stmt->fetch();
        return $row ? $row['charge'] : null;
    }

    /** Alle verfügbaren Chargen für die Kasse-Auswahl (id, charge, bestand, charge_status) */
    /**
     * Chargen-Zeilen fürs Kasse-Popup. Bei Charge-Pflicht zählt JEDER Bestand ohne
     * Charge als nachzutragen -- nicht nur charge_status='nachzutragen', sondern auch
     * 'unbekannt' (so legte z.B. der JTL-Lagerbestand-Import vom 2026-08-11 die Zeilen
     * an, und so bleibt Altbestand stehen, wenn charge_pflicht erst später gesetzt wird).
     * Ohne das war die Liste leer und die Kasse verlangte einen Wareneingang.
     * Solche Zeilen kommen als 'nachzutragen' zurück -> das Popup zeigt das
     * Chargennummer-Feld, KassenService::erstelleBon() bucht per chargeNachtragen() um.
     */
    private function getAlleChargenFuerKasse(int $artikelId, int $lagerId, bool $chargePflicht = false): array
    {
        $ohneCharge = $chargePflicht
            ? "charge_status IN ('nachzutragen', 'unbekannt')"
            : "charge_status = 'nachzutragen'";
        $stmt = $this->db->prepare("
            SELECT id, charge,  bestand,
                   CASE WHEN charge IS NULL THEN 'nachzutragen' ELSE charge_status END AS charge_status
            FROM lagerbestand
            WHERE artikel_id = :aid AND lager_id = :lid
              AND (charge IS NOT NULL OR $ohneCharge)
              AND bestand > 0
            ORDER BY charge IS NULL DESC, erstellt_am ASC
        ");
        $stmt->execute([':aid' => $artikelId, ':lid' => $lagerId]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Prüft ob ein Artikel Chargen im Lager hat (für optionale Chargen) */
    private function hatChargen(int $artikelId, int $lagerId): bool
    {
        $stmt = $this->db->prepare("
            SELECT EXISTS(
                SELECT 1 FROM lagerbestand
                WHERE artikel_id = :aid AND lager_id = :lid
                  AND charge IS NOT NULL AND bestand > 0
            )
        ");
        $stmt->execute([':aid' => $artikelId, ':lid' => $lagerId]);
        return (bool)$stmt->fetchColumn();
    }

    // ── Bon erstellen ─────────────────────────────────────────────────────────

    /**
     * Erstellt einen Kassenbon inkl. Positionen und Lagerbuchungen.
     *
     * $bonDaten: kasse_id, lager_id, zahlungsart, bruttobetrag,
     *            gegeben?, rueckgeld?, bar_betrag?, karten_betrag?,
     *            gutschein_code?, gutschein_betrag?, auftrag_id?, kunden_id?, notiz?
     * $positionen: [{artikel_id?, bezeichnung, ean?, menge, einzelpreis_brutto,
     *               steuer_prozent, rabatt_prozent, charge?}]
     */
    public function erstelleBon(array $bonDaten, array $positionen, int $benutzerId): array
    {
        if (empty($positionen)) {
            return ['erfolg' => false, 'fehler' => 'Keine Positionen übergeben.'];
        }

        $kasseId = (int)($bonDaten['kasse_id'] ?? 1);
        $lagerId = (int)($bonDaten['lager_id'] ?? 1);

        // Inventur-Gate: läuft für dieses Lager gerade eine Voll-Inventur, wird
        // kein Verkauf gebucht — sonst verfälscht sich der Soll-Bestand während gezählt wird.
        if ((new InventurService())->gibtEsLaufendeVollinventur($lagerId)) {
            return ['erfolg' => false, 'fehler' => 'Für dieses Lager läuft gerade eine Inventur — Kasse ist bis zum Abschluss gesperrt.'];
        }

        // RKSV-Gate: BFR muss erreichbar sein, BEVOR überhaupt etwas gebucht wird
        // ("kein Dienst, keine Kasse") — kein Bon entsteht mehr ohne Signatur-Ergebnis.
        $bfrSvc = new BfrService();
        $gate = $bfrSvc->pruefeVorBuchung($kasseId);
        if (!$gate['erreichbar']) {
            return ['erfolg' => false, 'bfr_nicht_erreichbar' => true, 'fehler' => BfrService::grundText($gate['grund'] ?? 'bfr_nicht_erreichbar')];
        }

        // Vor der ersten Buchung des Monats: Nullbeleg sicherstellen (RKSV-Absicherung).
        try {
            $bfrSvc->sicherstelleMonatsNullbeleg($kasseId);
        } catch (Throwable $e) {
            error_log('[BFR-Nullbeleg] ' . $e->getMessage());
        }

        // Partnerware: Fremdrechnung + Spende sind nicht unser Umsatz → nicht in Signatur,
        // Steuergruppen und Spiegel-Auftrag (Klärung Steuerberatung 2026-10-26, PartnerBon)
        $positionen   = PartnerBon::anreichern($positionen);
        $partnerSumme = PartnerBon::summen($positionen);
        $bruttoGesamt = (float)($bonDaten['bruttobetrag'] ?? 0);
        $eigenBetrag  = round($bruttoGesamt - $partnerSumme['fremd'] - $partnerSumme['spende'], 2);
        $hatEigenes   = (bool)PartnerBon::eigene($positionen);
        $spendeBar    = PartnerBon::spendeBar($partnerSumme['spende'], $bonDaten, $bruttoGesamt);

        $this->db->beginTransaction();
        try {
            $bonNr    = $this->naechsteBonNr($kasseId);
            $steuer   = BfrService::steuerGruppenAusPositionen(PartnerBon::eigene($positionen));

            $stmt = $this->db->prepare("
                INSERT INTO kassen_bons
                    (bon_nr, typ, kasse_id, auftrag_id, kunden_id, zahlungsart,
                     bruttobetrag, fremd_betrag, spende_betrag, spende_bar,
                     gegeben, rueckgeld, bar_betrag, karten_betrag,
                     gutschein_code, gutschein_betrag, benutzer_id, notiz,
                     steuer_a, steuer_b, steuer_c, steuer_d, steuer_e)
                VALUES
                    (:bon_nr, 'verkauf', :kasse_id, :auftrag_id, :kunden_id, :zahlungsart,
                     :bruttobetrag, :fremd_betrag, :spende_betrag, :spende_bar,
                     :gegeben, :rueckgeld, :bar_betrag, :karten_betrag,
                     :gutschein_code, :gutschein_betrag, :benutzer_id, :notiz,
                     :steuer_a, :steuer_b, :steuer_c, :steuer_d, :steuer_e)
            ");
            $stmt->execute([
                ':bon_nr'           => $bonNr,
                ':kasse_id'         => $kasseId,
                ':auftrag_id'       => $bonDaten['auftrag_id']       ?? null,
                ':kunden_id'        => $bonDaten['kunden_id']        ?? null,
                ':zahlungsart'      => $bonDaten['zahlungsart']      ?? 'bar',
                ':bruttobetrag'     => $bonDaten['bruttobetrag']     ?? 0,
                ':fremd_betrag'     => $partnerSumme['fremd'],
                ':spende_betrag'    => $partnerSumme['spende'],
                ':spende_bar'       => $spendeBar,
                ':gegeben'          => $bonDaten['gegeben']          ?? null,
                ':rueckgeld'        => $bonDaten['rueckgeld']        ?? null,
                ':bar_betrag'       => $bonDaten['bar_betrag']       ?? null,
                ':karten_betrag'    => $bonDaten['karten_betrag']    ?? null,
                ':gutschein_code'   => $bonDaten['gutschein_code']   ?? null,
                ':gutschein_betrag' => $bonDaten['gutschein_betrag'] ?? null,
                ':benutzer_id'      => $benutzerId,
                ':notiz'            => $bonDaten['notiz']            ?? null,
                ':steuer_a'         => $steuer['a'],
                ':steuer_b'         => $steuer['b'],
                ':steuer_c'         => $steuer['c'],
                ':steuer_d'         => $steuer['d'],
                ':steuer_e'         => $steuer['e'],
            ]);
            $bonId = (int)$this->db->lastInsertId();

            $lagerSvc  = new LagerService();
            $konfigSvc = new KonfiguratorService();
            foreach ($positionen as $i => $pos) {
                $stmt2 = $this->db->prepare("
                    INSERT INTO kassen_bon_positionen
                        (bon_id, block, web_auftrag_id, fremd_beleg_nr, artikel_id, artikel_gruppe_id, partner_id, partner_modus,
                         bezeichnung, ean, menge,
                         einzelpreis_brutto, preis_vorher_brutto, mengen_aktion_id, aktion_hinweis,
                         rabatt_prozent, steuer_prozent, charge, sort_order)
                    VALUES
                        (:bon_id, :block, :web_auftrag_id, :fremd_beleg_nr, :artikel_id, :artikel_gruppe_id, :partner_id, :partner_modus,
                         :bezeichnung, :ean, :menge,
                         :einzelpreis_brutto, :preis_vorher_brutto, :mengen_aktion_id, :aktion_hinweis,
                         :rabatt_prozent, :steuer_prozent, :charge, :sort)
                ");
                $stmt2->execute([
                    ':bon_id'             => $bonId,
                    ':block'              => $pos['block']              ?? null,
                    ':web_auftrag_id'     => $pos['web_auftrag_id'] ?? $pos['zahlung_auftrag_id'] ?? null,
                    ':fremd_beleg_nr'     => $pos['fremd_beleg_nr'] ?? null,   // JTL-Rechnungsnummer (Bareingang, Migr. 263)
                    ':artikel_id'         => $pos['artikel_id']         ?? null,
                    ':artikel_gruppe_id'  => $pos['artikel_gruppe_id']  ?? null,
                    ':partner_id'         => $pos['partner_id']         ?? null,
                    ':partner_modus'      => $pos['partner_modus']      ?? null,
                    ':bezeichnung'        => $pos['bezeichnung'],
                    ':ean'                => $pos['ean']                ?? null,
                    ':menge'              => $pos['menge']              ?? 1,
                    ':einzelpreis_brutto' => $pos['einzelpreis_brutto'] ?? 0,
                    ':preis_vorher_brutto' => $pos['preis_vorher_brutto'] ?? null,   // Mengen-Aktion (bon_speichern.php)
                    ':mengen_aktion_id'   => $pos['mengen_aktion_id']   ?? null,
                    ':aktion_hinweis'     => $pos['aktion_hinweis']     ?? null,
                    ':rabatt_prozent'     => $pos['rabatt_prozent']     ?? 0,
                    ':steuer_prozent'     => $pos['steuer_prozent']     ?? 20,
                    ':charge'             => $pos['charge']             ?? null,
                    ':sort'               => $i,
                ]);

                // lastInsertId() SOFORT lesen -- LagerService::wareneingang()/warenausgang() weiter
                // unten machen eigene INSERTs und würden ihn sonst überschreiben.
                if (!empty($pos['konfig_wert_ids'])) {
                    $bonPosId = (int)$this->db->lastInsertId();
                    $konfigSvc->speichereAuswahl('kassen_bon_positionen', $bonPosId, $pos['konfig_wert_ids']);
                }

                // Lager ausbuchen — überspringen wenn Position individuell gesperrt
                // (abholbereit → Packplatz hat schon gebucht; nur_zahlung → Packplatz bucht später)
                if (!empty($pos['artikel_id']) && empty($pos['kein_lagerabzug'])) {
                    $artId    = (int)$pos['artikel_id'];
                    $posMenge = (float)($pos['menge'] ?? 1);
                    $posLager = $this->lagerFuerArtikel($artId, $lagerId); // Partnerware → Partner-Lager
                    $kasseNr  = explode('-', $bonNr)[0]; // z.B. 'K1'

                    $charge   = $pos['charge'] ?? null;
                    $ntLbId   = !empty($pos['nachzutragen_lagerbestand_id'])
                        ? (int)$pos['nachzutragen_lagerbestand_id'] : null;

                    // Korrekturbuchung wenn Bestand nicht ausreicht
                    // (Artikel war physisch vorhanden, Systembestand war falsch)
                    $aktBestand = $this->getAktuellerBestand($artId, $posLager);
                    if ($aktBestand < $posMenge) {
                        $korrMenge = $posMenge - max(0.0, $aktBestand);
                        $lagerSvc->wareneingang([
                            'artikel_id'  => $artId,
                            'lager_id'    => $posLager,
                            'menge'       => $korrMenge,
                            'charge'      => $charge ?: null,
                            'referenz'    => 'Korrekturbuchung ' . $kasseNr . ' – ' . $bonNr,
                            'notiz'       => 'Automatische Korrekturbuchung bei Kassenverkauf (Überverkauf bestätigt)',
                            'benutzer_id' => $benutzerId,
                        ]);
                    }

                    // Wenn Charge aus bestehender "nachzutragen"-Zeile kommt: zuerst konvertieren
                    if ($charge && $ntLbId) {
                        $lagerSvc->chargeNachtragen($ntLbId, $charge, $posMenge, $benutzerId);
                    }

                    $lagerSvc->warenausgang([
                        'artikel_id'  => $artId,
                        'lager_id'    => $posLager,
                        'menge'       => $posMenge,
                        'charge'      => $charge,
                        'referenz'    => 'Kassenbon ' . $bonNr,
                        'benutzer_id' => $benutzerId,
                    ]);
                }
            }

            // Auftrag-Eintrag anlegen (kanal='kasse') → erscheint in auftraege/liste.php
            // Zahlbeleg-Zeilen (block 'zahlung' = Zahlung auf eine bestehende Rechnung) sind
            // kein Verkauf und gehören nicht in den Spiegel-Auftrag; besteht der Bon nur
            // daraus, gibt es keinen Spiegel-Auftrag (Belege-Umbau 2026-10-07).
            // Fremdrechnung/Spende ebenfalls nicht: das ist nie unser Umsatz (PartnerBon).
            $positionen = array_values(array_filter($positionen, fn($p) => ($p['block'] ?? null) !== 'zahlung' && !PartnerBon::istFremd($p)));
            $netto = 0.0;
            $steuerBetrag = 0.0;
            foreach ($positionen as $p) {
                $zeileBrutto = (float)($p['menge'] ?? 1)
                    * (float)($p['einzelpreis_brutto'] ?? 0)
                    * (1 - (float)($p['rabatt_prozent'] ?? 0) / 100);
                $faktor   = 1 + ((float)($p['steuer_prozent'] ?? 0) / 100);
                $zeileNet = $faktor > 0 ? $zeileBrutto / $faktor : $zeileBrutto;
                $netto   += $zeileNet;
                $steuerBetrag += $zeileBrutto - $zeileNet;
            }
            // Gutschein + Restzahlung (bar/Karte) ist gemischt, nicht reine Gutschein-Zahlung
            $gsMitRest = ($bonDaten['zahlungsart'] ?? '') === 'gutschein'
                && ((float)($bonDaten['bar_betrag'] ?? 0) + (float)($bonDaten['karten_betrag'] ?? 0)) > 0;
            $aufZahlungsart = match(true) {
                ($bonDaten['zahlungsart'] ?? 'bar') === 'bar' => 'bar',
                ($bonDaten['zahlungsart'] ?? '') === 'karte_extern' => 'karte',
                ($bonDaten['zahlungsart'] ?? '') === 'gutschein' && !$gsMitRest => 'gutschein',
                default => 'gemischt',
            };
            $auftragId = null;
            if ($positionen) {
                $kundenSnapshot = !empty($bonDaten['kunden_id'])
                    ? null
                    : json_encode(['name' => 'Laufkunde', 'kundennummer' => '-'], JSON_UNESCAPED_UNICODE);
                $stmtAuf = $this->db->prepare("
                    INSERT INTO auftraege
                        (auftrag_nr, kunden_id, kunden_snapshot, kanal,
                         zahlungsstatus, lieferstatus, zahlungsart,
                         nettobetrag, steuerbetrag, bruttobetrag,
                         bezahlt_am, versand_datum, lieferart, erstellt_von)
                    VALUES
                        (:bon_nr, :kunden_id, :kunden_snapshot, 'kasse',
                         'bezahlt', 'abgeschlossen', :zahlungsart,
                         :netto, :steuer, :brutto,
                         NOW(), NOW(), 'abholung', :erstellt_von)
                ");
                $stmtAuf->execute([
                    ':bon_nr'          => $bonNr,
                    ':kunden_id'       => ($bonDaten['kunden_id'] ?? null) ?: null,
                    ':kunden_snapshot' => $kundenSnapshot,
                    ':zahlungsart'     => $aufZahlungsart,
                    ':netto'           => round($netto, 2),
                    ':steuer'          => round($steuerBetrag, 2),
                    ':brutto'          => round($netto + $steuerBetrag, 2),
                    ':erstellt_von'    => $benutzerId,
                ]);
                $auftragId = (int)$this->db->lastInsertId();

                // Positionen in auftrag_positionen spiegeln
                // Divers (artikel_id=null) → Platzhalter-Artikel 99-9999, Bezeichnung bleibt frei
                $diversArtikelId = $this->getDiversArtikelId();
                $stmtPos = $this->db->prepare("
                    INSERT INTO auftrag_positionen
                        (auftrag_id, artikel_id, bezeichnung, menge,
                         einzelpreis_netto, steuer_prozent, rabatt_prozent, gesamtpreis_netto)
                    VALUES
                        (:auftrag_id, :artikel_id, :bezeichnung, :menge,
                         :einzelpreis_netto, :steuer_prozent, :rabatt_prozent, :gesamtpreis_netto)
                ");
                foreach ($positionen as $p) {
                    $artIdPos  = !empty($p['artikel_id']) ? (int)$p['artikel_id'] : $diversArtikelId;
                    if (!$artIdPos) continue; // 99-9999 nicht angelegt? überspringen
                    $brutto    = (float)($p['einzelpreis_brutto'] ?? 0);
                    $stProzent = (float)($p['steuer_prozent'] ?? 20);
                    $faktor    = 1 + $stProzent / 100;
                    $nettEP    = $faktor > 0 ? round($brutto / $faktor, 4) : $brutto;
                    $menge     = (float)($p['menge'] ?? 1);
                    $rabatt    = (float)($p['rabatt_prozent'] ?? 0);
                    $gesNetto  = round($menge * $nettEP * (1 - $rabatt / 100), 2);
                    $stmtPos->execute([
                        ':auftrag_id'         => $auftragId,
                        ':artikel_id'         => $artIdPos,
                        ':bezeichnung'        => $p['bezeichnung'],
                        ':menge'              => (int)$menge,
                        ':einzelpreis_netto'  => $nettEP,
                        ':steuer_prozent'     => $stProzent,
                        ':rabatt_prozent'     => $rabatt,
                        ':gesamtpreis_netto'  => $gesNetto,
                    ]);
                    if (!empty($p['konfig_wert_ids'])) {
                        $konfigSvc->speichereAuswahl('auftrag_positionen', (int)$this->db->lastInsertId(), $p['konfig_wert_ids']);
                    }
                }

                // Bon mit Auftrag verknüpfen
                $this->db->prepare("UPDATE kassen_bons SET auftrag_id = :aid WHERE id = :bid")
                    ->execute([':aid' => $auftragId, ':bid' => $bonId]);
            } // Ende Spiegel-Auftrag

            Logger::log('kasse.bon.erstellt', 'kassen_bons', $bonId, [
                'bon_nr'       => $bonNr,
                'auftrag_id'   => $auftragId,
                'zahlungsart'  => $bonDaten['zahlungsart'] ?? 'bar',
                'bruttobetrag' => $bonDaten['bruttobetrag'] ?? 0,
            ], $benutzerId);

            $this->db->commit();
        } catch (Exception $e) {
            $this->db->rollBack();
            return ['erfolg' => false, 'fehler' => 'Datenbankfehler: ' . $e->getMessage()];
        }

        // BFR-Signatur nach dem Commit — /state war gerade eben erfolgreich, das
        // enge Zeitfenster für einen Fehlschlag hier ist der einzige Grund, warum
        // dieser Aufruf noch außerhalb der Transaktion läuft: ein BFR-Problem hier
        // darf den bereits abgeschlossenen Verkauf nicht mehr rückgängig machen.
        // Signiert wird nur der eigene Umsatz; ein Bon nur mit Fremdrechnung/Spende
        // bleibt unsigniert (kein Registrierkassenbeleg, siehe Druck).
        $kasseVoll = array_merge($this->getKasse($kasseId) ?? [], ['id' => $kasseId]);
        if (!empty($kasseVoll['bfr_url']) && $hatEigenes) {
            try {
                $bfrSvc->signiereBeleg($bonId, [
                    'bon_nr'       => $bonNr,
                    'erstellt_am'  => date('Y-m-d H:i:s'),
                    'bruttobetrag' => $eigenBetrag,
                    'steuer_a'     => $steuer['a'], 'steuer_b' => $steuer['b'],
                    'steuer_c'     => $steuer['c'], 'steuer_d' => $steuer['d'], 'steuer_e' => $steuer['e'],
                ], $kasseVoll);
            } catch (Throwable $e) {
                error_log('[BFR] ' . $e->getMessage());
            }
        }

        return ['erfolg' => true, 'bon_id' => $bonId, 'bon_nr' => $bonNr];
    }

    /**
     * Bon-Storno nur am selben Tag und nur, solange der Bon auf keinem Z-Bon steht (Jacky 2026-10-29,
     * RKSV): ein späterer Storno stünde in keinem bzw. einem fremden Z-Bon. Bons nach dem Z-Bon
     * (Kunde nach Ladenschluss) bleiben stornierbar bis zum nächsten Z-Bon.
     * Danach läuft es als normale Retoure an der Kasse. Rückgabe: Sperrgrund oder null.
     */
    public function stornoSperrgrund(int $kasseId, string $bonErstelltAm): ?string
    {
        $bonTag = date('Y-m-d', strtotime($bonErstelltAm));
        if ($bonTag !== date('Y-m-d')) {
            return 'Storno nur am selben Tag möglich — der Bon ist vom ' . date('d.m.Y', strtotime($bonTag))
                 . '. Bitte als Retoure an der Kasse buchen.';
        }
        $letzterBis = $this->letzterZBis($kasseId);
        if ($letzterBis !== null && $bonErstelltAm < $letzterBis) {
            return 'Der Bon steht schon auf einem Z-Bon — Storno nicht mehr möglich. Bitte als Retoure an der Kasse buchen.';
        }
        return null;
    }

    /**
     * Storniert einen Bon: markiert Original als storniert, bucht Lagen zurück,
     * erstellt Storno-Bon mit negativen Beträgen.
     */
    public function storniereBon(int $bonId, int $benutzerId): array
    {
        $bon = $this->getBon($bonId);
        if (!$bon) return ['erfolg' => false, 'fehler' => 'Bon nicht gefunden.'];
        if ($bon['storniert']) return ['erfolg' => false, 'fehler' => 'Bon ist bereits storniert.'];
        if ($bon['typ'] !== 'verkauf') return ['erfolg' => false, 'fehler' => 'Nur Verkaufsbons können storniert werden.'];
        $sperre = $this->stornoSperrgrund((int)$bon['kasse_id'], $bon['erstellt_am']);
        if ($sperre) return ['erfolg' => false, 'fehler' => $sperre];

        $bfrSvc = new BfrService();

        // RKSV-Vorabcheck: der BFR selbst ist funktionsfähig, wir lehnen hier rein aus
        // eigener Business-Logik ab — deshalb den ganzen Storno verhindern statt einen
        // Beleg mit falschem "Sicherheitseinrichtung ausgefallen"-Aufdruck zu drucken.
        // Nur der eigene (signierte) Anteil läuft über den Umsatzzähler — Fremdrechnung/Spende
        // war nie darin (PartnerBon). Ohne eigene Positionen wird auch der Storno nicht signiert.
        $stornoEigen  = -abs(round((float)$bon['bruttobetrag'] - (float)$bon['fremd_betrag'] - (float)$bon['spende_betrag'], 2));
        $hatEigenes   = (bool)PartnerBon::eigene($bon['positionen']);
        $stornoBetrag = $stornoEigen;
        if ($bfrSvc->wuerdeUmsatzzaehlerNegativWerden((int)$bon['kasse_id'], $stornoBetrag)) {
            return ['erfolg' => false, 'fehler' => 'Storno nicht möglich: Der RKSV-Gesamtumsatzzähler würde dadurch negativ werden. Bitte administrativ prüfen.'];
        }

        // RKSV-Gate: BFR muss erreichbar sein, BEVOR überhaupt etwas gebucht wird.
        $gate = $bfrSvc->pruefeVorBuchung((int)$bon['kasse_id']);
        if (!$gate['erreichbar']) {
            return ['erfolg' => false, 'bfr_nicht_erreichbar' => true, 'fehler' => BfrService::grundText($gate['grund'] ?? 'bfr_nicht_erreichbar')];
        }

        $kasse = $this->getKasse((int)$bon['kasse_id']);
        $lagerId = $kasse ? (int)$kasse['lager_id'] : 1;

        $this->db->beginTransaction();
        try {
            $this->db->prepare("UPDATE kassen_bons SET storniert = 1 WHERE id = :id")
                ->execute([':id' => $bonId]);

            $stornoBonNr = $this->naechsteBonNr((int)$bon['kasse_id'], 'S');

            // Steuergruppen aus den (negativen) Original-Mengen — dieselbe Berechnung
            // wie bei erstelleBon(), das negative Vorzeichen wandert automatisch durch.
            $stornoPositionen = array_map(function ($pos) {
                $pos['menge'] = -abs((float)$pos['menge']);
                return $pos;
            }, $bon['positionen']);
            $steuer = BfrService::steuerGruppenAusPositionen(PartnerBon::eigene($stornoPositionen));

            $stmt = $this->db->prepare("
                INSERT INTO kassen_bons
                    (bon_nr, typ, kasse_id, zahlungsart, bruttobetrag, fremd_betrag, spende_betrag, spende_bar,
                     benutzer_id, storno_von_id, notiz,
                     steuer_a, steuer_b, steuer_c, steuer_d, steuer_e)
                VALUES
                    (:bon_nr, 'storno', :kasse_id, :zahlungsart, :bruttobetrag, :fremd_betrag, :spende_betrag, :spende_bar,
                     :benutzer_id, :storno_von_id, :notiz,
                     :steuer_a, :steuer_b, :steuer_c, :steuer_d, :steuer_e)
            ");
            $stmt->execute([
                ':bon_nr'        => $stornoBonNr,
                ':kasse_id'      => $bon['kasse_id'],
                ':zahlungsart'   => $bon['zahlungsart'],
                ':bruttobetrag'  => -abs((float)$bon['bruttobetrag']),
                ':fremd_betrag'  => -(float)$bon['fremd_betrag'],
                ':spende_betrag' => -(float)$bon['spende_betrag'],
                ':spende_bar'    => -(float)$bon['spende_bar'],
                ':benutzer_id'   => $benutzerId,
                ':storno_von_id' => $bonId,
                ':notiz'         => 'Storno von ' . $bon['bon_nr'],
                ':steuer_a'      => $steuer['a'],
                ':steuer_b'      => $steuer['b'],
                ':steuer_c'      => $steuer['c'],
                ':steuer_d'      => $steuer['d'],
                ':steuer_e'      => $steuer['e'],
            ]);
            $stornoBonId = (int)$this->db->lastInsertId();

            $lagerSvc = new LagerService();
            $zahlbelegAuftraege = [];
            foreach ($bon['positionen'] as $pos) {
                $stmt2 = $this->db->prepare("
                    INSERT INTO kassen_bon_positionen
                        (bon_id, block, web_auftrag_id, fremd_beleg_nr, artikel_id, artikel_gruppe_id, partner_id, partner_modus,
                         bezeichnung, ean, menge,
                         einzelpreis_brutto, preis_vorher_brutto, mengen_aktion_id, aktion_hinweis,
                         rabatt_prozent, steuer_prozent, charge)
                    VALUES
                        (:bon_id, :block, :web_auftrag_id, :fremd_beleg_nr, :artikel_id, :artikel_gruppe_id, :partner_id, :partner_modus,
                         :bezeichnung, :ean, :menge,
                         :einzelpreis_brutto, :preis_vorher_brutto, :mengen_aktion_id, :aktion_hinweis,
                         :rabatt_prozent, :steuer_prozent, :charge)
                ");
                $istZahlung = ($pos['block'] ?? null) === 'zahlung';
                $stmt2->execute([
                    ':bon_id'             => $stornoBonId,
                    ':block'              => $istZahlung ? 'zahlung' : null,
                    ':web_auftrag_id'     => $istZahlung ? $pos['web_auftrag_id'] : null,
                    ':fremd_beleg_nr'     => $istZahlung ? ($pos['fremd_beleg_nr'] ?? null) : null,
                    ':artikel_id'         => $pos['artikel_id'],
                    ':artikel_gruppe_id'  => $pos['artikel_gruppe_id'] ?? null,
                    ':partner_id'         => $pos['partner_id'] ?? null,
                    ':partner_modus'      => $pos['partner_modus'] ?? null,
                    ':bezeichnung'        => $pos['bezeichnung'],
                    ':ean'                => $pos['ean'],
                    ':menge'              => -abs((float)$pos['menge']),
                    ':einzelpreis_brutto' => $pos['einzelpreis_brutto'],
                    ':preis_vorher_brutto' => $pos['preis_vorher_brutto'] ?? null,   // Storno übernimmt die Mengen-Aktion
                    ':mengen_aktion_id'   => $pos['mengen_aktion_id']   ?? null,
                    ':aktion_hinweis'     => $pos['aktion_hinweis']     ?? null,
                    ':rabatt_prozent'     => $pos['rabatt_prozent'],
                    ':steuer_prozent'     => $pos['steuer_prozent'],
                    ':charge'             => $pos['charge'],
                ]);

                // Zahlbeleg storniert -> Zahlung am Auftrag gegenbuchen
                if ($istZahlung && !empty($pos['web_auftrag_id'])) {
                    $this->stornierteZahlungZuruecknehmen((int)$pos['web_auftrag_id'], (float)$pos['einzelpreis_brutto'] * abs((float)$pos['menge']),
                        $stornoBonId, $stornoBonNr, $bon['bon_nr'], $benutzerId);
                    $zahlbelegAuftraege[] = (int)$pos['web_auftrag_id'];
                }

                if (!empty($pos['artikel_id'])) {
                    $lagerSvc->wareneingang([
                        'artikel_id'  => (int)$pos['artikel_id'],
                        'lager_id'    => $this->lagerFuerArtikel((int)$pos['artikel_id'], $lagerId),
                        'menge'       => abs((float)$pos['menge']),
                        'charge'      => $pos['charge'] ?? null,
                        'referenz'    => 'Storno ' . $bon['bon_nr'],
                        'benutzer_id' => $benutzerId,
                    ]);
                }
            }

            Logger::log('kasse.bon.storniert', 'kassen_bons', $bonId, [
                'storno_bon_id' => $stornoBonId,
            ], $benutzerId);

            $this->db->commit();
        } catch (Exception $e) {
            $this->db->rollBack();
            return ['erfolg' => false, 'fehler' => $e->getMessage()];
        }
        foreach (array_unique($zahlbelegAuftraege) as $aid) {
            AuftragAbschluss::pruefe($aid, $benutzerId);
        }

        // BFR-Signatur nach dem Commit, außerhalb der Transaktion — siehe erstelleBon().
        $kasseVoll = array_merge($this->getKasse((int)$bon['kasse_id']) ?? [], ['id' => (int)$bon['kasse_id']]);
        if (!empty($kasseVoll['bfr_url']) && $hatEigenes) {
            try {
                $bfrSvc->signiereBeleg($stornoBonId, [
                    'bon_nr'       => $stornoBonNr,
                    'erstellt_am'  => date('Y-m-d H:i:s'),
                    'bruttobetrag' => $stornoEigen,
                    'steuer_a'     => $steuer['a'], 'steuer_b' => $steuer['b'],
                    'steuer_c'     => $steuer['c'], 'steuer_d' => $steuer['d'], 'steuer_e' => $steuer['e'],
                ], $kasseVoll);
            } catch (Throwable $e) {
                error_log('[BFR] ' . $e->getMessage());
            }
        }

        return ['erfolg' => true, 'storno_bon_id' => $stornoBonId, 'bon_nr' => $stornoBonNr];
    }

    /**
     * Storno eines Zahlbelegs: Gegenbuchung in auftrag_zahlungen + Zahlungsstatus aus der
     * verbleibenden Zahlungssumme neu setzen (bezahlt/teilbezahlt/ausstehend).
     */
    private function stornierteZahlungZuruecknehmen(int $auftragId, float $betrag, int $stornoBonId, string $stornoBonNr, string $bonNr, int $benutzerId): void
    {
        $repo = new AuftragRepository();
        $repo->insertZahlung($auftragId, -round($betrag, 2), date('Y-m-d'),
            'Storno Zahlbeleg ' . $bonNr . ' (' . $stornoBonNr . ')', $benutzerId, null, $stornoBonId);

        $auftrag = $repo->findById($auftragId);
        $summe   = $repo->getSummeZahlungen($auftragId);
        $gesamt  = round((float)$auftrag['bruttobetrag'] + $repo->getOffeneMahngebuehren($auftragId), 2);
        $neu = $summe >= $gesamt - 0.004 ? 'bezahlt' : ($summe > 0.004 ? 'teilbezahlt' : 'ausstehend');
        if ($neu !== $auftrag['zahlungsstatus']) {
            $repo->updateStatus($auftragId, ['zahlungsstatus' => $neu]);
            $repo->logStatus($auftragId, ['zahlungsstatus' => [$auftrag['zahlungsstatus'], $neu]],
                'Zahlbeleg ' . $bonNr . ' storniert', $benutzerId);
        }
    }

    // ── Bon-Nr generieren ─────────────────────────────────────────────────────

    /**
     * Belegnummer für Verkauf (ohne Präfix) bzw. Storno ('S'): ein Zähler je Kasse und Jahr.
     * X-/Z-Bons zählen NICHT mit (eigene Nummern, siehe naechsteZBonNr/xBonKennung) —
     * sonst entstünden Lücken in den Verkaufsbelegen.
     */
    public function naechsteBonNr(int $kasseId = 1, string $prefix = ''): string
    {
        $jahr = (int)date('Y');
        $n = $this->letzteBelegLaufnummer($kasseId, $jahr) + 1;
        return $this->kassenNr($kasseId) . ($prefix ? '-' . $prefix : '') . '-' . $jahr . '-' . str_pad($n, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Höchste vergebene Laufnummer der Verkaufs-/Stornobelege einer Kasse im Jahr.
     * MAX statt COUNT: früher zählten X-/Z-Bons mit, deren Nummern sind schon verbraucht.
     * Auch Startwert für die Offline-Messekasse (MesseSyncService).
     */
    public function letzteBelegLaufnummer(int $kasseId, int $jahr): int
    {
        $stmt = $this->db->prepare("
            SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(bon_nr, '-', -1) AS UNSIGNED)), 0) FROM kassen_bons
            WHERE kasse_id = :kasse_id AND YEAR(erstellt_am) = :jahr AND typ IN ('verkauf', 'storno')
        ");
        $stmt->execute([':kasse_id' => $kasseId, ':jahr' => $jahr]);
        return (int)$stmt->fetchColumn();
    }

    /** Z-Bon: eigener, fortlaufender Nummernkreis je Kasse ohne Jahr — K1-Z-00001 */
    public function naechsteZBonNr(int $kasseId): string
    {
        $nr   = $this->kassenNr($kasseId);
        $stmt = $this->db->prepare("
            SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(bon_nr, '-', -1) AS UNSIGNED)), 0) FROM kassen_bons
            WHERE kasse_id = :kasse_id AND typ = 'z_bon'
        ");
        $stmt->execute([':kasse_id' => $kasseId]);
        return $nr . '-Z-' . str_pad((int)$stmt->fetchColumn() + 1, 5, '0', STR_PAD_LEFT);
    }

    /** X-Bon: keine Nummer aus einem Zähler, nur eine Kennung aus Kasse + Zeitpunkt */
    public function xBonKennung(int $kasseId): string
    {
        return $this->kassenNr($kasseId) . '-X-' . date('Ymd-His');
    }

    private function kassenNr(int $kasseId): string
    {
        $kasse = $this->getKasse($kasseId);
        return $kasse ? $kasse['kasse_nr'] : 'K' . $kasseId;
    }

    // ── Bon laden ─────────────────────────────────────────────────────────────

    public function getBon(int $bonId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT b.*, k.name AS kasse_name, k.kasse_nr,
                   u.formularname AS benutzer_name,
                   wa.auftrag_nr AS web_auftrag_nr
            FROM kassen_bons b
            LEFT JOIN kassen k ON k.id = b.kasse_id
            LEFT JOIN benutzer u ON u.id = b.benutzer_id
            LEFT JOIN auftraege wa ON wa.id = b.web_auftrag_id
            WHERE b.id = :id
        ");
        $stmt->execute([':id' => $bonId]);
        $bon = $stmt->fetch();
        if (!$bon) return null;

        $stmt2 = $this->db->prepare("
            SELECT * FROM kassen_bon_positionen WHERE bon_id = :bid ORDER BY sort_order, id
        ");
        $stmt2->execute([':bid' => $bonId]);
        $bon['positionen'] = $stmt2->fetchAll();

        // Alle abgeholten Web-Aufträge (Sammelabholung: mehrere) -- für die Zwischen-
        // überschriften auf dem Druck und den Hinweis auf vorher bezahlte Aufträge
        $stmt3 = $this->db->prepare("
            SELECT a.id, a.auftrag_nr, ba.vorher_bezahlt
            FROM kassen_bon_auftraege ba
            JOIN auftraege a ON a.id = ba.auftrag_id
            WHERE ba.bon_id = :bid
            ORDER BY ba.id
        ");
        $stmt3->execute([':bid' => $bonId]);
        $bon['web_auftraege'] = $stmt3->fetchAll();

        return $bon;
    }

    // ── Bon-Journal ───────────────────────────────────────────────────────────

    public function getBonListe(int $kasseId, string $datum = '', int $limit = 100): array
    {
        $where = "WHERE b.kasse_id = :kasse_id";
        $params = [':kasse_id' => $kasseId];
        if ($datum) {
            $where .= " AND DATE(b.erstellt_am) = :datum";
            $params[':datum'] = $datum;
        }
        $stmt = $this->db->prepare("
            SELECT b.id, b.bon_nr, b.typ, b.zahlungsart, b.bruttobetrag,
                   b.storniert, b.erstellt_am, u.formularname AS benutzer_name
            FROM kassen_bons b
            LEFT JOIN benutzer u ON u.id = b.benutzer_id
            $where
            ORDER BY b.id DESC
            LIMIT $limit
        ");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // ── Kassenbuch ────────────────────────────────────────────────────────────

    public function bucheKassenbuch(string $typ, float $betrag, ?string $notiz, int $kasseId, int $benutzerId): array
    {
        if (!in_array($typ, ['einlage', 'entnahme', 'anfangsbestand'])) {
            return ['erfolg' => false, 'fehler' => 'Unbekannter Typ.'];
        }
        if ($betrag <= 0) {
            return ['erfolg' => false, 'fehler' => 'Betrag muss größer als 0 sein.'];
        }
        $stmt = $this->db->prepare("
            INSERT INTO kassenbuch (typ, betrag, notiz, kasse_id, benutzer_id)
            VALUES (:typ, :betrag, :notiz, :kasse_id, :benutzer_id)
        ");
        $stmt->execute([
            ':typ'         => $typ,
            ':betrag'      => $typ === 'entnahme' ? -abs($betrag) : abs($betrag),
            ':notiz'       => $notiz,
            ':kasse_id'    => $kasseId,
            ':benutzer_id' => $benutzerId,
        ]);
        Logger::log('kasse.kassenbuch.' . $typ, 'kassenbuch', (int)$this->db->lastInsertId(), [
            'betrag' => $betrag,
        ], $benutzerId);
        return ['erfolg' => true];
    }

    public function getKassenbuchHeute(int $kasseId): array
    {
        $stmt = $this->db->prepare("
            SELECT k.*, u.formularname AS benutzer_name
            FROM kassenbuch k
            LEFT JOIN benutzer u ON u.id = k.benutzer_id
            WHERE k.kasse_id = :kasse_id AND DATE(k.erstellt_am) = CURDATE()
            ORDER BY k.id DESC
        ");
        $stmt->execute([':kasse_id' => $kasseId]);
        return $stmt->fetchAll();
    }

    // ── Kassenstand ───────────────────────────────────────────────────────────

    /** Kassenstand = Summe aller Kassenbucheinträge + Barumsatz heute */
    /** $bisZeitpunkt (exklusiv, 'Y-m-d H:i:s'): Kassenstand zu diesem Zeitpunkt (Z-Bon-Ende), null = jetzt */
    public function getKassenstand(int $kasseId, ?string $bisZeitpunkt = null): float
    {
        $bis = $bisZeitpunkt ?: '9999-12-31';
        $kb = $this->db->prepare("
            SELECT COALESCE(SUM(betrag), 0) FROM kassenbuch WHERE kasse_id = :kid AND erstellt_am < :bis
        ");
        $kb->execute([':kid' => $kasseId, ':bis' => $bis]);
        $kassenbuch = (float)$kb->fetchColumn();

        $bar = $this->db->prepare("
            SELECT COALESCE(SUM(
                CASE
                    WHEN zahlungsart = 'bar' THEN bruttobetrag
                    -- kombi: bar_betrag = GEGEBENER Betrag, Rückgeld abziehen; Gutschein+Rest bar speichert schon netto
                    WHEN zahlungsart = 'kombi' THEN COALESCE(bar_betrag, 0) - COALESCE(rueckgeld, 0)
                    WHEN zahlungsart = 'gutschein' THEN COALESCE(bar_betrag, 0)
                    ELSE 0
                END
                -- Spenden-Bargeld liegt in der eigenen Spendenlade (PartnerBon::spendeBar)
                - spende_bar
            ), 0)
            FROM kassen_bons
            WHERE kasse_id = :kid AND typ = 'verkauf' AND storniert = 0 AND erstellt_am < :bis
        ");
        $bar->execute([':kid' => $kasseId, ':bis' => $bis]);
        $barumsatz = (float)$bar->fetchColumn();

        return $kassenbuch + $barumsatz;
    }

    // ── X-Bon / Z-Bon ────────────────────────────────────────────────────────

    /** Tagesübersicht: Umsatz, Anzahl Bons, Aufschlüsselung nach Zahlungsart */
    public function getTagesKennzahlen(int $kasseId, ?string $datum = null, ?string $von = null, ?string $bis = null): array
    {
        $datum = $datum ?: date('Y-m-d');
        // Zeitraum: ganzer Tag, oder (Z-Bon) ab dem vorigen Z-Bon dieses Tages — siehe zBereich()
        $params = [':kid' => $kasseId,
                   ':von' => $von ?: $datum . ' 00:00:00',
                   ':bis' => $bis ?: date('Y-m-d', strtotime($datum . ' +1 day')) . ' 00:00:00'];

        // umsatz_gesamt = eigener Umsatz (ohne Fremdrechnung/Spende); die Zahlungsart-Summen
        // bleiben das, was tatsächlich kassiert wurde (inkl. Partnerware), für den Kassensturz.
        // Stornierte Bons zählen nirgends mit (wie Kassenstand, Steuer, Buchhaltungs-Export) —
        // storniert_betrag/anzahl_stornos nur zur Info. Bis 2026-10-29 fehlte der Filter hier.
        $stmt = $this->db->prepare("
            SELECT
                COUNT(CASE WHEN storniert = 0 THEN 1 END)        AS anzahl_bons,
                COALESCE(SUM(CASE WHEN storniert = 0 THEN bruttobetrag - fremd_betrag - spende_betrag ELSE 0 END), 0) AS umsatz_gesamt,
                COALESCE(SUM(CASE WHEN storniert = 0 THEN fremd_betrag  ELSE 0 END), 0) AS partner_fremd,
                COALESCE(SUM(CASE WHEN storniert = 0 THEN spende_betrag ELSE 0 END), 0) AS partner_spende,
                COALESCE(SUM(CASE WHEN storniert = 0 THEN spende_bar    ELSE 0 END), 0) AS partner_spende_bar,
                COALESCE(SUM(CASE WHEN storniert = 1 THEN 0 WHEN zahlungsart = 'bar'           THEN bruttobetrag ELSE 0 END), 0) AS umsatz_bar,
                COALESCE(SUM(CASE WHEN storniert = 1 THEN 0 WHEN zahlungsart = 'karte_extern'  THEN bruttobetrag ELSE 0 END), 0) AS umsatz_karte,
                COALESCE(SUM(CASE WHEN storniert = 1 THEN 0 WHEN zahlungsart = 'gutschein'     THEN COALESCE(gutschein_betrag, bruttobetrag) ELSE 0 END), 0) AS umsatz_gs,
                COALESCE(SUM(CASE WHEN storniert = 1 THEN 0 WHEN zahlungsart = 'kombi' THEN COALESCE(bar_betrag, 0) - COALESCE(rueckgeld, 0) WHEN zahlungsart = 'gutschein' THEN COALESCE(bar_betrag, 0) ELSE 0 END), 0) AS umsatz_kombi_bar,
                COALESCE(SUM(CASE WHEN storniert = 1 THEN 0 WHEN zahlungsart IN ('kombi', 'gutschein') THEN COALESCE(karten_betrag, 0) ELSE 0 END), 0) AS umsatz_kombi_karte,
                COALESCE(SUM(CASE WHEN storniert = 1                 THEN bruttobetrag ELSE 0 END), 0) AS storniert_betrag,
                COUNT(CASE WHEN storniert = 1 THEN 1 END)         AS anzahl_stornos
            FROM kassen_bons
            WHERE kasse_id = :kid
              AND erstellt_am >= :von AND erstellt_am < :bis
              AND typ = 'verkauf'
        ");
        $stmt->execute($params);
        $kennzahlen = $stmt->fetch();

        // Kassenbuch-Bewegungen heute
        $kb = $this->db->prepare("
            SELECT
                COALESCE(SUM(CASE WHEN typ = 'einlage'   THEN betrag ELSE 0 END), 0) AS einlagen,
                COALESCE(SUM(CASE WHEN typ = 'entnahme'  THEN betrag ELSE 0 END), 0) AS entnahmen
            FROM kassenbuch
            WHERE kasse_id = :kid AND erstellt_am >= :von AND erstellt_am < :bis
        ");
        $kb->execute($params);
        $kassenbuch = $kb->fetch();

        return array_merge($kennzahlen, $kassenbuch, ['datum' => $datum]);
    }

    /** Kennzahlen für einen beliebigen Zeitraum (Monats-/Quartalsabschluss) */
    public function getPeriodeKennzahlen(int $kasseId, string $von, string $bis): array
    {
        $params = [':kid' => $kasseId, ':von' => $von, ':bis' => $bis];

        // Umsatz + Zahlungsarten
        $stmt = $this->db->prepare("
            SELECT
                COUNT(CASE WHEN storniert = 0 THEN 1 END)                                        AS anzahl_bons,
                COALESCE(SUM(CASE WHEN storniert = 0 THEN bruttobetrag - fremd_betrag - spende_betrag ELSE 0 END), 0)                    AS umsatz_gesamt,
                COALESCE(SUM(CASE WHEN storniert = 0 THEN fremd_betrag  ELSE 0 END), 0)          AS partner_fremd,
                COALESCE(SUM(CASE WHEN storniert = 0 THEN spende_betrag ELSE 0 END), 0)          AS partner_spende,
                COALESCE(SUM(CASE WHEN storniert = 1 THEN 0 WHEN zahlungsart = 'bar'          THEN bruttobetrag ELSE 0 END), 0) AS umsatz_bar,
                COALESCE(SUM(CASE WHEN storniert = 1 THEN 0 WHEN zahlungsart = 'karte_extern' THEN bruttobetrag ELSE 0 END), 0) AS umsatz_karte,
                COALESCE(SUM(CASE WHEN storniert = 1 THEN 0 WHEN zahlungsart = 'gutschein'    THEN COALESCE(gutschein_betrag, bruttobetrag) ELSE 0 END), 0) AS umsatz_gs,
                COALESCE(SUM(CASE WHEN storniert = 1 THEN 0 WHEN zahlungsart = 'kombi' THEN COALESCE(bar_betrag, 0) - COALESCE(rueckgeld, 0) WHEN zahlungsart = 'gutschein' THEN COALESCE(bar_betrag, 0) ELSE 0 END), 0)     AS umsatz_kombi_bar,
                COALESCE(SUM(CASE WHEN storniert = 1 THEN 0 WHEN zahlungsart IN ('kombi', 'gutschein') THEN COALESCE(karten_betrag, 0) ELSE 0 END), 0)  AS umsatz_kombi_karte,
                COALESCE(SUM(CASE WHEN storniert = 1                THEN bruttobetrag ELSE 0 END), 0) AS storniert_betrag,
                COUNT(CASE WHEN storniert = 1 THEN 1 END)                                        AS anzahl_stornos,
                MIN(DATE(erstellt_am))                                                           AS datum_von,
                MAX(DATE(erstellt_am))                                                           AS datum_bis,
                MIN(bon_nr)                                                                      AS bon_nr_von,
                MAX(bon_nr)                                                                      AS bon_nr_bis
            FROM kassen_bons
            WHERE kasse_id = :kid AND typ = 'verkauf'
              AND DATE(erstellt_am) BETWEEN :von AND :bis
        ");
        $stmt->execute($params);
        $kz = $stmt->fetch();

        // Kassenbuch-Bewegungen im Zeitraum
        $kb = $this->db->prepare("
            SELECT
                COALESCE(SUM(CASE WHEN typ = 'einlage'  THEN betrag ELSE 0 END), 0) AS einlagen,
                COALESCE(SUM(CASE WHEN typ = 'entnahme' THEN betrag ELSE 0 END), 0) AS entnahmen
            FROM kassenbuch
            WHERE kasse_id = :kid AND DATE(erstellt_am) BETWEEN :von AND :bis
        ");
        $kb->execute($params);
        $kassenbuch = $kb->fetch();

        // Steueraufstellung aus Positionen
        $stStmt = $this->db->prepare("
            SELECT bp.steuer_prozent,
                   SUM(ABS(bp.menge) * bp.einzelpreis_brutto * (1 - bp.rabatt_prozent / 100)) AS brutto
            FROM kassen_bon_positionen bp
            INNER JOIN kassen_bons b ON b.id = bp.bon_id
            WHERE b.kasse_id = :kid AND b.typ = 'verkauf' AND b.storniert = 0
              AND DATE(b.erstellt_am) BETWEEN :von AND :bis AND " . PartnerBon::SQL_EIGEN . "
            GROUP BY bp.steuer_prozent ORDER BY bp.steuer_prozent DESC
        ");
        $stStmt->execute($params);
        $steuer = [];
        foreach ($stStmt->fetchAll() as $r) {
            $brutto = (float)$r['brutto'];
            $satz   = (float)$r['steuer_prozent'];
            $netto  = $satz > 0 ? $brutto / (1 + $satz / 100) : $brutto;
            $steuer[] = ['satz' => $satz, 'netto' => round($netto, 2), 'steuer' => round($brutto - $netto, 2), 'brutto' => round($brutto, 2)];
        }

        // Artikelgruppen-Umsätze im Zeitraum
        $agStmt = $this->db->prepare("
            SELECT COALESCE(ag.konto_nr, '?')            AS konto_nr,
                   COALESCE(ag.name, 'Nicht zugeordnet') AS gruppe_name,
                   bp.steuer_prozent,
                   SUM(ABS(bp.menge) * bp.einzelpreis_brutto * (1 - bp.rabatt_prozent / 100)) AS brutto
            FROM kassen_bon_positionen bp
            INNER JOIN kassen_bons b ON b.id = bp.bon_id
            LEFT JOIN artikel a      ON a.id  = bp.artikel_id
            LEFT JOIN artikel_gruppen ag ON ag.id = COALESCE(bp.artikel_gruppe_id, a.artikel_gruppe_id)
            WHERE b.kasse_id = :kid AND b.typ = 'verkauf' AND b.storniert = 0
              AND DATE(b.erstellt_am) BETWEEN :von AND :bis AND " . PartnerBon::SQL_EIGEN . "
            GROUP BY ag.id, ag.konto_nr, ag.name, bp.steuer_prozent
            ORDER BY COALESCE(ag.konto_nr, 'ZZZ'), bp.steuer_prozent DESC
        ");
        $agStmt->execute($params);
        $artikelGruppen = [];
        foreach ($agStmt->fetchAll() as $r) {
            $brutto = (float)$r['brutto'];
            $satz   = (float)$r['steuer_prozent'];
            $netto  = $satz > 0 ? $brutto / (1 + $satz / 100) : $brutto;
            $artikelGruppen[] = [
                'konto_nr'    => $r['konto_nr'],
                'gruppe_name' => $r['gruppe_name'],
                'satz'        => $satz,
                'netto'       => round($netto, 2),
                'steuer'      => round($brutto - $netto, 2),
                'brutto'      => round($brutto, 2),
            ];
        }

        // Z-Bons im Zeitraum (Übersicht)
        $zStmt = $this->db->prepare("
            SELECT a.id, a.datum, a.kassenstand, b.bon_nr
            FROM kassen_abschluesse a
            LEFT JOIN kassen_bons b ON b.id = a.bon_id
            WHERE a.kasse_id = :kid AND a.typ = 'z' AND a.datum BETWEEN :von AND :bis
            ORDER BY a.datum
        ");
        $zStmt->execute($params);
        $zBons = $zStmt->fetchAll();

        return array_merge($kz, $kassenbuch, [
            'steuer'          => $steuer,
            'artikel_gruppen' => $artikelGruppen,
            'z_bons'          => $zBons,
            'anzahl_z_bons'   => count($zBons),
        ]);
    }

    public function erstelleXBon(int $kasseId, int $benutzerId, ?string $datum = null): array
    {
        $daten = $this->sammleAbschlussDaten($kasseId, $datum);
        $bonNr = $this->xBonKennung($kasseId);
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("
                INSERT INTO kassen_bons (bon_nr, typ, kasse_id, bruttobetrag, benutzer_id, notiz)
                VALUES (:bon_nr, 'x_bon', :kasse_id, :bruttobetrag, :benutzer_id, 'X-Bon Zwischenabschluss')
            ");
            $stmt->execute([
                ':bon_nr'       => $bonNr,
                ':kasse_id'     => $kasseId,
                ':bruttobetrag' => $daten['kennzahlen']['umsatz_gesamt'],
                ':benutzer_id'  => $benutzerId,
            ]);
            $bonId = (int)$this->db->lastInsertId();
            $abschlussId = $this->speichereAbschluss($bonId, $kasseId, $benutzerId, 'x', $daten);
            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            return ['erfolg' => false, 'fehler' => $e->getMessage()];
        }
        return ['erfolg' => true, 'bon_nr' => $bonNr, 'abschluss_id' => $abschlussId, 'kennzahlen' => $daten['kennzahlen']];
    }

    /**
     * $datum optional (Y-m-d) — für nachträgliche Z-Bons, z.B. nach einer
     * mehrtägigen Messe wenn die Bons erst nach Rückkehr hochgeladen wurden.
     * Ohne Angabe wie bisher: heutiger Tag.
     */
    public function erstelleZBon(int $kasseId, int $benutzerId, ?string $datum = null): array
    {
        $datum = $datum ?: date('Y-m-d');
        $sperre = $this->zReihenfolgeFehler($kasseId, $datum);
        if ($sperre) return ['erfolg' => false, 'fehler' => $sperre];

        $daten = $this->sammleAbschlussDaten($kasseId, $datum);
        $bonNr = $this->naechsteZBonNr($kasseId);
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("
                INSERT INTO kassen_bons (bon_nr, typ, kasse_id, bruttobetrag, benutzer_id, notiz)
                VALUES (:bon_nr, 'z_bon', :kasse_id, :bruttobetrag, :benutzer_id, :notiz)
            ");
            $stmt->execute([
                ':bon_nr'       => $bonNr,
                ':kasse_id'     => $kasseId,
                ':bruttobetrag' => $daten['kennzahlen']['umsatz_gesamt'],
                ':benutzer_id'  => $benutzerId,
                ':notiz'        => 'Z-Bon ' . date('d.m.Y', strtotime($datum ?: 'now')) . ' | Stand: ' . number_format($daten['kassenstand'], 2, '.', ''),
            ]);
            $bonId = (int)$this->db->lastInsertId();
            $abschlussId = $this->speichereAbschluss($bonId, $kasseId, $benutzerId, 'z', $daten);
            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            return ['erfolg' => false, 'fehler' => $e->getMessage()];
        }
        Logger::log('kasse.z_bon', 'kassen_abschluesse', $abschlussId, $daten['kennzahlen'], $benutzerId);
        return ['erfolg' => true, 'bon_nr' => $bonNr, 'abschluss_id' => $abschlussId, 'kennzahlen' => $daten['kennzahlen'], 'kassenstand' => $daten['kassenstand']];
    }

    /**
     * Z-Bons einer Kasse laufen streng in Tagesreihenfolge: ein später nachgeholter Z-Bon für
     * einen früheren Tag hätte sonst eine höhere Nummer als der des Folgetags.
     * Jeder Z-Bon deckt den Zeitraum seit dem vorigen Z-Bon ab (zBereich) — kommt nach dem
     * Z-Bon am selben Tag noch ein Kunde, gibt es einen zweiten Z-Bon für diesen Tag.
     * Erlaubt ist ein Z-Bon für $datum, wenn kein früherer Tag mit offenen Buchungen wartet
     * und (am Tag des letzten Z-Bons) seither neu gebucht wurde. Rückgabe: Fehlertext oder null.
     */
    public function zReihenfolgeFehler(int $kasseId, string $datum): ?string
    {
        if ($datum > date('Y-m-d')) return 'Ein Z-Bon für einen zukünftigen Tag ist nicht möglich.';
        $letzter = $this->letzterZTag($kasseId);
        if ($letzter !== null && $datum < $letzter) {
            return 'Für diese Kasse gibt es schon einen Z-Bon vom ' . date('d.m.Y', strtotime($letzter))
                 . ' — ein Z-Bon für einen früheren Tag ist nicht mehr möglich.';
        }
        $offen = $this->offeneZTage($kasseId, $datum);
        if ($offen) {
            return 'Zuerst die früheren Tage abschließen (Z-Bon der Reihe nach): '
                 . implode(', ', array_map(fn($d) => date('d.m.Y', strtotime($d)), $offen)) . '.';
        }
        if ($datum === $letzter && !$this->hatOffeneBuchungen($kasseId, $datum)) {
            return 'Für den ' . date('d.m.Y', strtotime($datum)) . ' gibt es bereits einen Z-Bon — seither wurde nichts mehr gebucht.';
        }
        return null;
    }

    /** Datum des letzten Z-Bons der Kasse (Y-m-d) oder null */
    public function letzterZTag(int $kasseId): ?string
    {
        $stmt = $this->db->prepare("SELECT MAX(datum) FROM kassen_abschluesse WHERE kasse_id = ? AND typ = 'z'");
        $stmt->execute([$kasseId]);
        return $stmt->fetchColumn() ?: null;
    }

    /** Ende des vom letzten Z-Bon abgedeckten Zeitraums (exklusiv) oder null — alles davor ist abgeschlossen */
    public function letzterZBis(int $kasseId): ?string
    {
        $stmt = $this->db->prepare("SELECT MAX(bis_zeitpunkt) FROM kassen_abschluesse WHERE kasse_id = ? AND typ = 'z'");
        $stmt->execute([$kasseId]);
        return $stmt->fetchColumn() ?: null;
    }

    /**
     * Zeitraum [von, bis) eines Z-/X-Bons für $datum: ab dem Ende des letzten Z-Bons (frühestens
     * Tagesbeginn), bis jetzt bzw. Tagesende bei nachträglichen Z-Bons.
     */
    public function zBereich(int $kasseId, string $datum): array
    {
        $tagBeginn  = $datum . ' 00:00:00';
        $tagEnde    = date('Y-m-d', strtotime($datum . ' +1 day')) . ' 00:00:00';
        $letzterBis = $this->letzterZBis($kasseId);
        $von = $letzterBis && $letzterBis > $tagBeginn ? $letzterBis : $tagBeginn;
        // +1 s: ein Bon in derselben Sekunde gehört noch dazu (bis ist exklusiv)
        $bis = min(date('Y-m-d H:i:s', time() + 1), $tagEnde);
        return [min($von, $bis), $bis];
    }

    /** Gibt es an $datum Buchungen, die noch auf keinem Z-Bon stehen? */
    public function hatOffeneBuchungen(int $kasseId, string $datum): bool
    {
        [$von, $bis] = $this->zBereich($kasseId, $datum);
        $stmt = $this->db->prepare("
            SELECT 1 FROM kassen_bons
            WHERE kasse_id = ? AND typ IN ('verkauf', 'storno') AND erstellt_am >= ? AND erstellt_am < ?
            LIMIT 1
        ");
        $stmt->execute([$kasseId, $von, $bis]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Tage vor $vorDatum mit Buchungen, die noch auf keinem Z-Bon stehen, älteste zuerst
     * (= noch abzuschließen). Enthält auch den Tag des letzten Z-Bons, wenn danach noch gebucht wurde.
     */
    public function offeneZTage(int $kasseId, string $vorDatum): array
    {
        $letzterBis = $this->letzterZBis($kasseId);
        $stmt = $this->db->prepare("
            SELECT DISTINCT DATE(erstellt_am) FROM kassen_bons
            WHERE kasse_id = :kid AND typ IN ('verkauf', 'storno')
              AND erstellt_am >= :ab AND erstellt_am < :vor
            ORDER BY 1
        ");
        $stmt->execute([
            ':kid' => $kasseId,
            ':ab'  => $letzterBis ?: '1970-01-01',
            ':vor' => $vorDatum,
        ]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    private function sammleAbschlussDaten(int $kasseId, ?string $datum = null): array
    {
        $datum       = $datum ?: date('Y-m-d');
        // Zeitraum ab dem vorigen Z-Bon (2. Z-Bon am selben Tag deckt nur die Buchungen danach)
        [$von, $bis] = $this->zBereich($kasseId, $datum);
        $kennzahlen  = $this->getTagesKennzahlen($kasseId, $datum, $von, $bis);
        // Kassenstand zum Ende des Zeitraums (nachträglicher Z-Bon: Ende jenes Tages)
        $kassenstand = $this->getKassenstand($kasseId, $bis);
        $zp = [':kid' => $kasseId, ':von' => $von, ':bis' => $bis];

        // Steueraufstellung aus Bon-Positionen
        $stStmt = $this->db->prepare("
            SELECT bp.steuer_prozent,
                   SUM(ABS(bp.menge) * bp.einzelpreis_brutto * (1 - bp.rabatt_prozent / 100)) AS brutto
            FROM kassen_bon_positionen bp
            INNER JOIN kassen_bons b ON b.id = bp.bon_id
            WHERE b.kasse_id = :kid AND b.erstellt_am >= :von AND b.erstellt_am < :bis
              AND b.typ = 'verkauf' AND b.storniert = 0 AND " . PartnerBon::SQL_EIGEN . "
            GROUP BY bp.steuer_prozent
            ORDER BY bp.steuer_prozent DESC
        ");
        $stStmt->execute($zp);
        $steuerRohdaten = $stStmt->fetchAll();
        $steuerTabelle = [];
        foreach ($steuerRohdaten as $r) {
            $brutto = (float)$r['brutto'];
            $satz   = (float)$r['steuer_prozent'];
            $netto  = $satz > 0 ? $brutto / (1 + $satz / 100) : $brutto;
            $steuerTabelle[] = [
                'satz'   => $satz,
                'netto'  => round($netto, 2),
                'steuer' => round($brutto - $netto, 2),
                'brutto' => round($brutto, 2),
            ];
        }

        // Artikelgruppen-Umsätze (pro Gruppe + Steuersatz)
        $agStmt = $this->db->prepare("
            SELECT COALESCE(ag.konto_nr, '?')            AS konto_nr,
                   COALESCE(ag.name, 'Nicht zugeordnet') AS gruppe_name,
                   bp.steuer_prozent,
                   SUM(ABS(bp.menge) * bp.einzelpreis_brutto * (1 - bp.rabatt_prozent / 100)) AS brutto
            FROM kassen_bon_positionen bp
            INNER JOIN kassen_bons b ON b.id = bp.bon_id
            LEFT JOIN artikel a      ON a.id  = bp.artikel_id
            LEFT JOIN artikel_gruppen ag ON ag.id = COALESCE(bp.artikel_gruppe_id, a.artikel_gruppe_id)
            WHERE b.kasse_id = :kid AND b.erstellt_am >= :von AND b.erstellt_am < :bis
              AND b.typ = 'verkauf' AND b.storniert = 0 AND " . PartnerBon::SQL_EIGEN . "
            GROUP BY ag.id, ag.konto_nr, ag.name, bp.steuer_prozent
            ORDER BY COALESCE(ag.konto_nr, 'ZZZ'), bp.steuer_prozent DESC
        ");
        $agStmt->execute($zp);
        $artikelGruppen = [];
        foreach ($agStmt->fetchAll() as $r) {
            $brutto = (float)$r['brutto'];
            $satz   = (float)$r['steuer_prozent'];
            $netto  = $satz > 0 ? $brutto / (1 + $satz / 100) : $brutto;
            $artikelGruppen[] = [
                'konto_nr'    => $r['konto_nr'],
                'gruppe_name' => $r['gruppe_name'],
                'satz'        => $satz,
                'netto'       => round($netto, 2),
                'steuer'      => round($brutto - $netto, 2),
                'brutto'      => round($brutto, 2),
            ];
        }

        // Bon-Nummernbereich heute
        $rStmt = $this->db->prepare("
            SELECT MIN(bon_nr) AS bon_nr_von, MAX(bon_nr) AS bon_nr_bis
            FROM kassen_bons
            WHERE kasse_id = :kid AND erstellt_am >= :von AND erstellt_am < :bis AND typ = 'verkauf'
        ");
        $rStmt->execute($zp);
        $range = $rStmt->fetch();

        // Nacherfassungen (Papier-Messe): heute signiert, gehören aber umsatzmäßig zum
        // Belegdatum. Eigener Abschnitt, damit ein Prüfer sie mit der Export-Losung des
        // Belegdatums (Text "Messe N Belege x–y") abgleichen kann. Sie sind in den
        // Summen oben enthalten (RKSV: Z-Bon = alles, was die Kasse heute signiert hat).
        $nStmt = $this->db->prepare("
            SELECT messe_sync_id, handbeleg_datum,
                   COUNT(*) AS anzahl,
                   GROUP_CONCAT(handbeleg_nr ORDER BY handbeleg_nr + 0, handbeleg_nr SEPARATOR ', ') AS belege,
                   MIN(bon_nr) AS bon_nr_von, MAX(bon_nr) AS bon_nr_bis,
                   SUM(CASE WHEN zahlungsart = 'bar'          THEN bruttobetrag ELSE 0 END) AS bar,
                   SUM(CASE WHEN zahlungsart = 'karte_extern' THEN bruttobetrag ELSE 0 END) AS karte,
                   SUM(bruttobetrag) AS brutto
            FROM kassen_bons
            WHERE kasse_id = :kid AND erstellt_am >= :von AND erstellt_am < :bis
              AND typ = 'verkauf' AND storniert = 0 AND handbeleg_nr IS NOT NULL
            GROUP BY messe_sync_id, handbeleg_datum
            ORDER BY handbeleg_datum, messe_sync_id
        ");
        $nStmt->execute($zp);
        $nacherfassungen = array_map(fn($r) => [
            'messe_sync_id'   => (int)$r['messe_sync_id'],
            'handbeleg_datum' => $r['handbeleg_datum'],
            'anzahl'          => (int)$r['anzahl'],
            'belege'          => $r['belege'],
            'bon_nr_von'      => $r['bon_nr_von'],
            'bon_nr_bis'      => $r['bon_nr_bis'],
            'bar'             => round((float)$r['bar'], 2),
            'karte'           => round((float)$r['karte'], 2),
            'brutto'          => round((float)$r['brutto'], 2),
        ], $nStmt->fetchAll());

        $partnerUmsaetze = $this->getPartnerUmsaetze($kasseId, $datum, $von, $bis);

        return [
            'datum'          => $datum,
            'von'            => $von,
            'bis'            => $bis,
            'kassenstand'    => $kassenstand,
            'kennzahlen'     => $kennzahlen,
            'steuer'         => $steuerTabelle,
            'artikel_gruppen'=> $artikelGruppen,
            'bon_nr_von'     => $range['bon_nr_von'] ?? null,
            'bon_nr_bis'     => $range['bon_nr_bis'] ?? null,
            'nacherfassungen'=> $nacherfassungen,
            'partner_umsaetze' => $partnerUmsaetze,
        ];
    }

    /**
     * Partnerumsätze eines Tages (Fremdrechnung + Spende) je Partner: nicht im eigenen Umsatz/RKSV,
     * aber kassiert → für Kassensturz, X-/Z-Bon und Weitergabe an den Partner.
     */
    public function getPartnerUmsaetze(int $kasseId, string $datum, ?string $von = null, ?string $bis = null): array
    {
        $pStmt = $this->db->prepare("
            SELECT bp.partner_id, bp.partner_modus, p.name AS partner_name,
                   COUNT(DISTINCT b.id) AS anzahl_bons,
                   SUM(bp.menge * bp.einzelpreis_brutto * (1 - bp.rabatt_prozent / 100)) AS brutto
            FROM kassen_bon_positionen bp
            INNER JOIN kassen_bons b ON b.id = bp.bon_id
            LEFT JOIN partner p ON p.id = bp.partner_id
            WHERE b.kasse_id = :kid AND b.erstellt_am >= :von AND b.erstellt_am < :bis
              AND b.typ = 'verkauf' AND b.storniert = 0
              AND bp.partner_modus IN ('fremdrechnung', 'spende')
            GROUP BY bp.partner_id, bp.partner_modus, p.name
            ORDER BY bp.partner_modus, p.name
        ");
        $pStmt->execute([':kid' => $kasseId,
                         ':von' => $von ?: $datum . ' 00:00:00',
                         ':bis' => $bis ?: date('Y-m-d', strtotime($datum . ' +1 day')) . ' 00:00:00']);
        return array_map(fn($r) => [
            'partner_id'   => (int)$r['partner_id'],
            'partner_name' => $r['partner_name'] ?? ('Partner #' . $r['partner_id']),
            'modus'        => $r['partner_modus'],
            'anzahl_bons'  => (int)$r['anzahl_bons'],
            'brutto'       => round((float)$r['brutto'], 2),
        ], $pStmt->fetchAll());
    }

    private function speichereAbschluss(int $bonId, int $kasseId, int $benutzerId, string $typ, array $daten): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO kassen_abschluesse (bon_id, kasse_id, kassierer_id, typ, datum, bis_zeitpunkt, kassenstand, daten)
            VALUES (:bon_id, :kasse_id, :kassierer_id, :typ, :datum, :bis_zeitpunkt, :kassenstand, :daten)
        ");
        $stmt->execute([
            ':bon_id'      => $bonId,
            ':kasse_id'    => $kasseId,
            ':kassierer_id'=> $benutzerId ?: null,
            ':typ'         => $typ,
            ':datum'       => $daten['datum'],
            ':bis_zeitpunkt' => $daten['bis'],
            ':kassenstand' => $daten['kassenstand'],
            ':daten'       => json_encode($daten, JSON_UNESCAPED_UNICODE),
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function getAbschluss(int $id): ?array
    {
        $stmt = $this->db->prepare("
            SELECT a.*, b.bon_nr, k.name AS kasse_name, k.kasse_nr,
                   u.formularname AS kassierer_name
            FROM kassen_abschluesse a
            LEFT JOIN kassen_bons b   ON b.id = a.bon_id
            LEFT JOIN kassen k        ON k.id = a.kasse_id
            LEFT JOIN benutzer u      ON u.id = a.kassierer_id
            WHERE a.id = :id
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        if (!$row) return null;
        $row['daten'] = json_decode($row['daten'], true);
        return $row;
    }

    public function getAbschlussListe(int $kasseId, int $limit = 90): array
    {
        $stmt = $this->db->prepare("
            SELECT a.id, a.typ, a.datum, a.kassenstand, a.erstellt_am, b.bon_nr,
                   u.formularname AS kassierer_name,
                   JSON_UNQUOTE(JSON_EXTRACT(a.daten, '$.kennzahlen.umsatz_gesamt')) AS umsatz
            FROM kassen_abschluesse a
            LEFT JOIN kassen_bons b  ON b.id = a.bon_id
            LEFT JOIN benutzer u     ON u.id = a.kassierer_id
            WHERE a.kasse_id = :kid
            ORDER BY a.erstellt_am DESC
            LIMIT :lim
        ");
        $stmt->bindValue(':kid', $kasseId, \PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit,   \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    // ── Offene Auswahl ────────────────────────────────────────────────────────

    public function getOffeneAuswahl(string $status = 'offen'): array
    {
        $stmt = $this->db->prepare("
            SELECT oa.*, u.formularname AS benutzer_name
            FROM offene_auswahl oa
            LEFT JOIN benutzer u ON u.id = oa.benutzer_id
            WHERE oa.status = :status
            ORDER BY oa.ausgegeben_am DESC
        ");
        $stmt->execute([':status' => $status]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['positionen'] = json_decode($r['positionen'], true) ?: [];
        }
        return $rows;
    }

    public function erstelleMitgeben(array $daten, array $positionen, int $benutzerId): array
    {
        if (empty($positionen)) return ['erfolg' => false, 'fehler' => 'Keine Artikel.'];

        $lagerId = (int)($daten['lager_id'] ?? 1);
        $lagerSvc = new LagerService();

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("
                INSERT INTO offene_auswahl
                    (kunden_name, kunden_id, lager_id, positionen, rueckgabe_bis, notiz, benutzer_id)
                VALUES
                    (:kunden_name, :kunden_id, :lager_id, :positionen, :rueckgabe_bis, :notiz, :benutzer_id)
            ");
            $stmt->execute([
                ':kunden_name'   => $daten['kunden_name']   ?? null,
                ':kunden_id'     => $daten['kunden_id']     ?? null,
                ':lager_id'      => $lagerId,
                ':positionen'    => json_encode($positionen),
                ':rueckgabe_bis' => $daten['rueckgabe_bis'] ?? null,
                ':notiz'         => $daten['notiz']         ?? null,
                ':benutzer_id'   => $benutzerId,
            ]);
            $oaId = (int)$this->db->lastInsertId();

            foreach ($positionen as $pos) {
                if (!empty($pos['artikel_id'])) {
                    $lagerSvc->warenausgang([
                        'artikel_id'  => (int)$pos['artikel_id'],
                        'lager_id'    => $lagerId,
                        'menge'       => (float)($pos['menge'] ?? 1),
                        'referenz'    => 'Offene Auswahl #' . $oaId,
                        'benutzer_id' => $benutzerId,
                    ]);
                }
            }

            $this->db->commit();
            return ['erfolg' => true, 'oa_id' => $oaId];
        } catch (Exception $e) {
            $this->db->rollBack();
            return ['erfolg' => false, 'fehler' => $e->getMessage()];
        }
    }

    public function offeneAuswahlZurueck(int $oaId, int $benutzerId): array
    {
        $stmt = $this->db->prepare("SELECT * FROM offene_auswahl WHERE id = :id AND status = 'offen'");
        $stmt->execute([':id' => $oaId]);
        $oa = $stmt->fetch();
        if (!$oa) return ['erfolg' => false, 'fehler' => 'Nicht gefunden oder bereits abgeschlossen.'];

        $lagerSvc = new LagerService();
        $positionen = json_decode($oa['positionen'], true) ?: [];
        foreach ($positionen as $pos) {
            if (!empty($pos['artikel_id'])) {
                $lagerSvc->wareneingang([
                    'artikel_id'  => (int)$pos['artikel_id'],
                    'lager_id'    => (int)$oa['lager_id'],
                    'menge'       => (float)($pos['menge'] ?? 1),
                    'charge'      => $pos['charge'] ?? null,
                    'referenz'    => 'Rückgabe Offene Auswahl #' . $oaId,
                    'benutzer_id' => $benutzerId,
                ]);
            }
        }
        $this->db->prepare("UPDATE offene_auswahl SET status = 'zurueck' WHERE id = :id")
            ->execute([':id' => $oaId]);

        return ['erfolg' => true];
    }

    /** Aktuellen Lagerbestand eines Artikels in einem Lager holen (für Korrekturbuchungs-Prüfung). */
    private function getAktuellerBestand(int $artikelId, int $lagerId): float
    {
        $stmt = $this->db->prepare("
            SELECT COALESCE(SUM(bestand), 0)
            FROM lagerbestand
            WHERE artikel_id = :aid AND lager_id = :lid
        ");
        $stmt->execute([':aid' => $artikelId, ':lid' => $lagerId]);
        return (float)$stmt->fetchColumn();
    }

    /**
     * Teilrückgabe einer offenen Auswahl.
     * $rueckgabe: [{artikel_id, menge}] — nur was zurückkommt.
     * Artikel die nicht in $rueckgabe sind gelten als gekauft → werden zu einem Bon.
     */
    public function offeneAuswahlTeilrueckgabe(int $oaId, array $rueckgabe, int $benutzerId): array
    {
        $stmt = $this->db->prepare("SELECT * FROM offene_auswahl WHERE id = :id AND status = 'offen'");
        $stmt->execute([':id' => $oaId]);
        $oa = $stmt->fetch();
        if (!$oa) return ['erfolg' => false, 'fehler' => 'Nicht gefunden oder bereits abgeschlossen.'];

        $positionen = json_decode($oa['positionen'], true) ?: [];
        $lagerId    = (int)$oa['lager_id'];
        $lagerSvc   = new LagerService();

        // Rückgabe-Index: artikel_id → zurückgekommen Menge
        $rueckIdx = [];
        foreach ($rueckgabe as $r) {
            $rueckIdx[(int)$r['artikel_id']] = (float)$r['menge'];
        }

        $this->db->beginTransaction();
        try {
            $bonPositionen = [];
            foreach ($positionen as $pos) {
                $artId      = (int)($pos['artikel_id'] ?? 0);
                $mengaRaus  = (float)($pos['menge'] ?? 1);
                $mengeRueck = $rueckIdx[$artId] ?? 0.0;
                $mengeKauf  = $mengaRaus - $mengeRueck;

                // Was zurückkommt → Lager zurückbuchen
                if ($artId > 0 && $mengeRueck > 0) {
                    $lagerSvc->wareneingang([
                        'artikel_id'  => $artId,
                        'lager_id'    => $lagerId,
                        'menge'       => $mengeRueck,
                        'charge'      => $pos['charge'] ?? null,
                        'referenz'    => 'Teilrückgabe Offene Auswahl #' . $oaId,
                        'benutzer_id' => $benutzerId,
                    ]);
                }

                // Was behalten wird → Bon-Position
                if ($mengeKauf > 0) {
                    $bonPositionen[] = array_merge($pos, ['menge' => $mengeKauf, 'block' => 'addon']);
                }
            }

            $this->db->prepare("UPDATE offene_auswahl SET status = 'gekauft' WHERE id = :id")
                ->execute([':id' => $oaId]);

            $this->db->commit();

            $result = ['erfolg' => true, 'oa_id' => $oaId];
            if (!empty($bonPositionen)) {
                $result['bon_positionen'] = $bonPositionen;
                $result['hinweis'] = 'Verkaufte Artikel als Bon abschließen.';
            }
            return $result;

        } catch (Exception $e) {
            $this->db->rollBack();
            return ['erfolg' => false, 'fehler' => $e->getMessage()];
        }
    }

    /**
     * Schwund-Buchung: Artikel abschreiben ohne Verkauf (Verlust, Beschädigung, Messe-Differenz).
     * $positionen: [{artikel_id, menge, charge?}]
     */
    public function schwundBuchen(array $positionen, string $grund, int $lagerId, int $benutzerId): array
    {
        if (empty($positionen)) return ['erfolg' => false, 'fehler' => 'Keine Positionen.'];

        $lagerSvc = new LagerService();
        $this->db->beginTransaction();
        try {
            foreach ($positionen as $pos) {
                if (empty($pos['artikel_id']) || empty($pos['menge'])) continue;
                $lagerSvc->warenausgang([
                    'artikel_id'  => (int)$pos['artikel_id'],
                    'lager_id'    => $lagerId,
                    'menge'       => (float)$pos['menge'],
                    'charge'      => $pos['charge'] ?? null,
                    'referenz'    => 'Schwund: ' . $grund,
                    'benutzer_id' => $benutzerId,
                ]);
            }
            Logger::log('kasse.schwund', 'lagerbestand', 0, [
                'grund'     => $grund,
                'lager_id'  => $lagerId,
                'positionen' => count($positionen),
            ], $benutzerId);
            $this->db->commit();
            return ['erfolg' => true];
        } catch (Exception $e) {
            $this->db->rollBack();
            return ['erfolg' => false, 'fehler' => $e->getMessage()];
        }
    }

    /** ID des Platzhalter-Artikels 99-9999 (Diverses) für auftrag_positionen. */
    public function getDiversArtikelId(): int
    {
        $stmt = $this->db->prepare("SELECT id FROM artikel WHERE artikelnummer = '99-9999' LIMIT 1");
        $stmt->execute();
        return (int)($stmt->fetchColumn() ?: 0);
    }

    /**
     * Artikelgruppen für die Kacheln im Divers-Dialog (+ Auswahl der Gruppen-Tasten
     * in den Kassen-Einstellungen). 'ist_standard' markiert die Gruppe des
     * Platzhalters 99-9999 — die ist im Dialog vorausgewählt.
     */
    public function getKassenGruppen(): array
    {
        $stmt = $this->db->query("
            SELECT ag.id, ag.konto_nr, ag.name, ag.standard_steuer_prozent,
                   (ag.id = (SELECT art.artikel_gruppe_id FROM artikel art
                             WHERE art.artikelnummer = '99-9999' LIMIT 1)) AS ist_standard
            FROM artikel_gruppen ag
            WHERE ag.aktiv = 1 AND ag.an_kasse_waehlbar = 1
            ORDER BY ag.sortierung, ag.konto_nr
        ");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Preis an der Kasse: Sale/Aktion wie im Shop ───────────────────────────
    // Bis 2026-11-14 kam an der Kasse nur der Standardpreis an (Inline-Subquery). Jetzt gilt derselbe
    // Effektivpreis wie überall (PreisService: Sale → Aktion → Standard) für die Standard-Kundengruppe.
    // preis_reduziert = Sale/Aktion läuft → nimmt nicht an Mengen-Aktionen teil (kein doppelter Rabatt).

    private ?int $standardKgId = null;

    public function mitEffektivPreis(array $a, ?int $artikelId = null): array
    {
        $id = $artikelId ?? (int)($a['id'] ?? 0);
        if (!$id || !empty($a['ist_konfigurierbar'])) return $a;   // Konfigurator rechnet selbst (KonfiguratorService)
        if ($this->standardKgId === null) {
            $this->standardKgId = (int)$this->db->query("SELECT id FROM kundengruppen WHERE ist_standard = 1 LIMIT 1")->fetchColumn();
        }
        static $preisSvc = null;
        $preisSvc ??= new PreisService();
        $e = $preisSvc->getEffektiverPreis($id, $this->standardKgId);
        $a['preis_normal']    = (float)($a['brutto_vk'] ?? 0);
        $a['preis_reduziert'] = in_array($e['quelle'], ['sale', 'aktion'], true) && $e['brutto_vk'] !== null
                                && (float)$e['brutto_vk'] < $a['preis_normal'] - 0.004;
        if ($a['preis_reduziert']) {
            $a['brutto_vk']  = (float)$e['brutto_vk'];
            $a['preis_info'] = $e['quelle'] === 'sale' ? 'Sale' : ('Aktion ' . ($e['info'] ?? ''));
        }
        return $a;
    }

    /** Für bon_speichern.php: welche Artikel haben heute einen Sale-/Aktionspreis? @return array id => true */
    public function reduzierteArtikel(array $artikelIds): array
    {
        $erg = [];
        foreach (array_unique(array_filter(array_map('intval', $artikelIds))) as $id) {
            $a = $this->mitEffektivPreis(['id' => $id, 'brutto_vk' => (float)$this->db->query(
                "SELECT COALESCE((SELECT ap.brutto_vk FROM artikel_preise ap JOIN kundengruppen kg ON kg.id = ap.kundengruppen_id AND kg.ist_standard = 1
                  WHERE ap.artikel_id = $id ORDER BY ap.gueltig_ab DESC LIMIT 1), 0)")->fetchColumn()]);
            if ($a['preis_reduziert']) $erg[$id] = true;
        }
        return $erg;
    }

    // ── Schnellwahl ───────────────────────────────────────────────────────────
    // Ein Slot ist entweder Artikel-Taste (artikel_id) oder Gruppen-Taste
    // (artikel_gruppe_id → öffnet den Divers-Dialog mit vorgewählter Gruppe).

    /**
     * Verpackungen (Migration 280, Typ VERPACKUNG) findet die Kasse nur, wenn Einstellungen → System →
     * „Verpackungen an der Kasse“ an ist (z.B. Tragetasche auf der Schnellwahl). Fester SQL-Teil ohne Eingaben.
     */
    private static function verpackungFilter(): string
    {
        require_once __DIR__ . '/../verpackung/VerpackungService.php';
        return VerpackungService::kasse()
            ? ''
            : " AND a.artikeltyp_id NOT IN (SELECT id FROM artikel_typen WHERE code = 'VERPACKUNG')";
    }

    public function getSchnellwahl(int $kasseId): array
    {
        try {
            $stmt = $this->db->prepare("
                SELECT s.slot, s.artikel_id, s.artikel_gruppe_id, s.label,
                       a.name              AS artikel_name,
                       a.artikelnummer,
                       ag.name             AS gruppe_name,
                       ag.standard_steuer_prozent AS gruppe_steuer,
                       COALESCE(s.label, a.name, ag.name) AS anzeige_name,
                       COALESCE(
                           (SELECT ap.brutto_vk
                            FROM artikel_preise ap
                            INNER JOIN kundengruppen kg ON kg.id = ap.kundengruppen_id AND kg.ist_standard = 1
                            WHERE ap.artikel_id = a.id
                              AND (ap.gueltig_ab IS NULL OR ap.gueltig_ab <= CURDATE())
                              AND (ap.gueltig_bis IS NULL OR ap.gueltig_bis >= CURDATE())
                            ORDER BY ap.gueltig_ab DESC LIMIT 1
                           ), 0
                       ) AS brutto_vk,
                       (SELECT ac.code FROM artikel_codes ac
                        WHERE ac.artikel_id = a.id AND ac.typ = 'GTIN13' LIMIT 1
                       ) AS ean,
                       sk.satz AS steuer_prozent
                FROM kassen_schnellwahl s
                LEFT JOIN artikel a ON a.id = s.artikel_id
                LEFT JOIN artikel_gruppen ag ON ag.id = s.artikel_gruppe_id AND ag.aktiv = 1
                LEFT JOIN steuerklassen sk ON sk.id = a.steuerklasse_id
                WHERE s.kasse_id = :kasse_id
                ORDER BY s.slot
            ");
            $stmt->execute([':kasse_id' => $kasseId]);
            $rows = $stmt->fetchAll();
            $result = [];
            foreach ($rows as $r) {
                if (!empty($r['artikel_id'])) $r = $this->mitEffektivPreis($r, (int)$r['artikel_id']);
                $result[(int)$r['slot']] = $r;
            }
            return $result;
        } catch (\Exception $e) {
            return [];
        }
    }

    public function setSchnellwahl(int $kasseId, int $slot, ?int $artikelId, ?string $label): bool
    {
        if ($artikelId === null) {
            $stmt = $this->db->prepare("DELETE FROM kassen_schnellwahl WHERE kasse_id = :kid AND slot = :slot");
            $stmt->execute([':kid' => $kasseId, ':slot' => $slot]);
        } else {
            $stmt = $this->db->prepare("
                INSERT INTO kassen_schnellwahl (kasse_id, slot, artikel_id, label)
                VALUES (:kid, :slot, :aid, :label)
                ON DUPLICATE KEY UPDATE artikel_id = :aid2, label = :label2
            ");
            $stmt->execute([
                ':kid'    => $kasseId,
                ':slot'   => $slot,
                ':aid'    => $artikelId,
                ':label'  => $label ?: null,
                ':aid2'   => $artikelId,
                ':label2' => $label ?: null,
            ]);
        }
        return true;
    }

    // ── Artikel-Textsuche (für Kasse) ─────────────────────────────────────────

    public function sucheArtikel(string $suche, int $lagerId, int $limit = 20): array
    {
        $q = '%' . $suche . '%';
        $stmt = $this->db->prepare("
            SELECT
                a.id,
                a.name              AS bezeichnung,
                a.artikelnummer,
                a.ist_vater,
                a.ist_konfigurierbar,
                a.ueberverkauf_erlaubt,
                a.charge_pflicht,
                -- Partnerware: im Warenkorb kennzeichnen (Fremdrechnung/Spende = eigener Bon-Abschnitt)
                a.partner_modus,
                (SELECT pp.name FROM partner pp WHERE pp.id = a.partner_id) AS partner_name,
                sk.satz             AS steuer_prozent,
                COALESCE(
                    (SELECT ap.brutto_vk
                     FROM artikel_preise ap
                     INNER JOIN kundengruppen kg ON kg.id = ap.kundengruppen_id AND kg.ist_standard = 1
                     WHERE ap.artikel_id = a.id
                       AND (ap.gueltig_ab IS NULL OR ap.gueltig_ab <= CURDATE())
                       AND (ap.gueltig_bis IS NULL OR ap.gueltig_bis >= CURDATE())
                     ORDER BY ap.gueltig_ab DESC LIMIT 1
                    ), 0
                )                   AS brutto_vk,
                COALESCE(
                    (SELECT SUM(lb.bestand)
                     FROM lagerbestand lb
                     WHERE lb.artikel_id = a.id AND lb.lager_id = :lager_id
                    ), 0
                )                   AS bestand_physisch,
                (SELECT ac.code FROM artikel_codes ac
                 WHERE ac.artikel_id = a.id AND ac.typ = 'GTIN13' LIMIT 1
                )                   AS ean
            FROM artikel a
            LEFT JOIN steuerklassen sk ON sk.id = a.steuerklasse_id
            WHERE a.aktiv = 1" . self::verpackungFilter() . "
              AND (
                  a.name LIKE :q
                  OR a.artikelnummer LIKE :q2
                  OR EXISTS (
                      SELECT 1 FROM artikel_codes ac
                      WHERE ac.artikel_id = a.id AND ac.code LIKE :q3
                  )
              )
            ORDER BY a.name
            LIMIT :lmt
        ");
        $stmt->bindValue(':q',        $q,       \PDO::PARAM_STR);
        $stmt->bindValue(':q2',       $q,       \PDO::PARAM_STR);
        $stmt->bindValue(':q3',       $q,       \PDO::PARAM_STR);
        $stmt->bindValue(':lager_id', $lagerId, \PDO::PARAM_INT);
        $stmt->bindValue(':lmt',      $limit,   \PDO::PARAM_INT);
        $stmt->execute();
        return array_map(fn($a) => $this->mitEffektivPreis($a), $stmt->fetchAll());
    }
}
