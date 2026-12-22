<?php
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Logger.php';
require_once __DIR__ . '/BfrService.php';
require_once __DIR__ . '/PruefExportBeschreibung.php';

/**
 * Datenexport der Kasse für die Betriebsprüfung (§ 131 BAO, Kassenrichtlinie 2012) – „DEP 131“.
 * Vorbild BONit (Handbuch bfp, F.A.Q. Finanzprüfung): die Kassentabellen 1:1 als CSV mit TAB,
 * dazu optional das DEP vom BFR (§ 7 RKSV). Bei uns bewusst OHNE Artikelstammdaten (zu groß) —
 * Bezeichnung, EAN und Artikelnummer stehen ohnehin auf jeder Bon-Position. Nur kleine Stammdaten
 * zum Lesen der Schlüssel (Kassen, Warengruppen, Benutzer, Partner) kommen mit.
 *
 * Ergebnis: ein ZIP mit
 *  - je einer .csv pro Tabelle (UTF-8 mit BOM, TAB, Kopfzeile, Werte wie in der Datenbank),
 *  - Datensatzbeschreibung.txt (Spalten, Bedeutung, Datentyp – Quelle PruefExportBeschreibung),
 *  - E131_Beschreibung.txt (Verfahrensbeschreibung der Kasse, templates/pruefung/),
 *  - LIESMICH.txt (Firma, Zeitraum, Zeilen, SHA-256 je Datei, Vollständigkeitskontrolle der Belegnummern),
 *  - optional DEP_<Kassen-ID>_<Datum>.json je registrierter Kasse.
 * ZIP über PharData, weil die zip-Erweiterung nicht überall aktiv ist.
 */
class PruefExportService
{
    private PDO $db;

    /** Spalten, die nie in den Export gehören (Zugangsschlüssel/Links, keine Buchhaltungsdaten). */
    private const OHNE_SPALTEN = ['paperless_token', 'paperless_url', 'sync_token'];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Abfragen je Export-Datei: Datei => [SQL, Parameter]. Beschreibung + Reihenfolge stehen in
     * PruefExportBeschreibung::DATEIEN. Auch vom Test benutzt (alle Spalten beschrieben?).
     *
     * @param int[] $kassenIds
     */
    public function abfragen(array $kassenIds, string $von, string $bis, bool $alleKassen): array
    {
        $kIds = implode(',', array_map('intval', $kassenIds)) ?: '0';
        $p    = ['von' => $von . ' 00:00:00', 'bis' => $bis . ' 23:59:59'];
        $pDat = ['von' => $von, 'bis' => $bis];
        // Bon-Positionen u. Ä. hängen am Bon (nicht am eigenen Datum)
        $bonFilter  = "SELECT id FROM kassen_bons WHERE kasse_id IN ($kIds) AND erstellt_am BETWEEN :von AND :bis";
        $bonFilter2 = "SELECT id FROM kassen_bons WHERE kasse_id IN ($kIds) AND erstellt_am BETWEEN :von2 AND :bis2";
        $messeFilter = "SELECT id FROM kassen_messe_sync WHERE kasse_id IN ($kIds) AND erstellt_am BETWEEN :von AND :bis";

        // Protokoll: alle Kassenvorgänge; bei Export einer einzelnen Kasse nur, was zu ihr gehört
        // (Einträge ohne Bezug, z. B. alte Kassenlade-Einträge, kommen immer mit).
        $protokollKasse = $alleKassen ? '' : "AND (
                referenz_tabelle IS NULL
             OR referenz_tabelle NOT IN ('kassen','kassen_bons','kassen_abschluesse','bfr_ausfaelle')
             OR (referenz_tabelle = 'kassen'             AND referenz_id IN ($kIds))
             OR (referenz_tabelle = 'kassen_bons'        AND referenz_id IN (SELECT id FROM kassen_bons WHERE kasse_id IN ($kIds)))
             OR (referenz_tabelle = 'kassen_abschluesse' AND referenz_id IN (SELECT id FROM kassen_abschluesse WHERE kasse_id IN ($kIds)))
             OR (referenz_tabelle = 'bfr_ausfaelle'      AND referenz_id IN (SELECT id FROM bfr_ausfaelle WHERE kasse_id IN ($kIds))))";

        return [
            'kassen' => ["SELECT * FROM kassen WHERE id IN ($kIds) ORDER BY id", []],
            'rksv_registrierungen' => ["SELECT id, kasse_id, rksv_kassen_id, bfr_url, uid_nummer, vertrauensdiensteanbieter,
                    zertifikat_seriennr_dez, zertifikat_seriennr_hex, zertifikat_gemeldet_am, zertifikat_gueltig_bis,
                    kasse_gemeldet_am, startbeleg_geprueft_am, startbeleg_inhalt, abgeschlossen_am, benutzer_id, erstellt_am
                FROM bfr_kassen_registrierungen WHERE kasse_id IN ($kIds) ORDER BY id", []],
            'bons' => ["SELECT * FROM kassen_bons WHERE kasse_id IN ($kIds) AND erstellt_am BETWEEN :von AND :bis ORDER BY kasse_id, id", $p],
            'bon_positionen' => ["SELECT bp.*, a.artikelnummer AS artikelnummer
                FROM kassen_bon_positionen bp
                LEFT JOIN artikel a ON a.id = bp.artikel_id
                WHERE bp.bon_id IN ($bonFilter) ORDER BY bp.bon_id, bp.sort_order, bp.id", $p],
            'bon_auftraege' => ["SELECT * FROM kassen_bon_auftraege WHERE bon_id IN ($bonFilter) ORDER BY bon_id, id", $p],
            'kassenbuch' => ["SELECT * FROM kassenbuch WHERE kasse_id IN ($kIds) AND erstellt_am BETWEEN :von AND :bis ORDER BY kasse_id, id", $p],
            'abschluesse' => ["SELECT * FROM kassen_abschluesse WHERE kasse_id IN ($kIds) AND datum BETWEEN :von AND :bis ORDER BY kasse_id, id", $pDat],
            'nullbelege' => ["SELECT * FROM bfr_nullbelege WHERE kasse_id IN ($kIds) AND erstellt_am BETWEEN :von AND :bis ORDER BY kasse_id, id", $p],
            'rksv_ausfaelle' => ["SELECT * FROM bfr_ausfaelle WHERE kasse_id IN ($kIds)
                    AND erste_erkennung_am <= :bis AND COALESCE(geloest_am, NOW()) >= :von ORDER BY kasse_id, id", $p],
            'rksv_ausfall_ereignisse' => ["SELECT e.* FROM bfr_ausfall_ereignisse e JOIN bfr_ausfaelle f ON f.id = e.ausfall_id
                WHERE f.kasse_id IN ($kIds) AND f.erste_erkennung_am <= :bis AND COALESCE(f.geloest_am, NOW()) >= :von
                ORDER BY e.ausfall_id, e.id", $p],
            'messen' => ["SELECT * FROM kassen_messe_sync WHERE kasse_id IN ($kIds) AND erstellt_am BETWEEN :von AND :bis ORDER BY id", $p],
            'messe_mobilbelege' => ["SELECT * FROM kassen_messe_mobilbelege WHERE sync_id IN ($messeFilter) ORDER BY sync_id, id", $p],
            'gutschein_buchungen' => ["SELECT * FROM gutschein_transaktionen WHERE kassen_bon_id IN ($bonFilter) ORDER BY id", $p],
            'gutscheine' => ["SELECT id, code, betrag, restguthaben, gueltig_bis, status, kanal_erstellt, auftrag_id_ursprung, erstellt_am
                FROM gutscheine
                WHERE id IN (SELECT gutschein_id FROM kassen_bons WHERE id IN ($bonFilter) AND gutschein_id IS NOT NULL)
                   OR id IN (SELECT gutschein_id FROM gutschein_transaktionen WHERE kassen_bon_id IN ($bonFilter2))
                ORDER BY id", $p + ['von2' => $p['von'], 'bis2' => $p['bis']]],
            'protokoll' => ["SELECT id, erstellt_am, benutzer_id, aktion, referenz_tabelle, referenz_id, details, stufe
                FROM aktivitaeten
                WHERE (aktion LIKE 'kasse.%' OR aktion = 'manager_override')
                  AND erstellt_am BETWEEN :von AND :bis $protokollKasse
                ORDER BY id", $p],
            'artikelgruppen' => ["SELECT id, konto_nr, name, standard_steuer_prozent, aktiv FROM artikel_gruppen ORDER BY id", []],
            'benutzer' => ["SELECT id, username, formularname, aktiv FROM benutzer ORDER BY id", []],
            'partner' => ["SELECT id, name, typ, uid_nummer, kleinunternehmer FROM partner ORDER BY id", []],
        ];
    }

    /**
     * @return array ['erfolg' => true, 'pfad' => string, 'dateiname' => string, 'hinweise' => string[]]
     *             | ['erfolg' => false, 'fehler' => string]
     */
    public function erstelleZip(string $von, string $bis, ?int $kasseId, bool $mitDep, int $benutzerId): array
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $von) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $bis) || $von > $bis) {
            return ['erfolg' => false, 'fehler' => 'Bitte einen gültigen Zeitraum wählen (von ≤ bis).'];
        }

        $kassen = $this->kassen($kasseId);
        if (empty($kassen)) {
            return ['erfolg' => false, 'fehler' => 'Keine Kasse gefunden.'];
        }
        $abfragen = $this->abfragen(array_column($kassen, 'id'), $von, $bis, $kasseId === null);

        $tmp = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'pruefexport_' . bin2hex(random_bytes(6));
        if (!mkdir($tmp, 0700, true)) {
            return ['erfolg' => false, 'fehler' => 'Temporärer Ordner konnte nicht angelegt werden.'];
        }

        $uebersicht = [];
        $spalten    = [];
        $hinweise   = [];
        try {
            foreach (PruefExportBeschreibung::DATEIEN as $name => $info) {
                [$sql, $param] = $abfragen[$name];
                $datei = $name . '.csv';
                [$anzahl, $spalten[$name]] = $this->schreibeCsv($sql, $param, $tmp . DIRECTORY_SEPARATOR . $datei);
                $uebersicht[] = [$datei, $anzahl, hash_file('sha256', $tmp . DIRECTORY_SEPARATOR . $datei), $info['titel']];
            }

            if ($mitDep) {
                $bfr = new BfrService();
                foreach ($kassen as $k) {
                    if (empty($k['bfr_url']) || empty($k['bfr_aktiv_seit'])) continue;
                    $dep = $bfr->holeDepExport((int)$k['id'], $benutzerId);
                    if ($dep['erfolg']) {
                        file_put_contents($tmp . DIRECTORY_SEPARATOR . $dep['dateiname'], $dep['daten']);
                        $uebersicht[] = [$dep['dateiname'], null, hash('sha256', $dep['daten']),
                            'DEP nach § 7 RKSV von Kasse ' . $k['kasse_nr'] . ', direkt von der Signatureinrichtung, gesamter Zeitraum seit Inbetriebnahme'];
                    } else {
                        $hinweise[] = 'DEP von Kasse ' . $k['kasse_nr'] . ' fehlt: ' . $dep['fehler']
                            . ' – bitte am PC der Signatureinrichtung selbst exportieren (siehe Handbuch, Kapitel Finanzprüfung).';
                    }
                }
            }

            $typen = PruefExportBeschreibung::spaltenTypen($this->db);
            $this->schreibeText($tmp, 'Datensatzbeschreibung.txt', PruefExportBeschreibung::alsText($spalten, $typen), $uebersicht,
                'Datensatzbeschreibung: Inhalt, Spalten, Bedeutung und Datentyp jeder Datei');
            $this->schreibeText($tmp, 'E131_Beschreibung.txt', $this->e131($kassen), $uebersicht,
                'Beschreibung der Einrichtung nach § 131 Abs. 2 und 3 BAO (Verfahrensbeschreibung der Kasse)');

            $kontrolle = $this->vollstaendigkeit($kassen, $von, $bis);
            file_put_contents($tmp . DIRECTORY_SEPARATOR . 'LIESMICH.txt',
                $this->liesmich($von, $bis, $kassen, $uebersicht, $kontrolle, $hinweise, $benutzerId));

            $kNr       = $kasseId ? preg_replace('/[^A-Za-z0-9_-]/', '_', $kassen[0]['kasse_nr']) : 'alle';
            $dateiname = 'Kassendaten_' . $kNr . '_' . $von . '_bis_' . $bis . '.zip';
            $zipPfad   = $tmp . '.zip';
            $zip = new PharData($zipPfad);
            foreach (scandir($tmp) as $f) {
                if ($f[0] !== '.') $zip->addFile($tmp . DIRECTORY_SEPARATOR . $f, $f);
            }
            unset($zip);
        } catch (Throwable $e) {
            $this->aufraeumen($tmp);
            return ['erfolg' => false, 'fehler' => 'Export fehlgeschlagen: ' . $e->getMessage()];
        }
        $this->aufraeumen($tmp);

        Logger::log('kasse.rksv.pruefexport', 'kassen', $kasseId, [
            'von' => $von, 'bis' => $bis, 'kassen' => array_column($kassen, 'kasse_nr'),
            'mit_dep' => $mitDep, 'dateien' => array_map(fn($u) => $u[0] . ' (' . ($u[1] ?? '-') . ')', $uebersicht),
            'luecken' => array_sum(array_map(fn($k) => count($k['fehlend']), $kontrolle)),
        ], $benutzerId);

        return ['erfolg' => true, 'pfad' => $zipPfad, 'dateiname' => $dateiname, 'hinweise' => $hinweise];
    }

    /** Kassen für die Auswahl im Formular (alle, auch inaktive — die Prüfung kann auch alte Kassen betreffen). */
    public function alleKassen(): array
    {
        return $this->db->query("SELECT id, name, kasse_nr, aktiv FROM kassen ORDER BY kasse_nr")->fetchAll(PDO::FETCH_ASSOC);
    }

    private function kassen(?int $kasseId): array
    {
        if ($kasseId) {
            $st = $this->db->prepare("SELECT * FROM kassen WHERE id = ?");
            $st->execute([$kasseId]);
            return $st->fetchAll(PDO::FETCH_ASSOC);
        }
        return $this->db->query("SELECT * FROM kassen ORDER BY kasse_nr")->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Vollständigkeitskontrolle je Kasse: Belegnummern (Verkauf + Storno, ein Zähler je Kasse und Jahr)
     * und Tagesabschlüsse (eigener Zähler) im Zeitraum auf Lücken prüfen. Dazu der letzte Beleg vor
     * dem Zeitraum, damit der Anschluss sichtbar ist.
     *
     * @return array je Kasse: kasse_nr, belege, erste, letzte, vorher, fehlend[], z_anzahl, z_fehlend[],
     *               summe, nicht_numerisch
     */
    public function vollstaendigkeit(array $kassen, string $von, string $bis): array
    {
        $erg = [];
        $p = ['von' => $von . ' 00:00:00', 'bis' => $bis . ' 23:59:59'];
        foreach ($kassen as $k) {
            $kid = (int)$k['id'];
            $st = $this->db->prepare("
                SELECT bon_nr, typ, YEAR(erstellt_am) AS jahr, bruttobetrag,
                       CAST(SUBSTRING_INDEX(bon_nr, '-', -1) AS UNSIGNED) AS lfd
                FROM kassen_bons
                WHERE kasse_id = :k AND erstellt_am BETWEEN :von AND :bis
                ORDER BY id");
            $st->execute(['k' => $kid] + $p);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);

            $belege = array_values(array_filter($rows, fn($r) => in_array($r['typ'], ['verkauf', 'storno'], true)));
            $zBons  = array_values(array_filter($rows, fn($r) => $r['typ'] === 'z_bon'));

            // Lücken je Jahr (der Zähler beginnt jedes Jahr neu)
            $fehlend = [];
            $nichtNum = 0;
            $jeJahr = [];
            foreach ($belege as $b) {
                if ((int)$b['lfd'] <= 0) { $nichtNum++; continue; }
                $jeJahr[$b['jahr']][] = (int)$b['lfd'];
            }
            foreach ($jeJahr as $jahr => $nrn) {
                $da = array_flip($nrn);
                // Untergrenze: Anschluss an den letzten Beleg vor dem Zeitraum im selben Jahr (sonst 1)
                $vor = $this->db->prepare("
                    SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(bon_nr, '-', -1) AS UNSIGNED)), 0) FROM kassen_bons
                    WHERE kasse_id = :k AND typ IN ('verkauf','storno') AND YEAR(erstellt_am) = :j AND erstellt_am < :von");
                $vor->execute(['k' => $kid, 'j' => $jahr, 'von' => $p['von']]);
                $start = (int)$vor->fetchColumn() + 1;
                for ($n = $start; $n <= max($nrn); $n++) {
                    if (!isset($da[$n])) $fehlend[] = $k['kasse_nr'] . '-' . $jahr . '-' . str_pad((string)$n, 6, '0', STR_PAD_LEFT);
                }
            }

            $zFehlend = [];
            if ($zBons) {
                $zn = array_map(fn($r) => (int)$r['lfd'], $zBons);
                $vorZ = $this->db->prepare("
                    SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(bon_nr, '-', -1) AS UNSIGNED)), 0) FROM kassen_bons
                    WHERE kasse_id = :k AND typ = 'z_bon' AND erstellt_am < :von");
                $vorZ->execute(['k' => $kid, 'von' => $p['von']]);
                $da = array_flip($zn);
                for ($n = (int)$vorZ->fetchColumn() + 1; $n <= max($zn); $n++) {
                    if (!isset($da[$n])) $zFehlend[] = $k['kasse_nr'] . '-Z-' . str_pad((string)$n, 5, '0', STR_PAD_LEFT);
                }
            }

            $erg[] = [
                'kasse_nr'        => $k['kasse_nr'],
                'belege'          => count($belege),
                'erste'           => $belege ? $belege[0]['bon_nr'] : null,
                'letzte'          => $belege ? end($belege)['bon_nr'] : null,
                'fehlend'         => $fehlend,
                'nicht_numerisch' => $nichtNum,
                'summe'           => round(array_sum(array_map(fn($b) => (float)$b['bruttobetrag'], $belege)), 2),
                'z_anzahl'        => count($zBons),
                'z_erste'         => $zBons ? $zBons[0]['bon_nr'] : null,
                'z_letzte'        => $zBons ? end($zBons)['bon_nr'] : null,
                'z_fehlend'       => $zFehlend,
            ];
        }
        return $erg;
    }

    /**
     * Schreibt das Abfrageergebnis zeilenweise (wenig Speicher) als TAB-CSV mit Kopfzeile.
     * @return array [Zeilenanzahl, Spaltennamen]
     */
    private function schreibeCsv(string $sql, array $param, string $pfad): array
    {
        $st = $this->db->prepare($sql);
        $st->execute($param);
        $fh = fopen($pfad, 'w');
        fwrite($fh, "\xEF\xBB\xBF");   // BOM, damit Excel UTF-8 erkennt
        $anzahl = 0;
        $kopf   = null;
        $weg = array_flip(self::OHNE_SPALTEN);
        while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
            $row = array_diff_key($row, $weg);
            if ($kopf === null) {
                $kopf = array_keys($row);
                fputcsv($fh, $kopf, "\t", '"', '');
            }
            fputcsv($fh, array_map(fn($v) => $v === null ? '' : (string)$v, $row), "\t", '"', '');
            $anzahl++;
        }
        if ($kopf === null) {
            // Leere Tabelle: trotzdem Spaltennamen ausgeben
            $kopf = [];
            for ($i = 0; $i < $st->columnCount(); $i++) {
                $kopf[] = $st->getColumnMeta($i)['name'] ?? ('spalte' . $i);
            }
            $kopf = array_values(array_diff($kopf, self::OHNE_SPALTEN));
            fputcsv($fh, $kopf, "\t", '"', '');
        }
        fclose($fh);
        return [$anzahl, $kopf];
    }

    private function schreibeText(string $tmp, string $datei, string $inhalt, array &$uebersicht, string $beschreibung): void
    {
        file_put_contents($tmp . DIRECTORY_SEPARATOR . $datei, "\xEF\xBB\xBF" . $inhalt);
        $uebersicht[] = [$datei, null, hash_file('sha256', $tmp . DIRECTORY_SEPARATOR . $datei), $beschreibung];
    }

    private function firma(): array
    {
        return $this->db->query("SELECT schluessel, wert FROM system_einstellungen
                                 WHERE schluessel IN ('firmenname','strasse','plz','ort','uid_nummer','steuernummer')")
                        ->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    private function firmaZeile(array $e): string
    {
        return trim(($e['firmenname'] ?? '') . ', ' . ($e['strasse'] ?? '') . ', ' . trim(($e['plz'] ?? '') . ' ' . ($e['ort'] ?? '')), ', ');
    }

    private function kassenZeile(array $kassen): string
    {
        return implode(', ', array_map(fn($k) => $k['kasse_nr'] . ' ' . $k['name']
            . ($k['rksv_kassen_id'] ? ' (RKSV-Kassen-ID ' . $k['rksv_kassen_id'] . ')' : ''), $kassen));
    }

    /** E 131 aus der Vorlage, mit Firma, Kassen, Version und Datum befüllt. */
    public function e131(array $kassen): string
    {
        $vorlage = (string)file_get_contents(__DIR__ . '/../../../templates/pruefung/e131_beschreibung.txt');
        $text = strtr($vorlage, [
            '{{VERSION}}' => defined('APP_VERSION') ? APP_VERSION : trim((string)@file_get_contents(__DIR__ . '/../../../VERSION')),
            '{{FIRMA}}'   => $this->firmaZeile($this->firma()),
            '{{KASSEN}}'  => $this->kassenZeile($kassen),
            '{{DATUM}}'   => date('d.m.Y'),
        ]);
        return str_replace(["\r\n", "\n"], ["\n", "\r\n"], $text);
    }

    private function liesmich(string $von, string $bis, array $kassen, array $uebersicht, array $kontrolle, array $hinweise, int $benutzerId): string
    {
        $e  = $this->firma();
        $st = $this->db->prepare("SELECT formularname FROM benutzer WHERE id = ?");
        $st->execute([$benutzerId]);
        $wer = (string)$st->fetchColumn();
        $d = fn($x) => date('d.m.Y', strtotime($x));
        $eur = fn($x) => number_format((float)$x, 2, ',', '.') . ' EUR';

        $t  = "DATENEXPORT KASSE FÜR DIE BETRIEBSPRÜFUNG (§ 131 BAO)\r\n";
        $t .= str_repeat('=', 54) . "\r\n\r\n";
        $t .= 'Unternehmen:   ' . $this->firmaZeile($e) . "\r\n";
        if (!empty($e['uid_nummer']))   $t .= 'UID-Nummer:    ' . $e['uid_nummer'] . "\r\n";
        if (!empty($e['steuernummer'])) $t .= 'Steuernummer:  ' . $e['steuernummer'] . "\r\n";
        $t .= 'Zeitraum:      ' . $d($von) . ' bis ' . $d($bis) . "\r\n";
        $t .= 'Kassen:        ' . $this->kassenZeile($kassen) . "\r\n";
        $t .= 'Erstellt:      ' . date('d.m.Y H:i:s') . ' von ' . $wer . "\r\n";
        $t .= 'Software:      NAHTLOS ' . (defined('APP_VERSION') ? APP_VERSION : '') . "\r\n\r\n";

        $t .= "INHALT\r\n------\r\n";
        $t .= "- Eine CSV-Datei je Tabelle (UTF-8 mit BOM, Trennzeichen TAB, erste Zeile = Spaltennamen).\r\n";
        $t .= "  Spalten, Bedeutung und Datentypen: Datensatzbeschreibung.txt\r\n";
        $t .= "- Verfahrensbeschreibung der Kasse (E 131): E131_Beschreibung.txt\r\n";
        $t .= "- Protokoll aller Kassenvorgänge, auch ohne Beleg (abgebrochene Bons, Kassenlade): protokoll.csv\r\n";
        $t .= "- DEP nach § 7 RKSV (JSON, direkt von der Signatureinrichtung, gesamter Zeitraum seit\r\n";
        $t .= "  Inbetriebnahme): DEP_<Kassen-ID>_<Datum>.json, prüfbar mit dem Prüfwerkzeug des BMF.\r\n";
        $t .= "- Artikelstammdaten sind nicht enthalten; Bezeichnung, EAN und Artikelnummer stehen je\r\n";
        $t .= "  Belegposition. Kundendaten sind aus Datenschutzgründen nicht enthalten (nur interne Nummer).\r\n\r\n";

        $t .= "VOLLSTÄNDIGKEITSKONTROLLE\r\n-------------------------\r\n";
        $t .= "Verkauf und Storno haben je Kasse und Jahr einen gemeinsamen, fortlaufenden Zähler;\r\n";
        $t .= "Tagesabschlüsse (Z) einen eigenen. Geprüft ab dem letzten Beleg vor dem Zeitraum.\r\n\r\n";
        foreach ($kontrolle as $k) {
            $t .= 'Kasse ' . $k['kasse_nr'] . "\r\n";
            if ($k['belege'] === 0) {
                $t .= "  Keine Verkaufs-/Stornobelege im Zeitraum.\r\n";
            } else {
                $t .= '  Belege:          ' . $k['belege'] . ' (' . $k['erste'] . ' bis ' . $k['letzte'] . ")\r\n";
                $t .= '  Summe brutto:    ' . $eur($k['summe']) . " (Verkauf + Storno)\r\n";
                $t .= '  Nummernfolge:    ' . ($k['fehlend'] ? 'FEHLEND: ' . implode(', ', $k['fehlend']) : 'lückenlos') . "\r\n";
                if ($k['nicht_numerisch']) $t .= '  Hinweis:         ' . $k['nicht_numerisch'] . " Beleg(e) mit nicht numerischer Nummer (Test vor Inbetriebnahme)\r\n";
            }
            $t .= '  Tagesabschlüsse: ' . $k['z_anzahl']
                . ($k['z_anzahl'] ? ' (' . $k['z_erste'] . ' bis ' . $k['z_letzte'] . '), ' . ($k['z_fehlend'] ? 'FEHLEND: ' . implode(', ', $k['z_fehlend']) : 'lückenlos') : '')
                . "\r\n\r\n";
        }

        $t .= "DATEIEN\r\n-------\r\n";
        foreach ($uebersicht as [$datei, $anzahl, $hash, $beschreibung]) {
            $t .= $datei . ($anzahl !== null ? ' (' . $anzahl . ' Zeilen)' : '') . "\r\n";
            $t .= '  ' . $beschreibung . "\r\n";
            $t .= '  SHA-256: ' . $hash . "\r\n";
        }
        if ($hinweise) {
            $t .= "\r\nHINWEISE\r\n--------\r\n- " . implode("\r\n- ", $hinweise) . "\r\n";
        }
        return $t;
    }

    private function aufraeumen(string $ordner): void
    {
        foreach (glob($ordner . DIRECTORY_SEPARATOR . '*') ?: [] as $f) @unlink($f);
        @rmdir($ordner);
    }
}
