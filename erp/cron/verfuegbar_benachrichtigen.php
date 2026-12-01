<?php
/**
 * „Wieder lieferbar“-Mails (Migration 267, Babsi/Jacky 2026-12-01)
 *
 * Läuft täglich um 07:00 Uhr: dann sind alle Wareneingänge des Vortags gebucht und schon bezahlte/
 * gelieferte Stückzahlen wieder weg (Reservierungen zählen nicht als verfügbar). Eine Lieferung,
 * die komplett reserviert ist, löst keine Mail aus.
 * Je E-Mail-Adresse und Shop EINE Mail mit allen wieder verfügbaren Artikeln (gebündelt).
 * Die Anmeldungen selbst holt cron/shop_sync.php alle 15 Minuten aus den Shops.
 *
 * Windows Task Scheduler (Ordner „NAHTLOS“, täglich 07:00):
 *   Programm:  C:\xampp\php\php.exe
 *   Argumente: C:\ERP\mealana\erp\cron\verfuegbar_benachrichtigen.php
 *
 * Linux crontab:
 *   0 7 * * * php /var/www/mealana/erp/cron/verfuegbar_benachrichtigen.php >> /var/log/mealana_cron.log 2>&1
 */

define('CRON_RUN', true);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/core/Database.php';
require_once __DIR__ . '/../src/core/Logger.php';
require_once __DIR__ . '/../src/modules/shop/VerfuegbarWunschService.php';

$db = Database::getInstance();
$log = fn(string $msg) => print('[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL);

// Kein $_SESSION im Cron → Systembenutzer explizit mitgeben
$systemId = (int)$db->query("SELECT id FROM benutzer WHERE username = 'system'")->fetchColumn();

try {
    (new VerfuegbarWunschService())->benachrichtigen($systemId, $log);
} catch (Throwable $e) {
    Logger::log('shop.verfuegbar_cron_fehler', null, null, ['fehler' => $e->getMessage()], $systemId, 'error');
    $log('Abgebrochen: ' . $e->getMessage());
    exit(1);
}
