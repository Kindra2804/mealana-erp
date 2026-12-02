<?php
/**
 * Filter-Merkmale „Nadelstärke (Garn)“ (nadel_garn) und „Nadelstärke (Nadel)“ (nadel_nadel) setzen – Migration 271.
 * Erkennung der Zahlen in Nadelstaerke.php.
 *
 *   setzeGarn($id)  – aus den Werten des Merkmals „Nadelstärke“ des Artikels (Aufruf: MerkmalService::bereicheAbleiten)
 *   setzeNadel($id) – Nadel-Vater: aus den Stärke-Achswerten seiner Varianten; Einzelnadel: aus dem Namen
 *                     (Aufruf: ArtikelService::kopiereVaterRelationenZuKindern, scripts/nadelstaerken_setzen.php)
 * Ist etwas erkennbar, ersetzt das den bisherigen Filterwert. Ist NICHTS erkennbar (keine Nadelstärke, Set, Zubehör),
 * bleibt ein von Hand gesetzter Wert stehen (Sonderfälle im Tab Merkmale, Jacky 2026-12-02).
 */
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/Nadelstaerke.php';

class NadelstaerkeService
{
    /** Achsen, in denen bei Nadeln die Stärke steht (varianten_achsen.name) */
    public const NADEL_ACHSEN = ['Stärke', 'Nadelstärke', 'Größe', 'Größen', 'Farbe/Stärke'];

    private PDO $db;
    private array $merkmalIds = [];   // slug => id|null
    private array $wertIds = [];      // slug|symbol => id

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function aktiv(): bool
    {
        return $this->merkmalId('nadel_garn') !== null && $this->merkmalId('nadel_nadel') !== null;
    }

    /** @return float[] gesetzte Stärken */
    public function setzeGarn(int $artikelId): array
    {
        if (!$this->merkmalId('nadel_garn')) return [];
        $st = $this->db->prepare("SELECT w.wert FROM artikel_merkmale am JOIN merkmale m ON m.id = am.merkmal_id AND m.slug = 'nadelstaerke'
                                  JOIN merkmal_werte w ON w.id = am.merkmal_wert_id WHERE am.artikel_id = ?");
        $st->execute([$artikelId]);
        $mm = [];
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $w) foreach (Nadelstaerke::ausGarnWert((string) $w) as $x) $mm[(string) $x] = $x;
        if (!$mm) return [];   // nichts erkennbar -> Handwert bleibt
        $this->ersetze($artikelId, 'nadel_garn', array_values($mm));
        return array_values($mm);
    }

    /** @return float[] gesetzte Stärken */
    public function setzeNadel(int $artikelId): array
    {
        if (!$this->merkmalId('nadel_nadel')) return [];
        $ph = implode(',', array_fill(0, count(self::NADEL_ACHSEN), '?'));
        $st = $this->db->prepare("
            SELECT DISTINCT w.wert FROM varianten_achse_werte w
            JOIN varianten_achsen ac ON ac.id = w.achse_id AND ac.name IN ($ph)
            WHERE w.artikel_id = ? AND EXISTS (SELECT 1 FROM varianten_kombination_werte kw
                JOIN artikel k ON k.id = kw.kombination_id AND k.aktiv = 1 WHERE kw.wert_id = w.id)");
        $st->execute(array_merge(self::NADEL_ACHSEN, [$artikelId]));
        $mm = [];
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $w) foreach (Nadelstaerke::ausNadelWert((string) $w) as $x) $mm[(string) $x] = $x;
        if (!$mm) {
            $n = $this->db->prepare("SELECT name FROM artikel WHERE id = ? AND ist_vater = 0");
            $n->execute([$artikelId]);
            foreach (Nadelstaerke::ausNadelName((string) $n->fetchColumn()) as $x) $mm[(string) $x] = $x;
        }
        if (!$mm) return [];   // nichts erkennbar -> Handwert bleibt
        ksort($mm, SORT_NUMERIC);
        $this->ersetze($artikelId, 'nadel_nadel', array_values($mm));
        return array_values($mm);
    }

    /** Ist der Artikel eine Nadel (Artikeltyp NADEL)? */
    public function istNadel(int $artikelId): bool
    {
        $st = $this->db->prepare("SELECT 1 FROM artikel a JOIN artikel_typen t ON t.id = a.artikeltyp_id AND t.code = 'NADEL' WHERE a.id = ?");
        $st->execute([$artikelId]);
        return (bool) $st->fetchColumn();
    }

    private function ersetze(int $artikelId, string $slug, array $mm): void
    {
        $mid = $this->merkmalId($slug);
        $this->db->prepare("DELETE FROM artikel_merkmale WHERE artikel_id = ? AND merkmal_id = ?")->execute([$artikelId, $mid]);
        $ins = $this->db->prepare("INSERT IGNORE INTO artikel_merkmale (artikel_id, merkmal_id, merkmal_wert_id) VALUES (?, ?, ?)");
        foreach ($mm as $x) $ins->execute([$artikelId, $mid, $this->wertId($slug, (float) $x)]);
    }

    private function merkmalId(string $slug): ?int
    {
        if (!array_key_exists($slug, $this->merkmalIds)) {
            $st = $this->db->prepare("SELECT id FROM merkmale WHERE slug = ? AND aktiv = 1");
            $st->execute([$slug]);
            $id = $st->fetchColumn();
            $this->merkmalIds[$slug] = $id ? (int) $id : null;
        }
        return $this->merkmalIds[$slug];
    }

    /** Wert „3,5 mm“ (Symbol ns_0350) finden oder anlegen – Sortierung = mm × 100 */
    private function wertId(string $slug, float $mm): int
    {
        $symbol = Nadelstaerke::symbol($mm);
        $key = $slug . '|' . $symbol;
        if (isset($this->wertIds[$key])) return $this->wertIds[$key];
        $mid = $this->merkmalId($slug);
        $st = $this->db->prepare("SELECT id FROM merkmal_werte WHERE merkmal_id = ? AND symbol = ? LIMIT 1");
        $st->execute([$mid, $symbol]);
        $id = $st->fetchColumn();
        if (!$id) {
            $this->db->prepare("INSERT INTO merkmal_werte (merkmal_id, wert, symbol, sort_order) VALUES (?, ?, ?, ?)")
                     ->execute([$mid, Nadelstaerke::text($mm), $symbol, (int) round($mm * 100)]);
            $id = $this->db->lastInsertId();
        }
        return $this->wertIds[$key] = (int) $id;
    }
}
