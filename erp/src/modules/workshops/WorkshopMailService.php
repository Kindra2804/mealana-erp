<?php
require_once __DIR__ . '/WorkshopService.php';
require_once __DIR__ . '/../../core/Mailer.php';
require_once __DIR__ . '/../../core/Anrede.php';
require_once __DIR__ . '/../../core/Logger.php';
require_once __DIR__ . '/../kunden/KundenService.php';

/**
 * Workshops Schritt 3a (Migration 277): Mails an die Buchenden
 *
 * - Terminzusage mit Kalenderdatei (.ics) – nach Auftrag (manuell), Shop-Import (nach den Namen) und Kasse
 *   (nur mit Kunde + E-Mail); bei Umbuchung noch einmal mit dem neuen Termin
 * - Erinnerung X Tage vorher (Vorgabe am Workshop, Standard 2) – cron/workshops.php
 * - Absage, wenn ein Termin abgesagt wird
 *
 * Eine Mail je Buchung (Auftrag oder Bon) an die Kundenadresse, nie an einzelne Teilnehmer (von denen
 * kennen wir nur den Namen). Fehler beim Versand werden nur protokolliert – Buchung/Absage gelten trotzdem.
 * Die Zeitstempel in workshop_teilnehmer verhindern doppelte Mails.
 */
class WorkshopMailService
{
    private WorkshopRepository $repo;

    /** Gleicher Text wie im Shop (nahtlos-connector, includes/workshops.php) – vom Rechtstext-Anbieter prüfen lassen */
    public const FAGG_DU  = 'Bei Workshops mit festem Termin besteht kein Rücktrittsrecht (§ 18 Abs. 1 Z 10 FAGG). Kannst du nicht teilnehmen, melde dich bitte – vielleicht freut sich jemand anderer über deinen Platz.';
    public const FAGG_SIE = 'Bei Workshops mit festem Termin besteht kein Rücktrittsrecht (§ 18 Abs. 1 Z 10 FAGG). Können Sie nicht teilnehmen, melden Sie sich bitte – vielleicht freut sich jemand anderer über Ihren Platz.';

    public function __construct()
    {
        $this->repo = (new WorkshopService())->repo();
    }

    // ── Zusage ───────────────────────────────────────────────────────────────

    /**
     * Terminzusage für eine Buchung, wenn noch nicht alle Plätze bestätigt sind.
     * @param string $art 'auftrag' | 'bon'
     * @param bool $umbuchung Betreff/Text „umgebucht“
     * @return bool true = Mail ging raus
     */
    public function zusageSenden(string $art, int $id, bool $umbuchung = false): bool
    {
        if (!WorkshopService::modulAktiv() || $id <= 0) return false;
        $plaetze = array_values(array_filter($this->repo->findPlaetzeFuerBuchung($art, $id), fn($p) => $p['termin_status'] === 'geplant'));
        $offen = array_filter($plaetze, fn($p) => $p['zusage_gesendet_am'] === null);
        if (!$offen) return false;

        // Mail zeigt alle Plätze der Buchung – künftige Termine, damit es kein Durcheinander gibt
        $plaetze = array_values(array_filter($plaetze, fn($p) => $p['beginn'] && strtotime($p['beginn']) > time()));
        if (!$plaetze) return false;

        $erg = $this->senden($art, $id, $plaetze, $umbuchung ? 'umbuchung' : 'zusage', null, true);
        if ($erg) $this->repo->markiereGesendet(array_column($plaetze, 'id'), 'zusage_gesendet_am');
        return $erg;
    }

    /** Nach dem Umbuchen: neue Zusage (mit neuer .ics), Erinnerung für den neuen Termin wieder offen */
    public function nachUmbuchung(int $teilnehmerId): void
    {
        $tn = $this->repo->findTeilnehmerById($teilnehmerId);
        if (!$tn) return;
        $this->repo->markiereGesendet([$teilnehmerId], 'zusage_gesendet_am', null);
        $this->repo->markiereGesendet([$teilnehmerId], 'erinnerung_gesendet_am', null);
        if ($tn['auftrag_id'])  $this->zusageSenden('auftrag', (int) $tn['auftrag_id'], true);
        elseif ($tn['bon_id'])  $this->zusageSenden('bon', (int) $tn['bon_id'], true);
    }

    /** Cron: hängengebliebene Zusagen der letzten Tage nachholen */
    public function offeneZusagenNachholen(): int
    {
        $n = 0;
        foreach ($this->repo->findOffeneZusagen() as $b) {
            $ok = $b['auftrag_id'] ? $this->zusageSenden('auftrag', (int) $b['auftrag_id'])
                                   : $this->zusageSenden('bon', (int) $b['bon_id']);
            if ($ok) $n++;
        }
        return $n;
    }

    // ── Erinnerung ───────────────────────────────────────────────────────────

    /** Cron: Erinnerungen verschicken. @return array{mails:int, ohne:int} */
    public function erinnerungenSenden(): array
    {
        $erg = ['mails' => 0, 'ohne' => 0];
        if (!WorkshopService::modulAktiv()) return $erg;

        $gruppen = [];
        foreach ($this->repo->findFaelligeErinnerungen(WorkshopService::ERINNERUNG_TAGE_STANDARD) as $p) {
            // erst im Erinnerungs-Zeitraum gebucht → die Zusage ist Erinnerung genug
            $fensterBeginn = strtotime($p['beginn']) - (int) $p['tage'] * 86400;
            if (strtotime($p['erstellt_am']) >= $fensterBeginn || (!$p['auftrag_id'] && !$p['bon_id'])) {
                $this->repo->markiereGesendet([(int) $p['id']], 'erinnerung_gesendet_am');
                $erg['ohne']++;
                continue;
            }
            $key = ($p['auftrag_id'] ? 'auftrag:' . $p['auftrag_id'] : 'bon:' . $p['bon_id']) . '|' . $p['termin_id'];
            $gruppen[$key][] = (int) $p['id'];
        }

        foreach ($gruppen as $key => $ids) {
            [$buchung] = explode('|', $key);
            [$art, $id] = explode(':', $buchung);
            // nur die Plätze dieses Termins (eine Erinnerung je Termin)
            $plaetze = array_values(array_filter($this->repo->findPlaetzeFuerBuchung($art, (int) $id), fn($p) => in_array((int) $p['id'], $ids, true)));
            if ($plaetze && $this->senden($art, (int) $id, $plaetze, 'erinnerung', null, false)) {
                $erg['mails']++;
            }
            // auch ohne Adresse/bei Fehler markieren: eine Erinnerung am nächsten Tag wäre zu spät/doppelt
            $this->repo->markiereGesendet($ids, 'erinnerung_gesendet_am');
        }
        return $erg;
    }

    // ── Absage ───────────────────────────────────────────────────────────────

    /** Termin abgesagt → alle Buchenden informieren. @return int Anzahl Mails */
    public function absageSenden(int $terminId, string $grund): int
    {
        if (!WorkshopService::modulAktiv()) return 0;
        $gruppen = [];
        foreach ($this->repo->findTeilnehmer($terminId, false) as $tn) {
            if ($tn['absage_gesendet_am'] !== null) continue;
            if ($tn['auftrag_id'])  $gruppen['auftrag:' . $tn['auftrag_id']][] = (int) $tn['id'];
            elseif ($tn['bon_id'])  $gruppen['bon:' . $tn['bon_id']][] = (int) $tn['id'];
        }
        $n = 0;
        foreach ($gruppen as $key => $ids) {
            [$art, $id] = explode(':', $key);
            $plaetze = array_values(array_filter($this->repo->findPlaetzeFuerBuchung($art, (int) $id), fn($p) => in_array((int) $p['id'], $ids, true)));
            if ($plaetze && $this->senden($art, (int) $id, $plaetze, 'absage', $grund, false)) {
                $this->repo->markiereGesendet($ids, 'absage_gesendet_am');
                $n++;
            }
        }
        return $n;
    }

    // ── intern ───────────────────────────────────────────────────────────────

    /**
     * Empfänger, Name und Absender einer Buchung – null, wenn es keine Adresse gibt
     * (Laufkunde an der Kasse, Auftrag ohne E-Mail, stornierter Auftrag).
     */
    private function kontakt(string $art, int $id): ?array
    {
        if ($art === 'auftrag') {
            $a = $this->repo->findAuftragFuerMail($id);
            if (!$a || $a['lieferstatus'] === 'storniert') return null;
            $kd = json_decode($a['kunden_snapshot'] ?? '{}', true) ?: [];
            $email = trim((string) ($kd['email'] ?? ''));
            if ($email === '') return null;
            // Manuelle Aufträge frieren oft nur „name“ ein → Vor-/Nachname/Anrede aus dem Kundenstamm (für „Hallo Anna,“)
            if (empty($kd['vorname']) && !empty($a['kunden_id'])) {
                $k = (new KundenService())->getById((int) $a['kunden_id']);
                foreach (['vorname', 'nachname', 'anrede'] as $f) {
                    if ($k && empty($kd[$f])) $kd[$f] = $k[$f] ?? '';
                }
            }
            $name = !empty($kd['firma']) ? $kd['firma'] : trim(($kd['vorname'] ?? '') . ' ' . ($kd['nachname'] ?? ''));
            return [
                'email' => $email, 'name' => $name ?: ($kd['name'] ?? ''), 'vorname' => $kd['vorname'] ?? '',
                'nachname' => $kd['nachname'] ?? '', 'anrede' => $kd['anrede'] ?? '',
                'beleg' => $a['auftrag_nr'],
                // „Bezahlung vor Ort“ (Shop-Zahlungsart nahtlos_vor_ort bzw. Auftrag mit Barzahlung), noch offen
                'vor_ort' => $a['zahlungsart'] === 'bar' && !in_array($a['zahlungsstatus'], ['bezahlt', 'ueberbezahlt'], true),
                'mailer' => (new Mailer())->fuerShop((int) ($a['shop_id'] ?? 0) ?: null)->fuerPartnerAuftrag($a),
            ];
        }
        $kundeId = $this->repo->findBonKunde($id);
        $k = $kundeId ? (new KundenService())->getById($kundeId) : null;
        if (!$k || !empty($k['ist_laufkunde']) || trim((string) ($k['email'] ?? '')) === '') return null;
        $st = $this->repo->db()->prepare("SELECT bon_nr FROM kassen_bons WHERE id = ?");
        $st->execute([$id]);
        return [
            'email' => trim($k['email']),
            'name' => !empty($k['ist_firma']) && !empty($k['firmenname']) ? $k['firmenname'] : trim(($k['vorname'] ?? '') . ' ' . ($k['nachname'] ?? '')),
            'vorname' => $k['vorname'] ?? '', 'nachname' => $k['nachname'] ?? '', 'anrede' => $k['anrede'] ?? '',
            'beleg' => (string) $st->fetchColumn(),
            'vor_ort' => false,
            'mailer' => new Mailer(),
        ];
    }

    /** Termine der Plätze für Mail + .ics aufbereiten (je Termin einmal, mit den Namen) */
    private function termineAufbereiten(array $plaetze): array
    {
        $termine = [];
        foreach ($plaetze as $p) {
            $tid = (int) $p['termin_id'];
            if (!isset($termine[$tid])) {
                $t = $this->repo->findTermin($tid);
                if (!$t) continue;
                $einheiten = $this->repo->findEinheiten($tid);
                $vg  = (new WorkshopService())->vorgaben((int) $t['vater_id']);
                $ort = $t['ort_id'] ? $this->repo->findOrt((int) $t['ort_id']) : null;
                $termine[$tid] = [
                    'id'          => $tid,
                    'workshop'    => $t['workshop_name'],
                    'termin_text' => WorkshopService::terminText($einheiten),
                    'einheiten'   => $einheiten,
                    'ort'         => $ort ? [
                        'name'    => $ort['name'],
                        'adresse' => trim(($ort['strasse'] ?? '') . ', ' . trim(($ort['plz'] ?? '') . ' ' . ($ort['ort'] ?? '')), ', '),
                        'hinweis' => $ort['hinweis'] ?? '',
                    ] : null,
                    'hinweis'     => $t['hinweis'] ?? '',
                    'mitbringen'  => $vg['hinweis_mitbringen'] ?? '',
                    'material_inklusive' => (bool) $vg['material_inklusive'],
                    'abgesagt_grund' => $t['abgesagt_grund'] ?? '',
                    'storno_text' => (new WorkshopService())->stornoText($t),
                    'teilnehmer'  => [],
                    'namen_fehlen' => 0,
                ];
            }
            $name = WorkshopService::name($p['name']);
            if ($name === '' || $name === WorkshopService::NAME_FOLGT) {
                $termine[$tid]['namen_fehlen']++;
                $termine[$tid]['teilnehmer'][] = null;
            } else {
                $termine[$tid]['teilnehmer'][] = $name;
            }
        }
        return array_values($termine);
    }

    private function senden(string $art, int $id, array $plaetze, string $typ, ?string $grund, bool $mitIcs): bool
    {
        $k = $this->kontakt($art, $id);
        if (!$k) return false;
        $termine = $this->termineAufbereiten($plaetze);
        if (!$termine) return false;

        $erster = $termine[0];
        $datum  = $erster['einheiten'] ? date('d.m.Y', strtotime($erster['einheiten'][0]['beginn'])) : '';
        $titel  = count($termine) === 1 ? $erster['workshop'] . ($datum ? " am $datum" : '') : count($termine) . ' Workshop-Termine';
        $betreff = match ($typ) {
            'zusage'     => Anrede::t('Deine Anmeldung: ', 'Ihre Anmeldung: ') . $titel,
            'umbuchung'  => 'Umgebucht: ' . $titel,
            'erinnerung' => 'Erinnerung: ' . $titel,
            'absage'     => 'Abgesagt: ' . $titel,
        };

        $anhaenge = [];
        $icsDatei = null;
        if ($mitIcs) {
            $icsDatei = sys_get_temp_dir() . '/nahtlos_ws_' . bin2hex(random_bytes(6)) . '.ics';
            file_put_contents($icsDatei, self::ics($termine, $k['mailer']->absender()['adresse'] ?? ''));
            $anhaenge[] = ['pfad' => $icsDatei, 'name' => 'workshop.ics', 'typ' => 'text/calendar; charset=utf-8; method=PUBLISH'];
        }

        try {
            $k['mailer']->sendeTemplate($k['email'], $betreff, 'mails/workshop.html.twig', [
                'typ'        => $typ,
                'kunde_name' => $k['name'],
                'vorname'    => $k['vorname'],
                'nachname'   => $k['nachname'],
                'anrede'     => $k['anrede'],
                'beleg_nr'   => $k['beleg'],
                'termine'    => $termine,
                'storno_texte' => array_values(array_unique(array_filter(array_column($termine, 'storno_text')))),
                'grund'      => $grund,
                'fagg_text'  => Anrede::t(self::FAGG_DU, self::FAGG_SIE),
                'mit_ics'    => $mitIcs,
                'vor_ort'    => $k['vor_ort'],
            ], $anhaenge);
            Logger::log('workshop.mail_' . $typ, $art === 'bon' ? 'kassen_bons' : 'auftraege', $id,
                        ['termine' => array_column($termine, 'id'), 'plaetze' => count($plaetze)], self::benutzerId());
            return true;
        } catch (Throwable $e) {
            Logger::log('workshop.mail_fehler', $art === 'bon' ? 'kassen_bons' : 'auftraege', $id,
                        ['typ' => $typ, 'fehler' => $e->getMessage()], self::benutzerId(), 'error');
            return false;
        } finally {
            if ($icsDatei && is_file($icsDatei)) @unlink($icsDatei);
        }
    }

    /** Cron/CLI ohne Session → Jarvis (Logger braucht einen Benutzer) */
    private static function benutzerId(): ?int
    {
        if (!empty($_SESSION['benutzer']['id'])) return (int) $_SESSION['benutzer']['id'];
        static $jarvis = null;
        $jarvis ??= (int) Database::getInstance()->query("SELECT id FROM benutzer WHERE username = 'system'")->fetchColumn();
        return $jarvis ?: null;
    }

    // ── Kalenderdatei ────────────────────────────────────────────────────────

    /**
     * iCalendar (RFC 5545): je Termin-Teil ein Ereignis, Zeiten in UTC (braucht keine Zeitzonen-Tabelle).
     * UID bleibt je Teil gleich → Kalender ersetzt den Eintrag bei einer neuen Zusage statt ihn zu verdoppeln.
     */
    public static function ics(array $termine, string $absender = ''): string
    {
        $esc = fn(string $s) => str_replace(["\\", ";", ",", "\r\n", "\n"], ["\\\\", "\\;", "\\,", "\\n", "\\n"], $s);
        $utc = fn(string $zeit) => (new DateTime($zeit))->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
        $domain = str_contains($absender, '@') ? substr($absender, strpos($absender, '@') + 1) : 'nahtlos.local';

        $z = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//NAHTLOS//Workshops//DE', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH'];
        foreach ($termine as $t) {
            $ort = $t['ort'] ? trim($t['ort']['name'] . ($t['ort']['adresse'] ? ', ' . $t['ort']['adresse'] : '')) : '';
            $text = array_filter([
                $t['hinweis'] ?? '',
                !empty($t['ort']['hinweis']) ? $t['ort']['hinweis'] : '',
                !empty($t['mitbringen']) ? 'Bitte mitbringen: ' . $t['mitbringen'] : '',
            ]);
            $anzahl = count($t['einheiten']);
            foreach ($t['einheiten'] as $i => $e) {
                $z[] = 'BEGIN:VEVENT';
                $z[] = 'UID:ws-' . $t['id'] . '-' . ($i + 1) . '@' . $domain;
                $z[] = 'DTSTAMP:' . gmdate('Ymd\THis\Z');
                $z[] = 'DTSTART:' . $utc($e['beginn']);
                $z[] = 'DTEND:' . $utc($e['ende']);
                $z[] = 'SUMMARY:' . $esc($t['workshop'] . ($anzahl > 1 ? ' (Teil ' . ($i + 1) . '/' . $anzahl . ')' : ''));
                if ($ort !== '')  $z[] = 'LOCATION:' . $esc($ort);
                if ($text)        $z[] = 'DESCRIPTION:' . $esc(implode("\n", $text));
                $z[] = 'END:VEVENT';
            }
        }
        $z[] = 'END:VCALENDAR';
        // Zeilen über 75 Zeichen falten (Bytes; nie mitten in einem UTF-8-Zeichen)
        $aus = [];
        foreach ($z as $zeile) {
            while (strlen($zeile) > 75) {
                $teil = mb_strcut($zeile, 0, 75, 'UTF-8');
                $aus[] = $teil;
                $zeile = ' ' . substr($zeile, strlen($teil));
            }
            $aus[] = $zeile;
        }
        return implode("\r\n", $aus) . "\r\n";
    }
}
