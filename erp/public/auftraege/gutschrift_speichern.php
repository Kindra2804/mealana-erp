<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/dokumente/DokumentService.php';
require_once __DIR__ . '/../../src/core/Mailer.php';
require_once __DIR__ . '/../../src/core/Database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_PATH . '/auftraege/liste.php');
    exit;
}

$auftragId  = (int)($_POST['auftrag_id'] ?? 0);
$rechnungId = (int)($_POST['rechnung_id'] ?? 0);
$gsArt      = trim($_POST['gs_art'] ?? 'teilgutschrift');
$grund      = trim($_POST['grund'] ?? '');
$lagerRueck = !empty($_POST['lager_rueckbuchen']);
// Versandkosten mit erstatten: bei Stornorechnung immer, bei Korrektur auf Wunsch
$versandErstatten = $gsArt === 'vollstorno' || !empty($_POST['versand_erstatten']);
$benutzerId = (int)($_SESSION['benutzer']['id'] ?? 0);

// rechnung_id 0 = Originalbeleg ist ein Kassenbon (an der Kasse bezahlte Abholung)
if (!$auftragId || !$benutzerId) {
    $_SESSION['fehler'] = ['Ungültige Anfrage.'];
    header('Location: ' . BASE_PATH . '/auftraege/liste.php');
    exit;
}

// Positionen aus POST aufbereiten (bei Teilgutschrift)
// Server-seitige Obergrenze: menge - menge_gutgeschrieben (nicht nur der Client-max-Wert,
// der sich per direktem POST umgehen ließe) — sonst könnte eine bereits über Kasse,
// Packplatz-Retoure oder frühere Gutschrift erstattete Menge ein zweites Mal
// gutgeschrieben werden.
$positionen = [];
if ($gsArt === 'teilgutschrift' && !empty($_POST['positionen'])) {
    $db = Database::getInstance();
    foreach ($_POST['positionen'] as $item) {
        if (empty($item['aktiv'])) continue;
        $posId = (int)($item['pos_id'] ?? 0);

        $maxStmt = $db->prepare("SELECT LEAST(menge, menge_verrechnet) AS menge_verrechnet, menge_gutgeschrieben FROM auftrag_positionen WHERE id = ? AND auftrag_id = ?");
        $maxStmt->execute([$posId, $auftragId]);
        $origPos = $maxStmt->fetch(PDO::FETCH_ASSOC);
        if (!$origPos) continue; // Position gehört nicht zu diesem Auftrag — ignorieren

        $maxMenge = max(0, (int)$origPos['menge_verrechnet'] - (int)$origPos['menge_gutgeschrieben']); // nur Verrechnetes korrigierbar
        if ($maxMenge <= 0) continue; // bereits vollständig gutgeschrieben — nichts mehr offen

        $menge = min($maxMenge, max(1, (int)($item['menge'] ?? 1)));
        $positionen[] = [
            'pos_id'           => $posId,
            'menge'            => $menge,
            'steuer_prozent'   => (float)($item['steuer_prozent'] ?? 20),
            'einzelpreis_netto'=> (float)($item['einzelpreis_netto'] ?? 0),
            'artikel_id'       => (int)($item['artikel_id'] ?? 0),
        ];
    }
    if (empty($positionen)) {
        $_SESSION['fehler']   = ['Bitte mindestens eine Position auswählen.'];
        $_SESSION['formdata'] = $_POST;
        header('Location: ' . BASE_PATH . '/auftraege/gutschrift_erstellen.php?auftrag_id=' . $auftragId);
        exit;
    }
}

$service  = new DokumentService();
$ergebnis = $service->erstelleGutschrift(
    $auftragId, $rechnungId, $benutzerId,
    $gsArt, $positionen, $grund, $lagerRueck, $versandErstatten
);

if ($ergebnis['erfolg']) {
    // Gutschrift-Mail mit PDF-Anhang versenden
    versendeGutschriftMail($auftragId, $rechnungId, $gsArt, $grund, $ergebnis);

    // Workshops: gutgeschriebene Plätze freigeben bzw. Abmeldungen als erledigt markieren
    require_once __DIR__ . '/../../src/modules/auftraege/AuftragService.php';
    (new AuftragService())->workshopAbgleich($auftragId);

    $_SESSION['erfolg'] = ($gsArt === 'vollstorno' ? 'Stornorechnung ' : 'Rechnungskorrektur ') . $ergebnis['gs_nr'] . ' wurde erstellt.';
    // Zurück zum Auftrag, PDF öffnet sich im neuen Tab (vorher ersetzte es das ERP-Fenster)
    $_SESSION['dokument_oeffnen'] = BASE_PATH . '/auftraege/dokument_download.php?auftrag_id=' . $auftragId
        . '&datei=' . urlencode($ergebnis['dateiname']);
    header('Location: ' . BASE_PATH . '/auftraege/detail.php?id=' . $auftragId);
} else {
    $_SESSION['fehler']   = [$ergebnis['fehler'] ?? 'Fehler beim Erstellen der Rechnungskorrektur.'];
    $_SESSION['formdata'] = $_POST;
    header('Location: ' . BASE_PATH . '/auftraege/gutschrift_erstellen.php?auftrag_id=' . $auftragId);
}
exit;

// ── Mail-Versand ────────────────────────────────────────────────────────────

function versendeGutschriftMail(
    int    $auftragId,
    int    $rechnungId,
    string $gsArt,
    string $grund,
    array  $ergebnis
): void {
    try {
        $db     = Database::getInstance();
        $mailer = new Mailer();

        $aStmt = $db->prepare("SELECT * FROM auftraege WHERE id = :id");
        $aStmt->execute([':id' => $auftragId]);
        $auftrag = $aStmt->fetch(PDO::FETCH_ASSOC);
        if (!$auftrag) return;
        $mailer->fuerShop((int)($auftrag['shop_id'] ?? 0))->fuerPartnerAuftrag($auftrag);   // Absender des Kanals

        $kunde = json_decode($auftrag['kunden_snapshot'] ?? '{}', true) ?: [];
        $email = trim($kunde['email'] ?? '');
        if (!$email) return;

        $kundeName = trim(($kunde['vorname'] ?? '') . ' ' . ($kunde['nachname'] ?? ''));
        if (!$kundeName) $kundeName = $kunde['firma'] ?? $email;

        $einst = $db->query("
            SELECT schluessel, wert FROM system_einstellungen
            WHERE schluessel IN ('firmenname','mail_from_address')
        ")->fetchAll(PDO::FETCH_KEY_PAIR);

        // Rechnungsnummer für Referenz
        $rStmt = $db->prepare("SELECT rechnung_nr FROM rechnungen WHERE id = :id");
        $rStmt->execute([':id' => $rechnungId]);
        $rechnung = $rStmt->fetch(PDO::FETCH_ASSOC);

        // Gutschriftsbetrag aus der Gutschrift-Tabelle
        $gsStmt = $db->prepare("
            SELECT bruttobetrag FROM gutschriften WHERE gs_nr = :nr LIMIT 1
        ");
        $gsStmt->execute([':nr' => $ergebnis['gs_nr']]);
        $gsRow = $gsStmt->fetch(PDO::FETCH_ASSOC);
        // Falls gutschriften-Tabelle nicht existiert: Betrag aus rechnungen ableiten
        $bruttoGesamt = $gsRow ? (float)$gsRow['bruttobetrag'] : 0.0;

        $storagePfad = __DIR__ . '/../../storage/dokumente/' . $auftragId . '/' . $ergebnis['dateiname'];

        $mailer->sendeTemplate(
            $email,
            ($gsArt === 'vollstorno' ? 'Stornorechnung ' : 'Rechnungskorrektur ') . $ergebnis['gs_nr'],
            'mails/gutschrift_mail.html.twig',
            [
                'kunde_name'     => $kundeName,
                'auftrag_nummer' => $auftrag['auftrag_nr'],
                'gs_nr'          => $ergebnis['gs_nr'],
                'rechnung_nr'    => $rechnung['rechnung_nr'] ?? '',
                'gs_art'         => $gsArt,
                'brutto_gesamt'  => $bruttoGesamt,
                'grund'          => $grund,
                'firma_email'    => $einst['mail_from_address'] ?? '',
            ],
            [['pfad' => $storagePfad, 'name' => $ergebnis['gs_nr'] . '.pdf']]
        );

    } catch (Throwable $e) {
        error_log('[Gutschrift Mail] ' . $e->getMessage());
    }
}
