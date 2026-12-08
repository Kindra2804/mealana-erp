<?php
/**
 * Workshops-Cronjob (Migration 276) — täglich, z. B. 05:30 Uhr.
 *
 * - Datenschutz: Teilnehmernamen 12 Monate nach dem (letzten Teil des) Termin(s) löschen
 *   (Anmeldung, Beleg und Zählung bleiben, nur der Name wird leer)
 * - Erinnerungsmails X Tage vor dem Termin (Vorgabe am Workshop, Standard 2 Tage)
 * - Terminzusagen der letzten 3 Tage nachholen, die nicht rausgingen (z. B. Mailserver kurz weg)
 * - Warteliste (Migration 279): abgelaufene Angebote → Nächste; Kontaktdaten 30 Tage nach Termin/Erledigung löschen
 *
 * Windows Task Scheduler:
 *   Programm:  C:\xampp\php\php.exe
 *   Argumente: D:\ERP\mealana\erp\cron\workshops.php
 *
 * Linux crontab:
 *   30 5 * * * php /var/www/mealana/erp/cron/workshops.php >> /var/log/mealana_cron.log 2>&1
 */

define('CRON_RUN', true);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/core/Database.php';
require_once __DIR__ . '/../src/core/Logger.php';
require_once __DIR__ . '/../src/modules/workshops/WorkshopService.php';
require_once __DIR__ . '/../src/modules/workshops/WorkshopMailService.php';
require_once __DIR__ . '/../src/modules/workshops/WorkshopWartelisteService.php';

$log = fn(string $msg) => print('[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL);

if (!WorkshopService::modulAktiv()) {
    $log('Workshops-Modul nicht lizenziert — nichts zu tun.');
    exit(0);
}

$db = Database::getInstance();
$jarvisId = (int) $db->query("SELECT id FROM benutzer WHERE username = 'system'")->fetchColumn();

$n = (new WorkshopService())->repo()->loescheAlteNamen(12);
if ($n > 0) {
    Logger::log('workshop.namen_geloescht', 'workshop_teilnehmer', null, ['anzahl' => $n], $jarvisId ?: null);
}
$log("Teilnehmernamen gelöscht (älter als 12 Monate): $n");

$mail = new WorkshopMailService();
$erg = $mail->erinnerungenSenden();
$log("Erinnerungen: {$erg['mails']} Mail(s), {$erg['ohne']} Platz/Plätze ohne Mail (kurz vorher gebucht bzw. ohne Beleg)");
if ($erg['mails']) {
    Logger::log('workshop.erinnerungen', 'workshop_teilnehmer', null, $erg, $jarvisId ?: null);
}

$n = $mail->offeneZusagenNachholen();
$log("Zusagen nachgeholt: $n");

$wl = new WorkshopWartelisteService();
$erg = $wl->ablaufPruefen();
$log("Warteliste: {$erg['abgelaufen']} Angebot(e) abgelaufen, {$erg['angeboten']} neu angeboten");
$n = $wl->alteDatenLoeschen();
if ($n > 0) {
    Logger::log('workshop.warteliste_geloescht', 'workshop_warteliste', null, ['anzahl' => $n], $jarvisId ?: null);
}
$log("Warteliste: Kontaktdaten gelöscht: $n");
