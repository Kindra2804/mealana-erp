<?php

require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/OffeneWerte.php';
require_once __DIR__ . '/../dokumente/DokumentRepository.php';

/**
 * AuftragRepository – CRUD für Verkaufsaufträge, Positionen, Statuslog und Rechnungen.
 *
 * Auftragsnummer: "A-2026-00001" via dokument_nummern (typ='auftrag') — transaktionssicher.
 * Rechnungsnummer: "R-2026-00001" via dokument_nummern (typ='rechnung').
 *
 * Zahlungsstatus und Lieferstatus sind unabhängige Felder (JTL-Ansatz).
 * Alle Statusänderungen werden in auftrag_statuslog protokolliert.
 */
class AuftragRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Gibt alle Aufträge zurück, optional gefiltert.
     * Enthält: Kundenname (oder "Laufkunde"), Bruttobetrag, Positionsanzahl.
     *
     * @param string $zahlungsstatus "" für alle
     * @param string $lieferstatus   "" für alle
     * @param string $kanal          "" für alle
     * @param string $suche          Suche in auftrag_nr, Kundenname
     */
    public function findAll(
        string $zahlungsstatus = '',
        string $lieferstatus = '',
        string $kanal = '',
        string $suche = '',
        bool   $mitAbgeschlossenen = false,
        ?string $von = null,
        ?string $bis = null,
        string $belegFilter = '',
        ?array $nurIds = null,
        string $alter = ''
    ): array {
        $where  = ['1=1'];
        $params = [];

        // Alter ab Bestelldatum -- gleiche Grenzen wie die Dashboard-Chips "14+ Tage" / "30+ Tage"
        if ($alter === '14bis29') {
            $where[] = 'DATEDIFF(CURDATE(), a.erstellt_am) BETWEEN 14 AND 29';
        } elseif ($alter === 'ab30') {
            $where[] = 'DATEDIFF(CURDATE(), a.erstellt_am) >= 30';
        }

        // Vorab ermittelte Auftrags-IDs (z.B. Dropshipping-Filter "Strecke bereit")
        if ($nurIds !== null) {
            $where[] = empty($nurIds) ? '0=1' : 'a.id IN (' . implode(',', array_map('intval', $nurIds)) . ')';
        }

        // Kacheln "Offene Werte" (OffeneWerte) -> gleiche Bedingungen wie die Kennzahl
        $belegBedingungen = [
            'bestand'          => OffeneWerte::BEDINGUNG_BESTAND,
            'nicht_verrechnet' => OffeneWerte::BEDINGUNG_NICHT_VERRECHNET,
            'rechnung_offen'   => OffeneWerte::BEDINGUNG_RECHNUNG_OFFEN,
        ];
        if (isset($belegBedingungen[$belegFilter])) {
            $where[] = '(' . $belegBedingungen[$belegFilter] . ')';
            $mitAbgeschlossenen = true;
        }

        if ($von !== null && $bis !== null) {
            $where[]       = 'a.erstellt_am BETWEEN :von AND :bis';
            $params['von'] = $von . ' 00:00:00';
            $params['bis'] = $bis . ' 23:59:59';
        }

        // Erledigte (lieferung=abgeschlossen UND zahlung=bezahlt/erstattet) standardmäßig ausblenden
        if (!$mitAbgeschlossenen && $lieferstatus === '' && $zahlungsstatus === '') {
            // ebenso stornierte (nichts bezahlt bzw. alles erstattet) -- blieben sonst für immer „offen“ (Shop-Test 2026-11-13)
            // … außer es kommt nach einem bestätigten Widerruf noch eine Retoure (sonst „unsichtbar“ bis zum Packplatz)
            $where[] = "(NOT (a.lieferstatus = 'abgeschlossen' AND a.zahlungsstatus IN ('bezahlt', 'erstattet'))
                         OR (" . OffeneWerte::BEDINGUNG_RETOURE_ERWARTET . "))";
            $where[] = "NOT (a.lieferstatus = 'storniert' AND a.zahlungsstatus IN ('storniert', 'erstattet'))";
        }

        if ($zahlungsstatus === 'offen') {
            // Sammelfilter "Offen" = dieselben Bedingungen wie die Dashboard-Kachel
            // "Offene Kundenrechnungen" (dashboard.php $forderungenAnzahl), damit die Zahlen gleich sind
            $where[] = "a.zahlungsstatus IN ('ausstehend', 'teilbezahlt') AND a.lieferstatus != 'storniert'
                        AND a.bruttobetrag - (SELECT COALESCE(SUM(az.betrag),0) FROM auftrag_zahlungen az WHERE az.auftrag_id = a.id) > 0.01";
            // JTL-Archiv wird nie gemahnt und fehlt auch im Dashboard -- nur bei ausdrücklichem Kanal "Archiv" zeigen
            if ($kanal !== 'jtl_archiv') $where[] = "a.kanal != 'jtl_archiv'";
        } elseif ($zahlungsstatus === 'ueberbezahlt') {
            // Kassenbons mit Gutschrift (negativer Betrag, keine Zahlungszeilen) sind nicht überbezahlt
            $where[] = "a.zahlungsstatus = 'bezahlt' AND a.bruttobetrag >= 0 AND (SELECT COALESCE(SUM(az.betrag),0) FROM auftrag_zahlungen az WHERE az.auftrag_id = a.id) > a.bruttobetrag";
        } elseif ($zahlungsstatus !== '') {
            $where[]                = 'a.zahlungsstatus = :zahlungsstatus';
            $params['zahlungsstatus'] = $zahlungsstatus;
        }
        if ($lieferstatus !== '') {
            $where[]               = 'a.lieferstatus = :lieferstatus';
            $params['lieferstatus'] = $lieferstatus;
        }
        if ($kanal !== '') {
            // "shop:<id>" filtert auf einen konkreten WooCommerce-Kanal
            // (Mealana/Bio-Wolle/Sockenwolle), sonst normaler kanal-Filter.
            if (str_starts_with($kanal, 'shop:')) {
                $where[]           = 'a.shop_id = :shop_id';
                $params['shop_id'] = (int)substr($kanal, 5);
            } else {
                $where[]        = 'a.kanal = :kanal';
                $params['kanal'] = $kanal;
            }
        }
        if ($suche !== '') {
            $where[]        = '(a.auftrag_nr LIKE :suche OR a.kunden_snapshot LIKE :suche OR a.notiz_intern LIKE :suche)';
            $params['suche'] = '%' . $suche . '%';
        }

        $stmt = $this->db->prepare("
            SELECT
                a.id,
                a.auftrag_nr,
                a.kanal,
                a.zahlungsstatus,
                a.lieferstatus,
                a.lieferart,
                a.zahlungsart,
                a.bruttobetrag,
                a.versandkosten,
                a.tracking_nr,
                a.mahnung_stufe,
                a.bezahlt_am,
                a.erstellt_am,
                a.kunden_id,
                a.kunden_snapshot,
                a.widerruf_status,
                (" . OffeneWerte::BEDINGUNG_RETOURE_ERWARTET . ") AS retoure_erwartet,
                a.shop_id,
                s.name AS shop_name,
                a.partner_id,
                pa.name AS partner_name,
                k.kundennummer,
                COUNT(p.id) AS positionen_anzahl,
                (SELECT COALESCE(SUM(az.betrag),0) FROM auftrag_zahlungen az WHERE az.auftrag_id = a.id) AS summe_zahlungen
            FROM auftraege a
            LEFT JOIN kunden k ON k.id = a.kunden_id
            LEFT JOIN shops s ON s.id = a.shop_id
            LEFT JOIN partner pa ON pa.id = a.partner_id
            LEFT JOIN auftrag_positionen p ON p.auftrag_id = a.id
            WHERE " . implode(' AND ', $where) . "
            GROUP BY a.id, a.auftrag_nr, a.kanal, a.zahlungsstatus, a.lieferstatus, a.lieferart,
                     a.zahlungsart, a.bruttobetrag, a.versandkosten, a.tracking_nr,
                     a.mahnung_stufe, a.bezahlt_am, a.erstellt_am, a.kunden_id,
                     a.kunden_snapshot, a.shop_id, a.widerruf_status, s.name, a.partner_id, pa.name, k.kundennummer
            ORDER BY a.erstellt_am DESC
        ");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['kunden_name'] = $this->kundenNameAusSnapshot($row);
        }
        return $rows;
    }

    /**
     * Belege je Auftrag für die Belege-Spalte der Auftragsliste (Belege-Umbau 2026-10-07):
     * [auftrag_id => ['ab'|'ls'|'rg'|'gs'|'az'|'bon' => [[nr, datum, url-Teil], ...],
     *                 'nicht_verrechnet' => bool]]. Gesammelt für viele Aufträge auf einmal.
     * 'datei' = Dateiname für dokument_download.php, 'bon_id' für Kassenbons.
     */
    public function findBelegeFuerAuftraege(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $erg = [];
        foreach ($ids as $id) {
            $erg[$id] = ['ab' => [], 'ls' => [], 'rg' => [], 'gs' => [], 'az' => [], 'bon' => [], 'nicht_verrechnet' => false];
        }
        $typMap = ['auftragsbestaetigung' => 'ab', 'lieferschein' => 'ls', 'rechnung' => 'rg', 'gutschrift' => 'gs', 'abholzettel' => 'az'];

        foreach (array_chunk($ids, 1000) as $chunk) {
            $ph = implode(',', $chunk);

            $docs = $this->db->query("
                SELECT auftrag_id, typ, beleg_nr, dateiname, DATE_FORMAT(erstellt_am, '%d.%m.%Y') AS datum
                FROM auftrag_dokumente
                WHERE auftrag_id IN ($ph) AND typ IN ('auftragsbestaetigung','lieferschein','rechnung','gutschrift','abholzettel')
                ORDER BY id
            ")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($docs as $d) {
                $erg[(int)$d['auftrag_id']][$typMap[$d['typ']]][] = [
                    'nr' => $d['beleg_nr'] ?: pathinfo($d['dateiname'], PATHINFO_FILENAME),
                    'datum' => $d['datum'],
                    'datei' => $d['dateiname'],
                ];
            }

            // Kassenbons: Spiegel-Auftrag (auftrag_id), Web-Auftrag (web_auftrag_id / Sammelabholung)
            // und Zahlbelege (Bon-Zeile 'zahlung' mit web_auftrag_id)
            $bons = $this->db->query("
                SELECT x.aid, b.id, b.bon_nr, DATE_FORMAT(b.erstellt_am, '%d.%m.%Y') AS datum
                FROM (
                    SELECT auftrag_id AS aid, id AS bon_id FROM kassen_bons WHERE auftrag_id IN ($ph)
                    UNION SELECT web_auftrag_id, id FROM kassen_bons WHERE web_auftrag_id IN ($ph)
                    UNION SELECT auftrag_id, bon_id FROM kassen_bon_auftraege WHERE auftrag_id IN ($ph)
                    UNION SELECT web_auftrag_id, bon_id FROM kassen_bon_positionen WHERE block = 'zahlung' AND web_auftrag_id IN ($ph)
                ) x
                JOIN kassen_bons b ON b.id = x.bon_id AND b.typ = 'verkauf'
                ORDER BY b.id
            ")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($bons as $b) {
                $erg[(int)$b['aid']]['bon'][] = ['nr' => $b['bon_nr'], 'datum' => $b['datum'], 'bon_id' => (int)$b['id']];
            }

            // Ausgeliefert, aber noch auf keinem Beleg (gleiche Regel wie AuftragAbschluss::kriterien)
            $offen = $this->db->query("
                SELECT DISTINCT p.auftrag_id
                FROM auftrag_positionen p
                JOIN auftraege a ON a.id = p.auftrag_id
                WHERE p.auftrag_id IN ($ph) AND p.menge > 0
                  AND a.kanal NOT IN ('kasse', 'jtl_archiv') AND a.lieferstatus <> 'storniert'
                  AND IF(a.lieferart = 'abholung', CAST(p.menge_abgeholt AS SIGNED) - CAST(p.menge_retourniert AS SIGNED),
                         p.menge_geliefert) > p.menge_verrechnet
            ")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($offen as $aid) $erg[(int)$aid]['nicht_verrechnet'] = true;
        }
        return $erg;
    }

    /** Idempotenz-Schlüssel für den Shop-Bestellungs-Sync: existiert dieser Auftrag schon? */
    public function findByShopUndKanalAuftragId(int $shopId, int $kanalAuftragId): array|false
    {
        $stmt = $this->db->prepare("
            SELECT * FROM auftraege WHERE shop_id = :shop_id AND kanal_auftrag_id = :kanal_auftrag_id
        ");
        $stmt->execute(['shop_id' => $shopId, 'kanal_auftrag_id' => $kanalAuftragId]);
        return $stmt->fetch();
    }

    public function findById(int $id): array|false
    {
        $stmt = $this->db->prepare("
            SELECT
                a.*,
                k.kundennummer,
                s.name AS shop_name
            FROM auftraege a
            LEFT JOIN kunden k ON k.id = a.kunden_id
            LEFT JOIN shops s ON s.id = a.shop_id
            WHERE a.id = :id
        ");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return false;
        $row['kunden_name']  = $this->kundenNameAusSnapshot($row);
        $row['kunden_email'] = $this->kundenEmailAusSnapshot($row);
        return $row;
    }

    /**
     * Liest den Anzeigenamen aus kunden_snapshot (JSON) oder fällt auf kundennummer zurück.
     */
    private function kundenNameAusSnapshot(array $row): string
    {
        if (!empty($row['kunden_snapshot'])) {
            $snap = json_decode($row['kunden_snapshot'], true);
            if (!empty($snap['name'])) return $snap['name'];
        }
        if (!empty($row['kundennummer'])) return 'Kd. ' . $row['kundennummer'];
        return 'Laufkunde';
    }

    private function kundenEmailAusSnapshot(array $row): string
    {
        if (!empty($row['kunden_snapshot'])) {
            $snap = json_decode($row['kunden_snapshot'], true);
            return $snap['email'] ?? '';
        }
        return '';
    }

    /**
     * Gibt alle Positionen eines Auftrags zurück, mit Artikelname und Hauptbild.
     * bild_pfad = relativer Pfad unter public/ (uploads/artikel/<id>/<datei>) — bis
     * 2026-10-28 nur der Dateiname, das Bild in der Auftragsansicht war dadurch kaputt.
     * Kind-Artikel ohne eigenes Bild bekommen das Hauptbild des Vaters.
     */
    public function findPositionen(int $auftragId): array
    {
        $stmt = $this->db->prepare("
            SELECT
                p.*,
                COALESCE(vater.name, art.name) AS artikel_name_aktuell,
                (SELECT CONCAT('uploads/artikel/', b.artikel_id, '/', b.dateiname)
                   FROM artikel_bilder b
                  WHERE b.artikel_id IN (art.id, art.vaterartikel_id)
                  ORDER BY b.artikel_id = art.id DESC, b.position, b.id
                  LIMIT 1)                     AS bild_pfad
            FROM auftrag_positionen p
            JOIN artikel art ON art.id = p.artikel_id
            LEFT JOIN artikel vater ON vater.id = art.vaterartikel_id
            WHERE p.auftrag_id = :auftrag_id
            ORDER BY p.sort_order, p.id
        ");
        $stmt->execute(['auftrag_id' => $auftragId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Gibt alle Einträge des Statuslogs für einen Auftrag zurück.
     */
    public function findStatuslog(int $auftragId): array
    {
        $stmt = $this->db->prepare("
            SELECT
                l.*,
                b.formularname AS erstellt_von_name
            FROM auftrag_statuslog l
            JOIN benutzer b ON b.id = l.erstellt_von
            WHERE l.auftrag_id = :auftrag_id
            ORDER BY l.erstellt_am DESC
        ");
        $stmt->execute(['auftrag_id' => $auftragId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Sucht aktive Artikel für den Positions-Typeahead (alle Artikel, keine Vater-Filter).
     */
    public function findArtikelFuerSuche(string $suche): array
    {
        $words = preg_split('/\s+/', trim($suche), -1, PREG_SPLIT_NO_EMPTY);
        if (empty($words)) return [];

        $whereParts = [];
        $params = [];
        foreach ($words as $i => $word) {
            $k = 'w' . $i;
            $whereParts[] = "(a.name LIKE :$k OR vater.name LIKE :$k OR a.artikelnummer LIKE :$k
                             OR vater.artikelnummer LIKE :$k
                             OR EXISTS (SELECT 1 FROM artikel_codes ac WHERE ac.artikel_id = a.id AND ac.code LIKE :$k))";
            $params[$k] = '%' . $word . '%';
        }
        // Partnerware (artikel.partner_id) wird nur an der Kasse verkauft, nie per Auftrag --
        // außer Partner mit "verkauft online" (Migration 237): Partner-Auftrag in dessen Namen
        $whereParts[] = '(a.partner_id IS NULL OR a.partner_id IN (SELECT id FROM partner WHERE online_verkauf = 1))';
        $where = implode(' AND ', $whereParts);

        $stmt = $this->db->prepare("
            SELECT
                a.id,
                COALESCE(vater.name, a.name)                  AS name,
                CASE WHEN a.vaterartikel_id IS NOT NULL THEN a.name END AS variante_name,
                COALESCE(vater.artikelnummer, a.artikelnummer) AS artikelnummer,
                (SELECT ap.brutto_vk FROM artikel_preise ap
                    JOIN kundengruppen kg ON kg.id = ap.kundengruppen_id AND kg.ist_standard = 1
                    WHERE ap.artikel_id = a.id
                    LIMIT 1)                                   AS vk_brutto,
                (SELECT sk.satz FROM steuerklassen sk WHERE sk.id = a.steuerklasse_id) AS steuer_prozent,
                (SELECT MIN(c.code) FROM artikel_codes c WHERE c.artikel_id = a.id AND c.typ = 'GTIN13') AS ean,
                (SELECT CONCAT('uploads/artikel/', b.artikel_id, '/', b.dateiname) FROM artikel_bilder b
                  WHERE b.artikel_id IN (a.id, a.vaterartikel_id)
                  ORDER BY b.artikel_id = a.id DESC, b.position, b.id LIMIT 1) AS bild_pfad
            FROM artikel a
            LEFT JOIN artikel vater ON vater.id = a.vaterartikel_id
            WHERE a.aktiv = 1
              AND (a.ist_vater = 0 OR a.ist_vater IS NULL)
              AND ($where)
            ORDER BY COALESCE(vater.name, a.name), a.name
            LIMIT 75
        ");
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Legt einen neuen Auftrag an und gibt die neue ID zurück.
     * Auftragsnummer wird transaktionssicher via dokument_nummern generiert.
     */
    public function insert(array $data): int
    {
        // Eigene Transaktion nur, wenn der Aufrufer keine offen hat (z.B. HaendlerService
        // legt Auftrag + Lagerbuchungen gemeinsam in einer Transaktion an)
        $eigeneTransaktion = !$this->db->inTransaction();
        if ($eigeneTransaktion) $this->db->beginTransaction();

        $jahr = (int)date('Y');

        $dokRepo = new DokumentRepository();
        $kuerzel = $dokRepo->kuerzelFuerShop($data['shop_id'] ?? null);

        $auftragNr = $dokRepo->naechsteNummer('auftrag', $jahr, $kuerzel);

        $stmt = $this->db->prepare("
            INSERT INTO auftraege (
                auftrag_nr, kunden_id, kunden_snapshot,
                lieferadresse_snapshot, rechnungsadresse_snapshot,
                kanal, kanal_auftrag_id, shop_id, partner_id,
                zahlungsstatus, lieferstatus,
                zahlungsart, zahlungsbedingung_id, lieferart,
                gutschein_id, gutschein_betrag,
                versandkosten, rabatt_gesamt, versandklasse_id,
                nettobetrag, steuerbetrag, bruttobetrag,
                notiz_intern, notiz_versand, kontakt_notiz, erstellt_von
            ) VALUES (
                :auftrag_nr, :kunden_id, :kunden_snapshot,
                :lieferadresse_snapshot, :rechnungsadresse_snapshot,
                :kanal, :kanal_auftrag_id, :shop_id, :partner_id,
                :zahlungsstatus, :lieferstatus,
                :zahlungsart, :zahlungsbedingung_id, :lieferart,
                :gutschein_id, :gutschein_betrag,
                :versandkosten, :rabatt_gesamt, :versandklasse_id,
                :nettobetrag, :steuerbetrag, :bruttobetrag,
                :notiz_intern, :notiz_versand, :kontakt_notiz, :erstellt_von
            )
        ");
        // partner_id (Migration 237) nur bei Partner-Aufträgen -- alle anderen Aufrufer kennen das Feld nicht
        $stmt->execute(array_merge(['partner_id' => null], $data, ['auftrag_nr' => $auftragNr]));
        $id = (int)$this->db->lastInsertId();

        if ($eigeneTransaktion) $this->db->commit();
        return $id;
    }

    /**
     * Legt einen Archiv-Auftrag (JTL-Import) an. Anders als insert() wird
     * auftrag_nr NICHT über dokument_nummern generiert, sondern 1:1 aus der
     * JTL-Auftragsnummer übernommen (Dedup-Schlüssel, siehe JtlArchivImportService).
     * erstellt_am/zahlungsstatus/lieferstatus kommen ebenfalls direkt aus den
     * historischen JTL-Daten statt der sonst hart gesetzten Defaults 'neu'/'ausstehend'.
     */
    public function insertArchiv(array $data): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO auftraege (
                auftrag_nr, kunden_id, kunden_snapshot,
                lieferadresse_snapshot, rechnungsadresse_snapshot,
                kanal, zahlungsstatus, lieferstatus, zahlungsart,
                nettobetrag, steuerbetrag, bruttobetrag,
                bezahlt_am, notiz_intern, erstellt_am, erstellt_von
            ) VALUES (
                :auftrag_nr, :kunden_id, :kunden_snapshot,
                :lieferadresse_snapshot, :rechnungsadresse_snapshot,
                :kanal, :zahlungsstatus, :lieferstatus, :zahlungsart,
                :nettobetrag, :steuerbetrag, :bruttobetrag,
                :bezahlt_am, :notiz_intern, :erstellt_am, :erstellt_von
            )
        ");
        $stmt->execute($data);
        return (int)$this->db->lastInsertId();
    }

    /**
     * Fügt eine Position zu einem Auftrag hinzu.
     */
    public function insertPosition(array $data): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO auftrag_positionen (
                auftrag_id, artikel_id, charge, bezeichnung, ean,
                menge, menge_geliefert, einzelpreis_netto, steuer_prozent, rabatt_prozent,
                gesamtpreis_netto, konfig_freitext, sort_order
            ) VALUES (
                :auftrag_id, :artikel_id, :charge, :bezeichnung, :ean,
                :menge, :menge_geliefert, :einzelpreis_netto, :steuer_prozent, :rabatt_prozent,
                :gesamtpreis_netto, :konfig_freitext, :sort_order
            )
        ");
        $stmt->execute($data);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Legt Lagerreservierungen für alle Positionen eines neuen Auftrags an.
     * Positionen mit artikel.keine_lagerbestandsfuehrung=1 (z.B. auf Bestellung gefertigte
     * Konfigurator-Artikel) werden übersprungen — die haben nie eigenen Lagerbestand.
     */
    public function legeReservierungenAn(int $auftragId, array $positionen, string $kanal): void
    {
        $artikelIds = array_values(array_unique(array_filter(array_map(fn($p) => (int)($p['artikel_id'] ?? 0), $positionen))));
        $keineLagerfuehrungSet = [];
        if (!empty($artikelIds)) {
            $placeholders = implode(',', array_fill(0, count($artikelIds), '?'));
            $stmt0 = $this->db->prepare("SELECT id FROM artikel WHERE id IN ($placeholders) AND (keine_lagerbestandsfuehrung = 1 OR ist_gutschein = 1)");
            $stmt0->execute($artikelIds);
            $keineLagerfuehrungSet = array_flip($stmt0->fetchAll(\PDO::FETCH_COLUMN));
        }

        $stmt = $this->db->prepare("
            INSERT INTO reservierungen
                (artikel_id, lager_id, menge, kanal, referenz_tabelle, referenz_id, status)
            VALUES
                (:artikel_id, 1, :menge, :kanal, 'auftraege', :referenz_id, 'offen')
        ");
        foreach ($positionen as $pos) {
            if (empty($pos['artikel_id'])) continue;
            if (isset($keineLagerfuehrungSet[(int)$pos['artikel_id']])) continue;
            $stmt->execute([
                ':artikel_id'  => (int)$pos['artikel_id'],
                ':menge'       => (int)$pos['menge'],
                ':kanal'       => $kanal,
                ':referenz_id' => $auftragId,
            ]);
        }
    }

    /**
     * Schließt alle Reservierungen eines Auftrags (nach Versand oder Stornierung).
     */
    /**
     * Summe der Mahngebühren aus versendeten, nicht erlassenen Mahnungen — gehört zum
     * offenen Betrag des Auftrags (bezahlt erst, wenn Rechnung + Gebühren gedeckt sind).
     */
    public function getOffeneMahngebuehren(int $auftragId): float
    {
        $stmt = $this->db->prepare("
            SELECT COALESCE(SUM(gebuehr), 0) FROM mahnungen
            WHERE auftrag_id = ? AND status = 'versendet' AND gebuehr_erlassen_am IS NULL
        ");
        $stmt->execute([$auftragId]);
        return (float)$stmt->fetchColumn();
    }

    public function schliesseReservierungen(int $auftragId): void
    {
        $this->db->prepare("
            UPDATE reservierungen SET status = 'erledigt'
            WHERE referenz_tabelle = 'auftraege' AND referenz_id = :id AND status = 'offen'
        ")->execute([':id' => $auftragId]);
    }

    /**
     * Aktualisiert Zahlungs- und/oder Lieferstatus sowie optionale Felder.
     */
    public function updateStatus(int $id, array $felder): void
    {
        $sets   = [];
        $params = ['id' => $id];

        $erlaubt = [
            'zahlungsstatus',
            'lieferstatus',
            'bezahlt_am',
            'tracking_nr',
            'versanddienstleister',
            'mahnung_stufe',
            'mahnung_gesendet_am',
            'notiz_intern',
            'notiz_versand',
            'kontakt_notiz',
        ];
        foreach ($erlaubt as $f) {
            if (array_key_exists($f, $felder)) {
                $sets[]    = "$f = :$f";
                $params[$f] = $felder[$f];
            }
        }
        if (empty($sets)) return;

        $this->db->prepare("UPDATE auftraege SET " . implode(', ', $sets) . " WHERE id = :id")
            ->execute($params);
    }

    /**
     * Schreibt einen Eintrag ins Statuslog.
     */
    public function logStatus(int $auftragId, array $changes, ?string $notiz, int $benutzerId): void
    {
        $stmt = $this->db->prepare("
            INSERT INTO auftrag_statuslog (auftrag_id, felder_geaendert, notiz, erstellt_von)
            VALUES (:auftrag_id, :felder_geaendert, :notiz, :erstellt_von)
        ");
        $stmt->execute([
            'auftrag_id'       => $auftragId,
            'felder_geaendert' => json_encode($changes, JSON_UNESCAPED_UNICODE),
            'notiz'            => $notiz,
            'erstellt_von'     => $benutzerId,
        ]);
    }

    /**
     * Gibt alle Aufträge zurück die für Mahnung/Stornierung fällig sind (Vorkasse).
     * 14+ Tage ohne Zahlung → mahnung_stufe=0 → Erinnerung fällig.
     * 30+ Tage → stornierungsliste.
     */
    public function findVorkasseUeberfaellig(): array
    {
        $stmt = $this->db->prepare("
            SELECT
                a.*,
                COALESCE(k.name, 'Laufkunde') AS kunden_name,
                k.email AS kunden_email,
                DATEDIFF(NOW(), a.erstellt_am) AS tage_offen
            FROM auftraege a
            LEFT JOIN kunden k ON k.id = a.kunden_id
            WHERE a.zahlungsart = 'vorkasse'
              AND a.zahlungsstatus = 'ausstehend'
              AND a.lieferstatus NOT IN ('storniert','abgeschlossen')
              AND DATEDIFF(NOW(), a.erstellt_am) >= 14
            ORDER BY tage_offen DESC
        ");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function updateHeader(int $id, array $felder): void
    {
        $sets   = [];
        $params = ['id' => $id];

        $erlaubt = [
            'kunden_id',
            'kunden_snapshot',
            'zahlungsart',
            'lieferart',
            'versandklasse_id',
            'versandkosten',
            'nettobetrag',
            'steuerbetrag',
            'bruttobetrag',
            'notiz_intern',
            'notiz_versand',
            'lieferadresse_snapshot',
            'rechnungsadresse_snapshot',
        ];
        foreach ($erlaubt as $f) {
            if (array_key_exists($f, $felder)) {
                $sets[]    = "$f = :$f";
                $params[$f] = $felder[$f];
            }
        }
        if (empty($sets)) return;

        $this->db->prepare("UPDATE auftraege SET " . implode(', ', $sets) . " WHERE id = :id")
            ->execute($params);
    }

    public function deletePositionen($id): void
    {
        $stmt = $this->db->prepare("DELETE FROM auftrag_positionen WHERE auftrag_id = :id");
        $stmt->execute(['id' => $id]);
    }

    public function setMengeGeliefert(int $positionId, float $menge): void
    {
        $this->db->prepare("UPDATE auftrag_positionen SET menge_geliefert = ? WHERE id = ?")
            ->execute([$menge, $positionId]);
    }

    public function findZahlungen(int $auftragId): array
    {
        $stmt = $this->db->prepare("
            SELECT az.*, b.formularname AS erfasst_von_name
            FROM auftrag_zahlungen az
            LEFT JOIN benutzer b ON az.erfasst_von = b.id
            WHERE az.auftrag_id = :id
            ORDER BY az.buchungsdatum, az.erfasst_am
        ");
        $stmt->execute(['id' => $auftragId]);
        return $stmt->fetchAll();
    }

    public function insertZahlung(int $auftragId, float $betrag, string $buchungsdatum, ?string $notiz, int $benutzerId, ?string $zahlungsweg = null, ?int $kassenBonId = null): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO auftrag_zahlungen (auftrag_id, betrag, buchungsdatum, zahlungsweg, kassen_bon_id, notiz, erfasst_von)
            VALUES (:auftrag_id, :betrag, :buchungsdatum, :zahlungsweg, :kassen_bon_id, :notiz, :erfasst_von)
        ");
        $stmt->execute([
            'auftrag_id'    => $auftragId,
            'betrag'        => $betrag,
            'buchungsdatum' => $buchungsdatum,
            'zahlungsweg'   => $zahlungsweg,
            'kassen_bon_id' => $kassenBonId,
            'notiz'         => $notiz,
            'erfasst_von'   => $benutzerId,
        ]);
        return (int)$this->db->lastInsertId();
    }

    /**
     * Zahlungseingänge (Kontencheck, 2026-11-21): alle Aufträge, bei denen noch Geld per Bank,
     * PayPal oder Nachnahme erwartet wird. Offen wie in AuftragService::setzeZahlungsstatus():
     * Auftragsbetrag + offene Mahngebühren − Zahlungen. Kasse/Archiv/Bar/Karte/Gutschein nicht.
     */
    public function findOffeneZahlungseingaenge(): array
    {
        $rows = $this->db->query("
            SELECT a.id, a.auftrag_nr, a.kanal, a.shop_id, s.name AS shop_name, s.nr_kuerzel,
                   a.zahlungsart, a.zahlungsstatus, a.lieferstatus, a.lieferart, a.bruttobetrag,
                   a.erstellt_am, a.kunden_snapshot, k.kundennummer,
                   (SELECT COALESCE(SUM(z.betrag), 0) FROM auftrag_zahlungen z WHERE z.auftrag_id = a.id) AS bezahlt,
                   (SELECT COALESCE(SUM(m.gebuehr), 0) FROM mahnungen m
                     WHERE m.auftrag_id = a.id AND m.status = 'versendet' AND m.gebuehr_erlassen_am IS NULL) AS gebuehren,
                   (SELECT MIN(r.faellig_am) FROM rechnungen r WHERE r.auftrag_id = a.id AND r.storniert = 0) AS rechnung_faellig,
                   (SELECT MIN(DATE(r.erstellt_am)) FROM rechnungen r WHERE r.auftrag_id = a.id AND r.storniert = 0) AS rechnung_datum,
                   (SELECT GROUP_CONCAT(r.rechnung_nr ORDER BY r.id SEPARATOR ', ') FROM rechnungen r
                     WHERE r.auftrag_id = a.id AND r.storniert = 0) AS rechnung_nr,
                   (SELECT m.typ FROM mahnungen m WHERE m.auftrag_id = a.id AND m.status = 'versendet'
                     ORDER BY m.id DESC LIMIT 1) AS letzte_mahnung
            FROM auftraege a
            LEFT JOIN shops s  ON s.id = a.shop_id
            LEFT JOIN kunden k ON k.id = a.kunden_id
            WHERE a.zahlungsstatus IN ('ausstehend', 'teilbezahlt')
              AND a.lieferstatus <> 'storniert'
              AND a.kanal NOT IN ('kasse', 'jtl_archiv')
              AND a.zahlungsart IN ('vorkasse', 'rechnung', 'paypal', 'nachnahme', 'gemischt')
            ORDER BY a.erstellt_am
        ")->fetchAll(PDO::FETCH_ASSOC);

        $erg = [];
        foreach ($rows as $row) {
            $row['offen'] = round((float)$row['bruttobetrag'] + (float)$row['gebuehren'] - (float)$row['bezahlt'], 2);
            if ($row['offen'] <= 0.004) continue;
            $row['kunden_name'] = $this->kundenNameAusSnapshot($row);
            unset($row['kunden_snapshot']);
            $erg[] = $row;
        }
        return $erg;
    }

    /** Positive Zahlungen, die ein Benutzer heute erfasst hat (ohne Kasse) – für „Heute gebucht“. */
    public function findZahlungenHeuteVon(int $benutzerId): array
    {
        $stmt = $this->db->prepare("
            SELECT z.id, z.betrag, z.buchungsdatum, z.zahlungsweg, z.erfasst_am, a.id AS auftrag_id, a.auftrag_nr
            FROM auftrag_zahlungen z JOIN auftraege a ON a.id = z.auftrag_id
            WHERE z.erfasst_von = ? AND z.erfasst_am >= CURDATE() AND z.betrag > 0 AND z.kassen_bon_id IS NULL
            ORDER BY z.id
        ");
        $stmt->execute([$benutzerId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getSummeZahlungen(int $auftragId): float
    {
        $stmt = $this->db->prepare("SELECT COALESCE(SUM(betrag), 0) FROM auftrag_zahlungen WHERE auftrag_id = :id");
        $stmt->execute(['id' => $auftragId]);
        return (float)$stmt->fetchColumn();
    }
}
