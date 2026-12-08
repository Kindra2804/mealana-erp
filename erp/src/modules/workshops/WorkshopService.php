<?php
require_once __DIR__ . '/WorkshopRepository.php';
require_once __DIR__ . '/../../core/Logger.php';
require_once __DIR__ . '/../../core/Encryption.php';
require_once __DIR__ . '/../../core/Lizenz.php';
require_once __DIR__ . '/../varianten/VariantenService.php';
require_once __DIR__ . '/../varianten/VariantenRepository.php';
require_once __DIR__ . '/../artikel/ArtikelService.php';
require_once __DIR__ . '/../preise/PreisService.php';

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

    /** Erinnerungsmail so viele Tage vor Beginn, solange am Workshop nichts anderes eingestellt ist (Jacky 2026-12-08) */
    public const ERINNERUNG_TAGE_STANDARD = 2;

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
        if (self::freiePlaetze($t) <= 0) return 'voll';
        $schluss = self::buchungsschluss($t);
        if ($schluss && strtotime($schluss) < time()) return 'geschlossen';
        if ($t['plaetze_min'] !== null && (int) $t['gebucht'] < (int) $t['plaetze_min']) return 'mindestzahl';
        return 'offen';
    }

    /** Frei = Plätze minus Gebuchte minus gerade der Warteliste angebotene (24 h reserviert) */
    public static function freiePlaetze(array $t): int
    {
        return max(0, (int) $t['plaetze_max'] - (int) $t['gebucht'] - (int) ($t['reserviert'] ?? 0));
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
            'erinnerung_tage' => self::ERINNERUNG_TAGE_STANDARD, 'stornoregel_id' => null,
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
            'erinnerung_tage'         => self::intOderNull($in['erinnerung_tage'] ?? null),
            'stornoregel_id'          => self::intOderNull($in['stornoregel_id'] ?? null),
        ];
        if ($d['erinnerung_tage'] !== null && ($d['erinnerung_tage'] < 1 || $d['erinnerung_tage'] > 30)) {
            return ['erfolg' => false, 'fehler' => 'Erinnerung: 1 bis 30 Tage vorher (leer = keine Erinnerung).'];
        }
        $fehler = $this->pruefePlaetze($d['plaetze_max'], $d['plaetze_min']);
        if ($fehler) return ['erfolg' => false, 'fehler' => $fehler];
        $this->repo->speichereVorgaben($vaterId, $d);
        Logger::log('workshop.vorgaben', 'artikel', $vaterId, $d);
        self::shopWorkshopMarkieren($vaterId);   // Dauer/Ort/Mitbringen/Stornoregel stehen im Shop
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
            // Ist der Workshop schon in einem Shop, kommt der neue Termin automatisch mit
            // (gleiches Muster wie VariantenMusterService / AnVaterHaengenService)
            if (self::modulAktiv() && Lizenz::hat('shop')) {
                require_once __DIR__ . '/../shop/ShopSyncRepository.php';
                $syncRepo = new ShopSyncRepository();
                foreach ($vRepo->findAktiveShopIds($vaterId) as $sid) {
                    $syncRepo->upsertZuweisung($kindId, $sid, true);
                }
            }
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
     * Mail an die Angemeldeten: WorkshopMailService::absageSenden (termin_aktion.php, auf Rückfrage).
     * Rückerstattung über Auftrag/Kasse.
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
            $frei = (int) $t['plaetze_max'] - $t['gebucht'] - $t['reserviert'];
            if (!$ueberbuchenErlaubt && count($namen) > $frei) {
                throw new RuntimeException($frei === 1 ? 'Nur noch 1 Platz frei.' : ($frei <= 0 ? 'Der Termin ist ausgebucht'
                    . ($t['reserviert'] ? ' (' . $t['reserviert'] . ' Platz/Plätze für die Warteliste reserviert).' : '.') : "Nur noch $frei Plätze frei."));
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

    /**
     * Teilnehmer abmelden (Platz wird frei). Mit Gebühr: Vorschlag laut Stornoregel und tatsächliche Gebühr
     * werden am Platz gespeichert; weicht sie ab, ist ein Kulanz-Grund Pflicht (Protokoll).
     * Gebucht wird hier nichts – Erstattung über Rechnungskorrektur/Auftrag bzw. Kasse.
     */
    public function teilnehmerStornieren(int $teilnehmerId, string $grund, ?float $gebuehr = null, ?string $kulanzGrund = null): array
    {
        $tn = $this->repo->findTeilnehmerById($teilnehmerId);
        if (!$tn || $tn['status'] !== 'gebucht') return ['erfolg' => false, 'fehler' => 'Anmeldung nicht gefunden oder schon storniert.'];
        $v = $this->stornoVorschlag($teilnehmerId);
        $vorschlag = $v['gebuehr'] ?? null;
        if ($gebuehr !== null) {
            $gebuehr = round(max(0, $gebuehr), 2);
            if ($v['preis'] !== null && $gebuehr > $v['preis']) return ['erfolg' => false, 'fehler' => 'Die Gebühr kann nicht höher sein als der Preis (' . number_format($v['preis'], 2, ',', '.') . ' €).'];
            $kulanzGrund = mb_substr(trim((string) $kulanzGrund), 0, 500);
            if ($vorschlag !== null && abs($gebuehr - $vorschlag) > 0.004 && $kulanzGrund === '') {
                return ['erfolg' => false, 'fehler' => 'Die Gebühr weicht von der Stornoregel ab – bitte einen Grund angeben.'];
            }
        }
        $this->repo->storniereTeilnehmer($teilnehmerId, mb_substr(trim($grund), 0, 500) ?: null);
        if ($gebuehr !== null || $vorschlag !== null) {
            $this->repo->setzeStornoGebuehr($teilnehmerId, $vorschlag, $gebuehr, $kulanzGrund ?: null);
        }
        Logger::log('workshop.teilnehmer_storno', 'workshop_teilnehmer', $teilnehmerId, [
            'termin_id' => $tn['termin_id'], 'grund' => $grund, 'gebuehr' => $gebuehr, 'vorschlag' => $vorschlag, 'kulanz' => $kulanzGrund ?: null,
        ]);
        return ['erfolg' => true, 'gebuehr' => $gebuehr, 'preis' => $v['preis'],
                'erstattung' => $v['preis'] !== null && $gebuehr !== null ? round($v['preis'] - $gebuehr, 2) : null];
    }

    // ── Stornoregeln (Schritt 3b) ────────────────────────────────────────────

    /** Gültige Stornoregel eines Termins (eigene am Termin, sonst die des Workshops) oder null */
    public function stornoregelFuerTermin(array $termin): ?array
    {
        $id = $termin['stornoregel_id'] ?? null;
        if (!$id) $id = $this->vorgaben((int) $termin['vater_id'])['stornoregel_id'] ?? null;
        if (!$id) return null;
        require_once __DIR__ . '/StornoregelService.php';
        return (new StornoregelRepository())->find((int) $id) ?: null;
    }

    /** Text der Stornoregel für Mail/Shop, '' = keine Regel */
    public function stornoText(array $termin): string
    {
        $r = $this->stornoregelFuerTermin($termin);
        require_once __DIR__ . '/StornoregelService.php';
        return $r ? StornoregelService::text($r) : '';
    }

    /**
     * Vorschlag beim Abmelden: Preis des Platzes, Tage bis Beginn, Regel, Gebühr laut Regel.
     * @return array{preis:?float, tage:?int, regel:?string, prozent:?float, gebuehr:?float}
     */
    public function stornoVorschlag(int $teilnehmerId): array
    {
        $leer = ['preis' => null, 'tage' => null, 'regel' => null, 'prozent' => null, 'gebuehr' => null];
        $tn = $this->repo->findTeilnehmerById($teilnehmerId);
        $t  = $tn ? $this->repo->findTermin((int) $tn['termin_id']) : false;
        if (!$t) return $leer;
        require_once __DIR__ . '/StornoregelService.php';
        $preis = $this->repo->preisJePlatz($tn);
        $tage  = $t['beginn'] ? StornoregelService::tageBis($t['beginn']) : null;
        $regel = $this->stornoregelFuerTermin($t);
        $erg = ['preis' => $preis, 'tage' => $tage, 'regel' => $regel['name'] ?? null, 'prozent' => null, 'gebuehr' => null];
        if ($regel && $tage !== null) {
            $erg['prozent'] = StornoregelService::prozent($regel['stufen'], $tage);
            if ($preis !== null) $erg['gebuehr'] = StornoregelService::gebuehr($regel['stufen'], $tage, $preis);
        }
        return $erg;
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
            if ($z['gebucht'] + $z['reserviert'] >= (int) $z['plaetze_max']) throw new RuntimeException('Der neue Termin ist voll.');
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
            'stornoregel_id'          => self::intOderNull($in['stornoregel_id'] ?? null),   // leer = wie am Workshop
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

    // ── Auftrag ↔ Anmeldungen ────────────────────────────────────────────────
    //
    // Eine Auftragsposition mit einem Termin-Artikel = so viele Plätze wie die Menge.
    // Abgeglichen wird je Workshop (Vater): wurde jemand auf einen anderen Termin desselben
    // Workshops umgebucht, zählt er weiter für die Position. Namen trägt man danach im Auftrag
    // bzw. in der Planung ein (Platzhalter „Name folgt“, der erste Platz bekommt den Kundennamen).

    public const NAME_FOLGT = 'Name folgt';

    /**
     * Plan: welche Plätze müssen für diese Positionen dazu (je Termin) bzw. weg (je Workshop)?
     * @param array<int,array{artikel_id:int,menge:int|float,id?:int}> $positionen
     * @return array{termine: array<int,array>, dazu: array<int,int>, weg: array<int,int[]>, pos: array<int,int>}
     */
    private function auftragPlan(array $positionen, ?int $auftragId): array
    {
        // Was am Auftrag schon gutgeschrieben/retourniert ist, braucht keinen Platz mehr.
        // Positionen aus der DB bringen die Zähler mit, Formular-Positionen (Bearbeiten) nicht.
        $korrDb = $auftragId ? $this->repo->auftragKorrigiertJeArtikel($auftragId) : [];

        $termine = []; $soll = []; $pos = []; $sollVater = [];
        foreach ($positionen as $p) {
            $aid = (int) ($p['artikel_id'] ?? 0);
            if (!$aid) continue;
            $t = $this->repo->findTerminByArtikel($aid);
            if (!$t) continue;
            $korr = array_key_exists('menge_gutgeschrieben', $p)
                ? max((int) $p['menge_gutgeschrieben'], (int) ($p['menge_retourniert'] ?? 0))
                : ($korrDb[$aid] ?? 0);
            if ($korrDb && isset($korrDb[$aid]) && !array_key_exists('menge_gutgeschrieben', $p)) unset($korrDb[$aid]); // je Artikel nur einmal
            $menge = max(0, (int) ($p['menge'] ?? 0) - $korr);
            $tid = (int) $t['id'];
            $termine[$tid] = $t;
            $soll[$tid] = ($soll[$tid] ?? 0) + $menge;
            if (!empty($p['id']) && !isset($pos[$tid])) $pos[$tid] = (int) $p['id'];
            $sollVater[(int) $t['vater_id']] = ($sollVater[(int) $t['vater_id']] ?? 0) + $menge;
        }

        // Vorhandene Anmeldungen des Auftrags je Workshop/Termin. Abgemeldete (storno_art 'abmeldung')
        // zählen mit: ihr Platz ist am Auftrag noch verrechnet (Stornogebühr, keine Erstattung).
        $istTermin = []; $istVater = []; $tnVater = [];
        if ($auftragId) {
            foreach ($this->repo->findTeilnehmerFuerAuftrag($auftragId) as $tn) {
                $abgemeldet = $tn['status'] === 'storniert' && $tn['storno_art'] === 'abmeldung';
                if ($tn['status'] !== 'gebucht' && !$abgemeldet) continue;
                $tid = (int) $tn['termin_id'];
                $termine[$tid] ??= $this->repo->findTermin($tid);
                if (!$termine[$tid]) continue;
                $vid = (int) $termine[$tid]['vater_id'];
                $istTermin[$tid] = ($istTermin[$tid] ?? 0) + 1;
                $istVater[$vid]  = ($istVater[$vid] ?? 0) + 1;
                $tnVater[$vid][] = $tn + ['_soll_termin' => isset($soll[$tid]), '_abgemeldet' => $abgemeldet];
            }
        }

        $dazu = []; $weg = [];
        foreach (array_unique(array_merge(array_keys($sollVater), array_keys($istVater))) as $vid) {
            $diff = ($sollVater[$vid] ?? 0) - ($istVater[$vid] ?? 0);
            if ($diff > 0) {
                // fehlende Plätze auf die Termine der Positionen verteilen, wo noch welche fehlen
                foreach ($soll as $tid => $n) {
                    if ((int) $termine[$tid]['vater_id'] !== $vid || $diff <= 0) continue;
                    $add = min($diff, max(0, $n - ($istTermin[$tid] ?? 0)));
                    if ($add > 0) { $dazu[$tid] = $add; $diff -= $add; }
                }
                if ($diff > 0) { // Rest (z. B. nach Umbuchungen) auf den ersten Termin
                    foreach ($soll as $tid => $n) {
                        if ((int) $termine[$tid]['vater_id'] === $vid) { $dazu[$tid] = ($dazu[$tid] ?? 0) + $diff; break; }
                    }
                }
            } elseif ($diff < 0) {
                // zu viele: zuerst schon Abgemeldete (werden „erledigt“), dann Anmeldungen auf
                // Terminen ohne Position, dann die neuesten
                $liste = $tnVater[$vid] ?? [];
                usort($liste, fn($a, $b) => [!$a['_abgemeldet'], $a['_soll_termin'], -$a['id']] <=> [!$b['_abgemeldet'], $b['_soll_termin'], -$b['id']]);
                $weg[$vid] = array_map(fn($x) => ['id' => (int) $x['id'], 'abgemeldet' => $x['_abgemeldet']], array_slice($liste, 0, -$diff));
            }
        }
        return ['termine' => $termine, 'dazu' => $dazu, 'weg' => $weg, 'pos' => $pos];
    }

    /**
     * Vor dem Speichern eines Auftrags: reichen die Plätze? (Buchungsschluss gilt im ERP nicht.)
     * @return string[] Fehlertexte
     */
    public function pruefeAuftrag(array $positionen, ?int $auftragId = null): array
    {
        if (!self::modulAktiv()) return [];
        $plan = $this->auftragPlan($positionen, $auftragId);
        $fehler = [];
        foreach ($plan['dazu'] as $tid => $n) {
            $t = $plan['termine'][$tid];
            $was = $t['workshop_name'] . ' (' . $t['artikelnummer'] . ')';
            if ($t['status'] !== 'geplant') { $fehler[] = "$was: der Termin ist abgesagt."; continue; }
            if (!empty($t['beginn']) && strtotime($t['beginn']) < time()) { $fehler[] = "$was: der Termin ist schon vorbei."; continue; }
            $frei = self::freiePlaetze($t);
            if ($n > $frei) {
                $fehler[] = "$was: " . ($frei === 0 ? 'ausgebucht' : ($frei === 1 ? 'nur noch 1 Platz frei' : "nur noch $frei Plätze frei")) . '.';
            }
        }
        return $fehler;
    }

    /** Nach dem Speichern: Anmeldungen an die Positionen des Auftrags angleichen (Plätze vorher mit pruefeAuftrag prüfen) */
    public function auftragAbgleichen(int $auftragId, array $positionen, ?int $kundeId, string $kundeName, string $quelle = 'auftrag'): void
    {
        if (!self::modulAktiv()) return;
        $plan = $this->auftragPlan($positionen, $auftragId);
        $hatSchon = (bool) $this->repo->findTeilnehmerFuerAuftrag($auftragId);

        foreach ($plan['weg'] as $liste) {
            foreach ($liste as $x) {
                if ($x['abgemeldet']) { $this->repo->abmeldungErledigt($x['id']); continue; }
                $this->repo->storniereTeilnehmer($x['id'], 'Auftrag geändert', 'auftrag');
                Logger::log('workshop.teilnehmer_storno', 'workshop_teilnehmer', $x['id'], ['auftrag_id' => $auftragId, 'grund' => 'Auftrag geändert']);
            }
        }
        foreach ($plan['dazu'] as $tid => $n) {
            $namen = array_fill(0, $n, self::NAME_FOLGT);
            if (!$hatSchon && trim($kundeName) !== '') { $namen[0] = $kundeName; $hatSchon = true; }
            $erg = $this->teilnehmerBuchen($tid, $namen, [
                'quelle' => $quelle, 'auftrag_id' => $auftragId, 'auftrag_position_id' => $plan['pos'][$tid] ?? null,
                'kunde_id' => $kundeId, 'erstellt_von' => $_SESSION['benutzer']['id'] ?? null,
            ], true);
            if (!$erg['erfolg']) throw new RuntimeException($erg['fehler']);
            Logger::log('workshop.teilnehmer_auftrag', 'workshop_termine', $tid, ['auftrag_id' => $auftragId, 'anzahl' => $n]);
        }
        // Positionen werden beim Bearbeiten neu geschrieben → Verknüpfung nachziehen
        foreach ($plan['pos'] as $tid => $posId) {
            $this->repo->db()->prepare("UPDATE workshop_teilnehmer SET auftrag_position_id = :p
                                        WHERE auftrag_id = :a AND termin_id = :t AND status = 'gebucht'")
                       ->execute(['p' => $posId, 'a' => $auftragId, 't' => $tid]);
        }
    }

    /** Auftrag storniert → alle Plätze frei */
    public function auftragStornieren(int $auftragId): int
    {
        $n = 0;
        foreach ($this->repo->findTeilnehmerFuerAuftrag($auftragId) as $tn) {
            if ($tn['status'] === 'storniert') { $this->repo->abmeldungErledigt((int) $tn['id']); continue; }
            $this->repo->storniereTeilnehmer((int) $tn['id'], 'Auftrag storniert', 'auftrag');
            $n++;
        }
        if ($n) Logger::log('workshop.auftrag_storno', 'auftraege', $auftragId, ['anzahl' => $n]);
        return $n;
    }

    /**
     * Artikelsuche (Auftrag/Kasse): bei Termin-Artikeln nur den Termin als Variante zeigen,
     * freie Plätze dazuschreiben; vorbei/abgesagt fliegen raus.
     */
    public function sucheAnreichern(array $artikel): array
    {
        if (!self::modulAktiv() || !$artikel) return $artikel;
        $ids = array_map(fn($a) => (int) $a['id'], $artikel);
        $st = $this->repo->db()->prepare("SELECT artikel_id FROM workshop_termine WHERE artikel_id IN (" . implode(',', $ids) . ")");
        $st->execute();
        $ist = array_flip(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));
        // Workshop-Väter kennzeichnen (Kasse: „Termin wählen“ statt „Bestand: 0“)
        $st = $this->repo->db()->prepare("SELECT a.id FROM artikel a JOIN artikel_typen at ON at.id = a.artikeltyp_id
                                          WHERE at.ist_workshop = 1 AND a.vaterartikel_id IS NULL AND a.id IN (" . implode(',', $ids) . ")");
        $st->execute();
        $vaeter = array_flip(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));
        foreach ($artikel as $i => $a) {
            if (isset($vaeter[(int) $a['id']])) $artikel[$i]['ist_workshop_vater'] = true;
        }
        if (!$ist) return $artikel;
        $raus = [];
        foreach ($artikel as $i => $a) {
            if (!isset($ist[(int) $a['id']])) continue;
            $t = $this->repo->findTerminByArtikel((int) $a['id']);
            $status = $t ? self::anzeigeStatus($t) : 'abgesagt';
            if (in_array($status, ['abgesagt', 'vorbei'], true)) { $raus[] = $i; continue; }
            $frei = self::freiePlaetze($t);
            $artikel[$i]['variante_name'] = self::terminText($this->repo->findEinheiten((int) $t['id']));
            $artikel[$i]['zusatz']        = $frei === 0 ? 'ausgebucht' : ($frei === 1 ? '1 Platz frei' : $frei . ' Plätze frei');
            $artikel[$i]['workshop_frei'] = $frei;
            // Kasse: Plätze statt Lagerbestand (sonst „Lagerbestand 0“-Abfrage)
            $artikel[$i]['ist_workshop']       = true;
            $artikel[$i]['bestand_physisch']   = $frei;
            $artikel[$i]['bestand_reserviert'] = 0;
            $artikel[$i]['bestand_verkaufbar'] = $frei;
            if (array_key_exists('lagerbestand', $a)) $artikel[$i]['lagerbestand'] = $frei;
        }
        foreach ($raus as $i) unset($artikel[$i]);
        return array_values($artikel);
    }

    // ── Kasse ────────────────────────────────────────────────────────────────

    /** Kassenpositionen, die neu Plätze belegen (nicht aus einem geladenen Auftrag – der hat sie schon) */
    public static function kassenVerkaufsPositionen(array $positionen): array
    {
        return array_values(array_filter($positionen, fn($p) =>
            !empty($p['artikel_id']) && (float) ($p['menge'] ?? 0) > 0
            && empty($p['web_auftrag_id']) && empty($p['auftrag_position_id']) && ($p['block'] ?? null) !== 'auftrag'));
    }

    /** Vor dem Bon: reichen die Plätze? */
    public function pruefeKasse(array $positionen): array
    {
        return $this->pruefeAuftrag(array_map(fn($p) => ['artikel_id' => $p['artikel_id'], 'menge' => (int) $p['menge']],
                                              self::kassenVerkaufsPositionen($positionen)));
    }

    /**
     * Nach dem Bon: Plätze buchen. Liefert Hinweise für die Kasse (Namen nachtragen, Retouren).
     * @return string[]
     */
    public function bonAbgleichen(int $bonId, ?int $kundeId, string $kundeName): array
    {
        if (!self::modulAktiv()) return [];
        $st = $this->repo->db()->prepare("
            SELECT bp.id, bp.artikel_id, bp.menge, bp.block, bp.web_auftrag_id, t.id AS termin_id
            FROM kassen_bon_positionen bp JOIN workshop_termine t ON t.artikel_id = bp.artikel_id
            WHERE bp.bon_id = :b ORDER BY bp.sort_order, bp.id");
        $st->execute(['b' => $bonId]);
        $hinweise = []; $namenFehlen = 0; $erster = true;
        foreach ($st->fetchAll() as $bp) {
            if ($bp['web_auftrag_id'] || $bp['block'] === 'auftrag') continue;
            $menge = (int) round((float) $bp['menge']);
            if ($menge < 0) {
                $hinweise[] = 'Workshop-Retour: bitte die Teilnehmer unter Verkauf → Workshops abmelden, damit die Plätze frei werden.';
                continue;
            }
            if ($menge === 0) continue;
            $namen = array_fill(0, $menge, self::NAME_FOLGT);
            if ($erster && trim($kundeName) !== '') { $namen[0] = $kundeName; }
            $erster = false;
            $erg = $this->teilnehmerBuchen((int) $bp['termin_id'], $namen, [
                'quelle' => 'kasse', 'bon_id' => $bonId, 'bon_position_id' => (int) $bp['id'],
                'kunde_id' => $kundeId, 'erstellt_von' => $_SESSION['benutzer']['id'] ?? null,
            ], true);
            if (!$erg['erfolg']) {
                $hinweise[] = 'Workshop-Platz konnte nicht gebucht werden (' . $erg['fehler'] . ') – bitte in der Planung „+ Platz ohne Beleg“.';
                continue;
            }
            $namenFehlen += count(array_filter($namen, fn($n) => $n === self::NAME_FOLGT));
            Logger::log('workshop.teilnehmer_kasse', 'workshop_termine', (int) $bp['termin_id'], ['bon_id' => $bonId, 'anzahl' => $menge]);
        }
        if ($namenFehlen) {
            $hinweise[] = "Workshop: $namenFehlen Teilnehmername" . ($namenFehlen > 1 ? 'n' : '') . ' bitte unter Verkauf → Workshops eintragen.';
        }
        return array_values(array_unique($hinweise));
    }

    /**
     * Kasse, Scan/Code-Abfrage: einzelner Artikel (bei Workshop-Vater mit „kinder“).
     * Liefert null, wenn der Termin vorbei oder abgesagt ist.
     */
    public function kasseAnreichern(array $artikel): ?array
    {
        if (!self::modulAktiv()) return $artikel;
        if (!empty($artikel['kinder'])) {
            $artikel['kinder'] = $this->sucheAnreichern($artikel['kinder']);
            return $artikel;
        }
        if (empty($artikel['id'])) return $artikel;
        $erg = $this->sucheAnreichern([$artikel]);
        return $erg[0] ?? null;
    }

    // ── Shop (Schritt 2) ─────────────────────────────────────────────────────
    //
    // Jeder Termin ist eine Woo-Variation, Bestand = freie Plätze (Woo zählt gleichzeitige
    // Bestellungen selbst, das ERP ist vom Shop aus nicht erreichbar). Nach dem Buchungsschluss
    // Bestand 0; nach dem Ende wird das Termin-Kind inaktiv (vorbeiDeaktivieren) und fällt raus.
    // Das Plugin (nahtlos-connector, includes/workshops.php) liest die Metadaten unten.

    /** Woo-Bestand für einen Termin-Artikel; null = kein Termin */
    public function shopBestand(int $artikelId): ?int
    {
        if (!self::modulAktiv()) return null;
        $t = $this->repo->findTerminByArtikel($artikelId);
        if (!$t) return null;
        return self::buchbar($t, true) ? self::freiePlaetze($t) : 0;
    }

    /** Workshop + alle Termine neu in den Shop (Stornotext/Vorgaben stehen auch an den Variationen) */
    public static function shopWorkshopMarkieren(int $vaterId): void
    {
        Database::getInstance()->prepare("UPDATE artikel SET aktualisiert_am = NOW() WHERE id = :v OR vaterartikel_id = :v2")
                               ->execute(['v' => $vaterId, 'v2' => $vaterId]);
    }

    public function istWorkshopVater(int $artikelId): bool
    {
        return self::modulAktiv() && $this->repo->istWorkshopArtikel($artikelId) && !$this->repo->findTerminByArtikel($artikelId);
    }

    private static function iso(?string $zeit): ?string
    {
        return $zeit ? (new DateTime($zeit))->format(DATE_ATOM) : null;
    }

    private function ortDaten(?int $ortId): ?array
    {
        $o = $ortId ? $this->repo->findOrt($ortId) : null;
        if (!$o) return null;
        return [
            'name'    => $o['name'],
            'adresse' => trim(($o['strasse'] ?? '') . ', ' . trim(($o['plz'] ?? '') . ' ' . ($o['ort'] ?? '')), ', '),
            'hinweis' => $o['hinweis'] ?? null,
        ];
    }

    /** Metadaten am Woo-Produkt (Workshop-Vater) */
    public function shopMetaVater(int $vaterId): array
    {
        $v = $this->vorgaben($vaterId);
        return ['meta_data' => [[
            'key'   => '_nahtlos_workshop',
            'value' => json_encode([
                'dauer_minuten'      => $v['dauer_minuten'] !== null ? (int) $v['dauer_minuten'] : null,
                'plaetze_max'        => (int) $v['plaetze_max'],
                'ort'                => $this->ortDaten($v['ort_id'] ? (int) $v['ort_id'] : null),
                'material_inklusive' => (bool) $v['material_inklusive'],
                'mitbringen'         => $v['hinweis_mitbringen'],
                'vor_ort_zahlen'     => (bool) $v['vor_ort_zahlen'],
                'storno'             => $this->stornoText(['vater_id' => $vaterId, 'stornoregel_id' => null]),
            ], JSON_UNESCAPED_UNICODE),
        ]]];
    }

    /** Metadaten an der Woo-Variation (Termin); leer, wenn kein Termin */
    public function shopMetaTermin(int $artikelId): array
    {
        $t = $this->repo->findTerminByArtikel($artikelId);
        if (!$t) return [];
        $einheiten = $this->repo->findEinheiten((int) $t['id']);
        return ['meta_data' => [[
            'key'   => '_nahtlos_termin',
            'value' => json_encode([
                'text'      => self::terminText($einheiten),
                'teile'     => array_map(fn($e) => ['beginn' => self::iso($e['beginn']), 'ende' => self::iso($e['ende'])], $einheiten),
                'schluss'   => self::iso(self::buchungsschluss($t)),
                'ort'       => $this->ortDaten($t['ort_id'] ? (int) $t['ort_id'] : null),
                'plaetze'   => (int) $t['plaetze_max'],
                'frei'      => self::freiePlaetze($t),
                'hinweis'   => $t['hinweis'],
                'storno'    => $this->stornoText($t),
            ], JSON_UNESCAPED_UNICODE),
        ]]];
    }

    /**
     * Teilnehmernamen aus der Shop-Bestellung bei den Plätzen eintragen.
     * @param array<int,string[]> $namenJeArtikel artikel_id (Termin-Kind) => Namen in Reihenfolge
     */
    public function namenAusShop(int $auftragId, array $namenJeArtikel): int
    {
        if (!self::modulAktiv() || !$namenJeArtikel) return 0;
        $n = 0;
        $tn = $this->repo->findTeilnehmerFuerAuftrag($auftragId);
        foreach ($namenJeArtikel as $artikelId => $namen) {
            $t = $this->repo->findTerminByArtikel((int) $artikelId);
            if (!$t) continue;
            $plaetze = array_values(array_filter($tn, fn($x) => (int) $x['termin_id'] === (int) $t['id'] && $x['status'] === 'gebucht'));
            foreach (array_values($namen) as $i => $name) {
                $name = mb_substr(trim((string) $name), 0, 150);
                if ($name === '' || !isset($plaetze[$i])) continue;
                $this->repo->setzeName((int) $plaetze[$i]['id'], Encryption::encrypt($name));
                $n++;
            }
        }
        return $n;
    }

    /** Cron: Buchungsschluss-Wechsel für den Shop markieren, vergangene Termine deaktivieren */
    public function shopZeitwechsel(): array
    {
        if (!self::modulAktiv()) return ['schluss' => 0, 'vorbei' => 0];
        return ['schluss' => $this->repo->buchungsschlussMarkieren(), 'vorbei' => $this->repo->vorbeiDeaktivieren()];
    }
}
