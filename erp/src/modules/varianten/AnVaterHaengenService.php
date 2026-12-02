<?php
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Logger.php';
require_once __DIR__ . '/VariantenRepository.php';
require_once __DIR__ . '/../artikel/ArtikelRepository.php';
require_once __DIR__ . '/../import/ArtikelBenennung.php';
require_once __DIR__ . '/../shop/ShopSyncRepository.php';

/**
 * „An Vater hängen“ (Jacky 2026-12-02): Ein Einzelartikel, der eigentlich eine Farbe eines Vaters ist
 * (aus JTL so übernommen oder versehentlich einzeln angelegt, z. B. LY-698-0096 neben dem Vater LY-698),
 * wird zum Kind dieses Vaters. Der Artikel bleibt DERSELBE (ID, Bestand, Chargen, Bilder, EAN, Preise,
 * Verkäufe, JTL-Nummer) – es ändern sich nur:
 *
 *  - vaterartikel_id → Vater
 *  - der Farbwert kommt beim Vater dazu (varianten_achse_werte) bzw. ein vorhandener, noch unbenutzter
 *    Wert mit derselben Farbnummer wird genommen; Verknüpfung über varianten_kombination_werte
 *  - Artikelnummer + Name nach dem Schema (ArtikelBenennung, wie der Generator im Tab Varianten)
 *  - Shops: War der Artikel als eigenes Produkt im Woo-Shop, wird dieses dort gelöscht; er kommt als
 *    Farbe des Vaters wieder (Zuordnung = aktive Shops des Vaters, Vater wird neu synchronisiert).
 *
 * Nur Väter mit EINER Variantendimension (Farbe, auch mit Unter-Achsen [Uni]/[Mix], oder eine andere
 * einzelne Achse). Väter mit z. B. Länge + Stärke werden abgelehnt.
 *
 * Seite: artikel/an_vater_haengen.php (Artikelliste → Massenaktion „🔗 An Vater hängen“).
 */
class AnVaterHaengenService
{
    private PDO $db;
    private VariantenRepository $repo;
    private ArtikelRepository $artikelRepo;

    public function __construct()
    {
        $this->db          = Database::getInstance();
        $this->repo        = new VariantenRepository();
        $this->artikelRepo = new ArtikelRepository();
    }

    /**
     * Probelauf, ändert nichts.
     * @param int[] $ids
     * @param array $vorgaben [artikel_id => ['vater_nr' => ?, 'achse_id' => ?, 'wert' => ?]] (Änderungen aus der Vorschau)
     */
    public function vorschau(array $ids, array $vorgaben = []): array
    {
        $zeilen = [];
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            if ($id <= 0) continue;
            $zeilen[] = $this->plane($id, $vorgaben[$id] ?? []);
        }
        // Dieselbe neue Nummer zweimal in einem Durchgang → beide markieren
        $zaehler = array_count_values(array_filter(array_column($zeilen, 'nr_neu')));
        foreach ($zeilen as &$z) {
            if (!$z['fehler'] && ($zaehler[$z['nr_neu']] ?? 0) > 1) $z['fehler'] = 'Neue Nummer ' . $z['nr_neu'] . ' kommt in dieser Auswahl doppelt vor';
        }
        unset($z);
        return ['zeilen' => $zeilen];
    }

    /** Hängt EINEN Artikel um (eigene Transaktion). Rechnet alles neu, verlässt sich nicht auf die Vorschau. */
    public function haengeAn(int $id, array $vorgabe, ?int $benutzerId = null): array
    {
        $plan = $this->plane($id, $vorgabe);
        if ($plan['fehler']) return ['erfolg' => false, 'fehler' => $plan['fehler']];

        $vaterId = (int)$plan['vater']['id'];
        // Eigene Transaktion nur, wenn keine läuft (Test kann von außen zurückrollen)
        $eigeneTransaktion = !$this->db->inTransaction();
        if ($eigeneTransaktion) $this->db->beginTransaction();
        try {
            // 1) Farbwert beim Vater: vorhandenen (unbenutzten) nehmen oder neu anlegen
            $wertId = $plan['wert_id'];
            if (!$wertId) {
                $st = $this->db->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM varianten_achse_werte WHERE artikel_id = ? AND achse_id = ?');
                $st->execute([$vaterId, $plan['achse_id']]);
                $wertId = $this->repo->insertWert([
                    'artikel_id' => $vaterId, 'achse_id' => $plan['achse_id'], 'wert' => $plan['wert'],
                    'wert_zusatz' => null, 'bedingungs_wert_id' => null, 'aufpreis' => 0, 'sort_order' => (int)$st->fetchColumn(),
                ]);
            }

            // 2) Artikel wird Kind: Vater, Nummer, Name, Verknüpfung zum Wert
            $this->db->prepare('UPDATE artikel SET vaterartikel_id = ?, artikelnummer = ?, name = ? WHERE id = ?')
                     ->execute([$vaterId, $plan['nr_neu'], $plan['name_neu'], $id]);
            $this->db->prepare('DELETE FROM varianten_kombination_werte WHERE kombination_id = ?')->execute([$id]);
            $this->repo->insertKombinationWert(['kombination_id' => $id, 'wert_id' => $wertId]);
            $this->repo->setIstVater($vaterId);

            // 3) Shops: als Einzelprodukt weg, als Farbe des Vaters wieder dazu
            $geloescht = $this->loescheEinzelproduktImShop($id);
            $this->db->prepare('DELETE FROM artikel_shops WHERE artikel_id = ?')->execute([$id]);
            $syncRepo = new ShopSyncRepository();
            foreach ($this->repo->findAktiveShopIds($vaterId) as $sid) {
                $syncRepo->upsertZuweisung($id, $sid, true);
            }
            $syncRepo->markiereFuerErneutenSync([$vaterId]);

            if ($eigeneTransaktion) $this->db->commit();
        } catch (Throwable $e) {
            if ($eigeneTransaktion && $this->db->inTransaction()) $this->db->rollBack();
            return ['erfolg' => false, 'fehler' => $plan['nr_alt'] . ': ' . $e->getMessage()];
        }

        Logger::log('artikel.an_vater_gehaengt', 'artikel', $id, [
            'vater' => $plan['vater']['artikelnummer'], 'wert' => $plan['wert'], 'wert_neu' => !$plan['wert_id'],
            'nr_alt' => $plan['nr_alt'], 'nr_neu' => $plan['nr_neu'],
            'name_alt' => $plan['name_alt'], 'name_neu' => $plan['name_neu'], 'shop_geloescht' => $geloescht,
        ], $benutzerId);

        return ['erfolg' => true, 'nr' => $plan['nr_neu'], 'name' => $plan['name_neu'], 'shop_geloescht' => $geloescht];
    }

    // ── intern ──────────────────────────────────────────────────────────────

    private function plane(int $id, array $vorgabe): array
    {
        $a = $this->artikelRepo->findById($id);
        $p = [
            'id' => $id, 'nr_alt' => $a['artikelnummer'] ?? '?', 'name_alt' => $a['name'] ?? '',
            'vater' => null, 'achsen' => [], 'achse_id' => null, 'wert' => '', 'wert_id' => null, 'wert_vorhanden' => false,
            'nr_neu' => null, 'name_neu' => null, 'hinweise' => [], 'shops' => [], 'fehler' => null,
        ];
        if (!$a)                               { $p['fehler'] = 'Artikel nicht gefunden'; return $p; }
        if (!empty($a['vaterartikel_id']))     { $p['fehler'] = 'ist schon eine Variante'; return $p; }
        if (!empty($a['ist_vater']))           { $p['fehler'] = 'ist selbst ein Vater-Artikel'; return $p; }
        if (!empty($a['zustand_vater_id']))    { $p['fehler'] = 'ist ein Zustandsartikel (B-Ware …)'; return $p; }
        if (!empty($a['ist_konfigurierbar']))  { $p['fehler'] = 'ist konfigurierbar'; return $p; }
        if ($this->repo->findAchsenByArtikelId($id))  { $p['fehler'] = 'hat selbst Achsen (ist ein Vater-Artikel)'; return $p; }

        // Vater: Vorgabe aus der Vorschau, sonst aus der Nummer raten (LY-698-0096 → LY-698)
        $vaterNr = trim((string)($vorgabe['vater_nr'] ?? ''));
        $vater   = $vaterNr !== '' ? $this->findeVaterNachNummer($vaterNr) : $this->rateVater($a['artikelnummer']);
        if (!$vater) {
            $p['fehler'] = $vaterNr !== '' ? "Vater „{$vaterNr}“ nicht gefunden (oder ist selbst eine Variante)" : 'Kein passender Vater gefunden – bitte Vater-Nummer eintragen';
            return $p;
        }
        if ((int)$vater['id'] === $id) { $p['fehler'] = 'Artikel kann nicht sein eigener Vater sein'; return $p; }
        $p['vater'] = ['id' => (int)$vater['id'], 'artikelnummer' => $vater['artikelnummer'], 'name' => $vater['name']];

        // Achsen des Vaters: nur EINE Dimension erlaubt (Farbe samt [Uni]/[Mix] zählt als eine)
        $achsen = $this->repo->findAchsenByArtikelId((int)$vater['id']);
        if (!$achsen) { $p['fehler'] = 'Vater hat noch keine Achse (im Tab Varianten zuerst z. B. „Farbe“ zuordnen)'; return $p; }
        $zugewiesen = array_flip(array_map(fn($x) => (int)$x['achse_id'], $achsen));
        $dims = [];
        foreach ($achsen as $x) {
            $pid = (int)($x['abhaengig_von_achse_id'] ?? 0);
            $dims[$pid > 0 ? $pid : (int)$x['achse_id']] = true;
        }
        if (count($dims) > 1) {
            $p['fehler'] = 'Vater hat mehrere Achsen (' . implode(', ', array_column($achsen, 'name')) . ') – nur bei einer Achse (z. B. Farbe) möglich';
            return $p;
        }
        $p['achsen'] = array_map(fn($x) => ['id' => (int)$x['achse_id'], 'name' => $x['name']], $achsen);
        $achsName    = array_column($p['achsen'], 'name', 'id');

        // Werte des Vaters + welche schon an einem Kind hängen
        $werte = $this->repo->findWerteRoh((int)$vater['id']);
        $belegt = [];
        foreach ($this->repo->findKinderMitWerten((int)$vater['id']) as $r) $belegt[(int)$r['wert_id']] = $r['artikelnummer'];

        // Farbnummer: Ende der Artikelnummer (…-0096), sonst Klammer im Namen „(0059)“
        $code = null;
        if (preg_match('/-(\d+)$/', $a['artikelnummer'], $m))         $code = $m[1];
        elseif (preg_match('/\((\d+)\)/', $a['name'], $m))            $code = $m[1];

        // Farbwert: Vorgabe, sonst vorhandener Vater-Wert mit derselben Nummer, sonst „0096 farbname“ aus dem Namen
        $wertVorgabe = trim(preg_replace('/\s+/u', ' ', (string)($vorgabe['wert'] ?? '')));
        $treffer = null;
        if ($code !== null) {
            foreach ($werte as $w) {
                if (preg_match('/^\s*(\d+)/', $w['wert'], $wm) && (int)$wm[1] === (int)$code) {
                    if ($wertVorgabe === '' || self::norm($w['wert']) === self::norm($wertVorgabe)) { $treffer = $w; break; }
                }
            }
        }
        if (!$treffer && $wertVorgabe !== '') {
            foreach ($werte as $w) if (self::norm($w['wert']) === self::norm($wertVorgabe)) { $treffer = $w; break; }
        }

        if ($treffer) {
            if (isset($belegt[(int)$treffer['id']])) {
                $p['fehler'] = "Vater hat diese Farbe „{$treffer['wert']}“ schon als Kind {$belegt[(int)$treffer['id']]} – doppelt? Dann diesen Artikel lieber deaktivieren";
                $p['wert'] = $treffer['wert'];
                return $p;
            }
            $p['wert']           = $treffer['wert'];
            $p['wert_id']        = (int)$treffer['id'];
            $p['achse_id']       = (int)$treffer['achse_id'];
            $p['wert_vorhanden'] = true;
        } else {
            $p['wert'] = $wertVorgabe !== '' ? $wertVorgabe : $this->ratWert($a['name'], $vater['name'], $code);
            if ($p['wert'] === '') { $p['fehler'] = 'Kein Farbwert – bitte eintragen'; return $p; }
            // Achse: Vorgabe, sonst die mit den meisten Werten
            $achseId = (int)($vorgabe['achse_id'] ?? 0);
            if (!isset($zugewiesen[$achseId])) {
                $anzahl = [];
                foreach ($werte as $w) $anzahl[(int)$w['achse_id']] = ($anzahl[(int)$w['achse_id']] ?? 0) + 1;
                arsort($anzahl);
                $achseId = $anzahl ? (int)array_key_first($anzahl) : (int)$achsen[0]['achse_id'];
                if (!isset($zugewiesen[$achseId])) $achseId = (int)$achsen[0]['achse_id'];
            }
            $p['achse_id'] = $achseId;
            if (!preg_match('/^\d+\s+\S/u', $p['wert'])) $p['hinweise'][] = 'Farbname fehlt – bitte ergänzen';
        }

        // Nummer + Name nach dem Schema (wie der Generator im Tab Varianten)
        $ben = ArtikelBenennung::rechne(
            ['nr' => $vater['artikelnummer'], 'name' => $vater['name'], 'kuerzel' => null, 'nr_fest' => true],
            [['nr' => $a['artikelnummer'], 'name' => $a['name'],
              'achsen' => [['name' => $achsName[$p['achse_id']] ?? 'Farbe', 'wert' => $p['wert']]]]]
        )['kinder'][0];
        $p['nr_neu']   = $ben['nr'];
        $p['name_neu'] = $ben['name'];
        foreach (array_diff($ben['hinweise'], ['Farbnummer aus Kindnummer']) as $h) $p['hinweise'][] = $h;

        if ($p['nr_neu'] !== $a['artikelnummer']) {
            $fremd = $this->repo->findIdByArtikelnummer($p['nr_neu']);
            if ($fremd !== null && $fremd !== $id) { $p['fehler'] = "Neue Nummer {$p['nr_neu']} hat schon ein anderer Artikel"; return $p; }
            $p['hinweise'][] = 'Nummer ändert sich – alte Etiketten passen nicht mehr';
        }

        // Shops: wo ist er als Einzelprodukt, wo ist der Vater?
        $vaterShops = array_flip($this->repo->findAktiveShopIds((int)$vater['id']));
        $st = $this->db->prepare("SELECT s.id, s.name, ash.external_id FROM artikel_shops ash JOIN shops s ON s.id = ash.shop_id
                                  WHERE ash.artikel_id = ? AND (ash.aktiv = 1 OR (ash.external_id IS NOT NULL AND ash.external_id <> ''))");
        $st->execute([$id]);
        foreach ($st->fetchAll() as $s) {
            $p['shops'][] = $s['name'] . ': ' . ($s['external_id'] ? 'Einzelprodukt wird gelöscht' : 'zugeordnet')
                          . (isset($vaterShops[(int)$s['id']]) ? ', kommt als Farbe wieder' : ' – Vater ist dort nicht, Artikel verschwindet aus dem Shop');
        }

        // Preis-Unterschied zum Vater nur anzeigen (Preis bleibt, wie er ist)
        $eigen = $this->repo->findBasisPreise($id);
        $vp    = $this->repo->findBasisPreise((int)$vater['id']);
        $kg    = array_key_first($vp);
        if ($kg !== null && isset($eigen[$kg]) && abs($eigen[$kg]['brutto'] - $vp[$kg]['brutto']) > 0.004) {
            $p['hinweise'][] = 'Preis ' . number_format($eigen[$kg]['brutto'], 2, ',', '') . ' € weicht vom Vater ('
                             . number_format($vp[$kg]['brutto'], 2, ',', '') . ' €) ab – bleibt so';
        }

        return $p;
    }

    /** LY-698-0096 → sucht LY-698, dann LY (längster passender Anfang, der ein Vater ist bzw. Achsen hat) */
    private function rateVater(string $nr): ?array
    {
        $teile = explode('-', $nr);
        while (count($teile) > 1) {
            array_pop($teile);
            $v = $this->findeVaterNachNummer(implode('-', $teile));
            if ($v) return $v;
        }
        return null;
    }

    private function findeVaterNachNummer(string $nr): ?array
    {
        $st = $this->db->prepare("SELECT a.id, a.artikelnummer, a.name FROM artikel a
                                  WHERE a.artikelnummer = ? AND a.vaterartikel_id IS NULL AND a.zustand_vater_id IS NULL
                                    AND (a.ist_vater = 1 OR EXISTS (SELECT 1 FROM artikel_achsen aa WHERE aa.artikel_id = a.id))");
        $st->execute([$nr]);
        return $st->fetch() ?: null;
    }

    /** „MARISA ORANGE (0059)“ + Vater „MARISA“ + 0059 → „0059 orange“; ohne Farbname nur „0096“ */
    private function ratWert(string $name, string $vaterName, ?string $code): string
    {
        $rest = trim($name);
        if ($vaterName !== '' && mb_stripos($rest, $vaterName) === 0) $rest = mb_substr($rest, mb_strlen($vaterName));
        $rest = preg_replace('/\(\s*\d+\s*\)/u', ' ', $rest);
        if ($code !== null) $rest = preg_replace('/(^|\s)0*' . preg_quote(ltrim($code, '0') ?: '0', '/') . '(\s|$)/u', ' ', $rest);
        $rest = trim(preg_replace('/\s+/u', ' ', $rest), " -–,");
        if ($rest !== '' && mb_strtoupper($rest) === $rest) $rest = mb_strtolower($rest);   // „ORANGE“ → „orange“
        return trim(($code !== null ? ArtikelBenennung::vierstellig($code) : '') . ' ' . $rest);
    }

    /** Woo: Einzelprodukt löschen (wird gleich als Variante des Vaters neu angelegt). */
    private function loescheEinzelproduktImShop(int $id): array
    {
        $geloescht = [];
        foreach ($this->artikelRepo->findShopReferenzenZumLoeschen($id) as $ref) {
            require_once __DIR__ . '/../shop/WooCommerceClient.php';
            try {
                $client = new WooCommerceClient($ref['wc_url'], (string)$ref['wc_key'], (string)$ref['wc_secret'], $ref['wp_username'], $ref['wp_app_password']);
                $client->loescheProdukt((string)$ref['external_id']);
            } catch (WooCommerceNotFoundException $e) {
                // im Shop schon weg – passt
            } catch (Throwable $e) {
                throw new RuntimeException("Löschen im Shop {$ref['shop_name']} hat nicht geklappt, Artikel bleibt unverändert: " . $e->getMessage());
            }
            $geloescht[] = $ref['shop_name'];
        }
        return $geloescht;
    }

    private static function norm(string $s): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s)));
    }
}
