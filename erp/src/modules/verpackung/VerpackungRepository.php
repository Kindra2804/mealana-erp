<?php
/**
 * Verpackungen (Migration 280) – reiner DB-Zugriff.
 * Verpackungen sind Artikel vom Typ VERPACKUNG (immer Systemartikel), Verbrauch am Packplatz
 * in verpackung_verbrauch, Verkauf an der Kasse (Sackerl) in den normalen Bon-Positionen.
 */
class VerpackungRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function typId(): int
    {
        return (int)$this->db->query("SELECT id FROM artikel_typen WHERE code = 'VERPACKUNG'")->fetchColumn();
    }

    /**
     * Alle Verpackungen mit Bestand (eigene Lager) und Verbrauch der letzten 90 Tage
     * (Packplatz + Kasse) – häufig verwendete zuerst.
     */
    public function findAlle(bool $nurAktive): array
    {
        $sql = "
            SELECT a.id, a.artikelnummer, a.name, a.aktiv, a.ara_material, a.gewicht_artikel, a.meldebestand,
                   COALESCE((SELECT SUM(lb.bestand) FROM lagerbestand lb JOIN lager l ON l.id = lb.lager_id
                             WHERE lb.artikel_id = a.id AND l.lager_beziehung = 'eigen' AND l.typ <> 'messe'), 0) AS bestand,
                   COALESCE((SELECT SUM(v.menge) FROM verpackung_verbrauch v
                             WHERE v.artikel_id = a.id AND v.erstellt_am >= CURDATE() - INTERVAL 90 DAY), 0)
                 + COALESCE((SELECT SUM(p.menge) FROM kassen_bon_positionen p JOIN kassen_bons b ON b.id = p.bon_id
                             WHERE p.artikel_id = a.id AND b.typ = 'verkauf' AND b.storniert = 0
                               AND b.erstellt_am >= CURDATE() - INTERVAL 90 DAY), 0) AS verbrauch_90
            FROM artikel a
            WHERE a.artikeltyp_id = :typ" . ($nurAktive ? " AND a.aktiv = 1" : "") . "
            ORDER BY a.aktiv DESC, verbrauch_90 DESC, a.name";
        $st = $this->db->prepare($sql);
        $st->execute(['typ' => $this->typId()]);
        return $st->fetchAll();
    }

    public function findById(int $id): array|false
    {
        $st = $this->db->prepare("SELECT * FROM artikel WHERE id = :id AND artikeltyp_id = :typ");
        $st->execute(['id' => $id, 'typ' => $this->typId()]);
        return $st->fetch();
    }

    public function artikelnummerVergeben(string $nr, ?int $ausserId): bool
    {
        $st = $this->db->prepare("SELECT COUNT(*) FROM artikel WHERE artikelnummer = :nr AND id <> :id");
        $st->execute(['nr' => $nr, 'id' => $ausserId ?? 0]);
        return (int)$st->fetchColumn() > 0;
    }

    /** Nächste freie Nummer VP-0001, VP-0002, … */
    public function naechsteNummer(): string
    {
        $max = (int)$this->db->query(
            "SELECT MAX(CAST(SUBSTRING(artikelnummer, 4) AS UNSIGNED)) FROM artikel WHERE artikelnummer REGEXP '^VP-[0-9]+$'"
        )->fetchColumn();
        return sprintf('VP-%04d', $max + 1);
    }

    public function insert(array $d): int
    {
        $steuer  = (int)$this->db->query("SELECT id FROM steuerklassen WHERE aktiv = 1 ORDER BY satz DESC LIMIT 1")->fetchColumn();
        $einheit = (int)$this->db->query("SELECT id FROM einheiten WHERE kuerzel = 'Stk' LIMIT 1")->fetchColumn();
        $st = $this->db->prepare("
            INSERT INTO artikel (artikelnummer, name, artikeltyp_id, steuerklasse_id, einheit_id, ist_systemartikel,
                                 aktiv, ara_material, gewicht_artikel, meldebestand, ist_vater, hat_eigenen_lagerstand)
            VALUES (:nr, :name, :typ, :steuer, :einheit, 1, 1, :material, :gewicht, :meldebestand, 0, 1)
        ");
        $st->execute([
            'nr' => $d['artikelnummer'], 'name' => $d['name'], 'typ' => $this->typId(),
            'steuer' => $steuer, 'einheit' => $einheit ?: 1,
            'material' => $d['ara_material'], 'gewicht' => $d['gewicht_artikel'], 'meldebestand' => $d['meldebestand'],
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function update(int $id, array $d): void
    {
        $this->db->prepare("
            UPDATE artikel SET artikelnummer = :nr, name = :name, ara_material = :material,
                   gewicht_artikel = :gewicht, meldebestand = :meldebestand, aktiv = :aktiv
            WHERE id = :id AND artikeltyp_id = :typ
        ")->execute([
            'nr' => $d['artikelnummer'], 'name' => $d['name'], 'material' => $d['ara_material'],
            'gewicht' => $d['gewicht_artikel'], 'meldebestand' => $d['meldebestand'], 'aktiv' => $d['aktiv'],
            'id' => $id, 'typ' => $this->typId(),
        ]);
    }

    /** Eigenes Lager mit dem meisten Bestand dieser Verpackung, sonst das erste eigene Lager. */
    public function lagerFuerAbgang(int $artikelId): int
    {
        $st = $this->db->prepare("
            SELECT l.id FROM lager l
            LEFT JOIN lagerbestand lb ON lb.lager_id = l.id AND lb.artikel_id = :a
            WHERE l.lager_beziehung = 'eigen' AND l.typ <> 'messe' AND COALESCE(l.aktiv, 1) = 1
            GROUP BY l.id
            ORDER BY COALESCE(SUM(lb.bestand), 0) DESC, l.id
            LIMIT 1
        ");
        $st->execute(['a' => $artikelId]);
        return (int)$st->fetchColumn() ?: 1;
    }

    public function insertVerbrauch(array $d): void
    {
        $this->db->prepare("
            INSERT INTO verpackung_verbrauch (artikel_id, menge, lager_id, auftrag_id, lieferung_id, gewicht_kg, ara_material, benutzer_id)
            VALUES (:artikel_id, :menge, :lager_id, :auftrag_id, :lieferung_id, :gewicht_kg, :ara_material, :benutzer_id)
        ")->execute($d);
    }

    /**
     * Verbrauch im Zeitraum je Verpackung: Packplatz (mit Gewicht/Material zum Zeitpunkt) und
     * Kasse (verkaufte Stück abzüglich Retouren, aktuelles Gewicht/Material).
     */
    public function verbrauchImZeitraum(string $von, string $bis): array
    {
        $st = $this->db->prepare("
            SELECT a.id, a.artikelnummer, a.name, x.quelle,
                   SUM(x.menge) AS menge,
                   SUM(x.menge * COALESCE(x.gewicht_kg, 0)) AS kg,
                   COALESCE(x.ara_material, '') AS ara_material
            FROM (
                SELECT v.artikel_id, 'packplatz' AS quelle, v.menge, v.gewicht_kg, v.ara_material
                FROM verpackung_verbrauch v
                WHERE v.erstellt_am >= :von1 AND v.erstellt_am < :bis1 + INTERVAL 1 DAY
                UNION ALL
                SELECT p.artikel_id, 'kasse', p.menge, a2.gewicht_artikel, a2.ara_material
                FROM kassen_bon_positionen p
                JOIN kassen_bons b ON b.id = p.bon_id
                JOIN artikel a2 ON a2.id = p.artikel_id
                WHERE a2.artikeltyp_id = :typ AND b.typ = 'verkauf' AND b.storniert = 0
                  AND COALESCE(b.handbeleg_datum, DATE(b.erstellt_am)) BETWEEN :von2 AND :bis2
            ) x
            JOIN artikel a ON a.id = x.artikel_id
            GROUP BY a.id, x.quelle, COALESCE(x.ara_material, '')
            ORDER BY a.name, x.quelle
        ");
        $st->execute(['von1' => $von, 'bis1' => $bis, 'von2' => $von, 'bis2' => $bis, 'typ' => $this->typId()]);
        return $st->fetchAll();
    }

    /** Verpackungen eines Auftrags (Anzeige im Auftrag). */
    public function verbrauchFuerAuftrag(int $auftragId): array
    {
        $st = $this->db->prepare("
            SELECT v.menge, v.erstellt_am, a.artikelnummer, a.name
            FROM verpackung_verbrauch v JOIN artikel a ON a.id = v.artikel_id
            WHERE v.auftrag_id = :id ORDER BY v.id
        ");
        $st->execute(['id' => $auftragId]);
        return $st->fetchAll();
    }
}
