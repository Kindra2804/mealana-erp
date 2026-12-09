<?php
// Workshops: Teilnehmer pflegen (AJAX aus workshops/planung.php)
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/workshops/WorkshopService.php';

header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['erfolg' => false, 'fehler' => 'Nur POST']);
    exit;
}

$svc = new WorkshopService();
$id  = (int) ($_POST['id'] ?? 0);

try {
    switch ($_POST['aktion'] ?? '') {
        case 'name':
            $erg = $svc->namenAendern($id, (string) ($_POST['name'] ?? ''));
            break;
        case 'anwesend':
            $erg = $svc->anwesendSetzen($id, !empty($_POST['anwesend']));
            break;
        case 'storno_vorschlag':
            $erg = ['erfolg' => true] + $svc->stornoVorschlag($id);
            break;
        case 'abmelden':
            $tn  = $svc->repo()->findTeilnehmerById($id);
            $geb = trim(str_replace(',', '.', (string) ($_POST['gebuehr'] ?? '')));
            $erg = $svc->teilnehmerStornieren($id, (string) ($_POST['grund'] ?? ''),
                                              $geb === '' ? null : (float) $geb, (string) ($_POST['kulanz'] ?? ''));
            $erg['termin_id'] = $tn ? (int) $tn['termin_id'] : 0;
            // Was tun mit dem Geld? → Rückfrage im Browser (Platz bleibt bis dahin am Auftrag verrechnet)
            if ($erg['erfolg'] && $tn && $tn['auftrag_id']) {
                require_once __DIR__ . '/../../src/modules/dokumente/DokumentService.php';
                $ds = new DokumentService();
                $aid = (int) $tn['auftrag_id'];
                $a = Database::getInstance()->prepare("SELECT auftrag_nr, lieferstatus, zahlungsstatus FROM auftraege WHERE id = ?");
                $a->execute([$aid]);
                $a = $a->fetch();
                if ($a && $a['lieferstatus'] !== 'storniert') {
                    $erg['auftrag'] = [
                        'id' => $aid, 'nr' => $a['auftrag_nr'],
                        'beleg' => $ds->getRechnung($aid) || $ds->kassenbonBelege($aid),
                        'bezahlt' => in_array($a['zahlungsstatus'], ['bezahlt', 'teilbezahlt', 'ueberbezahlt'], true),
                    ];
                }
            } elseif ($erg['erfolg'] && $tn && $tn['bon_id']) {
                $b = Database::getInstance()->prepare("SELECT bon_nr FROM kassen_bons WHERE id = ?");
                $b->execute([(int) $tn['bon_id']]);
                $erg['bon_nr'] = (string) $b->fetchColumn();
            }
            break;
        case 'umbuchen':
            $erg = $svc->teilnehmerUmbuchen($id, (int) ($_POST['termin_id'] ?? 0));
            if ($erg['erfolg'] && !empty($_POST['mail'])) {
                require_once __DIR__ . '/../../src/modules/workshops/WorkshopMailService.php';
                (new WorkshopMailService())->nachUmbuchung($id);
            }
            break;
        case 'ohne_beleg':
            $namen = preg_split('/\s*,\s*/', (string) ($_POST['namen'] ?? ''));
            $erg = $svc->teilnehmerBuchen((int) ($_POST['termin_id'] ?? 0), $namen,
                ['quelle' => 'manuell', 'erstellt_von' => (int) $_SESSION['benutzer']['id']], !empty($_POST['ueberbuchen']));
            if ($erg['erfolg']) {
                Logger::log('workshop.teilnehmer_ohne_beleg', 'workshop_termine', (int) $_POST['termin_id'], ['anzahl' => count($erg['ids'])]);
            }
            break;
        default:
            $erg = ['erfolg' => false, 'fehler' => 'Unbekannte Aktion'];
    }
} catch (Throwable $e) {
    $erg = ['erfolg' => false, 'fehler' => Fehlerseite::meldung($e)];
}
echo json_encode($erg, JSON_UNESCAPED_UNICODE);
