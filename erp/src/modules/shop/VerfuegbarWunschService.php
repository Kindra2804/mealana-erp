<?php
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Logger.php';
require_once __DIR__ . '/../../core/Encryption.php';
require_once __DIR__ . '/../../core/Mailer.php';
require_once __DIR__ . '/../../core/Anrede.php';
require_once __DIR__ . '/WooCommerceClient.php';
require_once __DIR__ . '/ShopSyncRepository.php';
require_once __DIR__ . '/../dokumente/BelegBilder.php';

/**
 * „Benachrichtigen, wenn wieder verfügbar“ (Migration 267, Babsi/Jacky 2026-12-01).
 *
 *  1. abholen()          – Shop-Sync-Cron: Anmeldungen vom NAHTLOS Connector holen, im ERP speichern
 *                          und danach im Shop löschen (Daten liegen nur im ERP).
 *  2. benachrichtigen()  – Cron täglich 07:00: offene Wünsche mit wieder verfügbarem Artikel,
 *                          gebündelt EINE Mail je E-Mail-Adresse und Shop.
 *  3. offeneJeArtikel()  – Zahl der Wartenden für Bestellvorschläge / Artikel.
 *
 * „Verfügbar“ = gleiche Rechnung wie der Shop-Bestand (ShopSyncRepository::findBestandInfo):
 * eigene Lager ohne Messe minus offene Reservierungen. Eine Lieferung, die schon komplett
 * reserviert ist, löst also keine Mail aus (Jacky 2026-12-01).
 */
class VerfuegbarWunschService
{
    private PDO $db;
    private ShopSyncRepository $shopRepo;

    public function __construct()
    {
        $this->db       = Database::getInstance();
        $this->shopRepo = new ShopSyncRepository();
    }

    // ── 1. Abholen ──────────────────────────────────────────────────────────

    /**
     * Holt neue Anmeldungen eines Shops. Plugin zu alt / nicht erreichbar → null (still, wie Widerrufe).
     * @return array{neu:int, doppelt:int, unbekannt:int}|null
     */
    public function abholen(array $shop, int $benutzerId): ?array
    {
        if (empty($shop['wc_url']) || empty($shop['wp_username']) || empty($shop['wp_app_password'])) {
            return null;
        }
        $client = new WooCommerceClient($shop['wc_url'], (string)$shop['wc_key'], (string)$shop['wc_secret'], $shop['wp_username'], $shop['wp_app_password']);
        try {
            $daten = $client->connector('GET', 'verfuegbar/wuensche');
        } catch (Throwable $e) {
            return null;   // Plugin < 1.10.0 oder Shop nicht erreichbar -- nächster Lauf versucht es wieder
        }

        $shopId = (int)$shop['id'];
        $ergebnis = ['neu' => 0, 'doppelt' => 0, 'unbekannt' => 0];
        $erledigt = [];

        $insert = $this->db->prepare("
            INSERT IGNORE INTO verfuegbar_wuensche
                (shop_id, artikel_id, shop_wunsch_id, email_enc, email_hash, produkt_url, zustimmung, angemeldet_am)
            VALUES (:shop_id, :artikel_id, :shop_wunsch_id, :email_enc, :email_hash, :produkt_url, :zustimmung, :angemeldet_am)
        ");
        $schonOffen = $this->db->prepare("
            SELECT 1 FROM verfuegbar_wuensche
            WHERE shop_id = ? AND artikel_id = ? AND email_hash = ? AND status = 'offen' LIMIT 1
        ");

        foreach ($daten['wuensche'] ?? [] as $w) {
            $wunschId = (int)($w['id'] ?? 0);
            $email    = mb_strtolower(trim((string)($w['email'] ?? '')));
            if (!$wunschId) continue;
            $erledigt[] = $wunschId;
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) continue;

            $sku = trim((string)($w['sku'] ?? ''));
            $artikelId = $sku !== '' ? $this->shopRepo->findArtikelIdFuerSku($sku) : null;
            if (!$artikelId) {
                // Ohne Zuordnung kein Nutzen; im Shop trotzdem löschen (sonst käme sie jedes Mal wieder).
                $ergebnis['unbekannt']++;
                Logger::log('shop.verfuegbar_sku_unbekannt', 'shops', $shopId, ['sku' => $sku, 'produkt' => (int)($w['produkt_id'] ?? 0)], $benutzerId, 'warn');
                continue;
            }

            $hash = Encryption::hash($email);
            $schonOffen->execute([$shopId, $artikelId, $hash]);
            if ($schonOffen->fetchColumn()) {   // gleiche Adresse wartet schon auf diesen Artikel
                $ergebnis['doppelt']++;
                continue;
            }

            $zeit = strtotime((string)($w['zeit'] ?? '')) ?: time();
            $insert->execute([
                'shop_id'        => $shopId,
                'artikel_id'     => $artikelId,
                'shop_wunsch_id' => $wunschId,
                'email_enc'      => Encryption::encrypt($email),
                'email_hash'     => $hash,
                'produkt_url'    => mb_substr(trim((string)($w['url'] ?? '')), 0, 500) ?: null,
                'zustimmung'     => mb_substr(trim((string)($w['zustimmung'] ?? '')), 0, 500) ?: null,
                'angemeldet_am'  => date('Y-m-d H:i:s', $zeit),
            ]);
            $insert->rowCount() ? $ergebnis['neu']++ : $ergebnis['doppelt']++;
        }

        // Erst nach dem Speichern im Shop löschen. Schlägt das fehl, kommen sie beim nächsten Lauf
        // wieder -- der UNIQUE (shop_id, shop_wunsch_id) verhindert dann Doppelte.
        if ($erledigt) {
            try {
                $client->connector('POST', 'verfuegbar/wuensche/erledigt', ['ids' => $erledigt]);
            } catch (Throwable $e) {
                Logger::log('shop.verfuegbar_loeschen_fehler', 'shops', $shopId, ['fehler' => $e->getMessage()], $benutzerId, 'warn');
            }
        }
        if ($ergebnis['neu'] || $ergebnis['unbekannt']) {
            Logger::log('shop.verfuegbar_abgeholt', 'shops', $shopId, $ergebnis, $benutzerId);
        }
        return $ergebnis;
    }

    // ── 2. Benachrichtigen (Cron täglich 07:00) ─────────────────────────────

    /**
     * @param callable|null $ausgabe  fn(string $zeile) für die Cron-Ausgabe
     * @return array{mails:int, wuensche:int, fehler:int}
     */
    public function benachrichtigen(int $benutzerId, ?callable $ausgabe = null): array
    {
        $ausgabe ??= fn(string $z) => null;
        $ergebnis = ['mails' => 0, 'wuensche' => 0, 'fehler' => 0];

        // Aufbewahrung: Anmeldungen, deren Artikel 12 Monate nicht wiederkam, löschen (Adresse weg, Zeile bleibt für die Statistik)
        $alt = $this->db->exec("UPDATE verfuegbar_wuensche SET status = 'entfernt', email_enc = '', email_hash = ''
                                 WHERE status = 'offen' AND angemeldet_am < NOW() - INTERVAL 12 MONTH");
        if ($alt) $ausgabe("Wieder verfügbar: $alt Anmeldung(en) älter als 12 Monate gelöscht.");

        // Welche Artikel mit offenen Wünschen sind wieder verfügbar? (je Artikel nur einmal rechnen)
        $artikel = $this->db->query("
            SELECT DISTINCT w.artikel_id
            FROM verfuegbar_wuensche w
            JOIN artikel a ON a.id = w.artikel_id AND a.aktiv = 1
            WHERE w.status = 'offen'
        ")->fetchAll(PDO::FETCH_COLUMN);
        $verfuegbar = [];
        foreach ($artikel as $id) {
            $info = $this->shopRepo->findBestandInfo((int)$id);
            $menge = $info['hat_lagerstand'] ? (int)$info['gesamtbestand'] - (int)$info['reserviert'] : 1;
            if ($menge > 0) $verfuegbar[] = (int)$id;
        }
        if (!$verfuegbar) {
            $ausgabe('Wieder verfügbar: keine wartenden Artikel mit Bestand.');
            return $ergebnis;
        }

        $ph = implode(',', array_fill(0, count($verfuegbar), '?'));
        $stmt = $this->db->prepare("
            SELECT w.id, w.shop_id, w.artikel_id, w.email_enc, w.email_hash, w.produkt_url,
                   a.name AS artikel_name, a.artikelnummer
            FROM verfuegbar_wuensche w
            JOIN artikel a ON a.id = w.artikel_id
            WHERE w.status = 'offen' AND w.artikel_id IN ($ph)
            ORDER BY w.shop_id, w.email_hash, a.name
        ");
        $stmt->execute($verfuegbar);

        // Bündeln: je Shop + E-Mail eine Mail
        $gruppen = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $gruppen[$r['shop_id'] . '|' . $r['email_hash']][] = $r;
        }

        $shops = $this->db->query("SELECT id, name, wc_url FROM shops")->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
        // Nach dem Versand wird die E-Mail-Adresse gelöscht (Datenschutzerklärung: nur für diese eine Benachrichtigung)
        $markiere = $this->db->prepare("UPDATE verfuegbar_wuensche SET status = 'benachrichtigt', benachrichtigt_am = NOW(), email_enc = '', email_hash = '' WHERE id = ? AND status = 'offen'");

        foreach ($gruppen as $zeilen) {
            $shopId = (int)$zeilen[0]['shop_id'];
            $email  = Encryption::decrypt($zeilen[0]['email_enc']);
            if (!$email) { $ergebnis['fehler']++; continue; }

            $shopUrl = rtrim((string)($shops[$shopId]['wc_url'] ?? ''), '/');
            $positionen = array_map(fn($r) => [
                'artikel_id'  => (int)$r['artikel_id'],
                'bezeichnung' => $r['artikel_name'],
                'url'         => $r['produkt_url'] ?: $shopUrl,
            ], $zeilen);
            $positionen = BelegBilder::immerAnreichern($positionen);

            $mailer = (new Mailer())->fuerShop($shopId);
            $betreff = count($positionen) === 1
                ? 'Wieder lieferbar: ' . $positionen[0]['bezeichnung']
                : count($positionen) . Anrede::t(' Artikel, auf die du wartest, sind wieder lieferbar', ' Artikel, auf die Sie warten, sind wieder lieferbar');
            try {
                $mailer->sendeTemplate($email, $betreff, 'mails/wieder_verfuegbar.html.twig', [
                    'positionen' => $positionen,
                    'shop_url'   => $shopUrl,
                ]);
            } catch (Throwable $e) {
                $ergebnis['fehler']++;
                Logger::log('shop.verfuegbar_mail_fehler', 'shops', $shopId, ['fehler' => $e->getMessage(), 'wuensche' => array_column($zeilen, 'id')], $benutzerId, 'error');
                continue;
            }
            foreach ($zeilen as $r) $markiere->execute([(int)$r['id']]);
            $ergebnis['mails']++;
            $ergebnis['wuensche'] += count($zeilen);
        }

        $ausgabe("Wieder verfügbar: {$ergebnis['mails']} Mails ({$ergebnis['wuensche']} Wünsche), {$ergebnis['fehler']} Fehler.");
        if ($ergebnis['mails'] || $ergebnis['fehler']) {
            Logger::log('shop.verfuegbar_benachrichtigt', null, null, $ergebnis, $benutzerId, $ergebnis['fehler'] ? 'warn' : 'info');
        }
        return $ergebnis;
    }

    // ── 3. Auswertung ───────────────────────────────────────────────────────

    /** artikel_id => Zahl der offenen Wünsche (für Bestellvorschläge, Artikel). */
    public function offeneJeArtikel(array $artikelIds = []): array
    {
        $sql = "SELECT artikel_id, COUNT(*) FROM verfuegbar_wuensche WHERE status = 'offen'";
        $params = [];
        if ($artikelIds) {
            $artikelIds = array_values(array_unique(array_map('intval', $artikelIds)));
            $sql .= ' AND artikel_id IN (' . implode(',', array_fill(0, count($artikelIds), '?')) . ')';
            $params = $artikelIds;
        }
        $stmt = $this->db->prepare($sql . ' GROUP BY artikel_id');
        $stmt->execute($params);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /**
     * Liste für die Seite „Wartelisten“: je Artikel eine Zeile mit Zahl, Shops, ältester Anmeldung,
     * aktuell verfügbarem Bestand. $status = offen | benachrichtigt.
     */
    public function uebersicht(string $status = 'offen'): array
    {
        $stmt = $this->db->prepare("
            SELECT w.artikel_id, a.artikelnummer, a.name, a.aktiv, a.ist_auslaufartikel, a.ueberverkauf_erlaubt,
                   COUNT(*) AS anzahl,
                   GROUP_CONCAT(DISTINCT s.name ORDER BY s.name SEPARATOR ', ') AS shops,
                   MIN(w.angemeldet_am) AS erste_anmeldung,
                   MAX(w.benachrichtigt_am) AS letzte_mail
            FROM verfuegbar_wuensche w
            JOIN artikel a ON a.id = w.artikel_id
            JOIN shops s   ON s.id = w.shop_id
            WHERE w.status = ?
            GROUP BY w.artikel_id, a.artikelnummer, a.name, a.aktiv, a.ist_auslaufartikel, a.ueberverkauf_erlaubt
            ORDER BY anzahl DESC, erste_anmeldung
        ");
        $stmt->execute([$status]);
        $zeilen = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($zeilen as &$z) {
            $info = $this->shopRepo->findBestandInfo((int)$z['artikel_id']);
            $z['verfuegbar'] = (int)$info['gesamtbestand'] - (int)$info['reserviert'];
        }
        unset($z);
        return $zeilen;
    }

    /** Einzelne Anmeldungen eines Artikels (E-Mail entschlüsselt) für die Detailansicht. */
    public function wuenscheZuArtikel(int $artikelId, string $status = 'offen'): array
    {
        $stmt = $this->db->prepare("
            SELECT w.id, w.email_enc, w.angemeldet_am, w.benachrichtigt_am, s.name AS shop
            FROM verfuegbar_wuensche w JOIN shops s ON s.id = w.shop_id
            WHERE w.artikel_id = ? AND w.status = ?
            ORDER BY w.angemeldet_am
        ");
        $stmt->execute([$artikelId, $status]);
        $zeilen = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($zeilen as &$z) {
            $z['email'] = $z['email_enc'] !== '' ? Encryption::decrypt($z['email_enc']) : '— (nach Versand gelöscht)';
            unset($z['email_enc']);
        }
        unset($z);
        return $zeilen;
    }

    /** Wunsch von Hand entfernen (z. B. Kunde hat angerufen, Artikel kommt nie wieder). */
    public function entfernen(int $wunschId, int $benutzerId): bool
    {
        $stmt = $this->db->prepare("UPDATE verfuegbar_wuensche SET status = 'entfernt', email_enc = '', email_hash = '' WHERE id = ? AND status = 'offen'");
        $stmt->execute([$wunschId]);
        if ($stmt->rowCount()) {
            Logger::log('shop.verfuegbar_entfernt', 'verfuegbar_wuensche', $wunschId, [], $benutzerId);
            return true;
        }
        return false;
    }
}
