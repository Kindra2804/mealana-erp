<?php

require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/NadelstaerkeService.php';

/**
 * MerkmalService – Merkmale eines Artikels speichern, an die Kinder vererben, Werte zusammenführen
 * (Migration 233, Jacky 2026-11-12).
 *
 * Regeln:
 * - Ein Vater gibt seine Merkmale beim Speichern an alle Kinder weiter (wie Kategorien).
 *   Kinder dürfen abweichen, wenn man sie einzeln speichert -- der nächste Vater-Speichervorgang
 *   überschreibt das aber wieder.
 * - "Lauflänge je 100 g" und "Maschenprobe/10 cm" (Filter) werden nicht von Hand gepflegt, sondern aus
 *   "Gewicht/Länge" bzw. "Maschenprobe" abgeleitet (siehe bereicheAbleiten()).
 * - Werte zusammenführen: alle Artikel des Quellwerts bekommen den Zielwert, der Quellwert
 *   wird gelöscht (für Schreibvarianten wie "Acryl" / "Polyacryl").
 *
 * Merkmale werden im Code immer über ihren slug angesprochen, nie über die ID.
 */
class MerkmalService
{
    /** m je 100 g -> Schlüssel des Bereichs-Werts (merkmal_werte.symbol) */
    private const LAUFLAENGE_BEREICHE = [150 => 'lb_150', 250 => 'lb_250', 350 => 'lb_350', 450 => 'lb_450'];
    /** Maschen je 10 cm -> Schlüssel (klassische Abstufung, unabhängig von der Drops-Garngruppe) */
    private const MASCHEN_BEREICHE = [10 => 'mp_10', 16 => 'mp_16', 20 => 'mp_20', 25 => 'mp_25', 30 => 'mp_30'];

    private PDO $db;
    private array $idCache = [];
    private ?NadelstaerkeService $nadelstaerke = null;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** merkmale.id zu einem slug (null, wenn es das Merkmal nicht gibt) */
    public function merkmalId(string $slug): ?int
    {
        if (!array_key_exists($slug, $this->idCache)) {
            $st = $this->db->prepare("SELECT id FROM merkmale WHERE slug = ? AND aktiv = 1 LIMIT 1");
            $st->execute([$slug]);
            $this->idCache[$slug] = ($id = $st->fetchColumn()) ? (int) $id : null;
        }
        return $this->idCache[$slug];
    }

    /** Wert-ID für einen Text; legt ihn an, wenn es ihn noch nicht gibt (Vergleich ohne Groß/klein). */
    public function wertIdFindenOderAnlegen(int $merkmalId, string $wert): int
    {
        $wert = trim($wert);
        $st = $this->db->prepare("SELECT id FROM merkmal_werte WHERE merkmal_id = ? AND wert = ? LIMIT 1");
        $st->execute([$merkmalId, $wert]);
        if ($id = $st->fetchColumn()) return (int) $id;

        $st = $this->db->prepare("SELECT COALESCE(MAX(sort_order), 0) + 10 FROM merkmal_werte WHERE merkmal_id = ?");
        $st->execute([$merkmalId]);
        $this->db->prepare("INSERT INTO merkmal_werte (merkmal_id, wert, sort_order) VALUES (?, ?, ?)")
                 ->execute([$merkmalId, $wert, (int) $st->fetchColumn()]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Alle Merkmale eines Artikels ersetzen (Artikel-Detail, Tab Merkmale).
     * @param array $merkmale merkmal_id => [wert_id, ...]
     * @return int Anzahl Kinder, an die vererbt wurde
     */
    public function speichern(int $artikelId, array $merkmale): int
    {
        $eigeneTx = !$this->db->inTransaction();
        if ($eigeneTx) $this->db->beginTransaction();
        try {
            $this->ersetzen($artikelId, $merkmale);
            $this->bereicheAbleiten($artikelId);
            $kinder = $this->anKinderVererben($artikelId);
            if ($eigeneTx) $this->db->commit();
            return $kinder;
        } catch (Throwable $e) {
            if ($eigeneTx) $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Setzt die Werte EINES Merkmals (slug) bei einem Artikel -- andere Merkmale bleiben unberührt.
     * Für den Import. Leere Liste = Merkmal beim Artikel entfernen.
     * @param string[] $werte Texte
     */
    public function setzeMerkmal(int $artikelId, string $slug, array $werte): void
    {
        $mid = $this->merkmalId($slug);
        if (!$mid) throw new RuntimeException("Merkmal '$slug' fehlt -- Migration 233 eingespielt?");
        $this->db->prepare("DELETE FROM artikel_merkmale WHERE artikel_id = ? AND merkmal_id = ?")->execute([$artikelId, $mid]);
        $ins = $this->db->prepare("INSERT IGNORE INTO artikel_merkmale (artikel_id, merkmal_id, merkmal_wert_id) VALUES (?, ?, ?)");
        foreach (array_unique($werte) as $w) {
            if (trim($w) === '') continue;
            $ins->execute([$artikelId, $mid, $this->wertIdFindenOderAnlegen($mid, $w)]);
        }
    }

    /** Fügt einen Wert hinzu, ohne die übrigen Werte des Merkmals zu entfernen (z.B. Auszeichnung BIO). */
    public function wertHinzufuegen(int $artikelId, string $slug, string $wert): void
    {
        $mid = $this->merkmalId($slug);
        if (!$mid) return;
        $this->db->prepare("INSERT IGNORE INTO artikel_merkmale (artikel_id, merkmal_id, merkmal_wert_id) VALUES (?, ?, ?)")
                 ->execute([$artikelId, $mid, $this->wertIdFindenOderAnlegen($mid, $wert)]);
    }

    /**
     * Setzt die Filter-Bereiche, die sich aus genauen Werten ergeben:
     *   "Lauflänge je 100 g" aus "Gewicht/Länge"   ("50 g = 125 m" -> 250 m -> "151–250 m")
     *   "Maschenprobe/10 cm" aus "Maschenprobe"     ("10 x 10 cm = 21 M x 28 R" -> 21 M -> "21–25 M")
     * Nur wenn der genaue Wert lesbar ist -- sonst bleibt ein von Hand gesetzter Bereich stehen.
     */
    public function bereicheAbleiten(int $artikelId): void
    {
        $this->bereichSetzen($artikelId, 'gewicht_laenge', 'lauflaenge_bereich',
            self::meterJe100g(...), self::LAUFLAENGE_BEREICHE, 'lb_mehr');
        $this->bereichSetzen($artikelId, 'maschenprobe', 'maschenprobe_10cm',
            self::maschenJe10cm(...), self::MASCHEN_BEREICHE, 'mp_mehr');
        // Filter „Nadelstärke (Garn)“: „2,5-3,5“ -> 2,5 / 3 / 3,5 mm (Migration 271)
        $this->nadelstaerke ??= new NadelstaerkeService();
        $this->nadelstaerke->setzeGarn($artikelId);
    }

    private function bereichSetzen(int $artikelId, string $quellSlug, string $zielSlug, callable $zahl, array $bereiche, string $sonst): void
    {
        $zielId  = $this->merkmalId($zielSlug);
        $quellId = $this->merkmalId($quellSlug);
        if (!$zielId || !$quellId) return;

        $st = $this->db->prepare("SELECT w.wert FROM artikel_merkmale am JOIN merkmal_werte w ON w.id = am.merkmal_wert_id
                                  WHERE am.artikel_id = ? AND am.merkmal_id = ? LIMIT 1");
        $st->execute([$artikelId, $quellId]);
        $wert = $zahl((string) $st->fetchColumn());
        if ($wert === null) return;

        $symbol = $sonst;
        foreach ($bereiche as $bis => $s) {
            if ($wert <= $bis) { $symbol = $s; break; }
        }
        $st = $this->db->prepare("SELECT id FROM merkmal_werte WHERE merkmal_id = ? AND symbol = ? LIMIT 1");
        $st->execute([$zielId, $symbol]);
        $wid = $st->fetchColumn();
        if (!$wid) return;
        $this->db->prepare("DELETE FROM artikel_merkmale WHERE artikel_id = ? AND merkmal_id = ?")->execute([$artikelId, $zielId]);
        $this->db->prepare("INSERT IGNORE INTO artikel_merkmale (artikel_id, merkmal_id, merkmal_wert_id) VALUES (?, ?, ?)")
                 ->execute([$artikelId, $zielId, $wid]);
    }

    /** "10 x 10 cm = 21 M x 28 R" -> 21 (Maschen je 10 cm), null wenn nicht lesbar */
    public static function maschenJe10cm(string $text): ?float
    {
        return preg_match('/=\s*([\d.,]+)\s*M\b/u', $text, $t) ? (float) str_replace(',', '.', $t[1]) : null;
    }

    /** "50 g = 125 m" -> 250.0 (Meter je 100 g), null wenn nicht lesbar */
    public static function meterJe100g(string $text): ?float
    {
        if (!preg_match('/([\d.,]+)\s*g\s*=\s*([\d.,]+)\s*m/iu', $text, $t)) return null;
        $g = (float) str_replace(',', '.', $t[1]);
        $m = (float) str_replace(',', '.', $t[2]);
        return $g > 0 ? round($m * 100 / $g, 1) : null;
    }

    /** Merkmale, die zur einzelnen Farbe gehören und nie vom Vater vererbt werden (Farbfamilie, Migration 269) */
    public const NUR_KIND = ['farbfamilie', 'nadel_nadel'];   // nadel_nadel sitzt am Nadel-Vater (Migr. 271)

    /** @return int[] */
    private function nurKindMerkmalIds(): array
    {
        $ph = implode(',', array_fill(0, count(self::NUR_KIND), '?'));
        $st = $this->db->prepare("SELECT id FROM merkmale WHERE slug IN ($ph)");
        $st->execute(self::NUR_KIND);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Hat der Artikel bei diesem Merkmal (slug) schon mindestens einen Wert? */
    public function hatMerkmal(int $artikelId, string $slug): bool
    {
        $st = $this->db->prepare("SELECT 1 FROM artikel_merkmale am JOIN merkmale m ON m.id = am.merkmal_id
                                  WHERE am.artikel_id = ? AND m.slug = ? LIMIT 1");
        $st->execute([$artikelId, $slug]);
        return (bool) $st->fetchColumn();
    }

    /**
     * Gibt den Kindern die Merkmale des Vaters, die ihnen noch ganz fehlen (je Merkmal).
     * Anders als anKinderVererben(): Vorhandene Werte der Kinder bleiben unangetastet.
     * @return int Anzahl eingefügter Zuordnungen
     */
    public function fehlendeAnKinder(int $vaterId): int
    {
        $eigen = implode(',', $this->nurKindMerkmalIds()) ?: '0';
        $st = $this->db->prepare("
            INSERT IGNORE INTO artikel_merkmale (artikel_id, merkmal_id, merkmal_wert_id)
            SELECT k.id, am.merkmal_id, am.merkmal_wert_id
            FROM artikel k
            JOIN artikel_merkmale am ON am.artikel_id = k.vaterartikel_id
            WHERE k.vaterartikel_id = ? AND am.merkmal_id NOT IN ($eigen)
              AND NOT EXISTS (SELECT 1 FROM artikel_merkmale x WHERE x.artikel_id = k.id AND x.merkmal_id = am.merkmal_id)");
        $st->execute([$vaterId]);
        return $st->rowCount();
    }

    /** Kopiert alle Merkmale eines Vaters 1:1 auf seine Kinder. Liefert die Anzahl Kinder. */
    public function anKinderVererben(int $vaterId): int
    {
        $st = $this->db->prepare("SELECT id FROM artikel WHERE vaterartikel_id = ?");
        $st->execute([$vaterId]);
        $kinder = $st->fetchAll(PDO::FETCH_COLUMN);
        if (!$kinder) return 0;

        $in = implode(',', array_map('intval', $kinder));
        // Merkmale je Farbe (Farbfamilie) bleiben beim Kind und kommen nicht vom Vater
        $eigen = implode(',', $this->nurKindMerkmalIds()) ?: '0';
        $this->db->exec("DELETE FROM artikel_merkmale WHERE artikel_id IN ($in) AND merkmal_id NOT IN ($eigen)");
        $this->db->prepare("
            INSERT INTO artikel_merkmale (artikel_id, merkmal_id, merkmal_wert_id)
            SELECT k.id, am.merkmal_id, am.merkmal_wert_id
            FROM artikel_merkmale am JOIN artikel k ON k.vaterartikel_id = am.artikel_id
            WHERE am.artikel_id = ? AND am.merkmal_id NOT IN ($eigen)")->execute([$vaterId]);
        return count($kinder);
    }

    /**
     * Quellwert in Zielwert aufgehen lassen (gleiches Merkmal). Liefert die Anzahl umgestellter Artikel.
     */
    public function zusammenfuehren(int $quellWertId, int $zielWertId): int
    {
        if ($quellWertId === $zielWertId) throw new InvalidArgumentException('Quelle und Ziel sind derselbe Wert.');
        $st = $this->db->prepare("SELECT id, merkmal_id FROM merkmal_werte WHERE id IN (?, ?)");
        $st->execute([$quellWertId, $zielWertId]);
        $werte = $st->fetchAll(PDO::FETCH_KEY_PAIR);
        if (count($werte) !== 2) throw new InvalidArgumentException('Wert nicht gefunden.');
        if ($werte[$quellWertId] !== $werte[$zielWertId]) throw new InvalidArgumentException('Nur Werte desselben Merkmals lassen sich zusammenführen.');

        $eigeneTx = !$this->db->inTransaction();
        if ($eigeneTx) $this->db->beginTransaction();
        try {
            // Artikel, die schon beide Werte haben, behalten nur den Zielwert (UNIQUE artikel_id+wert)
            $n = $this->db->prepare("UPDATE IGNORE artikel_merkmale SET merkmal_wert_id = ? WHERE merkmal_wert_id = ?");
            $n->execute([$zielWertId, $quellWertId]);
            $anzahl = $n->rowCount();
            $this->db->prepare("DELETE FROM artikel_merkmale WHERE merkmal_wert_id = ?")->execute([$quellWertId]);
            $this->db->prepare("DELETE FROM merkmal_werte WHERE id = ?")->execute([$quellWertId]);
            if ($eigeneTx) $this->db->commit();
            return $anzahl;
        } catch (Throwable $e) {
            if ($eigeneTx) $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Massenaktion "Merkmal setzen" (Artikelliste): ein Merkmal bei vielen Artikeln auf einmal.
     * Ein Vater nimmt seine Farben mit (nur dieses Merkmal, die übrigen bleiben unberührt).
     * @param string $modus ersetzen | hinzufuegen | entfernen (entfernen ohne Werte = Merkmal ganz weg)
     * @return array ['artikel' => Anzahl gewählte, 'gesamt' => inkl. Farben]
     */
    public function massenSetzen(array $artikelIds, int $merkmalId, array $wertIds, string $modus): array
    {
        if (!in_array($modus, ['ersetzen', 'hinzufuegen', 'entfernen'], true)) throw new InvalidArgumentException('Unbekannte Aktion.');
        $st = $this->db->prepare("SELECT slug, mehrfach_auswahl FROM merkmale WHERE id = ? AND aktiv = 1");
        $st->execute([$merkmalId]);
        $merkmal = $st->fetch(PDO::FETCH_ASSOC);
        if (!$merkmal) throw new InvalidArgumentException('Merkmal nicht gefunden.');

        $wertIds = array_values(array_unique(array_filter(array_map('intval', $wertIds))));
        if ($wertIds) {
            $in = implode(',', $wertIds);
            $passend = (int) $this->db->query("SELECT COUNT(*) FROM merkmal_werte WHERE merkmal_id = $merkmalId AND id IN ($in)")->fetchColumn();
            if ($passend !== count($wertIds)) throw new InvalidArgumentException('Werte passen nicht zum Merkmal.');
        }
        if ($modus !== 'entfernen' && !$wertIds) throw new InvalidArgumentException('Bitte mindestens einen Wert wählen.');
        if (!$merkmal['mehrfach_auswahl']) {
            if (count($wertIds) > 1) throw new InvalidArgumentException('Bei diesem Merkmal ist nur ein Wert erlaubt.');
            if ($modus === 'hinzufuegen') $modus = 'ersetzen';
        }

        // Gewählte Artikel + Farben der gewählten Väter
        $ids = array_values(array_unique(array_filter(array_map('intval', $artikelIds))));
        if (!$ids) throw new InvalidArgumentException('Keine Artikel gewählt.');
        $in = implode(',', $ids);
        $ziele = $this->db->query("SELECT id FROM artikel WHERE id IN ($in) OR vaterartikel_id IN ($in)")->fetchAll(PDO::FETCH_COLUMN);
        $zielIn = implode(',', array_map('intval', $ziele));

        $eigeneTx = !$this->db->inTransaction();
        if ($eigeneTx) $this->db->beginTransaction();
        try {
            if ($modus === 'ersetzen' || ($modus === 'entfernen' && !$wertIds)) {
                $this->db->exec("DELETE FROM artikel_merkmale WHERE merkmal_id = $merkmalId AND artikel_id IN ($zielIn)");
            } elseif ($modus === 'entfernen') {
                $this->db->exec("DELETE FROM artikel_merkmale WHERE merkmal_id = $merkmalId AND artikel_id IN ($zielIn)
                                 AND merkmal_wert_id IN (" . implode(',', $wertIds) . ")");
            }
            if ($modus !== 'entfernen') {
                $ins = $this->db->prepare("INSERT IGNORE INTO artikel_merkmale (artikel_id, merkmal_id, merkmal_wert_id) VALUES (?, ?, ?)");
                foreach ($ziele as $a) foreach ($wertIds as $w) $ins->execute([(int) $a, $merkmalId, $w]);
            }
            if (in_array($merkmal['slug'], ['gewicht_laenge', 'maschenprobe', 'nadelstaerke'], true)) {
                foreach ($ziele as $a) $this->bereicheAbleiten((int) $a);
            }
            if ($eigeneTx) $this->db->commit();
        } catch (Throwable $e) {
            if ($eigeneTx) $this->db->rollBack();
            throw $e;
        }
        return ['artikel' => count($ids), 'gesamt' => count($ziele)];
    }

    /** Wie viele Artikel nutzen die Werte eines Merkmals? wert_id => Anzahl */
    public function nutzung(): array
    {
        return $this->db->query("SELECT merkmal_wert_id, COUNT(*) FROM artikel_merkmale GROUP BY merkmal_wert_id")
                        ->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    private function ersetzen(int $artikelId, array $merkmale): void
    {
        $this->db->prepare("DELETE FROM artikel_merkmale WHERE artikel_id = ?")->execute([$artikelId]);
        $ins = $this->db->prepare("INSERT IGNORE INTO artikel_merkmale (artikel_id, merkmal_id, merkmal_wert_id) VALUES (?, ?, ?)");
        foreach ($merkmale as $merkmalId => $wertIds) {
            foreach ((array) $wertIds as $wertId) {
                $ins->execute([$artikelId, (int) $merkmalId, (int) $wertId]);
            }
        }
    }
}
