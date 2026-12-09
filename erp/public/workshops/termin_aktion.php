<?php
// Workshops: Termine + Vorgaben speichern (AJAX aus artikel/detail.php → Tab „Termine“)
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/workshops/WorkshopService.php';

header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['erfolg' => false, 'fehler' => 'Nur POST']);
    exit;
}

$service  = new WorkshopService();
$aktion   = (string) ($_POST['aktion'] ?? '');
$vaterId  = (int) ($_POST['vater_id'] ?? 0);
$terminId = (int) ($_POST['termin_id'] ?? 0);

try {
    switch ($aktion) {
        case 'vorgaben_speichern':
            $erg = $service->speichereVorgaben($vaterId, $_POST);
            break;
        case 'termin_anlegen':
            $erg = $service->terminAnlegen($vaterId, $_POST);
            if ($erg['erfolg']) $erg['meldung'] = 'Termin angelegt';
            break;
        case 'serie_anlegen':
            $erg = $service->serieAnlegen($vaterId, $_POST, (int) ($_POST['serie_anzahl'] ?? 0), (int) ($_POST['serie_abstand'] ?? 0));
            if (($erg['angelegt'] ?? 0) > 0) $erg['meldung'] = $erg['angelegt'] . ' Termine angelegt' . (!empty($erg['fehler']) ? ' – ' . $erg['fehler'] : '');
            break;
        case 'termin_speichern':
            $erg = $service->terminAendern($terminId, $_POST);
            if ($erg['erfolg']) $erg['meldung'] = 'Termin gespeichert';
            break;
        case 'termin_loeschen':
            $erg = $service->terminLoeschen($terminId);
            break;
        case 'termin_absagen':
            $erg = $service->terminAbsagen($terminId, (string) ($_POST['grund'] ?? ''));
            if ($erg['erfolg'] && !empty($_POST['mail'])) {
                require_once __DIR__ . '/../../src/modules/workshops/WorkshopMailService.php';
                $erg['mails'] = (new WorkshopMailService())->absageSenden($terminId, trim((string) $_POST['grund']));
            }
            break;
        case 'termin_reaktivieren':
            $erg = $service->terminReaktivieren($terminId);
            break;
        default:
            $erg = ['erfolg' => false, 'fehler' => 'Unbekannte Aktion'];
    }
} catch (Throwable $e) {
    $erg = ['erfolg' => false, 'fehler' => Fehlerseite::meldung($e)];
}
echo json_encode($erg, JSON_UNESCAPED_UNICODE);
