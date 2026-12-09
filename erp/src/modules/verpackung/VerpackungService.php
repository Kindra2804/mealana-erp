<?php
/**
 * Verpackungen (Migration 280): Kartons/Kuverts/Sackerl als Lagerartikel, Abfrage beim Verpacken,
 * Verbrauch + ARA-Mengen. Schalter unter Einstellungen → Packplatz (alle standardmäßig aus).
 */
require_once __DIR__ . '/VerpackungRepository.php';
require_once __DIR__ . '/../lager/LagerService.php';

class VerpackungService
{
    /** ARA-Materialgruppen (Haushalts- und Gewerbeverpackungen werden nach Material gemeldet). */
    public const MATERIALIEN = [
        'papier'     => 'Papier/Karton/Wellpappe',
        'kunststoff' => 'Kunststoff',
        'metall'     => 'Metall (Eisen)',
        'aluminium'  => 'Aluminium',
        'holz'       => 'Holz',
        'glas'       => 'Glas',
        'verbund'    => 'Materialverbund',
        'textil'     => 'Textil',
        'sonstige'   => 'Sonstiges',
    ];

    private VerpackungRepository $repo;

    public function __construct()
    {
        $this->repo = new VerpackungRepository();
    }

    // ── Schalter ─────────────────────────────────────────────────────────────

    private static function schalter(string $schluessel): bool
    {
        static $werte = null;
        if ($werte === null) {
            try {
                $werte = Database::getInstance()->query(
                    "SELECT schluessel, wert FROM system_einstellungen WHERE schluessel LIKE 'verpackung\\_%'"
                )->fetchAll(PDO::FETCH_KEY_PAIR);
            } catch (Throwable $e) {
                $werte = [];   // vor Migration 280
            }
        }
        return ($werte[$schluessel] ?? '0') === '1';
    }

    /** Verpackungen erfassen (Menüpunkt + Abfrage am Packplatz). */
    public static function aktiv(): bool  { return self::schalter('verpackung_aktiv'); }
    /** Ohne Verpackung kann am Packplatz nicht abgeschlossen werden. */
    public static function pflicht(): bool { return self::aktiv() && self::schalter('verpackung_pflicht'); }
    /** Verpackungen (z.B. Sackerl) dürfen auf die Schnellwahl der Kasse. */
    public static function kasse(): bool   { return self::schalter('verpackung_kasse'); }

    // ── Stammdaten ───────────────────────────────────────────────────────────

    public function alle(bool $nurAktive = false): array
    {
        return $this->repo->findAlle($nurAktive);
    }

    public function naechsteNummer(): string
    {
        return $this->repo->naechsteNummer();
    }

    /** $data: id (leer = neu), artikelnummer, name, ara_material, gewicht_g, meldebestand, aktiv */
    public function speichern(array $data): array
    {
        $id   = (int)($data['id'] ?? 0) ?: null;
        $nr   = trim((string)($data['artikelnummer'] ?? ''));
        $name = trim((string)($data['name'] ?? ''));
        $material = (string)($data['ara_material'] ?? '');
        $gewichtG = str_replace(',', '.', trim((string)($data['gewicht_g'] ?? '')));
        $melde    = trim((string)($data['meldebestand'] ?? ''));

        $fehler = [];
        if ($name === '') $fehler[] = 'Bitte einen Namen eingeben (z.B. „Karton M 30×20×15“).';
        if ($nr === '') $nr = $this->repo->naechsteNummer();
        if (mb_strlen($nr) > 30) $fehler[] = 'Die Artikelnummer darf höchstens 30 Zeichen lang sein.';
        elseif ($this->repo->artikelnummerVergeben($nr, $id)) $fehler[] = "Die Artikelnummer {$nr} ist schon vergeben.";
        if ($material !== '' && !isset(self::MATERIALIEN[$material])) $fehler[] = 'Unbekanntes Material.';
        if ($gewichtG !== '' && (!is_numeric($gewichtG) || (float)$gewichtG < 0)) $fehler[] = 'Das Gewicht bitte als Zahl in Gramm eingeben.';
        if ($melde !== '' && (!ctype_digit($melde))) $fehler[] = 'Der Meldebestand muss eine ganze Zahl sein.';
        if ($id && !$this->repo->findById($id)) $fehler[] = 'Verpackung nicht gefunden.';
        if ($fehler) return ['erfolg' => false, 'fehler' => $fehler];

        $werte = [
            'artikelnummer'   => $nr,
            'name'            => $name,
            'ara_material'    => $material ?: null,
            'gewicht_artikel' => $gewichtG === '' ? null : round((float)$gewichtG) / 1000,   // ganze Gramm (Spalte kg, 3 Nachkommastellen)
            'meldebestand'    => $melde === '' ? null : (int)$melde,
            'aktiv'           => empty($data['aktiv']) ? 0 : 1,
        ];
        if ($id) {
            $this->repo->update($id, $werte);
            Logger::log('verpackung.bearbeiten', 'artikel', $id, $werte);
        } else {
            $id = $this->repo->insert($werte);
            Logger::log('verpackung.anlegen', 'artikel', $id, $werte);
        }
        return ['erfolg' => true, 'id' => $id];
    }

    // ── Packplatz ────────────────────────────────────────────────────────────

    /**
     * Wandelt die Auswahl vom Packplatz ({artikel_id: menge}) in geprüfte Zeilen um.
     * Nur aktive Verpackungen, Menge 1–99.
     */
    public function auswahlPruefen(array $auswahl): array
    {
        $zeilen = [];
        foreach ($auswahl as $artikelId => $menge) {
            $artikelId = (int)$artikelId;
            $menge = (int)$menge;
            if ($artikelId <= 0 || $menge <= 0) continue;
            $vp = $this->repo->findById($artikelId);
            if (!$vp || !(int)$vp['aktiv']) continue;
            $zeilen[] = ['verpackung' => $vp, 'menge' => min($menge, 99)];
        }
        return $zeilen;
    }

    /**
     * Bucht die verwendeten Verpackungen als Lagerabgang (Referenz = Auftragsnummer) und merkt sie
     * für Auswertung/ARA. Läuft in der Transaktion des Packplatz-Abschlusses.
     */
    public function verbrauchBuchen(array $zeilen, int $auftragId, string $auftragNr, ?int $lieferungId, ?int $benutzerId): void
    {
        $lager = new LagerService();
        foreach ($zeilen as $z) {
            $vp = $z['verpackung'];
            $lagerId = $this->repo->lagerFuerAbgang((int)$vp['id']);
            $lager->warenausgang([
                'artikel_id'  => (int)$vp['id'],
                'lager_id'    => $lagerId,
                'menge'       => $z['menge'],
                'referenz'    => $auftragNr,
                'notiz'       => 'Verpackung beim Verpacken',
                'benutzer_id' => $benutzerId,
            ]);
            $this->repo->insertVerbrauch([
                'artikel_id'   => (int)$vp['id'],
                'menge'        => $z['menge'],
                'lager_id'     => $lagerId,
                'auftrag_id'   => $auftragId,
                'lieferung_id' => $lieferungId,
                'gewicht_kg'   => $vp['gewicht_artikel'],
                'ara_material' => $vp['ara_material'],
                'benutzer_id'  => $benutzerId,
            ]);
        }
    }

    public function fuerAuftrag(int $auftragId): array
    {
        return $this->repo->verbrauchFuerAuftrag($auftragId);
    }

    // ── Auswertung ───────────────────────────────────────────────────────────

    /**
     * Verbrauch im Zeitraum: Zeilen je Verpackung (Packplatz/Kasse getrennt) + ARA-Summe in kg je Material.
     * 'ohne_gewicht' = Verpackungen ohne Gewicht/Material (fehlen in der ARA-Summe).
     */
    public function auswertung(string $von, string $bis): array
    {
        $zeilen = $this->repo->verbrauchImZeitraum($von, $bis);
        $ara = [];
        $ohneAngaben = [];
        foreach ($zeilen as $z) {
            if ((float)$z['menge'] <= 0) continue;
            if ($z['ara_material'] === '' || (float)$z['kg'] <= 0) {
                $ohneAngaben[$z['id']] = $z['name'];
                continue;
            }
            $m = $z['ara_material'];
            $ara[$m] = ($ara[$m] ?? 0) + (float)$z['kg'];
        }
        ksort($ara);
        return ['zeilen' => $zeilen, 'ara' => $ara, 'ohne_angaben' => $ohneAngaben];
    }
}
