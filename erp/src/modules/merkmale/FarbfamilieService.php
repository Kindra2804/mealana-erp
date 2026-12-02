<?php
/**
 * Merkmal „Farbfamilie“ (Migration 269) bei Farben (Kind-Artikeln) setzen – Erkennung in Farbfamilie.php.
 *
 * Woher der Farbname kommt:
 *   1. übergeben (Lang-Import: Spalte Farbe_DE)
 *   2. Wert der Farb-Achse des Kindes (Farbe, [Uni], [Mix], [Print] …), z. B. „0213 dunkelblau mélange“
 *   3. sonst Kindname ohne den Vaternamen („SNOW olive [Uni] (0006)“ -> „olive [Uni] (0006)“)
 *
 * Aufrufer: ArtikelService::kopiereVaterRelationenZuKindern() (alle neuen Varianten: Generator, JTL-, Lang-Import,
 * Varianten-Muster), LangImportService (Farbe_DE), scripts/farbfamilien_setzen.php (Bestand).
 * Von Hand gesetzte Farbfamilien bleiben, außer $ersetzen = true.
 */
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/Farbfamilie.php';

class FarbfamilieService
{
    /** Achsen, deren Werte Farben sind (varianten_achsen.name) */
    public const FARB_ACHSEN = ['Farbe', '[Uni]', '[Mix]', '[Print]', '[Long Print]', '[Recycled Denim]', 'Farben', 'Lederfarbe', 'Grundfarbe'];

    private PDO $db;
    private ?int $merkmalId = null;
    private ?array $wertIds = null;   // symbol => merkmal_werte.id

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** Gibt es das Merkmal (Migration 269 eingespielt)? */
    public function aktiv(): bool
    {
        $this->lade();
        return $this->merkmalId !== null && $this->wertIds;
    }

    /** Farbname eines Kind-Artikels (Achswert, sonst Name ohne Vatername), '' wenn keiner */
    public function farbname(int $artikelId): string
    {
        $ph = implode(',', array_fill(0, count(self::FARB_ACHSEN), '?'));
        $st = $this->db->prepare("
            SELECT GROUP_CONCAT(w.wert SEPARATOR ' / ')
            FROM varianten_kombination_werte kw
            JOIN varianten_achse_werte w ON w.id = kw.wert_id
            JOIN varianten_achsen ac     ON ac.id = w.achse_id
            WHERE kw.kombination_id = ? AND ac.name IN ($ph)");
        $st->execute(array_merge([$artikelId], self::FARB_ACHSEN));
        $wert = trim((string) $st->fetchColumn());
        if ($wert !== '') return $wert;

        // Andere Achse (Nadelstärke, Größe …) = keine Farbe; nur Kinder ganz ohne Achswert über den Namen
        $st = $this->db->prepare("SELECT 1 FROM varianten_kombination_werte WHERE kombination_id = ? LIMIT 1");
        $st->execute([$artikelId]);
        if ($st->fetchColumn()) return '';

        $st = $this->db->prepare("SELECT k.name AS kind, v.name AS vater FROM artikel k JOIN artikel v ON v.id = k.vaterartikel_id WHERE k.id = ?");
        $st->execute([$artikelId]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) return '';
        $kind = (string) $r['kind'];
        $vater = trim((string) $r['vater']);
        return ($vater !== '' && mb_stripos($kind, $vater) === 0) ? trim(mb_substr($kind, mb_strlen($vater))) : '';
    }

    /**
     * Setzt die Farbfamilie eines Artikels.
     * @return string[]|null erkannte Symbole; [] = nicht erkannt; null = nichts getan (schon gesetzt / Merkmal fehlt)
     */
    public function setze(int $artikelId, ?string $farbname = null, bool $ersetzen = false): ?array
    {
        if (!$this->aktiv()) return null;
        if (!$ersetzen && $this->hat($artikelId)) return null;
        $farbname ??= $this->farbname($artikelId);
        $symbole = Farbfamilie::erkenne($farbname);
        if (!$symbole) return [];

        $this->db->prepare("DELETE FROM artikel_merkmale WHERE artikel_id = ? AND merkmal_id = ?")->execute([$artikelId, $this->merkmalId]);
        $ins = $this->db->prepare("INSERT IGNORE INTO artikel_merkmale (artikel_id, merkmal_id, merkmal_wert_id) VALUES (?, ?, ?)");
        foreach ($symbole as $s) {
            if (isset($this->wertIds[$s])) $ins->execute([$artikelId, $this->merkmalId, $this->wertIds[$s]]);
        }
        return $symbole;
    }

    /** Hat der Artikel schon eine Farbfamilie? */
    public function hat(int $artikelId): bool
    {
        $this->lade();
        $st = $this->db->prepare("SELECT 1 FROM artikel_merkmale WHERE artikel_id = ? AND merkmal_id = ? LIMIT 1");
        $st->execute([$artikelId, (int) $this->merkmalId]);
        return (bool) $st->fetchColumn();
    }

    public function merkmalId(): ?int
    {
        $this->lade();
        return $this->merkmalId;
    }

    private function lade(): void
    {
        if ($this->wertIds !== null) return;
        $id = $this->db->query("SELECT id FROM merkmale WHERE slug = 'farbfamilie' AND aktiv = 1")->fetchColumn();
        $this->merkmalId = $id ? (int) $id : null;
        $this->wertIds = [];
        if ($this->merkmalId) {
            $st = $this->db->prepare("SELECT symbol, id FROM merkmal_werte WHERE merkmal_id = ? AND symbol IS NOT NULL");
            $st->execute([$this->merkmalId]);
            $this->wertIds = array_map('intval', $st->fetchAll(PDO::FETCH_KEY_PAIR));
        }
    }
}
