<?php

require_once __DIR__ . '/../../core/Database.php';

/**
 * ArtikelRepository – zentrales Datenzugriffs-Repository für Artikel
 *
 * Deckt drei Artikel-Konstellationen ab:
 *   Standalone    → vaterartikel_id IS NULL, keine Achsen
 *   Vater-Artikel → ist_vater = 1, hat Achsen/Kinder
 *   Kind-Artikel  → vaterartikel_id gesetzt, erbt Stammdaten vom Vater
 *
 * Wichtige Designentscheidungen:
 *   - findAll() / countAll() verwenden dasselbe $filter-Array für identische Ergebnismengen
 *   - Qualitätslisten (keine_ean / doppelte_ean / keine_bilder / keine_gruppe) als Subquery-Filter in findAll()
 *   - propagiereZuKindern() ist ein einziger Bulk-UPDATE: Vater-Werte → alle Kinder auf einmal
 *   - getStandardKgId() cached die Standard-Kundengruppe per static (1× pro Request)
 *   - updatePreis() macht bewusst kein ON DUPLICATE KEY UPDATE weil das Datum-Feld gueltig_ab fehlt
 *
 * Vater-Kind-Vererbung (propagiert beim Vater-Update automatisch):
 *   hersteller, steuerklasse, artikeltyp, alle Texte, Maße, Gewicht, Grundpreis, charge_pflicht,
 *   ueberverkauf_erlaubt
 *   NICHT propagiert: artikelnummer, name, url_slug, aktiv, ist_auslaufartikel, zustand
 */
class ArtikelRepository
{
    /** Fertige Schilder (konfig_fertige_artikel) hängen eingeklappt unter ihrem Layout, nicht als eigene Zeile */
    private const SCHILD_EINKLAPPEN = 'NOT EXISTS (SELECT 1 FROM konfig_fertige_artikel kf_top WHERE kf_top.artikel_id = a.id)';

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** Standard-Kundengruppen-ID: cached per Request via static, Fallback auf 1. */
    private function getStandardKgId(): int
    {
        static $id = null;
        if ($id === null) {
            $id = (int) $this->db->query("SELECT id FROM kundengruppen WHERE ist_standard = 1 LIMIT 1")->fetchColumn();
        }
        return $id ?: 1;
    }

    /**
     * Vater-IDs (bzw. Standalone-Artikel-IDs), bei denen der Artikel selbst ODER eines seiner
     * Kinder eine EAN trägt, die in der DB mehrfach vorkommt -- für den Qualitätsfilter
     * "doppelte_ean" in findAll()/countAll(). Eigene, günstige Aggregation statt einer pro
     * Zeile korrelierten Subquery (siehe Fund 2026-08-26 in findAll()).
     */
    /** Listen-IDs (Väter/Einzelartikel) mit bewertetem Bestand ohne EK — pro Aufruf einmal berechnet (findAll + countAll). */
    private ?array $listenIdsOhneEk = null;

    private function holeListenIdsOhneEk(): array
    {
        if ($this->listenIdsOhneEk === null) {
            require_once __DIR__ . '/../statistik/LagerwertService.php';
            $this->listenIdsOhneEk = array_map('intval', (new LagerwertService())->listenIdsOhneEk());
        }
        return $this->listenIdsOhneEk;
    }

    /**
     * Väter/Einzelartikel, bei denen weder der Artikel selbst noch eines seiner Kinder eine EAN hat.
     * Einmal vorberechnet (nicht korreliert) -- als korrelierte NOT-EXISTS-Unterabfrage lief der
     * Filter „Keine EAN“ nach der Vater/Kind/Lagerbestand-Join-Kreuzung über 3 Minuten (2026-11-17).
     */
    private function holeListenIdsOhneEan(): array
    {
        $stmt = $this->db->query("
            SELECT a.id FROM artikel a
            WHERE a.vaterartikel_id IS NULL
              AND a.id NOT IN (
                  SELECT DISTINCT COALESCE(a2.vaterartikel_id, a2.id)
                  FROM artikel_codes ac JOIN artikel a2 ON a2.id = ac.artikel_id
                  WHERE ac.typ = 'GTIN13'
              )
        ");
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    private function holeVaterIdsMitDoppelterEan(): array
    {
        $stmt = $this->db->query("
            SELECT DISTINCT COALESCE(a2.vaterartikel_id, a2.id) AS vater_id
            FROM artikel_codes ac
            JOIN artikel a2 ON a2.id = ac.artikel_id
            WHERE ac.typ = 'GTIN13'
              AND ac.code IN (
                  SELECT code FROM artikel_codes WHERE typ = 'GTIN13' GROUP BY code HAVING COUNT(*) > 1
              )
        ");
        return array_map('intval', array_column($stmt->fetchAll(), 'vater_id'));
    }

    /**
     * Die tatsächlichen EAN-Werte, die mehrfach vergeben sind (nicht die Artikel-IDs) --
     * fürs Hervorheben einzelner EAN-Zellen in artikel/liste.php, damit Jacky beim
     * Aufklappen einer Vater/Kind-Familie nicht jede EAN von Hand mit allen anderen
     * vergleichen muss (Fund 2026-08-26, direkte Folge des doppelte_ean-Fixes).
     */
    public function findDoppelteEanCodes(): array
    {
        $stmt = $this->db->query("
            SELECT code FROM artikel_codes WHERE typ = 'GTIN13' GROUP BY code HAVING COUNT(*) > 1
        ");
        return array_column($stmt->fetchAll(), 'code');
    }

    /**
     * Gibt eine paginierte und gefilterte Artikel-Liste zurück.
     *
     * Zeigt nur Top-Level-Artikel (vaterartikel_id IS NULL, zustand_vater_id IS NULL).
     * Kind-Artikel werden separat über findKinderFuerListe() geladen.
     *
     * Besonderheit beim Bestand: SUM(lb.bestand) über alle Kinder via LEFT JOIN artikel kind.
     * Durch den GROUP BY a.id ist jede Vater-Zeile eindeutig und enthält die Summe aller Kinder.
     *
     * $filter-Keys:
     *   q, hersteller_id, artikeltyp_id, kategorie_ids, nurKategorielos,
     *   nurMitBestand, mitInaktiven, status_filter (auslauf|uv|fehlbest|inaktiv),
     *   qualitaet (keine_ean|doppelte_ean|keine_bilder|keine_gruppe|keine_hersteller|kein_ek), sort, dir
     */
    public function findAll(array $filter, int $limit = 25, int $offset = 0): array
    {
        // Fertige Schilder (konfig_fertige_artikel) hängen eingeklappt unter ihrem Layout (Jacky 2026-11-13)
        $conditions = ['a.vaterartikel_id IS NULL', 'a.zustand_vater_id IS NULL',
                       'schild' => self::SCHILD_EINKLAPPEN];
        $having = '';

        $sortMap = [
            'artikelnummer' => 'a.artikelnummer',
            'name'          => 'a.name',
            'bestand'       => 'gesamtbestand',
            'preis'         => 'brutto_vk',
        ];
        $sortSpalte = $sortMap[$filter['sort'] ?? ''] ?? 'a.artikelnummer';
        $sortDir    = ($filter['dir'] ?? '') === 'desc' ? 'DESC' : 'ASC';

        $params = [];

        // $params['limit'] = $limit;
        // $params['offset'] = $offset;

        if (!empty($filter['hersteller_id'])) {
            $conditions[] = "a.hersteller_id = :hersteller_id";
            $params['hersteller_id'] = $filter['hersteller_id'];
        }

        if (!empty($filter['artikeltyp_id'])) {
            $conditions[] = "a.artikeltyp_id = :artikeltyp_id";
            $params['artikeltyp_id'] = $filter['artikeltyp_id'];
        }

        if (!empty($filter['nurMitBestand'])) {
            $having = 'HAVING gesamtbestand > 0';
        }

        if (empty($filter['mitInaktiven'])) {
            $conditions[] = "a.aktiv = 1";
        }

        $sf = $filter['status_filter'] ?? '';
        // Systemartikel (Diverses Kasse, Fachmiete) nur mit Filter „Systemartikel“ oder bei einer Suche zeigen
        if ($sf !== 'system' && empty($filter['q'])) {
            $conditions[] = "a.ist_systemartikel = 0";
        }
        if ($sf === 'auslauf') {
            // Zeigt Väter die selbst Auslauf sind ODER mindestens ein Kind das ist
            $conditions[] = "(a.ist_auslaufartikel = 1 OR EXISTS (SELECT 1 FROM artikel k WHERE k.vaterartikel_id = a.id AND k.ist_auslaufartikel = 1))";
        } elseif ($sf === 'uv') {
            $conditions[] = "(a.ueberverkauf_erlaubt = 1 OR EXISTS (SELECT 1 FROM artikel k WHERE k.vaterartikel_id = a.id AND k.ueberverkauf_erlaubt = 1))";
        } elseif ($sf === 'fehlbest') {
            $having = 'HAVING reserviert > gesamtbestand';
        } elseif ($sf === 'inaktiv') {
            $conditions[] = "a.aktiv = 0";
        } elseif ($sf === 'system') {
            $conditions[] = "a.ist_systemartikel = 1";
        } elseif ($z = $this->zustandFilterBedingung($sf)) {
            $conditions[] = $z;
        }

        // Multi-Word-Suche: jedes Wort muss irgendwo matchen (Vater-Name/Nr, Kind-Name/Nr, EAN)
        if (!empty($filter['q'])) {
            $terms = array_values(array_filter(explode(' ', trim($filter['q']))));
            foreach ($terms as $i => $term) {
                $key = 'q_' . $i;
                $conditions[] = "(
                    a.name LIKE :{$key}
                    OR a.artikelnummer LIKE :{$key}
                    OR EXISTS (SELECT 1 FROM artikel_codes ac_s{$i} WHERE ac_s{$i}.artikel_id = a.id AND ac_s{$i}.code LIKE :{$key})
                    OR EXISTS (
                        SELECT 1 FROM artikel k_s{$i}
                        WHERE k_s{$i}.vaterartikel_id = a.id
                        AND (
                            k_s{$i}.name LIKE :{$key}
                            OR k_s{$i}.artikelnummer LIKE :{$key}
                            OR EXISTS (SELECT 1 FROM artikel_codes kc_s{$i} WHERE kc_s{$i}.artikel_id = k_s{$i}.id AND kc_s{$i}.code LIKE :{$key})
                        )
                    )
                    OR a.id IN (" . $this->holeOriginalIdsZuZustandsartikeln("z.artikelnummer LIKE " . $this->db->quote('%' . $term . '%')) . ")
                    OR EXISTS (SELECT 1 FROM konfig_fertige_artikel kf_s{$i} JOIN artikel fa_s{$i} ON fa_s{$i}.id = kf_s{$i}.artikel_id
                               WHERE kf_s{$i}.layout_artikel_id = a.id AND (fa_s{$i}.name LIKE :{$key} OR fa_s{$i}.artikelnummer LIKE :{$key}))
                )";
                $params[$key] = '%' . $term . '%';
            }
        }

        if (!empty($filter['kategorie_ids'])) {
            $katIds = array_map('intval', $filter['kategorie_ids']);
            $katPl  = implode(',', $katIds);
            $conditions[] = "a.id IN (SELECT artikel_id FROM artikel_kategorien WHERE kategorie_id IN ($katPl))";
            // Fertige Schilder nur einklappen, wenn ihr Layout auch in dieser Kategorie steht – sonst
            // (z.B. Kategorie "Fertige Schilder", Layouts liegen unter "Schilder") als eigene Zeile zeigen
            $conditions['schild'] =
                "NOT EXISTS (SELECT 1 FROM konfig_fertige_artikel kf_top WHERE kf_top.artikel_id = a.id
                             AND kf_top.layout_artikel_id IN (SELECT artikel_id FROM artikel_kategorien WHERE kategorie_id IN ($katPl)))";
        }

        if (!empty($filter['nurKategorielos'])) {
            $conditions[] = "NOT EXISTS (SELECT 1 FROM artikel_kategorien ak_kat WHERE ak_kat.artikel_id = a.id)";
        }

        $qf = $filter['qualitaet'] ?? '';
        if ($qf === 'keine_ean') {
            // Kein EAN-Code weder beim Artikel selbst noch bei einem seiner Kinder -- vorberechnete
            // ID-Liste statt pro Zeile korrelierter Unterabfrage (lief > 3 min, Fund 2026-11-17)
            $ids = $this->holeListenIdsOhneEan();
            $conditions[] = $ids ? ('a.id IN (' . implode(',', $ids) . ')') : '1=0';
        } elseif ($qf === 'doppelte_ean') {
            // Mindestens ein EAN-Code (Artikel oder Kind) ist in der DB mehrfach vorhanden.
            // War früher eine pro Zeile korrelierte EXISTS+COUNT-Subquery -- lief nach der
            // Vater/Kind/Lagerbestand-JOIN-Kreuzung (Zeilen VOR dem GROUP BY) einmal PRO ZEILE,
            // nicht pro Artikel. Fund 2026-08-26 (Jacky, echter 120s-Timeout in Produktion):
            // stattdessen die betroffenen Vater-IDs EINMALIG vorberechnen (kleine Aggregation
            // über artikel_codes) und hier nur noch als simples a.id IN (...) prüfen.
            $vaterIds = $this->holeVaterIdsMitDoppelterEan();
            $conditions[] = $vaterIds ? ('a.id IN (' . implode(',', $vaterIds) . ')') : '1=0';
        } elseif ($qf === 'keine_bilder') {
            $conditions[] = "NOT EXISTS (SELECT 1 FROM artikel_bilder ab_q WHERE ab_q.artikel_id = a.id)";
        } elseif ($qf === 'keine_gruppe') {
            $conditions[] = "a.artikel_gruppe_id IS NULL";
        } elseif ($qf === 'keine_hersteller') {
            $conditions[] = "a.hersteller_id IS NULL";
        } elseif ($qf === 'kein_ek') {
            // Bestand im bewerteten Lager, aber kein EK (gleiche Regel wie die Lagerwert-Seite)
            $ids = $this->holeListenIdsOhneEk();
            $conditions[] = $ids ? ('a.id IN (' . implode(',', $ids) . ')') : '1=0';
        }
        // Partnerware (artikel.partner_id) gehört nicht zum eigenen Sortiment -- nur mit Umschalter.
        // Ausnahme (Migration 237): Partner mit "verkauft online" (z.B. Indra-Design) -- deren Artikel
        // werden wie eigene gepflegt (Shop, Konfigurator) und stehen normal in der Liste.
        if (empty($filter['mit_partnerware'])) {
            $conditions[] = "(a.partner_id IS NULL OR a.partner_id IN (SELECT id FROM partner WHERE online_verkauf = 1))";
        }

        // Artikel an einem Lagerplatz (Stamm- oder Nachfüllplatz, bei Vätern über ihre Varianten)
        if (!empty($filter['lagerplatz_id'])) {
            $conditions[] = "(a.stammplatz_id = :lp_f1 OR a.nachfuellplatz_id = :lp_f2 OR EXISTS (
                SELECT 1 FROM artikel k_lp WHERE k_lp.vaterartikel_id = a.id AND (k_lp.stammplatz_id = :lp_f3 OR k_lp.nachfuellplatz_id = :lp_f4)))";
            foreach (['lp_f1', 'lp_f2', 'lp_f3', 'lp_f4'] as $k) $params[$k] = (int)$filter['lagerplatz_id'];
        }

        // Kanal-Filter: Vater/Standalone muss selbst im gewählten Shop aktiv sein. Ein Kind kann
        // dort nie effektiv aktiv sein, wenn der Vater es nicht ist (siehe ShopSyncRepository-Gating),
        // daher reicht die Prüfung auf die eigene Zuweisung des Vaters/Standalone-Artikels.
        if (!empty($filter['kanal_shop_id'])) {
            $conditions[] = "EXISTS (SELECT 1 FROM artikel_shops ash_f WHERE ash_f.artikel_id = a.id AND ash_f.shop_id = :kanal_shop_id AND ash_f.aktiv = 1)";
            $params['kanal_shop_id'] = (int)$filter['kanal_shop_id'];
        }

        $where = "WHERE " . implode(" AND ", $conditions);
        $stmt = $this->db->prepare("
            SELECT
                a.id,
                a.artikelnummer,
                a.name,
                at.code AS artikeltyp,
                at.name AS artikeltyp_name,
                a.aktiv,
                a.charge_pflicht,
                a.ist_auslaufartikel,
                a.ist_systemartikel,
                a.ueberverkauf_erlaubt,
                a.letzte_inventur_am,
                a.geaendert_am,
                h.name AS hersteller,
                ag.name AS artikelgruppe,
                s.satz AS steuersatz,
                e.kuerzel AS einheit_kuerzel,
                ap.brutto_vk,
                al_std.netto_ek AS standard_ek,
                -- + Bestand der fertigen Schilder eines Layouts (hängen in der Liste darunter); Unterabfrage über
                -- idx_kfa_layout statt Join-Erweiterung (Join-Kreuzung hatte schon einmal einen 120-s-Timeout)
                COALESCE(SUM(lb.bestand), 0) + (SELECT COALESCE(SUM(lbf.bestand), 0) FROM konfig_fertige_artikel kf_b JOIN lagerbestand lbf ON lbf.artikel_id = kf_b.artikel_id WHERE kf_b.layout_artikel_id = a.id) AS gesamtbestand,
                (SELECT COUNT(*) FROM artikel k WHERE k.vaterartikel_id = a.id) AS kind_anzahl,
                -- Eigentümer (Partner, z.B. Indra-Design) für das Badge in der Liste
                a.partner_id,
                (SELECT COALESCE(NULLIF(p_e.nr_kuerzel, ''), p_e.name) FROM partner p_e WHERE p_e.id = a.partner_id) AS partner_kurz,
                (SELECT p_e2.name FROM partner p_e2 WHERE p_e2.id = a.partner_id) AS partner_name,
                (SELECT lp_s.bezeichnung FROM lagerplaetze lp_s WHERE lp_s.id = a.stammplatz_id) AS stammplatz,
                (SELECT lp_n.bezeichnung FROM lagerplaetze lp_n WHERE lp_n.id = a.nachfuellplatz_id) AS nachfuellplatz,
                (SELECT COALESCE(SUM(r.menge), 0) FROM reservierungen r WHERE r.artikel_id = a.id AND r.status = 'offen') AS reserviert,
                (SELECT COUNT(*) FROM artikel_kategorien WHERE artikel_id = a.id) AS kat_anzahl,
                (SELECT code FROM artikel_codes WHERE artikel_id = a.id AND typ = 'GTIN13' LIMIT 1) AS ean,
                (SELECT GROUP_CONCAT(k2.name ORDER BY k2.name SEPARATOR ', ')
                 FROM artikel_kategorien ak2
                 JOIN kategorien k2 ON k2.id = ak2.kategorie_id
                 WHERE ak2.artikel_id = a.id) AS kategorien,
                (SELECT GROUP_CONCAT(mw2.wert ORDER BY m2.sort_order, mw2.sort_order SEPARATOR ', ')
                 FROM artikel_merkmale am2
                 JOIN merkmal_werte mw2 ON mw2.id = am2.merkmal_wert_id
                 JOIN merkmale m2 ON m2.id = am2.merkmal_id
                 WHERE am2.artikel_id = a.id) AS merkmale,
                (SELECT GROUP_CONCAT(CONCAT('S', s2.id) ORDER BY s2.id SEPARATOR ',')
                 FROM artikel_shops ash2
                 JOIN shops s2 ON s2.id = ash2.shop_id
                 WHERE ash2.artikel_id = a.id AND ash2.aktiv = 1) AS shop_kanaele,
                -- Kanäle, in denen DIESER Vater selbst nicht aktiv ist, obwohl
                -- mindestens ein Kind dort noch als aktiv gespeichert ist --
                -- für den Warnhinweis (Fund 06.08.2026: genau dieser Zustand
                -- blieb bisher komplett unsichtbar).
                (SELECT GROUP_CONCAT(DISTINCT CONCAT('S', ks.shop_id) ORDER BY ks.shop_id SEPARATOR ',')
                 FROM artikel k3
                 JOIN artikel_shops ks ON ks.artikel_id = k3.id AND ks.aktiv = 1
                 LEFT JOIN artikel_shops ashv3 ON ashv3.artikel_id = a.id AND ashv3.shop_id = ks.shop_id
                 WHERE k3.vaterartikel_id = a.id AND k3.aktiv = 1
                   AND COALESCE(ashv3.aktiv, 0) = 0) AS kinder_blockiert_kanaele
            FROM artikel a
            JOIN artikel_typen at ON a.artikeltyp_id = at.id
            LEFT JOIN hersteller h ON a.hersteller_id = h.id
            LEFT JOIN artikel_gruppen ag ON a.artikel_gruppe_id = ag.id
            LEFT JOIN steuerklassen s ON a.steuerklasse_id = s.id
            LEFT JOIN einheiten e ON a.einheit_id = e.id
            LEFT JOIN artikel_preise ap ON ap.id = (
                SELECT id FROM artikel_preise
                WHERE artikel_id = a.id
                  AND kundengruppen_id = (SELECT id FROM kundengruppen WHERE ist_standard = 1 LIMIT 1)
                  AND (gueltig_ab IS NULL OR CURDATE() >= gueltig_ab)
                  AND (gueltig_bis IS NULL OR CURDATE() <= gueltig_bis)
                ORDER BY (gueltig_ab IS NOT NULL) DESC, id DESC
                LIMIT 1
            )
            LEFT JOIN artikel_lieferanten al_std ON al_std.artikel_id = a.id AND al_std.standard_lieferant = 1
            LEFT JOIN artikel kind ON kind.vaterartikel_id = a.id
            LEFT JOIN lagerbestand lb ON lb.artikel_id = IFNULL(kind.id, a.id)
            $where
            GROUP BY a.id
            $having
            ORDER BY $sortSpalte $sortDir
            LIMIT $limit OFFSET $offset;
        ");

        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * Zählt die Gesamt-Treffer für dieselbe Filterung wie findAll().
     * Kapselt die Filterlogik in ein COUNT(*) über ein Subquery (wegen HAVING).
     */
    public function countAll(array $filter): int
    {
        // Fertige Schilder (konfig_fertige_artikel) hängen eingeklappt unter ihrem Layout (Jacky 2026-11-13)
        $conditions = ['a.vaterartikel_id IS NULL', 'a.zustand_vater_id IS NULL',
                       'schild' => self::SCHILD_EINKLAPPEN];
        $having = '';

        $params = [];

        if (!empty($filter['hersteller_id'])) {
            $conditions[] = "a.hersteller_id = :hersteller_id";
            $params['hersteller_id'] = $filter['hersteller_id'];
        }

        if (!empty($filter['artikeltyp_id'])) {
            $conditions[] = "a.artikeltyp_id = :artikeltyp_id";
            $params['artikeltyp_id'] = $filter['artikeltyp_id'];
        }

        if (!empty($filter['nurMitBestand'])) {
            $having = 'HAVING gesamtbestand > 0';
        }

        if (empty($filter['mitInaktiven'])) {
            $conditions[] = "a.aktiv = 1";
        }

        $sf = $filter['status_filter'] ?? '';
        // Systemartikel (Diverses Kasse, Fachmiete) nur mit Filter „Systemartikel“ oder bei einer Suche zeigen
        if ($sf !== 'system' && empty($filter['q'])) {
            $conditions[] = "a.ist_systemartikel = 0";
        }
        if ($sf === 'auslauf') {
            // Zeigt Väter die selbst Auslauf sind ODER mindestens ein Kind das ist
            $conditions[] = "(a.ist_auslaufartikel = 1 OR EXISTS (SELECT 1 FROM artikel k WHERE k.vaterartikel_id = a.id AND k.ist_auslaufartikel = 1))";
        } elseif ($sf === 'uv') {
            $conditions[] = "(a.ueberverkauf_erlaubt = 1 OR EXISTS (SELECT 1 FROM artikel k WHERE k.vaterartikel_id = a.id AND k.ueberverkauf_erlaubt = 1))";
        } elseif ($sf === 'fehlbest') {
            $having = 'HAVING reserviert > gesamtbestand';
        } elseif ($sf === 'inaktiv') {
            $conditions[] = "a.aktiv = 0";
        } elseif ($sf === 'system') {
            $conditions[] = "a.ist_systemartikel = 1";
        } elseif ($z = $this->zustandFilterBedingung($sf)) {
            $conditions[] = $z;
        }

        // Multi-Word-Suche: jedes Wort muss irgendwo matchen (Vater-Name/Nr, Kind-Name/Nr, EAN)
        if (!empty($filter['q'])) {
            $terms = array_values(array_filter(explode(' ', trim($filter['q']))));
            foreach ($terms as $i => $term) {
                $key = 'q_' . $i;
                $conditions[] = "(
                    a.name LIKE :{$key}
                    OR a.artikelnummer LIKE :{$key}
                    OR EXISTS (SELECT 1 FROM artikel_codes ac_s{$i} WHERE ac_s{$i}.artikel_id = a.id AND ac_s{$i}.code LIKE :{$key})
                    OR EXISTS (
                        SELECT 1 FROM artikel k_s{$i}
                        WHERE k_s{$i}.vaterartikel_id = a.id
                        AND (
                            k_s{$i}.name LIKE :{$key}
                            OR k_s{$i}.artikelnummer LIKE :{$key}
                            OR EXISTS (SELECT 1 FROM artikel_codes kc_s{$i} WHERE kc_s{$i}.artikel_id = k_s{$i}.id AND kc_s{$i}.code LIKE :{$key})
                        )
                    )
                    OR a.id IN (" . $this->holeOriginalIdsZuZustandsartikeln("z.artikelnummer LIKE " . $this->db->quote('%' . $term . '%')) . ")
                    OR EXISTS (SELECT 1 FROM konfig_fertige_artikel kf_s{$i} JOIN artikel fa_s{$i} ON fa_s{$i}.id = kf_s{$i}.artikel_id
                               WHERE kf_s{$i}.layout_artikel_id = a.id AND (fa_s{$i}.name LIKE :{$key} OR fa_s{$i}.artikelnummer LIKE :{$key}))
                )";
                $params[$key] = '%' . $term . '%';
            }
        }

        if (!empty($filter['kategorie_ids'])) {
            $katIds = array_map('intval', $filter['kategorie_ids']);
            $katPl  = implode(',', $katIds);
            $conditions[] = "a.id IN (SELECT artikel_id FROM artikel_kategorien WHERE kategorie_id IN ($katPl))";
            // Fertige Schilder nur einklappen, wenn ihr Layout auch in dieser Kategorie steht – sonst
            // (z.B. Kategorie "Fertige Schilder", Layouts liegen unter "Schilder") als eigene Zeile zeigen
            $conditions['schild'] =
                "NOT EXISTS (SELECT 1 FROM konfig_fertige_artikel kf_top WHERE kf_top.artikel_id = a.id
                             AND kf_top.layout_artikel_id IN (SELECT artikel_id FROM artikel_kategorien WHERE kategorie_id IN ($katPl)))";
        }

        if (!empty($filter['nurKategorielos'])) {
            $conditions[] = "NOT EXISTS (SELECT 1 FROM artikel_kategorien ak_kat WHERE ak_kat.artikel_id = a.id)";
        }

        $qf = $filter['qualitaet'] ?? '';
        if ($qf === 'keine_ean') {
            // Siehe findAll() -- vorberechnete ID-Liste (Fund 2026-11-17)
            $ids = $this->holeListenIdsOhneEan();
            $conditions[] = $ids ? ('a.id IN (' . implode(',', $ids) . ')') : '1=0';
        } elseif ($qf === 'doppelte_ean') {
            // Siehe findAll() -- einmalig vorberechnete Vater-ID-Liste statt pro Zeile
            // korrelierter EXISTS+COUNT-Subquery (Fund 2026-08-26, echter 120s-Timeout).
            $vaterIds = $this->holeVaterIdsMitDoppelterEan();
            $conditions[] = $vaterIds ? ('a.id IN (' . implode(',', $vaterIds) . ')') : '1=0';
        } elseif ($qf === 'keine_bilder') {
            $conditions[] = "NOT EXISTS (SELECT 1 FROM artikel_bilder ab_q WHERE ab_q.artikel_id = a.id)";
        } elseif ($qf === 'keine_gruppe') {
            $conditions[] = "a.artikel_gruppe_id IS NULL";
        } elseif ($qf === 'keine_hersteller') {
            $conditions[] = "a.hersteller_id IS NULL";
        } elseif ($qf === 'kein_ek') {
            // Bestand im bewerteten Lager, aber kein EK (gleiche Regel wie die Lagerwert-Seite)
            $ids = $this->holeListenIdsOhneEk();
            $conditions[] = $ids ? ('a.id IN (' . implode(',', $ids) . ')') : '1=0';
        }
        // Partnerware (artikel.partner_id) gehört nicht zum eigenen Sortiment -- nur mit Umschalter.
        // Ausnahme (Migration 237): Partner mit "verkauft online" (z.B. Indra-Design) -- deren Artikel
        // werden wie eigene gepflegt (Shop, Konfigurator) und stehen normal in der Liste.
        if (empty($filter['mit_partnerware'])) {
            $conditions[] = "(a.partner_id IS NULL OR a.partner_id IN (SELECT id FROM partner WHERE online_verkauf = 1))";
        }

        // Artikel an einem Lagerplatz (Stamm- oder Nachfüllplatz, bei Vätern über ihre Varianten)
        if (!empty($filter['lagerplatz_id'])) {
            $conditions[] = "(a.stammplatz_id = :lp_f1 OR a.nachfuellplatz_id = :lp_f2 OR EXISTS (
                SELECT 1 FROM artikel k_lp WHERE k_lp.vaterartikel_id = a.id AND (k_lp.stammplatz_id = :lp_f3 OR k_lp.nachfuellplatz_id = :lp_f4)))";
            foreach (['lp_f1', 'lp_f2', 'lp_f3', 'lp_f4'] as $k) $params[$k] = (int)$filter['lagerplatz_id'];
        }

        if (!empty($filter['kanal_shop_id'])) {
            $conditions[] = "EXISTS (SELECT 1 FROM artikel_shops ash_f WHERE ash_f.artikel_id = a.id AND ash_f.shop_id = :kanal_shop_id AND ash_f.aktiv = 1)";
            $params['kanal_shop_id'] = (int)$filter['kanal_shop_id'];
        }

        $where = "WHERE " . implode(" AND ", $conditions);
        $stmt = $this->db->prepare("
            SELECT COUNT(*) FROM (
                SELECT
                a.id,
                COALESCE(SUM(lb.bestand), 0) + (SELECT COALESCE(SUM(lbf.bestand), 0) FROM konfig_fertige_artikel kf_b JOIN lagerbestand lbf ON lbf.artikel_id = kf_b.artikel_id WHERE kf_b.layout_artikel_id = a.id) AS gesamtbestand,
                -- für HAVING beim Filter „Fehlbestand“ (fehlte hier -> Fehler, 2026-11-17)
                (SELECT COALESCE(SUM(r.menge), 0) FROM reservierungen r WHERE r.artikel_id = a.id AND r.status = 'offen') AS reserviert
                FROM artikel a
                JOIN artikel_typen at ON a.artikeltyp_id = at.id
                LEFT JOIN hersteller h ON a.hersteller_id = h.id
                LEFT JOIN steuerklassen s ON a.steuerklasse_id = s.id
                LEFT JOIN artikel kind ON kind.vaterartikel_id = a.id
                LEFT JOIN lagerbestand lb ON lb.artikel_id = IFNULL(kind.id, a.id)
                $where
                GROUP BY a.id
                $having
            ) AS sub
        ");

        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /** Gibt einen einzelnen Artikel mit allen Stammdaten inkl. Standard-VK zurück. */
    public function findById(int $id): array|false
    {
        $stmt = $this->db->prepare("
            SELECT
                a.id,
                a.artikelnummer,
                a.name,
                a.vaterartikel_id,
                a.stammplatz_id,
                a.nachfuellplatz_id,
                a.hat_eigenen_lagerstand,
                a.hersteller_id,
                a.steuerklasse_id,
                a.artikel_gruppe_id,
                a.artikeltyp_id,
                a.grundpreis_bezugsmenge,
                a.grundpreis_anzeigen,
                a.mindestabnahme_modus,
                a.mindestabnahme,
                a.abnahmeintervall,
                a.gewicht_versand,
                a.gewicht_artikel,
                a.laenge,
                a.breite,
                a.hoehe,
                a.herkunftsland,
                a.taric_code,
                a.kurzbeschreibung,
                a.beschreibung,
                a.technische_details,
                a.beschreibung_intern,
                a.meta_titel,
                a.meta_description,
                a.url_slug,
                a.einheit_id,
                a.inhalt_einheit,
                a.inhalt_menge,
                a.charge_pflicht,
                a.ist_auslaufartikel,
                a.ueberverkauf_erlaubt,
                a.ist_hervorgehoben,
                a.ist_konfigurierbar,
                a.keine_lagerbestandsfuehrung,
                a.aktiv,
                a.zustand,
                a.uvp,
                a.preise_vererben,
                a.letzte_inventur_am,
                a.download_dateiname,
                a.download_limit,
                at.code AS artikeltyp,
                at.name AS artikeltyp_name,
                at.ist_download AS artikeltyp_ist_download,
                at.ist_gutschein AS artikeltyp_ist_gutschein,
                at.ist_workshop AS artikeltyp_ist_workshop,
                h.name AS hersteller,
                s.satz AS steuersatz,
                e.name AS einheit_name,
                at.teilbar AS artikeltyp_teilbar,
                at.mindestabnahme_default,
                at.abnahmeintervall_default,
                ap.brutto_vk,
                ap.netto_vk
            FROM artikel a
            JOIN artikel_typen at ON a.artikeltyp_id = at.id
            LEFT JOIN hersteller h ON a.hersteller_id = h.id
            LEFT JOIN steuerklassen s ON a.steuerklasse_id = s.id
            LEFT JOIN einheiten e ON a.einheit_id = e.id
            LEFT JOIN artikel_preise ap ON ap.id = (
                SELECT id FROM artikel_preise
                WHERE artikel_id = a.id
                  AND kundengruppen_id = (SELECT id FROM kundengruppen WHERE ist_standard = 1 LIMIT 1)
                  AND (gueltig_ab IS NULL OR CURDATE() >= gueltig_ab)
                  AND (gueltig_bis IS NULL OR CURDATE() <= gueltig_bis)
                ORDER BY (gueltig_ab IS NOT NULL) DESC, id DESC
                LIMIT 1
            )
            WHERE a.id = :id
        ");

        $stmt->execute(['id' => $id]);
        return $stmt->fetch();
    }

    /** Alle Kind-Artikel eines Vaters (für den Detail-Tab "Varianten"). */
    public function findKinderByArtikelId(int $artikelId, bool $mitInaktiven = false): array
    {
        $where = $mitInaktiven
            ? "WHERE a.vaterartikel_id = :vaterartikel_id"
            : "WHERE a.vaterartikel_id = :vaterartikel_id AND a.aktiv = 1";

        $stmt = $this->db->prepare("
            SELECT
                a.id,
                a.artikelnummer,
                a.name,
                a.aktiv,
                a.ist_auslaufartikel,
                a.ueberverkauf_erlaubt,
                ap.brutto_vk,
                ac.code AS gtin,
                COALESCE(SUM(lb.bestand), 0) AS gesamtbestand
            FROM artikel a
            LEFT JOIN artikel_preise ap ON ap.id = (
                SELECT id FROM artikel_preise
                WHERE artikel_id = a.id
                  AND kundengruppen_id = (SELECT id FROM kundengruppen WHERE ist_standard = 1 LIMIT 1)
                  AND (gueltig_ab IS NULL OR CURDATE() >= gueltig_ab)
                  AND (gueltig_bis IS NULL OR CURDATE() <= gueltig_bis)
                ORDER BY (gueltig_ab IS NOT NULL) DESC, id DESC
                LIMIT 1
            )
            LEFT JOIN artikel_codes ac ON a.id = ac.artikel_id AND ac.typ = 'GTIN13'
            LEFT JOIN lagerbestand lb ON lb.artikel_id = a.id
            $where
            GROUP BY a.id
            ORDER BY a.name ASC
        ");

        $stmt->execute(['vaterartikel_id' => $artikelId]);
        return $stmt->fetchAll();
    }

    /** Artikel mit Kinder-Array — für Detail-Seite (Tab Varianten). */
    public function findByIdMitKindern(int $id): array|false
    {
        $artikel = $this->findById($id);
        if ($artikel === false) return false;
        $artikel['kinder'] = $this->findKinderByArtikelId($id);
        return $artikel;
    }

    /**
     * Batch-Laden aller Kinder für eine Liste von Vater-IDs.
     * Effizienter als N×findKinderByArtikelId() — ein einziger Query für alle Väter.
     * Gibt Kind-Artikel mit vaterartikel_id zurück, damit die View sie den Vätern zuordnen kann.
     */
    public function findKinderFuerListe(array $vaterIds, string $sortSpalte = 'a.artikelnummer', string $sortDir = 'ASC'): array
    {
        if (empty($vaterIds)) return [];
        // Erst die IDs (Kinder + fertige Schilder der Layouts) über die Indizes holen -- das frühere
        // "vaterartikel_id IN (…) OR kf.layout_artikel_id IN (…)" über zwei Tabellen ließ MariaDB alle
        // Artikel durchgehen (~0,9 s bei jedem Laden der Liste, 2026-11-17).
        $placeholders = implode(',', array_fill(0, count($vaterIds), '?'));
        $idSt = $this->db->prepare("
            SELECT id FROM artikel WHERE vaterartikel_id IN ($placeholders)
            UNION
            SELECT artikel_id FROM konfig_fertige_artikel WHERE layout_artikel_id IN ($placeholders)
        ");
        $idSt->execute(array_merge($vaterIds, $vaterIds));
        $kindIds = array_map('intval', $idSt->fetchAll(PDO::FETCH_COLUMN));
        if (!$kindIds) return [];
        $placeholders = implode(',', array_fill(0, count($kindIds), '?'));
        $stmt = $this->db->prepare("
            SELECT
                a.id,
                COALESCE(a.vaterartikel_id, kf.layout_artikel_id) AS vaterartikel_id,
                (kf.artikel_id IS NOT NULL) AS ist_fertiges_schild,
                -- Eigentümer (Partner, z.B. Indra-Design) für das Badge in der Liste
                a.partner_id,
                (SELECT COALESCE(NULLIF(p_e.nr_kuerzel, ''), p_e.name) FROM partner p_e WHERE p_e.id = a.partner_id) AS partner_kurz,
                (SELECT p_e2.name FROM partner p_e2 WHERE p_e2.id = a.partner_id) AS partner_name,
                a.artikelnummer,
                a.name,
                a.aktiv,
                a.ist_auslaufartikel,
                a.ueberverkauf_erlaubt,
                a.charge_pflicht,
                a.geaendert_am,
                a.letzte_inventur_am,
                at.name AS artikeltyp_name,
                s.satz AS steuersatz,
                e.kuerzel AS einheit_kuerzel,
                ap.brutto_vk,
                al_std.netto_ek AS standard_ek,
                h.name AS hersteller,
                ag.name AS artikelgruppe,
                COALESCE(SUM(lb.bestand), 0) AS gesamtbestand,
                (SELECT COALESCE(SUM(r.menge), 0) FROM reservierungen r WHERE r.artikel_id = a.id AND r.status = 'offen') AS reserviert,
                (SELECT lp_s.bezeichnung FROM lagerplaetze lp_s WHERE lp_s.id = a.stammplatz_id) AS stammplatz,
                (SELECT lp_n.bezeichnung FROM lagerplaetze lp_n WHERE lp_n.id = a.nachfuellplatz_id) AS nachfuellplatz,
                (SELECT code FROM artikel_codes WHERE artikel_id = a.id AND typ = 'GTIN13' LIMIT 1) AS ean,
                (SELECT GROUP_CONCAT(k2.name ORDER BY k2.name SEPARATOR ', ')
                 FROM artikel_kategorien ak2
                 JOIN kategorien k2 ON k2.id = ak2.kategorie_id
                 WHERE ak2.artikel_id = a.id) AS kategorien,
                (SELECT GROUP_CONCAT(mw2.wert ORDER BY m2.sort_order, mw2.sort_order SEPARATOR ', ')
                 FROM artikel_merkmale am2
                 JOIN merkmal_werte mw2 ON mw2.id = am2.merkmal_wert_id
                 JOIN merkmale m2 ON m2.id = am2.merkmal_id
                 WHERE am2.artikel_id = a.id) AS merkmale,
                (SELECT GROUP_CONCAT(CONCAT('S', s2.id) ORDER BY s2.id SEPARATOR ',')
                 FROM artikel_shops ash2
                 JOIN shops s2 ON s2.id = ash2.shop_id
                 LEFT JOIN artikel_shops ash2v ON ash2v.artikel_id = a.vaterartikel_id AND ash2v.shop_id = ash2.shop_id
                 WHERE ash2.artikel_id = a.id AND ash2.aktiv = 1 AND (a.vaterartikel_id IS NULL OR COALESCE(ash2v.aktiv, 0) = 1)) AS shop_kanaele,
                -- Kind ist selbst als aktiv gespeichert, aber im Shop unsichtbar,
                -- weil der Vater dort nicht aktiv ist -- ohne diese Spalte sah
                -- man in der Liste schlicht nichts (weder grün noch grau), obwohl
                -- der Wunsch in der DB noch aktiv steht.
                (SELECT GROUP_CONCAT(CONCAT('S', s2.id) ORDER BY s2.id SEPARATOR ',')
                 FROM artikel_shops ash2
                 JOIN shops s2 ON s2.id = ash2.shop_id
                 LEFT JOIN artikel_shops ash2v ON ash2v.artikel_id = a.vaterartikel_id AND ash2v.shop_id = ash2.shop_id
                 WHERE ash2.artikel_id = a.id AND ash2.aktiv = 1 AND a.vaterartikel_id IS NOT NULL AND COALESCE(ash2v.aktiv, 0) = 0) AS shop_kanaele_blockiert
            FROM artikel a
            LEFT JOIN artikel_preise ap ON ap.id = (
                SELECT id FROM artikel_preise
                WHERE artikel_id = a.id
                  AND kundengruppen_id = (SELECT id FROM kundengruppen WHERE ist_standard = 1 LIMIT 1)
                  AND (gueltig_ab IS NULL OR CURDATE() >= gueltig_ab)
                  AND (gueltig_bis IS NULL OR CURDATE() <= gueltig_bis)
                ORDER BY (gueltig_ab IS NOT NULL) DESC, id DESC
                LIMIT 1
            )
            LEFT JOIN artikel_lieferanten al_std ON al_std.artikel_id = a.id AND al_std.standard_lieferant = 1
            LEFT JOIN lagerbestand lb ON lb.artikel_id = a.id
            LEFT JOIN hersteller h ON a.hersteller_id = h.id
            LEFT JOIN artikel_typen at ON a.artikeltyp_id = at.id
            LEFT JOIN steuerklassen s ON a.steuerklasse_id = s.id
            LEFT JOIN einheiten e ON a.einheit_id = e.id
            LEFT JOIN artikel_gruppen ag ON a.artikel_gruppe_id = ag.id
            LEFT JOIN konfig_fertige_artikel kf ON kf.artikel_id = a.id
            WHERE a.id IN ($placeholders)
            GROUP BY a.id
            ORDER BY $sortSpalte $sortDir
        ");
        $stmt->execute($kindIds);
        return $stmt->fetchAll();
    }

    /** Artikel + Kinder + alle Preiszeilen (alle Kundengruppen) — für den Preis-Tab. */
    public function findByIdMitPreisen(int $id): array|false
    {
        $artikel = $this->findByIdMitKindern($id);
        if ($artikel === false) return false;

        $stmt = $this->db->prepare("
            SELECT
                k.name AS kundengruppe,
                k.ist_standard,
                p.brutto_vk,
                p.netto_vk,
                p.gueltig_ab,
                p.gueltig_bis
            FROM artikel_preise p
            LEFT JOIN kundengruppen k ON p.kundengruppen_id = k.id
            WHERE p.artikel_id = :artikel_id
            ORDER BY k.name ASC
        ");
        $stmt->execute(['artikel_id' => $id]);
        $artikel['preise'] = $stmt->fetchAll();

        return $artikel;
    }

    /**
     * ERP-Artikel zu einer JTL-Artikelnummer (artikel_externe_referenzen 'jtl_nr', gesetzt vom JTL-Import).
     * Seit dem neuen Nummernschema (2026-11-22) heißen MeaLana-Artikel im ERP anders als in JTL.
     */
    public function findIdByJtlNr(string $jtlNr): ?int
    {
        $st = $this->db->prepare("SELECT artikel_id FROM artikel_externe_referenzen WHERE datenquelle = 'jtl_nr' AND externe_id = ? AND artikel_id IS NOT NULL");
        $st->execute([trim($jtlNr)]);
        $id = $st->fetchColumn();
        return $id ? (int) $id : null;
    }

    /**
     * Index für JTL-Dateien (Lagerabgleich, Merkmale): Nummer => [id, artikelnummer, ist_vater, vaterartikel_id].
     * Zuerst die gemerkten JTL-Nummern, danach die ERP-Artikelnummern (Artikel ohne JTL-Referenz, z.B. vor
     * dem neuen Schema importiert) – eine JTL-Nummer zeigt so nie auf einen fremden Artikel mit gleicher ERP-Nummer.
     */
    public function indexFuerJtlNummern(): array
    {
        $index = [];
        foreach ($this->db->query("
            SELECT r.externe_id AS nr, a.id, a.artikelnummer, a.ist_vater, a.vaterartikel_id
            FROM artikel_externe_referenzen r JOIN artikel a ON a.id = r.artikel_id
            WHERE r.datenquelle = 'jtl_nr'") as $a) {
            $index[(string) $a['nr']] = $a;
        }
        foreach ($this->db->query("SELECT artikelnummer AS nr, id, artikelnummer, ist_vater, vaterartikel_id FROM artikel") as $a) {
            $index[(string) $a['nr']] ??= $a;
        }
        return $index;
    }

    /** JTL-Nummern zu ERP-Artikel-IDs (nur Artikel mit Referenz): id => JTL-Nummer. */
    public function jtlNummernJeId(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) return [];
        return $this->db->query("SELECT artikel_id, externe_id FROM artikel_externe_referenzen
                                 WHERE datenquelle = 'jtl_nr' AND artikel_id IN (" . implode(',', $ids) . ")")->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /** Eindeutigkeits-Check für Artikelnummer — excludeId ausschließen bei Updates. */
    public function findByArtikelnummer(string $artikelnummer, ?int $excludeId = null): array|false
    {
        $sql = "SELECT id FROM artikel WHERE artikelnummer = :artikelnummer";
        if ($excludeId) {
            $sql .= " AND id != :exclude_id";
        }
        $stmt = $this->db->prepare($sql);
        $params = ['artikelnummer' => $artikelnummer];
        if ($excludeId) {
            $params['exclude_id'] = $excludeId;
        }
        $stmt->execute($params);
        return $stmt->fetch();
    }

    /**
     * Legt einen neuen Artikel an.
     * Akzeptiert entweder artikeltyp_id (direkt) oder artikeltyp (Code-String → resolveArtikeltypId).
     * Alle optionalen Felder (Maße, Zustand etc.) werden mit Defaults gesetzt bevor execute() läuft.
     */
    public function insert(array $data): int
    {
        if (!isset($data['artikeltyp_id'])) {
            $data['artikeltyp_id'] = $this->resolveArtikeltypId($data['artikeltyp']);
        }

        unset($data['artikeltyp']);

        $stmt = $this->db->prepare("
            INSERT INTO artikel (
                vaterartikel_id,
                hat_eigenen_lagerstand,
                artikelnummer,
                hersteller_id,
                steuerklasse_id,
                artikel_gruppe_id,
                artikeltyp_id,
                name,
                kurzbeschreibung,
                beschreibung,
                technische_details,
                beschreibung_intern,
                meta_titel,
                meta_description,
                url_slug,
                einheit_id,
                inhalt_menge,
                inhalt_einheit,
                gewicht_artikel,
                gewicht_versand,
                laenge,
                breite,
                hoehe,
                herkunftsland,
                taric_code,
                grundpreis_bezugsmenge,
                grundpreis_anzeigen,
                mindestabnahme_modus,
                mindestabnahme,
                abnahmeintervall,
                charge_pflicht,
                ist_auslaufartikel,
                ueberverkauf_erlaubt,
                aktiv,
                zustand,
                zustand_vater_id
            ) VALUES (
                :vaterartikel_id,
                :hat_eigenen_lagerstand,
                :artikelnummer,
                :hersteller_id,
                :steuerklasse_id,
                :artikel_gruppe_id,
                :artikeltyp_id,
                :name,
                :kurzbeschreibung,
                :beschreibung,
                :technische_details,
                :beschreibung_intern,
                :meta_titel,
                :meta_description,
                :url_slug,
                :einheit_id,
                :inhalt_menge,
                :inhalt_einheit,
                :gewicht_artikel,
                :gewicht_versand,
                :laenge,
                :breite,
                :hoehe,
                :herkunftsland,
                :taric_code,
                :grundpreis_bezugsmenge,
                :grundpreis_anzeigen,
                :mindestabnahme_modus,
                :mindestabnahme,
                :abnahmeintervall,
                :charge_pflicht,
                :ist_auslaufartikel,
                :ueberverkauf_erlaubt,
                :aktiv,
                :zustand,
                :zustand_vater_id
            )
        ");

        $data['vaterartikel_id']        = $data['vaterartikel_id']        ?? null;
        $data['mindestabnahme_modus']   = $data['mindestabnahme_modus']   ?? 'erbt_typ';
        $data['mindestabnahme']         = $data['mindestabnahme']         ?? null;
        $data['abnahmeintervall']       = $data['abnahmeintervall']       ?? null;
        $data['hat_eigenen_lagerstand'] = $data['hat_eigenen_lagerstand'] ?? 1;
        $data['ist_auslaufartikel']     = $data['ist_auslaufartikel']     ?? 0;
        $data['technische_details']     = $data['technische_details']     ?? null;
        $data['beschreibung_intern']    = $data['beschreibung_intern']    ?? null;
        $data['meta_titel']             = $data['meta_titel']             ?? null;
        $data['meta_description']       = $data['meta_description']       ?? null;
        $data['url_slug']               = $data['url_slug']               ?? null;
        $data['gewicht_versand']        = $data['gewicht_versand']        ?? null;
        $data['laenge']                 = $data['laenge']                 ?? null;
        $data['breite']                 = $data['breite']                 ?? null;
        $data['hoehe']                  = $data['hoehe']                  ?? null;
        $data['taric_code']             = $data['taric_code']             ?? null;
        $data['ueberverkauf_erlaubt']   = $data['ueberverkauf_erlaubt']   ?? 0;
        $data['zustand']                = $data['zustand']                ?? 'neu';
        $data['zustand_vater_id']       = $data['zustand_vater_id']       ?? null;
        $data['artikel_gruppe_id']      = $data['artikel_gruppe_id']      ?? null;

        // PDO named-parameter execute braucht genau die 33 Placeholder-Keys — extra Keys entfernen
        $erlaubteKeys = [
            'vaterartikel_id',
            'hat_eigenen_lagerstand',
            'artikelnummer',
            'hersteller_id',
            'steuerklasse_id',
            'artikel_gruppe_id',
            'artikeltyp_id',
            'name',
            'kurzbeschreibung',
            'beschreibung',
            'technische_details',
            'beschreibung_intern',
            'meta_titel',
            'meta_description',
            'url_slug',
            'einheit_id',
            'inhalt_menge',
            'inhalt_einheit',
            'gewicht_artikel',
            'gewicht_versand',
            'laenge',
            'breite',
            'hoehe',
            'herkunftsland',
            'taric_code',
            'grundpreis_bezugsmenge',
            'grundpreis_anzeigen',
            'mindestabnahme_modus',
            'mindestabnahme',
            'abnahmeintervall',
            'charge_pflicht',
            'ist_auslaufartikel',
            'ueberverkauf_erlaubt',
            'aktiv',
            'zustand',
            'zustand_vater_id',
        ];
        $stmt->execute(array_intersect_key($data, array_flip($erlaubteKeys)));
        return (int) $this->db->lastInsertId();
    }

    /** Setzt die UVP (unverbindliche Preisempfehlung des Herstellers) eines Artikels (eigener Aufruf, gleiches Muster wie uvp_speichern.php). */
    public function updateUvp(int $id, float $uvp): void
    {
        $stmt = $this->db->prepare("UPDATE artikel SET uvp = :uvp WHERE id = :id");
        $stmt->execute(['uvp' => $uvp, 'id' => $id]);
    }

    /** Setzt/löscht die hochgeladene Download-Datei eines Download-Artikels. */
    public function updateDownloadDatei(int $id, ?string $dateiname): void
    {
        $stmt = $this->db->prepare("UPDATE artikel SET download_dateiname = :dateiname WHERE id = :id");
        $stmt->execute(['dateiname' => $dateiname, 'id' => $id]);
    }

    /** Setzt das individuelle Download-Limit eines Artikels (NULL = folgt der globalen Vorbelegung). */
    public function updateDownloadLimit(int $id, ?int $limit): void
    {
        $stmt = $this->db->prepare("UPDATE artikel SET download_limit = :limit WHERE id = :id");
        $stmt->execute(['limit' => $limit, 'id' => $id]);
    }

    /** Aktualisiert alle editierbaren Stammdatenfelder eines bestehenden Artikels. */
    public function update(array $data): bool
    {
        $data['artikeltyp_id'] = $this->resolveArtikeltypId($data['artikeltyp']);
        unset($data['artikeltyp']);

        $stmt = $this->db->prepare("
            UPDATE artikel SET
                artikelnummer       = :artikelnummer,
                hersteller_id       = :hersteller_id,
                steuerklasse_id     = :steuerklasse_id,
                artikel_gruppe_id   = :artikel_gruppe_id,
                artikeltyp_id       = :artikeltyp_id,
                name                = :name,
                kurzbeschreibung    = :kurzbeschreibung,
                beschreibung        = :beschreibung,
                technische_details  = :technische_details,
                beschreibung_intern = :beschreibung_intern,
                meta_titel          = :meta_titel,
                meta_description    = :meta_description,
                url_slug            = :url_slug,
                einheit_id          = :einheit_id,
                inhalt_menge        = :inhalt_menge,
                inhalt_einheit      = :inhalt_einheit,
                gewicht_artikel     = :gewicht_artikel,
                gewicht_versand     = :gewicht_versand,
                laenge              = :laenge,
                breite              = :breite,
                hoehe               = :hoehe,
                herkunftsland       = :herkunftsland,
                taric_code          = :taric_code,
                grundpreis_bezugsmenge = :grundpreis_bezugsmenge,
                grundpreis_anzeigen    = :grundpreis_anzeigen,
                mindestabnahme_modus   = :mindestabnahme_modus,
                mindestabnahme         = :mindestabnahme,
                abnahmeintervall       = :abnahmeintervall,
                charge_pflicht         = :charge_pflicht,
                ist_auslaufartikel     = :ist_auslaufartikel,
                ueberverkauf_erlaubt    = :ueberverkauf_erlaubt,
                ist_hervorgehoben      = :ist_hervorgehoben,
                aktiv                  = :aktiv,
                zustand                = :zustand,
                zustand_vater_id       = :zustand_vater_id,
                lieferzeit_text        = :lieferzeit_text,
                lieferzeit_modus       = COALESCE(:lieferzeit_modus, lieferzeit_modus)
            WHERE id = :id
        ");

        $data['laenge']           = $data['laenge']           ?? null;
        $data['breite']           = $data['breite']           ?? null;
        $data['hoehe']            = $data['hoehe']            ?? null;
        $data['zustand']          = $data['zustand']          ?? 'neu';
        $data['zustand_vater_id'] = $data['zustand_vater_id'] ?? null;
        $data['lieferzeit_text']    = $data['lieferzeit_text']    ?? null;
        // Lieferzeit-Modus (Migr. 282): fehlt er im Formular (z. B. bearbeiten.php, Kind), bleibt der alte
        $data['lieferzeit_modus']   = in_array($data['lieferzeit_modus'] ?? null, ['berechnet', 'standard', 'manuell'], true) ? $data['lieferzeit_modus'] : null;
        $data['artikel_gruppe_id']  = $data['artikel_gruppe_id']  ?? null;
        $data['mindestabnahme_modus'] = $data['mindestabnahme_modus'] ?? 'erbt_typ';
        $data['mindestabnahme']       = $data['mindestabnahme']       ?? null;
        $data['abnahmeintervall']     = $data['abnahmeintervall']     ?? null;

        // Nur die Keys übergeben die im SQL definiert sind (PHP 8.x PDO wirft HY093 bei Extra-Keys)
        $erlaubt = [
            'id',
            'artikelnummer',
            'hersteller_id',
            'steuerklasse_id',
            'artikel_gruppe_id',
            'artikeltyp_id',
            'name',
            'kurzbeschreibung',
            'beschreibung',
            'technische_details',
            'beschreibung_intern',
            'meta_titel',
            'meta_description',
            'url_slug',
            'einheit_id',
            'inhalt_menge',
            'inhalt_einheit',
            'gewicht_artikel',
            'gewicht_versand',
            'laenge',
            'breite',
            'hoehe',
            'herkunftsland',
            'taric_code',
            'grundpreis_bezugsmenge',
            'grundpreis_anzeigen',
            'mindestabnahme_modus',
            'mindestabnahme',
            'abnahmeintervall',
            'charge_pflicht',
            'ist_auslaufartikel',
            'ueberverkauf_erlaubt',
            'ist_hervorgehoben',
            'aktiv',
            'zustand',
            'zustand_vater_id',
            'lieferzeit_text',
            'lieferzeit_modus',
        ];
        $stmt->execute(array_intersect_key($data, array_flip($erlaubt)));
        return true;
    }

    /** Update nur der Kind-spezifischen Felder (Artikelnummer, aktiv, Auslauf, Überverkauf). */
    public function updateKind(array $data): bool
    {
        $stmt = $this->db->prepare("
            UPDATE artikel SET
                artikelnummer      = :artikelnummer,
                aktiv              = :aktiv,
                ueberverkauf_erlaubt    = :ueberverkauf_erlaubt,
                ist_auslaufartikel = :ist_auslaufartikel
            WHERE id = :id
        ");
        $stmt->execute($data);
        return $stmt->rowCount() > 0;
    }

    public function deactivate(int $id): bool
    {
        $stmt = $this->db->prepare("UPDATE artikel SET aktiv = 0 WHERE id = :id");
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Deaktiviert alle aktiven Kinder und setzt deaktiviert_mit_vater = 1.
     * Dieses Flag verhindert, dass beim Reaktivieren des Vaters fremde (manuell deaktivierte)
     * Kinder wieder aktiviert werden — reactivateKinder() prüft auf dieses Flag.
     */
    public function deactivateKinder(int $vaterId): void
    {
        $stmt = $this->db->prepare("
            UPDATE artikel SET aktiv = 0, deaktiviert_mit_vater = 1
            WHERE vaterartikel_id = :vater AND aktiv = 1
        ");
        $stmt->execute(['vater' => $vaterId]);
    }

    /**
     * Wo wurde der Artikel schon benutzt? Liefert lesbare Gründe (leer = nie benutzt,
     * darf endgültig gelöscht werden). Belege/Bewegungen müssen bleiben, deshalb dann nur Deaktivieren.
     */
    public function findLoeschSperren(int $id): array
    {
        $pruefungen = [
            'Lagerbewegungen'          => "SELECT COUNT(*) FROM lager_bewegungen WHERE artikel_id = :id",
            'Lagerbestand'             => "SELECT COUNT(*) FROM lagerbestand WHERE artikel_id = :id AND bestand <> 0",
            'Aufträge'                 => "SELECT COUNT(*) FROM auftrag_positionen WHERE artikel_id = :id",
            'Rechnungen'               => "SELECT COUNT(*) FROM rechnung_positionen WHERE artikel_id = :id",
            'Gutschriften'             => "SELECT COUNT(*) FROM gutschrift_positionen WHERE artikel_id = :id",
            'Kassenbons'               => "SELECT COUNT(*) FROM kassen_bon_positionen WHERE artikel_id = :id",
            'Lieferanten-Bestellungen' => "SELECT COUNT(*) FROM bestellung_positionen WHERE artikel_id = :id",
            'Inventuren'               => "SELECT COUNT(*) FROM inventur_positionen WHERE artikel_id = :id",
            'Messe-Umbuchungen'        => "SELECT COUNT(*) FROM kassen_messe_umbuchungen WHERE artikel_id = :id",
            'Rücklagerungen'           => "SELECT COUNT(*) FROM packplatz_ruecklagerungen WHERE artikel_id = :id OR erledigt_artikel_id = :id2",
            'Partner-Belege'           => "SELECT COUNT(*) FROM partner_beleg_positionen WHERE artikel_id = :id",
            'Händler-Belege'           => "SELECT COUNT(*) FROM haendler_beleg_positionen WHERE artikel_id = :id",
            'Reservierungen'           => "SELECT COUNT(*) FROM reservierungen WHERE artikel_id = :id",
            'Spenden'                  => "SELECT COUNT(*) FROM spenden_log WHERE artikel_id = :id",
            'Lagerwert-Stichtage'      => "SELECT COUNT(*) FROM lagerwert_snapshot_positionen WHERE artikel_id = :id",
            'Varianten (erst die Kinder löschen)' => "SELECT COUNT(*) FROM artikel WHERE vaterartikel_id = :id",
            'Fertige Schilder zu diesem Layout'   => "SELECT COUNT(*) FROM konfig_fertige_artikel WHERE layout_artikel_id = :id",
            'Workshop-Anmeldungen'     => "SELECT COUNT(*) FROM workshop_teilnehmer tn JOIN workshop_termine t ON t.id = tn.termin_id WHERE t.artikel_id = :id",
        ];
        $gruende = [];
        foreach ($pruefungen as $label => $sql) {
            $st = $this->db->prepare($sql);
            $params = ['id' => $id];
            if (str_contains($sql, ':id2')) $params['id2'] = $id;
            $st->execute($params);
            $anzahl = (int) $st->fetchColumn();
            if ($anzahl > 0) $gruende[] = "$label ($anzahl)";
        }
        return $gruende;
    }

    /** Shop-Zuordnungen mit Woo-ID, inkl. Woo-ID des Vaters im selben Shop (für Variationen). */
    public function findShopReferenzenZumLoeschen(int $id): array
    {
        $st = $this->db->prepare("
            SELECT ash.shop_id, ash.external_id, vs.external_id AS vater_external_id,
                   s.name AS shop_name, s.wc_url, s.wc_key, s.wc_secret, s.wp_username, s.wp_app_password
            FROM artikel_shops ash
            JOIN artikel a ON a.id = ash.artikel_id
            JOIN shops s ON s.id = ash.shop_id
            LEFT JOIN artikel_shops vs ON vs.artikel_id = a.vaterartikel_id AND vs.shop_id = ash.shop_id
            WHERE ash.artikel_id = :id AND ash.external_id IS NOT NULL AND ash.external_id <> ''
        ");
        $st->execute(['id' => $id]);
        return $st->fetchAll();
    }

    /**
     * Entfernt einen nie benutzten Artikel komplett (Fehleingabe). Vorher findLoeschSperren() prüfen!
     * Tabellen mit ON DELETE CASCADE (Bilder, Shops, Preisschild-Drucke …) räumt MariaDB selbst ab.
     */
    public function loescheEndgueltig(int $id): void
    {
        $abhaengige = [
            'DELETE FROM varianten_kombination_werte WHERE kombination_id = :id',
            'DELETE FROM aktionen_artikel_preise WHERE artikel_id = :id',
            'DELETE FROM preis_aktionen_positionen WHERE artikel_id = :id',
            'DELETE FROM artikel_staffelpreise WHERE artikel_id = :id',
            'DELETE FROM artikel_preise WHERE artikel_id = :id',
            'DELETE FROM artikel_codes WHERE artikel_id = :id',
            'DELETE FROM artikel_externe_referenzen WHERE artikel_id = :id',
            'DELETE FROM artikel_kategorien WHERE artikel_id = :id',
            'DELETE FROM artikel_lieferanten WHERE artikel_id = :id',
            'DELETE FROM artikel_merkmale WHERE artikel_id = :id',
            'DELETE FROM jtl_abgleich_bestand WHERE artikel_id = :id',
            'DELETE FROM lagerbestand WHERE artikel_id = :id',
            // Achsen/Werte des Artikels selbst (nur bei Vätern ohne Kinder; Bedingungen zeigen auf eigene Werte)
            'DELETE FROM artikel_achsen WHERE artikel_id = :id',
            'UPDATE varianten_achse_werte SET bedingungs_wert_id = NULL WHERE artikel_id = :id',
            'DELETE FROM varianten_achse_werte WHERE artikel_id = :id',
            'DELETE FROM artikel WHERE id = :id',
        ];
        $this->db->beginTransaction();
        try {
            foreach ($abhaengige as $sql) {
                $this->db->prepare($sql)->execute(['id' => $id]);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function activate(int $id): bool
    {
        $stmt = $this->db->prepare("UPDATE artikel SET aktiv = 1 WHERE id = :id");
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() > 0;
    }

    public function reactivateKinder(int $vaterId): void
    {
        $stmt = $this->db->prepare("
            UPDATE artikel SET aktiv = 1, deaktiviert_mit_vater = 0
            WHERE vaterartikel_id = :vater AND deaktiviert_mit_vater = 1
        ");
        $stmt->execute(['vater' => $vaterId]);
    }

    public function setAuslauf(int $id): void
    {
        $stmt = $this->db->prepare("UPDATE artikel SET ist_auslaufartikel = 1 WHERE id = :id");
        $stmt->execute(['id' => $id]);
    }

    public function removeAuslauf(int $id): void
    {
        $stmt = $this->db->prepare("UPDATE artikel SET ist_auslaufartikel = 0 WHERE id = :id");
        $stmt->execute(['id' => $id]);
    }

    /**
     * Überverkauf für einen Artikel samt seinen Kindern ein-/ausschalten (Massenaktion).
     * Kinder mit, weil ein Vater die Einstellung sonst beim nächsten Speichern ohnehin vererbt.
     * Ändert nur Zeilen mit anderem Wert → aktualisiert_am springt nur dort, der Shop-Abgleich holt sie.
     * @return int Anzahl geänderter Artikel
     */
    public function setUeberverkauf(int $id, bool $erlaubt): int
    {
        $stmt = $this->db->prepare("
            UPDATE artikel SET ueberverkauf_erlaubt = :wert
            WHERE (id = :id OR vaterartikel_id = :vid) AND ueberverkauf_erlaubt <> :wert2
        ");
        $stmt->execute(['wert' => (int)$erlaubt, 'id' => $id, 'vid' => $id, 'wert2' => (int)$erlaubt]);
        return $stmt->rowCount();
    }

    /** Nur die IDs der Kinder dieser Väter (Massenaktion „alle Treffer auswählen“) – ohne die schweren Listen-Spalten. */
    public function findKindIds(array $vaterIds, bool $mitInaktiven): array
    {
        if (!$vaterIds) return [];
        $ids = [];
        foreach (array_chunk(array_map('intval', $vaterIds), 1000) as $teil) {
            $ph = implode(',', array_fill(0, count($teil), '?'));
            $st = $this->db->prepare("SELECT id FROM artikel WHERE vaterartikel_id IN ($ph)" . ($mitInaktiven ? '' : ' AND aktiv = 1'));
            $st->execute($teil);
            $ids = array_merge($ids, array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));
        }
        return $ids;
    }

    public function setAuslaufKinder(int $vaterId): void
    {
        $stmt = $this->db->prepare("
            UPDATE artikel SET ist_auslaufartikel = 1, auslauf_mit_vater = 1
            WHERE vaterartikel_id = :vater AND ist_auslaufartikel = 0
        ");
        $stmt->execute(['vater' => $vaterId]);
    }

    public function removeAuslaufKinder(int $vaterId): void
    {
        $stmt = $this->db->prepare("
            UPDATE artikel SET ist_auslaufartikel = 0, auslauf_mit_vater = 0
            WHERE vaterartikel_id = :vater AND auslauf_mit_vater = 1
        ");
        $stmt->execute(['vater' => $vaterId]);
    }

    public function insertPreis(int $artikelId, float $bruttoVk, float $nettoVk, int $kundengruppenId = 0): bool
    {
        if ($kundengruppenId === 0) $kundengruppenId = $this->getStandardKgId();
        $stmt = $this->db->prepare("
            INSERT INTO artikel_preise (artikel_id, kundengruppen_id, brutto_vk, netto_vk)
            VALUES (:artikel_id, :kundengruppen_id, :brutto_vk, :netto_vk)
        ");
        return $stmt->execute([
            'artikel_id'       => $artikelId,
            'kundengruppen_id' => $kundengruppenId,
            'brutto_vk'        => $bruttoVk,
            'netto_vk'         => $nettoVk
        ]);
    }

    public function insertCode(int $artikelId, string $typ, string $code): void
    {
        $stmt = $this->db->prepare("
            INSERT INTO artikel_codes (artikel_id, typ, code)
            VALUES (:artikel_id, :typ, :code)
        ");
        $stmt->execute(['artikel_id' => $artikelId, 'typ' => $typ, 'code' => $code]);
    }

    /**
     * Legt einen Preis an oder aktualisiert ihn (kein ON DUPLICATE KEY UPDATE,
     * weil gueltig_ab/gueltig_bis Felder existieren die wir nicht überschreiben wollen).
     * Prüft erst per SELECT ob ein Eintrag existiert, dann UPDATE oder INSERT.
     */
    public function updatePreis(int $artikelId, float $bruttoVk, float $nettoVk, int $kundengruppenId = 0): bool
    {
        if ($kundengruppenId === 0) $kundengruppenId = $this->getStandardKgId();
        $stmt = $this->db->prepare("
            SELECT id FROM artikel_preise
            WHERE artikel_id = :artikel_id AND kundengruppen_id = :kundengruppen_id
        ");
        $stmt->execute(['artikel_id' => $artikelId, 'kundengruppen_id' => $kundengruppenId]);

        if ($stmt->fetch()) {
            $stmt = $this->db->prepare("
                UPDATE artikel_preise SET brutto_vk = :brutto_vk, netto_vk = :netto_vk
                WHERE artikel_id = :artikel_id AND kundengruppen_id = :kundengruppen_id
            ");
        } else {
            $stmt = $this->db->prepare("
                INSERT INTO artikel_preise (artikel_id, kundengruppen_id, brutto_vk, netto_vk)
                VALUES (:artikel_id, :kundengruppen_id, :brutto_vk, :netto_vk)
            ");
        }

        return $stmt->execute([
            'artikel_id'       => $artikelId,
            'kundengruppen_id' => $kundengruppenId,
            'brutto_vk'        => $bruttoVk,
            'netto_vk'         => $nettoVk
        ]);
    }

    public function findAllArtikelTypen(): array
    {
        $stmt = $this->db->query("
            SELECT id, code, name FROM artikel_typen
            WHERE aktiv = 1 ORDER BY sortierung ASC
        ");
        return $stmt->fetchAll();
    }

    /** Artikeltypen mit teilbar=1 (aktuell nur METERWARE) -- fürs Mindestabnahme-Tab in Einstellungen. */
    public function findTeilbareArtikelTypen(): array
    {
        $stmt = $this->db->query("
            SELECT id, code, name, mindestabnahme_default, abnahmeintervall_default
            FROM artikel_typen
            WHERE aktiv = 1 AND teilbar = 1
            ORDER BY sortierung ASC
        ");
        return $stmt->fetchAll();
    }

    /** Setzt die Mindestabnahme/Intervall-Vorgabe eines Artikeltyps (Einstellungen -> Mindestabnahme). */
    public function updateArtikeltypMindestabnahme(int $typId, ?float $mindestabnahme, ?float $abnahmeintervall): void
    {
        $stmt = $this->db->prepare("
            UPDATE artikel_typen
            SET mindestabnahme_default = :min, abnahmeintervall_default = :intervall
            WHERE id = :id
        ");
        $stmt->execute(['min' => $mindestabnahme, 'intervall' => $abnahmeintervall, 'id' => $typId]);
    }

    /** Übersetzt einen Artikeltyp-Code (z.B. 'GARN') in die DB-ID. Wirft Exception bei ungültigem Code. */
    private function resolveArtikeltypId(string $code): int
    {
        $stmt = $this->db->prepare("SELECT id FROM artikel_typen WHERE code = :code");
        $stmt->execute(['code' => $code]);
        $row = $stmt->fetch();
        if ($row === false) {
            throw new InvalidArgumentException("Unbekannter Artikeltyp-Code: '$code'");
        }
        return (int) $row['id'];
    }

    /** Typeahead-Suche für Bestellmodul — nur aktive Top-Level-Artikel, max. 50 Treffer. */
    public function search(string $q): array
    {
        $stmt = $this->db->prepare("
            SELECT
                a.id, a.artikelnummer, a.name,
                at.code AS artikeltyp,
                a.ist_auslaufartikel,
                a.aktiv,
                h.name AS hersteller
            FROM artikel a
            JOIN artikel_typen at ON a.artikeltyp_id = at.id
            LEFT JOIN hersteller h ON a.hersteller_id = h.id
            WHERE a.aktiv = 1
            AND a.vaterartikel_id IS NULL
            AND (
                a.artikelnummer LIKE :q
                OR a.name LIKE :q
                OR h.name LIKE :q
            )
            ORDER BY a.artikelnummer ASC
            LIMIT 50
        ");
        $stmt->execute(['q' => '%' . $q . '%']);
        return $stmt->fetchAll();
    }

    public function findCodesByArtikelId(int $artikelId): array
    {
        $stmt = $this->db->prepare("SELECT * FROM artikel_codes WHERE artikel_id = :artikel_id");
        $stmt->execute(['artikel_id' => $artikelId]);
        return $stmt->fetchAll();
    }

    public function deleteCodesByArtikelIdAndType(int $artikelId, string $typ): void
    {
        $stmt = $this->db->prepare("DELETE FROM artikel_codes WHERE artikel_id = :artikel_id AND typ = :typ");
        $stmt->execute(['artikel_id' => $artikelId, 'typ' => $typ]);
    }

    public function setArtikelAktiv(int $id, int $aktiv): void
    {
        $stmt = $this->db->prepare("UPDATE artikel SET aktiv = :aktiv WHERE id = :id");
        $stmt->execute(['id' => $id, 'aktiv' => $aktiv]);
    }

    /** Setzt das "Letzte Inventur"-Datum (Inventur-Abschluss). */
    public function setLetzteInventur(int $id, string $datum): void
    {
        $stmt = $this->db->prepare("UPDATE artikel SET letzte_inventur_am = :datum WHERE id = :id");
        $stmt->execute(['id' => $id, 'datum' => $datum]);
    }

    public function setAuslaufartikelAktiv(int $id, int $ist_auslaufartikel): void
    {
        $stmt = $this->db->prepare("UPDATE artikel SET ist_auslaufartikel = :ist_auslaufartikel WHERE id = :id");
        $stmt->execute(['id' => $id, 'ist_auslaufartikel' => $ist_auslaufartikel]);
    }

    /** Markiert einen Artikel als Vater (ist_vater=1) — muss bei jeder Kind-Erstellung gesetzt werden. */
    public function setIstVater(int $id): void
    {
        $this->db->prepare("UPDATE artikel SET ist_vater = 1 WHERE id = :id")->execute(['id' => $id]);
    }

    public function propagateAuslaufZuKindern(int $vaterId, int $istAuslauf): void
    {
        $stmt = $this->db->prepare("
            UPDATE artikel SET ist_auslaufartikel = :ist_auslaufartikel
            WHERE vaterartikel_id = :vaterartikel_id
        ");
        $stmt->execute(['vaterartikel_id' => $vaterId, 'ist_auslaufartikel' => $istAuslauf]);
    }

    public function countAktiveKinder(int $vaterId): int
    {
        $stmt = $this->db->prepare("
            SELECT COUNT(*) FROM artikel WHERE vaterartikel_id = :id AND aktiv = 1
        ");
        $stmt->execute(['id' => $vaterId]);
        return (int) $stmt->fetchColumn();
    }

    public function getLieferantenFuerArtikel(int $artikelId): array
    {
        $stmt = $this->db->prepare("
        SELECT
            al.id,
            al.lieferant_id,
            al.artikelnummer_lieferant,
            al.netto_ek,
            al.waehrung,
            al.vpe_menge,
            al.vpe_ean,
            al.lieferzeit_tage,
            al.mindestabnahme,
            al.standard_lieferant,
            al.brutto_ek,
            al.dropshipping,
            al.aktiv,
            l.name AS lieferant_name,
            l.dropshipping_aktiv AS lieferant_dropshipping
        FROM artikel_lieferanten al
        JOIN lieferanten l ON l.id = al.lieferant_id
        WHERE al.artikel_id = :artikel_id
        ORDER BY al.standard_lieferant DESC, l.name
        ");

        $stmt->execute(['artikel_id' => $artikelId]);
        return $stmt->fetchAll();
    }

    // Hilfsmethoden für Dropdown-Daten (werden noch direkt aus ArtikelRepository geladen)
    public function findAllHersteller(): array
    {
        return $this->db->query("SELECT id, name FROM hersteller ORDER BY name")->fetchAll();
    }

    public function findAllSteuerklassen(): array
    {
        return $this->db->query("SELECT id, name, satz FROM steuerklassen WHERE aktiv = 1")->fetchAll();
    }

    /** Passt Preise eines Kind-Artikels nach copyPreise() an (Aufpreis addieren oder Direktpreis setzen). */
    public function passeKindPreiseAn(int $kindId, int $vaterId, string $modus, float $preiswert): void
    {
        if ($modus === 'direktpreis') {
            $this->db->prepare("
                UPDATE artikel_preise ap
                JOIN artikel a ON a.id = ap.artikel_id
                JOIN steuerklassen sk ON sk.id = a.steuerklasse_id
                SET ap.brutto_vk = :d1,
                    ap.netto_vk  = ROUND(:d2 / (1 + sk.satz / 100), 4)
                WHERE ap.artikel_id = :kid
            ")->execute(['d1' => $preiswert, 'd2' => $preiswert, 'kid' => $kindId]);
        } else {
            // Aufpreis bezieht sich auf den Vater-Preis (nicht den aktuellen Kind-Preis) — sonst
            // wuerde jeder erneute Generator-/Import-Lauf den Aufpreis nochmal draufaddieren und
            // sich bei jedem Durchlauf weiter aufschaukeln. Ueber den Vaterpreis ist die Anpassung
            // idempotent: gleicher Lauf, gleiches Ergebnis.
            $this->db->prepare("
                UPDATE artikel_preise ap
                JOIN artikel a ON a.id = ap.artikel_id
                JOIN steuerklassen sk ON sk.id = a.steuerklasse_id
                JOIN artikel_preise vp ON vp.artikel_id = :vater_id AND vp.kundengruppen_id = ap.kundengruppen_id
                SET ap.brutto_vk = vp.brutto_vk + :ap,
                    ap.netto_vk  = ROUND((vp.brutto_vk + :ap2) / (1 + sk.satz / 100), 4)
                WHERE ap.artikel_id = :kid
            ")->execute(['vater_id' => $vaterId, 'ap' => $preiswert, 'ap2' => $preiswert, 'kid' => $kindId]);
        }
    }

    /**
     * Kopiert alle Preiszeilen vom Quell-Artikel zum neuen Artikel.
     * Wird beim Artikel-Kopieren und beim Vater-Kind-Erstellen genutzt.
     * EK-Preise (artikel_lieferanten.netto_ek) werden separat über copyLieferanten() kopiert.
     */
    public function copyPreise(int $quellId, int $neueId)
    {
        // INSERT IGNORE allein schützt nicht vor Duplikaten — artikel_preise hat keinen
        // UNIQUE-Key auf (artikel_id, kundengruppen_id, gueltig_ab, gueltig_bis). Ein erneuter
        // Aufruf (z.B. mehrfacher Generator-/Import-Lauf über denselben Vater) legte bisher
        // bei jedem Durchlauf eine weitere Kopie an. NOT EXISTS mit <=> (NULL-sicherer Vergleich,
        // da gueltig_ab/gueltig_bis bei Standardpreisen NULL sind) macht den Kopiervorgang echt idempotent.
        $stmt = $this->db->prepare("
            INSERT INTO artikel_preise (
                artikel_id, kundengruppen_id, brutto_vk, netto_vk, gueltig_ab, gueltig_bis
            )
            SELECT :neue_id, src.kundengruppen_id, src.brutto_vk, src.netto_vk, src.gueltig_ab, src.gueltig_bis
            FROM artikel_preise src
            WHERE src.artikel_id = :quell_id
            AND NOT EXISTS (
                SELECT 1 FROM artikel_preise dst
                WHERE dst.artikel_id = :neue_id2
                AND dst.kundengruppen_id = src.kundengruppen_id
                AND dst.gueltig_ab <=> src.gueltig_ab
                AND dst.gueltig_bis <=> src.gueltig_bis
            )
        ");

        $stmt->execute([
            'neue_id' => $neueId,
            'quell_id' => $quellId,
            'neue_id2' => $neueId,
        ]);

        return $stmt->rowCount() > 0;
    }

    public function copyKategorien(int $quellId, int $neueId)
    {
        $stmt = $this->db->prepare("
            INSERT IGNORE INTO artikel_kategorien (artikel_id, kategorie_id)
            SELECT :neue_id, kategorie_id
            FROM artikel_kategorien
            WHERE artikel_id = :quell_id
        ");

        $stmt->execute([
            'neue_id' => $neueId,
            'quell_id' => $quellId
        ]);

        return $stmt->rowCount() > 0;
    }

    /** Alle Werte eines Merkmals bei einem Artikel entfernen */
    public function entferneMerkmal(int $artikelId, int $merkmalId): void
    {
        $this->db->prepare("DELETE FROM artikel_merkmale WHERE artikel_id = ? AND merkmal_id = ?")->execute([$artikelId, $merkmalId]);
    }

    public function copyMerkmale(int $quellId, int $neueId)
    {
        $stmt = $this->db->prepare("
            INSERT IGNORE INTO artikel_merkmale (artikel_id, merkmal_id, merkmal_wert_id)
            SELECT :neue_id, merkmal_id, merkmal_wert_id
            FROM artikel_merkmale
            WHERE artikel_id = :quell_id
        ");

        $stmt->execute([
            'neue_id' => $neueId,
            'quell_id' => $quellId
        ]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Kopiert Lieferanten-Zuweisungen ohne EK-Preise und Bestellnummern.
     * Der kopierte Artikel bekommt die Lieferanten-Beziehung, aber EK und ANr müssen neu erfasst werden.
     * standard_lieferant wird auf 0 gesetzt — explizit neu setzen nötig.
     */
    public function copyLieferanten(int $quellId, int $neueId)
    {
        // Gleiches Duplikat-Problem wie bei copyPreise() — artikel_lieferanten hat nur eine
        // Surrogat-ID als PRIMARY KEY, kein UNIQUE auf (artikel_id, lieferant_id). NOT EXISTS
        // macht den Kopiervorgang idempotent statt sich auf INSERT IGNORE zu verlassen.
        $stmt = $this->db->prepare("
            INSERT INTO artikel_lieferanten (
                artikel_id,
                lieferant_id,
                artikelnummer_lieferant,
                netto_ek,
                waehrung,
                vpe_menge,
                vpe_ean,
                lieferzeit_tage,
                mindestabnahme,
                standard_lieferant,
                aktiv
                )
            SELECT
                :neue_id,
                src.lieferant_id,
                NULL,
                NULL,
                src.waehrung,
                NULL,
                NULL,
                NULL,
                NULL,
                0,
                src.aktiv
            FROM artikel_lieferanten src
            WHERE src.artikel_id = :quell_id
            AND NOT EXISTS (
                SELECT 1 FROM artikel_lieferanten dst
                WHERE dst.artikel_id = :neue_id2
                AND dst.lieferant_id = src.lieferant_id
            )
        ");

        $stmt->execute([
            'neue_id' => $neueId,
            'quell_id' => $quellId,
            'neue_id2' => $neueId,
        ]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Propagiert alle gemeinsamen Stammdaten-Felder vom Vater an alle seine Kinder.
     * Wird nach jedem Vater-Update aufgerufen — ein einziger Bulk-UPDATE statt N einzelner Updates.
     * Nicht propagiert: artikelnummer, name, url_slug, aktiv, ist_auslaufartikel, zustand.
     */
    public function propagiereZuKindern(int $vaterId): void
    {
        $vater = $this->findById($vaterId);
        if (!$vater) return;

        $this->db->prepare("
            UPDATE artikel SET
                hersteller_id          = :hersteller_id,
                steuerklasse_id        = :steuerklasse_id,
                artikel_gruppe_id      = :artikel_gruppe_id,
                artikeltyp_id          = :artikeltyp_id,
                kurzbeschreibung       = :kurzbeschreibung,
                beschreibung           = :beschreibung,
                technische_details     = :technische_details,
                beschreibung_intern    = :beschreibung_intern,
                meta_titel             = :meta_titel,
                meta_description       = :meta_description,
                einheit_id             = :einheit_id,
                inhalt_menge           = :inhalt_menge,
                inhalt_einheit         = :inhalt_einheit,
                gewicht_artikel        = :gewicht_artikel,
                gewicht_versand        = :gewicht_versand,
                laenge                 = :laenge,
                breite                 = :breite,
                hoehe                  = :hoehe,
                herkunftsland          = :herkunftsland,
                taric_code             = :taric_code,
                grundpreis_bezugsmenge = :grundpreis_bezugsmenge,
                grundpreis_anzeigen    = :grundpreis_anzeigen,
                mindestabnahme_modus   = :mindestabnahme_modus,
                mindestabnahme         = :mindestabnahme,
                abnahmeintervall       = :abnahmeintervall,
                charge_pflicht         = :charge_pflicht,
                ueberverkauf_erlaubt   = :ueberverkauf_erlaubt
            WHERE vaterartikel_id = :vater_id
        ")->execute([
            'vater_id'               => $vaterId,
            'hersteller_id'          => $vater['hersteller_id'],
            'steuerklasse_id'        => $vater['steuerklasse_id'],
            'artikel_gruppe_id'      => $vater['artikel_gruppe_id'],
            'artikeltyp_id'          => $vater['artikeltyp_id'],
            'kurzbeschreibung'       => $vater['kurzbeschreibung'],
            'beschreibung'           => $vater['beschreibung'],
            'technische_details'     => $vater['technische_details'],
            'beschreibung_intern'    => $vater['beschreibung_intern'],
            'meta_titel'             => $vater['meta_titel'],
            'meta_description'       => $vater['meta_description'],
            'einheit_id'             => $vater['einheit_id'],
            'inhalt_menge'           => $vater['inhalt_menge'],
            'inhalt_einheit'         => $vater['inhalt_einheit'],
            'gewicht_artikel'        => $vater['gewicht_artikel'],
            'gewicht_versand'        => $vater['gewicht_versand'],
            'laenge'                 => $vater['laenge'],
            'breite'                 => $vater['breite'],
            'hoehe'                  => $vater['hoehe'],
            'herkunftsland'          => $vater['herkunftsland'],
            'taric_code'             => $vater['taric_code'],
            'grundpreis_bezugsmenge' => $vater['grundpreis_bezugsmenge'],
            'grundpreis_anzeigen'    => $vater['grundpreis_anzeigen'],
            'mindestabnahme_modus'   => $vater['mindestabnahme_modus'],
            'mindestabnahme'         => $vater['mindestabnahme'],
            'abnahmeintervall'       => $vater['abnahmeintervall'],
            'charge_pflicht'         => $vater['charge_pflicht'],
            'ueberverkauf_erlaubt'   => $vater['ueberverkauf_erlaubt'],
        ]);
    }

    /** Alle Zustandsartikel (B-Ware, Musterware...) für den Detail-Tab eines Vaters. */
    public function findZustandsArtikelByVaterId(int $vaterId): array
    {
        $stmt = $this->db->prepare("
            SELECT
                a.id, a.artikelnummer, a.name, a.zustand, a.aktiv,
                COALESCE(SUM(lb.bestand), 0) AS gesamtbestand
            FROM artikel a
            LEFT JOIN lagerbestand lb ON lb.artikel_id = a.id
            WHERE a.zustand_vater_id = :vater_id
            GROUP BY a.id
            ORDER BY a.zustand ASC
        ");
        $stmt->execute(['vater_id' => $vaterId]);
        return $stmt->fetchAll();
    }

    /** Batch-Laden aller Zustandsartikel für eine Liste von Vater-IDs (für die Artikel-Liste). */
    public function findZustandsArtikelFuerListe(array $vaterIds): array
    {
        if (empty($vaterIds)) return [];
        $placeholders = implode(',', array_fill(0, count($vaterIds), '?'));
        $stmt = $this->db->prepare("
            SELECT
                a.id, a.artikelnummer, a.name, a.zustand, a.aktiv, a.zustand_vater_id,
                COALESCE(SUM(lb.bestand), 0) AS gesamtbestand
            FROM artikel a
            LEFT JOIN lagerbestand lb ON lb.artikel_id = a.id
            WHERE a.zustand_vater_id IN ($placeholders)
            GROUP BY a.id
            ORDER BY a.zustand_vater_id, a.zustand
        ");
        $stmt->execute($vaterIds);
        return $stmt->fetchAll();
    }

    public function searchVaterArtikel(string $q): array
    {
        $stmt = $this->db->prepare("
            SELECT a.id, a.artikelnummer, a.name
            FROM artikel a
            WHERE a.aktiv = 1
              AND a.vaterartikel_id IS NULL
              AND a.zustand_vater_id IS NULL
              AND a.zustand = 'neu'
              AND (a.artikelnummer LIKE :q OR a.name LIKE :q)
            ORDER BY a.artikelnummer ASC
            LIMIT 20
        ");
        $stmt->execute(['q' => '%' . $q . '%']);
        return $stmt->fetchAll();
    }

    /**
     * Übernimmt den Eigentümer (partner_id + partner_modus) vom Quell-Artikel — für neue Varianten
     * (Quelle = Vater) und Kopien. Fund 2026-11-16: beide blieben sonst bei der Hauptfirma, obwohl
     * der Vater/das Original einem Partner (Indra-Design) gehört. Neue Artikel haben noch keinen
     * Bestand, deshalb keine Lager-Umbuchung nötig.
     */
    public function uebernimmEigentuemer(int $quellId, int $zielId): void
    {
        $this->db->prepare("
            UPDATE artikel z JOIN artikel q ON q.id = :q
            SET z.partner_id = q.partner_id, z.partner_modus = q.partner_modus
            WHERE z.id = :z
        ")->execute(['q' => $quellId, 'z' => $zielId]);
    }

    public function findByIdSimple(int $id): array|false
    {
        $stmt = $this->db->prepare("SELECT id, artikelnummer, name FROM artikel WHERE id = :id");
        $stmt->execute(['id' => $id]);
        return $stmt->fetch();
    }

    /**
     * Prüft ob ein Artikel ein Vater-Artikel ist (darf nie eigenen Lagerbestand bekommen).
     * Prüft NICHT nur das ist_vater-Flag: Bei Artikeln, deren Kinder über den alten
     * VarKombi-Generator entstanden sind (vor dem JTL-Vater-Kind-Import), wurde das Flag
     * nie gesetzt — daher zusätzlich EXISTS-Check auf tatsächlich vorhandene Kinder.
     */
    public function istVater(int $id): bool
    {
        $stmt = $this->db->prepare("
            SELECT (a.ist_vater = 1 OR EXISTS (SELECT 1 FROM artikel k WHERE k.vaterartikel_id = a.id)) AS ist_vater
            FROM artikel a WHERE a.id = :id
        ");
        $stmt->execute(['id' => $id]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Batch-Check für Preisaktionen in der Artikel-Liste.
     * Gibt ein Array [artikel_id => ['hat_sale' => bool, 'hat_aktion' => bool]] zurück.
     * Nur Artikel mit mindestens einem aktiven Sale/Aktion sind im Ergebnis (spart Overhead).
     *
     * Zwei separate Queries (statt JOIN) wegen unterschiedlicher Tabellenstruktur:
     *   - preis_aktionen_positionen: zeitbasierte SALE-Overrides
     *   - aktionen_artikel_preise + aktionen: Kategorie-Aktionen (gestartet + Datumszeitraum)
     */
    public function getPreisStatusBatch(array $artikelIds, int $standardKgId): array
    {
        if (empty($artikelIds)) return [];
        $pl = implode(',', array_fill(0, count($artikelIds), '?'));

        $saleStmt = $this->db->prepare("
            SELECT DISTINCT artikel_id FROM preis_aktionen_positionen
            WHERE artikel_id IN ($pl)
            AND kundengruppen_id = ?
            AND (gueltig_ab IS NULL OR gueltig_ab <= NOW())
            AND (gueltig_bis IS NULL OR gueltig_bis >= NOW())
        ");
        $saleStmt->execute(array_merge($artikelIds, [$standardKgId]));
        $saleIds = array_flip($saleStmt->fetchAll(PDO::FETCH_COLUMN));

        $aktionStmt = $this->db->prepare("
            SELECT DISTINCT aap.artikel_id FROM aktionen_artikel_preise aap
            JOIN aktionen a ON a.id = aap.aktion_id
            JOIN aktionen_kategorien ak ON ak.aktion_id = aap.aktion_id
            WHERE aap.artikel_id IN ($pl)
            AND aap.kundengruppen_id = ?
            AND a.gestartet = 1
            AND ak.gueltig_ab <= CURDATE()
            AND ak.gueltig_bis >= CURDATE()
        ");
        $aktionStmt->execute(array_merge($artikelIds, [$standardKgId]));
        $aktionIds = array_flip($aktionStmt->fetchAll(PDO::FETCH_COLUMN));

        $result = [];
        foreach ($artikelIds as $id) {
            $hatSale   = isset($saleIds[$id]);
            $hatAktion = isset($aktionIds[$id]);
            if ($hatSale || $hatAktion) {
                $result[$id] = ['hat_sale' => $hatSale, 'hat_aktion' => $hatAktion];
            }
        }
        return $result;
    }

    public function setKonfigurierbar(int $artikelId, int $aktiv): bool
    {
        $this->db->prepare("
            UPDATE artikel SET
            ist_konfigurierbar = :aktiv
            WHERE id = :artikel_id
        ")->execute(['artikel_id' => $artikelId, 'aktiv' => $aktiv]);
        return true;
    }

    /**
     * Filter "Zustand (B-Ware)" der Artikelliste: zeigt Original-Artikel (Vater/Standalone),
     * zu denen es Zustandsartikel MIT Bestand gibt -- direkt oder über ein Kind (Retoure
     * einer Farbe hängt am Kind). Die Zustandsartikel selbst erscheinen in der Liste
     * eingerückt unter ihrem Original.
     * $sf: 'zustand_alle' oder 'zustand_<zustand>' (z.B. zustand_retour)
     */
    private function zustandFilterBedingung(string $sf): ?string
    {
        if (!str_starts_with($sf, 'zustand_')) return null;
        $zustand = substr($sf, 8);
        $erlaubt = ['alle', 'retour', 'gebraucht', 'beschaedigt', 'generalueberholt', 'demo', 'muster', 'ausstellungsstueck'];
        if (!in_array($zustand, $erlaubt, true)) return null;
        $zBedingung = ($zustand === 'alle' ? "z.zustand <> 'neu'" : "z.zustand = " . $this->db->quote($zustand))
            . " AND EXISTS (SELECT 1 FROM lagerbestand lb_z WHERE lb_z.artikel_id = z.id AND lb_z.bestand > 0)";
        return "a.id IN (" . $this->holeOriginalIdsZuZustandsartikeln($zBedingung) . ")";
    }

    /**
     * Top-Level-IDs (Vater bzw. Standalone) aller Originale, deren Zustandsartikel die
     * Bedingung $zBedingung (Alias z) erfüllen -- EINMAL vorab berechnet und als ID-Liste
     * zurückgegeben. Als korrelierte Unterabfrage direkt in findAll() lief das nach der
     * Vater/Kind/Lagerbestand-JOIN-Kreuzung pro Zeile statt pro Artikel und hing minutenlang
     * (gleiche Falle wie beim Doppelte-EAN-Filter, siehe holeVaterIdsMitDoppelterEan()).
     * Liefert '0' statt einer leeren Liste, damit "IN (...)" gültiges SQL bleibt.
     */
    private function holeOriginalIdsZuZustandsartikeln(string $zBedingung): string
    {
        $ids = $this->db->query("
            SELECT DISTINCT COALESCE(o.vaterartikel_id, o.id)
            FROM artikel z
            JOIN artikel o ON o.id = z.zustand_vater_id
            WHERE $zBedingung
        ")->fetchAll(PDO::FETCH_COLUMN);
        return $ids ? implode(',', array_map('intval', $ids)) : '0';
    }

    /**
     * Gleicht artikel.ist_gutschein mit dem Artikeltyp ab (Typ GUTSCHEIN ist die
     * einzige Quelle) und erzwingt bei Gutschein-Artikeln die steuerfreie
     * Steuerklasse -- Mehrzweckgutschein, USt faellt erst bei Einloesung an.
     * Nach jedem Insert/Update aufrufen, damit ein Typwechsel das Flag auch
     * wieder zuruecksetzt.
     */
    public function syncGutscheinFlag(int $artikelId): void
    {
        $this->db->prepare("
            UPDATE artikel a
            JOIN artikel_typen at ON at.id = a.artikeltyp_id
            SET a.ist_gutschein = at.ist_gutschein
            WHERE a.id = :id
        ")->execute(['id' => $artikelId]);

        $this->db->prepare("
            UPDATE artikel a
            JOIN artikel_typen at ON at.id = a.artikeltyp_id
            JOIN (SELECT id FROM steuerklassen WHERE satz = 0 AND aktiv = 1 ORDER BY id LIMIT 1) sk
            SET a.steuerklasse_id = sk.id
            WHERE a.id = :id AND at.ist_gutschein = 1
        ")->execute(['id' => $artikelId]);
    }

    /** Generisches Flag "kein eigener Lagerbestand" — z.B. auf Bestellung gefertigte Konfigurator-Artikel. */
    public function setKeineLagerbestandsfuehrung(int $artikelId, int $aktiv): bool
    {
        $this->db->prepare("
            UPDATE artikel SET
            keine_lagerbestandsfuehrung = :aktiv
            WHERE id = :artikel_id
        ")->execute(['artikel_id' => $artikelId, 'aktiv' => $aktiv]);
        return true;
    }
}
