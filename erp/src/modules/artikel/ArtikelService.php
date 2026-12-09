<?php
require_once __DIR__ . '/../../core/Logger.php';
require_once __DIR__ . '/ArtikelRepository.php';
require_once __DIR__ . '/KategorieRepository.php';
require_once __DIR__ . '/EinheitenRepository.php';
require_once __DIR__ . '/../merkmale/FarbfamilieService.php';
require_once __DIR__ . '/../merkmale/NadelstaerkeService.php';

/**
 * ArtikelService – Business-Logik für Artikel, Kategorien und Vater-Kind-Vererbung
 *
 * Kombiniert ArtikelRepository + KategorieRepository für zusammengesetzte Operationen.
 *
 * Wichtige Methoden:
 *   save() / update()       → Validierung + Preis/EAN als Nebenfelder trennen + propagiereZuKindern
 *   saveKind()              → Erbt ~20 Felder vom Vater, berechnet Netto aus Brutto
 *   getKategorienBaum()     → Flat-List → Baum (rekursiv per &-Referenz, nicht rekursiver Funktion)
 *   saveKategorien()        → delegiert an KategorieRepository + syncKategorienZuKindern
 *   kopiereVaterRelationenZuKindern() → Kategorien + Merkmale + Lieferanten + Preise für neue Kinder
 *   kopiere()               → Artikel-Kopie mit Whitelist aller kopierbaren Felder
 *   getPreisStatusFuerListe() → Batch-Preisstatus für die Artikel-Liste (Sale/Aktion-Chips)
 */
class ArtikelService
{
    private ArtikelRepository $repo;
    private KategorieRepository $kategorieRepo;
    private EinheitenRepository $einheitenRepo;

    public function __construct()
    {
        $this->repo = new ArtikelRepository();
        $this->kategorieRepo = new KategorieRepository();
        $this->einheitenRepo = new EinheitenRepository();
    }

    public function getAllEinheiten(): array
    {
        return $this->einheitenRepo->findAll();
    }

    /**
     * Legt einen neuen Artikel an.
     * brutto_vk / netto_vk / ean_gtin13 werden vor dem DB-Insert herausgelöst,
     * da sie in separate Tabellen gespeichert werden.
     */
    public function save(array $data): array
    {
        $fehler = $this->validiere($data);
        if (!empty($fehler)) {
            return ['erfolg' => false, 'fehler' => $fehler];
        }
        $data = $this->wendeGrundpreisDefaultAn($data);

        $bruttoVk  = $data['brutto_vk']  ?? null;
        $nettoVk   = $data['netto_vk']   ?? null;
        $eanGtin13 = $data['ean_gtin13'] ?? null;
        $uvp       = $data['uvp']        ?? null;
        unset($data['brutto_vk'], $data['netto_vk'], $data['ean_gtin13'], $data['uvp'], $data['_partnerware']);

        $id = $this->repo->insert($data);
        $this->repo->syncGutscheinFlag($id);

        if ($bruttoVk && $nettoVk) {
            $this->repo->insertPreis($id, (float) $bruttoVk, (float) $nettoVk);
        }
        if ($eanGtin13) {
            $this->repo->insertCode($id, 'GTIN13', $eanGtin13);
        }

        // UVP nur, wenn eine echte UVP eingetragen wurde (Jacky 2026-11-15). Früher wurde ohne Eingabe
        // der VK als UVP gesetzt — das ist keine Preisempfehlung des Herstellers und darf nie als solche erscheinen.
        if ($uvp !== null && (float) $uvp > 0) {
            $this->repo->updateUvp($id, (float) $uvp);
        }

        $this->nadelFilterAusName($id);
        Logger::log('artikel.anlegen', 'artikel', $id, ['name' => $data['name']]);
        return ['erfolg' => true, 'id' => $id];
    }

    /**
     * Einzelnadel (Typ NADEL, ohne Varianten): Filter „Nadelstärke (Nadel)“ aus dem Namen („… 3,5 mm“, Migration 271).
     * Nadeln mit Varianten bekommen ihn in kopiereVaterRelationenZuKindern(). Nichts erkennbar -> Handwert bleibt.
     */
    private function nadelFilterAusName(int $artikelId): void
    {
        $ns = new NadelstaerkeService();
        if ($ns->aktiv() && $ns->istNadel($artikelId)) $ns->setzeNadel($artikelId);
    }

    /**
     * Aktualisiert einen bestehenden Artikel.
     * Nach dem Stammdaten-Update propagiert propagiereZuKindern() die gemeinsamen Felder
     * Das Auslauf-Flag geht nur bei einer Änderung am Vater an die Kinder (set/removeAuslaufKinder).
     */
    public function update(array $data): array
    {
        $fehler = $this->validiere($data);
        if (!empty($fehler)) {
            return ['erfolg' => false, 'fehler' => $fehler];
        }
        $data = $this->wendeGrundpreisDefaultAn($data);

        $bruttoVk  = $data['brutto_vk']  ?? null;
        $nettoVk   = $data['netto_vk']   ?? null;
        $eanGtin13 = $data['ean_gtin13'] ?? null;
        unset($data['brutto_vk'], $data['netto_vk'], $data['ean_gtin13']);

        $vorher = $this->repo->findById((int) $data['id']);
        $auslaufVorher = (int) ($vorher['ist_auslaufartikel'] ?? 0);
        $auslaufNeu    = (int) ($data['ist_auslaufartikel'] ?? 0);

        $this->repo->update($data);
        $this->repo->syncGutscheinFlag((int) $data['id']);
        $this->repo->propagiereZuKindern((int) $data['id']);

        // Lieferzeit (Migr. 282) gilt vom Vater für alle Kinder → bei Änderung die Kinder für den Shop markieren
        $nachher = $this->repo->findById((int) $data['id']);
        if (($nachher['lieferzeit_modus'] ?? null) !== ($vorher['lieferzeit_modus'] ?? null)
            || ($nachher['lieferzeit_text'] ?? null) !== ($vorher['lieferzeit_text'] ?? null)) {
            Database::getInstance()->prepare("UPDATE artikel SET aktualisiert_am = NOW() WHERE vaterartikel_id = ?")->execute([(int) $data['id']]);
        }

        // Auslauf an die Kinder nur, wenn sich die Markierung des Vaters ÄNDERT.
        // Einzeln markierte Kinder bleiben erhalten: entfernt werden nur Markierungen,
        // die vom Vater kamen (auslauf_mit_vater = 1). Bei Kindern trifft das 0 Zeilen.
        if ($auslaufNeu !== $auslaufVorher) {
            if ($auslaufNeu === 1) {
                $this->repo->setAuslaufKinder((int) $data['id']);
            } else {
                $this->repo->removeAuslaufKinder((int) $data['id']);
            }
        }

        $this->repo->deleteCodesByArtikelIdAndType($data['id'], 'GTIN13');
        if ($eanGtin13) {
            $this->repo->insertCode((int) $data['id'], 'GTIN13', $eanGtin13);
        }
        if ($bruttoVk && $nettoVk) {
            $this->repo->updatePreis((int) $data['id'], (float) $bruttoVk, (float) $nettoVk);
        }

        $this->nadelFilterAusName((int) $data['id']);
        Logger::log('artikel.bearbeiten', 'artikel', $data['id'], ['name' => $data['name']]);
        return ['erfolg' => true];
    }

    /**
     * Kurzweg um einen Artikel direkt als Auslaufartikel zu markieren (z.B. beim
     * Zählen während der Inventur, wenn auffällt dass ein Artikel nicht mehr
     * nachbestellt werden soll). setAuslaufKinder() ist ein No-Op falls der
     * Artikel gar kein Vater ist (WHERE vaterartikel_id = :id trifft dann 0 Zeilen).
     */
    public function markiereAuslaufartikel(int $id): array
    {
        $artikel = $this->repo->findById($id);
        if (!$artikel) {
            return ['erfolg' => false, 'fehler' => ['Artikel nicht gefunden']];
        }
        $this->repo->setAuslauf($id);
        $this->repo->setAuslaufKinder($id);
        Logger::log('artikel.auslauf_markiert', 'artikel', $id, ['name' => $artikel['name'], 'quelle' => 'inventur']);
        return ['erfolg' => true, 'name' => $artikel['name']];
    }

    /**
     * Speichert ein neues Kind (Variante) eines Vater-Artikels.
     * Das Kind erbt ~20 Felder direkt vom Vater (nicht aus dem POST-Array).
     * Der Netto-VK wird aus dem Brutto-VK und dem Steuersatz des Vaters berechnet.
     */
    public function saveKind(array $data): array
    {
        $fehler = $this->validiereKind($data);
        if (!empty($fehler)) {
            return ['erfolg' => false, 'fehler' => $fehler];
        }

        // Vater laden – Kind erbt Felder
        $vater = $this->repo->findById((int) $data['vaterartikel_id']);
        if (!$vater) {
            return ['erfolg' => false, 'fehler' => ['Vater-Artikel nicht gefunden']];
        }

        $bruttoVk = $data['brutto_vk'] ?? null;
        $gtin     = $data['gtin']      ?? null;
        unset($data['brutto_vk'], $data['gtin']);

        $kindData = [
            'vaterartikel_id'      => (int) $data['vaterartikel_id'],
            'hat_eigenen_lagerstand' => 1,
            'artikelnummer'        => $data['artikelnummer'],
            'artikeltyp'           => $vater['artikeltyp'],
            'hersteller_id'        => $vater['hersteller_id'],
            'steuerklasse_id'      => $vater['steuerklasse_id'],
            'artikel_gruppe_id'    => $vater['artikel_gruppe_id'],
            'einheit_id'           => $vater['einheit_id'],
            'name'                 => $data['name'] ?? $vater['name'],
            'inhalt_menge'         => $vater['inhalt_menge'],
            'inhalt_einheit'       => $vater['inhalt_einheit'],
            'gewicht_artikel'      => $vater['gewicht_artikel'],
            'gewicht_versand'      => $vater['gewicht_versand'],
            'herkunftsland'        => $vater['herkunftsland'],
            'taric_code'           => $vater['taric_code'],
            'grundpreis_bezugsmenge' => $vater['grundpreis_bezugsmenge'],
            'grundpreis_anzeigen'    => $vater['grundpreis_anzeigen'],
            'mindestabnahme_modus'   => $vater['mindestabnahme_modus'],
            'mindestabnahme'         => $vater['mindestabnahme'],
            'abnahmeintervall'       => $vater['abnahmeintervall'],
            'charge_pflicht'       => $vater['charge_pflicht'],
            'ist_auslaufartikel'   => $data['ist_auslaufartikel'] ?? 0,
            'aktiv'                => $data['aktiv'] ?? 1,
            'kurzbeschreibung'     => null,
            'beschreibung'         => null,
            'technische_details'   => null,
            'beschreibung_intern'  => null,
            'meta_titel'           => null,
            'meta_description'     => null,
            'url_slug'             => null,
        ];

        $id = $this->repo->insert($kindData);

        // Vater bekommt sein ist_vater-Flag erst hier, sobald wirklich ein Kind existiert
        // (schützt LagerService::wareneingang() davor, dass der Vater selbst Bestand bekommt).
        $this->repo->setIstVater((int) $data['vaterartikel_id']);

        if ($bruttoVk) {
            $nettoVk = round((float) $bruttoVk / (1 + $vater['steuersatz'] / 100), 4);
            $this->repo->insertPreis($id, (float) $bruttoVk, $nettoVk);
        }
        if ($gtin) {
            $this->repo->insertCode($id, 'GTIN13', $gtin);
        }

        Logger::log('artikel.kind_anlegen', 'artikel', $id, ['artikelnummer' => $data['artikelnummer']]);
        return ['erfolg' => true, 'id' => $id];
    }

    /** Aktualisiert ein Kind-Artikel (Variante): nur kind-spezifische Felder + EAN + optionaler Preis. */
    public function kindUpdate(array $data): array
    {
        $fehler = $this->validiereKind($data);
        if (!empty($fehler)) {
            return ['erfolg' => false, 'fehler' => $fehler];
        }

        $bruttoVk = $data['brutto_vk'] ?? null;
        $gtin     = $data['gtin']      ?? null;

        $this->repo->updateKind([
            'id'               => (int) $data['id'],
            'artikelnummer'    => $data['artikelnummer'],
            'aktiv'            => $data['aktiv'] ?? 1,
            'ist_auslaufartikel' => $data['ist_auslaufartikel'] ?? 0,
            'ueberverkauf_erlaubt' => $data['ueberverkauf_erlaubt'] ?? 0,
        ]);

        $this->repo->deleteCodesByArtikelIdAndType((int) $data['id'], 'GTIN13');
        if ($gtin) {
            $this->repo->insertCode((int) $data['id'], 'GTIN13', $gtin);
        }

        if ($bruttoVk) {
            $kind = $this->repo->findById((int) $data['id']);
            $vater = $this->repo->findById((int) $data['vaterartikel_id']);
            if ($kind && $vater) {
                $nettoVk = round((float) $bruttoVk / (1 + $vater['steuersatz'] / 100), 4);
                $this->repo->updatePreis((int) $data['id'], (float) $bruttoVk, $nettoVk);
            }
        }

        Logger::log('artikel.kind_bearbeiten', 'artikel', $data['id'], ['artikelnummer' => $data['artikelnummer']]);
        return ['erfolg' => true];
    }

    public function findById(int $id): array|false
    {
        return $this->repo->findById($id);
    }

    public function delete(int $id): array
    {
        if ($this->repo->findById($id) === false) {
            return ['erfolg' => false, 'fehler' => 'Artikel nicht gefunden'];
        }
        $this->repo->deactivate($id);
        $this->repo->deactivateKinder($id);
        Logger::log('artikel.loeschen', 'artikel', $id);
        return ['erfolg' => true];
    }

    /** Gründe, warum der Artikel nicht endgültig gelöscht werden darf (leer = darf). */
    public function loeschSperren(int $id): array
    {
        return $this->repo->findLoeschSperren($id);
    }

    /**
     * Fehleingabe endgültig entfernen -- nur wenn mit dem Artikel noch nie etwas passiert ist
     * (keine Bewegung, kein Beleg, kein Auftrag …). Sonst nur Deaktivieren.
     * Ist er schon im Woo-Shop, wird er dort zuerst gelöscht; klappt das nicht, bleibt alles wie es war.
     */
    public function loescheEndgueltig(int $id): array
    {
        $artikel = $this->repo->findById($id);
        if ($artikel === false) {
            return ['erfolg' => false, 'fehler' => 'Artikel nicht gefunden'];
        }
        $sperren = $this->repo->findLoeschSperren($id);
        if ($sperren) {
            return ['erfolg' => false, 'fehler' => 'Der Artikel wurde schon benutzt und kann nur deaktiviert werden: ' . implode(', ', $sperren) . '.'];
        }

        // Zuerst aus den Shops entfernen (sonst bliebe dort ein Produkt ohne ERP-Gegenstück)
        foreach ($this->repo->findShopReferenzenZumLoeschen($id) as $ref) {
            try {
                require_once __DIR__ . '/../shop/WooCommerceClient.php';
                $client = new WooCommerceClient($ref['wc_url'], (string) $ref['wc_key'], (string) $ref['wc_secret'], $ref['wp_username'], $ref['wp_app_password']);
                if ($artikel['vaterartikel_id']) {
                    if ($ref['vater_external_id']) {
                        $client->loescheVariation((string) $ref['vater_external_id'], (string) $ref['external_id']);
                    }
                } else {
                    $client->loescheProdukt((string) $ref['external_id']);
                }
            } catch (WooCommerceNotFoundException $e) {
                // im Shop schon weg -- passt
            } catch (Throwable $e) {
                return ['erfolg' => false, 'fehler' => "Löschen im Shop {$ref['shop_name']} hat nicht geklappt, der Artikel bleibt deshalb im ERP: " . $e->getMessage()];
            }
        }

        $this->repo->loescheEndgueltig($id);

        // Bilder-Ordner aufräumen (DB-Zeilen sind per CASCADE weg)
        $ordner = __DIR__ . '/../../../public/uploads/artikel/' . $id;
        if (is_dir($ordner)) {
            foreach (glob($ordner . '/*') ?: [] as $datei) {
                if (is_file($datei)) @unlink($datei);
            }
            @rmdir($ordner);
        }

        // Vater im Shop neu senden (Attributwerte der gelöschten Variante)
        if ($artikel['vaterartikel_id']) {
            require_once __DIR__ . '/../preise/PreisService.php';
            PreisService::fuerShopMarkieren((int) $artikel['vaterartikel_id']);
        }

        Logger::log('artikel.endgueltig_geloescht', 'artikel', $id, [
            'artikelnummer'   => $artikel['artikelnummer'],
            'name'            => $artikel['name'],
            'vaterartikel_id' => $artikel['vaterartikel_id'],
        ]);
        return ['erfolg' => true, 'vaterartikel_id' => $artikel['vaterartikel_id'] ? (int) $artikel['vaterartikel_id'] : null];
    }

    public function aktivieren(int $id): array
    {
        if ($this->repo->findById($id) === false) {
            return ['erfolg' => false, 'fehler' => 'Artikel nicht gefunden'];
        }
        $this->repo->activate($id);
        $this->repo->reactivateKinder($id);
        Logger::log('artikel.aktivieren', 'artikel', $id);
        return ['erfolg' => true];
    }

    public function auslaufSetzen(int $id): array
    {
        if ($this->repo->findById($id) === false) {
            return ['erfolg' => false, 'fehler' => 'Artikel nicht gefunden'];
        }
        $this->repo->setAuslauf($id);
        $this->repo->setAuslaufKinder($id);
        Logger::log('artikel.auslauf.setzen', 'artikel', $id);
        return ['erfolg' => true];
    }

    /** Massenaktion „ÜV erlauben / nicht erlauben“ – gilt für den Artikel und seine Kinder. Liefert Anzahl geänderter Artikel. */
    public function ueberverkaufSetzen(array $ids, bool $erlaubt): int
    {
        $anzahl = 0;
        foreach ($ids as $id) {
            $anzahl += $this->repo->setUeberverkauf((int)$id, $erlaubt);
        }
        return $anzahl;
    }

    public function auslaufEntfernen(int $id): array
    {
        if ($this->repo->findById($id) === false) {
            return ['erfolg' => false, 'fehler' => 'Artikel nicht gefunden'];
        }
        $this->repo->removeAuslauf($id);
        $this->repo->removeAuslaufKinder($id);
        Logger::log('artikel.auslauf.entfernen', 'artikel', $id);
        return ['erfolg' => true];
    }

    public function getKinderFuerArtikel(int $id, bool $mitInaktiven = false): array
    {
        return $this->repo->findKinderByArtikelId($id, $mitInaktiven);
    }

    public function getAlleKategorien(): array
    {
        return $this->kategorieRepo->findAll();
    }

    /**
     * Gibt den Kategorienbaum als verschachtelte Struktur zurück.
     * Verwendet PHP-Referenzen (&$knoten) um den Baum in einem einzigen Pass aufzubauen
     * — kein rekursiver Funktionsaufruf nötig.
     */
    public function getKategorienBaum(): array
    {
        $flat = $this->kategorieRepo->findAllMitEltern();

        // Index aufbauen
        $byId = [];
        foreach ($flat as $k) {
            $byId[$k['id']] = $k + ['kinder' => []];
        }

        // Baum zusammenbauen
        $wurzeln = [];
        foreach ($byId as $id => &$knoten) {
            if ($knoten['parent_id'] === null) {
                $wurzeln[] = &$knoten;
            } else {
                $byId[$knoten['parent_id']]['kinder'][] = &$knoten;
            }
        }
        unset($knoten);

        // Kanal-Chips: berechnet, nicht manuell gepflegt (Entscheidung 2026-06-21, siehe
        // db_design_entscheidungen.md). Eine Kategorie gilt als "in Shop X" wenn sie selbst
        // einen Artikel mit aktivem Shop X hat ODER mindestens eine Kindkategorie es tut —
        // leere Elternkategorien erben die Chips rekursiv von ihren Kindern. Ein manueller
        // Shop-Ausschluss (kategorie_shops.ausgeschlossen, siehe project_shop_sync) unterdrückt
        // den Chip zusätzlich -- sowohl an der gesperrten Kategorie selbst als auch an ALLEN
        // Unterkategorien darunter (eine Sperre an der Wurzel muss auch die Blatt-Chips treffen,
        // Artikel hängen ja nur an Blatt-Kategorien).
        $ausschluesse = $this->kategorieRepo->findAusschluesseAlsShopCodes();
        foreach ($wurzeln as &$wurzel) {
            $this->berechneShopChips($wurzel, $ausschluesse, []);
        }
        unset($wurzel);

        return $wurzeln;
    }

    /**
     * @param array $ausschluesseProKategorie kategorie_id => ['S1',...], siehe findAusschluesseAlsShopCodes()
     * @param array $geerbteAusschluesse Shop-Codes, die schon auf dem Pfad von der Wurzel bis
     *              hierher gesperrt wurden -- wird beim Abstieg immer weiter ergänzt, nie entfernt.
     */
    private function berechneShopChips(array &$knoten, array $ausschluesseProKategorie, array $geerbteAusschluesse): array
    {
        $eigeneAusschluesse = $ausschluesseProKategorie[(int)$knoten['id']] ?? [];
        $ausschluesseAufDemPfad = array_values(array_unique(array_merge($geerbteAusschluesse, $eigeneAusschluesse)));

        $codes = !empty($knoten['eigene_shop_codes']) ? explode(',', $knoten['eigene_shop_codes']) : [];
        foreach ($knoten['kinder'] as &$kind) {
            $codes = array_merge($codes, $this->berechneShopChips($kind, $ausschluesseProKategorie, $ausschluesseAufDemPfad));
        }
        unset($kind);
        $codes = array_values(array_diff(array_unique($codes), $ausschluesseAufDemPfad));
        sort($codes);
        $knoten['shop_codes'] = $codes;
        return $codes;
    }

    /**
     * Speichert Kategorie-Zuweisungen für einen Artikel.
     * Gibt Aktions-Hinweise zurück (wenn neu zugewiesene Kategorie eine aktive Aktion hat)
     * damit die View ein Modal für Aktionspreise anzeigen kann.
     * Synchronisiert außerdem die Kategorien zu allen Kind-Artikeln.
     */
    public function saveKategorien(int $artikelId, array $kategorieIds): array
    {
        $aktionsHinweise = $this->kategorieRepo->updateArtikelKategoriezuweisungen($artikelId, $kategorieIds);
        $this->kategorieRepo->syncKategorienZuKindern($artikelId, $kategorieIds);
        Logger::log('artikel.kategorien_aktualisieren', 'artikel', $artikelId, ['kategorie_ids' => $kategorieIds]);
        return $aktionsHinweise;
    }

    public function getKategorienFuerArtikel(int $artikelId): array
    {
        return $this->kategorieRepo->findByArtikelId($artikelId);
    }

    /**
     * Kopiert alle Vater-Relationen zu neu erstellten Kind-Artikeln.
     * Wird nach erstelleKombinationen() aufgerufen: Kategorien, Merkmale, Lieferanten und
     * Preise werden für jedes neue Kind kopiert damit es sofort vollständig befüllt ist.
     */
    public function kopiereVaterRelationenZuKindern(int $vaterId, array $kindIds, array $preisAnpassungen = []): void
    {
        $farbfamilie = new FarbfamilieService();
        foreach ($kindIds as $kindId) {
            $this->repo->copyKategorien($vaterId, $kindId);
            $this->repo->copyMerkmale($vaterId, $kindId);
            // Farbfamilie gehört zur einzelnen Farbe: nicht vom Vater übernehmen, sondern aus dem Farbnamen ableiten
            if ($farbfamilie->aktiv()) {
                $this->repo->entferneMerkmal($kindId, (int) $farbfamilie->merkmalId());
                $farbfamilie->setze($kindId);
            }
            $this->repo->copyLieferanten($vaterId, $kindId);
            $this->repo->copyPreise($vaterId, $kindId);
            if (isset($preisAnpassungen[$kindId])) {
                $pa = $preisAnpassungen[$kindId];
                $this->repo->passeKindPreiseAn($kindId, $vaterId, $pa['modus'], $pa['preis_wert']);
            }
        }
        // Nadeln: Filter „Nadelstärke (Nadel)“ am Vater aus den Stärken aller Varianten (Migration 271)
        $nadelstaerke = new NadelstaerkeService();
        if ($kindIds && $nadelstaerke->aktiv() && $nadelstaerke->istNadel($vaterId)) $nadelstaerke->setzeNadel($vaterId);
    }

    public function bulkAddKategorie(array $artikelIds, int $kategorieId): void
    {
        $this->kategorieRepo->bulkAddKategorie($artikelIds, $kategorieId);
        Logger::log('artikel.bulk_kategorie_hinzufuegen', 'kategorien', $kategorieId, ['artikel_anzahl' => count($artikelIds)]);
    }

    public function bulkRemoveKategorie(array $artikelIds, int $kategorieId): void
    {
        $this->kategorieRepo->bulkRemoveKategorie($artikelIds, $kategorieId);
        Logger::log('artikel.bulk_kategorie_entfernen', 'kategorien', $kategorieId, ['artikel_anzahl' => count($artikelIds)]);
    }

    public function speichereCode(int $artikelId, string $typ, string $code): void
    {
        $this->repo->insertCode($artikelId, $typ, $code);
    }

    /**
     * Alle Treffer eines Listen-Filters als IDs – Hauptartikel + ihre Kinder (wie „alle auswählen“ auf einer Seite,
     * nur über alle Seiten). Zustandsartikel (B-Ware) bewusst nicht.
     */
    public function findeAlleTrefferIds(array $filter): array
    {
        $haupt = array_map('intval', array_column($this->repo->findAll($filter, 1000000, 0), 'id'));
        return array_values(array_unique(array_merge($haupt, $this->repo->findKindIds($haupt, !empty($filter['mitInaktiven'])))));
    }

    public function getKinderFuerListe(array $vaterIds, string $sortSpalte = 'a.artikelnummer', string $sortDir = 'ASC'): array
    {
        return $this->repo->findKinderFuerListe($vaterIds, $sortSpalte, $sortDir);
    }

    public function getAllArtikelTypen(): array
    {
        return $this->repo->findAllArtikelTypen();
    }

    public function getTeilbareArtikelTypen(): array
    {
        return $this->repo->findTeilbareArtikelTypen();
    }

    public function setArtikeltypMindestabnahme(int $typId, ?float $mindestabnahme, ?float $abnahmeintervall): void
    {
        $this->repo->updateArtikeltypMindestabnahme($typId, $mindestabnahme, $abnahmeintervall);
        Logger::log('artikel.artikeltyp_mindestabnahme_update', 'artikel_typen', $typId, [
            'mindestabnahme' => $mindestabnahme,
            'abnahmeintervall' => $abnahmeintervall,
        ]);
    }

    public function getCodesByArtikelId(int $artikelId): array
    {
        return $this->repo->findCodesByArtikelId($artikelId);
    }

    public function createKategorie(string $name, ?int $parentId = null, bool $istAktionsKategorie = false, ?string $beschreibung = null, ?int $nachId = null): array
    {
        $trimmed = trim($name);
        if (empty($trimmed)) {
            return ['erfolg' => false, 'fehler' => 'Name darf nicht leer sein'];
        }
        $id = $this->kategorieRepo->insert($trimmed, $parentId, $istAktionsKategorie, $beschreibung);
        if ($id) {
            $this->kategorieRepo->positioniereNach($id, $nachId, $parentId);
            Logger::log('kategorie.anlegen', 'kategorien', $id, ['name' => $trimmed, 'parent_id' => $parentId]);
            return ['erfolg' => true, 'id' => $id, 'name' => $trimmed];
        }
        return ['erfolg' => false, 'fehler' => 'Fehler beim Speichern'];
    }

    public function updateKategorie(int $id, string $name, ?int $parentId, bool $istAktionsKategorie = false, ?string $beschreibung = null, ?int $nachId = null): array
    {
        $trimmed = trim($name);
        if (empty($trimmed)) {
            return ['erfolg' => false, 'fehler' => 'Name darf nicht leer sein'];
        }
        // Endlosschleife verhindern: sich selbst als Elternteil setzen ist verboten
        if ($parentId === $id) {
            return ['erfolg' => false, 'fehler' => 'Eine Kategorie kann nicht ihr eigener Elternteil sein'];
        }
        // Auch Nachkommen als Elternteil verbieten (würde Baum in Loop verwandeln)
        $kinderIds = $this->kategorieRepo->findAlleKinderIds($id);
        if ($parentId !== null && in_array($parentId, $kinderIds, true)) {
            return ['erfolg' => false, 'fehler' => 'Ziel ist ein Nachkomme dieser Kategorie'];
        }
        $this->kategorieRepo->update($id, $trimmed, $parentId, $istAktionsKategorie, $beschreibung);
        $this->kategorieRepo->positioniereNach($id, $nachId, $parentId);
        Logger::log('kategorie.bearbeiten', 'kategorien', $id, ['name' => $trimmed, 'parent_id' => $parentId]);
        return ['erfolg' => true];
    }

    public function getAlleNachkommenIds(int $id): array
    {
        return $this->kategorieRepo->findAlleKinderIds($id);
    }

    public function loescheKategorie(int $id, ?int $verschiebeZuParentId = null): array
    {
        $kat = $this->kategorieRepo->findById($id);
        if (!$kat) {
            return ['erfolg' => false, 'fehler' => 'Kategorie nicht gefunden'];
        }
        $kinderIds = $this->kategorieRepo->findAlleKinderIds($id);
        $this->kategorieRepo->deleteKategorie($id, $verschiebeZuParentId);
        Logger::log('kategorie.loeschen', 'kategorien', $id, ['geloeschte_ids' => array_merge([$id], $kinderIds), 'verschoben_zu' => $verschiebeZuParentId]);
        return [
            'erfolg'         => true,
            'geloeschte_ids' => array_merge([$id], $kinderIds),
        ];
    }

    public function getLoeschVorschau(int $id): array
    {
        $kat       = $this->kategorieRepo->findById($id);
        $kinderIds = $this->kategorieRepo->findAlleKinderIds($id);
        $alleIds   = array_merge([$id], $kinderIds);
        $ohneAndere = $this->kategorieRepo->findArtikelNurInDiesenKategorien($alleIds);

        $parent = null;
        if ($kat && $kat['parent_id']) {
            $parentKat = $this->kategorieRepo->findById((int) $kat['parent_id']);
            if ($parentKat) {
                $parent = ['id' => (int) $parentKat['id'], 'name' => $parentKat['name']];
            }
        }

        return [
            'kinder_anzahl'    => count($kinderIds),
            'artikel_ohne_kat' => $ohneAndere,
            'parent'           => $parent,
        ];
    }

    public function findKategorieById(int $id): array|false
    {
        return $this->kategorieRepo->findById($id);
    }

    public function getAllHersteller(): array
    {
        return $this->repo->findAllHersteller();
    }

    public function getAllSteuerklassen(): array
    {
        return $this->repo->findAllSteuerklassen();
    }

    public function getDetailArtikel(int $id): array|false
    {
        return $this->repo->findByIdMitPreisen($id);
    }

    public function getLieferantenFuerArtikel(int $artikelId): array
    {
        return $this->repo->getLieferantenFuerArtikel($artikelId);
    }

    /**
     * Validiert Artikel-Stammdaten (für save() und update()).
     * Prüft: Pflichtfelder (Artikelnummer, Name, Typ) + Eindeutigkeit der Artikelnummer
     * + Zustandsartikel brauchen eine Vater-ID.
     */
    /**
     * Eingabehilfe + "Secure Line" für Grundpreis bei Garn (Jackys Regel:
     * "Garn sollte IMMER einen Grundpreis haben"). Läuft in save() UND update() --
     * deckt damit sowohl das manuelle Formular als auch den JTL-Import ab (beide
     * rufen dieselben zwei Methoden auf), ohne zwei getrennte Implementierungen
     * zu brauchen. Kind-Artikel brauchen keinen eigenen Aufruf -- sie erben
     * grundpreis_anzeigen/grundpreis_bezugsmenge ohnehin vom Vater
     * (VariantenService::erstelleKombinationen()/ArtikelService::saveKind()).
     *
     * Bezugsmenge wird nur defaultet, wenn noch keine sinnvolle (>0) gesetzt ist
     * -- ein bewusst abweichender Wert bleibt unangetastet. grundpreis_anzeigen
     * wird dagegen bei jedem Speichern erzwungen (nicht nur beim ersten Anlegen),
     * das ist explizit Jackys Wunsch: Garn mit befüllter Menge+Einheit soll NIE
     * ohne Grundpreisausweisung bleiben, auch nicht nach einer späteren
     * Bearbeitung.
     */
    private function wendeGrundpreisDefaultAn(array $data): array
    {
        if (($data['artikeltyp'] ?? '') !== 'GARN') {
            return $data;
        }

        $menge   = (float) ($data['inhalt_menge'] ?? 0);
        $einheit = trim((string) ($data['inhalt_einheit'] ?? ''));
        if ($menge <= 0 || $einheit === '') {
            return $data;
        }

        if ((float) ($data['grundpreis_bezugsmenge'] ?? 0) <= 0) {
            $data['grundpreis_bezugsmenge'] = 100;
        }
        $data['grundpreis_anzeigen'] = 1;

        return $data;
    }

    private function validiere(array $data): array
    {
        $fehler = [];

        if (empty($data['artikelnummer'])) {
            $fehler[] = 'Artikelnummer ist Pflichtfeld';
        } else {
            $vorhanden = $this->repo->findByArtikelnummer($data['artikelnummer'], $data['id'] ?? null);
            if ($vorhanden !== false) {
                $fehler[] = 'Artikelnummer "' . $data['artikelnummer'] . '" existiert bereits!';
            }
            // "XP<Zahl>" am Anfang ist für Partnerware reserviert (PartnerLagerService) --
            // eigene Artikel dürfen damit nie beginnen, sonst könnten Nummern kollidieren.
            if (preg_match('/^XP\d/i', $data['artikelnummer']) && empty($data['_partnerware'])
                && !$this->istPartnerArtikel((int)($data['id'] ?? 0))) {
                $fehler[] = 'Artikelnummern mit "XP" + Zahl am Anfang sind für Partnerware reserviert.';
            }
        }
        if (empty($data['name'])) {
            $fehler[] = 'Name ist Pflichtfeld';
        }
        if (empty($data['artikeltyp'])) {
            $fehler[] = 'Artikeltyp ist Pflichtfeld';
        }
        if (empty($data['artikel_gruppe_id'])) {
            $fehler[] = 'Artikelgruppe ist Pflichtfeld';
        } elseif (empty($data['_partnerware']) && !$this->istPartnerArtikel((int)($data['id'] ?? 0))) {
            // Gruppe "Partnerware" nur über Partner → Artikel: nur dort bekommt der Artikel
            // seinen Partner, die XP-Nummer und das Partner-Lager (sonst bleibt er Eigenware).
            $grp = Database::getInstance()->prepare("SELECT konto_nr FROM artikel_gruppen WHERE id = ?");
            $grp->execute([(int)$data['artikel_gruppe_id']]);
            if ($grp->fetchColumn() === 'PARTNER') {
                $fehler[] = 'Partnerware bitte über Partner → Partner öffnen → „Artikel“ (oder direkt beim „Ware übernehmen“) anlegen — nur dort bekommt sie Partner, XP-Nummer und Partner-Lager.';
            }
        }

        $zustand = $data['zustand'] ?? 'neu';
        if ($zustand !== 'neu' && empty($data['zustand_vater_id'])) {
            $fehler[] = 'Bei Zustandsartikeln muss ein Vater-Artikel angegeben werden';
        }

        return $fehler;
    }

    private function istPartnerArtikel(int $id): bool
    {
        if (!$id) return false;
        $stmt = Database::getInstance()->prepare("SELECT partner_id IS NOT NULL FROM artikel WHERE id = ?");
        $stmt->execute([$id]);
        return (bool)$stmt->fetchColumn();
    }

    /** Validierung für Kind-Artikel: Artikelnummer (eindeutig) + vaterartikel_id Pflicht. */
    private function validiereKind(array $data): array
    {
        $fehler = [];

        if (empty($data['artikelnummer'])) {
            $fehler[] = 'Artikelnummer ist Pflichtfeld';
        } else {
            $vorhanden = $this->repo->findByArtikelnummer($data['artikelnummer'], $data['id'] ?? null);
            if ($vorhanden !== false) {
                $fehler[] = 'Artikelnummer "' . $data['artikelnummer'] . '" existiert bereits!';
            }
        }
        if (empty($data['name']) && empty($data['artikelnummer'])) {
            $fehler[] = 'Name ist Pflichtfeld';
        }
        if (empty($data['vaterartikel_id'])) {
            $fehler[] = 'Vater-Artikel-Zuordnung fehlt';
        }

        return $fehler;
    }

    public function getZustandsArtikelFuerDetail(int $vaterId): array
    {
        return $this->repo->findZustandsArtikelByVaterId($vaterId);
    }

    /**
     * Gibt Zustandsartikel gruppiert nach Vater-ID zurück.
     * Format: [vater_id => [zustandsartikel, ...]] — direkt verwendbar in der Artikel-Liste.
     */
    public function getZustandsArtikelFuerListe(array $vaterIds): array
    {
        $ergebnis = $this->repo->findZustandsArtikelFuerListe($vaterIds);
        $nachVater = [];
        foreach ($ergebnis as $z) {
            $nachVater[$z['zustand_vater_id']][] = $z;
        }
        return $nachVater;
    }

    public function searchVaterArtikel(string $q): array
    {
        return $this->repo->searchVaterArtikel($q);
    }

    public function findByIdSimple(int $id): array|false
    {
        return $this->repo->findByIdSimple($id);
    }

    /**
     * Kopiert einen Artikel mit neuer Artikelnummer und optionalen Relationen.
     * Verwendet eine explizite Whitelist der kopierbaren Felder (array_intersect_key)
     * damit keine internen Felder wie id, aktiv oder url_slug übernommen werden.
     * Der kopierte Artikel startet immer inaktiv (aktiv = 0).
     */
    public function kopiere(int $quell_id, array $kopierData): array
    {
        $quellArtikel = $this->repo->findById($quell_id);

        if (empty($quellArtikel)) {
            return ['erfolg' => false, 'fehler' => ['Artikel nicht gefunden']];
        }

        $vorhanden = $this->repo->findByArtikelnummer($kopierData['artikelnummer']);
        if ($vorhanden !== false) {
            return ['erfolg' => false, 'fehler' => ['Artikelnummer ' . $kopierData['artikelnummer'] . ' existiert bereits!']];
        }

        $neuerArtikel = $quellArtikel;  // alle Felder vom Original
        $neuerArtikel['artikelnummer'] = $kopierData['artikelnummer'];  // neue Nummer
        $neuerArtikel['name'] = $kopierData['name'];  // neuer Name
        $neuerArtikel['aktiv']         = 1;  // wie bei "Artikel neu" -- Kopie ist sofort aktiv
        $neuerArtikel['url_slug']      = null;
        unset($neuerArtikel['id']);

        if ($kopierData['ueberverkauf'] === '0') {
            $neuerArtikel['ueberverkauf_erlaubt'] = 0;
        }

        $neuerArtikelGefiltert = array_intersect_key($neuerArtikel, array_flip([
            'vaterartikel_id',
            'hat_eigenen_lagerstand',
            'artikelnummer',
            'hersteller_id',
            'steuerklasse_id',
            'artikel_gruppe_id',
            'artikeltyp_id',
            'name',
            'kurzbeschreibung',
            'beschreibung',
            'technische_details',
            'beschreibung_intern',
            'meta_titel',
            'meta_description',
            'url_slug',
            'einheit_id',
            'inhalt_menge',
            'inhalt_einheit',
            'gewicht_artikel',
            'gewicht_versand',
            'laenge',
            'breite',
            'hoehe',
            'herkunftsland',
            'taric_code',
            'grundpreis_bezugsmenge',
            'grundpreis_anzeigen',
            'mindestabnahme_modus',
            'mindestabnahme',
            'abnahmeintervall',
            'charge_pflicht',
            'ist_auslaufartikel',
            'ueberverkauf_erlaubt',
            'aktiv'
        ]));

        $neueId = $this->repo->insert($neuerArtikelGefiltert);
        $this->repo->syncGutscheinFlag($neueId);
        $this->repo->uebernimmEigentuemer($quell_id, $neueId);   // Kopie eines Partner-Artikels gehört demselben Partner

        if ($kopierData['preise']) {
            $this->repo->copyPreise($quell_id, $neueId);
        }

        if ($kopierData['kategorien']) {
            $this->repo->copyKategorien($quell_id, $neueId);
        }

        if ($kopierData['merkmale']) {
            $this->repo->copyMerkmale($quell_id, $neueId);
        }

        if ($kopierData['lieferanten']) {
            $this->repo->copyLieferanten($quell_id, $neueId);
        }


        if (!$neueId) {
            return ['erfolg' => false, 'fehler' => ['Fehler beim speichern ']];
        }

        return ['erfolg' => true, 'id' => $neueId];
    }

    /**
     * Lädt den Preisstatus (Sale/Aktion) für alle Artikel der Liste in einem Batch.
     * Wird in liste.php nach dem Haupt-Query aufgerufen um Preis-Chips anzuzeigen.
     * Holt Standard-KG-ID einmalig per Query hier statt im Repository-Layer.
     */
    public function getPreisStatusFuerListe(array $artikelIds): array
    {
        if (empty($artikelIds)) return [];
        $db    = Database::getInstance();
        $kgRow = $db->query("SELECT id FROM kundengruppen WHERE ist_standard = 1 LIMIT 1")->fetch();
        if (!$kgRow) return [];
        return $this->repo->getPreisStatusBatch($artikelIds, (int)$kgRow['id']);
    }
}
