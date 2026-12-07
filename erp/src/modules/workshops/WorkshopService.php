<?php
require_once __DIR__ . '/WorkshopRepository.php';
require_once __DIR__ . '/../../core/Logger.php';
require_once __DIR__ . '/../../core/Encryption.php';
require_once __DIR__ . '/../../core/Lizenz.php';
require_once __DIR__ . '/../varianten/VariantenService.php';
require_once __DIR__ . '/../varianten/VariantenRepository.php';
require_once __DIR__ . '/../artikel/ArtikelService.php';

/**
 * Workshops & Kurse (Migration 276, Entwürfe docs/design/workshop_*_mockup.svg)
 *
 * - Termin anlegen = Kind-Artikel mit Achse „Termin“ + workshop_termine + Einheiten (1..n, mehrtägig)
 * - Name des Kindes = „Workshop – Sa 09.01.2027, 10:00–13:00“ → steht so auf Bon/Rechnung
 * - Plätze: plaetze_max minus Teilnehmer mit status 'gebucht'; Buchung sperrt die Terminzeile (FOR UPDATE)
 * - Gast-Kursleitung auf eigene Rechnung: das Termin-Kind gehört dem Partner (Fremdrechnung) → Kasse/Belege
 *   behandeln es wie jeden Partner-Artikel
 */
class WorkshopService
{
    private WorkshopRepository $repo;

    private const WOCHENTAGE = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];

    public function __construct()
    {
        $this->repo = new WorkshopRepository();
    }

    public function repo(): WorkshopRepository
    {
        return $this->repo;
    }

    public static function modulAktiv(): bool
    {
        return Lizenz::hat('workshops');
    }

    // ── Anzeige-Helfer ───────────────────────────────────────────────────────

    /** „Sa 09.01.2027, 10:00–13:00“ bzw. „Fr 22.01. + Fr 29.01.2027, 18:00–21:00“ */
    public static function terminText(array $einheiten): string
    {
        if (!$einheiten) return '';
        $zeit = fn($e) => date('H:i', strtotime($e['beginn'])) . '–' . date('H:i', strtotime($e['ende']));
        $tag  = fn($e, $mitJahr) => self::WOCHENTAGE[(int) date('w', strtotime($e['beginn']))] . ' '
                                    . date($mitJahr ? 'd.m.Y' : 'd.m.', strtotime($e['beginn']));
        if (count($einheiten) === 1) {
            return $tag($einheiten[0], true) . ', ' . $zeit($einheiten[0]);
        }
        $gleicheZeit = count(array_unique(array_map($zeit, $einheiten))) === 1;
        $teile = [];
        $letzter = count($einheiten) - 1;
        foreach ($einheiten as $i => $e) {
            $teile[] = $tag($e, $i === $letzter) . ($gleicheZeit ? '' : ' ' . $zeit($e));
        }
        return implode(' + ', $teile) . ($gleicheZeit ? ', ' . $zeit($einheiten[0]) : '');
    }

    /** Kurzform für Achsenwert (max. 100 Zeichen) */
    private static function wertText(array $einheiten): string
    {
        return mb_substr(self::terminText($einheiten), 0, 100);
    }

    /** Ende der Buchungsfrist oder null (= bis Beginn) */
    public static function buchungsschluss(array $termin): ?string
    {
        if (empty($termin['beginn'])) return null;
        $h = $termin['buchungsschluss_stunden'];
        return $h === null ? $termin['beginn'] : date('Y-m-d H:i:s', strtotime($termin['beginn']) - (int) $h * 3600);
    }

    /** Status für Anzeige: abgesagt | vorbei | voll | geschlossen | mindestzahl | offen */
    public static function anzeigeStatus(array $t): string
    {
        if ($t['status'] === 'abgesagt') return 'abgesagt';
        if (!empty($t['beginn']) && strtotime($t['beginn']) < time()) return 'vorbei';
        if ((int) $t['gebucht'] >= (int) $t['plaetze_max']) return 'voll';
        $schluss = self::buchungsschluss($t);
        if ($schluss && strtotime($schluss) < time()) return 'geschlossen';
        if ($t['plaetze_min'] !== null && (int) $t['gebucht'] < (int) $t['plaetze_min']) return 'mindestzahl';
        return 'offen';
    }

    public static function freiePlaetze(array $t): int
    {
        return max(0, (int) $t['plaetze_max'] - (int) $t['gebucht']);
    }

    /** Darf (noch) gebucht werden? Kasse/Auftrag dürfen auch nach Buchungsschluss (Babsi entscheidet), Shop nicht */
    public static function buchbar(array $t, bool $buchungsschlussBeachten = true): bool
    {
        if ($t['status'] !== 'geplant' || empty($t['artikel_aktiv'])) return false;
        if (empty($t['beginn']) || strtotime($t['beginn']) < time()) return false;
        if ($buchungsschlussBeachten) {
            $schluss = self::buchungsschluss($t);
            if ($schluss && strtotime($schluss) < time()) return false;
        }
        return self::freiePlaetze($t) > 0;
    }

    public static function name(?string $verschluesselt): string
    {
        if ($verschluesselt === null) return '';
        return (string) Encryption::decrypt($verschluesselt);
    }

    // ── Vorgaben ─────────────────────────────────────────────────────────────

    public function vorgaben(int $vaterId): array
    {
        $v = $this->repo->findVorgaben($vaterId);
        return $v ?: [
            'artikel_id' => $vaterId, 'plaetze_max' => 8, 'plaetze_min' => null, 'buchungsschluss_stunden' => 48,
            'ort_id' => $this->repo->standardOrtId(), 'beginn_zeit' => '10:00:00', 'dauer_minuten' => 180,
            'vor_ort_zahlen' => 1, 'material_inklusive' => 0, 'hinweis_mitbringen' => null,
        ];
    }

    public function speichereVorgaben(int $vaterId, array $in): array
    {
        $d = [
            'plaetze_max'             => (int) ($in['plaetze_max'] ?? 0),
            'plaetze_min'             => self::intOderNull($in['plaetze_min'] ?? null),
            'buchungsschluss_stunden' => self::stundenAus($in),
            'ort_id'                  => self::intOderNull($in['ort_id'] ?? null),
            'beginn_zeit'             => self::zeitOderNull($in['beginn_zeit'] ?? null),
            'dauer_minuten'           => self::dauerAus($in['dauer'] ?? null),
            'vor_ort_zahlen'          => !empty($in['vor_ort_zahlen']) ? 1 : 0,
            'material_inklusive'      => !empty($in['material_inklusive']) ? 1 : 0,
            'hinweis_mitbringen'      => self::textOderNull($in['hinweis_mitbringen'] ?? null, 500),
        ];
        $fehler = $this->pruefePlaetze($d['plaetze_max'], $d['plaetze_min']);
        if ($fehler) return ['erfolg' => false, 'fehler' => $fehler];
        $this->repo->speichereVorgaben($vaterId, $d);
        Logger::log('workshop.vorgaben', 'artikel', $vaterId, $d);
        return ['erfolg' => true];
    }

    // ── Termine ──────────────────────────────────────────────────────────────

    /**
     * Termin anlegen. $in: einheiten[] {datum, von, bis}, plaetze_max, plaetze_min, buchungsschluss_*,
     * ort_id, leitung_art, leitung_*, honorar_*, hinweis
     */
    public function terminAnlegen(int $vaterId, array $in): array
    {
        $artikelService = new ArtikelService();
        $vater = $artikelService->findById($vaterId);
        if (!$vater || !empty($vater['vaterartikel_id']) || !$this->repo->istWorkshopArtikel($vaterId)) {
            return ['erfolg' => false, 'fehler' => 'Termine gibt es nur bei Artikeln vom Typ „Workshop“.'];
        }
        $pruef = $this->pruefeTermin($in);
        if (!$pruef['erfolg']) return $pruef;
        [$einheiten, $daten] = [$pruef['einheiten'], $pruef['daten']];

        $achseId = $this->repo->terminAchseId();
        if (!$achseId) return ['erfolg' => false, 'fehler' => 'Achse „Termin“ fehlt (Migration 276).'];

        $db = $this->repo->db();
        $db->beginTransaction();
        try {
            $vRepo = new VariantenRepository();
            // Achse „Termin“ am Workshop (einmalig)
            $hatAchse = false;
            foreach ($vRepo->findAchsenByArtikelId($vaterId) as $a) {
                if ((int) $a['achse_id'] === $achseId) $hatAchse = true;
            }
            if (!$hatAchse) {
                $vRepo->insertArtikelAchse(['artikel_id' => $vaterId, 'achse_id' => $achseId, 'sort_order' => 0]);
            }
            $wertId = $vRepo->insertWert([
                'artikel_id' => $vaterId, 'achse_id' => $achseId,
                'wert' => self::wertText($einheiten), 'sort_order' => self::sortWert($einheiten[0]['beginn']),
            ]);

            $nr  = $this->repo->naechsteTerminNummer($vaterId, $vater['artikelnummer']);
            if (mb_strlen($nr) > 30) {
                throw new RuntimeException('Die Artikelnummer des Workshops ist zu lang für Termin-Nummern (max. 26 Zeichen).');
            }
            $erg = (new VariantenService())->erstelleKombinationen($vater, false, [[
                'key' => (string) $wertId, 'artikelnummer' => $nr,
                'name' => $this->kindName($vater['name'], $einheiten),
            ]]);
            $kindId = (int) $erg['ids'][0];
            $artikelService->kopiereVaterRelationenZuKindern($vaterId, [$kindId], $erg['preisAnpassungen'] ?? []);

            $terminId = $this->repo->insertTermin($kindId, $vaterId, $daten);
            $this->repo->ersetzeEinheiten($terminId, $einheiten);
            $this->eigentuemerSetzen($kindId, $daten, $vater);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            return ['erfolg' => false, 'fehler' => $e->getMessage()];
        }
        Logger::log('workshop.termin_anlegen', 'workshop_termine', $terminId, ['artikel_id' => $kindId, 'termin' => self::terminText($einheiten)]);
        return ['erfolg' => true, 'termin_id' => $terminId, 'artikel_id' => $kindId];
    }

    /**
     * Serie: gleicher Termin alle X Tage, N-mal (z. B. jeden Samstag, 6 Wochen).
     * Mehrtägige Termine werden als Ganzes verschoben.
     */
    public function serieAnlegen(int $vaterId, array $in, int $anzahl, int $abstandTage): array
    {
        if ($anzahl < 1 || $anzahl > 52) return ['erfolg' => false, 'fehler' => 'Anzahl 1 bis 52.'];
        if ($abstandTage < 1 || $abstandTage > 365) return ['erfolg' => false, 'fehler' => 'Abstand 1 bis 365 Tage.'];
        $angelegt = 0;
        for ($i = 0; $i < $anzahl; $i++) {
            $kopie = $in;
            foreach ($kopie['einheiten'] as &$e) {
                $e['datum'] = date('Y-m-d', strtotime(($e['datum'] ?? '') . ' +' . ($i * $abstandTage) . ' days'));
            }
            unset($e);
            $erg = $this->terminAnlegen($vaterId, $kopie);
            if (!$erg['erfolg']) {
                return ['erfolg' => $angelegt > 0, 'angelegt' => $angelegt,
                        'fehler' => "Termin " . ($i + 1) . ": " . $erg['fehler'] . ($angelegt ? " ($angelegt davor angelegt)" : '')];
            }
            $angelegt++;
        }
        return ['erfolg' => true, 'angelegt' => $angelegt];
    }

    public function terminAendern(int $terminId, array $in): array
    {
        $t = $this->repo->findTermin($terminId);
        if (!$t) return ['erfolg' => false, 'fehler' => 'Termin nicht gefunden.'];
        $pruef = $this->pruefeTermin($in);
        if (!$pruef['erfolg']) return $pruef;
        [$einheiten, $daten] = [$pruef['einheiten'], $pruef['daten']];
        if ($daten['plaetze_max'] < (int) $t['gebucht']) {
            return ['erfolg' => false, 'fehler' => "Es sind schon {$t['gebucht']} Plätze gebucht – weniger Plätze geht nicht."];
        }
        $vater = (new ArtikelService())->findById((int) $t['vater_id']);

        $db = $this->repo->db();
        $db->beginTransaction();
        try {
            $this->repo->updateTermin($terminId, $daten);
            $this->repo->ersetzeEinheiten($terminId, $einheiten);
            $this->eigentuemerSetzen((int) $t['artikel_id'], $daten, $vater, $this->kindName($vater['name'], $einheiten), (bool) $t['artikel_aktiv']);
            $achseId = $this->repo->terminAchseId();
            $wertId  = $achseId ? $this->repo->findTerminWertId((int) $t['artikel_id'], $achseId) : null;
            if ($wertId) $this->repo->updateWert($wertId, self::wertText($einheiten), self::sortWert($einheiten[0]['beginn']));
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            return ['erfolg' => false, 'fehler' => $e->getMessage()];
        }
        require_once __DIR__ . '/../preise/PreisService.php';
        PreisService::fuerShopMarkieren((int) $t['vater_id']);
        Logger::log('workshop.termin_aendern', 'workshop_termine', $terminId, ['termin' => self::terminText($einheiten)]);
        return ['erfolg' => true];
    }

    /** Löschen nur ohne Teilnehmer und ohne Verkauf, sonst absagen */
    public function terminLoeschen(int $terminId): array
    {
        $t = $this->repo->findTermin($terminId);
        if (!$t) return ['erfolg' => false, 'fehler' => 'Termin nicht gefunden.'];
        if ($this->repo->findTeilnehmer($terminId)) {
            return ['erfolg' => false, 'fehler' => 'Für diesen Termin gibt es schon Anmeldungen – bitte absagen statt löschen.'];
        }
        $achseId = $this->repo->terminAchseId();
        $wertId  = $achseId ? $this->repo->findTerminWertId((int) $t['artikel_id'], $achseId) : null;
        $erg = (new ArtikelService())->loescheEndgueltig((int) $t['artikel_id']);
        if (!$erg['erfolg']) return $erg;
        if ($wertId) $this->repo->loescheWertWennUnbenutzt($wertId);
        Logger::log('workshop.termin_loeschen', 'artikel', (int) $t['vater_id'], ['termin' => $t['artikel_name']]);
        return ['erfolg' => true];
    }

    /**
     * Absagen: Termin bleibt (Belege!), Kind wird inaktiv → nicht mehr verkäuflich, im Shop weg.
     * Rückerstattung/Mails an Teilnehmer folgen in Schritt 3 – bis dahin über Auftrag/Kasse.
     */
    public function terminAbsagen(int $terminId, string $grund): array
    {
        $t = $this->repo->findTermin($terminId);
        if (!$t) return ['erfolg' => false, 'fehler' => 'Termin nicht gefunden.'];
        if (trim($grund) === '') return ['erfolg' => false, 'fehler' => 'Bitte einen Grund angeben.'];
        $this->repo->setzeStatus($terminId, 'abgesagt', mb_substr(trim($grund), 0, 500));
        $this->repo->db()->prepare("UPDATE artikel SET aktiv = 0 WHERE id = :id")->execute(['id' => $t['artikel_id']]);
        require_once __DIR__ . '/../preise/PreisService.php';
        PreisService::fuerShopMarkieren((int) $t['vater_id']);
        Logger::log('workshop.termin_absagen', 'workshop_termine', $terminId, ['grund' => $grund, 'teilnehmer' => (int) $t['gebucht']]);
        return ['erfolg' => true, 'teilnehmer' => (int) $t['gebucht']];
    }

    public function terminReaktivieren(int $terminId): array
    {
        $t = $this->repo->findTermin($terminId);
        if (!$t) return ['erfolg' => false, 'fehler' => 'Termin nicht gefunden.'];
        $this->repo->setzeStatus($terminId, 'geplant', null);
        $this->repo->db()->prepare("UPDATE artikel SET aktiv = 1 WHERE id = :id")->execute(['id' => $t['artikel_id']]);
        require_once __DIR__ . '/../preise/PreisService.php';
        PreisService::fuerShopMarkieren((int) $t['vater_id']);
        Logger::log('workshop.termin_reaktivieren', 'workshop_termine', $terminId);
        return ['erfolg' => true];
    }

    // ── Teilnehmer ───────────────────────────────────────────────────────────

    /**
     * Plätze buchen (je Name ein Platz). Läuft in der Transaktion des Aufrufers, wenn eine offen ist
     * (Auftrag/Bon speichern) – dann sperrt FOR UPDATE die Terminzeile bis zu deren Commit.
     *
     * @param string[] $namen
     * @param array $kontext quelle, kunde_id, auftrag_id, auftrag_position_id, bon_id, bon_position_id, erstellt_von
     */
    public function teilnehmerBuchen(int $terminId, array $namen, array $kontext, bool $ueberbuchenErlaubt = false): array
    {
        $namen = array_values(array_filter(array_map(fn($n) => mb_substr(trim((string) $n), 0, 150), $namen), fn($n) => $n !== ''));
        if (!$namen) return ['erfolg' => false, 'fehler' => 'Bitte für jeden Platz einen Namen eintragen.'];

        $db = $this->repo->db();
        $eigeneTransaktion = !$db->inTransaction();
        if ($eigeneTransaktion) $db->beginTransaction();
        try {
            $t = $this->repo->sperreUndZaehle($terminId);
            if (!$t) throw new RuntimeException('Termin nicht gefunden.');
            if ($t['status'] !== 'geplant') throw new RuntimeException('Der Termin ist abgesagt.');
            $frei = (int) $t['plaetze_max'] - $t['gebucht'];
            if (!$ueberbuchenErlaubt && count($namen) > $frei) {
                throw new RuntimeException($frei === 1 ? 'Nur noch 1 Platz frei.' : ($frei <= 0 ? 'Der Termin ist ausgebucht.' : "Nur noch $frei Plätze frei."));
            }
            $ids = [];
            foreach ($namen as $name) {
                $ids[] = $this->repo->insertTeilnehmer($kontext + ['termin_id' => $terminId, 'name' => Encryption::encrypt($name)]);
            }
            if ($eigeneTransaktion) $db->commit();
        } catch (Throwable $e) {
            if ($eigeneTransaktion && $db->inTransaction()) $db->rollBack();
            return ['erfolg' => false, 'fehler' => $e->getMessage()];
        }
        return ['erfolg' => true, 'ids' => $ids];
    }

    public function namenAendern(int $teilnehmerId, string $name): array
    {
        $name = mb_substr(trim($name), 0, 150);
        if ($name === '') return ['erfolg' => false, 'fehler' => 'Name fehlt.'];
        $this->repo->setzeName($teilnehmerId, Encryption::encrypt($name));
        Logger::log('workshop.teilnehmer_name', 'workshop_teilnehmer', $teilnehmerId);
        return ['erfolg' => true];
    }

    public function anwesendSetzen(int $teilnehmerId, ?bool $anwesend): array
    {
        $this->repo->setzeAnwesend($teilnehmerId, $anwesend === null ? null : (int) $anwesend);
        return ['erfolg' => true];
    }

    /** Teilnehmer abmelden (Platz wird frei). Stornogebühr/Erstattung kommt mit Schritt 3. */
    public function teilnehmerStornieren(int $teilnehmerId, string $grund): array
    {
        $tn = $this->repo->findTeilnehmerById($teilnehmerId);
        if (!$tn || $tn['status'] !== 'gebucht') return ['erfolg' => false, 'fehler' => 'Anmeldung nicht gefunden oder schon storniert.'];
        $this->repo->storniereTeilnehmer($teilnehmerId, mb_substr(trim($grund), 0, 500) ?: null);
        Logger::log('workshop.teilnehmer_storno', 'workshop_teilnehmer', $teilnehmerId, ['termin_id' => $tn['termin_id'], 'grund' => $grund]);
        return ['erfolg' => true];
    }

    /** Umbuchen auf einen anderen Termin desselben Workshops (Preis bleibt, Beleg bleibt) */
    public function teilnehmerUmbuchen(int $teilnehmerId, int $neuerTerminId): array
    {
        $tn = $this->repo->findTeilnehmerById($teilnehmerId);
        $alt = $tn ? $this->repo->findTermin((int) $tn['termin_id']) : false;
        $neu = $this->repo->findTermin($neuerTerminId);
        if (!$tn || $tn['status'] !== 'gebucht' || !$alt || !$neu) return ['erfolg' => false, 'fehler' => 'Termin oder Anmeldung nicht gefunden.'];
        if ((int) $alt['vater_id'] !== (int) $neu['vater_id']) return ['erfolg' => false, 'fehler' => 'Nur auf einen Termin desselben Workshops.'];

        $db = $this->repo->db();
        $db->beginTransaction();
        try {
            $z = $this->repo->sperreUndZaehle($neuerTerminId);
            if ($z['status'] !== 'geplant') throw new RuntimeException('Der neue Termin ist abgesagt.');
            if ($z['gebucht'] >= (int) $z['plaetze_max']) throw new RuntimeException('Der neue Termin ist voll.');
            $this->repo->verschiebeTeilnehmer($teilnehmerId, $neuerTerminId);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            return ['erfolg' => false, 'fehler' => $e->getMessage()];
        }
        Logger::log('workshop.teilnehmer_umbuchen', 'workshop_teilnehmer', $teilnehmerId, ['von' => $alt['artikel_name'], 'nach' => $neu['artikel_name']]);
        return ['erfolg' => true];
    }

    // ── intern ───────────────────────────────────────────────────────────────

    private function kindName(string $vaterName, array $einheiten): string
    {
        return mb_substr($vaterName . ' – ' . self::terminText($einheiten), 0, 255);
    }

    /** Sortierung der Achsenwerte nach Datum (Minuten seit 2020 passen in INT) */
    private static function sortWert(string $beginn): int
    {
        return max(0, intdiv(strtotime($beginn) - strtotime('2020-01-01'), 60));
    }

    /** Gast auf eigene Rechnung → Termin-Kind gehört dem Partner, sonst wie der Workshop */
    private function eigentuemerSetzen(int $kindId, array $daten, array $vater, ?string $name = null, bool $aktiv = true): void
    {
        if ($daten['leitung_art'] === 'gast_partner' && $daten['leitung_partner_id']) {
            $partnerId = (int) $daten['leitung_partner_id'];
            $modus = 'fremdrechnung';
        } else {
            $st = $this->repo->db()->prepare("SELECT partner_id, partner_modus FROM artikel WHERE id = :id");
            $st->execute(['id' => $vater['id']]);
            $v = $st->fetch();
            $partnerId = $v && $v['partner_id'] ? (int) $v['partner_id'] : null;
            $modus = $v['partner_modus'] ?? 'eigen';
        }
        if ($name === null) {
            $st = $this->repo->db()->prepare("SELECT name FROM artikel WHERE id = :id");
            $st->execute(['id' => $kindId]);
            $name = (string) $st->fetchColumn();
        }
        $this->repo->aktualisiereTerminArtikel($kindId, $name, $aktiv, $partnerId, $modus);
    }

    /** Eingaben prüfen und in DB-Form bringen */
    private function pruefeTermin(array $in): array
    {
        $einheiten = [];
        foreach ($in['einheiten'] ?? [] as $e) {
            $datum = trim((string) ($e['datum'] ?? ''));
            $von   = self::zeitOderNull($e['von'] ?? null);
            $bis   = self::zeitOderNull($e['bis'] ?? null);
            if ($datum === '' && !$von && !$bis) continue;
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum) || !$von || !$bis) {
                return ['erfolg' => false, 'fehler' => 'Bitte bei jedem Teil Datum, Beginn und Ende angeben.'];
            }
            $beginn = "$datum $von";
            $ende   = "$datum $bis";
            if (strtotime($ende) <= strtotime($beginn)) {
                return ['erfolg' => false, 'fehler' => 'Das Ende muss nach dem Beginn liegen (' . date('d.m.Y', strtotime($datum)) . ').'];
            }
            $einheiten[] = ['beginn' => $beginn, 'ende' => $ende];
        }
        if (!$einheiten) return ['erfolg' => false, 'fehler' => 'Bitte mindestens einen Termin-Teil (Datum + Uhrzeit) angeben.'];
        usort($einheiten, fn($a, $b) => strcmp($a['beginn'], $b['beginn']));

        $art = in_array($in['leitung_art'] ?? '', ['eigen', 'gast_honorar', 'gast_partner'], true) ? $in['leitung_art'] : 'eigen';
        $daten = [
            'plaetze_max'             => (int) ($in['plaetze_max'] ?? 0),
            'plaetze_min'             => self::intOderNull($in['plaetze_min'] ?? null),
            'buchungsschluss_stunden' => self::stundenAus($in),
            'ort_id'                  => self::intOderNull($in['ort_id'] ?? null),
            'leitung_art'             => $art,
            'leitung_benutzer_id'     => $art === 'eigen' ? self::intOderNull($in['leitung_benutzer_id'] ?? null) : null,
            'leitung_name'            => $art === 'gast_honorar' ? self::textOderNull($in['leitung_name'] ?? null, 150) : null,
            'leitung_partner_id'      => $art === 'gast_partner' ? self::intOderNull($in['leitung_partner_id'] ?? null) : null,
            'honorar_betrag'          => $art === 'gast_honorar' ? self::betragOderNull($in['honorar_betrag'] ?? null) : null,
            'honorar_je'              => $art === 'gast_honorar' && in_array($in['honorar_je'] ?? '', ['termin', 'teilnehmer'], true) ? $in['honorar_je'] : null,
            'hinweis'                 => self::textOderNull($in['hinweis'] ?? null, 500),
        ];
        $fehler = $this->pruefePlaetze($daten['plaetze_max'], $daten['plaetze_min']);
        if ($fehler) return ['erfolg' => false, 'fehler' => $fehler];
        if ($art === 'gast_honorar' && !$daten['leitung_name']) return ['erfolg' => false, 'fehler' => 'Bitte den Namen der Gast-Kursleitung angeben.'];
        if ($art === 'gast_partner' && !$daten['leitung_partner_id']) return ['erfolg' => false, 'fehler' => 'Bitte den Partner (Kursleitung auf eigene Rechnung) wählen.'];
        return ['erfolg' => true, 'einheiten' => $einheiten, 'daten' => $daten];
    }

    private function pruefePlaetze(int $max, ?int $min): ?string
    {
        if ($max < 1 || $max > 999) return 'Plätze: bitte 1 bis 999.';
        if ($min !== null && $min > $max) return 'Die Mindestzahl kann nicht größer als die Plätze sein.';
        return null;
    }

    /** Buchungsschluss aus Formular: buchungsschluss_wert + buchungsschluss_einheit (tage|stunden), leer = bis Beginn */
    private static function stundenAus(array $in): ?int
    {
        $wert = trim((string) ($in['buchungsschluss_wert'] ?? ''));
        if ($wert === '') return null;
        $faktor = ($in['buchungsschluss_einheit'] ?? 'tage') === 'stunden' ? 1 : 24;
        return max(0, (int) $wert) * $faktor;
    }

    private static function dauerAus($wert): ?int
    {
        $wert = trim((string) $wert);
        if ($wert === '') return null;
        if (preg_match('/^(\d{1,2}):(\d{2})$/', $wert, $m)) return (int) $m[1] * 60 + (int) $m[2];
        return max(0, (int) round((float) str_replace(',', '.', $wert) * 60));
    }

    private static function intOderNull($v): ?int
    {
        $v = trim((string) $v);
        return $v === '' ? null : (int) $v;
    }

    private static function textOderNull($v, int $max): ?string
    {
        $v = trim((string) $v);
        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    private static function betragOderNull($v): ?float
    {
        $v = trim(str_replace(',', '.', (string) $v));
        return $v === '' ? null : round((float) $v, 2);
    }

    private static function zeitOderNull($v): ?string
    {
        $v = trim((string) $v);
        return preg_match('/^(\d{1,2}):(\d{2})(:\d{2})?$/', $v, $m) ? sprintf('%02d:%02d:00', $m[1], $m[2]) : null;
    }
}
