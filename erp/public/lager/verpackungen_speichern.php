<?php
// Lager → Verpackungen: Anlegen/Bearbeiten (POST aus dem Modal in verpackungen.php)
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/verpackung/VerpackungService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: verpackungen.php');
    exit;
}

$daten = array_intersect_key($_POST, array_flip(['id', 'name', 'artikelnummer', 'ara_material', 'gewicht_g', 'meldebestand', 'aktiv']));
$ergebnis = (new VerpackungService())->speichern($daten);

if ($ergebnis['erfolg']) {
    $_SESSION['erfolg'] = 'Verpackung „' . trim($daten['name'] ?? '') . '“ gespeichert.';
} else {
    $_SESSION['fehler'] = $ergebnis['fehler'];
}
header('Location: verpackungen.php');
exit;
