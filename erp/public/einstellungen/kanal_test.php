<?php
// Einstellungen → Kanäle → „Verbindung testen“ (AJAX, JSON).
// Testet mit den Werten aus dem Formular (auch ungespeichert); leere Felder = gespeicherten Wert nehmen.
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/shop/ShopVerbindungstest.php';

header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['erfolg' => false, 'fehler' => 'Nur POST erlaubt.']);
    exit;
}

$shopId = (int)($_POST['shop_id'] ?? 0);
$stmt = Database::getInstance()->prepare("SELECT wc_url, wc_key, wc_secret, wp_username, wp_app_password FROM shops WHERE id = ?");
$stmt->execute([$shopId]);
$gespeichert = $stmt->fetch() ?: [];
if (!$gespeichert) {
    echo json_encode(['erfolg' => false, 'fehler' => 'Kanal nicht gefunden.']);
    exit;
}

$wert = fn(string $feld) => trim((string)($_POST[$feld] ?? '')) ?: (string)($gespeichert[$feld] ?? '');

try {
    $erg = ShopVerbindungstest::pruefe(
        $wert('wc_url'), $wert('wc_key'), $wert('wc_secret'), $wert('wp_username'), $wert('wp_app_password')
    );
} catch (Throwable $e) {
    $erg = ['erfolg' => false, 'schritte' => [['name' => 'Test', 'ok' => false, 'text' => Fehlerseite::meldung($e), 'ms' => null]]];
}
echo json_encode($erg, JSON_UNESCAPED_UNICODE);
