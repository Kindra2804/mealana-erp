<?php
require_once __DIR__ . '/../../core/Database.php';

/**
 * Workshops & Kurse (Migration 276) — reiner DB-Zugriff.
 *
 * Workshop = Vater-Artikel (Typ WORKSHOP), Termin = Kind-Artikel + Zeile in workshop_termine.
 * Plätze zählen über workshop_teilnehmer (status 'gebucht'), nicht über das Lager.
 */
class WorkshopRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function db(): PDO
    {
        return $this->db;
    }

    // ── Typ / Achse ──────────────────────────────────────────────────────────

    /** Ist der Artikel (oder sein Vater) vom Typ WORKSHOP? */
    public function istWorkshopArtikel(int $artikelId): bool
    {
        $st = $this->db->prepare("
            SELECT at.ist_workshop
            FROM artikel a
            LEFT JOIN artikel v ON v.id = a.vaterartikel_id
            JOIN artikel_typen at ON at.id = COALESCE(v.artikeltyp_id, a.artikeltyp_id)
            WHERE a.id = :id
        ");
        $st->execute(['id' => $artikelId]);
        return (bool) $st->fetchColumn();
    }

    public function terminAchseId(): ?int
    {
        $id = $this->db->query("SELECT id FROM varianten_achsen WHERE code = 'workshop_termin'")->fetchColumn();
        return $id ? (int) $id : null;
    }

    // ── Kursorte ─────────────────────────────────────────────────────────────

    public function findOrte(bool $nurAktive = true): array
    {
        $sql = "SELECT * FROM workshop_orte" . ($nurAktive ? " WHERE aktiv = 1" : "") . " ORDER BY ist_standard DESC, name";
        return $this->db->query($sql)->fetchAll();
    }

    public function findOrt(int $id): array|false
    {
        $st = $this->db->prepare("SELECT * FROM workshop_orte WHERE id = :id");
        $st->execute(['id' => $id]);
        return $st->fetch();
    }

    public function standardOrtId(): ?int
    {
        $id = $this->db->query("SELECT id FROM workshop_orte WHERE aktiv = 1 ORDER BY ist_standard DESC, id LIMIT 1")->fetchColumn();
        return $id ? (int) $id : null;
    }

    public function speichereOrt(?int $id, array $d): int
    {
        $felder = ['name' => $d['name'], 'strasse' => $d['strasse'], 'plz' => $d['plz'], 'ort' => $d['ort'],
                   'hinweis' => $d['hinweis'], 'aktiv' => $d['aktiv']];
        if ($id) {
            $felder['id'] = $id;
            $this->db->prepare("UPDATE workshop_orte SET name = :name, strasse = :strasse, plz = :plz, ort = :ort,
                                hinweis = :hinweis, aktiv = :aktiv WHERE id = :id")->execute($felder);
        } else {
            $this->db->prepare("INSERT INTO workshop_orte (name, strasse, plz, ort, hinweis, aktiv)
                                VALUES (:name, :strasse, :plz, :ort, :hinweis, :aktiv)")->execute($felder);
            $id = (int) $this->db->lastInsertId();
        }
        return $id;
    }

    public function setzeStandardOrt(int $id): void
    {
        $this->db->prepare("UPDATE workshop_orte SET ist_standard = (id = :id)")->execute(['id' => $id]);
    }

    public function ortInVerwendung(int $id): int
    {
        $st = $this->db->prepare("SELECT (SELECT COUNT(*) FROM workshop_termine WHERE ort_id = :a)
                                       + (SELECT COUNT(*) FROM workshop_vorgaben WHERE ort_id = :b)");
        $st->execute(['a' => $id, 'b' => $id]);
        return (int) $st->fetchColumn();
    }

    public function loescheOrt(int $id): void
    {
        $this->db->prepare("DELETE FROM workshop_orte WHERE id = :id")->execute(['id' => $id]);
    }

    // ── Vorgaben je Workshop ─────────────────────────────────────────────────

    public function findVorgaben(int $vaterId): array|false
    {
        $st = $this->db->prepare("SELECT * FROM workshop_vorgaben WHERE artikel_id = :id");
        $st->execute(['id' => $vaterId]);
        return $st->fetch();
    }

    public function speichereVorgaben(int $vaterId, array $d): void
    {
        $this->db->prepare("
            INSERT INTO workshop_vorgaben
                (artikel_id, plaetze_max, plaetze_min, buchungsschluss_stunden, ort_id, beginn_zeit, dauer_minuten,
                 vor_ort_zahlen, material_inklusive, hinweis_mitbringen, erinnerung_tage, stornoregel_id)
            VALUES (:artikel_id, :plaetze_max, :plaetze_min, :buchungsschluss_stunden, :ort_id, :beginn_zeit, :dauer_minuten,
                    :vor_ort_zahlen, :material_inklusive, :hinweis_mitbringen, :erinnerung_tage, :stornoregel_id)
            ON DUPLICATE KEY UPDATE
                plaetze_max = VALUES(plaetze_max), plaetze_min = VALUES(plaetze_min),
                buchungsschluss_stunden = VALUES(buchungsschluss_stunden), ort_id = VALUES(ort_id),
                beginn_zeit = VALUES(beginn_zeit), dauer_minuten = VALUES(dauer_minuten),
                vor_ort_zahlen = VALUES(vor_ort_zahlen), material_inklusive = VALUES(material_inklusive),
                hinweis_mitbringen = VALUES(hinweis_mitbringen), erinnerung_tage = VALUES(erinnerung_tage), stornoregel_id = VALUES(stornoregel_id)
        ")->execute([
            'artikel_id'              => $vaterId,
            'plaetze_max'             => $d['plaetze_max'],
            'plaetze_min'             => $d['plaetze_min'],
            'buchungsschluss_stunden' => $d['buchungsschluss_stunden'],
            'ort_id'                  => $d['ort_id'],
            'beginn_zeit'             => $d['beginn_zeit'],
            'dauer_minuten'           => $d['dauer_minuten'],
            'vor_ort_zahlen'          => $d['vor_ort_zahlen'],
            'material_inklusive'      => $d['material_inklusive'],
            'hinweis_mitbringen'      => $d['hinweis_mitbringen'],
            'erinnerung_tage'         => $d['erinnerung_tage'],
            'stornoregel_id'          => $d['stornoregel_id'],
        ]);
    }

    // ── Termine ──────────────────────────────────────────────────────────────

    /** Gemeinsamer SELECT für Terminlisten: Kennzahlen je Termin (erster Beginn, letztes Ende, belegt) */
    private function terminSelect(): string
    {
        return "
            SELECT t.*,
                   a.artikelnummer, a.name AS artikel_name, a.aktiv AS artikel_aktiv,
                   v.name AS workshop_name, v.artikelnummer AS workshop_nr,
                   o.name AS ort_name,
                   p.name AS partner_name,
                   b.formularname AS leitung_benutzer_name,
                   e.beginn, e.ende, e.anzahl_einheiten,
                   COALESCE(tn.gebucht, 0) AS gebucht,
                   COALESCE(tn.anwesend, 0) AS anwesend,
                   COALESCE(wl.reserviert, 0) AS reserviert,
                   COALESCE(wl.wartend, 0) AS wartend
            FROM workshop_termine t
            JOIN artikel a ON a.id = t.artikel_id
            JOIN artikel v ON v.id = t.vater_id
            LEFT JOIN workshop_orte o ON o.id = t.ort_id
            LEFT JOIN partner p ON p.id = t.leitung_partner_id
            LEFT JOIN benutzer b ON b.id = t.leitung_benutzer_id
            LEFT JOIN (SELECT termin_id, MIN(beginn) AS beginn, MAX(ende) AS ende, COUNT(*) AS anzahl_einheiten
                       FROM workshop_einheiten GROUP BY termin_id) e ON e.termin_id = t.id
            LEFT JOIN (SELECT termin_id, SUM(status = 'gebucht') AS gebucht, SUM(status = 'gebucht' AND anwesend = 1) AS anwesend
                       FROM workshop_teilnehmer GROUP BY termin_id) tn ON tn.termin_id = t.id
            LEFT JOIN (SELECT termin_id,
                              SUM(CASE WHEN status = 'angeboten' AND angebot_bis > NOW() THEN anzahl ELSE 0 END) AS reserviert,
                              SUM(status = 'wartet') AS wartend
                       FROM workshop_warteliste GROUP BY termin_id) wl ON wl.termin_id = t.id
        ";
    }

    public function findTermineFuerWorkshop(int $vaterId): array
    {
        $st = $this->db->prepare($this->terminSelect() . " WHERE t.vater_id = :id ORDER BY e.beginn");
        $st->execute(['id' => $vaterId]);
        return $st->fetchAll();
    }

    /** Alle Termine aller Workshops, deren erster Teil im Zeitraum beginnt (Planungsseite) */
    public function findTermineZeitraum(string $von, string $bis, ?int $vaterId = null): array
    {
        $sql = $this->terminSelect() . " WHERE e.beginn >= :von AND e.beginn < :bis";
        $p = ['von' => $von, 'bis' => $bis];
        if ($vaterId) {
            $sql .= " AND t.vater_id = :vater";
            $p['vater'] = $vaterId;
        }
        $st = $this->db->prepare($sql . " ORDER BY e.beginn");
        $st->execute($p);
        return $st->fetchAll();
    }

    public function findTermin(int $id): array|false
    {
        $st = $this->db->prepare($this->terminSelect() . " WHERE t.id = :id");
        $st->execute(['id' => $id]);
        return $st->fetch();
    }

    public function findTerminByArtikel(int $artikelId): array|false
    {
        $st = $this->db->prepare($this->terminSelect() . " WHERE t.artikel_id = :id");
        $st->execute(['id' => $artikelId]);
        return $st->fetch();
    }

    /** Buchbare Termine eines Workshops (für Kasse/Auftrag): geplant, aktiv, in der Zukunft */
    public function findKommendeTermine(int $vaterId): array
    {
        $st = $this->db->prepare($this->terminSelect() . "
            WHERE t.vater_id = :id AND t.status = 'geplant' AND a.aktiv = 1 AND e.beginn > NOW()
            ORDER BY e.beginn");
        $st->execute(['id' => $vaterId]);
        return $st->fetchAll();
    }

    /** Alle Workshops (Väter vom Typ WORKSHOP) für Filter */
    public function findWorkshops(): array
    {
        return $this->db->query("
            SELECT a.id, a.artikelnummer, a.name, a.aktiv
            FROM artikel a JOIN artikel_typen at ON at.id = a.artikeltyp_id
            WHERE at.ist_workshop = 1 AND a.vaterartikel_id IS NULL
            ORDER BY a.aktiv DESC, a.name
        ")->fetchAll();
    }

    public function findEinheiten(int $terminId): array
    {
        $st = $this->db->prepare("SELECT * FROM workshop_einheiten WHERE termin_id = :id ORDER BY beginn");
        $st->execute(['id' => $terminId]);
        return $st->fetchAll();
    }

    /** @param array<int,array{beginn:string,ende:string}> $einheiten */
    public function ersetzeEinheiten(int $terminId, array $einheiten): void
    {
        $this->db->prepare("DELETE FROM workshop_einheiten WHERE termin_id = :id")->execute(['id' => $terminId]);
        $st = $this->db->prepare("INSERT INTO workshop_einheiten (termin_id, beginn, ende) VALUES (:t, :b, :e)");
        foreach ($einheiten as $e) {
            $st->execute(['t' => $terminId, 'b' => $e['beginn'], 'e' => $e['ende']]);
        }
    }

    private const TERMIN_FELDER = ['plaetze_max', 'plaetze_min', 'buchungsschluss_stunden', 'ort_id', 'leitung_art',
        'leitung_benutzer_id', 'leitung_name', 'leitung_partner_id', 'honorar_betrag', 'honorar_je', 'hinweis', 'stornoregel_id'];

    public function insertTermin(int $artikelId, int $vaterId, array $d): int
    {
        $daten = array_intersect_key($d, array_flip(self::TERMIN_FELDER));
        $daten['artikel_id'] = $artikelId;
        $daten['vater_id']   = $vaterId;
        $spalten = array_keys($daten);
        $this->db->prepare('INSERT INTO workshop_termine (' . implode(', ', $spalten) . ') VALUES (:' . implode(', :', $spalten) . ')')
                 ->execute($daten);
        return (int) $this->db->lastInsertId();
    }

    public function updateTermin(int $id, array $d): void
    {
        $daten = array_intersect_key($d, array_flip(self::TERMIN_FELDER));
        $set = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($daten)));
        $daten['id'] = $id;
        $this->db->prepare("UPDATE workshop_termine SET $set WHERE id = :id")->execute($daten);
        $this->shopMarkieren($id);
    }

    public function setzeStatus(int $id, string $status, ?string $grund): void
    {
        $this->db->prepare("
            UPDATE workshop_termine
            SET status = :s, abgesagt_am = IF(:s2 = 'abgesagt', NOW(), NULL), abgesagt_grund = IF(:s3 = 'abgesagt', :g, NULL)
            WHERE id = :id
        ")->execute(['s' => $status, 's2' => $status, 's3' => $status, 'g' => $grund, 'id' => $id]);
        $this->shopMarkieren($id);
    }

    /** Termin-Kind: Name, Aktiv und Eigentümer (Gast auf eigene Rechnung = Partner-Artikel) */
    public function aktualisiereTerminArtikel(int $artikelId, string $name, bool $aktiv, ?int $partnerId, string $partnerModus): void
    {
        $this->db->prepare("UPDATE artikel SET name = :n, aktiv = :a, partner_id = :p, partner_modus = :m WHERE id = :id")
                 ->execute(['n' => $name, 'a' => (int) $aktiv, 'p' => $partnerId, 'm' => $partnerModus, 'id' => $artikelId]);
    }

    /** Wert der Achse „Termin“, mit dem das Kind verknüpft ist */
    public function findTerminWertId(int $kindId, int $achseId): ?int
    {
        $st = $this->db->prepare("
            SELECT vaw.id FROM varianten_kombination_werte vkw
            JOIN varianten_achse_werte vaw ON vaw.id = vkw.wert_id
            WHERE vkw.kombination_id = :k AND vaw.achse_id = :a LIMIT 1
        ");
        $st->execute(['k' => $kindId, 'a' => $achseId]);
        $id = $st->fetchColumn();
        return $id ? (int) $id : null;
    }

    public function updateWert(int $wertId, string $text, int $sortOrder): void
    {
        $this->db->prepare("UPDATE varianten_achse_werte SET wert = :w, sort_order = :s WHERE id = :id")
                 ->execute(['w' => $text, 's' => $sortOrder, 'id' => $wertId]);
    }

    /** Achsenwert entfernen, wenn kein Kind ihn mehr nutzt (nach dem Löschen eines Termins) */
    public function loescheWertWennUnbenutzt(int $wertId): void
    {
        $this->db->prepare("
            DELETE FROM varianten_achse_werte
            WHERE id = :id AND NOT EXISTS (SELECT 1 FROM varianten_kombination_werte WHERE wert_id = :id2)
        ")->execute(['id' => $wertId, 'id2' => $wertId]);
    }

    /** Nächste freie laufende Nummer für Termin-Kinder: <Vater-Nr>-T001, -T002 … */
    public function naechsteTerminNummer(int $vaterId, string $vaterNr): string
    {
        $st = $this->db->prepare("SELECT artikelnummer FROM artikel WHERE vaterartikel_id = :id");
        $st->execute(['id' => $vaterId]);
        $max = 0;
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $nr) {
            if (preg_match('/-T(\d+)$/', $nr, $m)) $max = max($max, (int) $m[1]);
        }
        do {
            $max++;
            $kandidat = $vaterNr . '-T' . str_pad((string) $max, 3, '0', STR_PAD_LEFT);
            $st = $this->db->prepare("SELECT COUNT(*) FROM artikel WHERE artikelnummer = :nr");
            $st->execute(['nr' => $kandidat]);
        } while ((int) $st->fetchColumn() > 0);
        return $kandidat;
    }

    // ── Teilnehmer ───────────────────────────────────────────────────────────

    /** Sperrt die Terminzeile bis zum Ende der Transaktion (zwei Buchungen gleichzeitig) und zählt die Belegung */
    public function sperreUndZaehle(int $terminId): array|false
    {
        $st = $this->db->prepare("SELECT id, plaetze_max, status FROM workshop_termine WHERE id = :id FOR UPDATE");
        $st->execute(['id' => $terminId]);
        $t = $st->fetch();
        if (!$t) return false;
        $st = $this->db->prepare("SELECT COUNT(*) FROM workshop_teilnehmer WHERE termin_id = :id AND status = 'gebucht'");
        $st->execute(['id' => $terminId]);
        $t['gebucht'] = (int) $st->fetchColumn();
        // Plätze, die gerade jemandem von der Warteliste angeboten sind (Migration 279)
        $st = $this->db->prepare("SELECT COALESCE(SUM(anzahl), 0) FROM workshop_warteliste
                                  WHERE termin_id = :id AND status = 'angeboten' AND angebot_bis > NOW()");
        $st->execute(['id' => $terminId]);
        $t['reserviert'] = (int) $st->fetchColumn();
        return $t;
    }

    /**
     * Termin-Kind + Workshop-Vater für den Shop-Sync als geändert markieren (Bestand = freie Plätze).
     * Gleiches Muster wie PreisService::fuerShopMarkieren().
     */
    public function shopMarkieren(int $terminId): void
    {
        $this->db->prepare("
            UPDATE artikel a JOIN workshop_termine t ON a.id IN (t.artikel_id, t.vater_id)
            SET a.aktualisiert_am = NOW()
            WHERE t.id = :id
        ")->execute(['id' => $terminId]);
    }

    /** Shop-Sync: Termine, deren Buchungsschluss seit der letzten Übertragung vorbei ist, neu übertragen */
    public function buchungsschlussMarkieren(): int
    {
        $st = $this->db->prepare("
            UPDATE artikel a
            JOIN workshop_termine t ON t.artikel_id = a.id
            JOIN (SELECT termin_id, MIN(beginn) AS beginn FROM workshop_einheiten GROUP BY termin_id) e ON e.termin_id = t.id
            SET a.aktualisiert_am = NOW()
            WHERE a.aktiv = 1 AND t.status = 'geplant'
              AND DATE_SUB(e.beginn, INTERVAL COALESCE(t.buchungsschluss_stunden, 0) HOUR) <= NOW()
              AND a.aktualisiert_am < DATE_SUB(e.beginn, INTERVAL COALESCE(t.buchungsschluss_stunden, 0) HOUR)
        ");
        $st->execute();
        return $st->rowCount();
    }

    /** Vorbei: Termin-Kinder nach dem Ende des letzten Teils deaktivieren (fallen so aus Shop/Kasse/Suche) */
    public function vorbeiDeaktivieren(): int
    {
        $st = $this->db->prepare("
            UPDATE artikel a
            JOIN workshop_termine t ON t.artikel_id = a.id
            JOIN (SELECT termin_id, MAX(ende) AS ende FROM workshop_einheiten GROUP BY termin_id) e ON e.termin_id = t.id
            SET a.aktiv = 0, a.aktualisiert_am = NOW()
            WHERE a.aktiv = 1 AND e.ende < NOW()
        ");
        $st->execute();
        return $st->rowCount();
    }

    public function insertTeilnehmer(array $d): int
    {
        $this->db->prepare("
            INSERT INTO workshop_teilnehmer
                (termin_id, name, kunde_id, auftrag_id, auftrag_position_id, bon_id, bon_position_id, quelle, erstellt_von)
            VALUES (:termin_id, :name, :kunde_id, :auftrag_id, :auftrag_position_id, :bon_id, :bon_position_id, :quelle, :erstellt_von)
        ")->execute([
            'termin_id'           => $d['termin_id'],
            'name'                => $d['name'],
            'kunde_id'            => $d['kunde_id'] ?? null,
            'auftrag_id'          => $d['auftrag_id'] ?? null,
            'auftrag_position_id' => $d['auftrag_position_id'] ?? null,
            'bon_id'              => $d['bon_id'] ?? null,
            'bon_position_id'     => $d['bon_position_id'] ?? null,
            'quelle'              => $d['quelle'],
            'erstellt_von'        => $d['erstellt_von'] ?? null,
        ]);
        $id = (int) $this->db->lastInsertId();
        $this->shopMarkieren((int) $d['termin_id']);
        return $id;
    }

    public function findTeilnehmer(int $terminId, bool $mitStornierten = true): array
    {
        $st = $this->db->prepare("
            SELECT tn.*, au.auftrag_nr, au.zahlungsstatus, au.zahlungsart, kb.bon_nr
            FROM workshop_teilnehmer tn
            LEFT JOIN auftraege au ON au.id = tn.auftrag_id
            LEFT JOIN kassen_bons kb ON kb.id = tn.bon_id
            WHERE tn.termin_id = :id" . ($mitStornierten ? "" : " AND tn.status = 'gebucht'") . "
            ORDER BY tn.status = 'storniert', tn.id
        ");
        $st->execute(['id' => $terminId]);
        return $st->fetchAll();
    }

    public function findTeilnehmerById(int $id): array|false
    {
        $st = $this->db->prepare("SELECT * FROM workshop_teilnehmer WHERE id = :id");
        $st->execute(['id' => $id]);
        return $st->fetch();
    }

    /** Teilnehmer zu Auftragspositionen (Anzeige im Auftrag) */
    public function findTeilnehmerFuerAuftrag(int $auftragId): array
    {
        $st = $this->db->prepare("SELECT * FROM workshop_teilnehmer WHERE auftrag_id = :id ORDER BY id");
        $st->execute(['id' => $auftragId]);
        return $st->fetchAll();
    }

    public function zaehleTeilnehmerFuerPosition(int $auftragPositionId): int
    {
        $st = $this->db->prepare("SELECT COUNT(*) FROM workshop_teilnehmer WHERE auftrag_position_id = :id AND status = 'gebucht'");
        $st->execute(['id' => $auftragPositionId]);
        return (int) $st->fetchColumn();
    }

    public function setzeName(int $id, ?string $nameVerschluesselt): void
    {
        $this->db->prepare("UPDATE workshop_teilnehmer SET name = :n WHERE id = :id")->execute(['n' => $nameVerschluesselt, 'id' => $id]);
    }

    public function setzeAnwesend(int $id, ?int $anwesend): void
    {
        $this->db->prepare("UPDATE workshop_teilnehmer SET anwesend = :a WHERE id = :id")->execute(['a' => $anwesend, 'id' => $id]);
    }

    /** @param string $art 'abmeldung' (Platz bleibt am Auftrag verrechnet) | 'auftrag' (zählt nicht mehr) */
    public function storniereTeilnehmer(int $id, ?string $grund, string $art = 'abmeldung'): void
    {
        $this->db->prepare("UPDATE workshop_teilnehmer SET status = 'storniert', storniert_am = NOW(), storno_grund = :g, storno_art = :a
                            WHERE id = :id AND status = 'gebucht'")
                 ->execute(['g' => $grund, 'a' => $art, 'id' => $id]);
        $this->markiereFuerTeilnehmer($id);
    }

    private function markiereFuerTeilnehmer(int $teilnehmerId): void
    {
        $st = $this->db->prepare("SELECT termin_id FROM workshop_teilnehmer WHERE id = :id");
        $st->execute(['id' => $teilnehmerId]);
        if ($tid = (int) $st->fetchColumn()) $this->shopMarkieren($tid);
    }

    /** Abgemeldeten Platz als erledigt markieren (Auftragsmenge verringert/gutgeschrieben) */
    public function abmeldungErledigt(int $id): void
    {
        $this->db->prepare("UPDATE workshop_teilnehmer SET storno_art = 'auftrag' WHERE id = :id AND status = 'storniert'")
                 ->execute(['id' => $id]);
    }

    /** Je Artikel: Menge, die am Auftrag schon gutgeschrieben/retourniert ist */
    public function auftragKorrigiertJeArtikel(int $auftragId): array
    {
        $st = $this->db->prepare("SELECT artikel_id, SUM(GREATEST(menge_gutgeschrieben, menge_retourniert)) FROM auftrag_positionen
                                  WHERE auftrag_id = :a AND artikel_id IS NOT NULL GROUP BY artikel_id");
        $st->execute(['a' => $auftragId]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    public function verschiebeTeilnehmer(int $id, int $neuerTerminId): void
    {
        $this->markiereFuerTeilnehmer($id);   // alter Termin: Platz frei
        $this->db->prepare("UPDATE workshop_teilnehmer SET termin_id = :t WHERE id = :id")->execute(['t' => $neuerTerminId, 'id' => $id]);
        $this->shopMarkieren($neuerTerminId);
    }

    /** Datenschutz: Namen 12 Monate nach dem (letzten Teil des) Termin(s) löschen */
    public function loescheAlteNamen(int $monate = 12): int
    {
        $st = $this->db->prepare("
            UPDATE workshop_teilnehmer tn
            JOIN (SELECT termin_id, MAX(ende) AS ende FROM workshop_einheiten GROUP BY termin_id) e ON e.termin_id = tn.termin_id
            SET tn.name = NULL, tn.name_geloescht_am = NOW()
            WHERE tn.name IS NOT NULL AND e.ende < DATE_SUB(NOW(), INTERVAL :m MONTH)
        ");
        $st->execute(['m' => $monate]);
        return $st->rowCount();
    }

    // ── Mails (Schritt 3a, Migration 277) ────────────────────────────────────

    /** Gebuchte Plätze einer Buchung (Auftrag oder Bon) mit Termin-Eckdaten, nach Beginn sortiert */
    public function findPlaetzeFuerBuchung(string $art, int $id): array
    {
        $spalte = $art === 'bon' ? 'bon_id' : 'auftrag_id';
        $st = $this->db->prepare("
            SELECT tn.*, t.vater_id, t.status AS termin_status, e.beginn
            FROM workshop_teilnehmer tn
            JOIN workshop_termine t ON t.id = tn.termin_id
            LEFT JOIN (SELECT termin_id, MIN(beginn) AS beginn FROM workshop_einheiten GROUP BY termin_id) e ON e.termin_id = t.id
            WHERE tn.$spalte = :id AND tn.status = 'gebucht'
            ORDER BY e.beginn, tn.id
        ");
        $st->execute(['id' => $id]);
        return $st->fetchAll();
    }

    /**
     * Cron: Zusagen, die noch nicht raus sind (z. B. Mailserver kurz weg) – nur junge Buchungen
     * mit Kunde und künftigem Termin, damit nie alte Anmeldungen plötzlich eine Mail bekommen.
     * @return array<int,array{auftrag_id:?int,bon_id:?int}>
     */
    public function findOffeneZusagen(int $tage = 3): array
    {
        $st = $this->db->prepare("
            SELECT DISTINCT tn.auftrag_id, tn.bon_id
            FROM workshop_teilnehmer tn
            JOIN workshop_termine t ON t.id = tn.termin_id
            JOIN (SELECT termin_id, MIN(beginn) AS beginn FROM workshop_einheiten GROUP BY termin_id) e ON e.termin_id = t.id
            WHERE tn.status = 'gebucht' AND tn.zusage_gesendet_am IS NULL AND t.status = 'geplant'
              AND (tn.auftrag_id IS NOT NULL OR tn.bon_id IS NOT NULL)
              AND tn.erstellt_am > DATE_SUB(NOW(), INTERVAL :tage DAY) AND e.beginn > NOW()
        ");
        $st->execute(['tage' => $tage]);
        return $st->fetchAll();
    }

    /**
     * Erinnerung fällig: Termin beginnt innerhalb der eingestellten Tage (Workshop-Vorgabe; keine
     * Vorgabe gespeichert = Standard). Wer erst in diesem Zeitraum gebucht hat, bekommt keine
     * Erinnerung – die Zusage ist frisch genug (wird trotzdem als erledigt markiert).
     */
    public function findFaelligeErinnerungen(int $standardTage): array
    {
        $st = $this->db->prepare("
            SELECT tn.id, tn.termin_id, tn.auftrag_id, tn.bon_id, tn.kunde_id, tn.erstellt_am, e.beginn,
                   CASE WHEN vg.artikel_id IS NULL THEN :std ELSE vg.erinnerung_tage END AS tage
            FROM workshop_teilnehmer tn
            JOIN workshop_termine t ON t.id = tn.termin_id
            JOIN (SELECT termin_id, MIN(beginn) AS beginn FROM workshop_einheiten GROUP BY termin_id) e ON e.termin_id = t.id
            LEFT JOIN workshop_vorgaben vg ON vg.artikel_id = t.vater_id
            WHERE tn.status = 'gebucht' AND tn.erinnerung_gesendet_am IS NULL AND t.status = 'geplant'
              AND e.beginn > NOW()
            HAVING tage IS NOT NULL AND beginn <= DATE_ADD(NOW(), INTERVAL tage DAY)
            ORDER BY e.beginn, tn.id
        ");
        $st->execute(['std' => $standardTage]);
        return $st->fetchAll();
    }

    /** @param int[] $ids  @param string $spalte zusage_gesendet_am|erinnerung_gesendet_am|absage_gesendet_am */
    public function markiereGesendet(array $ids, string $spalte, ?string $wert = 'NOW'): void
    {
        if (!$ids || !in_array($spalte, ['zusage_gesendet_am', 'erinnerung_gesendet_am', 'absage_gesendet_am'], true)) return;
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $ph  = implode(',', array_fill(0, count($ids), '?'));
        $set = $wert === null ? 'NULL' : 'NOW()';
        $this->db->prepare("UPDATE workshop_teilnehmer SET $spalte = $set WHERE id IN ($ph)")->execute($ids);
    }

    /** Auftrag für die Mail (Kundenadresse aus dem eingefrorenen Snapshot, Shop für den Absender) */
    public function findAuftragFuerMail(int $id): array|false
    {
        $st = $this->db->prepare("SELECT * FROM auftraege WHERE id = :id");
        $st->execute(['id' => $id]);
        return $st->fetch();
    }

    public function findBonKunde(int $bonId): ?int
    {
        $st = $this->db->prepare("SELECT kunden_id FROM kassen_bons WHERE id = :id");
        $st->execute(['id' => $bonId]);
        $k = $st->fetchColumn();
        return $k ? (int) $k : null;
    }

    // ── Stornogebühr (Schritt 3b, Migration 278) ─────────────────────────────

    /** Bezahlter Preis eines Platzes (brutto, nach Rabatt) aus Auftrags- bzw. Bonposition; null = ohne Beleg */
    public function preisJePlatz(array $tn): ?float
    {
        if (!empty($tn['auftrag_position_id'])) {
            $st = $this->db->prepare("SELECT einzelpreis_netto, steuer_prozent, rabatt_prozent FROM auftrag_positionen WHERE id = :id");
            $st->execute(['id' => $tn['auftrag_position_id']]);
            $p = $st->fetch();
            if ($p) return round((float) $p['einzelpreis_netto'] * (1 + (float) $p['steuer_prozent'] / 100) * (1 - (float) $p['rabatt_prozent'] / 100), 2);
        }
        if (!empty($tn['bon_position_id'])) {
            $st = $this->db->prepare("SELECT einzelpreis_brutto, rabatt_prozent FROM kassen_bon_positionen WHERE id = :id");
            $st->execute(['id' => $tn['bon_position_id']]);
            $p = $st->fetch();
            if ($p) return round((float) $p['einzelpreis_brutto'] * (1 - (float) $p['rabatt_prozent'] / 100), 2);
        }
        return null;
    }

    public function setzeStornoGebuehr(int $id, ?float $vorschlag, ?float $gebuehr, ?string $kulanzGrund): void
    {
        $this->db->prepare("UPDATE workshop_teilnehmer SET storno_gebuehr_vorschlag = :v, storno_gebuehr = :g, storno_kulanz_grund = :k WHERE id = :id")
                 ->execute(['v' => $vorschlag, 'g' => $gebuehr, 'k' => $kulanzGrund, 'id' => $id]);
    }
}
