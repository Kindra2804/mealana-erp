<?php
/**
 * Shop-Test gegen das Dev-ERP: EINEN Artikel (Vater samt Kindern) in einen Live-Shop übertragen –
 * und nichts sonst. Gegenstück zu scripts/shop_test_bestellungen.php (Ablauf: Memory „Shop-Tests über Dev“).
 *
 *   php scripts/shop_test_artikel.php --shop=bio-wolle --artikel=WS-TEST-CL            → übertragen + im Katalog verstecken
 *   php scripts/shop_test_artikel.php --shop=bio-wolle --artikel=WS-TEST-CL --entfernen → im Shop endgültig löschen
 *
 * Der normale Abgleich würde auf Dev alle Artikel/Kategorien des Kanals übertragen (Dev hat sie nie an den
 * Live-Shop geschickt → doppelte Kategorien, überschriebene Produkte). Hier läuft ShopSyncService mit
 * setNurArtikel(): nur dieser Vater + Kinder, keine anderen Kategorien/Hersteller/Achsenwerte/Deaktivierten.
 * Der Artikel sollte darum KEINE Kategorie und keinen Hersteller haben (sonst werden die im Shop angelegt).
 * Sichtbarkeit „versteckt“: nicht in Shop, Kategorien, Suche – nur über den direkten Link erreichbar.
 *
 * Schutz wie beim Bestell-Skript: Kanal sync_pausiert = 1 UND bulk_import_aktiv = 1.
 */
if (PHP_SAPI !== 'cli') exit("Nur über die Kommandozeile.\n");
define('CRON_RUN', true);
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/core/Database.php';
require_once __DIR__ . '/../src/core/Logger.php';
require_once __DIR__ . '/../src/modules/shop/ShopSyncService.php';

$opt = [];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--([a-z\-]+)(?:=(.*))?$/', $arg, $m)) $opt[$m[1]] = $m[2] ?? true;
}
$db = Database::getInstance();
$_SESSION = ['benutzer' => ['id' => (int) $db->query("SELECT id FROM benutzer WHERE username = 'system'")->fetchColumn()]];

$st = $db->prepare("SELECT * FROM shops WHERE slug = ? OR nr_kuerzel = ?");
$st->execute([$opt['shop'] ?? '', $opt['shop'] ?? '']);
$shop = $st->fetch(PDO::FETCH_ASSOC);
if (!$shop) exit("Shop nicht gefunden (--shop=slug oder Kürzel).\n");
if (!$shop['wc_url'] || !$shop['wc_key'] || !$shop['wp_username']) exit("[{$shop['slug']}] Woo-Zugang oder WordPress-Benutzer fehlt (Einstellungen → Kanäle).\n");
if ((int) $shop['sync_pausiert'] !== 1 || (int) $shop['bulk_import_aktiv'] !== 1) {
    exit("[{$shop['slug']}] Schutz fehlt: Kanal muss sync_pausiert = 1 UND bulk_import_aktiv = 1 haben.\n");
}
$st = $db->prepare("SELECT id, artikelnummer, name, vaterartikel_id, hersteller_id FROM artikel WHERE artikelnummer = ?");
$st->execute([(string) ($opt['artikel'] ?? '')]);
$a = $st->fetch(PDO::FETCH_ASSOC);
if (!$a || $a['vaterartikel_id']) exit("Artikel nicht gefunden oder ist ein Kind (--artikel=<Nummer des Vaters/Einzelartikels>).\n");
$id = (int) $a['id'];
$client = new WooCommerceClient($shop['wc_url'], $shop['wc_key'], $shop['wc_secret'], $shop['wp_username'], $shop['wp_app_password']);
$ext = fn() => $db->query("SELECT external_id FROM artikel_shops WHERE artikel_id = $id AND shop_id = " . (int) $shop['id'])->fetchColumn();

if (!empty($opt['entfernen'])) {
    $e = $ext();
    if ($e) {
        $client->loescheProdukt((string) $e);   // force = endgültig, Variationen gehen mit
        echo "Im Shop gelöscht: Produkt $e\n";
    }
    // Zuordnung auf Dev zurücksetzen (Kinder mit): beim nächsten Test wird neu angelegt
    $db->prepare("UPDATE artikel_shops SET external_id = NULL, sync_status = 'pending' WHERE shop_id = ? AND artikel_id IN (SELECT id FROM artikel WHERE id = ? OR vaterartikel_id = ?)")
       ->execute([$shop['id'], $id, $id]);
    exit("Dev-Zuordnung zurückgesetzt.\n");
}

$kat = (int) $db->query("SELECT COUNT(*) FROM artikel_kategorien WHERE artikel_id = $id")->fetchColumn();
if ($kat || $a['hersteller_id']) {
    exit("{$a['artikelnummer']} hat " . ($kat ? "$kat Kategorie(n)" : '') . ($kat && $a['hersteller_id'] ? ' und ' : '') . ($a['hersteller_id'] ? 'einen Hersteller' : '')
       . " – die würden im Live-Shop angelegt. Für den Test bitte entfernen.\n");
}
// Vater + Kinder dem Kanal zuordnen und fällig machen
$zu = $db->prepare("INSERT INTO artikel_shops (artikel_id, shop_id, aktiv, sync_status) VALUES (?, ?, 1, 'pending')
                    ON DUPLICATE KEY UPDATE aktiv = 1, sync_status = 'pending'");
foreach ($db->query("SELECT id FROM artikel WHERE (id = $id OR vaterartikel_id = $id) AND aktiv = 1")->fetchAll(PDO::FETCH_COLUMN) as $aid) {
    $zu->execute([$aid, $shop['id']]);
}
$db->exec("UPDATE artikel SET aktualisiert_am = NOW() WHERE id = $id OR vaterartikel_id = $id");

$sync = new ShopSyncService();
$sync->setNurArtikel([$id]);
$erg = $sync->syncShop($shop, 100, null, true);
echo "Übertragen: " . json_encode(array_intersect_key($erg, array_flip(['erfolg', 'fehler'])), JSON_UNESCAPED_UNICODE) . "\n";
$e = $ext();
if (!$e) exit("Kein Produkt im Shop angelegt – Fehler im Protokoll (Logbuch) ansehen.\n");
$p = $client->aktualisiereProdukt((string) $e, ['catalog_visibility' => 'hidden']);
echo "Produkt $e, Sichtbarkeit: {$p['catalog_visibility']}\nLink: {$p['permalink']}\n";
