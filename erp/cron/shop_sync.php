<?php
/**
 * Shop-Sync-Cronjob
 *
 * Läuft alle 15 Minuten (empfohlen).
 *
 * Windows Task Scheduler:
 *   Programm:  C:\xampp\php\php.exe
 *   Argumente: D:\ERP\mealana\erp\cron\shop_sync.php
 *
 * Linux crontab (crontab -e):
 *   (jede 15.) * * * php /var/www/mealana/erp/cron/shop_sync.php >> /var/log/mealana_cron.log 2>&1
 *
 * Zwei Richtungen pro aktivem Shop (Details siehe ShopSyncService/ShopBestellungSyncService):
 *   ERP -> Shop:  fällige Artikel/Kategorien/Achsen/Hersteller/Bilder/Bestand
 *   Shop -> ERP:  neue/geänderte Bestellungen (reines Polling, kein Webhook --
 *                 das ERP hat keinen öffentlichen Endpunkt)
 *
 * Ein Fehler bei einem Shop darf die anderen Shops nicht blockieren, darum
 * beide Richtungen pro Shop in ein eigenes try/catch gefasst (gleiches
 * Prinzip wie schon innerhalb von ShopSyncService pro Artikel).
 */

define('CRON_RUN', true);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/core/Database.php';
require_once __DIR__ . '/../src/core/Logger.php';
require_once __DIR__ . '/../src/modules/shop/ShopSyncRepository.php';
require_once __DIR__ . '/../src/modules/shop/ShopSyncService.php';
require_once __DIR__ . '/../src/modules/shop/ShopBestellungSyncService.php';
require_once __DIR__ . '/../src/modules/shop/WiderrufService.php';
require_once __DIR__ . '/../src/modules/shop/VerfuegbarWunschService.php';
require_once __DIR__ . '/../src/modules/gutscheine/GutscheinService.php';
require_once __DIR__ . '/../src/core/Systemwaechter.php';

// Herzschlag für den Systemwächter: jede ERP-Seite warnt, wenn dieser Cron nicht mehr startet
// oder nie fertig wird (z.B. nach einem Server-Neustart durch Windows-Updates)
Systemwaechter::herzschlag('shop_sync', 'start');

$jarvisId = (int)Database::getInstance()
    ->query("SELECT id FROM benutzer WHERE username = 'system'")
    ->fetchColumn();

$repo             = new ShopSyncRepository();
$artikelSync      = new ShopSyncService();
$bestellungSync   = new ShopBestellungSyncService();
$widerrufService  = new WiderrufService();
$verfuegbarService = new VerfuegbarWunschService();
$gutscheinService = new GutscheinService();

// Lizenz: ohne Modul Shop kein Abgleich, sonst nur so viele Shops wie lizenziert (älteste zuerst)
require_once __DIR__ . '/../src/core/Lizenz.php';
$lizenzShops = Lizenz::anzahl('shop');
if ($lizenzShops === 0) {
    echo "Shop-Abgleich übersprungen -- Modul Shop-Anbindung nicht lizenziert
";
    exit(0);
}
// Preise mit Zeitraum (Sale-Override, Aktionsmodul): Beginn/Ende seit der letzten Änderung → Artikel neu übertragen
require_once __DIR__ . '/../src/modules/preise/PreisService.php';
$preiswechsel = PreisService::preiswechselMarkieren();
if ($preiswechsel) echo "Preiswechsel (Sale/Aktion begonnen oder beendet): $preiswechsel Artikel zum Abgleich markiert
";

// Workshops: Buchungsschluss vorbei → Bestand 0 übertragen, vergangene Termine deaktivieren
require_once __DIR__ . '/../src/modules/workshops/WorkshopService.php';
$wsWechsel = (new WorkshopService())->shopZeitwechsel();
if ($wsWechsel['schluss'] || $wsWechsel['vorbei']) echo "Workshops: {$wsWechsel['schluss']} Termin(e) Buchungsschluss, {$wsWechsel['vorbei']} vorbei (deaktiviert)
";
// Workshops-Warteliste: abgelaufene Platz-Angebote schließen, Nächste bekommt das Angebot (vor dem Abgleich → Bestand stimmt)
require_once __DIR__ . '/../src/modules/workshops/WorkshopWartelisteService.php';
$wlService = new WorkshopWartelisteService();
$wlAblauf = $wlService->ablaufPruefen();
if ($wlAblauf['abgelaufen']) echo "Workshop-Warteliste: {$wlAblauf['abgelaufen']} Angebot(e) abgelaufen, {$wlAblauf['angeboten']} neu angeboten
";

$shopNr = 0;
foreach ($repo->findAktiveShops() as $shop) {
    if (++$shopNr > $lizenzShops) {
        echo "[{$shop['slug']}] übersprungen -- Lizenz erlaubt {$lizenzShops} Shop(s)
";
        continue;
    }
    if ((int)$shop['sync_pausiert'] === 1) {
        // Bewusst vom Betreiber über die "Shop-Synchronisierung"-Seite pausiert
        // (Migration 157) -- anders als bulk_import_aktiv kein Selbst-Reset,
        // bleibt so bis er es über die UI wieder aufhebt.
        echo "[{$shop['slug']}] übersprungen -- Sync pausiert\n";
        continue;
    }

    // Sperre analog zum JTL-Komplettabgleich (siehe scripts/erstbefuellung_bilder.php) --
    // während ein manueller Bulk-Import/Komplettabgleich läuft, überspringt der Cron
    // NUR den Artikel-Teil (sonst Race Condition, doppelter Bild-Upload etc.).
    // Bestellungen + Gutscheine laufen weiter -- früher wurde der ganze Shop
    // übersprungen, bei einem stundenlangen Komplettabgleich kamen so lange gar
    // keine Bestellungen ins ERP (Fund 2026-09-30).
    $artikelGesperrt = (int)$shop['bulk_import_aktiv'] === 1;
    if ($artikelGesperrt) {
        echo "[{$shop['slug']}] Artikel übersprungen -- Bulk-Import/Komplettabgleich läuft gerade\n";
    }

    if (!$artikelGesperrt) try {
        $ergebnis = $artikelSync->syncShop($shop);
        echo "[{$shop['slug']}] Artikel: {$ergebnis['erfolg']} erfolgreich, {$ergebnis['fehler']} Fehler\n";
        // Nur bei tatsächlicher Aktivität loggen -- ein Leerlauf-Poll alle 15 Min
        // ohne Änderungen soll die Aktivitäten-Seite nicht zumüllen. Einzelne
        // Fehler sind schon als eigene 'error'-Einträge geloggt (siehe ShopSyncService),
        // das hier ist nur die Lauf-Zusammenfassung fürs schnelle Nachsehen.
        if ($ergebnis['erfolg'] > 0 || $ergebnis['fehler'] > 0) {
            Logger::log('shop.sync_lauf', 'shops', (int)$shop['id'], [
                'richtung' => 'artikel',
                'shop'     => $shop['slug'],
                'erfolg'   => $ergebnis['erfolg'],
                'fehler'   => $ergebnis['fehler'],
            ], $jarvisId, $ergebnis['fehler'] > 0 ? 'warn' : 'info');
        }
    } catch (Throwable $e) {
        Logger::log('shop.cron_fehler', 'shops', (int)$shop['id'], [
            'richtung' => 'artikel',
            'shop'     => $shop['slug'],
            'fehler'   => $e->getMessage(),
        ], $jarvisId, 'error');
        echo "[{$shop['slug']}] Artikel-Sync abgebrochen: {$e->getMessage()}\n";
    }

    try {
        $ergebnis = $bestellungSync->syncBestellungen($shop);
        echo "[{$shop['slug']}] Bestellungen: {$ergebnis['erfolg']} erfolgreich, {$ergebnis['fehler']} Fehler\n";
        if ($ergebnis['erfolg'] > 0 || $ergebnis['fehler'] > 0) {
            Logger::log('shop.sync_lauf', 'shops', (int)$shop['id'], [
                'richtung' => 'bestellungen',
                'shop'     => $shop['slug'],
                'erfolg'   => $ergebnis['erfolg'],
                'fehler'   => $ergebnis['fehler'],
            ], $jarvisId, $ergebnis['fehler'] > 0 ? 'warn' : 'info');
        }
    } catch (Throwable $e) {
        Logger::log('shop.cron_fehler', 'shops', (int)$shop['id'], [
            'richtung' => 'bestellungen',
            'shop'     => $shop['slug'],
            'fehler'   => $e->getMessage(),
        ], $jarvisId, 'error');
        echo "[{$shop['slug']}] Bestellungs-Sync abgebrochen: {$e->getMessage()}\n";
    }

    // Ungeklärte Widerrufe (Gast-Widerruf ohne passende Bestellung) zählen -- Plugin >= 1.6.0, sonst still übersprungen
    $ungeklaert = $widerrufService->zaehleUngeklaerte($shop);
    if ($ungeklaert) {
        echo "[{$shop['slug']}] Widerrufe ohne Zuordnung: {$ungeklaert}\n";
    }

    // „Benachrichtigen, wenn wieder verfügbar“: Anmeldungen abholen (Plugin >= 1.10.0, sonst still übersprungen).
    // Verschickt wird nur einmal täglich (cron/verfuegbar_benachrichtigen.php, 07:00).
    try {
        $vw = $verfuegbarService->abholen($shop, $jarvisId);
        if ($vw && ($vw['neu'] || $vw['unbekannt'])) {
            echo "[{$shop['slug']}] Wieder-verfügbar-Anmeldungen: {$vw['neu']} neu, {$vw['doppelt']} doppelt, {$vw['unbekannt']} ohne Artikel
";
        }
    } catch (Throwable $e) {
        Logger::log('shop.cron_fehler', 'shops', (int)$shop['id'], [
            'richtung' => 'verfuegbar', 'shop' => $shop['slug'], 'fehler' => $e->getMessage(),
        ], $jarvisId, 'error');
    }

    // Workshops: Warteliste-Einträge vom Formular bei ausgebuchten Terminen abholen (Plugin >= 1.13.0, sonst still übersprungen)
    try {
        $wl = $wlService->abholen($shop, $jarvisId);
        if ($wl && ($wl['neu'] || $wl['unbekannt'])) {
            echo "[{$shop['slug']}] Workshop-Warteliste: {$wl['neu']} neu, {$wl['doppelt']} doppelt, {$wl['unbekannt']} ohne Termin
";
        }
    } catch (Throwable $e) {
        Logger::log('shop.cron_fehler', 'shops', (int)$shop['id'], [
            'richtung' => 'workshop_warteliste', 'shop' => $shop['slug'], 'fehler' => $e->getMessage(),
        ], $jarvisId, 'error');
    }

    // ERP → Shop: Zahlungs-/Versandstand melden (z.B. am Packplatz versendet, an der
    // Kasse abgeholt) -- sonst blieben die Bestellungen im Shop offen.
    try {
        $st = $bestellungSync->meldeOffeneStatusAnShop($shop);
        echo "[{$shop['slug']}] Status an Shop gemeldet: {$st['gemeldet']}, Fehler: {$st['fehler']}\n";
    } catch (Throwable $e) {
        Logger::log('shop.cron_fehler', 'shops', (int)$shop['id'], [
            'richtung' => 'status', 'shop' => $shop['slug'], 'fehler' => $e->getMessage(),
        ], $jarvisId, 'error');
    }

    // Gutschein-Coupons NACH dem Bestellungs-Sync: so werden online eingelöste Codes
    // und dabei entstandene Restguthaben-Codes noch im selben Lauf abgeglichen.
    try {
        $ergebnis = $gutscheinService->syncShopCoupons($shop);
        $summe = $ergebnis['angelegt'] + $ergebnis['aktualisiert'] + $ergebnis['geloescht'];
        echo "[{$shop['slug']}] Gutscheine: {$ergebnis['angelegt']} angelegt, {$ergebnis['aktualisiert']} aktualisiert, {$ergebnis['geloescht']} gelöscht, {$ergebnis['fehler']} Fehler\n";
        if ($summe > 0 || $ergebnis['fehler'] > 0) {
            Logger::log('shop.sync_lauf', 'shops', (int)$shop['id'], [
                'richtung' => 'gutscheine', 'shop' => $shop['slug'],
            ] + $ergebnis, $jarvisId, $ergebnis['fehler'] > 0 ? 'warn' : 'info');
        }
    } catch (Throwable $e) {
        Logger::log('shop.cron_fehler', 'shops', (int)$shop['id'], [
            'richtung' => 'gutscheine', 'shop' => $shop['slug'], 'fehler' => $e->getMessage(),
        ], $jarvisId, 'error');
        echo "[{$shop['slug']}] Gutschein-Sync abgebrochen: {$e->getMessage()}\n";
    }
}

// Shop-Slider: Slides mit „solange Aktion läuft“ einmal täglich neu übertragen
// (der Aktionszeitraum kann sich geändert haben). Normale Änderungen überträgt nur der Klick im ERP.
try {
    require_once __DIR__ . '/../src/modules/slider/SliderService.php';
    (new SliderService())->cronUebertrage($jarvisId, function (string $zeile) { echo $zeile . "\n"; });
    // Shop-Menü: neu übertragen, wenn sich Kategorien geändert haben (Unterkategorien automatisch)
    require_once __DIR__ . '/../src/modules/slider/MenueService.php';
    (new MenueService())->cronUebertrage($jarvisId, function (string $zeile) { echo $zeile . "\n"; });
    // Mengen-Aktionen (4 für 12 / 3 für 2 / Paketpreise): nur wenn sich die Liste je Shop geändert hat
    // (z.B. neuer Artikel in einer Aktions-Kategorie, neu verknüpftes Woo-Produkt)
    require_once __DIR__ . '/../src/modules/aktionen/MengenAktionService.php';
    (new MengenAktionService())->uebertrageAlle($jarvisId, function (string $zeile) { echo $zeile . "\n"; });
} catch (Throwable $e) {
    Logger::log('slider.cron_fehler', null, null, ['fehler' => $e->getMessage()], $jarvisId, 'error');
    echo "Slider-Übertragung abgebrochen: {$e->getMessage()}\n";
}

// Newsletter: Anmeldungen/Bestätigungen/Abmeldungen von der Belegseite holen, Link-Schlüssel abgleichen,
// Bestätigungs-Mails (Double-Opt-in) schicken. Ohne eingerichtete Belegseite passiert nichts.
try {
    require_once __DIR__ . '/../src/modules/newsletter/NewsletterPortalService.php';
    $nlKonf = PaperlessService::konfig();   // gleiche Belegseite wie Paperless, aber ohne dessen Lizenz-Modul
    if ($nlKonf['url'] !== '' && $nlKonf['schluessel'] !== '') {
        $nl = (new NewsletterPortalService())->abgleichen($jarvisId, function (string $zeile) { echo $zeile . "\n"; });
        echo $nl['erfolg']
            ? "Newsletter: {$nl['angemeldet']} Anmeldungen, {$nl['bestaetigt']} bestätigt, {$nl['abgemeldet']} abgemeldet, {$nl['doi_mails']} Bestätigungs-Mails, {$nl['schluessel']} Link-Schlüssel\n"
            : "Newsletter-Abgleich: {$nl['fehler']}\n";
    }
} catch (Throwable $e) {
    Logger::log('newsletter.cron_fehler', null, null, ['fehler' => $e->getMessage()], $jarvisId, 'error');
    echo "Newsletter-Abgleich abgebrochen: {$e->getMessage()}\n";
}

Systemwaechter::herzschlag('shop_sync', 'ende');
