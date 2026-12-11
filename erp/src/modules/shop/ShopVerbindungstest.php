<?php

require_once __DIR__ . '/WooCommerceClient.php';

/**
 * Verbindungstest für einen Shop-Kanal (Einstellungen → Kanäle → „Verbindung testen“).
 *
 * Prüft der Reihe nach, was der Shop-Abgleich braucht, und sagt bei jedem Schritt genau,
 * was fehlt – statt dass erst der nächste Cron-Lauf mit einer Fehlermeldung im Protokoll endet:
 *   1. Adresse    – https, Name lässt sich auflösen (IP wird angezeigt: hilfreich beim Server-Umzug)
 *   2. WooCommerce – REST-Schlüssel gültig (Systemstatus), wie meldet sich der Shop
 *   3. WordPress  – Benutzer + Anwendungspasswort gültig, darf Medien hochladen (Bilder)
 *   4. Connector  – Plugin „NAHTLOS Connector“ installiert, Version
 *
 * Entstanden 2026-12-08 beim Umzug der Woo-Shops auf den neuen Server (Jacky).
 * Ändert im Shop nichts – nur lesende Abfragen.
 */
class ShopVerbindungstest
{
    /**
     * Neueste Connector-Version, die mit dem ERP ausgeliefert wird (D:/ERP/pakete/nahtlos-connector-x.y.z.zip).
     * Bei jedem neuen Connector-Paket hier mitziehen – sonst meldet der Test keinen Hinweis „veraltet“.
     */
    public const AKTUELLER_CONNECTOR = '1.15.2';

    /**
     * @return array{erfolg: bool, schritte: list<array{name: string, ok: ?bool, text: string, ms: ?int}>}
     *         ok = true (passt), false (Fehler), null (Hinweis/übersprungen)
     */
    public static function pruefe(string $url, string $key, string $secret, ?string $wpBenutzer, ?string $wpPasswort): array
    {
        $schritte = [];
        $url = rtrim(trim($url), '/');

        // 1. Adresse
        $host = (string)parse_url($url, PHP_URL_HOST);
        if ($url === '' || $host === '') {
            $schritte[] = self::schritt('Adresse', false, 'Keine gültige Shop-Adresse eingetragen (z. B. https://shop.example.at).');
            return self::ergebnis($schritte);
        }
        if (parse_url($url, PHP_URL_SCHEME) !== 'https') {
            $schritte[] = self::schritt('Adresse', false, 'Die Adresse muss mit https:// beginnen – sonst gehen Schlüssel und Passwort unverschlüsselt durchs Netz.');
            return self::ergebnis($schritte);
        }
        $start = microtime(true);
        $ip = gethostbyname($host);
        $ms = self::ms($start);
        if ($ip === $host) {
            $schritte[] = self::schritt('Adresse', false, "„{$host}“ lässt sich nicht auflösen (DNS). Tippfehler, oder ist die Domain neu und noch nicht überall bekannt?", $ms);
            return self::ergebnis($schritte);
        }
        $schritte[] = self::schritt('Adresse', true, "{$host} → Server {$ip}", $ms);

        // 2. WooCommerce-Schlüssel
        if ($key === '' || $secret === '') {
            $schritte[] = self::schritt('WooCommerce', false, 'Consumer Key und Consumer Secret fehlen (WooCommerce → Einstellungen → Erweitert → REST-API).');
            return self::ergebnis($schritte);
        }
        $client = new WooCommerceClient($url, $key, $secret, $wpBenutzer ?: null, $wpPasswort ?: null);
        $start = microtime(true);
        try {
            $status = $client->systemStatus();
            $umg = $status['environment'] ?? [];
            $meldetSich = (string)parse_url((string)($umg['site_url'] ?? ''), PHP_URL_HOST);
            $text = 'Schlüssel gültig · WooCommerce ' . ($umg['version'] ?? '?') . ' · WordPress ' . ($umg['wp_version'] ?? '?');
            if ($meldetSich !== '' && strcasecmp($meldetSich, $host) !== 0) {
                $text .= " · Shop meldet sich als „{$meldetSich}“ (Zweitname, z. B. während eines Umzugs – in Ordnung, wenn gewollt)";
            }
            $schritte[] = self::schritt('WooCommerce', true, $text, self::ms($start));
        } catch (Throwable $e) {
            $schritte[] = self::schritt('WooCommerce', false, self::fehlerText($e->getMessage()), self::ms($start));
            return self::ergebnis($schritte);
        }

        // 3. WordPress-Benutzer + Anwendungspasswort (Bilder, Connector)
        if (!$wpBenutzer || !$wpPasswort) {
            $schritte[] = self::schritt('WordPress', false, 'WordPress-Benutzername oder Anwendungspasswort fehlt – ohne sie gehen keine Bilder, Slider, Menü und Connector-Funktionen.');
            $schritte[] = self::schritt('Connector', null, 'Übersprungen (braucht das Anwendungspasswort).');
            return self::ergebnis($schritte);
        }
        $start = microtime(true);
        try {
            $ich = $client->wpAktuellerBenutzer();
            $darfBilder = !empty($ich['capabilities']['upload_files']);
            $rollen = implode(', ', $ich['roles'] ?? []) ?: '?';
            $schritte[] = self::schritt('WordPress', $darfBilder,
                'Angemeldet als „' . ($ich['username'] ?? $wpBenutzer) . "“ ({$rollen})"
                . ($darfBilder ? ' · darf Bilder hochladen' : ' · darf KEINE Bilder hochladen – Rolle Administrator oder Shop-Manager nötig'),
                self::ms($start));
        } catch (Throwable $e) {
            $schritte[] = self::schritt('WordPress', false, self::fehlerText($e->getMessage(), true), self::ms($start));
            $schritte[] = self::schritt('Connector', null, 'Übersprungen (Anmeldung fehlgeschlagen).');
            return self::ergebnis($schritte);
        }

        // 4. NAHTLOS Connector
        $start = microtime(true);
        try {
            $c = $client->connector('GET', 'status');
            $version = (string)($c['version'] ?? '?');
            $veraltet = $version !== '?' && version_compare($version, self::AKTUELLER_CONNECTOR, '<');
            $schritte[] = self::schritt('Connector', $veraltet ? null : true,
                "NAHTLOS Connector {$version}" . ($veraltet ? ' – neuere Version ' . self::AKTUELLER_CONNECTOR . ' verfügbar (D:/ERP/pakete)' : '')
                . (!empty($c['zeitzone']) ? " · Zeitzone {$c['zeitzone']}" : ''),
                self::ms($start));
        } catch (Throwable $e) {
            $schritte[] = self::schritt('Connector', false, self::fehlerText($e->getMessage()), self::ms($start));
        }

        return self::ergebnis($schritte);
    }

    private static function schritt(string $name, ?bool $ok, string $text, ?int $ms = null): array
    {
        return ['name' => $name, 'ok' => $ok, 'text' => $text, 'ms' => $ms];
    }

    private static function ergebnis(array $schritte): array
    {
        $erfolg = !in_array(false, array_column($schritte, 'ok'), true);
        return ['erfolg' => $erfolg, 'schritte' => $schritte];
    }

    private static function ms(float $start): int
    {
        return (int)round((microtime(true) - $start) * 1000);
    }

    /** Technische Meldungen in verständliche Hinweise übersetzen (Original bleibt angehängt). */
    private static function fehlerText(string $meldung, bool $wordpress = false): string
    {
        $hinweis = match (true) {
            str_contains($meldung, 'SSL') || str_contains($meldung, 'certificate')
                => 'Das Zertifikat des Shops ist ungültig oder passt nicht zur Adresse (Let\'s Encrypt eingerichtet?).',
            str_contains($meldung, 'Could not resolve') || str_contains($meldung, 'resolve host')
                => 'Die Adresse lässt sich nicht auflösen (DNS).',
            str_contains($meldung, 'timed out') || str_contains($meldung, 'Zeitüberschreitung')
                => 'Der Shop antwortet nicht rechtzeitig (überlastet oder gesperrt?).',
            str_contains($meldung, '(401') || str_contains($meldung, 'woocommerce_rest_cannot_view') || str_contains($meldung, 'rest_not_logged_in')
                || str_contains($meldung, 'incorrect_password') || str_contains($meldung, 'invalid_username')
                => $wordpress ? 'Benutzername oder Anwendungspasswort stimmt nicht (Benutzer → Profil → Anwendungspasswörter).'
                              : 'Consumer Key oder Secret stimmt nicht oder hat keine Lese-/Schreibrechte.',
            str_contains($meldung, '(403')
                => 'Der Shop-Server sperrt die Anfrage (Sicherheits-Plugin oder Firewall des Hosters?).',
            str_contains($meldung, 'Demo-Version')
                => 'In der Demo-Version sind Verbindungen zu Shops abgeschaltet.',
            default => '',
        };
        return $hinweis !== '' ? $hinweis . ' – ' . $meldung : $meldung;
    }
}
