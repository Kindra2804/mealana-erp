<?php
require_once __DIR__ . '/WorkshopService.php';
require_once __DIR__ . '/../../core/Encryption.php';
require_once __DIR__ . '/../../core/Mailer.php';
require_once __DIR__ . '/../../core/Anrede.php';
require_once __DIR__ . '/../../core/Logger.php';

/**
 * Workshops Schritt 3c – Warteliste (Migration 279)
 *
 * Reihenfolge = Eintragszeit. „Platz anbieten“ geht immer an die Erste, die noch wartet: Mail (wenn
 * Adresse da), Plätze 24 h reserviert (zählen überall als belegt, siehe WorkshopService::freiePlaetze).
 * Zusage → Babsi bucht per Auftrag/Kasse. Ohne Antwort läuft das Angebot ab und die Nächste bekommt
 * es automatisch, solange noch Plätze frei sind (ablaufPruefen: Shop-Sync, Cron, Planung).
 */
class WorkshopWartelisteService
{
    public const ANGEBOT_STUNDEN = 24;
    public const LOESCHEN_NACH_TAGEN = 30;

    private PDO $db;
    private WorkshopRepository $repo;

    public function __construct()
    {
        $this->db   = Database::getInstance();
        $this->repo = (new WorkshopService())->repo();
    }

    // ── Lesen ────────────────────────────────────────────────────────────────

    /** Einträge eines Termins (entschlüsselt), offene zuerst in Reihenfolge */
    public function liste(int $terminId, bool $mitErledigten = false): array
    {
        $st = $this->db->prepare("SELECT * FROM workshop_warteliste WHERE termin_id = :t"
            . ($mitErledigten ? "" : " AND status IN ('wartet','angeboten')")
            . " ORDER BY status NOT IN ('wartet','angeboten'), erstellt_am, id");
        $st->execute(['t' => $terminId]);
        return array_map(fn($r) => $r + [
            'name_klar'    => (string) Encryption::decrypt($r['name']),
            'email_klar'   => (string) Encryption::decrypt($r['email_enc']),
            'telefon_klar' => (string) Encryption::decrypt($r['telefon_enc']),
            'angebot_aktiv' => $r['status'] === 'angeboten' && $r['angebot_bis'] && strtotime($r['angebot_bis']) > time(),
        ], $st->fetchAll());
    }

    // ── Eintragen ────────────────────────────────────────────────────────────

    /** @param array $in name, email, telefon, anzahl, notiz (+ intern: quelle, shop_id, shop_eintrag_id, zustimmung, erstellt_am) */
    public function eintragen(int $terminId, array $in): array
    {
        $t = $this->repo->findTermin($terminId);
        if (!$t) return ['erfolg' => false, 'fehler' => 'Termin nicht gefunden.'];
        if ($t['status'] !== 'geplant' || (!empty($t['beginn']) && strtotime($t['beginn']) < time())) {
            return ['erfolg' => false, 'fehler' => 'Der Termin ist abgesagt oder schon vorbei.'];
        }
        $name   = mb_substr(trim((string) ($in['name'] ?? '')), 0, 150);
        $email   = mb_strtolower(trim((string) ($in['email'] ?? '')));
        $telefon = mb_substr(trim((string) ($in['telefon'] ?? '')), 0, 50);
        $anzahl  = max(1, min(20, (int) ($in['anzahl'] ?? 1)));
        if ($name === '') return ['erfolg' => false, 'fehler' => 'Bitte einen Namen angeben.'];
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return ['erfolg' => false, 'fehler' => 'Die E-Mail-Adresse stimmt nicht.'];
        if ($email === '' && $telefon === '') return ['erfolg' => false, 'fehler' => 'Bitte E-Mail oder Telefon angeben – sonst können wir niemanden verständigen.'];

        $hash = $email !== '' ? Encryption::hash($email) : null;
        if ($hash) {
            $st = $this->db->prepare("SELECT id FROM workshop_warteliste WHERE termin_id = ? AND email_hash = ? AND status IN ('wartet','angeboten') LIMIT 1");
            $st->execute([$terminId, $hash]);
            if ($st->fetchColumn()) return ['erfolg' => true, 'doppelt' => true];
        }
        $this->db->prepare("
            INSERT IGNORE INTO workshop_warteliste
                (termin_id, name, email_enc, email_hash, telefon_enc, anzahl, quelle, shop_id, shop_eintrag_id, zustimmung, notiz, erstellt_von, erstellt_am)
            VALUES (:t, :n, :e, :h, :tel, :a, :q, :s, :se, :z, :no, :von, :am)
        ")->execute([
            't' => $terminId, 'n' => Encryption::encrypt($name),
            'e' => $email !== '' ? Encryption::encrypt($email) : null, 'h' => $hash,
            'tel' => $telefon !== '' ? Encryption::encrypt($telefon) : null, 'a' => $anzahl,
            'q' => $in['quelle'] ?? 'manuell', 's' => $in['shop_id'] ?? null, 'se' => $in['shop_eintrag_id'] ?? null,
            'z' => isset($in['zustimmung']) ? mb_substr((string) $in['zustimmung'], 0, 500) : null,
            'no' => ($no = trim((string) ($in['notiz'] ?? ''))) !== '' ? mb_substr($no, 0, 500) : null,
            'von' => $_SESSION['benutzer']['id'] ?? null, 'am' => $in['erstellt_am'] ?? date('Y-m-d H:i:s'),
        ]);
        $id = (int) $this->db->lastInsertId();
        if ($id) Logger::log('workshop.warteliste_eintragen', 'workshop_termine', $terminId, ['quelle' => $in['quelle'] ?? 'manuell', 'anzahl' => $anzahl], self::benutzerId());
        return ['erfolg' => true, 'id' => $id];
    }

    // ── Platz anbieten / zusagen / entfernen ─────────────────────────────────

    /**
     * Platz anbieten: nur der erste Eintrag, der noch wartet, und nur wenn genug Plätze frei sind.
     * @return array{erfolg:bool, fehler?:string, mail?:bool, telefon?:string, bis?:string}
     */
    public function anbieten(int $id): array
    {
        $e = $this->find($id);
        if (!$e || $e['status'] !== 'wartet') return ['erfolg' => false, 'fehler' => 'Eintrag nicht gefunden oder nicht mehr wartend.'];
        $erste = $this->ersterWartender((int) $e['termin_id']);
        if ($erste && (int) $erste['id'] !== $id) return ['erfolg' => false, 'fehler' => 'Bitte der Reihe nach: zuerst ' . Encryption::decrypt($erste['name']) . '.'];
        $t = $this->repo->findTermin((int) $e['termin_id']);
        if (!$t || $t['status'] !== 'geplant' || (!empty($t['beginn']) && strtotime($t['beginn']) < time())) {
            return ['erfolg' => false, 'fehler' => 'Der Termin ist abgesagt oder schon vorbei.'];
        }
        $frei = WorkshopService::freiePlaetze($t);
        if ($frei < (int) $e['anzahl']) {
            return ['erfolg' => false, 'fehler' => $frei <= 0 ? 'Es ist gerade kein Platz frei.' : "Gewünscht sind {$e['anzahl']} Plätze, frei ist nur $frei."];
        }
        $bis = date('Y-m-d H:i:s', time() + self::ANGEBOT_STUNDEN * 3600);
        $this->db->prepare("UPDATE workshop_warteliste SET status = 'angeboten', angeboten_am = NOW(), angebot_bis = :b WHERE id = :id AND status = 'wartet'")
                 ->execute(['b' => $bis, 'id' => $id]);
        $this->repo->shopMarkieren((int) $e['termin_id']);
        $mail = $this->angebotMail($e, $t, $bis);
        Logger::log('workshop.warteliste_angebot', 'workshop_termine', (int) $e['termin_id'], ['eintrag' => $id, 'anzahl' => (int) $e['anzahl'], 'mail' => $mail, 'bis' => $bis], self::benutzerId());
        return ['erfolg' => true, 'mail' => $mail, 'bis' => $bis, 'telefon' => (string) Encryption::decrypt($e['telefon_enc'])];
    }

    /** Hat zugesagt → Reservierung weg, Babsi bucht per Auftrag/Kasse. Liefert den Termin-Artikel für den Auftrag. */
    public function zusagen(int $id): array
    {
        $e = $this->find($id);
        if (!$e || !in_array($e['status'], ['wartet', 'angeboten', 'abgelaufen'], true)) return ['erfolg' => false, 'fehler' => 'Eintrag nicht gefunden.'];
        $this->db->prepare("UPDATE workshop_warteliste SET status = 'zugesagt', erledigt_am = NOW() WHERE id = :id")->execute(['id' => $id]);
        $this->repo->shopMarkieren((int) $e['termin_id']);
        Logger::log('workshop.warteliste_zusage', 'workshop_termine', (int) $e['termin_id'], ['eintrag' => $id], self::benutzerId());
        $t = $this->repo->findTermin((int) $e['termin_id']);
        return ['erfolg' => true, 'artikel_id' => $t ? (int) $t['artikel_id'] : null, 'anzahl' => (int) $e['anzahl'],
                'name' => (string) Encryption::decrypt($e['name'])];
    }

    public function entfernen(int $id): array
    {
        $e = $this->find($id);
        if (!$e) return ['erfolg' => false, 'fehler' => 'Eintrag nicht gefunden.'];
        $this->db->prepare("UPDATE workshop_warteliste SET status = 'entfernt', erledigt_am = NOW() WHERE id = :id")->execute(['id' => $id]);
        $this->repo->shopMarkieren((int) $e['termin_id']);
        Logger::log('workshop.warteliste_entfernen', 'workshop_termine', (int) $e['termin_id'], ['eintrag' => $id], self::benutzerId());
        return ['erfolg' => true];
    }

    // ── Automatik ────────────────────────────────────────────────────────────

    /**
     * Abgelaufene Angebote schließen; ist danach noch Platz frei, bekommt die Nächste das Angebot
     * (nur wenn sie eine E-Mail hat – Telefon-Einträge bleiben für Babsi stehen).
     * @return array{abgelaufen:int, angeboten:int}
     */
    public function ablaufPruefen(): array
    {
        $erg = ['abgelaufen' => 0, 'angeboten' => 0];
        if (!WorkshopService::modulAktiv()) return $erg;
        $rows = $this->db->query("SELECT id, termin_id FROM workshop_warteliste WHERE status = 'angeboten' AND angebot_bis <= NOW()")->fetchAll();
        $termine = [];
        foreach ($rows as $r) {
            $this->db->prepare("UPDATE workshop_warteliste SET status = 'abgelaufen', erledigt_am = NOW() WHERE id = ? AND status = 'angeboten'")->execute([$r['id']]);
            $this->repo->shopMarkieren((int) $r['termin_id']);
            $termine[(int) $r['termin_id']] = true;
            $erg['abgelaufen']++;
        }
        foreach (array_keys($termine) as $tid) {
            $n = $this->ersterWartender($tid);
            if ($n && $n['email_enc'] && ($this->anbieten((int) $n['id'])['erfolg'] ?? false)) $erg['angeboten']++;
        }
        if ($erg['abgelaufen']) Logger::log('workshop.warteliste_ablauf', 'workshop_warteliste', null, $erg, self::benutzerId());
        return $erg;
    }

    /** Datenschutz: Name/Kontakt 30 Tage nach dem Termin bzw. nach Erledigung löschen */
    public function alteDatenLoeschen(): int
    {
        $st = $this->db->prepare("
            UPDATE workshop_warteliste wl
            JOIN (SELECT termin_id, MAX(ende) AS ende FROM workshop_einheiten GROUP BY termin_id) e ON e.termin_id = wl.termin_id
            SET wl.name = NULL, wl.email_enc = NULL, wl.email_hash = NULL, wl.telefon_enc = NULL, wl.daten_geloescht_am = NOW(),
                wl.status = IF(wl.status IN ('wartet','angeboten'), 'abgelaufen', wl.status)
            WHERE wl.daten_geloescht_am IS NULL
              AND (e.ende < DATE_SUB(NOW(), INTERVAL :t1 DAY) OR wl.erledigt_am < DATE_SUB(NOW(), INTERVAL :t2 DAY))
        ");
        $st->execute(['t1' => self::LOESCHEN_NACH_TAGEN, 't2' => self::LOESCHEN_NACH_TAGEN]);
        return $st->rowCount();
    }

    // ── Shop ─────────────────────────────────────────────────────────────────

    /** Einträge aus dem Shop holen (Shop-Sync alle 15 min) und dort löschen. null = Plugin zu alt/Shop weg */
    public function abholen(array $shop, int $benutzerId): ?array
    {
        if (!WorkshopService::modulAktiv() || empty($shop['wc_url']) || empty($shop['wp_username']) || empty($shop['wp_app_password'])) return null;
        require_once __DIR__ . '/../shop/WooCommerceClient.php';
        require_once __DIR__ . '/../shop/ShopSyncRepository.php';
        $client = new WooCommerceClient($shop['wc_url'], (string) $shop['wc_key'], (string) $shop['wc_secret'], $shop['wp_username'], $shop['wp_app_password']);
        try {
            $daten = $client->connector('GET', 'workshop/warteliste');
        } catch (Throwable $e) {
            return null;
        }
        $shopRepo = new ShopSyncRepository();
        $erg = ['neu' => 0, 'doppelt' => 0, 'unbekannt' => 0];
        $erledigt = [];
        foreach ($daten['eintraege'] ?? [] as $w) {
            $sid = (int) ($w['id'] ?? 0);
            if (!$sid) continue;
            $erledigt[] = $sid;
            $artikelId = ($sku = trim((string) ($w['sku'] ?? ''))) !== '' ? $shopRepo->findArtikelIdFuerSku($sku) : null;
            $t = $artikelId ? $this->repo->findTerminByArtikel($artikelId) : null;
            if (!$t) {
                $erg['unbekannt']++;
                Logger::log('workshop.warteliste_sku_unbekannt', 'shops', (int) $shop['id'], ['sku' => $sku], $benutzerId, 'warn');
                continue;
            }
            $r = $this->eintragen((int) $t['id'], [
                'name' => $w['name'] ?? '', 'email' => $w['email'] ?? '', 'anzahl' => (int) ($w['anzahl'] ?? 1),
                'quelle' => 'shop', 'shop_id' => (int) $shop['id'], 'shop_eintrag_id' => $sid,
                'zustimmung' => $w['zustimmung'] ?? null,
                'erstellt_am' => date('Y-m-d H:i:s', strtotime((string) ($w['zeit'] ?? '')) ?: time()),
            ]);
            if (!empty($r['id'])) $erg['neu']++; else $erg['doppelt']++;
        }
        if ($erledigt) {
            try {
                $client->connector('POST', 'workshop/warteliste/erledigt', ['ids' => $erledigt]);
            } catch (Throwable $e) {
                Logger::log('workshop.warteliste_loeschen_fehler', 'shops', (int) $shop['id'], ['fehler' => $e->getMessage()], $benutzerId, 'warn');
            }
        }
        return $erg;
    }

    // ── intern ───────────────────────────────────────────────────────────────

    private function find(int $id): array|false
    {
        $st = $this->db->prepare("SELECT * FROM workshop_warteliste WHERE id = ?");
        $st->execute([$id]);
        return $st->fetch();
    }

    private function ersterWartender(int $terminId): array|false
    {
        $st = $this->db->prepare("SELECT * FROM workshop_warteliste WHERE termin_id = ? AND status = 'wartet' ORDER BY erstellt_am, id LIMIT 1");
        $st->execute([$terminId]);
        return $st->fetch();
    }

    /** Mail „Ein Platz ist frei“ – true, wenn verschickt */
    private function angebotMail(array $e, array $t, string $bis): bool
    {
        $email = (string) Encryption::decrypt($e['email_enc']);
        if ($email === '') return false;
        $name = (string) Encryption::decrypt($e['name']);
        $einheiten = $this->repo->findEinheiten((int) $t['id']);
        $ort = $t['ort_id'] ? $this->repo->findOrt((int) $t['ort_id']) : null;
        $ws  = new WorkshopService();
        try {
            (new Mailer())->fuerShop($e['shop_id'] ? (int) $e['shop_id'] : null)->sendeTemplate(
                $email,
                'Ein Platz ist frei: ' . $t['workshop_name'] . ' am ' . date('d.m.Y', strtotime($t['beginn'])),
                'mails/workshop_warteliste.html.twig',
                [
                    'kunde_name' => $name,
                    'vorname'    => explode(' ', $name)[0],
                    'workshop'   => $t['workshop_name'],
                    'termin_text' => WorkshopService::terminText($einheiten),
                    'einheiten'  => $einheiten,
                    'ort'        => $ort ? ['name' => $ort['name'], 'adresse' => trim(($ort['strasse'] ?? '') . ', ' . trim(($ort['plz'] ?? '') . ' ' . ($ort['ort'] ?? '')), ', ')] : null,
                    'anzahl'     => (int) $e['anzahl'],
                    'bis'        => $bis,
                    'storno_text' => $ws->stornoText($t),
                ]
            );
            return true;
        } catch (Throwable $ex) {
            Logger::log('workshop.mail_fehler', 'workshop_termine', (int) $t['id'], ['typ' => 'warteliste', 'fehler' => $ex->getMessage()], self::benutzerId(), 'error');
            return false;
        }
    }

    private static function benutzerId(): ?int
    {
        if (!empty($_SESSION['benutzer']['id'])) return (int) $_SESSION['benutzer']['id'];
        static $jarvis = null;
        $jarvis ??= (int) Database::getInstance()->query("SELECT id FROM benutzer WHERE username = 'system'")->fetchColumn();
        return $jarvis ?: null;
    }
}
