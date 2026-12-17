<?php
/**
 * Kasse: Artikelabfrage (2026-12-17) – alle Infos zu einem Artikel, ohne ihn auf den Bon zu legen.
 * GET id=<artikel_id>&lager_id=<kassenlager>. Den Artikel findet die Kasse vorher über
 * ajax_artikel.php (Scan/Suche mit Scanner-Toleranz), hier kommt nur noch die ID.
 */
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/kasse/ArtikelAbfrageService.php';
header('Content-Type: application/json');

$artikelId = (int)($_GET['id'] ?? 0);
$lagerId   = (int)($_GET['lager_id'] ?? 0);
if (!$artikelId || !$lagerId) {
    echo json_encode(['erfolg' => false, 'fehler' => 'Artikel oder Lager fehlt.']);
    exit;
}

$daten = (new ArtikelAbfrageService())->abfrage($artikelId, $lagerId);
if (!$daten) {
    echo json_encode(['erfolg' => false, 'fehler' => 'Artikel nicht gefunden.']);
    exit;
}

echo json_encode(['erfolg' => true, 'artikel' => $daten], JSON_UNESCAPED_UNICODE);
