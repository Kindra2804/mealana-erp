<?php
/**
 * Massenaktion „An Vater hängen“ (Artikelliste → Aktion, öffnet im neuen Tab).
 * Einzelartikel, die eigentlich eine Farbe eines Vaters sind (z. B. LY-698-0096 neben LY-698), werden zu Kindern.
 * Aufruf:  POST ids[]  gewählte Einzelartikel
 * AJAX:    POST JSON {aktion: 'vorschau', ids, vorgaben: {id: {vater_nr, achse_id, wert}}}
 *          POST JSON {aktion: 'anhaengen', id, vorgabe: {vater_nr, achse_id, wert}}   (ein Artikel je Aufruf)
 * Logik: src/modules/varianten/AnVaterHaengenService.php, Oberfläche: js/an_vater_haengen.js
 */
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/varianten/AnVaterHaengenService.php';

$svc = new AnVaterHaengenService();

// ── AJAX ─────────────────────────────────────────────────────────────
if (str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    header('Content-Type: application/json');
    try {
        $in = json_decode(file_get_contents('php://input'), true) ?? [];
        if (($in['aktion'] ?? '') === 'vorschau') {
            echo json_encode(['erfolg' => true] + $svc->vorschau((array)($in['ids'] ?? []), (array)($in['vorgaben'] ?? [])));
        } elseif (($in['aktion'] ?? '') === 'anhaengen') {
            echo json_encode($svc->haengeAn((int)($in['id'] ?? 0), (array)($in['vorgabe'] ?? []), $_SESSION['benutzer']['id'] ?? null));
        } else {
            throw new RuntimeException('Unbekannte Aktion');
        }
    } catch (Throwable $e) {
        echo json_encode(['erfolg' => false, 'fehler' => Fehlerseite::meldung($e)]);
    }
    exit;
}

// ── Seite ────────────────────────────────────────────────────────────
$roh = $_POST['ids'] ?? ($_GET['ids'] ?? []);
if (is_string($roh)) $roh = explode(',', $roh);
$ids = array_values(array_unique(array_filter(array_map('intval', (array)$roh))));

$pageTitle    = 'An Vater hängen';
$activeModule = 'artikel';
require_once __DIR__ . '/../includes/shell_top.php';
?>
<div style="padding:var(--space-md);max-width:1200px">

<h2 style="margin:0 0 4px">🔗 An Vater hängen</h2>
<div style="font-size:13px;color:var(--color-text-muted);margin-bottom:var(--space-md)">
    Einzelartikel, die eigentlich eine Farbe eines Vaters sind, werden zu dessen Kindern. Der Artikel bleibt derselbe
    (Bestand, Chargen, Bilder, EAN, Preis, Verkäufe). Der Farbwert kommt beim Vater dazu, Artikelnummer und Name werden
    nach dem Schema neu gesetzt. War der Artikel als eigenes Produkt im Shop, wird es dort gelöscht – er kommt als Farbe des Vaters wieder.
    <br>Vater und Farbwert kannst du in der Vorschau ändern, dann <strong>Vorschau aktualisieren</strong>.
</div>

<?php if (!$ids): ?>
    <div class="card" style="padding:var(--space-md)">Keine Artikel gewählt. Bitte in der Artikelliste Einzelartikel anhaken und die Aktion „An Vater hängen“ wählen.</div>
<?php else: ?>
    <div id="avh-ergebnis"><div class="card" style="padding:var(--space-md)">Vorschau wird berechnet …</div></div>
    <div id="avh-aktionen" style="display:none;margin-top:var(--space-md);justify-content:flex-end;gap:12px;align-items:center">
        <span id="avh-zusammenfassung" style="font-size:13px;color:var(--color-text-muted)"></span>
        <button type="button" id="avh-aktualisieren" class="btn btn-secondary">Vorschau aktualisieren</button>
        <button type="button" id="avh-speichern" class="btn btn-primary">Anhängen</button>
    </div>
<?php endif; ?>
</div>

<script>window.AVH_IDS = <?= json_encode($ids) ?>;</script>
<script src="<?= BASE_PATH ?>/js/an_vater_haengen.js"></script>
<?php require_once __DIR__ . '/../includes/shell_bottom.php'; ?>
