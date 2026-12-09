<?php
// Workshops: Warteliste pflegen (AJAX aus workshops/planung.php, Migration 279)
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/workshops/WorkshopWartelisteService.php';

header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['erfolg' => false, 'fehler' => 'Nur POST']);
    exit;
}

$svc = new WorkshopWartelisteService();
$id  = (int) ($_POST['id'] ?? 0);

try {
    $erg = match ($_POST['aktion'] ?? '') {
        'eintragen' => $svc->eintragen((int) ($_POST['termin_id'] ?? 0), [
            'name' => $_POST['name'] ?? '', 'email' => $_POST['email'] ?? '', 'telefon' => $_POST['telefon'] ?? '',
            'anzahl' => $_POST['anzahl'] ?? 1, 'notiz' => $_POST['notiz'] ?? '', 'quelle' => 'manuell',
        ]),
        'anbieten'  => $svc->anbieten($id),
        'zusagen'   => $svc->zusagen($id),
        'entfernen' => $svc->entfernen($id),
        default     => ['erfolg' => false, 'fehler' => 'Unbekannte Aktion'],
    };
} catch (Throwable $e) {
    $erg = ['erfolg' => false, 'fehler' => Fehlerseite::meldung($e)];
}
echo json_encode($erg, JSON_UNESCAPED_UNICODE);
