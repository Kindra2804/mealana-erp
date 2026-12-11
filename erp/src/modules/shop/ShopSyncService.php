<?php

require_once __DIR__ . '/LieferzeitService.php';
require_once __DIR__ . '/ShopSyncRepository.php';
require_once __DIR__ . '/WooCommerceClient.php';
require_once __DIR__ . '/../../core/Logger.php';
require_once __DIR__ . '/../artikel/BilderRepository.php';
require_once __DIR__ . '/../hersteller/HerstellerService.php';
require_once __DIR__ . '/../varianten/VariantenService.php';
require_once __DIR__ . '/../achsen/AchsenRepository.php';
require_once __DIR__ . '/../preise/PreisService.php';
require_once __DIR__ . '/../workshops/WorkshopService.php';
require_once __DIR__ . '/../konfigurator/KonfiguratorService.php';

/**
 * ShopSyncService – synct Standard-Artikel UND Vater/Kind-Artikel nach WooCommerce.
 *
 * Aufgerufen vom Sync-Cron, ein Durchlauf pro Shop. Jeder Artikel wird einzeln
 * verarbeitet -- ein Fehler bei einem Artikel darf die anderen nicht blockieren
 * (daher try/catch pro Artikel, nicht um die ganze Schleife).
 *
 * Vater-Artikel mit Achsen werden als WooCommerce "Variable Product" gesynct,
 * ihre Kind-Artikel als "Variation" darunter (eigener Endpoint, eigenes
 * Payload-Format). Ein Kind kann erst synct werden, wenn sein Vater bereits
 * eine WooCommerce-Produkt-ID hat -- `findFaelligeArtikel()` liefert Väter
 * darum immer vor ihren Kindern, ein Kind ohne fertigen Vater wird in diesem
 * Durchlauf übersprungen und bleibt `pending` für den nächsten.
 *
 * **Batch statt Einzel-Requests (seit 2026-08-07):** Die eigentlichen
 * Produkt-/Variations-Objekte werden in Häppchen von BATCH_GROESSE über
 * `/products/batch` bzw. `/products/{id}/variations/batch` geschickt statt
 * einzeln (~2 Sek. Netzwerk-Overhead pro Artikel bei Einzel-Requests). Erst
 * ALLE fälligen Väter dieser Runde, danach die Kinder gruppiert nach Vater --
 * Nebeneffekte pro Artikel (Achsen/Bilder/Hersteller-Sync) bleiben einzelne
 * Requests, nur der finale Create/Update-Call ist gebündelt. Siehe syncShop().
 */
class ShopSyncService
{
    private ShopSyncRepository $repo;
    private BilderRepository $bilderRepo;
    private HerstellerService $herstellerService;
    private VariantenService $variantenService;
    private AchsenRepository $achsenRepo;
    private PreisService $preisService;
    private KonfiguratorService $konfiguratorService;
    private int $jarvisId;
    /** Im aktuellen syncShop()-Lauf Kategorien angelegt/geändert → danach in WooCommerce neu zählen. */
    private bool $kategorienGeaendert = false;
    private int $standardKgId;

    /** @var array<int,array<string,int>> shopId => [einheit_slug => wc_unit_id], siehe findeEinheitId() */
    private array $einheitenCache = [];

    /** @var array<int,array<string,string>> shopId => [Satz z.B. "10.00" => Woo-tax_class-Slug], siehe steuerFelder() */
    private array $steuerklassenCache = [];

    /** @var array<int,array> vaterId => Dimensionen (siehe holeDimensionenFuerVater()), Cache pro Sync-Lauf */
    private array $dimensionenCache = [];

    /**
     * @var array<int,array<string,int>> attributId => [kleingeschriebener Term-Name => externe_term_id],
     * Cache pro Sync-Lauf (siehe holeAttributTerms()). Ohne diesen Cache holt
     * syncWerteFuerDimension() bei JEDEM Vater mit offenen Werten die komplette
     * Term-Liste neu -- bei einem Attribut wie "Farbe" mit über 8000 Termen
     * (100 pro Seite paginiert) sind das ~80 Requests PRO Vater. Fund
     * 2026-08-07: erklärte eine 9-Minuten-Hänger bei einem Testlauf ohne Bilder.
     */
    private array $attributTermsCache = [];

    /** @var array<int,array<string,int>> shopId => [Attributname klein => Woo-Attribut-ID] (Merkmale) */
    private array $merkmalAttributCache = [];

    /**
     * Merkmale, die NICHT im Reiter „Zusätzliche Informationen“ stehen: die automatisch abgeleiteten
     * Bereiche (nur Filter) und Pflege (zeigt das Connector-Plugin ab 1.9.0 als Kasten mit Symbolen)
     */
    private const MERKMALE_NUR_FILTER = ['lauflaenge_bereich', 'maschenprobe_10cm', 'pflege', 'farbfamilie', 'nadel_garn', 'nadel_nadel'];

    // WooCommerce erlaubt laut Doku bis zu 100 Items pro Batch-Request
    // (/products/batch, /products/{id}/variations/batch). 75 ist kein
    // theoretischer Wert, sondern gegen den echten Shop (indra-design.at)
    // getestet (2026-08-07, komplettabgleich.php ... ohne-bilder 75): zwei
    // Durchläufe à 225 Artikel, 0 Fehler, klar innerhalb von
    // WooCommerceClient::BATCH_TIMEOUT_SEKUNDEN. Bewusst als Property (nicht
    // const), damit komplettabgleich.php beim Austesten größerer/kleinerer
    // Werte nicht jedes Mal den Code ändern muss (siehe setBatchGroesse()).
    private int $batchGroesse = 75;

    /** Germanized-Lieferzeit-IDs je Shop: [shopId => [Text => Begriffs-ID]] oder false (Connector zu alt). */
    private array $lieferzeitIds = [];

    /** Für Tests mit unterschiedlichen Batch-Größen (siehe komplettabgleich.php) -- betrifft nur diesen einen Service-Lauf. */
    /** @var int[]|null Test-Übertragung: nur diese Väter/Einzelartikel (+ ihre Kinder), sonst nichts */
    private ?array $nurArtikel = null;

    /**
     * Nur bestimmte Artikel übertragen (scripts/shop_test_artikel.php): Kategorien/Hersteller/Achsenwerte/
     * Deaktivierte anderer Artikel werden dann NICHT angefasst – für Tests gegen einen Live-Shop über Dev.
     * @param int[]|null $vaterIds
     */
    public function setNurArtikel(?array $vaterIds): void
    {
        $this->nurArtikel = $vaterIds === null ? null : array_map('intval', $vaterIds);
    }

    public function setBatchGroesse(int $groesse): void
    {
        $this->batchGroesse = max(1, $groesse);
    }

    public function getBatchGroesse(): int
    {
        return $this->batchGroesse;
    }

    /** true = der letzte syncShop() wurde wegen Server-Überlastung angehalten (nicht wegen 429), siehe protokolliereRateLimit(). */
    private bool $ueberlastet = false;

    public function __construct()
    {
        $this->repo = new ShopSyncRepository();
        $this->bilderRepo = new BilderRepository();
        $this->herstellerService = new HerstellerService();
        $this->variantenService = new VariantenService();
        $this->achsenRepo = new AchsenRepository();
        $this->preisService = new PreisService();
        $this->konfiguratorService = new KonfiguratorService();
        // Läuft als Cron ohne Session -- Logger::log() braucht dann eine explizite
        // benutzer_id, sonst crasht der INSERT an aktivitaeten.benutzer_id NOT NULL
        // (gleiches Bug-Muster wie schon bei cron/mahnwesen.php und LagerService).
        $this->jarvisId = (int)Database::getInstance()
            ->query("SELECT id FROM benutzer WHERE username = 'system'")
            ->fetchColumn();
        $this->standardKgId = (int)Database::getInstance()
            ->query("SELECT id FROM kundengruppen WHERE ist_standard = 1")
            ->fetchColumn();
    }

    /** Synct alle fälligen Artikel für alle konfigurierten Shops. */
    public function syncAlleShops(): array
    {
        $ergebnis = [];
        foreach ($this->repo->findAktiveShops() as $shop) {
            $ergebnis[$shop['slug']] = $this->syncShop($shop);
        }
        return $ergebnis;
    }

    /**
     * @param int $limit Wie viele fällige Artikel dieser eine Durchlauf maximal
     *                    verarbeitet. Default 20 passt zum 15-Minuten-Cron (kleine
     *                    Häppchen, damit ein Lauf nie lang blockiert). Der
     *                    Komplettabgleich (`scripts/komplettabgleich.php`) ruft
     *                    mit einem viel größeren Limit in einer eigenen Schleife
     *                    auf, um einen großen Rückstau zügig aufzuholen.
     * @param ?callable(int,int):void $fortschritt Wird nach jedem verarbeiteten
     *                    Batch-Chunk (siehe BATCH_GROESSE) aufgerufen (erledigt,
     *                    gesamt in diesem Durchlauf) -- rein optional, für
     *                    CLI-Tools wie komplettabgleich.php, die sonst
     *                    minutenlang keine Rückmeldung geben würden. Springt
     *                    seit der Umstellung auf Batch-Requests in Schritten
     *                    von bis zu BATCH_GROESSE statt pro Artikel.
     * @param bool $mitBildern Bilder-Upload pro Artikel überspringen (Default
     *                    true = bisheriges Verhalten). Bei false bleibt der
     *                    Text-/Stammdaten-Sync unverändert, nur der langsame
     *                    Byte-Upload je Bild entfällt -- gedacht für den
     *                    Komplettabgleich-Workflow "erst Text, Bilder separat
     *                    per FTP" (siehe scripts/erstbefuellung_bilder.php).
     * @return array{erfolg:int,fehler:int,rate_limitiert:bool,retry_after:?int}
     */
    public function syncShop(array $shop, int $limit = 20, ?callable $fortschritt = null, bool $mitBildern = true): array
    {
        // Woo-IDs gelten nur je Shop -- bei syncAlleShops() darf Shop 2 nicht die Terms von Shop 1 sehen
        $this->attributTermsCache = [];
        $client = new WooCommerceClient(
            $shop['wc_url'],
            $shop['wc_key'],
            $shop['wc_secret'],
            $shop['wp_username'],
            $shop['wp_app_password']
        );
        $erfolg = 0;
        $fehler = 0;

        // Sobald der Server mit einer Rate-Limit-Sperre antwortet (siehe
        // RateLimitException in WooCommerceClient), betrifft das die ganze
        // Verbindung zum Shop -- nicht nur den einen Artikel/das eine Bild.
        // Weiterzumachen würde bei jedem der u.U. hunderten fälligen Artikel
        // erneut dagegen rennen (Fund 2026-07-29: nginx sperrte die IP für
        // eine volle Stunde). Sobald erkannt: restlichen Durchlauf für diesen
        // Shop komplett abbrechen, einmalig loggen. Der reguläre 15-Minuten-Cron
        // versucht es beim nächsten Tick automatisch wieder; `retryAfterSekunden`
        // wird zusätzlich zurückgegeben, damit der Komplettabgleich (der schneller
        // als alle 15 Minuten weitermachen will) gezielt genau so lange wartet,
        // wie der Server selbst verlangt, statt blind zu raten.
        $rateLimitiert = false;
        $retryAfterSekunden = null;
        $this->ueberlastet = false;

        // Aktionskategorien (kategorien.ist_aktions_kategorie) sind nur sichtbar,
        // solange ihre Aktion tatsächlich läuft -- Start/Ende passiert rein über
        // das Datum, ohne dass irgendjemand aktiv etwas anklickt. Muss darum VOR
        // der Fälligkeits-Abfrage laufen: markiert betroffene Artikel als fällig,
        // damit findWcKategorieIds() (weiter unten über istKategoriePfadAusgeschlossen())
        // die neue Sichtbarkeit noch in DIESEM Durchlauf berücksichtigt, statt erst
        // beim nächsten ohnehin fälligen Sync des Artikels.
        foreach ($this->nurArtikel !== null ? [] : $this->repo->findFaelligeAktionskategorien((int)$shop['id']) as $kategorieId) {
            $this->repo->markiereAktionskategorieUebergang((int)$kategorieId, (int)$shop['id']);
        }

        $faelligeArtikel = $this->repo->findFaelligeArtikel((int)$shop['id'], $this->nurArtikel !== null ? 100000 : $limit, $mitBildern);
        if ($this->nurArtikel !== null) {
            $faelligeArtikel = array_values(array_filter($faelligeArtikel, fn($r) =>
                in_array((int)$r['artikel_id'], $this->nurArtikel, true) || in_array((int)$r['vaterartikel_id'], $this->nurArtikel, true)));
        }

        // Kategorien MÜSSEN vor den Artikeln in WooCommerce existieren, sonst kann der
        // Artikel-Payload weiter unten (baueProduktPayload → findWcKategorieIds) keine
        // Kategorie-ID referenzieren. Ein Fehler bei einer Kategorie blockiert nicht den
        // ganzen Shop-Durchlauf -- der betroffene Artikel wird dann eben ohne diese
        // Kategorie synct (findWcKategorieIds liefert einfach eine ID weniger).
        $bereitsVersucht = [];

        // Wurzelkategorie (shops.wurzel_kategorie_id) gibt es im Shop selbst nicht. War sie
        // früher schon angelegt, den Term löschen -- die Unterkategorien werden über
        // findFaelligeKategorien() (synced_at beim Speichern der Einstellung geleert) nach oben gehängt.
        $wurzelId = $this->repo->findWurzelKategorieId((int)$shop['id']);
        if ($wurzelId !== null) {
            $bereitsVersucht[$wurzelId] = true;
            $wurzelZuweisung = $this->repo->findKategorieShopZuweisung($wurzelId, (int)$shop['id']);
            if ($wurzelZuweisung && $wurzelZuweisung['externe_kategorie_id']) {
                try {
                    $client->loescheKategorie((string)$wurzelZuweisung['externe_kategorie_id']);
                } catch (Throwable $e) {
                    // schon von Hand gelöscht o.ä. -- Verknüpfung trotzdem lösen
                }
                $this->repo->loeseKategorieZuweisung($wurzelId, (int)$shop['id']);
                $this->kategorienGeaendert = true;
            }
        }

        foreach ($faelligeArtikel as $row) {
            if ($rateLimitiert) break;
            foreach ($this->repo->findKategorieIdsFuerArtikel((int)$row['artikel_id']) as $kategorieId) {
                $kategorieId = (int)$kategorieId;
                if (isset($bereitsVersucht[$kategorieId])) continue;
                $bereitsVersucht[$kategorieId] = true;
                // Für DIESEN Shop ausgeschlossene Kategorie (Blatt selbst ODER eine ihrer
                // Oberkategorien, siehe setKategorieAusschluss()) -- gar nicht erst in
                // WooCommerce anlegen, findWcKategorieIds() lässt sie beim Produkt-Payload
                // ohnehin schon weg.
                if ($this->repo->istKategoriePfadAusgeschlossen($kategorieId, (int)$shop['id'])) continue;
                try {
                    $this->syncKategorieMitVorfahren($client, $kategorieId, (int)$shop['id']);
                } catch (RateLimitException $e) {
                    $rateLimitiert = true;
                    $retryAfterSekunden = $e->retryAfterSekunden;
                    $this->protokolliereRateLimit($shop, $e);
                    break 2;
                } catch (Throwable $e) {
                    Logger::log('shop.kategorie_sync_fehler', 'kategorien', $kategorieId, [
                        'shop'  => $shop['slug'],
                        'fehler' => $e->getMessage(),
                    ], $this->jarvisId, 'error');
                }
            }
        }

        // Zweiter, unabhängiger Kategorie-Durchlauf: bereits angelegte Kategorien,
        // die sich seit dem letzten Sync geändert haben (Name/Beschreibung/
        // Oberkategorie), MÜSSEN auch dann nachgezogen werden, wenn gerade kein
        // Artikel dieser Kategorie fällig ist -- die Schleife oben deckt nur
        // "neu anlegen über einen fälligen Artikel" ab, nicht "bereits vorhanden,
        // aber geändert".
        foreach ($this->nurArtikel !== null ? [] : $this->repo->findFaelligeKategorien((int)$shop['id']) as $kategorieId) {
            if ($rateLimitiert) break;
            if (isset($bereitsVersucht[$kategorieId])) continue;
            $bereitsVersucht[$kategorieId] = true;
            try {
                $this->syncKategorieMitVorfahren($client, $kategorieId, (int)$shop['id']);
            } catch (RateLimitException $e) {
                $rateLimitiert = true;
                $retryAfterSekunden = $e->retryAfterSekunden;
                $this->protokolliereRateLimit($shop, $e);
                break;
            } catch (Throwable $e) {
                Logger::log('shop.kategorie_sync_fehler', 'kategorien', $kategorieId, [
                    'shop'  => $shop['slug'],
                    'fehler' => $e->getMessage(),
                ], $this->jarvisId, 'error');
            }
        }

        // Kategorien angelegt/umgehängt → WooCommerce-Produktzähler neu berechnen, sonst
        // fehlen Oberkategorien ohne eigene Produkte im Shop (Zähler 0)
        if ($this->kategorienGeaendert && !$rateLimitiert) {
            try {
                $client->zaehleKategorienNeu();
            } catch (Throwable $e) {
                Logger::log('shop.kategorie_sync_fehler', 'shops', (int)$shop['id'], [
                    'shop'   => $shop['slug'],
                    'fehler' => 'Neuzählen der Kategorien: ' . $e->getMessage(),
                ], $this->jarvisId, 'warn');
            }
        }
        $this->kategorienGeaendert = false;

        // Gleiches Muster nochmal für Hersteller (GPSR-Kontaktbeschreibung) --
        // bereits angelegte Hersteller-Terms, deren Adress-/REO-Daten sich seit
        // dem letzten Sync geändert haben, unabhängig von Artikel-Fälligkeit.
        $bereitsVersuchtHersteller = [];
        foreach ($this->nurArtikel !== null ? [] : $this->repo->findFaelligeHersteller((int)$shop['id']) as $herstellerId) {
            if ($rateLimitiert) break;
            $bereitsVersuchtHersteller[$herstellerId] = true;
            try {
                $this->syncHerstellerFuerArtikel($client, $herstellerId, (int)$shop['id']);
            } catch (RateLimitException $e) {
                $rateLimitiert = true;
                $retryAfterSekunden = $e->retryAfterSekunden;
                $this->protokolliereRateLimit($shop, $e);
                break;
            } catch (Throwable $e) {
                Logger::log('shop.hersteller_sync_fehler', 'hersteller', $herstellerId, [
                    'shop'  => $shop['slug'],
                    'fehler' => $e->getMessage(),
                ], $this->jarvisId, 'error');
            }
        }

        // Gleiches Muster nochmal für Achsenwerte (Fund 2026-07-31, siehe
        // ShopSyncRepository::findFaelligeVaterFuerAchsenwerte()): bereits
        // synchte Farbwert-Terms, die sich seither umbenannt haben, unabhängig
        // von Artikel-Fälligkeit nachziehen.
        foreach ($this->nurArtikel !== null ? [] : $this->repo->findFaelligeVaterFuerAchsenwerte((int)$shop['id']) as $vaterId) {
            if ($rateLimitiert) break;
            try {
                $this->syncAchsenFuerVater($client, $vaterId, (int)$shop['id']);
            } catch (RateLimitException $e) {
                $rateLimitiert = true;
                $retryAfterSekunden = $e->retryAfterSekunden;
                $this->protokolliereRateLimit($shop, $e);
                break;
            } catch (Throwable $e) {
                Logger::log('shop.achsenwerte_sync_fehler', 'artikel', $vaterId, [
                    'shop'  => $shop['slug'],
                    'fehler' => $e->getMessage(),
                ], $this->jarvisId, 'error');
            }
        }

        // Vierter unabhängiger Durchlauf (Fund 06.08.2026): Artikel, die im
        // Kanal deaktiviert wurden, aber bereits live in WooCommerce stehen --
        // die normale Fälligkeitsschleife oben verlangt ash.aktiv=1 und würde
        // sie NIE anfassen, sie blieben sonst für immer sichtbar/kaufbar im
        // Shop stehen. Setzt sie einmalig auf 'draft', danach sync_status
        // wieder 'synced' (kein erneuter Versuch bei jedem Lauf).
        foreach ($this->nurArtikel !== null ? [] : $this->repo->findKuerzlichDeaktivierte((int)$shop['id']) as $row) {
            if ($rateLimitiert) break;
            try {
                $istKind = $row['vaterartikel_id'] !== null;
                if ($istKind) {
                    if (!$row['vater_external_id']) {
                        // Vater selbst nicht (mehr) in WooCommerce auffindbar --
                        // nichts abzumelden, einfach als erledigt markieren.
                        $this->repo->markiereSynced((int)$row['artikel_shop_id'], (string)$row['external_id']);
                        continue;
                    }
                    $client->aktualisiereVariation($row['vater_external_id'], $row['external_id'], ['status' => 'draft']);
                } else {
                    $client->aktualisiereProdukt($row['external_id'], ['status' => 'draft']);
                }
                $this->repo->markiereSynced((int)$row['artikel_shop_id'], (string)$row['external_id']);
                $erfolg++;
            } catch (RateLimitException $e) {
                $rateLimitiert = true;
                $retryAfterSekunden = $e->retryAfterSekunden;
                $this->protokolliereRateLimit($shop, $e);
                break;
            } catch (Throwable $e) {
                $this->repo->markiereFehler((int)$row['artikel_shop_id'], $e->getMessage());
                Logger::log('shop.deaktivierung_sync_fehler', 'artikel', (int)$row['artikel_id'], [
                    'shop'   => $shop['slug'],
                    'fehler' => $e->getMessage(),
                ], $this->jarvisId, 'error');
                $fehler++;
            }
        }

        // Erst die Väter/Standalone-Artikel dieser Runde von den Kindern trennen --
        // Väter MÜSSEN zuerst dran sein (siehe Klassen-Docblock), Kinder werden
        // weiter unten gruppiert nach Vater gebatcht.
        $vaterRows = [];
        $kindRows = [];
        foreach ($faelligeArtikel as $row) {
            if ($row['vaterartikel_id'] !== null) {
                $kindRows[] = $row;
            } else {
                $vaterRows[] = $row;
            }
        }

        // artikel_id (Vater) => frisch ermittelte external_id aus DIESEM
        // Durchlauf. Hat Vorrang vor $row['vater_external_id'] aus der
        // findFaelligeArtikel()-Abfrage von oben, die für einen Vater, der
        // gerade erst im Väter-Batch unten neu angelegt wurde, noch NULL zeigt.
        $vaterExternalIds = [];
        $verarbeiteteAnzahl = 0;
        $gesamtAnzahl = count($faelligeArtikel);

        foreach (array_chunk($vaterRows, $this->batchGroesse) as $chunk) {
            if ($rateLimitiert) break;

            $create = [];
            $createRows = [];
            $update = [];
            $updateRows = [];
            foreach ($chunk as $row) {
                try {
                    // Idempotent (siehe syncAchsenFuerVater) -- bei einem Standard-Artikel
                    // ohne Achsen findet die Methode einfach nichts zu tun.
                    $this->syncAchsenFuerVater($client, (int)$row['artikel_id'], (int)$shop['id']);
                    if ($mitBildern) {
                        $this->syncBilderFuerArtikel($client, (int)$row['artikel_id'], (int)$shop['id']);
                    }
                    $this->syncDownloadFuerArtikel($client, (int)$row['artikel_id'], (int)$shop['id']);
                    if (!empty($row['hersteller_id']) && !isset($bereitsVersuchtHersteller[(int)$row['hersteller_id']])) {
                        $bereitsVersuchtHersteller[(int)$row['hersteller_id']] = true;
                        $this->syncHerstellerFuerArtikel($client, (int)$row['hersteller_id'], (int)$shop['id']);
                    }
                    $payload = $this->baueProduktPayload($client, $row, (int)$shop['id']);
                    if (!$row['external_id']) {
                        $row['external_id'] = $this->findeVorhandeneIdBeiUnklaremStand($client, $row, null);
                    }
                    if ($row['external_id']) {
                        $payload['id'] = (int)$row['external_id'];
                        $update[] = $payload;
                        $updateRows[] = $row;
                    } else {
                        $create[] = $payload;
                        $createRows[] = $row;
                    }
                } catch (RateLimitException $e) {
                    $rateLimitiert = true;
                    $retryAfterSekunden = $e->retryAfterSekunden;
                    $this->protokolliereRateLimit($shop, $e);
                    break;
                } catch (Throwable $e) {
                    $this->repo->markiereFehler((int)$row['artikel_shop_id'], $e->getMessage());
                    Logger::log('shop.sync_fehler', 'artikel', (int)$row['artikel_id'], [
                        'shop'  => $shop['slug'],
                        'fehler' => $e->getMessage(),
                    ], $this->jarvisId, 'error');
                    $fehler++;
                } finally {
                    // Absichtlich HIER (nicht erst nach dem Batch-Versand weiter unten)
                    // -- Bilder-Uploads sind der eigentliche Zeitfresser (5-7s/Stück,
                    // unbatchbar, siehe WooCommerceClient) und passieren pro Zeile in
                    // DIESER Schleife. Fund 2026-08-07: ohne diesen Tick blieb die
                    // Fortschrittsanzeige bei einem 75er-Chunk mit vielen Bildern
                    // minutenlang komplett stumm, obwohl fleißig gearbeitet wurde.
                    $verarbeiteteAnzahl++;
                    if ($fortschritt) {
                        $fortschritt($verarbeiteteAnzahl, $gesamtAnzahl);
                    }
                }
            }

            // Beim Rate-Limit während des Payload-Baus wird der Chunk NICHT mehr
            // gesendet -- die ganze Verbindung zum Shop ist betroffen (siehe
            // Kommentar oben), ein Batch-Call würde ohnehin sofort wieder scheitern.
            if (!$rateLimitiert && (!empty($create) || !empty($update))) {
                try {
                    $antwort = $client->batchProdukte(['create' => $create, 'update' => $update]);
                    foreach ($createRows as $i => $row) {
                        $externalId = $this->werteBatchErgebnisAus($antwort['create'][$i] ?? null, $row, $shop, $erfolg, $fehler);
                        if ($externalId !== null) {
                            $vaterExternalIds[(int)$row['artikel_id']] = $externalId;
                        }
                    }
                    foreach ($updateRows as $i => $row) {
                        $externalId = $this->werteBatchErgebnisAus($antwort['update'][$i] ?? null, $row, $shop, $erfolg, $fehler);
                        if ($externalId !== null) {
                            $vaterExternalIds[(int)$row['artikel_id']] = $externalId;
                        }
                    }
                } catch (RateLimitException $e) {
                    $rateLimitiert = true;
                    $retryAfterSekunden = $e->retryAfterSekunden;
                    $this->protokolliereRateLimit($shop, $e);
                    // Überlastung (502/503/504/508/Timeout) beim Senden: Woo hat den Batch evtl. trotzdem
                    // ausgeführt → Zeilen als 'error' markieren, damit der nächste Lauf neue Artikel erst per
                    // SKU sucht statt sie doppelt anzulegen (siehe findeVorhandeneIdBeiUnklaremStand()).
                    if ($e instanceof ServerUeberlastetException) {
                        $this->markiereBatchAlsUnklar(array_merge($createRows, $updateRows), $shop, $e, $fehler);
                    }
                } catch (Throwable $e) {
                    // z.B. Timeout (siehe WooCommerceClient::BATCH_TIMEOUT_SEKUNDEN) --
                    // KEIN sicheres "also nicht angelegt": WooCommerce verarbeitet
                    // serverseitig weiter, auch wenn unser Client die Verbindung
                    // aufgibt (Fund 2026-08-07, siehe Kommentar bei request()).
                    // Siehe markiereBatchAlsUnklar() für die Details, warum ein
                    // automatischer Retry trotzdem sicher genug ist.
                    $this->markiereBatchAlsUnklar(array_merge($createRows, $updateRows), $shop, $e, $fehler);
                }
            }
        }

        // Kinder gruppiert nach Vater -- /products/{id}/variations/batch ist ein
        // Endpoint PRO Vater-Produkt, ein Vater mit weit mehr als BATCH_GROESSE
        // Kindern (bei uns z.B. Garn mit vielen Farbvarianten) bekommt darum
        // mehrere Chunks hintereinander.
        if (!$rateLimitiert) {
            $kindNachVater = [];
            foreach ($kindRows as $row) {
                $kindNachVater[(int)$row['vaterartikel_id']][] = $row;
            }

            foreach ($kindNachVater as $vaterId => $rowsFuerVater) {
                if ($rateLimitiert) break;

                $vaterExternalId = $vaterExternalIds[$vaterId] ?? $rowsFuerVater[0]['vater_external_id'] ?? null;
                if (!$vaterExternalId) {
                    // Vater (noch) nicht in WooCommerce -- alle Kinder bleiben
                    // 'pending' und werden im nächsten Durchlauf erneut versucht.
                    $verarbeiteteAnzahl += count($rowsFuerVater);
                    if ($fortschritt) {
                        $fortschritt($verarbeiteteAnzahl, $gesamtAnzahl);
                    }
                    continue;
                }

                try {
                    // Einmal pro Vater-Gruppe statt pro Kind -- idempotent, aber
                    // unnötig, dieselbe Prüfung für 50 Farbvarianten 50x zu wiederholen.
                    $this->syncAchsenFuerVater($client, $vaterId, (int)$shop['id']);
                } catch (RateLimitException $e) {
                    $rateLimitiert = true;
                    $retryAfterSekunden = $e->retryAfterSekunden;
                    $this->protokolliereRateLimit($shop, $e);
                    break;
                } catch (Throwable $e) {
                    // Betrifft alle Kinder dieses Vaters gleichermaßen -- ohne
                    // synchte Achsen kann keins von ihnen sein Attribut-Payload
                    // bauen, alle als Fehler markieren statt nur zu überspringen.
                    foreach ($rowsFuerVater as $row) {
                        $this->repo->markiereFehler((int)$row['artikel_shop_id'], $e->getMessage());
                        $fehler++;
                    }
                    Logger::log('shop.sync_fehler', 'artikel', $vaterId, [
                        'shop'  => $shop['slug'],
                        'fehler' => $e->getMessage(),
                    ], $this->jarvisId, 'error');
                    $verarbeiteteAnzahl += count($rowsFuerVater);
                    if ($fortschritt) {
                        $fortschritt($verarbeiteteAnzahl, $gesamtAnzahl);
                    }
                    continue;
                }

                foreach (array_chunk($rowsFuerVater, $this->batchGroesse) as $chunk) {
                    if ($rateLimitiert) break;

                    $create = [];
                    $createRows = [];
                    $update = [];
                    $updateRows = [];
                    foreach ($chunk as $row) {
                        try {
                            // Bilder werden NICHT vom Vater geerbt (project_bilder_modul.md) --
                            // jedes Kind hat eigene Bilder.
                            if ($mitBildern) {
                                $this->syncBilderFuerArtikel($client, (int)$row['artikel_id'], (int)$shop['id']);
                            }
                            $payload = $this->baueVariationPayload($client, $row, (int)$shop['id'], $vaterId);
                            if (!$row['external_id']) {
                                $row['external_id'] = $this->findeVorhandeneIdBeiUnklaremStand($client, $row, (string)$vaterExternalId);
                            }
                            if ($row['external_id']) {
                                $payload['id'] = (int)$row['external_id'];
                                $update[] = $payload;
                                $updateRows[] = $row;
                            } else {
                                $create[] = $payload;
                                $createRows[] = $row;
                            }
                        } catch (RateLimitException $e) {
                            $rateLimitiert = true;
                            $retryAfterSekunden = $e->retryAfterSekunden;
                            $this->protokolliereRateLimit($shop, $e);
                            break;
                        } catch (Throwable $e) {
                            $this->repo->markiereFehler((int)$row['artikel_shop_id'], $e->getMessage());
                            Logger::log('shop.sync_fehler', 'artikel', (int)$row['artikel_id'], [
                                'shop'  => $shop['slug'],
                                'fehler' => $e->getMessage(),
                            ], $this->jarvisId, 'error');
                            $fehler++;
                        } finally {
                            // Gleicher Grund wie im Väter-Teil oben -- Bild-Uploads
                            // passieren pro Zeile HIER, nicht erst beim Batch-Versand.
                            $verarbeiteteAnzahl++;
                            if ($fortschritt) {
                                $fortschritt($verarbeiteteAnzahl, $gesamtAnzahl);
                            }
                        }
                    }

                    if (!$rateLimitiert && (!empty($create) || !empty($update))) {
                        try {
                            $antwort = $client->batchVariationen($vaterExternalId, ['create' => $create, 'update' => $update]);
                            foreach ($createRows as $i => $row) {
                                $this->werteBatchErgebnisAus($antwort['create'][$i] ?? null, $row, $shop, $erfolg, $fehler);
                            }
                            foreach ($updateRows as $i => $row) {
                                $this->werteBatchErgebnisAus($antwort['update'][$i] ?? null, $row, $shop, $erfolg, $fehler);
                            }
                        } catch (RateLimitException $e) {
                            $rateLimitiert = true;
                            $retryAfterSekunden = $e->retryAfterSekunden;
                            $this->protokolliereRateLimit($shop, $e);
                            // Überlastung (502/503/504/508/Timeout) beim Senden: Woo hat den Batch evtl. trotzdem
                            // ausgeführt → Zeilen als 'error' markieren, damit der nächste Lauf neue Artikel erst per
                            // SKU sucht statt sie doppelt anzulegen (siehe findeVorhandeneIdBeiUnklaremStand()).
                            if ($e instanceof ServerUeberlastetException) {
                                $this->markiereBatchAlsUnklar(array_merge($createRows, $updateRows), $shop, $e, $fehler);
                            }
                        } catch (Throwable $e) {
                            $this->markiereBatchAlsUnklar(array_merge($createRows, $updateRows), $shop, $e, $fehler);
                        }
                    }
                }
            }
        }

        return [
            'erfolg'         => $erfolg,
            'fehler'         => $fehler,
            'rate_limitiert' => $rateLimitiert,
            'ueberlastet'    => $this->ueberlastet,
            'retry_after'    => $retryAfterSekunden,
        ];
    }

    /**
     * Ein einzelnes Ergebnis-Item aus einer Batch-Antwort (create[i]/update[i])
     * auswerten und in der DB nachziehen. WooCommerce behält die Reihenfolge
     * der Anfrage bei -- ein fehlgeschlagenes Item hat an seiner Position nur
     * ein 'error'-Objekt statt der Produktdaten, kein Alles-oder-nichts für
     * den ganzen Batch. `$ergebnis === null` fängt den (eigentlich nie
     * erwarteten) Fall ab, dass die Antwort kürzer ist als die Anfrage.
     *
     * @return ?string Die neue external_id bei Erfolg, sonst null.
     */
    private function werteBatchErgebnisAus(?array $ergebnis, array $row, array $shop, int &$erfolg, int &$fehler): ?string
    {
        if ($ergebnis === null || isset($ergebnis['error'])) {
            $meldung = $ergebnis['error']['message'] ?? 'Keine Antwort für dieses Item im Batch-Ergebnis';
            $this->repo->markiereFehler((int)$row['artikel_shop_id'], $meldung);
            Logger::log('shop.sync_fehler', 'artikel', (int)$row['artikel_id'], [
                'shop'  => $shop['slug'],
                'fehler' => $meldung,
            ], $this->jarvisId, 'error');
            $fehler++;
            return null;
        }
        $this->repo->markiereSynced((int)$row['artikel_shop_id'], (string)$ergebnis['id']);
        $erfolg++;
        return (string)$ergebnis['id'];
    }

    /**
     * Neuer Artikel (ohne external_id), dessen letzter Versuch mit Fehler endete: Vor dem erneuten
     * Anlegen per SKU im Shop nachsehen -- nach einem 502/Timeout hat WooCommerce ihn oft trotzdem
     * angelegt, ein zweites 'create' scheitert dann an der doppelten Artikelnummer (Live-Sync
     * indra-design 2026-11-10). Nur bei sync_status 'error', damit der Normalfall (pending) keinen
     * Zusatz-Request kostet. Ein Treffer läuft im selben Batch als 'update' (= wird danach 'synced').
     *
     * @param ?string $vaterExternalId null = Vater/Standalone, sonst Variation unter diesem Produkt
     * @return ?string gefundene external_id oder null (= wirklich neu anlegen)
     * @throws RateLimitException weitergereicht, damit der Lauf wie überall anhält
     */
    private function findeVorhandeneIdBeiUnklaremStand(WooCommerceClient $client, array $row, ?string $vaterExternalId): ?string
    {
        if (($row['sync_status'] ?? '') !== 'error' || trim((string)$row['artikelnummer']) === '') {
            return null;
        }
        $id = $vaterExternalId === null
            ? $client->sucheProduktNachSku($row['artikelnummer'])
            : $client->sucheVariationNachSku($vaterExternalId, $row['artikelnummer']);
        if ($id === null) return null;
        Logger::log('shop.sync_sku_gefunden', 'artikel', (int)$row['artikel_id'], [
            'external_id' => $id,
            'hinweis'     => 'Nach unklarem Fehler bereits im Shop vorhanden -- wird aktualisiert statt neu angelegt',
        ], $this->jarvisId, 'info');
        return (string)$id;
    }

    /**
     * Der komplette Batch-Request selbst ist gescheitert (Timeout o.ä.) --
     * anders als bei werteBatchErgebnisAus() (ein einzelnes Item hat ein
     * 'error'-Objekt) wissen wir hier NICHT, ob WooCommerce die Items nicht,
     * teilweise oder sogar alle bereits verarbeitet hat (Fund 2026-08-07: ein
     * Timeout beendet nur unsere Verbindung, nicht die serverseitige
     * Verarbeitung). Jede Zeile bekommt darum eine Fehlermeldung, die explizit
     * zur manuellen Prüfung auffordert statt "nicht angelegt" zu behaupten --
     * Zeilen bleiben als 'error' markiert -- der nächste Lauf versucht sie
     * automatisch erneut (kein manueller Eingriff nötig). Bei einer Zeile, die
     * WooCommerce tatsächlich schon angelegt hatte, lehnt der erneute
     * 'create'-Versuch wegen doppelter SKU einfach ab (kein echtes Duplikat) --
     * dieser Fehler zeigt dann aber "SKU exists" statt Timeout, das ist der
     * Hinweis fürs manuelle Nachziehen (external_id aus WooCommerce holen und
     * per markiereSynced() eintragen, wie am 2026-08-07 einmalig von Hand gemacht).
     */
    private function markiereBatchAlsUnklar(array $rows, array $shop, Throwable $e, int &$fehler): void
    {
        $meldung = 'Batch-Request fehlgeschlagen (' . $e->getMessage() . ') -- Status in WooCommerce unklar, könnte teilweise/ganz schon angelegt sein';
        foreach ($rows as $row) {
            $this->repo->markiereFehler((int)$row['artikel_shop_id'], $meldung);
            $fehler++;
        }
        Logger::log('shop.batch_sync_fehler', 'shops', (int)$shop['id'], [
            'shop'          => $shop['slug'],
            'betroffene_anzahl' => count($rows),
            'fehler'        => $e->getMessage(),
        ], $this->jarvisId, 'error');
    }

    /**
     * Einmaliger, klarer Log-Eintrag statt hunderter identischer Fehler --
     * eine Rate-Limit-Sperre betrifft die ganze Verbindung, nicht den
     * einzelnen Artikel/das einzelne Bild, das sie gerade zufällig ausgelöst
     * hat.
     */
    private function protokolliereRateLimit(array $shop, RateLimitException $e): void
    {
        $this->ueberlastet = $e instanceof ServerUeberlastetException;
        $wartehinweis = $e->retryAfterSekunden !== null
            ? sprintf(' (Server nennt Retry-After: %d Sekunden = %.1f Minuten)', $e->retryAfterSekunden, $e->retryAfterSekunden / 60)
            : '';
        Logger::log('shop.rate_limit', 'shops', (int)$shop['id'], [
            'shop'   => $shop['slug'],
            'fehler' => $e->getMessage() . $wartehinweis,
        ], $this->jarvisId, 'warn');
    }

    /**
     * Stellt sicher, dass eine Kategorie + all ihre Vorfahren in WooCommerce existieren
     * (voller Pfad über `parent`, Entscheidung siehe db_design_entscheidungen.md). Bereits
     * angelegte Ebenen (externe_kategorie_id schon gespeichert) werden übersprungen -- nicht
     * erneut angelegt oder aktualisiert, das Feature deckt nur das erstmalige Anlegen ab.
     */
    private function syncKategorieMitVorfahren(WooCommerceClient $client, int $kategorieId, int $shopId): void
    {
        $wcParentId = 0;
        // Pfad ohne Wurzelkategorie des Shops (shops.wurzel_kategorie_id) -- deren Unterkategorien
        // hängen im Shop direkt oben (parent 0)
        foreach ($this->repo->findKategoriePfadFuerShop($kategorieId, $shopId) as $kategorie) {
            $vorhandeneZuweisung = $this->repo->findKategorieShopZuweisung((int)$kategorie['id'], $shopId);
            if ($vorhandeneZuweisung && $vorhandeneZuweisung['externe_kategorie_id']) {
                $wcKategorieId = (int)$vorhandeneZuweisung['externe_kategorie_id'];

                // Nachziehen nur wenn seit dem letzten Sync tatsächlich etwas an
                // Name/Beschreibung/Oberkategorie geändert wurde (Change-Detection
                // analog zu artikel/artikel_shops) -- sonst bei jedem Cron-Lauf
                // unnötig dieselbe Kategorie erneut per API aktualisieren.
                $mussAktualisieren = $vorhandeneZuweisung['synced_at'] === null
                    || strtotime($kategorie['aktualisiert_am']) > strtotime($vorhandeneZuweisung['synced_at']);

                if ($mussAktualisieren) {
                    $this->kategorienGeaendert = true;
                    $client->aktualisiereKategorie((string)$wcKategorieId, [
                        'name'        => $kategorie['name'],
                        'description' => $kategorie['beschreibung'] ?? '',
                        'parent'      => $wcParentId,
                    ]);
                    $this->repo->upsertKategorieZuweisung((int)$kategorie['id'], $shopId, (string)$wcKategorieId);
                }

                $this->syncKategorieBild($client, $kategorie, $shopId, $wcKategorieId, $vorhandeneZuweisung);

                $wcParentId = $wcKategorieId;
                continue;
            }
            $this->kategorienGeaendert = true;
            $wcKategorie = $client->erstelleKategorie([
                'name'        => $kategorie['name'],
                'description' => $kategorie['beschreibung'] ?? '',
                'parent'      => $wcParentId,
            ]);
            $this->repo->upsertKategorieZuweisung((int)$kategorie['id'], $shopId, (string)$wcKategorie['id']);
            $this->syncKategorieBild($client, $kategorie, $shopId, (int)$wcKategorie['id'], false);
            $wcParentId = (int)$wcKategorie['id'];
        }
    }

    /**
     * Kategoriebild unabhängig von Name/Beschreibung syncen -- eigene
     * Change-Detection über den zuletzt hochgeladenen Dateinamen
     * (kategorie_shops.bild_pfad_synced), damit nicht bei jeder Textänderung
     * unnötig neu hochgeladen wird. Gleicher Byte-Upload-Weg wie Artikelbilder
     * (ERP hat keinen öffentlichen Endpunkt, WooCommerce kann die Datei nicht
     * selbst abholen).
     */
    private function syncKategorieBild(WooCommerceClient $client, array $kategorie, int $shopId, int $wcKategorieId, array|false $vorhandeneZuweisung): void
    {
        $bildPfad      = $kategorie['bild_pfad'] ?? null;
        $bereitsSynced = $vorhandeneZuweisung ? ($vorhandeneZuweisung['bild_pfad_synced'] ?? null) : null;

        if ($bildPfad === $bereitsSynced) {
            return;
        }

        if ($bildPfad === null) {
            $client->aktualisiereKategorie((string)$wcKategorieId, ['image' => null]);
            $this->repo->markiereKategorieBildSynced((int)$kategorie['id'], $shopId, null, null);
            return;
        }

        $pfad    = __DIR__ . '/../../../public/uploads/kategorien/' . $kategorie['id'] . '/' . $bildPfad;
        $wcMedia = $client->ladeBildHoch($pfad, $bildPfad);
        $client->aktualisiereKategorie((string)$wcKategorieId, ['image' => ['id' => (int)$wcMedia['id']]]);
        $this->repo->markiereKategorieBildSynced((int)$kategorie['id'], $shopId, $bildPfad, (string)$wcMedia['id']);
    }

    /**
     * Steuerklasse des Artikels als WooCommerce-Felder (tax_status + tax_class).
     * Bis 2026-11-14 wurde KEINE Steuerklasse übertragen → jedes Produkt lief in Woo mit dem
     * Standardsatz 20 %, auch Bücher (10 %); die Shop-Bestellung kam dann mit 20 % ins ERP
     * (Fund Bio-Testbestellung, Everyday Basics). Zuordnung über den österreichischen Satz der
     * Woo-Klassen statt über Namen/Slugs (die je Shop anders heißen können).
     * Kein passender Satz im Shop → Exception (Artikel bekommt Sync-Fehler) statt still 20 %.
     */
    private function steuerFelder(WooCommerceClient $client, int $shopId, int $artikelId): array
    {
        $st = Database::getInstance()->prepare("
            SELECT COALESCE(sk.satz, skv.satz) FROM artikel a
            LEFT JOIN steuerklassen sk  ON sk.id = a.steuerklasse_id
            LEFT JOIN artikel v         ON v.id = a.vaterartikel_id
            LEFT JOIN steuerklassen skv ON skv.id = v.steuerklasse_id
            WHERE a.id = ?");
        $st->execute([$artikelId]);
        $satz = $st->fetchColumn();
        if ($satz === false || $satz === null) return [];   // ohne Steuerklasse: Woo-Einstellung bleibt
        $satz = number_format((float)$satz, 2, '.', '');
        if ((float)$satz == 0.0) return ['tax_status' => 'none', 'tax_class' => ''];

        if (!isset($this->steuerklassenCache[$shopId])) {
            $map = [];
            foreach ($client->listeSteuerklassen() as $klasse) {
                $slug = (string)($klasse['slug'] ?? '');
                if ($slug === '') continue;
                foreach ($client->listeSteuersaetze($slug) as $rate) {
                    if (strtoupper((string)($rate['country'] ?? '')) !== 'AT') continue;
                    $schluessel = number_format((float)$rate['rate'], 2, '.', '');
                    // Standard gewinnt bei gleichem Satz; Woo erwartet für "standard" einen Leerstring
                    if (!isset($map[$schluessel]) || $slug === 'standard') $map[$schluessel] = $slug === 'standard' ? '' : $slug;
                }
            }
            $this->steuerklassenCache[$shopId] = $map;
        }
        if (!array_key_exists($satz, $this->steuerklassenCache[$shopId])) {
            throw new \RuntimeException("Im Shop gibt es keine Steuerklasse mit {$satz} % für Österreich (WooCommerce → Einstellungen → Steuer).");
        }
        return ['tax_status' => 'taxable', 'tax_class' => $this->steuerklassenCache[$shopId][$satz]];
    }

    private function baueProduktPayload(WooCommerceClient $client, array $artikel, int $shopId): array
    {
        $preisErgebnis = $this->baueRegularUndSalePreis((int)$artikel['artikel_id']);
        $wcKategorieIds = $this->repo->findWcKategorieIds((int)$artikel['artikel_id'], $shopId);

        $payload = [
            'name'              => $artikel['name'],
            'sku'               => $artikel['artikelnummer'],
            'description'       => $artikel['beschreibung'] ?? '',
            'short_description' => $artikel['kurzbeschreibung'] ?? '',
            'status'            => $artikel['aktiv'] ? 'publish' : 'draft',
            'featured'          => (bool)$artikel['ist_hervorgehoben'],
        ];

        $payload += $preisErgebnis['felder'];
        $payload += $this->steuerFelder($client, $shopId, (int)$artikel['artikel_id']);

        if (!empty($wcKategorieIds)) {
            $payload['categories'] = array_map(fn($id) => ['id' => (int)$id], $wcKategorieIds);
        }

        // Vater mit Achsen -> WooCommerce "Variable Product". syncAchsenFuerVater()
        // lief bereits weiter oben in der Aufrufkette, die Zuweisungen existieren
        // also schon (sonst wäre dort bereits eine Exception geflogen).
        //
        // Arbeitet auf Dimensionen statt rohen Achsen (siehe holeDimensionenFuerVater()) --
        // sonst würde hier für unionierte Sub-Achsen (z.B. "Mix"/"Uni" unter
        // "Farbe") wieder je ein eigenes falsches Attribut gesucht, das seit dem
        // Achsen-Dimensionen-Fix (2026-07-29) gar nicht mehr existiert.
        // Konfigurationsartikel (ist_konfigurierbar=1) haben ATTRIBUTE (Achsen/Werte, für
        // Anzeige/Filter im späteren Shop-Frontend), aber NIE echte WooCommerce-Variationen --
        // es gibt ja keine Kind-Artikel. $istVariable trennt "hat Dimensionen UND soll als
        // type=variable mit echten Variationen gesynct werden" von "hat Dimensionen, bleibt
        // aber ein normales (einfaches) Produkt".
        $istKonfig   = !empty($artikel['ist_konfigurierbar']);
        $attribute   = [];
        $dimensionen = $this->holeDimensionenFuerVater((int)$artikel['artikel_id']);
        $istVariable = !empty($dimensionen) && !$istKonfig;
        if (!empty($dimensionen)) {
            if ($istVariable) {
                $payload['type'] = 'variable';
            }
            // Schild-Bausteine "nur intern" (Migr. 236): z.B. Sonderlackierung nicht im Shop zeigen
            $attributDimensionen = $dimensionen;
            if ($istKonfig) {
                $intern = (new KonfigBausteineService())->interneWertIds((int)$artikel['artikel_id']);
                foreach ($attributDimensionen as $i => $dim) {
                    $attributDimensionen[$i]['werte'] = array_values(array_filter($dim['werte'], fn($w) => !isset($intern[(int)$w['id']])));
                    if (!$attributDimensionen[$i]['werte']) unset($attributDimensionen[$i]);
                }
            }
            // Workshop (Migration 276): nur Termine mit aktiver Variation (abgesagte/vergangene nicht), und das Attribut
            // nicht unter „Zusätzliche Informationen“ – die Termine stehen schon als Auswahl da (Shop-Test 2026-12-08)
            $istWorkshop = (new WorkshopService())->istWorkshopVater((int)$artikel['artikel_id']);
            if ($istWorkshop) {
                $st = Database::getInstance()->prepare("
                    SELECT vkw.wert_id FROM varianten_kombination_werte vkw
                    JOIN artikel k ON k.id = vkw.kombination_id
                    WHERE k.vaterartikel_id = ? AND k.aktiv = 1");
                $st->execute([(int)$artikel['artikel_id']]);
                $aktiveWerte = array_flip(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));
                foreach ($attributDimensionen as $i => $dim) {
                    $attributDimensionen[$i]['werte'] = array_values(array_filter($dim['werte'], fn($w) => isset($aktiveWerte[(int)$w['id']])));
                }
            }
            $attribute = array_map(function (array $dimension) use ($shopId, $istVariable, $istWorkshop) {
                $zuweisung = $this->repo->findAchseShopZuweisung((int)$dimension['achse_id'], $shopId);
                $optionen = array_map(
                    fn(array $wert) => $wert['wert'] . (!empty($wert['achse_suffix']) ? ' ' . $wert['achse_suffix'] : ''),
                    $dimension['werte']
                );
                return [
                    'id'        => (int)$zuweisung['externe_attribut_id'],
                    'variation' => $istVariable,
                    'visible'   => !$istWorkshop,
                    'options'   => $optionen,
                ];
            }, array_values($attributDimensionen));
        }

        // Hersteller-Filter (kein Variations-Attribut, `variation => false`) --
        // syncHerstellerFuerArtikel() lief für diese Zeile bereits weiter oben,
        // die Zuweisung existiert also schon. Rein additiv, ändert `type` nicht.
        if (!empty($artikel['hersteller_id'])) {
            $herstellerZuweisung = $this->repo->findHerstellerShopZuweisung((int)$artikel['hersteller_id'], $shopId);
            $attribute[] = [
                'id'        => (int)$herstellerZuweisung['externe_attribut_id'],
                'variation' => false,
                'visible'   => true,
                'options'   => [$this->repo->findHerstellerName((int)$artikel['hersteller_id'])],
            ];
            // Natives WooCommerce-"Hersteller" (Produktsicherheit-Panel) -- separat vom
            // Attribut oben. Erst DIESE Zuweisung lässt WooCommerce die automatische
            // Hersteller-Archivseite (/hersteller/{slug}/) mit dem Produkt befüllen.
            if (!empty($herstellerZuweisung['externe_manufacturer_id'])) {
                $payload['manufacturer'] = ['id' => (int)$herstellerZuweisung['externe_manufacturer_id']];
            }
        }

        // Merkmale als globale Woo-Attribute (Filter + „Zusätzliche Informationen“, Jacky 2026-11-26)
        $attribute = array_merge($attribute, $this->baueMerkmalAttribute($client, (int)$artikel['artikel_id'], $shopId, $attribute));

        if (!empty($attribute)) {
            $payload['attributes'] = $attribute;
        } elseif (!empty($artikel['merkmale_hash'])) {
            // Hatte beim letzten Abgleich Merkmale, jetzt keine mehr -> im Shop leeren
            // (ohne den Schlüssel ließe WooCommerce die alten Attribute stehen)
            $payload['attributes'] = [];
        }

        // Bestand NUR bei Standalone-Artikeln setzen -- bei einem Variable
        // Product (Achsen vorhanden) verwaltet WooCommerce Bestand pro
        // Variation, nicht am Elternprodukt (siehe baueVariationPayload).
        // 🔴 Bug bis 2026-08-01: hier stand `empty($achsen)` -- diese Variable
        // existiert in dieser Methode gar nicht (Tippfehler, gemeint war
        // $dimensionen), `empty()` auf eine undefinierte Variable ist immer
        // true. Dadurch bekam JEDER Vater zusätzlich seinen eigenen (nie
        // befüllten) Lagerbestand aufgedrückt: manage_stock=true,
        // stock_quantity=0 am Elternprodukt selbst -> WooCommerce zeigte den
        // gesamten Vater als "ausverkauft", unabhängig vom Bestand der Kinder.
        if (!$istVariable) {
            $payload += $this->baueBestandsFelder((int)$artikel['artikel_id']);
            $payload += $this->baueLieferzeitFelder($client, (int)$artikel['artikel_id'], $shopId);
            $payload += $this->baueGrundpreisFelder($client, $shopId, (int)$artikel['artikel_id'], $preisErgebnis['regularPreis'], $preisErgebnis['salePreis']);
            $payload = $this->mergeMetaData($payload, $this->baueMindestabnahmeFelder((int)$artikel['artikel_id']));
        } else {
            // Explizit korrigieren statt nur weglassen: WooCommerce übernimmt bei
            // PUT-Updates weggelassene Felder unverändert -- ein Vater, der durch
            // den Bug oben schon fälschlich manage_stock=true/stock_quantity=0
            // hat, bliebe sonst dauerhaft "ausverkauft". Mit manage_stock=false
            // leitet WooCommerce die Verfügbarkeit korrekt aus den Variationen ab.
            $payload['manage_stock'] = false;
            $payload += $this->baueLieferzeitVaterFelder($client, (int)$artikel['artikel_id'], $shopId);
            // Grundpreis-Einheit + Bezugsmenge gehören bei Variable Products an
            // den Vater, siehe baueGrundpreisVaterFelder() -- die variationseigenen
            // Zahlen (Inhaltsmenge/Preis) kommen weiterhin pro Kind aus
            // baueGrundpreisFelder() (baueVariationPayload()).
            $payload += $this->baueGrundpreisVaterFelder($client, $shopId, (int)$artikel['artikel_id']);
        }

        // Konfigurationsartikel sind "auf Bestellung gefertigt" und führen nie eigenen
        // Lagerbestand (siehe artikel.keine_lagerbestandsfuehrung) -- baueBestandsFelder()
        // oben hätte reale (immer leere) Zahlen geliefert und WooCommerce hätte den Artikel
        // sofort als "ausverkauft" gezeigt, bevor überhaupt jemand konfigurieren kann. Hart
        // überschreiben statt nur weglassen (gleicher Grund wie beim manage_stock-Fix oben).
        if ($istKonfig) {
            $payload['manage_stock'] = false;
            $payload['stock_status'] = 'instock';
            unset($payload['stock_quantity']);
        }

        // Gutschein-Artikel (Artikeltyp GUTSCHEIN): virtuell (kein Versand), steuerfrei
        // (Mehrzweckgutschein -- USt erst bei Einlösung), immer verfügbar. Der Betrag wird
        // im Shop frei gewählt (WPCode-Snippet "MeaLana Gutschein", erkennt das Produkt
        // am Meta _mealana_gutschein_artikel) -- regular_price ist nur der Mindestbetrag
        // als "ab"-Anzeigepreis, der Warenkorb setzt den gewählten Betrag.
        if (!empty($artikel['ist_gutschein'])) {
            $mindest = (float)($this->repo->findSystemEinstellung('gutschein_mindestbetrag_shop') ?? 10);
            $payload['virtual']       = true;
            $payload['tax_status']    = 'none';
            $payload['manage_stock']  = false;
            $payload['stock_status']  = 'instock';
            $payload['regular_price'] = number_format($mindest, 2, '.', '');
            $payload['sale_price']    = '';
            unset($payload['stock_quantity']);
            $payload = $this->mergeMetaData($payload, [
                'meta_data' => [[
                    'key'   => '_mealana_gutschein_artikel',
                    'value' => json_encode(['mindestbetrag' => $mindest]),
                ]],
            ]);
        }

        // Workshop (Migration 276): virtuell (kein Versand), Dauer/Ort/Mitbringen fürs Plugin
        $ws = new WorkshopService();
        if ($ws->istWorkshopVater((int)$artikel['artikel_id'])) {
            $payload['virtual'] = true;
            $payload = $this->mergeMetaData($payload, $ws->shopMetaVater((int)$artikel['artikel_id']));
        }

        // Preis-Matrix fürs künftige Shop-Frontend -- IMMER als meta_data mitschicken, auch
        // leer wenn nicht (mehr) konfigurierbar: WooCommerce räumt nie mitgeschickte Felder
        // beim Abschalten nie von selbst auf, sonst bliebe eine tote Matrix im Shop stehen
        // (gleiche Lehre wie bei baueMindestabnahmeFelder()).
        $payload = $this->mergeMetaData($payload, $this->baueKonfiguratorFelder($artikel, $dimensionen, $shopId, $istKonfig));

        // Bilder: ALLE Bilder des Artikels als 'images'-Array (Plural!), in
        // Positions-Reihenfolge (Hauptbild zuerst). syncBilderFuerArtikel()
        // lief für diese Zeile bereits weiter oben in der Aufrufkette.
        $images = $this->sammleBildReferenzen((int)$artikel['artikel_id'], $shopId);
        if (!empty($images)) {
            $payload['images'] = $images;
        }

        // Download-Datei: syncDownloadFuerArtikel() lief für diese Zeile bereits
        // weiter oben in der Aufrufkette (lädt bei Bedarf in die WP-Mediathek
        // hoch) -- hier nur noch das bereits synchte Ergebnis auslesen und als
        // WooCommerce-Downloadable-Product-Feld eintragen.
        $downloadInfo = $this->repo->findDownloadInfo((int)$artikel['artikel_id']);
        if ($downloadInfo && $downloadInfo['ist_download']) {
            $payload['virtual'] = true;
            if (!empty($downloadInfo['download_dateiname'])) {
                $zuweisung = $this->repo->findDownloadShopZuweisung((int)$artikel['artikel_id'], $shopId);
                if ($zuweisung && $zuweisung['sync_status'] === 'synced' && !empty($zuweisung['external_media_url'])) {
                    $payload['downloadable'] = true;
                    $payload['downloads'] = [[
                        'name' => $downloadInfo['download_dateiname'],
                        'file' => $zuweisung['external_media_url'],
                    ]];
                    // NULL = folgt der globalen Vorbelegung aus den System-Einstellungen
                    // -- -1 bedeutet für WooCommerce "unbegrenzt".
                    $limit = $downloadInfo['download_limit'] ?? $this->repo->findDownloadLimitStandard();
                    $payload['download_limit'] = $limit !== null ? (int)$limit : -1;
                }
            }
        }

        // Google: EAN als GTIN (Woo-Feld seit 9.2) + SEO-Titel/-Beschreibung für Yoast
        $payload = $this->mergeMetaData($payload, $this->seoFelder((int)$artikel['artikel_id'], true));

        return $payload;
    }

    /**
     * Baut regular_price/sale_price für WooCommerce, SALE-Override/Aktionsmodul-bewusst
     * über PreisService::getEffektiverPreis() (bisher las der Sync direkt aus artikel_preise
     * und ignorierte beide Mechanismen komplett -- ein aktiver SALE-Override kam nie im Shop an).
     *
     * regular_price = Normalpreis (Standardpreis ohne Sale/Aktion; bis 2026-11-14: UVP). sale_price nur
     * wenn der Effektivpreis wegen eines aktiven SALE-Override/einer Aktion tatsächlich niedriger
     * als regular_price ist, sonst explizit '' -- WooCommerce lässt bei PUT-Updates einen früher
     * gesetzten sale_price sonst stehen, auch wenn die Aktion längst vorbei ist (gleiches
     * Muster wie schon bei manage_stock, siehe baueProduktPayload()).
     *
     * @return array{felder: array, preis: ?float} 'preis' ist der reine Effektivpreis (ohne UVP-Fallback),
     *         wird von baueGrundpreisFelder() für die €/100g-Berechnung gebraucht.
     */
    private function baueRegularUndSalePreis(int $artikelId): array
    {
        $preisInfo = $this->preisService->getEffektiverPreis($artikelId, $this->standardKgId);
        $preis     = $preisInfo['brutto_vk'];
        // regular_price = NORMALPREIS (Standardpreis ohne Sale/Aktion), nicht mehr die UVP (Fix 2026-11-14):
        // Mit regular = UVP verkaufte der Shop zum UVP statt zum ERP-Preis, sobald beide auseinanderliefen
        // (Fund: Weihnachtsanhänger VK 4,50, UVP noch 3,50 → Shop 3,50; nach Preiserhöhungen per
        // Massenaktion wäre es überall so). Streichpreis gibt es nur noch bei echtem Sale/Aktion.
        $normal    = in_array($preisInfo['quelle'], ['sale', 'aktion'], true)
            ? $this->repo->findNormalPreis($artikelId, $this->standardKgId)
            : $preis;
        $regularPreis = $normal ?? $preis;

        if ($regularPreis === null) {
            return ['felder' => [], 'preis' => $preis, 'regularPreis' => null, 'salePreis' => null];
        }

        $istRabattiert = in_array($preisInfo['quelle'], ['sale', 'aktion'], true)
            && $preis !== null && $preis < $regularPreis;

        return [
            'felder' => [
                'regular_price' => number_format($regularPreis, 2, '.', ''),
                'sale_price'    => $istRabattiert ? number_format($preis, 2, '.', '') : '',
            ],
            'preis'        => $preis,
            'regularPreis' => $regularPreis,
            'salePreis'    => $istRabattiert ? $preis : null,
        ];
    }

    /** WC-Bild-Referenzen (nur bereits erfolgreich synced) eines Artikels, in Positions-Reihenfolge. */
    private function sammleBildReferenzen(int $artikelId, int $shopId): array
    {
        $referenzen = [];
        foreach ($this->bilderRepo->findByArtikelId($artikelId) as $bild) {
            $zuweisung = $this->repo->findBildShopZuweisung((int)$bild['id'], $shopId);
            if ($zuweisung && $zuweisung['external_id']) {
                $referenzen[] = ['id' => (int)$zuweisung['external_id']];
            }
        }
        return $referenzen;
    }

    /** Payload für eine WooCommerce-Variation (= unser Kind-Artikel). */
    private function baueVariationPayload(WooCommerceClient $client, array $kind, int $shopId, int $vaterId): array
    {
        $preisErgebnis = $this->baueRegularUndSalePreis((int)$kind['artikel_id']);

        // Explizit setzen, nicht weglassen: diese Methode wird nur aus der
        // normalen Fälligkeits-Schleife heraus aufgerufen, die zwingend
        // ash.aktiv=1 voraussetzt -- jede Variation, die hier ankommt, SOLL
        // sichtbar sein. Ohne das explizite 'publish' würde eine Variation,
        // die vorher über findKuerzlichDeaktivierte() auf 'draft' gesetzt
        // wurde, bei der Reaktivierung für immer im Entwurf hängen bleiben
        // (WooCommerce lässt bei PUT ohne 'status'-Feld den Status unverändert
        // -- Fund 06.08.2026, direkt bevor er in Produktion aufgefallen wäre).
        $payload = ['sku' => $kind['artikelnummer'], 'status' => 'publish'];
        $payload += $preisErgebnis['felder'];
        $payload += $this->steuerFelder($client, $shopId, (int)$kind['artikel_id']);

        // Bei Variationen heißt das Feld 'option' (Singular, ein fester Wert) --
        // beim Eltern-Payload oben ist es 'options' (Plural, alle möglichen Werte).
        //
        // Ein Kind referenziert seine Werte immer über die ROHE Achse (z.B.
        // "Mix"), das WooCommerce-Attribut läuft aber ggf. unter der
        // DIMENSIONS-achse_id (z.B. der gemeinsamen Gruppenachse "Farbe") --
        // achseZuDimensionMap() löst das auf. Ohne diese Auflösung würde für
        // "Mix"/"Uni" je ein eigenes (nicht existierendes) Attribut gesucht,
        // und der 'option'-Text hätte nicht den Suffix, den der zugehörige
        // Term beim Anlegen (syncWerteFuerDimension()) bekommen hat.
        //
        // findKombinationFuerKind() liefert ALLE Achse-Werte des Kindes, auch
        // Freitext-Achsen (z.B. "Wunschtext") -- die sind aber laut Design
        // bewusst NIE ein WooCommerce-Attribut (findAchsenFuerArtikel() filtert
        // sie schon vorher raus, siehe holeDimensionenFuerVater()/$achseZuDimension).
        // Ohne diesen Filter hier würde für eine Freitext-Achse eine nie
        // synchte achse_id nachgeschlagen (findAchseShopZuweisung() liefert
        // dann `false`) -- ein kaputtes {id:0}-Attribut ginge an WooCommerce
        // raus, plus eine PHP-Warnung beim Array-Zugriff auf `false`.
        $achseZuDimension = $this->baueAchseZuDimensionMap($this->holeDimensionenFuerVater($vaterId));
        $kombination = array_filter(
            $this->repo->findKombinationFuerKind((int)$kind['artikel_id']),
            fn(array $wert) => isset($achseZuDimension[(int)$wert['achse_id']])
        );
        $payload['attributes'] = array_map(function (array $wert) use ($shopId, $achseZuDimension) {
            $info = $achseZuDimension[(int)$wert['achse_id']];
            $achseZuweisung = $this->repo->findAchseShopZuweisung($info['dimension_achse_id'], $shopId);
            $option = $wert['wert'] . (!empty($info['suffix']) ? ' ' . $info['suffix'] : '');
            return [
                'id'     => (int)$achseZuweisung['externe_attribut_id'],
                'option' => $option,
            ];
        }, $kombination);

        // Bei Variationen heißt das Bild-Feld 'image' (Singular, EIN Bild) --
        // beim Eltern-Payload ist es 'images' (Plural, ganze Galerie). Nur das
        // Hauptbild (Position 0, erstes Element -- BilderRepository sortiert
        // bereits danach) ergibt hier Sinn, WooCommerce zeigt pro Variation
        // ohnehin nur ein einziges Bild.
        $bilder = $this->sammleBildReferenzen((int)$kind['artikel_id'], $shopId);
        if (!empty($bilder)) {
            $payload['image'] = $bilder[0];
        }

        // Jedes Kind ist ein eigener artikel-Datensatz mit eigenem Bestand --
        // hat_eigenen_lagerstand (Kind bucht auf Vater-Bestand) ist zwar in
        // der DB vorgesehen, aber nirgends im System tatsächlich verdrahtet
        // (siehe project_shop_sync.md), darum hier bewusst nicht extra beachtet.
        $payload += $this->baueBestandsFelder((int)$kind['artikel_id']);
        $payload += $this->baueLieferzeitFelder($client, (int)$kind['artikel_id'], $shopId);
        $payload += $this->baueGrundpreisFelder($client, $shopId, (int)$kind['artikel_id'], $preisErgebnis['regularPreis'], $preisErgebnis['salePreis']);
        $payload = $this->mergeMetaData($payload, $this->baueMindestabnahmeFelder((int)$kind['artikel_id']));
        // Workshop-Termin: virtuell + Termin/Ort/Buchungsschluss fürs Plugin
        $wsMeta = (new WorkshopService())->shopMetaTermin((int)$kind['artikel_id']);
        if ($wsMeta) {
            $payload['virtual'] = true;
            $payload = $this->mergeMetaData($payload, $wsMeta);
        }
        // Variation: nur GTIN (Yoast-Felder gibt es nur am Produkt)
        $payload += $this->seoFelder((int)$kind['artikel_id'], false);

        return $payload;
    }

    /**
     * Bestandsfelder für ein WooCommerce-Produkt/eine Variation. 
     * Wenn Artikel hat_lagerstand = 0 (nur Artikeltyp DOWNLOAD) hat wird manage_stock => false und stock_status => 'instock' gesetzt 
     * -- Artikel bleibt dann einfach immer kaufbar und wird als verfügbar angezeigt.
     */
    /**
     * Germanized-Lieferzeit (Migration 282, LieferzeitService): lagernd → Text des Kanals („2–4 Werktage“),
     * nicht lagernd → Lieferant + Bearbeitung / Standard / manuell. Ausverkauft ohne Überverkauf bekommt
     * trotzdem die Nachbestell-Lieferzeit (Connector 1.15.1 schaltet „bei nicht auf Lager ausblenden“ ein) –
     * so bleibt kein alter Wert stehen. Workshops/Downloads: nichts.
     * Germanized nimmt nur die Begriffs-ID → Connector POST lieferzeiten legt den Begriff an (Cache je Lauf).
     * Alter Connector ohne diese Route: Lieferzeit wird in diesem Lauf einfach weggelassen.
     */
    private function baueLieferzeitFelder(WooCommerceClient $client, int $artikelId, int $shopId): array
    {
        if ((new WorkshopService())->shopBestand($artikelId) !== null) return [];   // Workshop-Termin: keine Lieferung
        $lz = (new LieferzeitService())->ermittle($artikelId, $shopId);
        return $this->lieferzeitFeld($client, $shopId, $lz['text'] ?? $lz['nachbestellt']);
    }

    /**
     * Variables Produkt (Vater): Germanized zeigt die Lieferzeit des Vaters, bis eine Farbe gewählt ist, und
     * tauscht sie dann gegen die der Variante – ohne Wert am Vater fehlt der Platz dafür ganz (Test 2026-12-09).
     */
    private function baueLieferzeitVaterFelder(WooCommerceClient $client, int $artikelId, int $shopId): array
    {
        $lz = (new LieferzeitService())->ermittle($artikelId, $shopId, true);
        return $this->lieferzeitFeld($client, $shopId, $lz['text']);
    }

    private function lieferzeitFeld(WooCommerceClient $client, int $shopId, ?string $text): array
    {
        if (!$text) return [];
        if (($this->lieferzeitIds[$shopId] ?? null) === false) return [];   // Connector kann es nicht
        if (!isset($this->lieferzeitIds[$shopId][$text])) {
            try {
                $antwort = $client->connector('POST', 'lieferzeiten', ['namen' => [$text]]);
                $this->lieferzeitIds[$shopId] = ($this->lieferzeitIds[$shopId] ?? []) + (array)($antwort['ids'] ?? []);
            } catch (Throwable $e) {
                $this->lieferzeitIds[$shopId] = false;   // still: „Verbindung testen“ meldet den veralteten Connector
                return [];
            }
        }
        $id = $this->lieferzeitIds[$shopId][$text] ?? null;
        return $id ? ['delivery_time' => ['id' => (int)$id]] : [];
    }

    private function baueBestandsFelder(int $artikelId): array
    {
        // Workshop-Termin (Migration 276): Bestand = freie Plätze, nach Buchungsschluss 0
        $wsFrei = (new WorkshopService())->shopBestand($artikelId);
        if ($wsFrei !== null) {
            return ['manage_stock' => true, 'stock_quantity' => $wsFrei, 'backorders' => 'no'];
        }

        $info = $this->repo->findBestandInfo($artikelId);
        if (!$info['hat_lagerstand']) {
            return [
                'manage_stock' => false,
                'stock_status' => 'instock',
            ];
        }

        $verfuegbar = max(0, (int)$info['gesamtbestand'] - (int)$info['reserviert']);

        return [
            'manage_stock' => true,
            'stock_quantity' => $verfuegbar,
            'backorders' => $info['ueberverkauf_erlaubt'] ? 'notify' : 'no',
        ];
    }

    /**
     * Grundpreis-Felder für das native WooCommerce/Germanized-"Grundpreis"-Feature
     * ("Preisauszeichnung"-Panel: Einheit/Produkteinheiten/Grundpreiseinheiten).
     * ERP berechnet den Grundpreis längst selbst (siehe project_preise.md) --
     * statt für Germanized PRO ("automatische Berechnung") zu zahlen, wird der
     * fertige Wert direkt gepusht (`price_auto` bleibt false).
     *
     * Gleiche Formel wie die Anzeige in artikel/detail.php: effektiver VK ÷
     * inhalt_menge × grundpreis_bezugsmenge. Nutzt bewusst denselben $preis, der
     * auch für regular_price verwendet wird (nicht artikel.brutto_vk direkt) --
     * Grundpreis und tatsächlich angezeigter VK müssen im Shop immer
     * zueinander passen (gesetzliche Pflicht AT/DE).
     *
     * Leeres Array wenn `grundpreis_anzeigen` aus ist, kein Preis vorhanden ist,
     * Inhalt/Bezugsmenge fehlen, oder die Einheit auf dem Shop nicht bekannt ist
     * (WooCommerce hat eine feste, vorinstallierte Einheitenliste -- g/kg/m/l/...
     * decken den yarn/Zubehör-Fall ab, ein exotischer freier Text würde einfach
     * nichts finden statt einen Fehler zu werfen).
     *
     * Germanized kennt zwei getrennte Grundpreis-Felder im "Preisauszeichnung"-Panel
     * (Regulärer Grundpreis / Angebotsgrundpreis), analog zu regular_price/sale_price
     * beim eigentlichen VK. Bisher wurde hier nur EIN Wert (der bereits reduzierte
     * Effektivpreis) in `price`+`price_regular` gesteckt -- im Nicht-Sale-Fall sah
     * das zufällig richtig aus (Effektivpreis = Regulärpreis), sobald aber eine
     * Aktion lief, landete der REDUZIERTE Grundpreis im "Regulär"-Feld (wurde als
     * durchgestrichener Referenzwert angezeigt) und das "Angebot"-Feld (price_sale)
     * blieb leer -- kein reduzierter Grundpreis sichtbar, nur der (falsche) alte
     * durchgestrichen (echter Fund 2026-08-12, Barbaras Kid-Silk-Produktseite).
     */
    private function baueGrundpreisFelder(WooCommerceClient $client, int $shopId, int $artikelId, ?float $regularPreis, ?float $salePreis): array
    {
        if ($regularPreis === null) {
            return [];
        }
        $basis = $this->ermittleGrundpreisBasis($client, $shopId, $artikelId);
        if ($basis === null) {
            return [];
        }
        [$g, $einheitId] = $basis;

        $faktor = (float)$g['grundpreis_bezugsmenge'] / (float)$g['inhalt_menge'];
        $grundpreisRegular = round($regularPreis * $faktor, 2);
        $grundpreisSale    = $salePreis !== null ? round($salePreis * $faktor, 2) : null;

        return [
            'unit' => ['id' => $einheitId],
            'unit_price' => [
                'base'          => $this->formatGrundpreisMenge((float)$g['grundpreis_bezugsmenge']),
                'product'       => $this->formatGrundpreisMenge((float)$g['inhalt_menge']),
                'price_auto'    => false,
                'price'         => number_format($grundpreisSale ?? $grundpreisRegular, 2, '.', ''),
                'price_regular' => number_format($grundpreisRegular, 2, '.', ''),
                'price_sale'    => $grundpreisSale !== null ? number_format($grundpreisSale, 2, '.', '') : '',
            ],
        ];
    }

    private function formatGrundpreisMenge(float $n): string
    {
        return rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.');
    }

    /**
     * Mindestabnahme/Abnahmeintervall als Custom-Meta-Felder (WooCommerce/Germanized haben dafür
     * kein natives Feld -- ein WordPress-Snippet liest diese beiden Meta-Keys und steuert damit
     * Mengenfeld-Step/Min sowie die Warenkorb-Validierung, siehe project_meterware_mindestabnahme.md).
     * Nur relevant bei artikeltyp_teilbar=1 (aktuell nur METERWARE) -- bei allen anderen Typen
     * ergibt eine Mindestabnahme/Intervall unterhalb von 1 Stück ohnehin keinen Sinn.
     *
     * Einheiten-Umrechnung (Fund 2026-08-26, Jackys Testartikel BEL-P2400): Mindestabnahme/
     * Abnahmeintervall werden im Artikel-Formular in der physischen Inhalt-Einheit eingegeben
     * (z.B. Meter, analog zur Grundpreis-Bezugsmenge) -- WooCommerces Mengenfeld/Warenkorb zählt
     * aber immer in "Stück" (1 Stück = inhalt_menge, z.B. 0,01m bei einem Artikel der pro
     * Zentimeter verkauft wird). Ohne Umrechnung würde ein eingegebenes "0,02m Mindestabnahme"
     * als "0,02 Stück" an WooCommerce gehen -- sinnlos. Division durch inhalt_menge macht daraus
     * die korrekte Stückzahl (hier: 2 Stück = 2cm).
     *
     * Sendet bei 'deaktiviert' UND fehlendem/leerem Wert explizit einen leeren String statt das
     * Feld einfach wegzulassen -- meta_data-Keys, die nicht im Request stehen, bleiben in
     * WooCommerce unverändert stehen (anders als bei den direkten Kern-Feldern wie manage_stock,
     * aber mit demselben Grundproblem: ein vorher aktiver Wert würde sonst dauerhaft hängen
     * bleiben, siehe die analogen Funde bei baueBestandsFelder()/baueVariationPayload()).
     */
    private function baueMindestabnahmeFelder(int $artikelId): array
    {
        $m = $this->repo->findMindestabnahmeFelder($artikelId);
        if (!$m || !$m['artikeltyp_teilbar'] || (float)$m['inhalt_menge'] <= 0) {
            return [];
        }

        $mindestabnahme = null;
        $abnahmeintervall = null;
        if ($m['mindestabnahme_modus'] === 'eigene_werte') {
            $mindestabnahme   = $m['mindestabnahme'];
            $abnahmeintervall = $m['abnahmeintervall'];
        } elseif ($m['mindestabnahme_modus'] === 'erbt_typ') {
            $mindestabnahme   = $m['mindestabnahme_default'];
            $abnahmeintervall = $m['abnahmeintervall_default'];
        }
        // 'deaktiviert' -> beide bleiben null, werden unten als Leerstring gesendet

        $mindestabnahme = ($mindestabnahme !== null && (float)$mindestabnahme > 0) ? (float)$mindestabnahme : null;
        $abnahmeintervall = ($abnahmeintervall !== null && (float)$abnahmeintervall > 0)
            ? (float)$abnahmeintervall
            : $mindestabnahme;

        // Physische Menge (z.B. Meter) -> WooCommerce-Stückzahl.
        $inhaltMenge = (float)$m['inhalt_menge'];
        $mindestabnahmeStueck   = $mindestabnahme !== null ? $mindestabnahme / $inhaltMenge : null;
        $abnahmeintervallStueck = $abnahmeintervall !== null ? $abnahmeintervall / $inhaltMenge : null;

        // Anzeige-Werte für den Kundenhinweis ("Bitte beachten Sie die Mindestabnahme von X cm.") --
        // bewusst GETRENNT von der Stückzahl oben: inhalt_menge variiert von Artikel zu Artikel
        // (mal 0,01m = 1cm/Stück, mal z.B. 0,05m = 5cm/Stück), die reine Stückzahl im Mengenfeld
        // wäre für den Kunden also nicht immer als "cm" lesbar. Einheit + Umrechnungsfaktor
        // (wie viel EIN Stück in der Anzeige-Einheit ist) werden deshalb serverseitig einmal fix
        // bestimmt und als eigene Meta-Felder mitgeschickt -- das Snippet muss nichts raten.
        [$anzeigeEinheit, $anzeigeFaktor] = $this->ermittleAnzeigeEinheit($m['inhalt_einheit'] ?? '', $inhaltMenge);
        $jeStueckAnzeige = $inhaltMenge * $anzeigeFaktor;
        $mindestabnahmeAnzeige   = $mindestabnahme !== null ? $mindestabnahme * $anzeigeFaktor : null;
        $abnahmeintervallAnzeige = $abnahmeintervall !== null ? $abnahmeintervall * $anzeigeFaktor : null;

        return [
            'meta_data' => [
                ['key' => '_mealana_mindestabnahme', 'value' => $mindestabnahmeStueck !== null ? $this->formatGrundpreisMenge($mindestabnahmeStueck) : ''],
                ['key' => '_mealana_abnahmeintervall', 'value' => $abnahmeintervallStueck !== null ? $this->formatGrundpreisMenge($abnahmeintervallStueck) : ''],
                ['key' => '_mealana_mindestabnahme_anzeige', 'value' => $mindestabnahmeAnzeige !== null ? $this->formatGrundpreisMenge($mindestabnahmeAnzeige) : ''],
                ['key' => '_mealana_abnahmeintervall_anzeige', 'value' => $abnahmeintervallAnzeige !== null ? $this->formatGrundpreisMenge($abnahmeintervallAnzeige) : ''],
                ['key' => '_mealana_je_stueck_anzeige', 'value' => $mindestabnahme !== null ? $this->formatGrundpreisMenge($jeStueckAnzeige) : ''],
                ['key' => '_mealana_anzeige_einheit', 'value' => $mindestabnahme !== null ? $anzeigeEinheit : ''],
            ],
        ];
    }

    /**
     * Führt meta_data-Arrays zweier Payload-Fragmente ECHT zusammen. PHPs `+=` auf Arrays
     * überschreibt keine bereits vorhandenen Top-Level-Keys -- funktionierte bisher nur, weil
     * baueMindestabnahmeFelder() der einzige meta_data-Produzent war. Sobald ein zweiter
     * Produzent (z.B. baueKonfiguratorFelder()) im selben Payload landet, würde `+=` dessen
     * meta_data stillschweigend verschlucken. Alle Stellen mit mehr als einem meta_data-
     * Produzenten müssen darum über diesen Helfer laufen statt über `+=`.
     */
    /**
     * Google-/SEO-Felder (2026-11-15): global_unique_id = EAN (leer = keine/doppelte EAN, ERP ist führend);
     * Yoast-Titel/-Beschreibung nur, wenn im ERP (Reiter SEO) gefüllt — sonst bleibt, was Yoast selbst hat.
     */
    private function seoFelder(int $artikelId, bool $mitYoast): array
    {
        $seo = $this->repo->findSeoDaten($artikelId);
        $felder = ['global_unique_id' => $seo['gtin'] ?? ''];
        if ($mitYoast) {
            $meta = [];
            if ($seo['meta_titel'] !== '')       $meta[] = ['key' => '_yoast_wpseo_title',    'value' => $seo['meta_titel']];
            if ($seo['meta_description'] !== '') $meta[] = ['key' => '_yoast_wpseo_metadesc', 'value' => $seo['meta_description']];
            if ($meta) $felder['meta_data'] = $meta;
        }
        return $felder;
    }

    /** Alt-Text eines Bildes: eigener aus dem ERP, sonst der Artikelname (Bildersuche, Barrierefreiheit) */
    private function altText(array $bild, int $artikelId): string
    {
        $alt = trim((string)($bild['alt_text'] ?? ''));
        return $alt !== '' ? $alt : $this->repo->findSeoDaten($artikelId)['alt'];
    }

    private function mergeMetaData(array $payload, array $neu): array
    {
        $payload['meta_data'] = array_merge($payload['meta_data'] ?? [], $neu['meta_data'] ?? []);
        unset($neu['meta_data']);
        return $payload + $neu;
    }

    /**
     * Preis-Matrix + Achsen-Struktur für das künftige, selbstgebaute WordPress-Konfigurator-
     * Frontend (eigenes Vorhaben, nicht Teil dieses Sync-Codes) -- als meta_data-JSON am
     * Produkt, damit das Frontend den Preis live im Browser berechnen kann, OHNE das ERP dafür
     * live anzufragen (das hat bewusst keinen öffentlichen Endpunkt, siehe project_shop_sync).
     *
     * IMMER aufgerufen, auch für nicht-konfigurierbare Artikel (liefert dann eine leere Matrix)
     * -- siehe Aufrufstelle für die Begründung (WooCommerce räumt nie gesendete Felder nicht auf).
     */
    private function baueKonfiguratorFelder(array $artikel, array $dimensionen, int $shopId, bool $istKonfig): array
    {
        $matrix = '';
        if ($istKonfig && !empty($dimensionen)) {
            $daten  = $this->konfiguratorService->bauePreisMatrix((int)$artikel['artikel_id'], $shopId, $this->standardKgId);
            $matrix = json_encode($daten, JSON_UNESCAPED_UNICODE);
        }
        return ['meta_data' => [
            ['key' => '_mealana_konfigurator',         'value' => $matrix],
            ['key' => '_mealana_konfigurator_version', 'value' => $matrix !== '' ? '1' : ''],
        ]];
    }

    /**
     * Wählt eine für Kunden lesbare Anzeige-Einheit + Umrechnungsfaktor (bezogen auf die
     * Inhalt-Einheit des Artikels). Meter unter 1 werden als Zentimeter angezeigt (0,02m -> "2 cm"
     * statt "0,02 m", übliche Konvention für kurze Längen) -- alle anderen Einheiten (inkl. Meter
     * ab 1) bleiben unverändert, da es dafür keine ebenso etablierte Alltags-Konvention gibt.
     *
     * @return array{0:string,1:float} [Anzeige-Einheit, Faktor Inhalt-Einheit -> Anzeige-Einheit]
     */
    private function ermittleAnzeigeEinheit(string $inhaltEinheit, float $inhaltMenge): array
    {
        if (mb_strtolower($inhaltEinheit) === 'm' && $inhaltMenge < 1) {
            return ['cm', 100.0];
        }
        return [$inhaltEinheit, 1.0];
    }

    /**
     * Grundpreis-Felder am ELTERNPRODUKT eines Variable Products: `unit`
     * (welche Einheit, z.B. Gramm) UND `unit_price.base` (die Bezugsmenge,
     * z.B. 100) -- NICHT `product`/`price` (die sind pro Variation
     * unterschiedlich, kommen weiterhin aus baueGrundpreisFelder() pro Kind).
     *
     * Zwei per Live-Test entdeckte, nirgends dokumentierte Eigenheiten von
     * WooCommerce/Germanized (2026-08-04, Auslöser: SCHEEPJES UNITY zeigte
     * trotz augenscheinlich korrekter Daten keinen Grundpreis):
     * 1. `unit` wird nur am Elternprodukt akzeptiert -- ein PUT direkt an eine
     *    Variation liefert 200 OK, ein GET danach zeigt aber `unit: null`,
     *    komplett stillschweigend verworfen, kein Fehler.
     * 2. `unit_price.base` (die Bezugsmenge) verhält sich GENAUSO -- auch das
     *    wird an einer Variation über die REST-API stillschweigend verworfen,
     *    obwohl `unit_price.product`/`price`/`price_regular` an derselben
     *    Variation ganz normal funktionieren. Erst beim Vergleich mit Carosello
     *    (einem NIE über unseren Sync gelaufenen, manuell in WordPress
     *    eingetragenen Artikel, der korrekt anzeigt) fiel auf, dass dort auch
     *    am Vater `unit_price.base` gesetzt ist -- der erste Fix (nur `unit`)
     *    war deshalb unvollständig, `base` fehlte an beiden Stellen (weder
     *    Vater noch Variation hatten einen Wert).
     *
     * `baueProduktPayload()` hat den Vater bei Variable Products bisher
     * komplett übersprungen (gleiches `empty($dimensionen)`-Gate wie beim
     * Bestand) -- dadurch bekamen beide Felder nie eine Chance, gesetzt zu
     * werden, egal wie oft synct wurde. Live verifiziert: beide Felder sitzen
     * am Vater sofort nach dem PUT korrekt, an der Variation bleiben sie
     * dagegen dauerhaft leer/`null`.
     *
     * `product`/`price`/`price_regular` waren hier bewusst ausgespart (sind
     * ja pro Kind unterschiedlich) -- das lässt sie am Elternprodukt aber
     * dauerhaft leer/0,00. Auf der Einzelproduktseite fällt das nicht auf
     * (dort übernimmt die gewählte Variation ihren eigenen Wert), aber jede
     * Grid-/Widget-Ansicht (z.B. "Sonderangebote"-Shortcode), die nur das
     * Elternprodukt zeigt, zeigt dann "0,00 € / 100g" -- selbst wenn alle
     * Kinder denselben Preis haben (echter Fund 2026-08-12, Barbaras
     * Sonderangebote-Widget). Fix: güsntigster Kind-Preis (analog zur
     * "ab X €"-Konvention, mit der WooCommerce selbst die Preisspanne
     * anzeigt) als Grundpreis am Vater mitschreiben.
     */
    private function baueGrundpreisVaterFelder(WooCommerceClient $client, int $shopId, int $artikelId): array
    {
        $basis = $this->ermittleGrundpreisBasis($client, $shopId, $artikelId);
        if ($basis === null) {
            return [];
        }
        [$g, $einheitId] = $basis;

        $felder = [
            'unit' => ['id' => $einheitId],
            'unit_price' => ['base' => $this->formatGrundpreisMenge((float)$g['grundpreis_bezugsmenge'])],
        ];

        $guenstigsterPreis = null;
        foreach ($this->repo->findAktiveKinderIds($artikelId) as $kindId) {
            $preis = $this->preisService->getEffektiverPreis($kindId, $this->standardKgId)['brutto_vk'];
            if ($preis !== null && ($guenstigsterPreis === null || $preis < $guenstigsterPreis)) {
                $guenstigsterPreis = $preis;
            }
        }

        if ($guenstigsterPreis !== null) {
            $grundpreis = round($guenstigsterPreis / (float)$g['inhalt_menge'] * (float)$g['grundpreis_bezugsmenge'], 2);
            $felder['unit_price']['product']       = $this->formatGrundpreisMenge((float)$g['inhalt_menge']);
            $felder['unit_price']['price_auto']    = false;
            $felder['unit_price']['price']         = number_format($grundpreis, 2, '.', '');
            $felder['unit_price']['price_regular'] = number_format($grundpreis, 2, '.', '');
        }

        return $felder;
    }

    /**
     * Gemeinsame Eligibilitäts-Prüfung für baueGrundpreisFelder() (Standalone-
     * Artikel + jede Kind-Variation) UND baueGrundpreisEinheitFeld() (Vater bei
     * Variable Products) -- ein Ort für die Regeln, wann überhaupt ein
     * Grundpreis gezeigt werden soll/kann.
     *
     * @return null|array{0:array,1:int} [Grundpreis-Felder-Zeile, WC-Einheiten-ID] oder null
     */
    private function ermittleGrundpreisBasis(WooCommerceClient $client, int $shopId, int $artikelId): ?array
    {
        $g = $this->repo->findGrundpreisFelder($artikelId);
        if (
            !$g || !$g['grundpreis_anzeigen']
            || (float)$g['inhalt_menge'] <= 0 || (float)$g['grundpreis_bezugsmenge'] <= 0
            || empty($g['inhalt_einheit'])
        ) {
            return null;
        }

        // AT-Preisauszeichnungsgesetz + Grundpreisauszeichnungsverordnung: für Wolle/Garn/Zwirn
        // ist die gesetzliche Bezugsmenge 1kg, NICHT 100g (die 100g-Ausnahme gilt nur für
        // bestimmte Lebensmittel). Betrifft nur artikeltyp GARN -- andere g-Artikel (z.B. Ovis-
        // Seifen/Haarshampoo unter STANDARD) bleiben bewusst auf ihrer gespeicherten Bezugsmenge,
        // für die gilt die 1kg-Sonderregel nicht. Ignoriert bewusst die gespeicherte
        // grundpreis_bezugsmenge für GARN (rechnet immer fix gegen 1000g) -- damit ist die
        // gesetzliche Basis nicht von einem historisch falsch gepflegten Wert abhängig.
        if ($g['artikeltyp_code'] === 'GARN' && mb_strtolower($g['inhalt_einheit']) === 'g') {
            $g['inhalt_einheit'] = 'kg';
            $g['inhalt_menge'] = (float)$g['inhalt_menge'] / 1000;
            $g['grundpreis_bezugsmenge'] = 1;
        }

        $einheitId = $this->findeEinheitId($client, $shopId, $g['inhalt_einheit']);
        if ($einheitId === null) {
            return null;
        }

        return [$g, $einheitId];
    }

    /**
     * WC-Einheiten-ID (g/kg/m/l/...) per Slug -- feste, vorinstallierte Liste,
     * kein "erst nachsehen, dann anlegen" wie bei Attributen nötig. Pro
     * Shop-Durchlauf nur einmal abgefragt (siehe $einheitenCache), nicht pro Artikel.
     */
    private function findeEinheitId(WooCommerceClient $client, int $shopId, string $einheit): ?int
    {
        if (!isset($this->einheitenCache[$shopId])) {
            $map = [];
            foreach ($client->listeEinheiten() as $u) {
                $map[mb_strtolower($u['slug'])] = (int)$u['id'];
            }
            $this->einheitenCache[$shopId] = $map;
        }
        return $this->einheitenCache[$shopId][mb_strtolower($einheit)] ?? null;
    }

    /**
     * Stellt sicher, dass alle Achsen eines Vater-Artikels (+ ihre Werte) als
     * globales WooCommerce-Attribut (+ Terms) existieren. "Erst nachsehen, dann
     * anlegen" statt Try/Catch auf einen Duplikat-Fehler, weil WooCommerce bei
     * einem doppelten Attribut-Namen anders als bei Terms KEINE ID des bereits
     * bestehenden Attributs zurückliefert (siehe WooCommerceClient::listeAttribute()).
     * Läuft für JEDEN fälligen Artikel (Vater wie Kind), ist aber pro Achse/Wert
     * durch die lokale Zuweisungstabelle idempotent -- nur beim allerersten Mal
     * wird tatsächlich mit der WooCommerce-API gesprochen.
     *
     * Arbeitet auf "Dimensionen" statt rohen Achsen (siehe holeDimensionenFuerVater()):
     * Sub-Achsen wie "Mix"/"Uni" unter einer nicht zugewiesenen Gruppenachse
     * "Farbe" werden zu EINEM WooCommerce-Attribut zusammengefasst statt zwei
     * unabhängige daraus zu machen -- sonst könnte der Shop Kombinationen aus
     * beiden anbieten, die es nie geben kann (echter Bug, 2026-07-29, siehe
     * project_shop_sync.md).
     */
    private function syncAchsenFuerVater(WooCommerceClient $client, int $vaterId, int $shopId): void
    {
        foreach ($this->holeDimensionenFuerVater($vaterId) as $dimension) {
            $achseId = (int)$dimension['achse_id'];
            $zuweisung = $this->repo->findAchseShopZuweisung($achseId, $shopId);

            if ($zuweisung && $zuweisung['externe_attribut_id']) {
                $attributId = (int)$zuweisung['externe_attribut_id'];
            } else {
                $attributId = $this->findeOderErstelleAttribut($client, $dimension['name']);
                $this->repo->upsertAchseZuweisung($achseId, $shopId, (string)$attributId);
            }

            $this->syncWerteFuerDimension($client, $dimension, $attributId, $shopId);
        }
    }

    /**
     * Achsen-Dimensionen eines Vater-Artikels, gecacht pro Sync-Lauf (mehrfach
     * gebraucht: einmal hier, einmal pro Kind in baueVariationPayload()).
     * Nutzt VariantenService::baueAchsenDimensionen() -- dieselbe Regel wie im
     * VarKombi-Generator (artikel/detail.php), damit beide niemals auseinanderlaufen.
     */
    private function holeDimensionenFuerVater(int $vaterId): array
    {
        if (!isset($this->dimensionenCache[$vaterId])) {
            $achsen = $this->repo->findAchsenFuerArtikel($vaterId);
            $werte  = $this->repo->findAlleWerteFuerVater($vaterId);
            $achseNamenById = array_column($this->achsenRepo->findAll(), 'name', 'id');
            $this->dimensionenCache[$vaterId] = $this->variantenService->baueAchsenDimensionen($achsen, $werte, $achseNamenById);
        }
        return $this->dimensionenCache[$vaterId];
    }

    /**
     * Flacher Lookup rohe achse_id -> [dimension_achse_id, suffix], abgeleitet
     * aus den Dimensionen. Wird gebraucht, weil ein Kind seine eigenen Werte
     * immer über die ROHE achse_id referenziert (z.B. "Mix"), das WooCommerce-
     * Attribut aber unter der DIMENSIONS-achse_id läuft (z.B. "Farbe" bzw. bei
     * nicht zugewiesenem Parent dessen id) -- siehe baueVariationPayload().
     *
     * @return array<int,array{dimension_achse_id:int,suffix:?string}>
     */
    private function baueAchseZuDimensionMap(array $dimensionen): array
    {
        $map = [];
        foreach ($dimensionen as $dimension) {
            foreach ($dimension['werte'] as $wert) {
                $map[(int)$wert['achse_id']] = [
                    'dimension_achse_id' => (int)$dimension['achse_id'],
                    'suffix' => $wert['achse_suffix'] ?? null,
                ];
            }
        }
        return $map;
    }

    /**
     * Alle Terms eines Attributs (z.B. "Farbe"), gecacht pro Sync-Lauf --
     * siehe $attributTermsCache. listeAttributTerms() selbst paginiert schon
     * intern über alle Seiten (100/Seite), das hier verhindert nur, dass
     * dieselbe komplette Liste für jeden Vater in diesem Lauf neu geholt wird.
     *
     * @return array<string,int> kleingeschriebener Term-Name => externe_term_id
     */
    private function holeAttributTerms(WooCommerceClient $client, int $attributId): array
    {
        if (!isset($this->attributTermsCache[$attributId])) {
            $terms = [];
            foreach ($client->listeAttributTerms($attributId) as $wcTerm) {
                // WordPress liefert "&" als "&amp;" -- sonst würde so ein Wert nie wiedergefunden
                $terms[mb_strtolower(html_entity_decode($wcTerm['name'], ENT_QUOTES, 'UTF-8'))] = (int)$wcTerm['id'];
            }
            $this->attributTermsCache[$attributId] = $terms;
        }
        return $this->attributTermsCache[$attributId];
    }

    /**
     * Merkmale eines Vater-/Einzelartikels als globale WooCommerce-Attribute (variation=false).
     * Ein Attribut je Merkmal (gleicher Name wie im ERP, z.B. „Garngruppe“), ein Term je Wert.
     * - Heißt eine Varianten-Achse genauso (z.B. „Nadelstärke“ bei Nadeln), teilen sich beide das
     *   Woo-Attribut (ein Filter für Garn + Nadeln); hat der Artikel es schon über die Achse, wird das
     *   Merkmal übersprungen (Woo erlaubt jedes Attribut nur einmal je Produkt).
     * - Automatisch abgeleitete Bereiche (MERKMALE_NUR_FILTER) sind nur Filter, nicht sichtbar.
     * - Terms mit Symbol (Pflege, Auszeichnung) bekommen das Symbol als Slug -- das Connector-Plugin
     *   erkennt daran, welches Pflegesymbol/Badge es zeichnet.
     *
     * @param array $vorhanden schon gebaute Attribute (Achsen, Hersteller) dieses Produkts
     */
    private function baueMerkmalAttribute(WooCommerceClient $client, int $artikelId, int $shopId, array $vorhanden): array
    {
        $zeilen = $this->repo->findMerkmaleFuerShop($artikelId);
        if (!$zeilen) {
            return [];
        }
        $belegt = array_flip(array_map(fn($a) => (int)$a['id'], $vorhanden));

        $jeMerkmal = [];
        foreach ($zeilen as $z) {
            $jeMerkmal[(int)$z['merkmal_id']][] = $z;
        }

        $attribute = [];
        foreach ($jeMerkmal as $werte) {
            $erstes = $werte[0];
            $attributId = $this->merkmalAttributId($client, $shopId, $erstes['name'], $erstes['slug']);
            if (isset($belegt[$attributId])) {
                continue;
            }
            $optionen = [];
            foreach ($werte as $w) {
                if ($this->stelleMerkmalTermSicher($client, $attributId, $w) !== null) {
                    $optionen[] = $w['wert'];
                }
            }
            if (!$optionen) {
                continue;
            }
            $belegt[$attributId] = true;
            $attribute[] = [
                'id'        => $attributId,
                'variation' => false,
                'visible'   => !in_array($erstes['slug'], self::MERKMALE_NUR_FILTER, true),
                'options'   => $optionen,
            ];
        }
        return $attribute;
    }

    /** Woo-Attribut-ID für ein Merkmal (über den Namen, je Lauf und Shop nur einmal nachgesehen) */
    private function merkmalAttributId(WooCommerceClient $client, int $shopId, string $name, string $slug): int
    {
        if (!isset($this->merkmalAttributCache[$shopId])) {
            $this->merkmalAttributCache[$shopId] = [];
            foreach ($client->listeAttribute() as $wcAttribut) {
                $this->merkmalAttributCache[$shopId][mb_strtolower(html_entity_decode($wcAttribut['name'], ENT_QUOTES, 'UTF-8'))] = (int)$wcAttribut['id'];
            }
        }
        $key = mb_strtolower($name);
        if (!isset($this->merkmalAttributCache[$shopId][$key])) {
            $neu = $client->erstelleAttribut(['name' => $name, 'slug' => substr($slug, 0, 28), 'order_by' => 'menu_order']);
            $this->merkmalAttributCache[$shopId][$key] = (int)$neu['id'];
        }
        return $this->merkmalAttributCache[$shopId][$key];
    }

    /**
     * Term für einen Merkmal-Wert anlegen, falls es ihn noch nicht gibt (Reihenfolge = ERP-Sortierung).
     * Ein einzelner fehlerhafter Wert reißt den Artikel nicht mit (wie syncWerteFuerDimension()).
     */
    private function stelleMerkmalTermSicher(WooCommerceClient $client, int $attributId, array $wert): ?int
    {
        $key = mb_strtolower($wert['wert']);
        $terms = $this->holeAttributTerms($client, $attributId);
        if (isset($terms[$key])) {
            return $terms[$key];
        }
        $daten = ['name' => $wert['wert'], 'menu_order' => (int)$wert['wert_sort']];
        try {
            try {
                $termId = (int)$client->erstelleAttributTerm($attributId, $daten + (!empty($wert['symbol']) ? ['slug' => $wert['symbol']] : []))['id'];
            } catch (RateLimitException $e) {
                throw $e;
            } catch (Throwable $e) {
                if (empty($wert['symbol'])) throw $e;
                $termId = (int)$client->erstelleAttributTerm($attributId, $daten)['id'];   // Slug schon vergeben
            }
        } catch (RateLimitException $e) {
            throw $e;
        } catch (Throwable $e) {
            Logger::log('shop.merkmal_sync_fehler', 'merkmal_werte', (int)$wert['wert_id'], [
                'wert'   => $wert['wert'],
                'fehler' => $e->getMessage(),
            ], $this->jarvisId, 'error');
            return null;
        }
        $this->attributTermsCache[$attributId][$key] = $termId;
        return $termId;
    }

    private function findeOderErstelleAttribut(WooCommerceClient $client, string $name, array $extraFelder = []): int
    {
        foreach ($client->listeAttribute() as $wcAttribut) {
            if (mb_strtolower($wcAttribut['name']) === mb_strtolower($name)) {
                return (int)$wcAttribut['id'];
            }
        }
        return (int)$client->erstelleAttribut(['name' => $name] + $extraFelder)['id'];
    }

    /**
     * Hersteller-Filter (Entscheidung siehe project_hersteller_shop_filter.md):
     * EIN globales "Hersteller"-Attribut mit `has_archives` (WooCommerce baut
     * daraus automatisch eine Übersichts-/Einzelseite je Hersteller, ohne
     * eigenen Code) -- ein Term darunter pro konkretem Hersteller. Unabhängig
     * vom bestehenden Hersteller-Kategorie-Ast, der als reine Vor-Filter-
     * Gruppierung für Kunden bestehen bleibt (Jackys Entscheidung 2026-07-21).
     */
    private function syncHerstellerFuerArtikel(WooCommerceClient $client, int $herstellerId, int $shopId): void
    {
        $hersteller = $this->repo->findHerstellerDetails($herstellerId);
        if (!$hersteller) {
            return;
        }
        // Die Beschreibung erscheint groß oben auf der Hersteller-Archivseite (Menü → Hersteller). Die GPSR-Angaben
        // stehen schon in den Adressfeldern des Woo-Herstellers (Produktsicherheit auf der Produktseite), darum
        // bleibt die Beschreibung leer (Jacky 2026-12-02). baueHerstellerBeschreibung() bleibt für den Fall, dass
        // ein Shop sie wieder braucht. Leer wird aktiv gesendet, damit alte Texte im Shop verschwinden (Migr. 270).
        $beschreibung = '';
        $zuweisung = $this->repo->findHerstellerShopZuweisung($herstellerId, $shopId);

        // Nachziehen nur wenn seit dem letzten Sync tatsächlich etwas an
        // Adress-/REO-Daten geändert wurde (Change-Detection analog zu
        // Kategorien) -- sonst bei jedem Cron-Lauf unnötig aktualisieren.
        $mussAktualisieren = !$zuweisung
            || $zuweisung['synced_at'] === null
            || strtotime($hersteller['aktualisiert_am']) > strtotime($zuweisung['synced_at']);

        $attributId = $zuweisung['externe_attribut_id'] ?? null;
        $termId     = $zuweisung['externe_term_id'] ?? null;
        if (!$termId || $mussAktualisieren) {
            [$attributId, $termId] = $this->syncHerstellerAttributTerm($client, $hersteller, $beschreibung, $shopId, $attributId, $termId);
        }

        // Natives WooCommerce-"Hersteller" (Produktsicherheit-Panel) -- eigene, von
        // obigem Attribut unabhängige Entität mit eigener Archivseite, siehe
        // syncHerstellerManufacturer(). Jackys Entscheidung 2026-07-23: beide
        // parallel befüllen, nicht den Attribut-Weg ablösen.
        $manufacturerId = $zuweisung['externe_manufacturer_id'] ?? null;
        if (!$manufacturerId || $mussAktualisieren) {
            $manufacturerId = $this->syncHerstellerManufacturer($client, $hersteller, $beschreibung, $manufacturerId);
        }

        $this->repo->upsertHerstellerZuweisung($herstellerId, $shopId, (string)$attributId, (string)$termId, $manufacturerId !== null ? (string)$manufacturerId : null);
    }

    /**
     * WC-Attribut-Term-Teil von syncHerstellerFuerArtikel() (Filter/Archiv über
     * has_archives -- siehe project_hersteller_shop_filter.md). Legt bei Bedarf
     * das globale "Hersteller"-Attribut + den Term an, sonst wird nur die
     * Beschreibung aktualisiert.
     *
     * @return array{0:string,1:string} [attributId, termId]
     */
    private function syncHerstellerAttributTerm(WooCommerceClient $client, array $hersteller, string $beschreibung, int $shopId, ?string $attributId, ?string $termId): array
    {
        $attributId ??= $this->repo->findHerstellerAttributIdFuerShop($shopId)
            ?? (string)$this->findeOderErstelleAttribut($client, 'Hersteller', ['has_archives' => true]);

        if ($termId) {
            // Name mitschicken: sonst bleibt eine Umbenennung im ERP (z. B. „SCHEEPJES“ → „Scheepjes“) im Filter und
            // im Menü „Marken“ unsichtbar (Jacky 2026-12-11). Der Slug bleibt, die Adressen ändern sich also nicht.
            $client->aktualisiereAttributTerm((int)$attributId, $termId, ['name' => $hersteller['name'], 'description' => $beschreibung]);
            return [$attributId, $termId];
        }

        $herstellerName = $hersteller['name'];
        foreach ($client->listeAttributTerms((int)$attributId) as $wcTerm) {
            if (mb_strtolower($wcTerm['name']) === mb_strtolower($herstellerName)) {
                $termId = (string)$wcTerm['id'];
                break;
            }
        }
        if ($termId === null) {
            $termId = (string)$client->erstelleAttributTerm((int)$attributId, [
                'name'        => $herstellerName,
                'description' => $beschreibung,
            ])['id'];
        } else {
            // Term existierte schon in WooCommerce (z.B. durch einen anderen
            // Vater-Artikel angelegt, noch ohne Beschreibung) -- lokal aber noch
            // keine Zuweisung vorhanden, Beschreibung darum jetzt nachziehen.
            $client->aktualisiereAttributTerm((int)$attributId, $termId, ['description' => $beschreibung]);
        }

        return [$attributId, $termId];
    }

    /**
     * Natives WooCommerce-"Hersteller" (Produktsicherheit-Panel, /wc/v3/products/manufacturers) --
     * eigene Entität mit eigenen Adress-/EU-Vertreter-Feldern, erzeugt automatisch eine
     * Archivseite je Hersteller (/hersteller/{slug}/, verifiziert gegen indra-design.at) sobald
     * ein Produkt per manufacturer.id zugewiesen wird (siehe baueProduktPayload()).
     */
    private function syncHerstellerManufacturer(WooCommerceClient $client, array $hersteller, string $beschreibung, ?string $manufacturerId): string
    {
        $payload = [
            'name'              => $hersteller['name'],
            'description'       => $beschreibung,
            // Gleicher Inhalt wie $beschreibung, aber als Klartext (kein HTML) --
            // WooCommerce zeigt auf dem "Produktsicherheit"-Tab des Produkts NUR
            // dieses Feld an, nicht die Beschreibung (echter Fund 2026-07-23).
            'formatted_address' => $this->formatiereGpsrBlock(
                'Kontaktinformation gem. Art. 19 EU GPSR',
                $hersteller['name'],
                $hersteller['strasse'] ?? null,
                $hersteller['plz'] ?? null,
                $hersteller['ort'] ?? null,
                $hersteller['land_name'] ?? null,
                $hersteller['webseite'] ?? null,
                $hersteller['email'] ?? null,
                html: false
            ),
        ];

        // Gleiche EU/REO-Gating-Logik wie baueHerstellerBeschreibung() -- eine
        // einzige Quelle (HerstellerService::istEuLand()) für "sitzt der
        // Hersteller in der EU", nicht zweimal unabhängig geprüft.
        // Bei EU-Herstellern wird das Feld aktiv geleert (nicht nur ausgelassen) --
        // sonst bleibt dort ggf. eine Alt-Eingabe (z.B. ein manueller Testwert)
        // unbemerkt stehen und sieht auf der echten Produktseite wie eine
        // rechtlich relevante Angabe aus (echter Fund 2026-07-23, Jackys Entscheidung).
        $istNichtEu = !$this->herstellerService->istEuLand($hersteller['land'] ?? '');
        if ($istNichtEu && !empty($hersteller['reo_name'])) {
            $payload['formatted_eu_address'] = $this->formatiereGpsrBlock(
                'Verantwortliche Person gem. Art. 19 EU GPSR',
                $hersteller['reo_name'],
                $hersteller['reo_strasse'] ?? null,
                $hersteller['reo_plz'] ?? null,
                $hersteller['reo_ort'] ?? null,
                $hersteller['reo_land_name'] ?? null,
                null,
                $hersteller['reo_email'] ?? null,
                html: false
            );
        } else {
            $payload['formatted_eu_address'] = '';
        }

        if ($manufacturerId) {
            $client->aktualisiereHersteller($manufacturerId, $payload);
            return $manufacturerId;
        }

        $herstellerName = $hersteller['name'];
        foreach ($client->listeHersteller() as $wcHersteller) {
            if (mb_strtolower($wcHersteller['name']) === mb_strtolower($herstellerName)) {
                $manufacturerId = (string)$wcHersteller['id'];
                break;
            }
        }
        if ($manufacturerId === null) {
            return (string)$client->erstelleHersteller($payload)['id'];
        }
        // Existierte schon in WooCommerce, lokal aber noch keine Zuweisung -- Felder nachziehen.
        $client->aktualisiereHersteller($manufacturerId, $payload);
        return $manufacturerId;
    }

    /**
     * GPSR-Kontaktbeschreibung (Art. 19 EU GPSR) für einen Hersteller-Term --
     * wird auf der Marken-Archivseite angezeigt (has_archives=true beim
     * Hersteller-Attribut), analog zur Kategorie-Beschreibung. "Verantwortliche
     * Person"-Block (REO) nur, wenn der Hersteller selbst NICHT in der EU sitzt
     * UND tatsächlich REO-Daten hinterlegt sind (Jackys Entscheidung 2026-07-22).
     * EU-Prüfung läuft über HerstellerService::istEuLand() -- die schon
     * bestehende, einzige Quelle für diese Liste (nicht hier nochmal über
     * laender.ist_eu_mitglied prüfen, sonst zwei Quellen die auseinanderlaufen
     * können). Unbekanntes/leeres Herstellerland wird von istEuLand() bereits
     * korrekt als "nicht EU" behandelt (leerer String matcht keinen EU-Code).
     */
    private function baueHerstellerBeschreibung(array $hersteller): string
    {
        $html = $this->formatiereGpsrBlock(
            'Kontaktinformation gem. Art. 19 EU GPSR',
            $hersteller['name'],
            $hersteller['strasse'] ?? null,
            $hersteller['plz'] ?? null,
            $hersteller['ort'] ?? null,
            $hersteller['land_name'] ?? null,
            $hersteller['webseite'] ?? null,
            $hersteller['email'] ?? null
        );

        $istNichtEu = !$this->herstellerService->istEuLand($hersteller['land'] ?? '');
        if ($istNichtEu && !empty($hersteller['reo_name'])) {
            $html .= "\n\n" . $this->formatiereGpsrBlock(
                'Verantwortliche Person gem. Art. 19 EU GPSR',
                $hersteller['reo_name'],
                $hersteller['reo_strasse'] ?? null,
                $hersteller['reo_plz'] ?? null,
                $hersteller['reo_ort'] ?? null,
                $hersteller['reo_land_name'] ?? null,
                null,
                $hersteller['reo_email'] ?? null
            );
        }

        return $html;
    }

    /**
     * Ein GPSR-Kontaktblock (Titel + Postanschrift + elektronische Adresse).
     * Bewusst Zeilenumbrüche statt <p>/<br> -- echter Test gegen WooCommerce
     * hat gezeigt, dass die Term-Beschreibung <p>/<br> beim Speichern
     * herausfiltert (nur <strong> übersteht es), \n dagegen bleibt erhalten.
     * Das Theme wandelt \n\n/\n beim Anzeigen normalerweise selbst in
     * Absätze/Zeilenumbrüche um (wpautop-artiges Verhalten).
     *
     * $html=false liefert reinen Text ohne <strong>/htmlspecialchars -- für die
     * formatted_address/formatted_eu_address-Felder des nativen Hersteller-Objekts
     * (Freitext-Feld, keine HTML-Wiedergabe, siehe syncHerstellerManufacturer()).
     * Echter Fund 2026-07-23: WooCommerce zeigt auf dem "Produktsicherheit"-Tab
     * des Produkts NUR diese beiden Felder an, NICHT die Beschreibung -- der
     * volle GPSR-Text muss also in beiden Varianten stehen, nicht nur im HTML.
     */
    private function formatiereGpsrBlock(
        string $titel,
        string $name,
        ?string $strasse,
        ?string $plz,
        ?string $ort,
        ?string $land,
        ?string $webseite,
        ?string $email,
        bool $html = true
    ): string {
        $fett = fn(string $s) => $html ? "<strong>{$s}</strong>" : $s;
        $esc  = fn(string $s) => $html ? htmlspecialchars($s) : $s;

        $zeilen = [$fett($titel), '', $fett('Postanschrift'), $esc($name)];
        if ($strasse) {
            $zeilen[] = $esc($strasse);
        }
        $plzOrt = trim(($plz ?? '') . ' ' . ($ort ?? ''));
        if ($plzOrt !== '') {
            $zeilen[] = $esc($plzOrt);
        }
        if ($land) {
            $zeilen[] = $esc($land);
        }

        if ($webseite || $email) {
            $zeilen[] = '';
            $zeilen[] = $fett('Elektronische Adresse');
            if ($webseite) {
                $zeilen[] = 'Website: ' . $esc($webseite);
            }
            if ($email) {
                $zeilen[] = $esc($email);
            }
        }

        return implode("\n", $zeilen);
    }

    /**
     * Werte EINER Dimension als Terms unter dem gemeinsamen WC-Attribut anlegen.
     * Bei einer unionierten Dimension (Sub-Achsen wie "Mix"/"Uni") trägt jeder
     * Wert einen 'achse_suffix' -- der Term-Name wird dann "Wert SUFFIX"
     * (z.B. "gelb MIX"), damit z.B. "Rot" aus Mix und "Rot" aus Uni nicht auf
     * denselben Term kollabieren (wären sonst fälschlich ein einziger Wert).
     *
     * Zwei Fälle, analog zu findFaelligeKategorien()/findFaelligeHersteller():
     * noch nie synct (anlegen) vs. bereits synct aber seither umbenannt
     * (Term nachträglich per PUT umbenennen -- Fund 2026-07-31, Babsis
     * "Nummer Name"-Sortierumstellung deckte auf, dass Wert-Umbenennungen
     * bis dahin im Shop nie nachgezogen wurden).
     */
    private function syncWerteFuerDimension(WooCommerceClient $client, array $dimension, int $attributId, int $shopId): void
    {
        $offeneWerte = [];
        $geaenderteWerte = [];
        foreach ($dimension['werte'] as $wert) {
            $zuweisung = $this->repo->findWertShopZuweisung((int)$wert['id'], $shopId);
            if (!$zuweisung || !$zuweisung['externe_term_id']) {
                $offeneWerte[] = $wert;
            } elseif ($zuweisung['synced_at'] === null || strtotime($wert['aktualisiert_am']) > strtotime($zuweisung['synced_at'])) {
                $geaenderteWerte[] = ['wert' => $wert, 'termId' => $zuweisung['externe_term_id']];
            }
        }

        foreach ($geaenderteWerte as $g) {
            $anzeigeName = $g['wert']['wert'] . (!empty($g['wert']['achse_suffix']) ? ' ' . $g['wert']['achse_suffix'] : '');
            try {
                $client->aktualisiereAttributTerm($attributId, $g['termId'], ['name' => $anzeigeName]);
                $this->repo->upsertWertZuweisung((int)$g['wert']['id'], $shopId, $g['termId']);
            } catch (WooCommerceNotFoundException) {
                // externe_term_id zeigt auf ein nicht mehr existierendes WC-Objekt
                // (z.B. Altlast aus der Zeit vor der Uni/Mix-unter-Farbe-
                // Zusammenführung) -- wie einen noch nie synchten Wert behandeln,
                // statt den ganzen Vater-Durchlauf daran scheitern zu lassen.
                $offeneWerte[] = $g['wert'];
            }
        }

        if (empty($offeneWerte)) {
            return;
        }

        foreach ($offeneWerte as $wert) {
            $anzeigeName = $wert['wert'] . (!empty($wert['achse_suffix']) ? ' ' . $wert['achse_suffix'] : '');
            $key = mb_strtolower($anzeigeName);
            try {
                $vorhandeneTerms = $this->holeAttributTerms($client, $attributId);
                if (isset($vorhandeneTerms[$key])) {
                    $termId = $vorhandeneTerms[$key];
                } else {
                    $termId = (int)$client->erstelleAttributTerm($attributId, ['name' => $anzeigeName])['id'];
                    // Sofort in den Cache eintragen -- der nächste Vater in DIESEM
                    // Lauf, der denselben (oder einen weiteren neuen) Wert unter
                    // demselben Attribut braucht, muss die Liste sonst erneut
                    // komplett paginiert nachladen.
                    $this->attributTermsCache[$attributId][$key] = $termId;
                }
                $this->repo->upsertWertZuweisung((int)$wert['id'], $shopId, (string)$termId);
            } catch (RateLimitException $e) {
                // Eine Rate-Limit-Sperre betrifft die ganze Verbindung, nicht nur
                // diesen einen Wert -- muss bis zu syncShop() durchgereicht werden
                // (gleiches Prinzip wie in syncBilderFuerArtikel()).
                throw $e;
            } catch (Throwable $e) {
                // Ein fehlerhafter Wert (z.B. Name-Kollision, die der Vorab-Abgleich
                // nicht auflösen konnte) darf nicht die restlichen Werte UND alle
                // Kind-Artikel dieses Vaters bei jedem Lauf mit sich reißen (Fund
                // 2026-07-31 -- genau das ist vorher passiert, siehe Pagination-Fix
                // in WooCommerceClient::listeAttributTerms()).
                Logger::log('shop.achsenwerte_sync_fehler', 'varianten_achse_werte', (int)$wert['id'], [
                    'wert'   => $anzeigeName,
                    'fehler' => $e->getMessage(),
                ], $this->jarvisId, 'error');
            }
        }
    }

    /**
     * Lädt noch nicht synced Bilder eines Artikels in die WordPress-Mediathek
     * hoch. Ein Fehler bei EINEM Bild (z.B. Datei fehlt lokal, kein
     * Application-Password hinterlegt) blockiert nicht den ganzen Artikel --
     * gleiches Isolationsprinzip wie beim Kategorie-Vorlauf in syncShop().
     * Ohne erfolgreich hochgeladene Bilder synct der Artikel selbst einfach
     * ohne 'images'/'image' im Payload weiter.
     */
    private function syncBilderFuerArtikel(WooCommerceClient $client, int $artikelId, int $shopId): void
    {
        foreach ($this->bilderRepo->findByArtikelId($artikelId) as $bild) {
            $bildId = (int)$bild['id'];
            $zuweisung = $this->repo->findBildShopZuweisung($bildId, $shopId);
            if ($zuweisung && $zuweisung['sync_status'] === 'synced' && $zuweisung['external_id']) {
                continue;
            }

            try {
                $pfad = __DIR__ . '/../../../public/uploads/artikel/' . $artikelId . '/' . $bild['dateiname'];
                $wcMedia = $client->ladeBildHoch($pfad, $bild['dateiname'], $this->altText($bild, $artikelId));
                $this->repo->markiereBildSynced($bildId, $shopId, (string)$wcMedia['id']);
            } catch (RateLimitException $e) {
                // NICHT wie unten abfangen-und-weitermachen -- eine Rate-Limit-Sperre
                // betrifft die ganze Verbindung, nicht nur dieses eine Bild. Muss bis
                // zu syncShop() durchgereicht werden, sonst würde diese Schleife hier
                // stur bei jedem weiteren Bild erneut dagegen rennen (siehe Fund 2026-07-29).
                throw $e;
            } catch (Throwable $e) {
                $this->repo->markiereBildFehler($bildId, $shopId, $e->getMessage());
                Logger::log('shop.bild_sync_fehler', 'artikel_bilder', $bildId, [
                    'artikel_id' => $artikelId,
                    'fehler' => $e->getMessage(),
                ], $this->jarvisId, 'error');
            }
        }
    }

    /**
     * Lädt die Download-Datei eines Download-Artikels in die WP-Mediathek hoch,
     * falls sie sich seit dem letzten Sync geändert hat (Vergleich dateiname_synced,
     * gleiches Muster wie syncKategorieBild()). No-Op für alle anderen Artikeltypen.
     * baueProduktPayload() liest das Ergebnis danach nur noch aus (kein Upload dort).
     */
    private function syncDownloadFuerArtikel(WooCommerceClient $client, int $artikelId, int $shopId): void
    {
        $info = $this->repo->findDownloadInfo($artikelId);
        if (!$info || !$info['ist_download']) {
            return;
        }

        $dateiname     = $info['download_dateiname'] ?? null;
        $zuweisung     = $this->repo->findDownloadShopZuweisung($artikelId, $shopId);
        $bereitsSynced = $zuweisung ? ($zuweisung['dateiname_synced'] ?? null) : null;

        if ($dateiname === $bereitsSynced) {
            return;
        }

        if ($dateiname === null) {
            $this->repo->markiereDownloadSynced($artikelId, $shopId, null, null, null);
            return;
        }

        try {
            $pfad    = __DIR__ . '/../../../public/uploads/downloads/' . $artikelId . '/' . $dateiname;
            $wcMedia = $client->ladeBildHoch($pfad, $dateiname);
            $this->repo->markiereDownloadSynced($artikelId, $shopId, $dateiname, (string)$wcMedia['id'], $wcMedia['source_url'] ?? null);
        } catch (RateLimitException $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->repo->markiereDownloadFehler($artikelId, $shopId, $e->getMessage());
            Logger::log('shop.download_sync_fehler', 'artikel', $artikelId, [
                'shop'   => $shopId,
                'fehler' => $e->getMessage(),
            ], $this->jarvisId, 'error');
        }
    }

    /**
     * Einmaliger Bulk-Modus für die Erstbefüllung (siehe project_shop_sync.md):
     * statt jedes Bild einzeln per Byte-Upload hochzuladen (viel zu langsam bei
     * tausenden Artikeln über die VPN-Leitung), hat Jacky die Bilder VORHER per
     * FTP direkt auf den WordPress-Server kopiert -- gleiche Ordnerstruktur wie
     * public/uploads/artikel/{artikel_id}/{dateiname}, nur unter $bilderBasisUrl.
     * WooCommerce sideloaded das Bild dann von der EIGENEN Domain (schnell,
     * kein Byte-Transfer über unsere Leitung).
     *
     * Voraussetzung: der Artikel muss in WooCommerce schon existieren (der
     * normale Text-Sync über syncShop() muss also vorher gelaufen sein) --
     * findArtikelMitOffenenBildernUndExternalId() liefert von vornherein nur
     * Artikel mit gesetzter external_id, nichts weiter zu prüfen hier.
     *
     * Nicht Teil des normalen Crons -- läuft in einer eigenen Schleife mit
     * echter ID-Cursor-Pagination (kein LIMIT/OFFSET-"Stecken bleiben" wie bei
     * findFaelligeArtikel(), das für den laufenden 15-Minuten-Cron mit
     * kleinem Batch gedacht ist, nicht für einen einmaligen Gesamtdurchlauf
     * über tausende Artikel).
     *
     * @return array{erfolg:int,fehler:int}
     */
    public function erstbefuellungBilderPerUrl(array $shop, string $bilderBasisUrl, int $batchGroesse = 200): array
    {
        $client = new WooCommerceClient(
            $shop['wc_url'],
            $shop['wc_key'],
            $shop['wc_secret'],
            $shop['wp_username'],
            $shop['wp_app_password']
        );
        $erfolg = 0;
        $fehler = 0;
        $letzteArtikelId = 0;
        $rateLimitiert = false; // siehe syncShop() -- betrifft die ganze Verbindung, nicht ein einzelnes Bild

        while (!$rateLimitiert) {
            $rows = $this->repo->findArtikelMitOffenenBildernUndExternalId((int)$shop['id'], $letzteArtikelId, $batchGroesse);
            if (empty($rows)) {
                break;
            }

            foreach ($rows as $row) {
                if ($rateLimitiert) break;
                $letzteArtikelId = max($letzteArtikelId, (int)$row['artikel_id']);

                $offeneBilder = array_values(array_filter(
                    $this->bilderRepo->findByArtikelId((int)$row['artikel_id']),
                    function (array $bild) use ($shop) {
                        $zuweisung = $this->repo->findBildShopZuweisung((int)$bild['id'], (int)$shop['id']);
                        return !($zuweisung && $zuweisung['sync_status'] === 'synced' && $zuweisung['external_id']);
                    }
                ));
                if (empty($offeneBilder)) {
                    continue;
                }

                $istKind = $row['vaterartikel_id'] !== null;
                // Variation zeigt nur EIN Bild (Position 0, gleiche Konvention wie
                // baueVariationPayload()) -- bei einem Kind reicht das erste offene Bild.
                $zuVerarbeiten = $istKind ? [$offeneBilder[0]] : $offeneBilder;

                try {
                    $bildUrls = array_map(function (array $bild) use ($row, $bilderBasisUrl) {
                        return [
                            'src' => rtrim($bilderBasisUrl, '/') . '/artikel/' . $row['artikel_id'] . '/' . $bild['dateiname'],
                            'alt' => $this->altText($bild, (int)$row['artikel_id']),
                        ];
                    }, $zuVerarbeiten);

                    if ($istKind) {
                        $wcObjekt = $client->aktualisiereVariation((string)$row['vater_external_id'], (string)$row['external_id'], ['image' => $bildUrls[0]]);
                        $zurueckgegeben = [$wcObjekt['image']];
                    } else {
                        $wcObjekt = $client->aktualisiereProdukt((string)$row['external_id'], ['images' => $bildUrls]);
                        $zurueckgegeben = $wcObjekt['images'];
                    }

                    // WooCommerce liefert die Bilder in derselben Reihenfolge zurück,
                    // in der sie geschickt wurden -- Zuordnung per Index zurück zu
                    // unseren artikel_bilder-Zeilen möglich.
                    foreach ($zuVerarbeiten as $i => $bild) {
                        if (isset($zurueckgegeben[$i]['id'])) {
                            $this->repo->markiereBildSynced((int)$bild['id'], (int)$shop['id'], (string)$zurueckgegeben[$i]['id']);
                            $erfolg++;
                        }
                    }
                } catch (RateLimitException $e) {
                    $rateLimitiert = true;
                    $this->protokolliereRateLimit($shop, $e);
                } catch (Throwable $e) {
                    foreach ($zuVerarbeiten as $bild) {
                        $this->repo->markiereBildFehler((int)$bild['id'], (int)$shop['id'], $e->getMessage());
                    }
                    Logger::log('shop.bild_erstbefuellung_fehler', 'artikel', (int)$row['artikel_id'], [
                        'shop'   => $shop['slug'],
                        'fehler' => $e->getMessage(),
                    ], $this->jarvisId, 'error');
                    $fehler++;
                }
            }
        }

        return ['erfolg' => $erfolg, 'fehler' => $fehler];
    }

    /**
     * Gleicht 'error'-markierte Zeilen ohne external_id gegen den echten
     * WooCommerce-Stand ab -- für den Fall, dass ein Timeout/502 nur unsere
     * Antwort abgeschnitten hat, WooCommerce das Objekt serverseitig aber
     * trotzdem fertig angelegt hat (Fund 2026-08-07, siehe Kommentar bei
     * WooCommerceClient::request()). Trägt Treffer per markiereSynced() nach,
     * lässt echte Fehlschläge (Objekt wirklich nicht gefunden) unangetastet.
     *
     * @param ?callable(int,int):void $fortschritt Wird nach jeder geprüften Zeile aufgerufen (geprüft, gesamt).
     * @return array{geprueft:int,nachgetragen:int,weiterhin_offen:int}
     */
    public function reconciliereOffeneFehler(array $shop, ?callable $fortschritt = null): array
    {
        $client = new WooCommerceClient(
            $shop['wc_url'],
            $shop['wc_key'],
            $shop['wc_secret'],
            $shop['wp_username'],
            $shop['wp_app_password']
        );

        $zeilen = $this->repo->findOffeneFehlerOhneExternalId((int)$shop['id']);
        $gesamt = count($zeilen);
        $geprueft = 0;
        $nachgetragen = 0;
        $weiterhinOffen = 0;

        foreach ($zeilen as $row) {
            try {
                if ($row['vaterartikel_id'] === null) {
                    $externalId = $client->sucheProduktNachSku($row['artikelnummer']);
                } else {
                    // Ohne bekannte Vater-external_id kann die Variation gar nicht
                    // existieren -- ihr Vater müsste sie zuerst als Parent tragen.
                    $externalId = $row['vater_external_id']
                        ? $client->sucheVariationNachSku($row['vater_external_id'], $row['artikelnummer'])
                        : null;
                }

                if ($externalId !== null) {
                    $this->repo->markiereSynced((int)$row['artikel_shop_id'], (string)$externalId);
                    $nachgetragen++;
                } else {
                    $weiterhinOffen++;
                }
            } catch (Throwable $e) {
                $weiterhinOffen++;
                Logger::log('shop.reconcile_fehler', 'artikel', (int)$row['artikel_id'], [
                    'shop'  => $shop['slug'],
                    'fehler' => $e->getMessage(),
                ], $this->jarvisId, 'error');
            } finally {
                $geprueft++;
                if ($fortschritt) {
                    $fortschritt($geprueft, $gesamt);
                }
            }
        }

        return ['geprueft' => $geprueft, 'nachgetragen' => $nachgetragen, 'weiterhin_offen' => $weiterhinOffen];
    }

    /**
     * Kopiert aus public/uploads/artikel/ nur die Bilder-Ordner der Artikel,
     * die für einen Shop im Kanal aktiv sind -- lokal, kein Netzwerk-Call
     * (siehe scripts/bilder_export_fuer_shop.php für den Anwendungsfall:
     * kleinere Shops mit nur einem Teilsortiment, FTP nur den kleineren
     * Export-Ordner statt des kompletten Bilderbestands hochladen).
     *
     * @param ?callable(int,int):void $fortschritt Wird nach jedem geprüften Artikel aufgerufen (geprüft, gesamt).
     * @return array{ordner:int,dateien:int,bytes:int,ziel:string}
     * @throws RuntimeException wenn Quell- oder Zielordner nicht zugreifbar sind
     */
    public function exportiereBilderFuerShop(int $shopId, string $shopSlug, ?callable $fortschritt = null): array
    {
        $quellOrdner = realpath(__DIR__ . '/../../../public/uploads/artikel');
        if (!$quellOrdner) {
            throw new RuntimeException('Quellordner public/uploads/artikel/ existiert nicht.');
        }

        $zielOrdner = __DIR__ . '/../../../storage/shop_export/' . $shopSlug . '/artikel';
        if (!is_dir($zielOrdner) && !mkdir($zielOrdner, 0777, true)) {
            throw new RuntimeException("Konnte Zielordner '$zielOrdner' nicht anlegen.");
        }
        // Nur für eine saubere Anzeige (z.B. in der Fertig-Meldung) -- realpath()
        // löst das "../../../" aus dem __DIR__-Aufbau zu einem echten Pfad auf.
        $zielOrdner = realpath($zielOrdner);

        $artikelIds = $this->repo->findArtikelIdsFuerShop($shopId);
        $gesamt = count($artikelIds);
        $geprueft = 0;
        $kopierteOrdner = 0;
        $kopierteDateien = 0;
        $kopierteBytes = 0;

        foreach ($artikelIds as $artikelId) {
            $quellArtikelOrdner = $quellOrdner . '/' . $artikelId;
            if (is_dir($quellArtikelOrdner)) {
                $zielArtikelOrdner = $zielOrdner . '/' . $artikelId;
                if (!is_dir($zielArtikelOrdner)) {
                    mkdir($zielArtikelOrdner, 0777, true);
                }
                foreach (glob($quellArtikelOrdner . '/*') as $dateiPfad) {
                    if (!is_file($dateiPfad)) {
                        continue;
                    }
                    copy($dateiPfad, $zielArtikelOrdner . '/' . basename($dateiPfad));
                    $kopierteDateien++;
                    $kopierteBytes += filesize($dateiPfad);
                }
                $kopierteOrdner++;
            }
            $geprueft++;
            if ($fortschritt) {
                $fortschritt($geprueft, $gesamt);
            }
        }

        return [
            'ordner'  => $kopierteOrdner,
            'dateien' => $kopierteDateien,
            'bytes'   => $kopierteBytes,
            'ziel'    => $zielOrdner,
        ];
    }

    /**
     * Alt-Texte von Bildern nachziehen, die schon im Shop sind (WP-Mediathek), aber im ERP keinen
     * eigenen Alt-Text haben → Artikelname. Für scripts/alt_texte_nachziehen.php; der normale
     * Abgleich setzt den Ersatz nur bei neu hochgeladenen Bildern.
     *
     * @return array{geprueft:int, gesetzt:int, fehler:int}
     */
    public function nachziehenAltTexte(array $shop, bool $probelauf, int $max, ?callable $fortschritt = null): array
    {
        $client = new WooCommerceClient($shop['wc_url'], $shop['wc_key'], $shop['wc_secret'], $shop['wp_username'], $shop['wp_app_password']);
        $erg = ['geprueft' => 0, 'gesetzt' => 0, 'fehler' => 0];
        $ab = 0;
        while ($erg['geprueft'] < $max) {
            $zeilen = $this->repo->findSyncedBilderOhneAlt((int)$shop['id'], $ab, min(100, $max - $erg['geprueft']));
            if (!$zeilen) break;
            foreach ($zeilen as $z) {
                $ab = (int)$z['bild_shop_id'];
                $erg['geprueft']++;
                $alt = trim((string)$z['name']);
                if ($alt === '') continue;
                if ($probelauf) { $erg['gesetzt']++; continue; }
                try {
                    $client->setzeMedienAltText((string)$z['external_id'], $alt);
                    $erg['gesetzt']++;
                } catch (Throwable $e) {
                    $erg['fehler']++;
                    if ($fortschritt) $fortschritt('Fehler Medium ' . $z['external_id'] . ': ' . $e->getMessage());
                }
            }
            if ($fortschritt) $fortschritt($erg['geprueft'] . ' geprüft, ' . $erg['gesetzt'] . ' gesetzt');
        }
        return $erg;
    }
}
