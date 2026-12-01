<?php
/** Wartelisten: einzelne Anmeldung entfernen (POST aktion=entfernen, id). */
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/shop/VerfuegbarWunschService.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aktion'] ?? '') === 'entfernen') {
    $ok = (new VerfuegbarWunschService())->entfernen((int)($_POST['id'] ?? 0), (int)($_SESSION['benutzer']['id'] ?? 0));
    $_SESSION[$ok ? 'erfolg' : 'fehler'] = $ok ? 'Anmeldung entfernt.' : 'Anmeldung nicht gefunden oder schon erledigt.';
}
header('Location: wartelisten.php');
exit;
