<?php
/**
 * Voraussichtliche Lieferzeit (Migration 282, Jacky 2026-12-09) – wie in JTL.
 *
 * Regeln (alles in Werktagen):
 *  - lagernd                       → Text des Kanals für Lagerware („2–4 Werktage“)
 *  - nicht lagernd, Überverkauf    → nach artikel.lieferzeit_modus (am Vater, gilt für alle Kinder):
 *      berechnet: Lieferzeit des Standard-Lieferanten + Bearbeitungszeit des Kanals,
 *                 ohne eingetragene Lieferanten-Lieferzeit → Ersatz-Lieferzeit des Kanals
 *      standard:  Ersatz-Lieferzeit des Kanals (Standard 14)
 *      manuell:   artikel.lieferzeit_text (nur eine Zahl = Werktage, sonst der Text wie eingegeben)
 *  - nicht lagernd ohne Überverkauf → null (ausverkauft, keine Lieferzeit)
 *  - Artikeltyp ohne Lager (Download, Workshop …) → keine Lieferzeit;
 *    „keine Lagerbestandsführung“ am Artikel (auf Bestellung gefertigt, z. B. Schilder) → immer die Nachbestell-Lieferzeit.
 *
 * Lieferanten-Lieferzeit: Artikel → Lieferanten (Zeile des Standard-Lieferanten, beim Kind sonst die des Vaters),
 * ist dort nichts eingetragen, die Standard-Lieferzeit beim Lieferanten selbst.
 */

require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/ShopSyncRepository.php';

class LieferzeitService
{
    public const MODI = ['berechnet' => 'berechnet', 'standard' => 'Standard (Ersatz-Lieferzeit)', 'manuell' => 'manuell'];

    private PDO $db;
    /** @var array<int,array> */
    private array $shopCache = [];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** Lieferzeit-Text für Shop/Beleg, null = keine Lieferzeit (ausverkauft ohne Überverkauf). */
    public function text(int $artikelId, ?int $shopId = null, ?bool $lagernd = null): ?string
    {
        return $this->ermittle($artikelId, $shopId, $lagernd)['text'];
    }

    /**
     * Wie text(), mit Begründung für die Anzeige im Artikel.
     * @return array{text: ?string, lagernd: bool, nachbestellt: ?string, quelle: string}
     *   nachbestellt = Lieferzeit, falls der Artikel nicht lagernd ist (unabhängig vom aktuellen Bestand)
     */
    public function ermittle(int $artikelId, ?int $shopId = null, ?bool $lagernd = null): array
    {
        $shop = $this->shop($shopId);
        $a = $this->artikel($artikelId);
        if (!$a) return ['text' => null, 'lagernd' => false, 'nachbestellt' => null, 'quelle' => ''];

        $info = (new ShopSyncRepository())->findBestandInfo($artikelId);
        [$nachbestellt, $quelle] = $this->nachbestellLieferzeit($a, $shop);
        // Ohne Lagerführung: Download/Dienstleistung (Typ) → keine Lieferzeit;
        // „keine Lagerbestandsführung“ am Artikel (auf Bestellung gefertigt, z. B. Schilder) → wie nachbestellt
        if (!$a['typ_lager']) return ['text' => null, 'lagernd' => true, 'nachbestellt' => null, 'quelle' => 'Artikeltyp ohne Lieferung'];
        if ($a['auf_bestellung']) return ['text' => $nachbestellt, 'lagernd' => false, 'nachbestellt' => $nachbestellt, 'quelle' => $quelle . ', auf Bestellung gefertigt'];
        if ($lagernd === null) {
            $lagernd = ((int)$info['gesamtbestand'] - (int)$info['reserviert']) > 0;
        }

        if ($lagernd) {
            $text = $shop['lieferzeit_lager_text'];
        } else {
            $text = $info['ueberverkauf_erlaubt'] ? $nachbestellt : null;
        }
        return ['text' => $text, 'lagernd' => $lagernd, 'nachbestellt' => $nachbestellt, 'quelle' => $quelle];
    }

    /** @return array{0: string, 1: string} [Text, Begründung] */
    private function nachbestellLieferzeit(array $a, array $shop): array
    {
        $modus = $a['modus'] ?: 'berechnet';
        if ($modus === 'manuell' && trim((string)$a['text']) !== '') {
            $t = trim($a['text']);
            return [ctype_digit($t) ? self::werktage((int)$t) : $t, 'von Hand eingetragen'];
        }
        $ersatz = (int)$shop['ersatz_lieferzeit_tage'];
        if ($modus === 'standard') {
            return [self::werktage($ersatz), 'Standard-Lieferzeit des Kanals'];
        }
        $lief = $this->lieferantenLieferzeit((int)$a['id'], $a['vaterartikel_id'] !== null ? (int)$a['vaterartikel_id'] : null);
        if ($lief === null) {
            return [self::werktage($ersatz), 'beim Lieferanten keine Lieferzeit eingetragen → Standard-Lieferzeit'];
        }
        $bearb = (int)$shop['bearbeitungszeit_tage'];
        return [self::werktage($lief['tage'] + $bearb), $lief['name'] . ' ' . $lief['tage'] . ' + Bearbeitung ' . $bearb];
    }

    public static function werktage(int $tage): string
    {
        return 'ca. ' . $tage . ' Werktag' . ($tage === 1 ? '' : 'e');
    }

    /** @return ?array{tage: int, name: string} */
    private function lieferantenLieferzeit(int $artikelId, ?int $vaterId): ?array
    {
        $st = $this->db->prepare("
            SELECT COALESCE(al.lieferzeit_tage, l.lieferzeit_tage) AS tage, l.name
            FROM artikel_lieferanten al
            JOIN lieferanten l ON l.id = al.lieferant_id
            WHERE al.artikel_id = ? AND COALESCE(al.aktiv, 1) = 1
            ORDER BY COALESCE(al.standard_lieferant, 0) DESC, al.id
            LIMIT 1");
        foreach ($vaterId ? [$artikelId, $vaterId] : [$artikelId] as $id) {
            $st->execute([$id]);
            $z = $st->fetch(PDO::FETCH_ASSOC);
            if ($z && (int)$z['tage'] > 0) return ['tage' => (int)$z['tage'], 'name' => (string)$z['name']];   // sonst beim Vater nachsehen
        }
        return null;
    }

    /** Modus + Text kommen beim Kind vom Vater. */
    private function artikel(int $id): ?array
    {
        $st = $this->db->prepare("
            SELECT a.id, a.vaterartikel_id, at.hat_lagerstand AS typ_lager,
                   COALESCE(a.keine_lagerbestandsfuehrung, 0) AS auf_bestellung,
                   COALESCE(v.lieferzeit_modus, a.lieferzeit_modus) AS modus,
                   IF(v.id IS NULL, a.lieferzeit_text, v.lieferzeit_text) AS text
            FROM artikel a JOIN artikel_typen at ON at.id = a.artikeltyp_id
            LEFT JOIN artikel v ON v.id = a.vaterartikel_id
            WHERE a.id = ?");
        $st->execute([$id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Kanal-Einstellungen; ohne Kanal der Hauptshop (Kürzel leer), sonst die Standardwerte. */
    private function shop(?int $shopId): array
    {
        $key = $shopId ?? 0;
        if (!isset($this->shopCache[$key])) {
            $sql = "SELECT lieferzeit_lager_text, bearbeitungszeit_tage, ersatz_lieferzeit_tage FROM shops ";
            $st = $shopId
                ? $this->db->prepare($sql . "WHERE id = ?")
                : $this->db->prepare($sql . "ORDER BY (nr_kuerzel = '') DESC, id LIMIT 1");
            $st->execute($shopId ? [$shopId] : []);
            $this->shopCache[$key] = $st->fetch(PDO::FETCH_ASSOC)
                ?: ['lieferzeit_lager_text' => '2–4 Werktage', 'bearbeitungszeit_tage' => 4, 'ersatz_lieferzeit_tage' => 14];
        }
        return $this->shopCache[$key];
    }
}
