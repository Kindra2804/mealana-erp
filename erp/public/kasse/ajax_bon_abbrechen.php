<?php
/**
 * Kasse: Bon abbrechen (2026-12-17, Wunsch Jacky) – protokolliert nur.
 *
 * Der Warenkorb lebt ausschließlich im Browser (bon.php), geleert wird er dort.
 * Kein Beleg, also nichts für die RKSV zu signieren. Ohne PIN, aber im Protokoll
 * (wer, wann, welche Kasse, Positionen, Betrag), damit häufiges Abbrechen auffällt.
 */
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/core/Logger.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['erfolg' => false, 'fehler' => 'Nur POST erlaubt.']);
    exit;
}

$d = json_decode(file_get_contents('php://input'), true) ?: [];
$kasseId = (int)($d['kasse_id'] ?? 0);

// Nur das Nötigste aus dem Warenkorb ins Protokoll (keine Kundendaten außer der ID)
$positionen = [];
foreach (array_slice((array)($d['positionen'] ?? []), 0, 100) as $p) {
    $positionen[] = [
        'artnr'       => isset($p['artnr']) ? mb_substr((string)$p['artnr'], 0, 50) : null,
        'bezeichnung' => mb_substr((string)($p['bezeichnung'] ?? ''), 0, 120),
        'menge'       => (float)($p['menge'] ?? 0),
        'summe'       => round((float)($p['summe'] ?? 0), 2),
    ];
}

Logger::log('kasse.bon_abbrechen', 'kassen', $kasseId ?: null, [
    'quelle'     => !empty($d['quelle']) ? mb_substr((string)$d['quelle'], 0, 80) : 'Bon abbrechen',
    'summe'    => round((float)($d['summe'] ?? 0), 2),
    'anzahl'     => count($positionen),
    'positionen' => $positionen,
    'auftraege'  => array_map('intval', (array)($d['auftraege'] ?? [])),
    'kunden_id'  => isset($d['kunden_id']) ? (int)$d['kunden_id'] : null,
    'retouren'   => (int)($d['retouren'] ?? 0),
]);

echo json_encode(['erfolg' => true]);
