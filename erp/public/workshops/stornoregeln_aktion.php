<?php
// Workshops → Stornoregeln speichern / löschen
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/workshops/StornoregelService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: stornoregeln.php'); exit; }

$service = new StornoregelService();
$id      = (int) ($_POST['id'] ?? 0);

switch ($_POST['aktion'] ?? '') {
    case 'speichern':
        $erg = $service->speichern($id ?: null, $_POST);
        if (!$erg['erfolg']) {
            $_SESSION['fehler']   = $erg['fehler'];
            $_SESSION['formdata'] = $_POST;
            header('Location: stornoregeln.php' . ($id ? '?id=' . $id : ''));
            exit;
        }
        $_SESSION['erfolg'] = 'Stornoregel gespeichert.';
        break;
    case 'loeschen':
        $erg = $service->loeschen($id);
        if (!$erg['erfolg']) {
            $_SESSION['fehler'] = $erg['fehler'];
            header('Location: stornoregeln.php?id=' . $id);
            exit;
        }
        $_SESSION['erfolg'] = 'Stornoregel gelöscht.';
        break;
}
header('Location: stornoregeln.php');
exit;
