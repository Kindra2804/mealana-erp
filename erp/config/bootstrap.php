<?php

$pfad = $_SERVER['SCRIPT_NAME'];
$pfadTeile = array_filter(explode('/', $pfad));
$base = ('/' . reset($pfadTeile));
define('BASE_PATH', $base);

$version = trim(file_get_contents(__DIR__ . '/../VERSION'));
define('APP_VERSION', $version);

// Online-Handbuch (📖 in der Kopfleiste). Solange es Entwurf ist, liegt es unter /entwurf/handbuch/ –
// beim Umzug nach /handbuch/ nur diese Zeile ändern.
define('HANDBUCH_URL', 'https://nahtlos.indranet.at/entwurf/handbuch/');

// Demo-Installation (config/demo.php): eigenes Sitzungs-Cookie, sonst teilt sie sich auf
// demselben Rechner (localhost/mealana + localhost/nahtlos-demo) die Anmeldung mit dem echten ERP.
require_once __DIR__ . '/../src/core/Demo.php';
require_once __DIR__ . '/../src/core/Menge.php';   // Mengen-Anzeige (7 statt 7.000)
require_once __DIR__ . '/../src/core/Datum.php';   // deutsche Monatsnamen
require_once __DIR__ . '/../src/core/Firma.php';   // Firmenname aus Einstellungen → Firma
if (Demo::aktiv() && session_status() === PHP_SESSION_NONE) {
    session_name('NAHTLOSDEMO');
}
// Demo ohne Cronjob: neuer Tag → Neuaufbau, sonst Belege seit dem letzten Aufruf nachholen
Demo::frischHalten();
