<?php
require_once __DIR__ . '/../../core/Database.php';

/** Stornoregeln + Stufen (Migration 278) – reiner DB-Zugriff */
class StornoregelRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function findAlle(bool $nurAktive = false): array
    {
        $regeln = $this->db->query("SELECT * FROM stornoregeln" . ($nurAktive ? " WHERE aktiv = 1" : "") . " ORDER BY aktiv DESC, name")->fetchAll();
        $stufen = [];
        foreach ($this->db->query("SELECT * FROM stornoregel_stufen ORDER BY regel_id, weniger_als_tage DESC")->fetchAll() as $s) {
            $stufen[(int) $s['regel_id']][] = $s;
        }
        foreach ($regeln as &$r) $r['stufen'] = $stufen[(int) $r['id']] ?? [];
        return $regeln;
    }

    public function find(int $id): array|false
    {
        $st = $this->db->prepare("SELECT * FROM stornoregeln WHERE id = :id");
        $st->execute(['id' => $id]);
        $r = $st->fetch();
        if (!$r) return false;
        $st = $this->db->prepare("SELECT * FROM stornoregel_stufen WHERE regel_id = :id ORDER BY weniger_als_tage DESC");
        $st->execute(['id' => $id]);
        $r['stufen'] = $st->fetchAll();
        return $r;
    }

    /** @param array<int,array{weniger_als_tage:int,prozent:float}> $stufen */
    public function speichern(?int $id, string $name, ?string $hinweis, bool $aktiv, array $stufen): int
    {
        $this->db->beginTransaction();
        try {
            if ($id) {
                $this->db->prepare("UPDATE stornoregeln SET name = :n, hinweis = :h, aktiv = :a WHERE id = :id")
                         ->execute(['n' => $name, 'h' => $hinweis, 'a' => (int) $aktiv, 'id' => $id]);
                $this->db->prepare("DELETE FROM stornoregel_stufen WHERE regel_id = :id")->execute(['id' => $id]);
            } else {
                $this->db->prepare("INSERT INTO stornoregeln (name, hinweis, aktiv) VALUES (:n, :h, :a)")
                         ->execute(['n' => $name, 'h' => $hinweis, 'a' => (int) $aktiv]);
                $id = (int) $this->db->lastInsertId();
            }
            $ins = $this->db->prepare("INSERT INTO stornoregel_stufen (regel_id, weniger_als_tage, prozent) VALUES (:r, :t, :p)");
            foreach ($stufen as $s) $ins->execute(['r' => $id, 't' => $s['weniger_als_tage'], 'p' => $s['prozent']]);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
        return $id;
    }

    /** Wie oft verwendet (Workshop-Vorgaben + Termine) */
    public function inVerwendung(int $id): int
    {
        $st = $this->db->prepare("SELECT (SELECT COUNT(*) FROM workshop_vorgaben WHERE stornoregel_id = :a)
                                       + (SELECT COUNT(*) FROM workshop_termine WHERE stornoregel_id = :b)");
        $st->execute(['a' => $id, 'b' => $id]);
        return (int) $st->fetchColumn();
    }

    /** Workshops (Väter), bei denen die Regel am Workshop oder an einem Termin hängt – für die Shop-Markierung */
    public function vaeterMitRegel(int $id): array
    {
        $st = $this->db->prepare("SELECT artikel_id FROM workshop_vorgaben WHERE stornoregel_id = :a
                                  UNION SELECT vater_id FROM workshop_termine WHERE stornoregel_id = :b");
        $st->execute(['a' => $id, 'b' => $id]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    public function loeschen(int $id): void
    {
        $this->db->prepare("DELETE FROM stornoregeln WHERE id = :id")->execute(['id' => $id]);
    }
}
