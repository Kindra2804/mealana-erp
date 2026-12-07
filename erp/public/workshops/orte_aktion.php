<?php
// Workshops → Kursorte speichern / Standard setzen / löschen
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/workshops/WorkshopService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: orte.php'); exit; }

$repo = (new WorkshopService())->repo();
$id   = (int) ($_POST['id'] ?? 0);

switch ($_POST['aktion'] ?? '') {
    case 'speichern':
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '') {
            $_SESSION['fehler'] = 'Bitte einen Namen angeben.';
            header('Location: orte.php' . ($id ? '?id=' . $id : ''));
            exit;
        }
        $leer = fn($k, $max) => ($v = trim((string) ($_POST[$k] ?? ''))) === '' ? null : mb_substr($v, 0, $max);
        $neueId = $repo->speichereOrt($id ?: null, [
            'name' => mb_substr($name, 0, 100), 'strasse' => $leer('strasse', 150), 'plz' => $leer('plz', 10),
            'ort' => $leer('ort', 100), 'hinweis' => $leer('hinweis', 500), 'aktiv' => !empty($_POST['aktiv']) ? 1 : 0,
        ]);
        if (!$repo->standardOrtId()) $repo->setzeStandardOrt($neueId);
        Logger::log('workshop.ort_speichern', 'workshop_orte', $neueId, ['name' => $name]);
        $_SESSION['erfolg'] = 'Kursort gespeichert.';
        break;
    case 'standard':
        $repo->setzeStandardOrt($id);
        $_SESSION['erfolg'] = 'Standard-Kursort gesetzt.';
        break;
    case 'loeschen':
        $n = $repo->ortInVerwendung($id);
        if ($n > 0) {
            $_SESSION['fehler'] = "Der Kursort wird bei $n Termin(en)/Workshop(s) verwendet – bitte stattdessen auf „inaktiv“ setzen.";
            header('Location: orte.php?id=' . $id);
            exit;
        }
        $repo->loescheOrt($id);
        Logger::log('workshop.ort_loeschen', 'workshop_orte', $id);
        $_SESSION['erfolg'] = 'Kursort gelöscht.';
        break;
}
header('Location: orte.php');
exit;
