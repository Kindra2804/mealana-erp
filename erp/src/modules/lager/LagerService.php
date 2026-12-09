<?php

require_once __DIR__ . '/../../core/Logger.php';
require_once __DIR__ . '/LagerRepository.php';
require_once __DIR__ . '/../artikel/ArtikelRepository.php';

/**
 * LagerService – Geschäftslogik für Wareneingänge, Chargen und Lagerbestand
 *
 * Koordiniert LagerRepository und ArtikelRepository.
 * Kernmethode: wareneingang() bucht Menge in Lager und protokolliert die Bewegung.
 *
 * Auslaufartikel-Automatik (pruefAuslaufartikelStatus):
 *   ist_auslaufartikel = 1 → bei Bestand 0: Artikel automatisch deaktivieren (aktiv = 0)
 *                         → bei Bestand > 0 nach Eingang: automatisch reaktivieren
 *   Bei Kind-Artikeln: Vater-Status folgt automatisch (aktiv wenn min. 1 Kind aktiv).
 *   Alle Statusänderungen werden als Jarvis-Log-Einträge protokolliert.
 *
 * Charge-Nachtrag (chargeNachtragen):
 *   Wenn beim Wareneingang keine Charge erfasst wurde (charge_status = 'nachzutragen'),
 *   kann die Charge nachträglich eingetragen werden. Die Menge wird von der Null-Charge-Zeile
 *   auf eine neue Charge-Zeile umgebucht. Wenn die Null-Charge-Zeile leer wird, wird sie gelöscht.
 *
 * Jarvis = System-User (username='system') für automatische Log-Einträge ohne menschliche Session.
 */
class LagerService
{
    private LagerRepository   $repo;
    private ArtikelRepository $artikelRepo;

    public function __construct()
    {
        $this->repo        = new LagerRepository();
        $this->artikelRepo = new ArtikelRepository();
    }

    /**
     * Gibt die ID des System-Users "Jarvis" zurück.
     * Jarvis führt automatische Aktionen durch (Auslaufartikel-Status etc.)
     * und wird für Logger::log() als $benutzerId übergeben.
     */
    private function getJarvisId(): int
    {
        $db = Database::getInstance();
        $stmt = $db->prepare("SELECT id FROM benutzer WHERE username = 'system'");
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    /**
     * Prüft ob der Status eines Auslaufartikels angepasst werden muss.
     * Wird nach jedem Wareneingang aufgerufen (Reaktivierung möglich).
     *
     * Logik:
     *   ist_auslaufartikel = 0 → nichts tun
     *   Neuer Bestand > 0 + Artikel gerade inaktiv → reaktivieren
     *   Neuer Bestand = 0 + Artikel gerade aktiv → deaktivieren
     *   Bei Kind-Artikel: Vater-Aktivstatus abhängig von Anzahl aktiver Kinder
     */
    public function pruefAuslaufartikelStatus(int $artikelId, float $neuerBestand): void
    {
        $artikel = $this->artikelRepo->findById($artikelId);
        if (!$artikel || !$artikel['ist_auslaufartikel']) return;

        $sollAktiv = $neuerBestand > 0 ? 1 : 0;
        if ($artikel['aktiv'] == $sollAktiv) return; // Keine Änderung nötig

        $jarvisId = $this->getJarvisId();

        $this->artikelRepo->setArtikelAktiv($artikelId, $sollAktiv);
        Logger::log('artikel_aktiv.geaendert', 'artikel', $artikelId, [
            'aktiv'        => $sollAktiv,
            'artikelnummer' => $artikel['artikelnummer'],
        ], $jarvisId);

        // Bei Kind-Artikel: Vater-Status prüfen ob er noch aktive Kinder hat
        if ($artikel['vaterartikel_id']) {
            $nochKinderAktiv = $this->artikelRepo->countAktiveKinder($artikel['vaterartikel_id']);
            $vater = $this->artikelRepo->findById($artikel['vaterartikel_id']);
            $vaterSollAktiv = $nochKinderAktiv > 0 ? 1 : 0;

            if ($vater && $vater['aktiv'] != $vaterSollAktiv) {
                $this->artikelRepo->setArtikelAktiv($artikel['vaterartikel_id'], $vaterSollAktiv);
                Logger::log('artikel_aktiv.geaendert', 'artikel', $artikel['vaterartikel_id'], [
                    'aktiv'        => $vaterSollAktiv,
                    'artikelnummer' => $vater['artikelnummer'],
                ], $jarvisId);
            }
        }
    }

    /**
     * Bucht einen Wareneingang in den Lagerbestand.
     *
     * Pflichtfelder: artikel_id, lager_id, menge > 0.
     * Optionale Felder: charge, lieferant_id, ek_preis, notiz, referenz, mindestbestand.
     *
     * Ablauf:
     * 1. Validierung
     * 2. Optional: Auslaufartikel reaktivieren wenn reaktivieren = 1 gesetzt
     * 3. Aktuellen Bestand lesen
     * 4. Neuen Bestand berechnen
     * 5. Charge-Status setzen (erfasst/nachzutragen/null)
     * 6. Lagerbestand upserten
     * 7. Auslaufartikel-Status prüfen
     * 8. Lagerbewegung protokollieren
     */
    public function wareneingang(array $data): array
    {
        $fehler = $this->validiere($data);
        if (!empty($fehler)) {
            return ['erfolg' => false, 'fehler' => $fehler];
        }

        $artikelId = (int) $data['artikel_id'];

        // Optionale manuelle Reaktivierung eines Auslaufartikels
        if (!empty($data['reaktivieren']) && $data['reaktivieren'] == '1') {
            $this->artikelRepo->setAuslaufartikelAktiv($artikelId, 1);
            $this->artikelRepo->setArtikelAktiv($artikelId, 1);
            // Bei Vater-Artikel: alle Kinder ebenfalls reaktivieren
            $this->artikelRepo->propagateAuslaufZuKindern($artikelId, 1);
            Logger::log('artikel.reaktiviert', 'artikel', $artikelId, [
                'lager_id' => $data['lager_id'],
                'menge'    => $data['menge'],
            ], $data['benutzer_id'] ?? null);
        }

        $bestandVorher = $this->repo->getBestand(
            $artikelId,
            (int) $data['lager_id'],
            $data['charge'] ?? null
        );

        $bestandNachher = $bestandVorher + (float) $data['menge'];

        $chargePflicht = $this->repo->getChargePflicht($artikelId);

        $this->repo->upsertBestand([
            'artikel_id'    => $artikelId,
            'lager_id'      => $data['lager_id'],
            'charge'        => $data['charge'] ?? null,
            'charge_status' => !empty($data['charge'])
                ? 'erfasst'
                : ($chargePflicht ? 'nachzutragen' : null),
            'bestand'       => $bestandNachher,
            'mindestbestand' => $data['mindestbestand'] ?? 0,
        ]);

        // Nach dem Buchen: Auslaufartikel-Automatik prüfen (Reaktivierung bei Bestand > 0)
        $this->pruefAuslaufartikelStatus($artikelId, $bestandNachher);

        $bewegungId = $this->repo->insertBewegung([
            'artikel_id'    => $artikelId,
            'lager_id'      => $data['lager_id'],
            'lieferant_id'  => $data['lieferant_id'] ?? null,
            'ek_preis'      => $data['ek_preis'] ?? null,
            'charge'        => $data['charge'] ?? null,
            'bewegungstyp'  => 'eingang',
            'menge'         => $data['menge'],
            'bestand_vorher'  => $bestandVorher,
            'bestand_nachher' => $bestandNachher,
            'referenz'      => $data['referenz'] ?? null,
            'notiz'         => $data['notiz'] ?? null,
            'benutzer_id'   => $data['benutzer_id'] ?? null,
        ]);

        Logger::log('wareneingang.buchen', 'lagerbestand', $bewegungId, [
            'artikel_id'     => $artikelId,
            'lager_id'       => $data['lager_id'],
            'menge'          => $data['menge'],
            'bestand_nachher' => $bestandNachher,
        ], $data['benutzer_id'] ?? null);

        return ['erfolg' => true];
    }

    /** Validiert Pflichtfelder des Wareneingangs: artikel_id, lager_id, menge > 0. */
    private function validiere(array $data): array
    {
        $fehler = [];
        if (empty($data['artikel_id'])) {
            $fehler[] = 'Artikel muss ausgewählt sein';
        } elseif ($this->artikelRepo->istVater((int) $data['artikel_id'])) {
            // Vater-Artikel darf nie eigenen Bestand bekommen — Bestand ist die Summe seiner Kinder.
            $fehler[] = 'Ein Vater-Artikel kann keinen eigenen Lagerbestand bekommen — bitte die konkrete Variante (Kind-Artikel) auswählen';
        }
        if (empty($data['lager_id'])) {
            $fehler[] = 'Lager ist Pflichtfeld';
        }
        if (empty($data['menge']) || $data['menge'] <= 0) {
            $fehler[] = 'Menge muss größer als 0 sein';
        }
        return $fehler;
    }

    /** Gibt die UNION-ALL Lager-Übersicht zurück (alle Artikel mit Bestand > 0). */
    public function getUebersicht(): array
    {
        return $this->repo->findUebersicht();
    }

    /**
     * Trägt eine Charge für einen bestehenden Lagerbestand-Eintrag (charge_status = 'nachzutragen') nach.
     *
     * Ablauf:
     * 1. Lagerbestand-ID prüfen (existiert, Menge nicht überschritten)
     * 2. Existierende Charge-Zeile (oder neue) mit Menge erhöhen
     * 3. Null-Charge-Zeile um die umgebuchte Menge verringern (oder löschen)
     * 4. Lagerbewegung vom Typ 'korrektur' protokollieren
     */
    public function chargeNachtragen(int $lagerbestand_id, string $charge, float $menge, ?int $benutzerId = null): array
    {
        if (empty($charge)) {
            return ['erfolg' => false, 'fehler' => 'Charge darf nicht leer sein'];
        }
        if ($menge <= 0) {
            return ['erfolg' => false, 'fehler' => 'Gültige Menge eingeben'];
        }

        $lb = $this->repo->findLagerbestandById($lagerbestand_id);
        if (!$lb) {
            return ['erfolg' => false, 'fehler' => 'Lagerbestands-ID nicht gefunden'];
        }
        if ($menge > $lb['bestand']) {
            return ['erfolg' => false, 'fehler' => 'Menge überschreitet Bestand des Artikels'];
        }

        $artikelId = (int) $lb['artikel_id'];
        $vorhanden = $this->repo->getBestand($artikelId, $lb['lager_id'], $charge);

        // Neue Charge-Zeile anlegen oder bestehende erhöhen
        $this->repo->upsertBestand([
            'artikel_id'    => $artikelId,
            'lager_id'      => $lb['lager_id'],
            'charge'        => $charge,
            'charge_status' => 'erfasst',
            'bestand'       => $vorhanden + $menge,
            'mindestbestand' => 0,
        ]);

        // Null-Charge-Zeile verringern oder löschen
        $neuerNullBestand = $lb['bestand'] - $menge;
        if ($neuerNullBestand <= 0) {
            $this->repo->deleteBestand($lb['id']);
        } else {
            $this->repo->updateBestandMenge($lb['id'], $neuerNullBestand);
        }

        $this->repo->insertBewegung([
            'artikel_id'      => $artikelId,
            'lager_id'        => $lb['lager_id'],
            'lieferant_id'    => null,
            'ek_preis'        => null,
            'charge'          => $charge,
            'bewegungstyp'    => 'korrektur',
            'menge'           => $menge,
            'bestand_vorher'  => $lb['bestand'],
            'bestand_nachher' => $lb['bestand'] - $menge,
            'referenz'        => null,
            'notiz'           => 'Charge nachgetragen',
            'benutzer_id'     => $benutzerId,
        ]);

        Logger::log('lager.charge_nachtragen', 'lagerbestand', $lagerbestand_id, ['charge' => $charge]);

        return ['erfolg' => true];
    }

    /**
     * Bucht einen Warenausgang aus dem Lagerbestand.
     *
     * Pflichtfelder: artikel_id, lager_id, menge > 0.
     * Optional: charge — wenn angegeben, wird genau diese Charge reduziert.
     * Schreibt lager_bewegungen (Typ 'ausgang'), reduziert lagerbestand,
     * prüft Auslaufartikel-Automatik und erzeugt einen Logger-Eintrag.
     */
    public function warenausgang(array $data): array
    {
        $artikelId = (int)($data['artikel_id'] ?? 0);
        $lagerId   = (int)($data['lager_id']   ?? 0);
        $menge     = (float)($data['menge']     ?? 0);
        $charge    = $data['charge'] ?? null;

        if (!$artikelId || !$lagerId || $menge <= 0) {
            return ['erfolg' => false, 'fehler' => 'Ungültige Daten für Warenausgang'];
        }

        // Vorher/Nachher im Bewegungslog: bei Charge der Bestand DIESER Charge
        // (wie beim Wareneingang), sonst der Gesamtbestand im Lager
        $bestandVorher  = $charge !== null
            ? $this->repo->getBestand($artikelId, $lagerId, $charge)
            : $this->repo->getTotalBestand($artikelId, $lagerId);
        $this->repo->reduziereBestand($artikelId, $lagerId, $menge, $charge);
        $bestandNachher = max(0.0, $bestandVorher - $menge);

        $bewegungId = $this->repo->insertBewegung([
            'artikel_id'      => $artikelId,
            'lager_id'        => $lagerId,
            'lieferant_id'    => null,
            'ek_preis'        => null,
            'charge'          => $charge,
            'bewegungstyp'    => 'ausgang',
            'menge'           => $menge,
            'bestand_vorher'  => $bestandVorher,
            'bestand_nachher' => $bestandNachher,
            'referenz'        => $data['referenz'] ?? null,
            'notiz'           => $data['notiz']    ?? null,
            'benutzer_id'     => $data['benutzer_id'] ?? null,
        ]);

        $this->pruefAuslaufartikelStatus($artikelId, $this->repo->getTotalBestand($artikelId, $lagerId));

        Logger::log('warenausgang.buchen', 'lagerbestand', $bewegungId, [
            'artikel_id'      => $artikelId,
            'lager_id'        => $lagerId,
            'menge'           => $menge,
            'charge'          => $charge,
            'bestand_nachher' => $bestandNachher,
        ], $data['benutzer_id'] ?? null);   // ohne Sitzung (Cron/CLI) sonst Absturz im Logger

        return ['erfolg' => true];
    }

    /**
     * Bucht Schwund (Verlust, Beschädigung) aus einem Lager aus.
     * Wie warenausgang(), aber bewegungstyp='schwund' — filterbar im Lagerprotokoll.
     * Optional: charge — wenn angegeben, wird genau diese Charge als Schwund gebucht.
     */
    public function warenSchwund(array $data): array
    {
        $artikelId = (int)($data['artikel_id'] ?? 0);
        $lagerId   = (int)($data['lager_id']   ?? 0);
        $menge     = (float)($data['menge']     ?? 0);
        $charge    = $data['charge'] ?? null;

        if (!$artikelId || !$lagerId || $menge <= 0) {
            return ['erfolg' => false, 'fehler' => 'Ungültige Daten für Schwundbuchung'];
        }

        // Vorher/Nachher im Bewegungslog: bei Charge der Bestand DIESER Charge
        // (wie beim Wareneingang), sonst der Gesamtbestand im Lager
        $bestandVorher  = $charge !== null
            ? $this->repo->getBestand($artikelId, $lagerId, $charge)
            : $this->repo->getTotalBestand($artikelId, $lagerId);
        $this->repo->reduziereBestand($artikelId, $lagerId, $menge, $charge);
        $bestandNachher = max(0.0, $bestandVorher - $menge);

        $bewegungId = $this->repo->insertBewegung([
            'artikel_id'      => $artikelId,
            'lager_id'        => $lagerId,
            'lieferant_id'    => null,
            'ek_preis'        => null,
            'charge'          => $charge,
            'bewegungstyp'    => 'schwund',
            'menge'           => $menge,
            'bestand_vorher'  => $bestandVorher,
            'bestand_nachher' => $bestandNachher,
            'referenz'        => $data['referenz']    ?? null,
            'notiz'           => $data['notiz']       ?? null,
            'benutzer_id'     => $data['benutzer_id'] ?? null,
        ]);

        Logger::log('lager.schwund', 'lagerbestand', $bewegungId, [
            'artikel_id'      => $artikelId,
            'lager_id'        => $lagerId,
            'menge'           => $menge,
            'bestand_nachher' => $bestandNachher,
        ]);

        return ['erfolg' => true];
    }

    public const KORREKTUR_GRUENDE = [
        'fehlbuchung'    => 'Fehlbuchung',
        'schwund'        => 'Schwund / nicht auffindbar',
        'bruch'          => 'Bruch / beschädigt',
        'eigenverbrauch' => 'Eigenverbrauch / Muster',
        'gefunden'       => 'Gefunden / Mehrbestand',
        'sonstiges'      => 'Sonstiges',
    ];

    /**
     * Bestand korrigieren (Artikel → Lager): Bestand einer Zeile Artikel × Lager × Charge auf einen
     * neuen Wert setzen, mit Grund. Bewegungslog-Typ 'korrektur' (Grund + Notiz in der Notiz),
     * vorher/nachher sichtbar. Shop-Bestand zieht über lagerbestand.geaendert_am nach.
     * Recht: wie Inventur anlegen (Jacky 2026-11-14: „jeder der Inventur darf, darf korrigieren“).
     */
    public function bestandKorrigieren(int $artikelId, int $lagerId, ?string $charge, float $neu, string $grund, ?string $notiz, ?int $benutzerId): array
    {
        $charge = ($charge !== null && trim($charge) !== '') ? trim($charge) : null;
        if (!$artikelId || !$lagerId)               return ['erfolg' => false, 'fehler' => 'Artikel und Lager fehlen'];
        if ($neu < 0 || !is_finite($neu))           return ['erfolg' => false, 'fehler' => 'Der neue Bestand darf nicht negativ sein'];
        if (!isset(self::KORREKTUR_GRUENDE[$grund])) return ['erfolg' => false, 'fehler' => 'Bitte einen Grund wählen'];
        if ($grund === 'sonstiges' && trim((string)$notiz) === '') return ['erfolg' => false, 'fehler' => 'Bei „Sonstiges“ bitte eine Notiz eintragen'];

        $vorher = $this->repo->getBestand($artikelId, $lagerId, $charge);
        $diff   = round($neu - $vorher, 3);
        if (abs($diff) < 0.0005) return ['erfolg' => false, 'fehler' => 'Der Bestand ist schon ' . rtrim(rtrim(number_format($vorher, 3, ',', ''), '0'), ',')];

        $this->repo->setzeBestandWert($artikelId, $lagerId, $charge, $neu);
        $text = self::KORREKTUR_GRUENDE[$grund] . (trim((string)$notiz) !== '' ? ': ' . trim($notiz) : '');
        $bewegungId = $this->repo->insertBewegung([
            'artikel_id'      => $artikelId,
            'lager_id'        => $lagerId,
            'lieferant_id'    => null,
            'ek_preis'        => null,
            'charge'          => $charge,
            'bewegungstyp'    => 'korrektur',
            'menge'           => abs($diff),
            'bestand_vorher'  => $vorher,
            'bestand_nachher' => $neu,
            'referenz'        => 'Bestandskorrektur ' . ($diff > 0 ? '+' : '−') . rtrim(rtrim(number_format(abs($diff), 3, ',', ''), '0'), ','),
            'notiz'           => mb_substr($text, 0, 255),
            'benutzer_id'     => $benutzerId,
        ]);
        $this->pruefAuslaufartikelStatus($artikelId, $this->repo->getTotalBestand($artikelId, $lagerId));
        Logger::log('lager.bestand_korrigiert', 'lagerbestand', $bewegungId, [
            'artikel_id' => $artikelId, 'lager_id' => $lagerId, 'charge' => $charge,
            'vorher' => $vorher, 'nachher' => $neu, 'grund' => $grund, 'notiz' => $notiz,
        ], $benutzerId);
        return ['erfolg' => true, 'vorher' => $vorher, 'nachher' => $neu, 'differenz' => $diff];
    }

    /**
     * Eigener Bestand eines Vaters (Zeilen ≠ 0). Entsteht, wenn ein Artikel mit Bestand nachträglich
     * Varianten bekommt — der Bestand wäre sonst unsichtbar (Liste zählt nur Kinder), steckt aber
     * weiter im Lagerwert/Inventur/JTL-Abgleich (Fund 2026-11-16, ID-U-A71).
     */
    public function eigenerBestandZeilen(int $artikelId): array
    {
        return $this->repo->findBestandszeilenUngleichNull($artikelId);
    }

    /**
     * Übergibt den kompletten eigenen Bestand eines Vaters an eine seiner Varianten,
     * je Lager × Charge. Hat das Kind für Lager × Charge noch keine Zeile, wird die Zeile
     * umgehängt (Lagerplätze/charge_status bleiben dran), sonst addiert und die Vater-Zeile
     * gelöscht. Bewegungslog: Ausgang beim Vater + Eingang beim Kind, Referenz „Übergabe an Variante“.
     */
    public function bestandAufVarianteUebertragen(int $vaterId, int $kindId, ?int $benutzerId = null): array
    {
        $kind = $this->artikelRepo->findById($kindId);
        if (!$kind || (int)($kind['vaterartikel_id'] ?? 0) !== $vaterId) {
            return ['erfolg' => false, 'fehler' => 'Die gewählte Variante gehört nicht zu diesem Artikel'];
        }
        $vater = $this->artikelRepo->findById($vaterId);
        $zeilen = $this->repo->findBestandszeilenUngleichNull($vaterId);
        if (empty($zeilen)) {
            return ['erfolg' => true, 'menge' => 0];
        }

        $db = Database::getInstance();
        $eigeneTransaktion = !$db->inTransaction();
        if ($eigeneTransaktion) $db->beginTransaction();
        try {
            $summe = 0.0;
            foreach ($zeilen as $z) {
                $lagerId = (int)$z['lager_id'];
                $charge  = $z['charge'];
                $menge   = (float)$z['bestand'];
                $kindVorher = $this->repo->getBestand($kindId, $lagerId, $charge);
                $kindZeile  = $this->repo->findLagerbestandIdByKey($kindId, $lagerId, $charge);

                if ($kindZeile) {
                    $this->repo->setzeBestandWert($kindId, $lagerId, $charge, $kindVorher + $menge);
                    $this->repo->deleteBestand((int)$z['id']);
                } else {
                    $this->repo->bestandszeileUmhaengen((int)$z['id'], $kindId);
                }

                $basis = [
                    'lager_id' => $lagerId, 'lieferant_id' => null, 'ek_preis' => null,
                    'charge' => $charge, 'menge' => abs($menge),
                    'referenz' => 'Übergabe an Variante', 'benutzer_id' => $benutzerId,
                ];
                $this->repo->insertBewegung($basis + [
                    'artikel_id' => $vaterId, 'bewegungstyp' => $menge > 0 ? 'ausgang' : 'eingang',
                    'bestand_vorher' => $menge, 'bestand_nachher' => 0,
                    'notiz' => 'Vater-Bestand übergeben an ' . $kind['artikelnummer'],
                ]);
                $this->repo->insertBewegung($basis + [
                    'artikel_id' => $kindId, 'bewegungstyp' => $menge > 0 ? 'eingang' : 'ausgang',
                    'bestand_vorher' => $kindVorher, 'bestand_nachher' => $kindVorher + $menge,
                    'notiz' => 'Vom Vater ' . ($vater['artikelnummer'] ?? $vaterId) . ' übernommen',
                ]);
                $summe += $menge;
            }
            if ($eigeneTransaktion) $db->commit();
        } catch (Throwable $e) {
            if ($eigeneTransaktion && $db->inTransaction()) $db->rollBack();
            return ['erfolg' => false, 'fehler' => 'Übergabe fehlgeschlagen: ' . $e->getMessage()];
        }

        Logger::log('lager.vater_bestand_uebergeben', 'artikel', $vaterId, [
            'kind_id' => $kindId, 'kind_nr' => $kind['artikelnummer'], 'menge' => $summe, 'zeilen' => count($zeilen),
        ], $benutzerId ?? ($_SESSION['benutzer']['id'] ?? $this->getJarvisId()));

        return ['erfolg' => true, 'menge' => $summe, 'kind_nr' => $kind['artikelnummer']];
    }

    /** Für den Korrektur-Dialog: alle aktiven Lager mit dem Bestand des Artikels je Charge */
    public function bestandFuerKorrektur(int $artikelId): array
    {
        $db = Database::getInstance();
        $lager = $db->query("SELECT id, name FROM lager WHERE aktiv = 1 ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
        $st = $db->prepare("SELECT lager_id, charge, bestand FROM lagerbestand WHERE artikel_id = ? ORDER BY charge IS NOT NULL, charge");
        $st->execute([$artikelId]);
        $jeLager = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $jeLager[(int)$r['lager_id']][] = ['charge' => $r['charge'], 'bestand' => (float)$r['bestand']];
        }
        foreach ($lager as &$l) {
            $l['id'] = (int)$l['id'];
            $l['zeilen'] = $jeLager[$l['id']] ?? [];
            $l['gesamt'] = array_sum(array_column($l['zeilen'], 'bestand'));
        }
        unset($l);
        usort($lager, fn($a, $b) => ($b['gesamt'] > 0) <=> ($a['gesamt'] > 0));   // Lager mit Bestand zuerst
        return $lager;
    }

    /**
     * Wie warenausgang(), aber erlaubt negativen Bestand.
     * Für Kasse-Verkauf wenn ueberverkauf_erlaubt=1 und Bestand=0.
     * Optional: charge — wenn angegeben, wird genau diese Charge reduziert.
     * Bewegungslog zeigt den echten Wert (z.B. vorher=0, nachher=-1).
     */
    public function warenausgangKasse(array $data): array
    {
        $artikelId = (int)($data['artikel_id'] ?? 0);
        $lagerId   = (int)($data['lager_id']   ?? 0);
        $menge     = (float)($data['menge']     ?? 0);
        $charge    = $data['charge'] ?? null;

        if (!$artikelId || !$lagerId || $menge <= 0) {
            return ['erfolg' => false, 'fehler' => 'Ungültige Daten für Warenausgang'];
        }

        $bestandVorher  = $charge !== null
            ? $this->repo->getBestand($artikelId, $lagerId, $charge)
            : $this->repo->getTotalBestand($artikelId, $lagerId);
        $this->repo->reduziereBestandKasse($artikelId, $lagerId, $menge, $charge);
        $bestandNachher = $bestandVorher - $menge; // kein max(0,...) — erlaubt negativ

        $bewegungId = $this->repo->insertBewegung([
            'artikel_id'      => $artikelId,
            'lager_id'        => $lagerId,
            'lieferant_id'    => null,
            'ek_preis'        => null,
            'charge'          => $charge,
            'bewegungstyp'    => 'ausgang',
            'menge'           => $menge,
            'bestand_vorher'  => $bestandVorher,
            'bestand_nachher' => $bestandNachher,
            'referenz'        => $data['referenz'] ?? null,
            'notiz'           => $data['notiz']    ?? null,
            'benutzer_id'     => $data['benutzer_id'] ?? null,
        ]);

        $this->pruefAuslaufartikelStatus($artikelId, $this->repo->getTotalBestand($artikelId, $lagerId));

        Logger::log('kasse.warenausgang', 'lagerbestand', $bewegungId, [
            'artikel_id'      => $artikelId,
            'lager_id'        => $lagerId,
            'menge'           => $menge,
            'charge'          => $charge,
            'bestand_nachher' => $bestandNachher,
        ]);

        return ['erfolg' => true];
    }

    /** Gibt alle Lagerbestand-Einträge zurück bei denen die Charge noch nachzutragen ist. */
    public function getNachzutragendeChargen(): array
    {
        return $this->repo->findNachzutragendeChargen();
    }

    /** Gibt alle aktiven Lager zurück (für Dropdown). */
    public function getAlleLager(): array
    {
        return $this->repo->findAlleLager();
    }

    // -------------------------------------------------------------------------
    // Lager-Stammdaten (Verwaltungs-UI)
    // -------------------------------------------------------------------------

    /**
     * Gibt alle Lager gruppiert nach Beziehungstyp zurück, für die 3-Card-Ansicht:
     * 'eigen' | 'partner_bestand' | 'haendler_aussenlager'.
     *
     * @param array $filter Optionale Filter: ['aktiv' => 0|1]
     */
    public function getAlleGruppiert(array $filter = []): array
    {
        $alle = $this->repo->findAlleMitDetails($filter);

        $gruppiert = ['eigen' => [], 'partner_bestand' => [], 'haendler_aussenlager' => []];
        foreach ($alle as $lager) {
            $gruppiert[$lager['lager_beziehung']][] = $lager;
        }
        return $gruppiert;
    }

    /** Gibt ein Lager anhand ID zurück, oder false wenn nicht gefunden. */
    public function getLagerById(int $id): array|false
    {
        return $this->repo->findLagerById($id);
    }

    /**
     * Legt ein neues Lager an.
     * Validiert: Name Pflichtfeld, Typ + Beziehung müssen gültige Enum-Werte sein.
     */
    public function saveLager(array $data): array
    {
        $fehler = $this->validiereLager($data);
        if (!empty($fehler)) {
            return ['erfolg' => false, 'fehler' => $fehler];
        }

        $data = $this->bereinigeLager($data);
        $id   = $this->repo->insertLager($data);
        return ['erfolg' => true, 'id' => $id];
    }

    /**
     * Aktualisiert ein bestehendes Lager. Validierung identisch zu saveLager().
     * Die Bestands-Sperre greift auch hier, falls jemand über das Aktiv-Häkchen
     * im Bearbeiten-Formular deaktiviert (nicht nur über den 🗑️-Button).
     */
    public function aktualisiereLager(array $data): array
    {
        if (empty($data['id'])) {
            return ['erfolg' => false, 'fehler' => ['ID fehlt.']];
        }

        $fehler = $this->validiereLager($data);
        if (!empty($fehler)) {
            return ['erfolg' => false, 'fehler' => $fehler];
        }

        $data = $this->bereinigeLager($data);

        if ($data['aktiv'] === 0) {
            $sperrgrund = $this->pruefeDeaktivierungErlaubt((int)$data['id']);
            if ($sperrgrund !== null) {
                return ['erfolg' => false, 'fehler' => [$sperrgrund]];
            }
        }

        $this->repo->updateLager($data);
        return ['erfolg' => true];
    }

    /**
     * Setzt den Aktiv-Status eines Lagers.
     * Deaktivieren ist nur erlaubt, wenn das Lager keinen Bestand mehr hat
     * (sonst könnten Artikel "unsichtbar" auf einem ausgeblendeten Lager liegen bleiben).
     */
    public function setLagerAktiv(int $id, int $aktiv): array
    {
        if ($aktiv === 0) {
            $sperrgrund = $this->pruefeDeaktivierungErlaubt($id);
            if ($sperrgrund !== null) {
                return ['erfolg' => false, 'fehler' => [$sperrgrund]];
            }
        }

        $this->repo->setLagerAktiv($id, $aktiv);
        return ['erfolg' => true];
    }

    /** Gibt eine Fehlermeldung zurück wenn Deaktivieren nicht erlaubt ist (Bestand > 0), sonst null. */
    private function pruefeDeaktivierungErlaubt(int $id): ?string
    {
        $bestand = $this->repo->getGesamtbestandFuerLager($id);
        if ($bestand > 0) {
            return "Lager hat noch Bestand ({$bestand}) — erst umlagern.";
        }
        return null;
    }

    /** Validiert Name, Typ und Beziehungstyp. */
    private function validiereLager(array $data): array
    {
        $fehler = [];

        if (empty($data['name'])) {
            $fehler[] = 'Name ist Pflichtfeld.';
        }

        $gueltigeTypen = ['ladengeschaeft', 'messe', 'extern', 'lager'];
        if (empty($data['typ']) || !in_array($data['typ'], $gueltigeTypen, true)) {
            $fehler[] = 'Typ ist ungültig.';
        }

        $gueltigeBeziehungen = ['eigen', 'partner_bestand', 'haendler_aussenlager'];
        if (empty($data['lager_beziehung']) || !in_array($data['lager_beziehung'], $gueltigeBeziehungen, true)) {
            $fehler[] = 'Beziehung ist ungültig.';
        }

        return $fehler;
    }

    /**
     * Normalisiert Formular-Daten: Checkbox → 0/1.
     * partner_id/kunde_id werden hier nicht gesetzt (kein Feld im Lager-Formular) —
     * die Zuweisung passiert später im Partner- bzw. Kunden-Formular.
     */
    private function bereinigeLager(array $data): array
    {
        $data['aktiv']                       = !empty($data['aktiv']) ? 1 : 0;
        $data['fuer_offline_kasse_waehlbar'] = !empty($data['fuer_offline_kasse_waehlbar']) ? 1 : 0;
        $data['partner_id']                  = $data['partner_id'] ?? null;
        $data['kunde_id']                    = $data['kunde_id']   ?? null;
        return $data;
    }

    /**
     * Gibt den Bestand pro Lager + Charge für einen Artikel zurück.
     * Gruppiert nach Lager-ID mit Summe (gesamt) + Chargen-Liste.
     */
    public function getLagerBestandChargen(int $artikelId): array
    {
        return $this->repo->findBestandChargeProLager($artikelId);
    }

    /** Gibt die letzten 10 Lagerbewegungen für einen Artikel zurück (oder, mit $charge, die volle Historie dieser Charge). */
    public function getBewegungslog(int $artikelId, ?string $charge = null): array
    {
        return $this->repo->findBewegungslogFuerArtikel($artikelId, $charge);
    }

    /** Alle bekannten Chargen eines Artikels — für das Chargen-Filter-Dropdown. */
    public function getChargenFuerArtikel(int $artikelId): array
    {
        return $this->repo->findChargenFuerArtikel($artikelId);
    }

    /**
     * Bucht Menge von einem Lager in ein anderes um.
     * Legt zwei Bewegungen an: ausgang (Quelle) + eingang (Ziel).
     * Optional: charge — die Charge wandert mit (gleiche Chargennummer im Ziellager).
     */
    public function umbucheZwischenLager(int $artikelId, int $vonLagerId, int $zuLagerId, float $menge, ?int $benutzerId = null, ?string $charge = null, ?string $referenzText = null): array
    {
        if (!$artikelId || !$vonLagerId || !$zuLagerId || $menge <= 0) {
            return ['erfolg' => false, 'fehler' => 'Ungültige Daten'];
        }
        if ($vonLagerId === $zuLagerId) {
            return ['erfolg' => false, 'fehler' => 'Quell- und Ziellager sind identisch'];
        }

        $bestandVorher = $charge !== null
            ? $this->repo->getBestand($artikelId, $vonLagerId, $charge)
            : $this->repo->getTotalBestand($artikelId, $vonLagerId);

        if ($bestandVorher < $menge) {
            return ['erfolg' => false, 'fehler' => 'Nicht genug Bestand im Quelllager (verfügbar: ' . (int)$bestandVorher . ')'];
        }

        $referenz = $referenzText ?: 'Lagerumbuchung';
        $this->repo->reduziereBestand($artikelId, $vonLagerId, $menge, $charge);
        $this->repo->insertBewegung([
            'artikel_id'      => $artikelId,
            'lager_id'        => $vonLagerId,
            'lieferant_id'    => null,
            'ek_preis'        => null,
            'charge'          => $charge,
            'bewegungstyp'    => 'ausgang',
            'menge'           => $menge,
            'bestand_vorher'  => $bestandVorher,
            'bestand_nachher' => $bestandVorher - $menge,
            'referenz'        => $referenz,
            'notiz'           => 'Umgebucht nach Lager ' . $zuLagerId,
            'benutzer_id'     => $benutzerId,
        ]);

        $bestandZielVorher = $charge !== null
            ? $this->repo->getBestand($artikelId, $zuLagerId, $charge)
            : $this->repo->getTotalBestand($artikelId, $zuLagerId);

        $this->repo->upsertBestand([
            'artikel_id'     => $artikelId,
            'lager_id'       => $zuLagerId,
            'charge'         => $charge,
            'charge_status'  => $charge !== null ? 'erfasst' : null,
            'bestand'        => $bestandZielVorher + $menge,
            'mindestbestand' => 0,
        ]);
        $this->repo->insertBewegung([
            'artikel_id'      => $artikelId,
            'lager_id'        => $zuLagerId,
            'lieferant_id'    => null,
            'ek_preis'        => null,
            'charge'          => $charge,
            'bewegungstyp'    => 'eingang',
            'menge'           => $menge,
            'bestand_vorher'  => $bestandZielVorher,
            'bestand_nachher' => $bestandZielVorher + $menge,
            'referenz'        => $referenz,
            'notiz'           => 'Umgebucht von Lager ' . $vonLagerId,
            'benutzer_id'     => $benutzerId,
        ]);

        Logger::log('lager.umbuchen', 'artikel', $artikelId, [
            'von_lager_id' => $vonLagerId,
            'zu_lager_id'  => $zuLagerId,
            'menge'        => $menge,
            'charge'       => $charge,
        ]);

        return ['erfolg' => true];
    }

    // -------------------------------------------------------------------------
    // Lagerplätze (Regal/Fach-Struktur, Voraussetzung fürs Inventur-Modul)
    // -------------------------------------------------------------------------

    public function getAlleLagerplaetze(int $lagerId = 0, ?int $aktiv = null): array
    {
        return $this->repo->findAlleLagerplaetze($lagerId, $aktiv);
    }

    public function getLagerplatzById(int $id): array|false
    {
        return $this->repo->findLagerplatzById($id);
    }

    /**
     * Kürzel eines Lagerplatzes aus Bereich/Regal/Fach, z.B. "R3-F12" oder "K-R1-F4".
     * Ohne Regal/Fach (Altbestand, Sonderplätze) gilt die frei eingegebene Bezeichnung.
     */
    public static function lagerplatzKuerzel(?string $bereich, ?string $regal, ?string $fach): string
    {
        $teile = [];
        if (trim((string)$bereich) !== '') $teile[] = strtoupper(trim($bereich));
        if (trim((string)$regal)   !== '') $teile[] = 'R' . strtoupper(trim($regal));
        if (trim((string)$fach)    !== '') $teile[] = 'F' . strtoupper(trim($fach));
        return implode('-', $teile);
    }

    /** Laufweg-Reihenfolge: Bereich, dann Regal und Fach numerisch (R2 vor R10). */
    public static function lagerplatzSortierung(?string $bereich, ?string $regal, ?string $fach, string $bezeichnung): string
    {
        $teil = fn(?string $t) => ctype_digit(trim((string)$t))
            ? str_pad(trim((string)$t), 5, '0', STR_PAD_LEFT)
            : str_pad(strtoupper(trim((string)$t)), 5, ' ', STR_PAD_LEFT);
        if (trim((string)$regal) === '' && trim((string)$fach) === '') {
            return 'zz' . mb_strtolower($bezeichnung);
        }
        return strtoupper(trim((string)$bereich)) . '|' . $teil($regal) . '|' . $teil($fach);
    }

    /** Bereitet Formulardaten auf: Kürzel + Sortierung bilden. */
    private function lagerplatzDaten(array $data): array
    {
        $bereich = trim($data['bereich'] ?? '') ?: null;
        $regal   = trim($data['regal'] ?? '') ?: null;
        $fach    = trim($data['fach'] ?? '') ?: null;
        $bez     = ($regal || $fach) ? self::lagerplatzKuerzel($bereich, $regal, $fach) : trim($data['bezeichnung'] ?? '');
        return [
            'lager_id'    => (int)($data['lager_id'] ?? 0),
            'bereich'     => $bereich,
            'regal'       => $regal,
            'fach'        => $fach,
            'bezeichnung' => $bez,
            'sortierung'  => self::lagerplatzSortierung($bereich, $regal, $fach, $bez),
            'aktiv'       => !empty($data['aktiv']) ? 1 : 0,
        ];
    }

    /** Legt einen neuen Lagerplatz an (Regal + Fach, optional Bereich; sonst freie Bezeichnung). */
    public function saveLagerplatz(array $data): array
    {
        $d = $this->lagerplatzDaten($data);
        $fehler = $this->validiereLagerplatz($d);
        if (!empty($fehler)) {
            return ['erfolg' => false, 'fehler' => $fehler];
        }

        $id = $this->repo->insertLagerplatz($d);
        Logger::log('lagerplatz.anlegen', 'lagerplaetze', $id, ['bezeichnung' => $d['bezeichnung']]);

        return ['erfolg' => true, 'id' => $id];
    }

    public function aktualisiereLagerplatz(array $data): array
    {
        if (empty($data['id'])) {
            return ['erfolg' => false, 'fehler' => ['ID fehlt.']];
        }
        $d = $this->lagerplatzDaten($data);
        $d['id'] = (int)$data['id'];
        $fehler = $this->validiereLagerplatz($d);
        if (!empty($fehler)) {
            return ['erfolg' => false, 'fehler' => $fehler];
        }

        $this->repo->updateLagerplatz($d);
        Logger::log('lagerplatz.bearbeiten', 'lagerplaetze', $d['id'], ['bezeichnung' => $d['bezeichnung']]);

        return ['erfolg' => true];
    }

    /**
     * Serienanlage: ein Regal mit Fach von..bis (z.B. R3, F1–F20). Bereits vorhandene
     * Plätze werden übersprungen, nicht doppelt angelegt.
     */
    public function lagerplatzSerieAnlegen(array $data): array
    {
        $von = (int)($data['fach_von'] ?? 0);
        $bis = (int)($data['fach_bis'] ?? 0);
        if (empty($data['lager_id']) || trim($data['regal'] ?? '') === '') {
            return ['erfolg' => false, 'fehler' => ['Lager und Regal sind Pflichtfelder.']];
        }
        if ($von < 1 || $bis < $von || $bis - $von > 199) {
            return ['erfolg' => false, 'fehler' => ['Fach von–bis prüfen (1 bis höchstens 200 Fächer auf einmal).']];
        }
        $angelegt = 0;
        $vorhanden = 0;
        for ($f = $von; $f <= $bis; $f++) {
            $d = $this->lagerplatzDaten([
                'lager_id' => $data['lager_id'], 'bereich' => $data['bereich'] ?? '',
                'regal' => $data['regal'], 'fach' => (string)$f, 'aktiv' => 1,
            ]);
            if ($this->repo->findLagerplatzByBezeichnung($d['lager_id'], $d['bezeichnung'])) {
                $vorhanden++;
                continue;
            }
            $this->repo->insertLagerplatz($d);
            $angelegt++;
        }
        Logger::log('lagerplatz.serie', 'lagerplaetze', null, [
            'regal' => $data['regal'], 'von' => $von, 'bis' => $bis, 'angelegt' => $angelegt,
        ]);
        return ['erfolg' => true, 'angelegt' => $angelegt, 'vorhanden' => $vorhanden];
    }

    /**
     * Stamm- und/oder Nachfüllplatz setzen. $felder enthält nur die zu ändernden Schlüssel
     * ('stammplatz_id', 'nachfuellplatz_id'; null = entfernen). Vater-Artikel geben den Platz
     * an alle ihre Varianten weiter (der Vater selbst liegt nirgends).
     *
     * @return array{erfolg:bool, anzahl?:int, fehler?:array}
     */
    public function setzeArtikelLagerplaetze(array $artikelIds, array $felder): array
    {
        $felder = array_intersect_key($felder, ['stammplatz_id' => 1, 'nachfuellplatz_id' => 1]);
        if (!$felder || !$artikelIds) {
            return ['erfolg' => false, 'fehler' => ['Nichts zu ändern.']];
        }
        foreach ($felder as $k => $v) {
            $felder[$k] = $v ? (int)$v : null;
            if ($felder[$k] && !$this->repo->findLagerplatzById($felder[$k])) {
                return ['erfolg' => false, 'fehler' => ['Lagerplatz nicht gefunden.']];
            }
        }
        $anzahl = $this->repo->setzeArtikelLagerplaetze(array_map('intval', $artikelIds), $felder);
        Logger::log('artikel.lagerplatz', 'artikel', count($artikelIds) === 1 ? (int)$artikelIds[0] : null, [
            'ids' => array_map('intval', $artikelIds), 'felder' => $felder, 'anzahl' => $anzahl,
        ]);
        return ['erfolg' => true, 'anzahl' => $anzahl];
    }

    public function setLagerplatzAktiv(int $id, int $aktiv): array
    {
        $this->repo->setLagerplatzAktiv($id, $aktiv);
        return ['erfolg' => true];
    }

    private function validiereLagerplatz(array $d): array
    {
        $fehler = [];
        if (empty($d['lager_id'])) {
            $fehler[] = 'Lager ist Pflichtfeld.';
        }
        if ($d['bezeichnung'] === '') {
            $fehler[] = 'Regal und Fach (oder eine Bezeichnung) angeben.';
        } else {
            $vorhanden = $this->repo->findLagerplatzByBezeichnung($d['lager_id'], $d['bezeichnung']);
            if ($vorhanden && (int)$vorhanden['id'] !== (int)($d['id'] ?? 0)) {
                $fehler[] = 'Lagerplatz ' . $d['bezeichnung'] . ' gibt es in diesem Lager schon.';
            }
        }
        return $fehler;
    }
}
