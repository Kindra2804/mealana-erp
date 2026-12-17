<?php

require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/KassenService.php';

/**
 * Artikelabfrage an der Kasse (2026-12-17, Wunsch Jacky).
 *
 * Kasse: Infos zu einem Artikel, ohne ihn auf den Bon zu legen – Bilder, Preis, Bestand im
 * Kassenlager (Hauptlager), reserviert, verkaufbar, Zuläufe (offene Lieferantenbestellungen),
 * lagernde Chargen mit Lagerplatz, Merkmale und die anderen Farben des Vaters.
 *
 * Kundenanzeige: fuerKundenanzeige() liefert nur, was die Kundin sehen soll (Bild Kind + Vater,
 * Merkmale, Preis, verkaufbare Menge) – keine Lieferanten, keine Chargen.
 * Bestand bewusst nur im Kassenlager (Jacky: „nur Hauptlager“), Partnerware aus ihrem Partnerlager.
 */
class ArtikelAbfrageService
{
    /** Automatisch abgeleitete Filter-Merkmale – würden nur doppelt dastehen */
    private const MERKMALE_AUSBLENDEN = ['lauflaenge_bereich', 'nadel_garn', 'nadel_nadel', 'maschenprobe_10cm', 'farbfamilie'];

    private PDO $db;
    private KassenService $kasse;

    public function __construct()
    {
        $this->db    = Database::getInstance();
        $this->kasse = new KassenService();
    }

    /** Alles für das Abfrage-Fenster an der Kasse. Null = Artikel unbekannt. */
    public function abfrage(int $artikelId, int $kassenLagerId): ?array
    {
        $a = $this->stamm($artikelId);
        if (!$a) return null;

        $lagerId = $this->kasse->lagerFuerArtikel($artikelId, $kassenLagerId);
        $vater   = $a['vaterartikel_id'] ? $this->stamm((int)$a['vaterartikel_id']) : null;

        $erg = [
            'id'              => (int)$a['id'],
            'artikelnummer'   => $a['artikelnummer'],
            'name'            => $a['name'],
            'ean'             => $a['ean'],
            'hersteller'      => $a['hersteller'],
            'ist_vater'       => (bool)$a['ist_vater'],
            'auslauf'         => (bool)$a['ist_auslaufartikel'],
            'ueberverkauf'    => (bool)$a['ueberverkauf_erlaubt'],
            'keine_bestandsfuehrung' => (bool)$a['keine_lagerbestandsfuehrung'],
            'stammplatz'      => $a['stammplatz'],
            'lager_name'      => $this->lagerName($lagerId),
            'partner_lager'   => $lagerId !== $kassenLagerId,
            'vater'           => $vater ? ['id' => (int)$vater['id'], 'name' => $vater['name'], 'artikelnummer' => $vater['artikelnummer']] : null,
            'bilder'          => $this->bilder($artikelId),
            'vater_bild'      => $vater ? ($this->bilder((int)$vater['id'])[0] ?? null) : null,
            'merkmale'        => $this->merkmale($artikelId) ?: ($vater ? $this->merkmale((int)$vater['id']) : []),
        ];

        if ($a['ist_vater']) {
            // Vater: Farben mit ihrem Bestand, Preis „ab“
            $erg['kinder'] = $this->kinder($artikelId, $kassenLagerId);
            $preise = array_filter(array_column($erg['kinder'], 'preis'), fn($p) => $p > 0);
            $erg['preis'] = $preise ? min($preise) : 0.0;
            $erg['preis_ab'] = count(array_unique($preise)) > 1;
            $erg['bestand'] = array_sum(array_column($erg['kinder'], 'bestand'));
            $erg['verkaufbar'] = array_sum(array_column($erg['kinder'], 'verkaufbar'));
            $erg['reserviert'] = array_sum(array_column($erg['kinder'], 'reserviert'));
            $erg['chargen'] = [];
            $erg['zulauf']  = $this->zulauf(array_column($erg['kinder'], 'id'));
            return $erg;
        }

        $preis = $this->kasse->mitEffektivPreis(['id' => $artikelId, 'brutto_vk' => $a['brutto_vk']]);
        $bestand    = $this->bestand($artikelId, $lagerId);
        $reserviert = $this->reserviert($artikelId, $lagerId);

        $erg += [
            'preis'        => (float)$preis['brutto_vk'],
            'preis_normal' => $preis['preis_reduziert'] ? (float)$preis['preis_normal'] : null,
            'preis_info'   => $preis['preis_info'] ?? null,
            'preis_ab'     => false,
            'bestand'      => $bestand,
            'reserviert'   => $reserviert,
            'verkaufbar'   => max(0, $bestand - $reserviert),
            'chargen'      => $this->chargen($artikelId, $lagerId),
            'zulauf'       => $this->zulauf([$artikelId]),
            'geschwister'  => $vater ? $this->kinder((int)$vater['id'], $kassenLagerId) : [],
        ];
        return $erg;
    }

    /**
     * Nur das, was die Kundin am Zweitbildschirm sieht. Wird beim Schreiben des Zustands
     * gebaut (KundenanzeigeService), nicht bei jedem Poll des Tablets.
     */
    public function fuerKundenanzeige(int $artikelId, int $kassenLagerId): ?array
    {
        $a = $this->abfrage($artikelId, $kassenLagerId);
        if (!$a) return null;
        return [
            'name'         => $a['name'],
            'vater_name'   => $a['vater']['name'] ?? null,
            'bild'         => $a['bilder'][0] ?? null,
            'vater_bild'   => $a['vater_bild'],
            'merkmale'     => $a['merkmale'],
            'preis'        => $a['preis'],
            'preis_normal' => $a['preis_normal'] ?? null,
            'preis_ab'     => $a['preis_ab'],
            'verkaufbar'   => $a['keine_bestandsfuehrung'] ? null : $a['verkaufbar'],
            'nachbestellbar' => $a['ueberverkauf'] && !$a['auslauf'],
        ];
    }

    // ── Bausteine ────────────────────────────────────────────────────────────

    private function stamm(int $id): ?array
    {
        $stmt = $this->db->prepare("
            SELECT a.id, a.artikelnummer, a.name, a.vaterartikel_id, a.ist_vater, a.ist_auslaufartikel,
                   a.ueberverkauf_erlaubt, a.keine_lagerbestandsfuehrung,
                   h.name AS hersteller,
                   IF(lp.id IS NULL, NULL, COALESCE(lp.bezeichnung, CONCAT_WS('-', lp.bereich, lp.regal, lp.fach))) AS stammplatz,
                   (SELECT ac.code FROM artikel_codes ac WHERE ac.artikel_id = a.id AND ac.typ = 'GTIN13' LIMIT 1) AS ean,
                   COALESCE((SELECT ap.brutto_vk FROM artikel_preise ap
                             JOIN kundengruppen kg ON kg.id = ap.kundengruppen_id AND kg.ist_standard = 1
                             WHERE ap.artikel_id = a.id
                               AND (ap.gueltig_ab IS NULL OR ap.gueltig_ab <= CURDATE())
                               AND (ap.gueltig_bis IS NULL OR ap.gueltig_bis >= CURDATE())
                             ORDER BY ap.gueltig_ab DESC LIMIT 1), 0) AS brutto_vk
            FROM artikel a
            LEFT JOIN hersteller h   ON h.id = a.hersteller_id
            LEFT JOIN lagerplaetze lp ON lp.id = a.stammplatz_id
            WHERE a.id = ?
        ");
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /** @return string[] Bild-URLs, Hauptbild zuerst */
    private function bilder(int $artikelId): array
    {
        $stmt = $this->db->prepare("SELECT dateiname FROM artikel_bilder WHERE artikel_id = ? ORDER BY position, id LIMIT 8");
        $stmt->execute([$artikelId]);
        return array_map(
            fn($d) => BASE_PATH . '/uploads/artikel/' . $artikelId . '/' . rawurlencode($d),
            $stmt->fetchAll(PDO::FETCH_COLUMN)
        );
    }

    /** @return array<int, array{name:string, werte:string}> */
    private function merkmale(int $artikelId): array
    {
        $platzhalter = implode(',', array_fill(0, count(self::MERKMALE_AUSBLENDEN), '?'));
        $stmt = $this->db->prepare("
            SELECT m.name, GROUP_CONCAT(mw.wert ORDER BY mw.sort_order, mw.wert SEPARATOR ', ') AS werte
            FROM artikel_merkmale am
            JOIN merkmale m       ON m.id = am.merkmal_id AND m.aktiv = 1
            JOIN merkmal_werte mw ON mw.id = am.merkmal_wert_id
            WHERE am.artikel_id = ? AND COALESCE(m.slug, '') NOT IN ($platzhalter)
            GROUP BY m.id, m.name, m.sort_order
            ORDER BY m.sort_order, m.name
        ");
        $stmt->execute(array_merge([$artikelId], self::MERKMALE_AUSBLENDEN));
        return $stmt->fetchAll();
    }

    private function bestand(int $artikelId, int $lagerId): float
    {
        $stmt = $this->db->prepare("SELECT COALESCE(SUM(bestand), 0) FROM lagerbestand WHERE artikel_id = ? AND lager_id = ?");
        $stmt->execute([$artikelId, $lagerId]);
        return (float)$stmt->fetchColumn();
    }

    private function reserviert(int $artikelId, int $lagerId): float
    {
        $stmt = $this->db->prepare("SELECT COALESCE(SUM(menge), 0) FROM reservierungen WHERE artikel_id = ? AND lager_id = ? AND status = 'offen'");
        $stmt->execute([$artikelId, $lagerId]);
        return (float)$stmt->fetchColumn();
    }

    /** Lagernde Chargen (Bestand > 0) mit ihren Lagerplätzen */
    private function chargen(int $artikelId, int $lagerId): array
    {
        $stmt = $this->db->prepare("
            SELECT lb.charge, lb.charge_status, lb.bestand,
                   GROUP_CONCAT(CONCAT(COALESCE(lp.bezeichnung, CONCAT_WS('-', lp.bereich, lp.regal, lp.fach)),
                                       ' (', FORMAT(lbl.menge, 0), ')') ORDER BY lp.sortierung SEPARATOR ', ') AS plaetze
            FROM lagerbestand lb
            LEFT JOIN lagerbestand_lagerplaetze lbl ON lbl.lagerbestand_id = lb.id AND lbl.menge > 0
            LEFT JOIN lagerplaetze lp ON lp.id = lbl.lagerplatz_id
            WHERE lb.artikel_id = ? AND lb.lager_id = ? AND lb.bestand > 0
            GROUP BY lb.id, lb.charge, lb.charge_status, lb.bestand
            ORDER BY lb.charge IS NULL, lb.erstellt_am
        ");
        $stmt->execute([$artikelId, $lagerId]);
        return array_map(fn($r) => [
            'charge'  => $r['charge'],
            'status'  => $r['charge_status'],
            'bestand' => (float)$r['bestand'],
            'plaetze' => $r['plaetze'],
        ], $stmt->fetchAll());
    }

    /** Offene Lieferantenbestellungen (bestellt, noch nicht eingegangen) */
    private function zulauf(array $artikelIds): array
    {
        $artikelIds = array_values(array_filter(array_map('intval', $artikelIds)));
        if (!$artikelIds) return [];
        $in = implode(',', array_fill(0, count($artikelIds), '?'));
        $stmt = $this->db->prepare("
            SELECT bp.artikel_id, a.name AS artikel, l.name AS lieferant, b.bestelldatum, b.erwartet_am,
                   COALESCE(NULLIF(bp.lieferzeit_text, ''), b.lieferzeit_text) AS lieferzeit,
                   bp.menge_bestellt - bp.menge_eingegangen AS offen
            FROM bestellung_positionen bp
            JOIN bestellungen b ON b.id = bp.bestellung_id
            JOIN artikel a      ON a.id = bp.artikel_id
            LEFT JOIN lieferanten l ON l.id = b.lieferant_id
            WHERE bp.artikel_id IN ($in)
              AND b.status IN ('offen', 'teilgeliefert')
              AND bp.gestrichen = 0
              AND bp.menge_bestellt > bp.menge_eingegangen
            ORDER BY b.erwartet_am IS NULL, b.erwartet_am, b.bestelldatum
            LIMIT 30
        ");
        $stmt->execute($artikelIds);
        return array_map(fn($r) => [
            'artikel'     => $r['artikel'],
            'lieferant'   => $r['lieferant'],
            'bestelldatum'=> $r['bestelldatum'],
            'erwartet_am' => $r['erwartet_am'],
            'lieferzeit'  => $r['lieferzeit'],
            'offen'       => (float)$r['offen'],
        ], $stmt->fetchAll());
    }

    /** Aktive Kinder eines Vaters mit Bestand im (Partner-)Lager, Preis und Hauptbild */
    private function kinder(int $vaterId, int $kassenLagerId): array
    {
        $lagerId = $this->kasse->lagerFuerArtikel($vaterId, $kassenLagerId);
        $stmt = $this->db->prepare("
            SELECT a.id, a.artikelnummer, a.name, a.ist_auslaufartikel, a.ueberverkauf_erlaubt,
                   COALESCE((SELECT SUM(lb.bestand) FROM lagerbestand lb WHERE lb.artikel_id = a.id AND lb.lager_id = :l1), 0) AS bestand,
                   COALESCE((SELECT SUM(r.menge) FROM reservierungen r WHERE r.artikel_id = a.id AND r.lager_id = :l2 AND r.status = 'offen'), 0) AS reserviert,
                   COALESCE((SELECT ap.brutto_vk FROM artikel_preise ap
                             JOIN kundengruppen kg ON kg.id = ap.kundengruppen_id AND kg.ist_standard = 1
                             WHERE ap.artikel_id = a.id
                               AND (ap.gueltig_ab IS NULL OR ap.gueltig_ab <= CURDATE())
                               AND (ap.gueltig_bis IS NULL OR ap.gueltig_bis >= CURDATE())
                             ORDER BY ap.gueltig_ab DESC LIMIT 1), 0) AS brutto_vk,
                   (SELECT ab.dateiname FROM artikel_bilder ab WHERE ab.artikel_id = a.id ORDER BY ab.position, ab.id LIMIT 1) AS bild
            FROM artikel a
            WHERE a.vaterartikel_id = :v AND a.aktiv = 1
            ORDER BY a.name
        ");
        $stmt->execute([':l1' => $lagerId, ':l2' => $lagerId, ':v' => $vaterId]);
        return array_map(function ($k) {
            $p = $this->kasse->mitEffektivPreis(['id' => (int)$k['id'], 'brutto_vk' => $k['brutto_vk']]);
            return [
                'id'            => (int)$k['id'],
                'artikelnummer' => $k['artikelnummer'],
                'name'          => $k['name'],
                'auslauf'       => (bool)$k['ist_auslaufartikel'],
                'ueberverkauf'  => (bool)$k['ueberverkauf_erlaubt'],
                'bestand'       => (float)$k['bestand'],
                'reserviert'    => (float)$k['reserviert'],
                'verkaufbar'    => max(0, (float)$k['bestand'] - (float)$k['reserviert']),
                'preis'         => (float)$p['brutto_vk'],
                'bild'          => $k['bild'] ? BASE_PATH . '/uploads/artikel/' . $k['id'] . '/' . rawurlencode($k['bild']) : null,
            ];
        }, $stmt->fetchAll());
    }

    private function lagerName(int $lagerId): string
    {
        $stmt = $this->db->prepare("SELECT name FROM lager WHERE id = ?");
        $stmt->execute([$lagerId]);
        return (string)$stmt->fetchColumn();
    }
}
