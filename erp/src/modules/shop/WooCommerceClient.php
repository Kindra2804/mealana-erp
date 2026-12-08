<?php

require_once __DIR__ . '/../../core/Demo.php';

/**
 * Erkennt eine Hosting-/Server-seitige Sperre (HTTP 429, z.B. nginx-Rate-Limit
 * VOR WordPress) getrennt von normalen WooCommerce/WordPress-API-Fehlern.
 * Betrifft die ganze Verbindung zum Shop, nicht nur den einen Artikel/das eine
 * Bild -- ein Sync-Lauf soll dagegen nicht bei jedem weiteren fälligen Artikel
 * erneut anrennen (siehe ShopSyncService::syncShop()).
 */
class RateLimitException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $retryAfterSekunden = null)
    {
        parent::__construct($message);
    }
}

/**
 * Server überlastet (HTTP 502/503/504 von nginx/Apache, 508 = CloudLinux-Ressourcenlimit des
 * Hosting-Kontos) oder Zeitüberschreitung. Wie ein Rate-Limit betrifft das die ganze Verbindung
 * -- Unterklasse, damit alle bestehenden Rate-Limit-Stellen den Lauf sauber anhalten.
 * Unterschied: Bei einem Schreib-Request (Batch, Medien-Upload) ist UNKLAR, ob der Server ihn
 * trotzdem ausgeführt hat (Fund Live-Sync indra-design 2026-11-10: 502 auf einen Batch mit
 * 42 neuen Produkten, Woo hatte alle angelegt → Folgeläufe „doppelte Artikelnummer“).
 * Siehe ShopSyncService (Zeilen als 'error' markieren, vor dem Neuanlegen per SKU suchen)
 * und scripts/komplettabgleich.php (warten + Batch verkleinern).
 */
class ServerUeberlastetException extends RateLimitException
{
}

/**
 * HTTP 404 auf ein bekanntes WC-Objekt (z.B. ein Achsenwert-Term, dessen
 * externe_term_id in der ERP-DB noch auf ein längst gelöschtes/verschobenes
 * WooCommerce-Objekt zeigt -- Fund 2026-07-31, siehe
 * ShopSyncService::syncWerteFuerDimension()). Eigene Klasse, damit der
 * Aufrufer "Objekt existiert nicht mehr, neu anlegen" von echten Fehlern
 * unterscheiden kann statt den Sync-Durchlauf für diesen Artikel abzubrechen.
 */
class WooCommerceNotFoundException extends RuntimeException
{
}

/**
 * WooCommerceClient – dünner Wrapper um die WooCommerce REST API v3.
 *
 * Ein Client pro Shop (URL+Key+Secret aus `shops`). Auth läuft über HTTP
 * Basic Auth mit Consumer Key/Secret (funktioniert nur über HTTPS -- WC
 * lehnt Basic-Auth-Keys über HTTP explizit ab, das ist WooCommerce-Standard,
 * kein Bug hier).
 */
class WooCommerceClient
{
    // Kleine Pause zwischen Medien-Uploads (siehe ladeBildHoch()) -- ohne die
    // kann WordPress bei vielen Bildern kurz hintereinander (z.B. ein
    // Vater-Artikel mit 50 Kind-Varianten, Fotos gleich mit hochgeladen) mit
    // "429 Rate limit exceeded" ablehnen. Wert ist ein grober Erfahrungswert
    // (2026-07-29 auf indra-design.at reproduziert) -- bei Bedarf erhöhen,
    // falls trotzdem noch 429 auftaucht.
    private const MEDIEN_UPLOAD_PAUSE_SEKUNDEN = 0.4;

    // Ohne expliziten User-Agent schickt PHP/curl standardmäßig GAR KEINEN mit
    // (anders als ein Browser) -- im Access-Log von indra-design.at fiel auf
    // (2026-07-30), dass ausgerechnet unsere Anfragen leer sind ("-"), während
    // WordPress' eigener wp-cron-Aufruf sich brav als "WordPress/7.0.2..."
    // identifiziert. Manche Security-/Rate-Limit-Systeme behandeln Anfragen
    // ohne User-Agent grundsätzlich misstrauischer -- ein plausibler
    // Mit-Auslöser der 429-Sperre, unabhängig vom Ausgang der Hosting-Abklärung
    // ist ein selbst-identifizierender Client ohnehin guter REST-API-Stil.
    private const USER_AGENT = 'MealanaERP-ShopSync/1.0';

    private string $siteUrl;
    private string $baseUrl;
    private string $key;
    private string $secret;
    private ?string $wpUsername;
    private ?string $wpAppPassword;
    private ?float $letzterMedienUpload = null;

    public function __construct(
        string $url,
        string $key,
        string $secret,
        ?string $wpUsername = null,
        ?string $wpAppPassword = null
    ) {
        $this->siteUrl = rtrim($url, '/');
        $this->baseUrl = $this->siteUrl . '/wp-json/wc/v3';
        $this->key = $key;
        $this->secret = $secret;
        $this->wpUsername = $wpUsername;
        $this->wpAppPassword = $wpAppPassword;
    }

    /** Einfachster Verbindungstest: liefert die Systemstatus-Daten des Shops. */
    public function systemStatus(): array
    {
        return $this->request('GET', '/system_status');
    }

    public function getProdukt(string $externalId): array
    {
        return $this->request('GET', '/products/' . $externalId);
    }

    /**
     * Bestellungen seit einem Zeitpunkt (Polling-Cursor, kein Webhook --
     * unser ERP hat keinen öffentlichen Endpunkt, siehe project_shop_sync.md).
     * `modified_after` ist ein offiziell dokumentierter Parameter der
     * aktuellen WC-REST-API v3 (nicht zu verwechseln mit der alten
     * Legacy-API, die stattdessen `filter[updated_at_min]` verwendet).
     */
    public function listeBestellungen(?string $modifiedAfter, int $proSeite = 50): array
    {
        $query = ['status' => 'any', 'per_page' => $proSeite, 'orderby' => 'modified', 'order' => 'asc'];
        if ($modifiedAfter !== null) {
            $query['modified_after'] = $modifiedAfter;
        }
        return $this->request('GET', '/orders', $query);
    }

    public function listeProdukte(int $proSeite = 10): array
    {
        return $this->request('GET', '/products', ['per_page' => $proSeite]);
    }

    public function erstelleProdukt(array $daten): array
    {
        return $this->request('POST', '/products', [], $daten);
    }

    /**
     * Gutschein-Coupon anlegen (siehe GutscheinService) -- ERP ist Source of
     * Truth, dieser Coupon ist nur der technische Code-Spiegel im Shop.
     * usage_limit=1 ist bewusst fix: verhindert Doppel-Einlösung im Zeitfenster
     * zwischen Einlösung und unserem naechsten (poll-basierten) Bestellungs-Sync.
     */
    public function erstelleCoupon(array $daten): array
    {
        return $this->request('POST', '/coupons', [], $daten);
    }

    public function aktualisiereCoupon(int $externalId, array $daten): array
    {
        return $this->request('PUT', '/coupons/' . $externalId, [], $daten);
    }

    /** Aktualisiert eine Bestellung (z.B. Status 'processing' nach im ERP gebuchter Zahlung). */
    public function aktualisiereBestellung(int $orderId, array $daten): array
    {
        return $this->request('PUT', '/orders/' . $orderId, [], $daten);
    }

    /**
     * Legt eine Rückerstattung an einer Bestellung an – nur als Eintrag (api_refund=false: Woo zahlt
     * nichts über die Zahlungsart aus; api_restock=false: Bestand führt das ERP). Der Kunde sieht sie
     * im Kundenkonto als „Erstattet“.
     */
    public function erstelleErstattung(int $orderId, float $betrag, string $grund): array
    {
        return $this->request('POST', '/orders/' . $orderId . '/refunds', [], [
            'amount' => number_format($betrag, 2, '.', ''), 'reason' => $grund,
            'api_refund' => false, 'api_restock' => false,
        ]);
    }

    /** Hängt eine Notiz an eine Bestellung (customer_note=false: nur im wp-admin sichtbar). */
    public function erstelleBestellNotiz(int $orderId, string $notiz, bool $fuerKunde = false): array
    {
        return $this->request('POST', '/orders/' . $orderId . '/notes', [], [
            'note' => $notiz, 'customer_note' => $fuerKunde,
        ]);
    }

    /** Löscht einen Coupon endgültig (force=true, kein Papierkorb) -- z.B. wenn ein Gutschein nicht mehr einlösbar ist. */
    public function loescheCoupon(int $externalId): array
    {
        return $this->request('DELETE', '/coupons/' . $externalId, ['force' => 'true']);
    }

    public function sucheCouponNachCode(string $code): ?array
    {
        $treffer = $this->request('GET', '/coupons', ['code' => $code]);
        return $treffer[0] ?? null;
    }

    /**
     * Sucht ein Produkt anhand der SKU -- für den Abgleich, wenn unklar ist,
     * ob ein per Batch angelegtes Produkt trotz Timeout/502 doch schon
     * existiert (siehe ShopSyncService::reconciliereOffeneFehler()).
     * @return ?int Die externe Produkt-ID, oder null wenn keine SKU-Übereinstimmung existiert.
     */
    public function sucheProduktNachSku(string $sku): ?int
    {
        $treffer = $this->request('GET', '/products', ['sku' => $sku]);
        return isset($treffer[0]['id']) ? (int)$treffer[0]['id'] : null;
    }

    /** Gleiches Prinzip wie sucheProduktNachSku(), aber für eine Variation unter einem bekannten Vater-Produkt. */
    public function sucheVariationNachSku(string $parentId, string $sku): ?int
    {
        $treffer = $this->request('GET', "/products/$parentId/variations", ['sku' => $sku]);
        return isset($treffer[0]['id']) ? (int)$treffer[0]['id'] : null;
    }

    public function aktualisiereProdukt(string $externalId, array $daten): array
    {
        return $this->request('PUT', '/products/' . $externalId, [], $daten);
    }

    /**
     * Legt/aktualisiert bis zu ~30 Produkte (Väter/Standalone) in einem
     * einzigen HTTP-Request an (WooCommerce erlaubt laut Doku bis zu 100 --
     * der genaue Wert ist bei uns in ShopSyncService::BATCH_GROESSE bewusst
     * konservativer gewählt, siehe Kommentar dort).
     *
     * @param array{create?:array,update?:array} $daten
     * @return array{create?:array,update?:array} Antwort-Arrays behalten die
     *         Reihenfolge der Anfrage bei -- ein fehlgeschlagenes Item hat an
     *         seiner Position statt der Produktdaten nur ein 'error'-Objekt,
     *         der Rest des Batches läuft trotzdem durch (kein Alles-oder-nichts).
     */
    // Erfahrungswert 2026-08-07: WooCommerce schaffte ~28 Produkte in den ersten
    // 20s (Standard-Timeout) -- 90s lässt auch einen vollen 50er-Batch inkl.
    // Netzwerk-Jitter sicher durchlaufen, statt am eigentlichen Server-Tempo
    // vorbei künstlich abzubrechen.
    private const BATCH_TIMEOUT_SEKUNDEN = 90;

    public function batchProdukte(array $daten): array
    {
        return $this->request('POST', '/products/batch', [], $daten, self::BATCH_TIMEOUT_SEKUNDEN);
    }

    /** Gleiches Prinzip wie batchProdukte(), aber für die Variationen EINES Vater-Produkts. */
    public function batchVariationen(string $parentId, array $daten): array
    {
        return $this->request('POST', "/products/$parentId/variations/batch", [], $daten, self::BATCH_TIMEOUT_SEKUNDEN);
    }

    public function erstelleKategorie(array $daten): array
    {
        return $this->request('POST', '/products/categories', [], $daten);
    }

    /** Name/Beschreibung/Oberkategorie einer bereits angelegten Kategorie nachziehen. */
    public function aktualisiereKategorie(string $externeId, array $daten): array
    {
        return $this->request('PUT', '/products/categories/' . $externeId, [], $daten);
    }

    /**
     * WooCommerce-Werkzeug "Begriffe neu zählen": Nach neu angelegten/umgehängten Kategorien
     * stimmen die gespeicherten Produktzähler der Oberkategorien nicht -- eine Oberkategorie
     * ohne eigene Produkte (z.B. Saisonales → Weihnachten) zählt dann 0 und fehlt im Shop.
     */
    public function zaehleKategorienNeu(): array
    {
        return $this->request('PUT', '/system_status/tools/recount_terms', [], [], 120);
    }

    /** Produkt endgültig löschen (force=true, kein Papierkorb) -- beim echten Löschen einer Fehleingabe im ERP. */
    public function loescheProdukt(string $externeId): array
    {
        return $this->request('DELETE', '/products/' . $externeId, ['force' => 'true']);
    }

    /** Variation eines variablen Produkts endgültig löschen. */
    public function loescheVariation(string $parentId, string $variationId): array
    {
        return $this->request('DELETE', "/products/$parentId/variations/$variationId", ['force' => 'true']);
    }

    /** Kategorie endgültig löschen (WordPress hängt evtl. Unterkategorien eine Ebene höher). */
    public function loescheKategorie(string $externeId): array
    {
        return $this->request('DELETE', '/products/categories/' . $externeId, ['force' => 'true']);
    }

    /**
     * Alle globalen Attribute des Shops (z.B. "Farbe", "Nadelstärke").
     * Wird VOR erstelleAttribut() abgefragt, um Duplikate zu vermeiden --
     * WooCommerce liefert bei doppeltem Namen zwar einen Fehler
     * (`woocommerce_rest_invalid_product_attribute_slug_already_exists`),
     * aber (anders als bei Terms) KEINE ID des bestehenden Attributs im
     * Fehler-Body zurück, ein Catch-and-reuse wie bei Terms geht hier also
     * nicht -- deshalb hier "erst nachsehen, dann anlegen".
     */
    public function listeAttribute(): array
    {
        return $this->request('GET', '/products/attributes', ['per_page' => 100]);
    }

    /** Globales Attribut (z.B. "Farbe") -- Basis für Achsen, die als Variation dienen. */
    public function erstelleAttribut(array $daten): array
    {
        return $this->request('POST', '/products/attributes', [], $daten);
    }

    /**
     * Alle Terms (Werte) eines Attributs, z.B. "Rot"/"Blau" unter "Farbe" -- mit
     * Pagination über alle Seiten (Fund 2026-07-31: bei 100+ Terms unter einem
     * Attribut lieferte nur Seite 1 zurück, wodurch der Find-or-create-Abgleich in
     * ShopSyncService::syncWerteFuerDimension() längst existierende Terms jenseits
     * der ersten 100 nicht fand und sie erneut anzulegen versuchte -> 400 term_exists
     * bei JEDEM Sync-Lauf für dieselben Werte).
     */
    public function listeAttributTerms(int $attributId): array
    {
        $alle  = [];
        $seite = 1;
        do {
            $seitenErgebnis = $this->request('GET', "/products/attributes/$attributId/terms", ['per_page' => 100, 'page' => $seite]);
            $alle = array_merge($alle, $seitenErgebnis);
            $seite++;
        } while (count($seitenErgebnis) === 100);
        return $alle;
    }

    /** Attribut-Term (z.B. "Rot" unter "Farbe") anlegen. */
    public function erstelleAttributTerm(int $attributId, array $daten): array
    {
        return $this->request('POST', "/products/attributes/$attributId/terms", [], $daten);
    }

    /** Attribut-Term nachträglich ändern (z.B. Hersteller-Beschreibung für GPSR-Kontaktdaten). */
    public function aktualisiereAttributTerm(int $attributId, string $termId, array $daten): array
    {
        return $this->request('PUT', "/products/attributes/$attributId/terms/$termId", [], $daten);
    }

    /**
     * Natives WooCommerce-"Hersteller" (Produktsicherheit-Panel) -- eine eigene
     * Entität, unabhängig vom "Hersteller"-Produktattribut. Hat eigene
     * Adress-/EU-Vertreter-Felder (formatted_address/formatted_eu_address) und
     * erzeugt automatisch eine Archivseite (/hersteller/{slug}/) sobald ein
     * Produkt per manufacturer.id zugewiesen wird.
     */
    public function listeHersteller(): array
    {
        return $this->request('GET', '/products/manufacturers', ['per_page' => 100]);
    }

    public function erstelleHersteller(array $daten): array
    {
        return $this->request('POST', '/products/manufacturers', [], $daten);
    }

    public function aktualisiereHersteller(string $externeId, array $daten): array
    {
        return $this->request('PUT', '/products/manufacturers/' . $externeId, [], $daten);
    }

    /**
     * Feste, vorinstallierte Liste von Maßeinheiten (g, kg, m, l, ...) für das
     * Grundpreis-Feature -- anders als Attribute/Hersteller nichts, das wir
     * selbst anlegen, nur ein Lookup name→id.
     */
    public function listeEinheiten(): array
    {
        return $this->request('GET', '/products/units', ['per_page' => 100]);
    }

    /** Steuerklassen des Shops ([{slug, name}, …], „standard“ inklusive). */
    public function listeSteuerklassen(): array
    {
        return $this->request('GET', '/taxes/classes');
    }

    /** Steuersätze einer Klasse ([{country, rate, …}, …]), alle Seiten (OSS-Shops haben > 100 Sätze je Klasse). */
    public function listeSteuersaetze(string $klasse): array
    {
        $alle = [];
        for ($seite = 1; $seite <= 20; $seite++) {
            $teil = $this->request('GET', '/taxes', ['class' => $klasse, 'per_page' => 100, 'page' => $seite]);
            $alle = array_merge($alle, $teil);
            if (count($teil) < 100) break;
        }
        return $alle;
    }

    public function erstelleVariation(string $parentId, array $daten): array
    {
        return $this->request('POST', "/products/$parentId/variations", [], $daten);
    }

    public function aktualisiereVariation(string $parentId, string $variationId, array $daten): array
    {
        return $this->request('PUT', "/products/$parentId/variations/$variationId", [], $daten);
    }

    /**
     * Lädt eine Bild-Datei in die WordPress-Mediathek hoch.
     *
     * Läuft über die WordPress-KERN-REST-API (`/wp-json/wp/v2/media`), NICHT
     * über WooCommerce (`/wc/v3/...`) -- Consumer-Key/Secret gilt nur für
     * WC-Routen. Braucht ein WordPress-Application-Password, weil unser ERP
     * keinen öffentlichen Endpunkt hat und WordPress Bild-URLs bei uns darum
     * nicht selbst abholen kann ("sideload") -- nur direkter Byte-Upload geht.
     *
     * @throws RuntimeException wenn kein Application-Password hinterlegt ist,
     *         die Datei nicht lesbar ist, oder der Upload fehlschlägt
     */
    /**
     * Alt-Text eines schon hochgeladenen Mediums setzen (WP-Kern-REST, Application-Password).
     * Gleiche Pause wie beim Upload, damit das Hosting nicht überlastet.
     */
    public function setzeMedienAltText(string $mediaId, string $altText): void
    {
        if (!$this->wpUsername || !$this->wpAppPassword) {
            throw new RuntimeException('Kein WordPress-Application-Password für diesen Shop hinterlegt');
        }
        if ($this->letzterMedienUpload !== null) {
            $wartezeit = self::MEDIEN_UPLOAD_PAUSE_SEKUNDEN - (microtime(true) - $this->letzterMedienUpload);
            if ($wartezeit > 0) usleep((int)round($wartezeit * 1_000_000));
        }
        $this->letzterMedienUpload = microtime(true);
        Demo::keineVerbindung('dem Online-Shop');   // Demo-Installation: nie echte Shops ansprechen
        $ch = curl_init($this->siteUrl . '/wp-json/wp/v2/media/' . rawurlencode($mediaId));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT      => self::USER_AGENT,
            CURLOPT_CUSTOMREQUEST  => 'POST',
            CURLOPT_POSTFIELDS     => json_encode(['alt_text' => $altText]),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_USERPWD        => $this->wpUsername . ':' . $this->wpAppPassword,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HEADER         => true,
        ]);
        $roh = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerGroesse = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $fehler = curl_error($ch);
        curl_close($ch);
        if ($roh === false) throw new RuntimeException("WordPress-Medien-API: $fehler");
        $header = substr($roh, 0, $headerGroesse);
        $antwort = substr($roh, $headerGroesse);
        $this->pruefeUeberlastung($httpCode, $header, $antwort);
        if ($httpCode >= 400) {
            $msg = json_decode($antwort, true)['message'] ?? $antwort;
            throw new RuntimeException("WordPress-Medien-API-Fehler ($httpCode): $msg");
        }
    }

    public function ladeBildHoch(string $dateiPfad, string $dateiname, string $altText = ''): array
    {
        if (!$this->wpUsername || !$this->wpAppPassword) {
            throw new RuntimeException('Kein WordPress-Application-Password für diesen Shop hinterlegt');
        }
        if (!is_readable($dateiPfad)) {
            throw new RuntimeException("Bilddatei nicht lesbar: $dateiPfad");
        }

        if ($this->letzterMedienUpload !== null) {
            $wartezeit = self::MEDIEN_UPLOAD_PAUSE_SEKUNDEN - (microtime(true) - $this->letzterMedienUpload);
            if ($wartezeit > 0) {
                usleep((int)round($wartezeit * 1_000_000));
            }
        }
        $this->letzterMedienUpload = microtime(true);

        $mime = mime_content_type($dateiPfad) ?: 'application/octet-stream';

        $url = $this->siteUrl . '/wp-json/wp/v2/media';
        Demo::keineVerbindung('dem Online-Shop');   // Demo-Installation: nie echte Shops ansprechen
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT      => self::USER_AGENT,
            CURLOPT_CUSTOMREQUEST  => 'POST',
            // multipart/form-data (nicht raw binary + Content-Disposition) --
            // so kann alt_text im selben Request mitgeschickt werden statt
            // eines zusätzlichen PATCH danach.
            CURLOPT_POSTFIELDS     => [
                'file'     => new CURLFile($dateiPfad, $mime, $dateiname),
                'alt_text' => $altText,
            ],
            CURLOPT_USERPWD => $this->wpUsername . ':' . $this->wpAppPassword,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HEADER => true,
        ]);

        $rohantwort = curl_exec($ch);
        $fehler = curl_error($ch);
        $fehlerNr = curl_errno($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerGroesse = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        if ($rohantwort === false) {
            if ($fehlerNr === CURLE_OPERATION_TIMEDOUT) {
                throw new ServerUeberlastetException("WordPress-Medien-Upload: Zeitüberschreitung ($fehler)");
            }
            throw new RuntimeException("WordPress-Medien-Upload fehlgeschlagen: $fehler");
        }

        $header  = substr($rohantwort, 0, $headerGroesse);
        $antwort = substr($rohantwort, $headerGroesse);

        $this->pruefeUeberlastung($httpCode, $header, $antwort);
        if ($httpCode === 429) {
            throw new RateLimitException(
                'Rate-Limit vom Hosting/Server erreicht (nicht WordPress selbst): ' . trim($antwort),
                $this->leseRetryAfterSekunden($header)
            );
        }

        $daten = json_decode($antwort, true);
        if ($httpCode >= 400) {
            $msg = $daten['message'] ?? $antwort;
            throw new RuntimeException("WordPress-Medien-API-Fehler ($httpCode): $msg");
        }

        return $daten ?? [];
    }

    /**
     * @param int $timeoutSekunden Default 20 passt für normale Einzel-Requests.
     *        Batch-Requests (siehe batchProdukte()/batchVariationen()) brauchen
     *        mehr -- Fund 2026-08-07: ein 50er-Batch lief nach 20s in den
     *        Timeout, WooCommerce hatte bis dahin aber schon 28 der 50 Produkte
     *        fertig angelegt und lief serverseitig einfach weiter (ein
     *        Client-Timeout beendet die Verbindung, nicht die Verarbeitung auf
     *        der Gegenseite). Für unseren Client sah das wie ein Totalausfall
     *        aus -- ohne Rückmeldung, welche der 50 Items durch waren, hätte
     *        ein Retry dieselben SKUs nochmal als "create" losgeschickt
     *        (WooCommerce hätte das dank SKU-Eindeutigkeit zwar abgelehnt statt
     *        echte Duplikate anzulegen, aber eben als Fehler statt als Erfolg).
     * @throws RuntimeException bei HTTP-Fehler oder Verbindungsproblem
     */
    /**
     * Aufruf des eigenen WP-Plugins „NAHTLOS Connector“ (/wp-json/nahtlos/v1/...),
     * authentifiziert per WordPress-Application-Password (wie der Medien-Upload).
     * Genutzt vom Shop-Slider (SliderService::uebertrage()).
     *
     * @throws RuntimeException bei fehlendem App-Passwort, HTTP-Fehler oder Verbindungsproblem;
     *         404 (rest_no_route) heißt: Plugin nicht installiert/aktiviert
     */
    public function connector(string $methode, string $pfad, ?array $body = null): array
    {
        return $this->wpRest($methode, '/nahtlos/v1/' . ltrim($pfad, '/'), $body);
    }

    /**
     * Der WordPress-Benutzer hinter dem Application-Password (Verbindungstest):
     * liefert u.a. username, roles und capabilities (context=edit).
     *
     * @throws RuntimeException bei fehlendem/falschem App-Passwort oder Verbindungsproblem
     */
    public function wpAktuellerBenutzer(): array
    {
        return $this->wpRest('GET', '/wp/v2/users/me?context=edit');
    }

    /** WordPress-REST-Aufruf mit Application-Password (Connector, Benutzer-Abfrage). */
    private function wpRest(string $methode, string $pfad, ?array $body = null): array
    {
        if (!$this->wpUsername || !$this->wpAppPassword) {
            throw new RuntimeException('Kein WordPress-Application-Password für diesen Shop hinterlegt');
        }
        Demo::keineVerbindung('dem Online-Shop');   // Demo-Installation: nie echte Shops ansprechen
        $ch = curl_init($this->siteUrl . '/wp-json' . $pfad);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT      => self::USER_AGENT,
            CURLOPT_CUSTOMREQUEST  => $methode,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_USERPWD        => $this->wpUsername . ':' . $this->wpAppPassword,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
        }
        $antwort  = curl_exec($ch);
        $fehler   = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($antwort === false) {
            throw new RuntimeException("Verbindung zum Shop fehlgeschlagen: $fehler");
        }
        $daten = json_decode($antwort, true);
        if ($httpCode === 404 && ($daten['code'] ?? '') === 'rest_no_route') {
            throw new RuntimeException('Das WordPress-Plugin „NAHTLOS Connector“ ist im Shop nicht installiert, nicht aktiviert oder zu alt für diese Funktion.');
        }
        if ($httpCode >= 400) {
            throw new RuntimeException("Shop-Fehler ($httpCode): " . ($daten['message'] ?? mb_substr(strip_tags($antwort), 0, 200)));
        }
        return $daten ?? [];
    }

    private function request(string $methode, string $pfad, array $query = [], ?array $body = null, int $timeoutSekunden = 20): array
    {
        $query['consumer_key'] = $this->key;
        $query['consumer_secret'] = $this->secret;
        $url = $this->baseUrl . $pfad . '?' . http_build_query($query);

        Demo::keineVerbindung('dem Online-Shop');   // Demo-Installation: nie echte Shops ansprechen
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_CUSTOMREQUEST => $methode,
            CURLOPT_TIMEOUT => $timeoutSekunden,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_HEADER => true,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
        }

        $rohantwort = curl_exec($ch);
        $fehler = curl_error($ch);
        $fehlerNr = curl_errno($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerGroesse = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        if ($rohantwort === false) {
            if ($fehlerNr === CURLE_OPERATION_TIMEDOUT) {
                throw new ServerUeberlastetException("WooCommerce: Zeitüberschreitung nach {$timeoutSekunden}s ($fehler)");
            }
            throw new RuntimeException("WooCommerce-Verbindung fehlgeschlagen: $fehler");
        }

        $header  = substr($rohantwort, 0, $headerGroesse);
        $antwort = substr($rohantwort, $headerGroesse);

        $this->pruefeUeberlastung($httpCode, $header, $antwort);
        if ($httpCode === 429) {
            throw new RateLimitException(
                'Rate-Limit vom Hosting/Server erreicht (nicht WooCommerce selbst): ' . trim($antwort),
                $this->leseRetryAfterSekunden($header)
            );
        }

        $daten = json_decode($antwort, true);
        if ($httpCode >= 400) {
            $code = $daten['code'] ?? '';
            $msg = $daten['message'] ?? $antwort;
            if ($httpCode === 404) {
                throw new WooCommerceNotFoundException("WooCommerce-API-Fehler ($httpCode, $code): $msg");
            }
            throw new RuntimeException("WooCommerce-API-Fehler ($httpCode, $code): $msg");
        }

        return $daten ?? [];
    }

    /** HTTP-Codes, bei denen der Server (bzw. das Hosting-Konto) überlastet ist statt die Anfrage abzulehnen. */
    private const UEBERLASTET_CODES = [502, 503, 504, 508];

    /** @throws ServerUeberlastetException bei 502/503/504/508 */
    private function pruefeUeberlastung(int $httpCode, string $header, string $antwort): void
    {
        if (in_array($httpCode, self::UEBERLASTET_CODES, true)) {
            throw new ServerUeberlastetException(
                "Shop-Server überlastet (HTTP $httpCode): " . mb_substr(trim(strip_tags($antwort)), 0, 150),
                $this->leseRetryAfterSekunden($header)
            );
        }
    }

    /**
     * Liest den `Retry-After`-Header (Sekunden), falls der Server einen mitschickt --
     * z.B. nginx' "429 Rate limit exceeded" schickt hier oft die Sperrdauer mit
     * (in einem Fund vom 2026-07-29 gegen indra-design.at: 3600 = 1 Stunde).
     */
    private function leseRetryAfterSekunden(string $rohHeader): ?int
    {
        if (preg_match('/^retry-after:\s*(\d+)/mi', $rohHeader, $treffer)) {
            return (int)$treffer[1];
        }
        return null;
    }
}
