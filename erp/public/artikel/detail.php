<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/artikel/ArtikelService.php';
require_once __DIR__ . '/../../src/modules/partner/ArtikelEigentumService.php';
require_once __DIR__ . '/../../src/modules/artikel/BilderRepository.php';
require_once __DIR__ . '/../../src/modules/aktionen/AktionenService.php';
require_once __DIR__ . '/../../src/modules/varianten/VariantenService.php';
require_once __DIR__ . '/../../src/modules/lieferanten/LieferantenService.php';
require_once __DIR__ . '/../../src/modules/lager/LagerService.php';
require_once __DIR__ . '/../../src/modules/preise/PreisService.php';
require_once __DIR__ . '/../../src/modules/achsen/AchsenService.php';
require_once __DIR__ . '/../../src/modules/artikel/MerkmaleRepository.php';
require_once __DIR__ . '/../../src/modules/shop/ShopSyncRepository.php';
require_once __DIR__ . '/../../src/modules/import/ArtikelBenennung.php';

$id = (int) ($_GET['id'] ?? 0);

$service = new ArtikelService();
$variantenService  = new VariantenService();
$lieferantenService = new LieferantenService();
$achsen            = $variantenService->findAchsenByArtikelId($id);
$werte             = $variantenService->findWerteByArtikelId($id);
$existingKombis    = $variantenService->findExistingKombinationen($id);
$zeigeInaktive = isset($_GET['inaktive']) && $_GET['inaktive'] == '1';
$kinder        = $service->getKinderFuerArtikel($id, true);
$artikel       = $service->getDetailArtikel($id);
$kategorien    = $service->getKategorienFuerArtikel($id);
$codes         = $service->getCodesByArtikelId($id);
$lieferanten   = $service->getLieferantenFuerArtikel($id);
$alleKategorien  = $service->getAlleKategorien();
$kategorienBaum  = $service->getKategorienBaum();
$zugewieseneIds  = array_column($kategorien, 'id');
$artikelTypen    = $service->getAllArtikelTypen();
$alleEinheiten   = $service->getAllEinheiten();
$alleHersteller  = $service->getAllHersteller();
$steuerklassen   = $service->getAllSteuerklassen();

$db_detail = \Database::getInstance();
$artikelGruppen = $db_detail->query("
    SELECT id, konto_nr, name FROM artikel_gruppen WHERE aktiv = 1 ORDER BY sortierung, konto_nr
")->fetchAll();
$downloadLimitStandard = (string)($db_detail->query("
    SELECT wert FROM system_einstellungen WHERE schluessel = 'download_limit_standard'
")->fetchColumn() ?: '');

$variantenService  = new VariantenService();
$achsen            = $variantenService->findAchsenByArtikelId($id);
$werte             = $variantenService->findWerteByArtikelId($id);
$existingKombis    = $variantenService->findExistingKombinationen($id);
$alleLieferanten   = $lieferantenService->findAll();

$achsService        = new AchsenService();
$alleGlobalenAchsen = $achsService->findAll();

$lagerService       = new LagerService();
// Lagerplätze für Stamm-/Nachfüllplatz-Auswahl (gruppiert nach Lager)
$lagerplatzOptionen = [];
foreach ($lagerService->getAlleLagerplaetze(0, 1) as $lpOpt) {
    $lagerplatzOptionen[$lpOpt['lager_name']][] = $lpOpt;
}
// Vater: Plätze hängen an den Varianten -- haben alle denselben, diesen vorauswählen
if (count($kinder) > 0) {
    $lpStmt = Database::getInstance()->prepare("SELECT COUNT(DISTINCT COALESCE(stammplatz_id,0)) AS n_s, MAX(stammplatz_id) AS s,
        COUNT(DISTINCT COALESCE(nachfuellplatz_id,0)) AS n_n, MAX(nachfuellplatz_id) AS n FROM artikel WHERE vaterartikel_id = ?");
    $lpStmt->execute([$id]);
    $lpK = $lpStmt->fetch(PDO::FETCH_ASSOC);
    if ((int)$lpK['n_s'] === 1) $artikel['stammplatz_id']     = $lpK['s'];
    if ((int)$lpK['n_n'] === 1) $artikel['nachfuellplatz_id'] = $lpK['n'];
}
$lagerGruppen       = $lagerService->getLagerBestandChargen($id);
$chargenFuerArtikel = $lagerService->getChargenFuerArtikel($id);

// Chargen-Liste bereinigen: nur Chargen mit tatsächlichem Bestand zeigen (sonst stehen
// nach Jahren zig längst verkaufte 0-Stück-Chargen mit in der Liste). Die Charge=NULL-Zeile
// (Bestand ohne Zuordnung) ist bei chargenpflichtigen Artikeln eine echte Datenqualitäts-
// Warnung und bleibt sichtbar, bei normalen Artikeln ist sie der Regelfall und wird ausgeblendet.
foreach ($lagerGruppen as &$lg) {
    $lg['chargen'] = array_values(array_filter($lg['chargen'], function ($ch) use ($artikel) {
        if ((float)$ch['bestand'] <= 0) return false;
        if ($ch['charge'] === null && empty($artikel['charge_pflicht'])) return false;
        return true;
    }));
}
unset($lg);
$bewegungslog  = $lagerService->getBewegungslog($id);
$alleLager     = $lagerService->getAlleLager();

$preisService        = new PreisService();
$kundengruppenPreise = $preisService->getKundengruppenPreise($id);
$staffelpreise       = $preisService->getStaffelpreise($id);
$preisAktionen       = $preisService->getAktionenFuerArtikel($id);
$saleOverrides       = $preisService->getSaleOverridesFuerArtikel($id);

$zustandsArtikelListe = ($artikel && empty($artikel['zustand_vater_id']))
    ? $service->getZustandsArtikelFuerDetail($id)
    : [];

$istKind = !empty($artikel['vaterartikel_id']);
// Workshop (Migration 276): Termine statt Varianten-Tab, nur mit Lizenz „workshops“
$istWorkshop = !$istKind && !empty($artikel['artikeltyp_ist_workshop']) && Lizenz::hat('workshops');
// Bewusst aus der echten DB-Verknüpfung abgeleitet, nicht mehr aus dem
// URL-Parameter "von_vater" -- der ging beim direkten Öffnen eines Kindes
// (Suche, Liste) oder nach dem Speichern verloren, obwohl die Verknüpfung
// selbst die ganze Zeit besteht (Jacky-Fund 2026-08-05).
$vaterId = (int) ($artikel['vaterartikel_id'] ?? 0);

$shopSyncRepo = new ShopSyncRepository();
$kanaeleFuerArtikel = $id ? $shopSyncRepo->findKanalStatusFuerArtikel($id) : [];

// Für die Kategorie-Chips: nur Shops, in denen der Artikel effektiv aktiv ist, sind
// überhaupt relevant für eine Kategorie-Ausnahme (siehe [[project_shop_sync]] Migration 159).
$aktiveKanaeleFuerKatChips = array_values(array_filter($kanaeleFuerArtikel, function ($k) {
    return (int)$k['eigener_status'] && (int)$k['vater_status'];
}));
$kategorieShopAusschluesse = $id ? $shopSyncRepo->findKategorieShopAusschluesseFuerArtikel($id) : [];

/**
 * Zeilen fürs Kanal-Dropdown im Actionbar-Button "Im Shop ▼".
 * Drei Zustände: effektiv an (grün), eigener Wunsch an aber Vater aus (orange,
 * "wartet auf Vater"), aus (grau). Klick toggelt immer den eigenen Wunsch-Status.
 */
function renderKanalPanelZeilen(array $kanaele): string
{
    if (empty($kanaele)) {
        return '<div style="padding:8px;color:var(--color-text-muted);font-size:12px">Keine Shops konfiguriert</div>';
    }
    $html = '';
    foreach ($kanaele as $k) {
        $eigener  = (int)$k['eigener_status'];
        $vaterOk  = (int)$k['vater_status'];
        $effektiv = $eigener && $vaterOk;
        if ($effektiv) {
            [$stateClass, $stateLabel] = ['chip-aktiv', 'An'];
        } elseif ($eigener && !$vaterOk) {
            [$stateClass, $stateLabel] = ['chip-auslauf', 'wartet auf Vater'];
        } else {
            [$stateClass, $stateLabel] = ['chip-inaktiv', 'Aus'];
        }
        $fehlerIcon = $k['sync_status'] === 'error'
            ? ' <span title="' . htmlspecialchars($k['fehler_meldung'] ?? 'Sync-Fehler') . '" style="color:var(--color-danger)">⚠</span>'
            : '';
        $html .= '<div class="kanal-panel-zeile" onclick="kanalToggle(' . (int)$k['shop_id'] . ', ' . ($eigener ? 'false' : 'true') . ')">'
            . '<span>' . htmlspecialchars($k['name']) . $fehlerIcon . '</span>'
            . '<span class="chip ' . $stateClass . '">' . $stateLabel . '</span>'
            . '</div>';
    }
    return $html;
}

$merkmaleRepo        = new MerkmaleRepository();
$artikeltypId        = $artikel ? (int)$artikel['artikeltyp_id'] : null;

$bilderRepo = new BilderRepository();
$bilder     = $bilderRepo->findByArtikelId($id);
$merkmaleFuerTyp     = $merkmaleRepo->findFuerArtikeltyp($artikeltypId);
$artikelMerkmale     = $merkmaleRepo->findByArtikelId($id);
$gesetzteWertIds     = array_column($artikelMerkmale, 'merkmal_wert_id');

// Standard-Lieferant für Marge
$stdLieferant = null;
foreach ($lieferanten as $l) {
    if ($l['standard_lieferant']) {
        $stdLieferant = $l;
        break;
    }
}

// Standard-KG-Preis für Marge + Grundpreis
$kgEndkunde   = null;
$standardKgId = null;
foreach ($kundengruppenPreise as $kp) {
    if ($kp['ist_standard']) {
        $standardKgId = (int)$kp['id'];
        if ($kp['netto_vk'] !== null) $kgEndkunde = $kp;
        break;
    }
}
$effektiverPreis = $standardKgId ? $preisService->getEffektiverPreis($id, $standardKgId) : null;

// Marge berechnen. Vater ohne eigenen Lieferanten: EK der ersten Farbe mit Standard-Lieferant
// (Handbuch-Durchsicht #41 – die Lieferanten hängen bei Garnen an den Farben)
$margeQuelle = null;
if (!$stdLieferant && !empty($kinder)) {
    $stMarge = Database::getInstance()->prepare("
        SELECT al.netto_ek, k.artikelnummer
        FROM artikel_lieferanten al
        JOIN artikel k ON k.id = al.artikel_id
        WHERE k.vaterartikel_id = :id AND al.standard_lieferant = 1 AND al.netto_ek > 0
        ORDER BY k.aktiv DESC, k.artikelnummer
        LIMIT 1");
    $stMarge->execute(['id' => $id]);
    if ($mz = $stMarge->fetch(PDO::FETCH_ASSOC)) {
        $stdLieferant = ['netto_ek' => $mz['netto_ek']];
        $margeQuelle  = $mz['artikelnummer'];
    }
}
$margeInfo = null;
if ($stdLieferant && (float)$stdLieferant['netto_ek'] > 0 && $kgEndkunde && (float)$kgEndkunde['netto_vk'] > 0) {
    $nEk = (float)$stdLieferant['netto_ek'];
    $nVk = (float)$kgEndkunde['netto_vk'];
    $margeInfo = ['prozent' => ($nVk - $nEk) / $nVk * 100, 'absolut' => $nVk - $nEk];
}

// Grundpreis berechnen
$grundpreisAnzeige = null;
$gpGarnKg = ($artikel['artikeltyp'] ?? '') === 'GARN' && mb_strtolower((string)($artikel['inhalt_einheit'] ?? '')) === 'g';
if (
    $artikel['grundpreis_anzeigen'] && (float)($artikel['inhalt_menge'] ?? 0) > 0
    && ($gpGarnKg || (float)($artikel['grundpreis_bezugsmenge'] ?? 0) > 0) && (float)($artikel['brutto_vk'] ?? 0) > 0
) {
    if ($gpGarnKg) {
        // Garn immer je kg – wie Shop und Preisschild (Preisauszeichnung Wolle)
        $gpWert = (float)$artikel['brutto_vk'] / (float)$artikel['inhalt_menge'] * 1000;
        $grundpreisAnzeige = number_format($gpWert, 2, ',', '.') . ' € / kg';
    } else {
        $gpWert = (float)$artikel['brutto_vk'] / (float)$artikel['inhalt_menge'] * (float)$artikel['grundpreis_bezugsmenge'];
        $gpBez  = rtrim(rtrim(number_format((float)$artikel['grundpreis_bezugsmenge'], 3, ',', '.'), '0'), ',');
        $grundpreisAnzeige = number_format($gpWert, 2, ',', '.') . ' € / ' . $gpBez . ' ' . ($artikel['inhalt_einheit'] ?? '');
    }
}

$lagerGesamtBestand = array_sum(array_column($lagerGruppen, 'gesamt'));
// Kopfzeile beim Vater: Summe der Varianten (sind oben schon samt Bestand geladen, kostet keine Abfrage)
$kopfBestand     = !empty($kinder) ? array_sum(array_map(fn($k) => (float)$k['gesamtbestand'], $kinder)) : $lagerGesamtBestand;
$kopfBestandText = !empty($kinder) ? ' <span style="font-weight:400;color:var(--color-text-muted)">(alle Varianten)</span>' : '';
$lagerAnzahlLager   = count($lagerGruppen);
$lagerAnzahlChargen = array_sum(array_map(fn($lg) => count($lg['chargen']), $lagerGruppen));

$ean_gtin13 = '';
foreach ($codes as $c) {
    if ($c['typ'] === 'GTIN13') {
        $ean_gtin13 = $c['code'];
        break;
    }
}

if ($artikel === false) {
    echo 'Artikel nicht gefunden!';
    exit;
}

$flashErfolg   = $_SESSION['erfolg']  ?? null;
$flashFehler   = $_SESSION['fehler']   ?? null;
$flashHinweis  = $_SESSION['hinweis'] ?? null;
unset($_SESSION['erfolg'], $_SESSION['fehler'], $_SESSION['hinweis']);

// Aktionspreis-Modal: wenn offene Preise für diesen Artikel vorliegen
$aktionspreisOffen = null;
if (!empty($_SESSION['aktionspreis_offen']) && $_SESSION['aktionspreis_offen']['artikel_id'] === $id) {
    $aktSvc = new AktionenService();
    $aktRepo = $aktSvc->getRepo();
    $alleKg  = $aktRepo->getAlleKundengruppen();
    $subAchsenRaw = $aktRepo->getSubAchsenFuerArtikel([$id]);
    $subAchsen = [];
    foreach ($subAchsenRaw as $sa) {
        $subAchsen[] = ['id' => $sa['achse_id'], 'name' => $sa['achse_name']];
    }
    // Vorhandene Preise pro Aktion laden (für Vorbefüllung)
    $aktionenMitPreisen = [];
    foreach ($_SESSION['aktionspreis_offen']['aktionen'] as $akt) {
        $akt['vorhandene_preise'] = $aktRepo->getExistingPreiseFuerArtikel((int)$akt['aktion_id'], $id);
        $aktionenMitPreisen[] = $akt;
    }
    $aktionspreisOffen = [
        'aktionen'      => $aktionenMitPreisen,
        'kundengruppen' => $alleKg,
        'sub_achsen'    => $subAchsen,
        'mwst_satz'     => (float)($artikel['steuersatz'] ?? 20),
    ];
    unset($_SESSION['aktionspreis_offen']);
}


if (!function_exists('formatBestand')) {
    function formatBestand(int|float|string $wert): string
    {
        $v = (float) $wert;
        return $v == (int) $v
            ? number_format($v, 0, ',', '.')
            : number_format($v, 3, ',', '.');
    }
}

function kartesischesProdukt(array $arrays): array
{
    $result = [
        []
    ]; // startet mit einer leeren Kombination

    foreach ($arrays as $group) {
        $newResult = [];
        foreach ($result as $existing) {
            foreach ($group as $item) {
                $newResult[] = array_merge($existing, [$item]);
            }
        }
        $result = $newResult;
    }

    return $result;
}

// Werte nach achse_id gruppieren
$werteProAchse = [];
foreach ($werte as $w) {
    $werteProAchse[$w['achse_id']][] = $w;
}

$zugewieseneAchsenIds = array_column($achsen, 'achse_id');
$wertIdsInUse         = $variantenService->findWertIdsInUse($id);
$wertIdsInUseSet      = array_flip($wertIdsInUse);

// Achsenhierarchie für Generator aufbauen -- geteilte Logik mit dem
// Shop-Sync (VariantenService::baueAchsenDimensionen(), siehe dort für die
// Begründung der Union-Regel bei Sub-Achsen). Name-Lookup MUSS aus ALLEN
// globalen Achsen kommen (nicht nur den zugewiesenen), falls eine Parent-Achse
// selbst nicht direkt zugewiesen ist.
// Konfigurierbare Artikel bekommen NIE Kind-Artikel generiert (siehe "Konfigurierbar"-Checkbox
// oben) -- die kartesische Kombinatorik hier komplett überspringen, sonst rechnet/rendert diese
// Seite bei vielen Optionsgruppen (z.B. Schilder-Konfigurator) zehntausende Kombinationen und
// hängt sich auf (real passiert: >92.000 Kombis bei Durchmesser×Farbe1×Farbe2×Hintergrund).
$istKonfigurierbar = (bool)($artikel['ist_konfigurierbar'] ?? 0);

$achseNamenMap = [];
foreach ($achsen as $a) {
    $achseNamenMap[(int)$a['achse_id']] = $a['im_kindnamen_anzeigen'] ? $a['name'] : '';
}

$neueKombis       = [];
$vorhandeneKombis = [];

// Eigener Bestand eines (künftigen) Vaters: muss beim Varianten-Erstellen an ein Kind übergeben werden
$eigenBestandZeilen = !$istKind ? $lagerService->eigenerBestandZeilen($id) : [];
$eigenBestandSumme  = array_sum(array_map(fn($z) => (float)$z['bestand'], $eigenBestandZeilen));
$eigenBestandText   = implode(', ', array_map(
    fn($z) => $z['lager_name'] . ' ' . rtrim(rtrim(number_format((float)$z['bestand'], 3, ',', ''), '0'), ',')
              . ($z['charge'] !== null ? ' (Charge ' . $z['charge'] . ')' : ''),
    $eigenBestandZeilen
));

if (!$istKonfigurierbar) {
    $alleAchsenNamenMap = array_column($alleGlobalenAchsen, 'name', 'id');
    $dimensionen        = $variantenService->baueAchsenDimensionen($achsen, $werte, $alleAchsenNamenMap);
    $alleKombis         = !empty($dimensionen) ? kartesischesProdukt(array_column($dimensionen, 'werte')) : [];

    $existing = $variantenService->findExistingKombinationen($id);

    // Bestehende Wert-ID-Sets als Lookup bauen
    $existingKeys = [];
    foreach ($existing as $e) {
        $existingKeys[$e['wert_ids']] = $e;  // key: "1,3" → artikel-daten
    }

    // Kombis aufteilen
    foreach ($alleKombis as $kombi) {
        // Wert-IDs aus dieser Kombi extrahieren, sortieren, als String
        $ids = array_map(fn($w) => $w['id'], $kombi);
        sort($ids);
        $key = implode(',', $ids);

        if (isset($existingKeys[$key])) {
            $vorhandeneKombis[] = ['kombi' => $kombi, 'artikel' => $existingKeys[$key]];
        } else {
            $neueKombis[] = ['kombi' => $kombi, 'key' => $key];
        }
    }
}

$pageTitle    = htmlspecialchars($artikel['name']);
$activeModule = 'artikel';

$abbrechenUrl  = $istKind ? "detail.php?id={$vaterId}&tab=varianten" : 'liste.php';
$abbrechenText = $istKind ? '← Zum Vater-Artikel' : 'Abbrechen';
$weRueckkehrInput = $istKind
    ? '<input type="hidden" name="we_rueckkehr" form="stammdaten-form" value="' . BASE_PATH . '/artikel/detail.php?id=' . $vaterId . '&tab=varianten">'
    : '';

$kanalPanelHtml = renderKanalPanelZeilen($kanaeleFuerArtikel);

// Eigentümer (Migration 237): Hauptfirma oder Partner mit "verkauft online" -- Anzeige + Wechsel im Konfigurator
$eigSt = Database::getInstance()->prepare("SELECT a.partner_id, p.name FROM artikel a LEFT JOIN partner p ON p.id = a.partner_id WHERE a.id = ?");
$eigSt->execute([(int) $artikel['id']]);
$eigentuemer = $eigSt->fetch(PDO::FETCH_ASSOC) ?: ['partner_id' => null, 'name' => null];

// Kuvert-Etikett (js/kuvert_etikett.js) -- vorerst nur bei fertigen Schildern (Migr. 232)
$kuvertKnopf = '';
$kuvertSt = Database::getInstance()->prepare("SELECT 1 FROM konfig_fertige_artikel WHERE artikel_id = ?");
$kuvertSt->execute([(int) $artikel['id']]);
if ($kuvertSt->fetchColumn()) {
    $kuvertKnopf = '<div class="actionbar-sep"></div>'
        . '<button type="button" class="btn btn-secondary btn-sm" onclick="kuvertEtikettDialog([' . (int) $artikel['id'] . '])">🖨 Kuvert-Etikett</button>'
        . '<script src="' . BASE_PATH . '/js/kuvert_etikett.js"></script>';
}

// Knöpfe Deaktivieren/Aktivieren + Löschen (status_setzen.php). Löschen ist endgültig und nur möglich,
// wenn mit dem Artikel noch nie etwas passiert ist -- sonst Hinweis "nur deaktivieren".
$loeschSperren = $service->loeschSperren($id);
$istAktiv      = (int) $artikel['aktiv'] === 1;
$statusKnopf   = $istAktiv
    ? '<button type="submit" form="status-form" name="aktion" value="deaktivieren" class="btn btn-secondary btn-sm" style="color:var(--color-warning)"'
        . ' onclick="return confirm(' . ($istKind ? "'Diese Variante deaktivieren?'" : "'Artikel deaktivieren? Aktive Varianten werden mit deaktiviert.'") . ')">Deaktivieren</button>'
    : '<button type="submit" form="status-form" name="aktion" value="aktivieren" class="btn btn-secondary btn-sm" style="color:var(--color-success)">Aktivieren</button>';
if ($loeschSperren) {
    $sperrText   = htmlspecialchars(json_encode("Löschen nicht möglich – der Artikel wurde schon benutzt:\n• "
        . implode("\n• ", $loeschSperren) . "\n\nBitte stattdessen deaktivieren."), ENT_QUOTES);
    $loeschKnopf = '<button type="button" class="btn btn-danger btn-sm" style="opacity:.55" title="Schon benutzt – nur Deaktivieren möglich"'
        . ' onclick="alert(' . $sperrText . ')">Löschen</button>';
} else {
    $loeschFrage = htmlspecialchars(json_encode($artikel['artikelnummer'] . " endgültig löschen?\n\n"
        . "Der Artikel wurde noch nie benutzt und wird komplett entfernt (auch im Shop). Das kann nicht rückgängig gemacht werden."), ENT_QUOTES);
    $loeschKnopf = '<button type="submit" form="status-form" name="aktion" value="loeschen" class="btn btn-danger btn-sm"'
        . ' title="Noch nie benutzt – wird endgültig entfernt (auch im Shop)"'
        . ' onclick="return confirm(' . $loeschFrage . ')">Löschen</button>';
}
$statusForm = '<form id="status-form" method="post" action="status_setzen.php" style="display:none"><input type="hidden" name="id" value="' . (int) $id . '"></form>';

$actionBarContent = <<<HTML
{$statusForm}
<div class="actionbar-left">
    <button form="stammdaten-form" type="submit" class="btn btn-primary btn-sm">💾 Speichern</button>
    <a href="{$abbrechenUrl}" class="btn btn-secondary btn-sm">{$abbrechenText}</a>
    {$weRueckkehrInput}
    <div class="actionbar-sep"></div>
    {$statusKnopf}
    <div class="spalten-picker-wrap" style="display:inline-block">
        <button type="button" id="kanal-btn" class="btn btn-secondary btn-sm" style="color:#0a6ebd">Im Shop ▼</button>
        <div class="spalten-panel" id="kanal-panel" style="min-width:220px">
            <div class="spalten-panel-titel">Verkaufskanäle</div>
            <div id="kanal-panel-inhalt">{$kanalPanelHtml}</div>
        </div>
    </div>
    {$kuvertKnopf}
</div>
<span id="unsaved-banner" class="unsaved-indicator">ungespeicherte Änderungen</span>
<div class="actionbar-right">
    {$loeschKnopf}
</div>
HTML;

$sidebarItems = [
    ['type' => 'back', 'label' => $istKind ? 'zum Vater-Artikel' : 'zur Liste', 'href' => $istKind ? BASE_PATH . "/artikel/detail.php?id={$vaterId}&tab=varianten" : BASE_PATH . '/artikel/liste.php'],
    ['type' => 'separator'],
    ['type' => 'context', 'artNr' => $artikel['artikelnummer'], 'name' => $artikel['name']],
    ['type' => 'separator'],
    ['type' => 'nav', 'icon' => '📋', 'label' => 'Stammdaten',  'href' => '#stammdaten',  'active' => true],
    ['type' => 'nav', 'icon' => '💲', 'label' => 'Preise',      'href' => '#preise'],
    ['type' => 'nav', 'icon' => '📦', 'label' => 'Lager',       'href' => '#lager'],
    ['type' => 'nav', 'icon' => '🖼',  'label' => 'Bilder',      'href' => '#bilder'],
    ['type' => 'nav', 'icon' => '🏷',  'label' => 'Merkmale',    'href' => '#merkmale'],
    ['type' => 'nav', 'icon' => '🚚', 'label' => 'Lieferanten', 'href' => '#lieferanten'],
    ['type' => 'separator'],
    ['type' => 'nav', 'icon' => '🌐', 'label' => 'SEO', 'href' => '#seo'],
    ['type' => 'grayed', 'icon' => '📊', 'label' => 'Statistik'],
];
if (!$istKind) {
    array_splice($sidebarItems, 5, 0, [['type' => 'nav', 'icon' => '🎨', 'label' => 'Varianten', 'href' => '#varianten', 'badge' => count($kinder)]]);
}

require_once __DIR__ . '/../includes/shell_top.php';

?>

<div class="article-header">
    <?php if (!empty($bilder)): ?>
        <img class="article-header-thumb" style="object-fit:cover"
            src="<?= BASE_PATH ?>/uploads/artikel/<?= $id ?>/<?= htmlspecialchars($bilder[0]['dateiname']) ?>"
            alt="<?= htmlspecialchars($bilder[0]['alt_text']) ?>">
    <?php else: ?>
        <div class="article-header-thumb" style="background: #e8eef7;"></div>
    <?php endif; ?>
    <div>
        <div class="article-header-name"><?= htmlspecialchars($artikel['name']) ?></div>
        <div class="article-header-meta">
            <?= htmlspecialchars($artikel['artikelnummer']) ?>
            &nbsp;|&nbsp; <?= htmlspecialchars($artikel['artikeltyp']) ?>
            &nbsp;|&nbsp; <?= htmlspecialchars($artikel['hersteller'] ?? '–') ?>
        </div>
        <div style="display:flex;gap:var(--space-lg);margin-top:4px;font-size:12px;align-items:center;flex-wrap:wrap">
            <?php $hatAktivAktion = $effektiverPreis && in_array($effektiverPreis['quelle'], ['sale', 'aktion']); ?>
            <span>
                VK: <strong<?= $hatAktivAktion ? ' style="text-decoration:line-through;color:var(--color-text-muted);font-weight:normal"' : '' ?>><?= $artikel['brutto_vk'] ? number_format((float)$artikel['brutto_vk'], 2, ',', '.') . ' €' : '–' ?></strong>
            </span>
            <?php if ($hatAktivAktion): ?>
                <span style="display:inline-flex;align-items:center;gap:5px;background:#FFF8E1;border:1px solid #FFB300;border-radius:6px;padding:2px 10px;color:#E65100">
                    🔥 <strong>Aktion aktiv</strong>
                    <?php if ($effektiverPreis['info']): ?>
                        <span style="color:var(--color-text-muted)">·</span> <?= htmlspecialchars($effektiverPreis['info']) ?>
                    <?php endif; ?>
                    <?php if ($effektiverPreis['bis']): ?>
                        <span style="color:var(--color-text-muted)">·</span> bis <?= date('d.m.Y', strtotime($effektiverPreis['bis'])) ?>
                    <?php endif; ?>
                    <span style="color:var(--color-text-muted)">·</span> <strong><?= number_format((float)$effektiverPreis['brutto_vk'], 2, ',', '.') ?> €</strong>
                </span>
            <?php endif; ?>
            <span>
                Bestand: <strong style="<?= $kopfBestand <= 0 ? 'color:var(--color-danger)' : '' ?>"><?= formatBestand($kopfBestand) ?></strong><?= $kopfBestandText ?>
            </span>
        </div>
    </div>
    <div class="article-header-toggle">
        <span style="width:10px;height:10px;border-radius:50%;background:<?= $artikel['aktiv'] ? '#28a745' : '#dc3545' ?>;display:inline-block"></span>
        <?= $artikel['aktiv'] ? 'Aktiv' : 'Inaktiv' ?>
    </div>
</div>
<?php if ($flashErfolg): ?>
    <div class="success-banner" id="flash-php">✓ <?= htmlspecialchars(is_array($flashErfolg) ? implode(', ', $flashErfolg) : $flashErfolg) ?></div>
<?php endif; ?>
<?php if ($flashFehler): ?>
    <div class="error-banner" id="flash-php-err">✗ <?= htmlspecialchars(is_array($flashFehler) ? implode(' · ', $flashFehler) : $flashFehler) ?></div>
<?php endif; ?>
<?php if ($flashHinweis): ?>
    <div id="flash-php-hinweis" style="background:#eff6ff;border:1px solid #93c5fd;color:#1e40af;padding:10px 16px;margin:var(--space-sm) var(--space-md) 0;border-radius:6px;font-size:13px">
        ℹ <?= htmlspecialchars(is_array($flashHinweis) ? implode(' · ', $flashHinweis) : $flashHinweis) ?>
    </div>
<?php endif; ?>
<div id="ajax-flash" style="display:none;margin:var(--space-sm) var(--space-md) 0"></div>
<div class="tab-bar">
    <a class="tab active" href="#" onclick="zeigeTab('stammdaten',this);return false;">Stammdaten</a>
    <?php if ($istWorkshop): ?>
        <a class="tab" href="#" onclick="zeigeTab('termine',this);return false;">🎓 Termine</a>
    <?php endif; ?>
    <?php if (!$istKind && !$istWorkshop): ?>
        <a class="tab" href="#" onclick="zeigeTab('varianten',this);return false;">
            Varianten <?php if (count($kinder) > 0): ?><span class="badge"><?= count($kinder) ?></span><?php endif; ?>
        </a>
    <?php endif; ?>
    <a class="tab" href="#" onclick="zeigeTab('preise',this);return false;">Preise</a>
    <a class="tab" href="#" onclick="zeigeTab('lager',this);return false;">Lager</a>
    <a class="tab" href="#" onclick="zeigeTab('bilder',this);return false;">Bilder</a>
    <?php if (!empty($artikel['artikeltyp_ist_download'])): ?>
        <a class="tab" href="#" onclick="zeigeTab('download',this);return false;">Download</a>
    <?php endif; ?>
    <a class="tab" href="#" onclick="zeigeTab('merkmale',this);return false;">Merkmale</a>
    <a class="tab" href="#" onclick="zeigeTab('lieferanten',this);return false;">Lieferanten</a>
    <a class="tab" href="#" onclick="zeigeTab('seo',this);return false;">SEO</a>
</div>

<div style="padding: var(--space-md)">

    <div id="tab-stammdaten">
        <form id="stammdaten-form" action="aktualisieren.php" method="POST">
            <input type="hidden" name="id" value="<?= $id ?>">
            <?php /* SEO-Felder: nicht im Wireframe, aber Daten-Erhalt bis SEO-Tab gebaut wird 
            <input type="hidden" name="meta_titel" value="<?= htmlspecialchars($artikel['meta_titel']       ?? '') ?>">
            <input type="hidden" name="meta_description" value="<?= htmlspecialchars($artikel['meta_description'] ?? '') ?>">
            <input type="hidden" name="url_slug" value="<?= htmlspecialchars($artikel['url_slug']         ?? '') ?>">
            */ ?>
            <input type="hidden" name="zustand_vater_id" value="<?= (int)($artikel['zustand_vater_id'] ?? 0) ?: '' ?>">

            <!-- Kern-Daten + Einstellungen -->
            <div style="display:grid;grid-template-columns:1fr 280px;gap:var(--space-md);align-items:start;min-width:0">

                <div class="card" style="min-width:0">
                    <div class="form-section">
                        <div class="form-section-header">Kern-Daten</div>

                        <div class="form-group">
                            <label class="form-label">Bezeichnung *</label>
                            <input type="text" name="name" class="erp-input" style="width:100%"
                                value="<?= htmlspecialchars($artikel['name']) ?>" required>
                        </div>

                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-md)">
                            <div class="form-group">
                                <label class="form-label">Art.-Nr. *</label>
                                <input type="text" name="artikelnummer" class="erp-input" style="width:100%"
                                    value="<?= htmlspecialchars($artikel['artikelnummer']) ?>" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label">EAN / GTIN</label>
                                <input type="text" name="ean_gtin13" class="erp-input" style="width:100%"
                                    maxlength="13" value="<?= htmlspecialchars($ean_gtin13) ?>">
                            </div>
                        </div>

                        <?php if (empty($artikel['artikel_gruppe_id'])): ?>
                            <div style="background:#fef3c7;border-left:3px solid #f59e0b;padding:8px 12px;margin-bottom:10px;border-radius:4px;font-size:12px">
                                ⚠ Dieser Artikel hat noch <strong>keine Artikelgruppe</strong> — bitte unten zuordnen und speichern.
                            </div>
                        <?php endif; ?>

                        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:var(--space-md)">
                            <div class="form-group">
                                <label class="form-label">Hersteller</label>
                                <select name="hersteller_id" class="erp-select" style="width:100%">
                                    <option value="">– kein Hersteller –</option>
                                    <?php foreach ($alleHersteller as $h): ?>
                                        <option value="<?= $h['id'] ?>"
                                            <?= (string)($artikel['hersteller_id'] ?? '') === (string)$h['id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($h['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Steuerklasse *</label>
                                <select name="steuerklasse_id" class="erp-select" style="width:100%">
                                    <?php foreach ($steuerklassen as $s): ?>
                                        <option value="<?= $s['id'] ?>"
                                            <?= (string)($artikel['steuerklasse_id'] ?? '') === (string)$s['id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($s['name']) ?> (<?= $s['satz'] ?>%)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Artikelgruppe *</label>
                                <select name="artikel_gruppe_id" class="erp-select" style="width:100%;<?= empty($artikel['artikel_gruppe_id']) ? 'border-color:#f59e0b' : '' ?>">
                                    <option value="">– bitte wählen –</option>
                                    <?php foreach ($artikelGruppen as $ag): ?>
                                        <option value="<?= $ag['id'] ?>"
                                            <?= (string)($artikel['artikel_gruppe_id'] ?? '') === (string)$ag['id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($ag['konto_nr'] . ' – ' . $ag['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-md)">
                            <div class="form-group">
                                <label class="form-label">Artikeltyp *</label>
                                <select name="artikeltyp" class="erp-select" style="width:100%"
                                    onchange="document.getElementById('gutschein-typ-hinweis').hidden = this.value !== 'GUTSCHEIN'">
                                    <option value="">– bitte wählen –</option>
                                    <?php foreach ($artikelTypen as $typ): ?>
                                        <option value="<?= htmlspecialchars($typ['code']) ?>"
                                            <?= ($artikel['artikeltyp'] ?? '') === $typ['code'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($typ['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div id="gutschein-typ-hinweis" style="font-size:12px;color:var(--color-text-muted);margin-top:4px"
                                    <?= ($artikel['artikeltyp'] ?? '') === 'GUTSCHEIN' ? '' : 'hidden' ?>>
                                    Gutschein-Artikel: Betrag wird beim Verkauf frei eingegeben, Steuerklasse wird beim Speichern automatisch auf steuerfrei gesetzt (USt erst bei Einlösung).
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Einheit</label>
                                <select name="einheit_id" class="erp-select" style="width:100%">
                                    <?php foreach ($alleEinheiten as $e): ?>
                                        <option value="<?= $e['id'] ?>"
                                            <?= (string)($artikel['einheit_id'] ?? '') === (string)$e['id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($e['name']) ?>
                                            <?= $e['kuerzel'] ? '(' . htmlspecialchars($e['kuerzel']) . ')' : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Kategorie</label>
                            <div style="display:flex;align-items:center;gap:var(--space-sm);flex-wrap:wrap">
                                <div id="kat-chips" style="display:flex;gap:var(--space-sm);flex-wrap:wrap">
                                    <?php foreach ($alleKategorien as $k): ?>
                                        <?php if (in_array($k['id'], $zugewieseneIds)): ?>
                                            <div style="display:flex;flex-direction:column;align-items:flex-start;gap:2px">
                                                <span class="chip chip-aktiv"><?= htmlspecialchars($k['name']) ?></span>
                                                <input type="hidden" name="kategorien[]" value="<?= $k['id'] ?>">
                                                <?php if ($aktiveKanaeleFuerKatChips): ?>
                                                    <div style="display:flex;gap:2px">
                                                        <?php foreach ($aktiveKanaeleFuerKatChips as $kanal): ?>
                                                            <?php
                                                            $ausgeschlossen = isset($kategorieShopAusschluesse[$k['id'] . '_' . $kanal['shop_id']]);
                                                            $badgeCls = $ausgeschlossen ? 'chip chip-inaktiv' : 'chip chip-aktiv';
                                                            ?>
                                                            <span class="kat-kanal-badge <?= $badgeCls ?>"
                                                                  style="font-size:10px;padding:1px 5px;cursor:pointer"
                                                                  data-artikel-id="<?= $id ?>"
                                                                  data-kategorie-id="<?= $k['id'] ?>"
                                                                  data-shop-id="<?= $kanal['shop_id'] ?>"
                                                                  data-ausgeschlossen="<?= $ausgeschlossen ? '1' : '0' ?>"
                                                                  title="<?= $ausgeschlossen ? 'In ' . htmlspecialchars($kanal['name']) . ' ausgeblendet — klicken zum Einblenden' : 'In ' . htmlspecialchars($kanal['name']) . ' sichtbar — klicken zum Ausblenden' ?>"
                                                                  onclick="katKanalToggle(this)">S<?= (int)$kanal['shop_id'] ?></span>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                                <button type="button" class="btn btn-secondary btn-sm" onclick="katModalOeffnen()">📁 Ändern</button>
                            </div>
                            <?php if ($aktiveKanaeleFuerKatChips): ?>
                                <div style="font-size:11px;color:var(--color-text-muted);margin-top:4px">S1/S2/… = Kanäle, in denen der Artikel aktiv ist. Klick blendet diese Kategorie nur für den jeweiligen Kanal aus.</div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Einstellungen + Zustand (eine Card mit Divider, wie im Wireframe) -->
                <div class="card">
                    <div class="form-section">
                        <div class="form-section-header">Einstellungen</div>
                        <label class="form-check">
                            <input type="checkbox" name="aktiv" value="1"
                                <?= ($artikel['aktiv'] ?? 0) ? 'checked' : '' ?>>
                            Aktiv
                        </label>
                        <label class="form-check">
                            <input type="checkbox" name="ueberverkauf_erlaubt" value="1"
                                <?= ($artikel['ueberverkauf_erlaubt'] ?? 0) ? 'checked' : '' ?>>
                            Überverkauf erlaubt
                        </label>
                        <label class="form-check">
                            <input type="checkbox" name="ist_auslaufartikel" value="1"
                                <?= ($artikel['ist_auslaufartikel'] ?? 0) ? 'checked' : '' ?>>
                            Auslaufartikel
                        </label>
                        <label class="form-check">
                            <input type="checkbox" name="ist_hervorgehoben" value="1"
                                <?= ($artikel['ist_hervorgehoben'] ?? 0) ? 'checked' : '' ?>>
                            Hervorheben (Featured-Badge im Shop)
                        </label>
                        <label class="form-check">
                            <input type="checkbox" name="charge_pflicht" value="1"
                                <?= ($artikel['charge_pflicht'] ?? 0) ? 'checked' : '' ?>>
                            Chargenpflicht
                        </label>

                        <hr style="border:none;border-top:1px solid var(--color-border);margin:var(--space-sm) 0">

                        <div class="form-section-header" style="margin-top:var(--space-sm)">Zustand</div>
                        <select name="zustand" class="erp-select" style="width:100%">
                            <option value="neu" <?= ($artikel['zustand'] ?? '') === 'neu' ? 'selected' : '' ?>>Neu (Standard)</option>
                            <option value="gebraucht" <?= ($artikel['zustand'] ?? '') === 'gebraucht' ? 'selected' : '' ?>>Gebraucht (GEB)</option>
                            <option value="generalueberholt" <?= ($artikel['zustand'] ?? '') === 'generalueberholt' ? 'selected' : '' ?>>Generalüberholt (GUE)</option>
                            <option value="beschaedigt" <?= ($artikel['zustand'] ?? '') === 'beschaedigt' ? 'selected' : '' ?>>Beschädigt (BSC)</option>
                            <option value="retour" <?= ($artikel['zustand'] ?? '') === 'retour' ? 'selected' : '' ?>>Retour (RET)</option>
                            <option value="demo" <?= ($artikel['zustand'] ?? '') === 'demo' ? 'selected' : '' ?>>Demo (DMO)</option>
                            <option value="muster" <?= ($artikel['zustand'] ?? '') === 'muster' ? 'selected' : '' ?>>Muster (MST)</option>
                            <option value="ausstellungsstueck" <?= ($artikel['zustand'] ?? '') === 'ausstellungsstueck' ? 'selected' : '' ?>>Ausstellungsstück (AST)</option>
                        </select>

                        <hr style="border:none;border-top:1px solid var(--color-border);margin:var(--space-sm) 0">

                        <div class="form-section-header" style="margin-top:var(--space-sm)">Lieferzeit</div>
                        <?php
                        // Migr. 282: am Vater/Einzelartikel einstellbar, Kinder übernehmen sie vom Vater
                        require_once __DIR__ . '/../../src/modules/shop/LieferzeitService.php';
                        $lzInfo  = (new LieferzeitService())->ermittle($id);
                        $lzModus = $artikel['lieferzeit_modus'] ?? 'berechnet';
                        ?>
                        <?php if ($istKind): ?>
                            <input type="hidden" name="lieferzeit_text" value="<?= htmlspecialchars($artikel['lieferzeit_text'] ?? '') ?>">
                            <div style="font-size:12px">Kommt vom Vater-Artikel.</div>
                        <?php else: ?>
                            <select name="lieferzeit_modus" class="erp-input" style="width:100%"
                                    onchange="document.getElementById('lz-text').style.display = this.value === 'manuell' ? '' : 'none'">
                                <?php foreach (LieferzeitService::MODI as $wert => $label): ?>
                                    <option value="<?= $wert ?>" <?= $lzModus === $wert ? 'selected' : '' ?>><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="text" name="lieferzeit_text" id="lz-text" class="erp-input" style="width:100%;margin-top:4px;<?= $lzModus === 'manuell' ? '' : 'display:none' ?>"
                                placeholder="Werktage (z.B. 21) oder Text (z.B. ab KW 38)"
                                value="<?= htmlspecialchars($artikel['lieferzeit_text'] ?? '') ?>">
                        <?php endif; ?>
                        <div style="font-size:11px;color:var(--color-text-muted);margin-top:4px;line-height:1.5">
                            Lagernd: <?= htmlspecialchars($lzInfo['lagernd'] ? (string)$lzInfo['text'] : (new LieferzeitService())->text($id, null, true)) ?><br>
                            Nicht lagernd: <?= htmlspecialchars((string)$lzInfo['nachbestellt']) ?>
                            <span title="<?= htmlspecialchars($lzInfo['quelle']) ?>">(<?= htmlspecialchars($lzInfo['quelle']) ?>)</span>
                            <?= empty($artikel['ueberverkauf_erlaubt']) ? '<br><em>Ohne Überverkauf: nicht lagernd = ausverkauft, keine Lieferzeit.</em>' : '' ?><br>
                            Gilt im Shop und auf Belegen. Bearbeitungszeit + Standard-Lieferzeit: Einstellungen → Kanäle.
                        </div>
                    </div>
                </div>
            </div>

            <!-- Beschreibung -->
            <div class="card" style="margin-top:var(--space-md)">
                <div class="form-section">
                    <div class="form-section-header">Beschreibung</div>

                    <div class="form-group">
                        <label class="form-label">Kurzbeschreibung</label>
                        <textarea id="kurzbeschreibung" name="kurzbeschreibung"
                            class="erp-input" style="width:100%"><?= htmlspecialchars($artikel['kurzbeschreibung'] ?? '') ?></textarea>

                    </div>
                    <div class="form-group">
                        <label class="form-label">Langbeschreibung</label>
                        <textarea id="beschreibung" name="beschreibung" class="erp-input" style="width:100%;height:120px"><?= htmlspecialchars($artikel['beschreibung'] ?? '') ?></textarea>
                    </div>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-md)">
                        <div class="form-group">
                            <label class="form-label">Technische Details</label>
                            <textarea name="technische_details" class="erp-input" style="width:100%;height:80px"><?= htmlspecialchars($artikel['technische_details'] ?? '') ?></textarea>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Interne Notiz (nie öffentlich)</label>
                            <textarea name="beschreibung_intern" class="erp-input" style="width:100%;height:80px"><?= htmlspecialchars($artikel['beschreibung_intern'] ?? '') ?></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Physisch + Logistik -->
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-md);margin-top:var(--space-md)">

                <div class="card">
                    <div class="form-section">
                        <div class="form-section-header">Physisch</div>

                        <div class="form-row">
                            <label class="form-label">Gewicht Artikel (kg)</label>
                            <input type="number" step="0.001" name="gewicht_artikel" class="erp-input"
                                value="<?= $artikel['gewicht_artikel'] ?? '' ?>">
                        </div>
                        <div class="form-row">
                            <label class="form-label">Gewicht Versand (kg)</label>
                            <input type="number" step="0.001" name="gewicht_versand" class="erp-input"
                                value="<?= $artikel['gewicht_versand'] ?? '' ?>">
                        </div>
                        <div class="form-row">
                            <label class="form-label">L × B × H (mm)</label>
                            <div style="display:flex;gap:var(--space-sm)">
                                <input type="number" name="laenge" class="erp-input" style="width:72px"
                                    placeholder="L" value="<?= $artikel['laenge'] ?? '' ?>">
                                <input type="number" name="breite" class="erp-input" style="width:72px"
                                    placeholder="B" value="<?= $artikel['breite'] ?? '' ?>">
                                <input type="number" name="hoehe" class="erp-input" style="width:72px"
                                    placeholder="H" value="<?= $artikel['hoehe'] ?? '' ?>">
                            </div>
                        </div>
                        <div class="form-row">
                            <label class="form-label">Inhalt Menge</label>
                            <input type="number" step="0.001" name="inhalt_menge" class="erp-input"
                                value="<?= $artikel['inhalt_menge'] ?? '' ?>">
                        </div>
                        <div class="form-row">
                            <label class="form-label">Inhalt Einheit (g, ml…)</label>
                            <input type="text" name="inhalt_einheit" class="erp-input"
                                value="<?= htmlspecialchars($artikel['inhalt_einheit'] ?? '') ?>">
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="form-section">
                        <div class="form-section-header">Logistik / Grundpreis</div>

                        <div class="form-row">
                            <label class="form-label">Herkunftsland</label>
                            <input type="text" name="herkunftsland" class="erp-input" maxlength="2"
                                value="<?= htmlspecialchars($artikel['herkunftsland'] ?? '') ?>">
                        </div>
                        <div class="form-row">
                            <label class="form-label">TARIC-Code</label>
                            <input type="text" name="taric_code" class="erp-input"
                                value="<?= htmlspecialchars($artikel['taric_code'] ?? '') ?>">
                        </div>
                        <div class="form-row">
                            <label class="form-label">Grundpreis Bezugsmenge</label>
                            <div style="display:flex;align-items:center;gap:var(--space-xs)">
                                <input type="number" name="grundpreis_bezugsmenge" class="erp-input"
                                    value="<?= $artikel['grundpreis_bezugsmenge'] ?? 100 ?>">
                                <span style="font-size:13px;color:var(--color-text-muted)">g</span>
                            </div>
                        </div>
                        <div class="form-row">
                            <label class="form-label">Grundpreis im Shop</label>
                            <label class="form-check" style="margin:0">
                                <input type="checkbox" name="grundpreis_anzeigen" value="1"
                                    <?= ($artikel['grundpreis_anzeigen'] ?? 0) ? 'checked' : '' ?>>
                                anzeigen
                            </label>
                        </div>
                    </div>
                </div>

                <?php if (!empty($artikel['artikeltyp_teilbar'])): ?>
                <div class="card">
                    <div class="form-section">
                        <div class="form-section-header">Mindestabnahme (Shop)</div>

                        <?php
                        $mabEinheit = $artikel['inhalt_einheit'] ?? '';
                        $typMin = $artikel['mindestabnahme_default'] ?? null;
                        $typIntervall = $artikel['abnahmeintervall_default'] ?? null;
                        $typHinweis = ($typMin !== null && (float)$typMin > 0)
                            ? "Typ-Vorgabe: {$typMin}{$mabEinheit} Mindestabnahme, " . ($typIntervall ?: $typMin) . "{$mabEinheit} Intervall"
                            : 'Für diesen Artikeltyp ist noch keine Typ-Vorgabe hinterlegt (Einstellungen → Mindestabnahme).';
                        ?>
                        <div class="form-row">
                            <label class="form-label">Regel</label>
                            <select name="mindestabnahme_modus" class="erp-select" onchange="mindestabnahmeModusToggle(this.value)">
                                <option value="erbt_typ" <?= ($artikel['mindestabnahme_modus'] ?? 'erbt_typ') === 'erbt_typ' ? 'selected' : '' ?>>Typ-Vorgabe übernehmen</option>
                                <option value="eigene_werte" <?= ($artikel['mindestabnahme_modus'] ?? '') === 'eigene_werte' ? 'selected' : '' ?>>Eigene Werte</option>
                                <option value="deaktiviert" <?= ($artikel['mindestabnahme_modus'] ?? '') === 'deaktiviert' ? 'selected' : '' ?>>Keine Mindestabnahme</option>
                            </select>
                        </div>
                        <div class="form-row">
                            <div></div>
                            <div style="font-size:12px;color:var(--color-text-muted)"><?= htmlspecialchars($typHinweis) ?></div>
                        </div>
                        <div id="mindestabnahme_eigene_werte" class="<?= ($artikel['mindestabnahme_modus'] ?? '') === 'eigene_werte' ? '' : 'versteckt' ?>">
                            <div class="form-row">
                                <label class="form-label">Mindestabnahme (<?= htmlspecialchars($mabEinheit) ?: 'Inhalt-Einheit' ?>)</label>
                                <input type="number" step="0.001" name="mindestabnahme" class="erp-input"
                                    value="<?= $artikel['mindestabnahme'] ?? '' ?>">
                            </div>
                            <div class="form-row">
                                <label class="form-label">Abnahmeintervall (<?= htmlspecialchars($mabEinheit) ?: 'Inhalt-Einheit' ?>)</label>
                                <input type="number" step="0.001" name="abnahmeintervall" class="erp-input"
                                    value="<?= $artikel['abnahmeintervall'] ?? '' ?>">
                            </div>
                            <div class="form-row">
                                <div></div>
                                <div style="font-size:12px;color:var(--color-text-muted)">
                                    Angabe in der Inhalt-Einheit dieses Artikels (aktuell "<?= htmlspecialchars($mabEinheit) ?>", siehe Inhalt Menge oben) -- nicht in "Stück".
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>

        </form>
    </div>

    <?php if (!$istKind): ?>
        <div id="tab-varianten" class="versteckt">

            <!-- Panel Switcher -->
            <div style="display:flex; gap:var(--space-sm); margin-bottom:var(--space-md)">
                <button type="button" class="btn btn-primary btn-sm" id="var-btn-gen"
                    onclick="varPanel('gen')">◀ Achsen &amp; Generator</button>
                <button type="button" class="btn btn-secondary btn-sm" id="var-btn-kinder"
                    onclick="varPanel('kinder')">Kinder-Liste ▶</button>
                <?php if (!empty($neueKombis)): ?>
                    <span style="margin-left:var(--space-sm); font-size:12px; color:var(--color-text-muted); align-self:center">
                        💡 <?= count($neueKombis) ?> neue Kombinationen möglich
                    </span>
                <?php endif; ?>
            </div>

            <!-- Panel: Achsen & Generator -->
            <div id="var-panel-gen">
                <?php if (!empty($eigenBestandZeilen) && !empty($kinder)): ?>
                    <!-- Vater hat noch eigenen Bestand, obwohl es Varianten gibt → unsichtbar, an Kind übergeben -->
                    <div class="card" style="margin-bottom:var(--space-md); border-left:4px solid #3182CE; background:#EBF8FF">
                        <div style="font-size:13px; margin-bottom:var(--space-sm)">
                            <strong style="color:#2B6CB0">!</strong>
                            Dieser Artikel hat noch <strong>eigenen Lagerbestand</strong> (<?= htmlspecialchars($eigenBestandText) ?>).
                            Weil er Varianten hat, wird dieser Bestand nirgends angezeigt oder verkauft — bitte an die richtige Variante übergeben.
                        </div>
                        <form action="bestand_an_variante.php" method="POST" style="display:flex; gap:var(--space-sm); align-items:center; flex-wrap:wrap"
                              onsubmit="return confirm('Gesamten eigenen Bestand an die gewählte Variante übergeben?')">
                            <input type="hidden" name="artikel_id" value="<?= $id ?>">
                            <select name="kind_id" class="erp-select" required>
                                <option value="">— Variante wählen —</option>
                                <?php foreach ($kinder as $k): ?>
                                    <option value="<?= (int)$k['id'] ?>"><?= htmlspecialchars($k['artikelnummer'] . ' – ' . $k['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-primary btn-sm">Bestand übergeben</button>
                        </form>
                    </div>
                <?php endif; ?>
                <!-- Konfigurator Card -->
                <div class="card" style="margin-bottom:var(--space-md)">
                    <div class="form-section-header">Konfigurator</div>
                    <label style="font-size:13px; display:flex; align-items:center; gap:var(--space-xs)">
                        <input type="checkbox" id="konfigurator-checkbox"
                            onchange="konfiguratorToggle(this.checked)"
                            <?= ($artikel['ist_konfigurierbar'] ?? 0) ? 'checked' : '' ?>>
                        Konfigurierbar (Kunde stellt Optionen zusammen, statt vorgegebener Kombinationen)
                    </label>
                    <?php if ($artikel['ist_konfigurierbar'] ?? 0): ?>
                        <div style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap">
                            <a href="<?= BASE_PATH ?>/konfigurator/fertiges_schild.php?layout=<?= (int) $artikel['id'] ?>" class="btn btn-primary btn-sm">🪧 Fertiges Schild anlegen / einbuchen</a>
                            <a href="<?= BASE_PATH ?>/konfigurator/bausteine.php" class="btn btn-secondary btn-sm">🧩 Schild-Bausteine</a>
                            <a href="<?= BASE_PATH ?>/konfigurator/optionen_uebertragen.php?quelle=<?= (int) $artikel['id'] ?>" class="btn btn-secondary btn-sm">📋 Optionen auf andere Layouts übertragen</a>
                        </div>
                        <div style="margin-top:10px;display:flex;align-items:center;gap:8px;font-size:13px">
                            <span>Gehört:</span>
                            <strong><?= $eigentuemer['partner_id'] ? htmlspecialchars($eigentuemer['name']) . ' <span style="font-weight:400;color:var(--color-text-muted)">(Partner, Verkauf in dessen Namen)</span>' : htmlspecialchars(Firma::name()) . ' (Hauptfirma)' ?></strong>
                            <button type="button" class="btn btn-secondary btn-sm" onclick="eigentuemerDialog([<?= (int) $artikel['id'] ?>], '<?= (int) ($eigentuemer['partner_id'] ?? 0) ?: '' ?>')">ändern</button>
                        </div>
                        <div style="font-size:11px;color:var(--color-text-muted);margin-top:2px">Fertige Schilder dieses Layouts wechseln mit, neue fertige Schilder übernehmen den Eigentümer.</div>
                        <script>window.EIGENTUEMER_PARTNER = <?= json_encode((new ArtikelEigentumService())->moeglichePartner(), JSON_UNESCAPED_UNICODE) ?>;</script>
                        <script>window.FIRMENNAME = <?= json_encode(Firma::name()) ?>;</script>
                        <script src="<?= BASE_PATH ?>/js/eigentuemer_massen.js"></script>
                    <?php endif; ?>
                </div>

                <!-- Lagerbestand Card -->
                <div class="card" style="margin-bottom:var(--space-md)">
                    <div class="form-section-header">Lagerbestand</div>
                    <label style="font-size:13px; display:flex; align-items:center; gap:var(--space-xs)">
                        <input type="checkbox" id="lager-flag-checkbox"
                            onchange="lagerFlagToggle(this.checked)"
                            <?= ($artikel['keine_lagerbestandsfuehrung'] ?? 0) ? 'checked' : '' ?>>
                        Keine Lagerbestandsführung (auf Bestellung gefertigt, immer verfügbar, kein Lagerabzug)
                    </label>
                </div>

                <!-- Achsen Card -->
                <div class="card" style="margin-bottom:var(--space-md)">
                    <div class="form-section-header" style="display:flex; justify-content:space-between; align-items:center">
                        <span>Achsen</span>
                        <a href="achsen_zuweisen.php?artikel_id=<?= $id ?>" class="btn btn-secondary btn-sm">✏️ Achsen bearbeiten</a>
                    </div>

                    <?php if (empty($achsen)): ?>
                        <p style="color:var(--color-text-muted); font-size:13px">Keine Achsen zugewiesen — <a href="achsen_zuweisen.php?artikel_id=<?= $id ?>">jetzt zuweisen</a></p>
                    <?php else: ?>
                        <?php
                        // Baum aufbauen: Root-Achsen + ihre Sub-Achsen gruppiert
                        // $a['abhaengig_von_achse_id'] kommt direkt aus findAchsenByArtikelId SQL
                        $assignedAchseIdSet = array_flip(array_map('intval', array_column($achsen, 'achse_id')));
                        $dispRoots = [];
                        $dispSubs  = []; // parent achse_id → [achsen]
                        foreach ($achsen as $a) {
                            $aId = (int)$a['achse_id'];
                            $pid = (int)($a['abhaengig_von_achse_id'] ?? 0);
                            if ($pid > 0 && isset($assignedAchseIdSet[$pid])) {
                                $dispSubs[$pid][] = $a;
                            } else {
                                $dispRoots[] = $a;
                            }
                        }
                        ?>
                        <?php foreach ($dispRoots as $a):
                            $aId = (int)$a['achse_id'];
                        ?>
                            <div style="margin-bottom:var(--space-xs)">
                                <!-- Root-Achse -->
                                <div style="display:flex; align-items:center; gap:var(--space-md); margin-bottom:2px">
                                    <span class="chip chip-aktiv" style="min-width:120px; text-align:center">
                                        <?= htmlspecialchars($a['name']) ?>
                                    </span>
                                    <span style="font-size:11px; color:var(--color-text-muted)"><?= htmlspecialchars($a['darstellungsform']) ?></span>
                                    <div style="display:flex; gap:var(--space-xs); flex-wrap:wrap">
                                        <?php foreach ($werteProAchse[$aId] ?? [] as $w): ?>
                                            <span class="chip" style="background:#EDF2F7; color:#4A5568; border:1px solid #CBD5E0">
                                                <?= htmlspecialchars($w['wert']) ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <!-- Sub-Achsen direkt darunter eingerückt -->
                                <?php foreach ($dispSubs[$aId] ?? [] as $sub):
                                    $subId = (int)$sub['achse_id'];
                                ?>
                                    <div style="display:flex; align-items:center; gap:var(--space-md); margin-bottom:2px;
                                                margin-left:20px; padding-left:12px; border-left:3px solid #C7D2FE">
                                        <span class="chip" style="min-width:120px; text-align:center;
                                                                   background:#EDE9FE; color:#5B21B6; border:1px solid #C4B5FD">
                                            ↳ <?= htmlspecialchars($sub['name']) ?>
                                        </span>
                                        <span style="font-size:11px; color:var(--color-text-muted)"><?= htmlspecialchars($sub['darstellungsform']) ?></span>
                                        <div style="display:flex; gap:var(--space-xs); flex-wrap:wrap">
                                            <?php foreach ($werteProAchse[$subId] ?? [] as $w): ?>
                                                <span class="chip" style="background:#F5F3FF; color:#5B21B6; border:1px solid #DDD6FE">
                                                    <?= htmlspecialchars($w['wert']) ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Generator Card -->
                <div class="card">
                    <div class="form-section-header">VarKombi-Generator</div>

                    <?php if ($istKonfigurierbar): ?>
                        <p style="color:var(--color-text-muted); font-size:13px">
                            Deaktiviert — dieser Artikel ist als „Konfigurierbar" markiert. Der Kunde stellt die Optionen
                            zur Bestellzeit selbst zusammen, es werden bewusst keine Kind-Artikel vorab generiert.
                        </p>
                    <?php elseif (empty($achsen)): ?>
                        <p style="color:var(--color-text-muted); font-size:13px">Erst Achsen zuweisen um Kombinationen generieren zu können.</p>
                    <?php elseif (empty($neueKombis) && empty($vorhandeneKombis)): ?>
                        <p style="color:var(--color-text-muted); font-size:13px">Keine Kombinationen berechenbar.</p>
                    <?php else: ?>

                        <!-- Info Strip -->
                        <div style="display:flex; gap:var(--space-lg); padding:var(--space-sm) 0; margin-bottom:var(--space-md); border-bottom:1px solid var(--color-border); font-size:12px">
                            <span><span style="color:#27AE60">●</span> <?= count($vorhandeneKombis) ?> existieren bereits</span>
                            <span><span style="color:#3182CE">●</span> <?= count($neueKombis) ?> werden neu erstellt</span>
                        </div>

                        <form action="varkombi_erstellen.php" method="POST" id="generator-form">
                            <input type="hidden" name="artikel_id" value="<?= $id ?>">
                            <label style="font-size:13px; display:flex; align-items:center; gap:var(--space-xs); margin-bottom:var(--space-md)">
                                <input type="checkbox" name="hat_eigenen_lagerstand" value="1" checked>
                                Eigener Lagerstand pro Variante
                            </label>

                            <?php if (!empty($eigenBestandZeilen) && !empty($neueKombis)): ?>
                                <div style="font-size:13px; padding:var(--space-sm); margin-bottom:var(--space-md); border-left:4px solid #3182CE; background:#EBF8FF">
                                    <strong style="color:#2B6CB0">!</strong>
                                    Der Artikel hat Lagerbestand (<?= htmlspecialchars($eigenBestandText) ?>). Welche Variante übernimmt ihn?
                                    <select name="bestand_ziel" class="erp-select" required style="margin-left:var(--space-sm)">
                                        <option value="">— bitte wählen —</option>
                                        <?php foreach ($neueKombis as $n => $k): ?>
                                            <option value="neu:<?= $n ?>"><?= htmlspecialchars('neu: ' . implode(' / ', array_column($k['kombi'], 'wert'))) ?></option>
                                        <?php endforeach; ?>
                                        <?php foreach ($vorhandeneKombis as $v): ?>
                                            <option value="kind:<?= (int)$v['artikel']['id'] ?>"><?= htmlspecialchars($v['artikel']['artikelnummer']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            <?php endif; ?>

                            <table class="erp-table">
                                <thead>
                                    <tr>
                                        <th style="width:32px"></th>
                                        <th>Artikelnummer</th>
                                        <th>Bezeichnung</th>
                                        <th>EAN</th>
                                        <th>Aufpreis</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <!-- Bestehende (read-only) -->
                                    <?php foreach ($vorhandeneKombis as $v): ?>
                                        <tr>
                                            <td><input type="checkbox" disabled checked></td>
                                            <td><a href="detail.php?id=<?= $v['artikel']['id'] ?>&von_vater=<?= $id ?>"><?= htmlspecialchars($v['artikel']['artikelnummer']) ?></a></td>
                                            <td><?= htmlspecialchars($v['artikel']['name']) ?></td>
                                            <td style="font-size:12px;color:var(--color-text-muted)"><?= htmlspecialchars($v['artikel']['ean'] ?? '–') ?></td>
                                            <td>–</td>
                                            <td><span class="chip <?= $v['artikel']['aktiv'] === 1 ? 'chip-aktiv' : 'chip-inaktiv' ?>"><?= $v['artikel']['aktiv'] === 1 ? '✓ existiert' : '✗ inaktiv' ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>

                                    <!-- Neue (editierbar) -->
                                    <?php
                                    // Vorschläge nach dem Nummern-/Namensschema (ArtikelBenennung, wie JTL-Import + Vorschau):
                                    // Farbe mit Nummer -> Vaternummer-0018 / "Vater braun [Uni] (0018)", sonst Vaternummer-Werte
                                    // und Name "Vater Länge Stärke". Die Vaternummer bleibt, wie sie ist (nr_fest).
                                    $benennung = ArtikelBenennung::rechne(
                                        ['nr' => $artikel['artikelnummer'], 'name' => $artikel['name'], 'kuerzel' => null, 'nr_fest' => true],
                                        array_map(fn($k) => [
                                            'nr'     => $artikel['artikelnummer'] . '-' . implode('-', array_column($k['kombi'], 'wert')),
                                            'name'   => $artikel['name'],
                                            'achsen' => array_map(fn($w) => ['name' => $alleAchsenNamenMap[(int)$w['achse_id']] ?? '', 'wert' => $w['wert']], $k['kombi']),
                                        ], $neueKombis)
                                    )['kinder'];
                                    // Nummern, die es im ERP schon gibt (sonst würde der Generator den fremden Artikel anhängen)
                                    $vergeben = [];
                                    if ($benennung) {
                                        $nrListe = array_column($benennung, 'nr');
                                        $st = Database::getInstance()->prepare('SELECT artikelnummer FROM artikel WHERE artikelnummer IN (' . implode(',', array_fill(0, count($nrListe), '?')) . ')');
                                        $st->execute($nrListe);
                                        $vergeben = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
                                    }
                                    ?>
                                    <?php foreach ($neueKombis as $n => $k): ?>
                                        <?php
                                        $vorschlagNr   = $benennung[$n]['nr'];
                                        $vorschlagName = $benennung[$n]['name'];
                                        $hinweise      = array_diff($benennung[$n]['hinweise'], ['Farbnummer aus Kindnummer']);
                                        if (isset($vergeben[$vorschlagNr])) $hinweise[] = 'Nummer schon vergeben';
                                        $aufpreis      = array_sum(array_column($k['kombi'], 'aufpreis'));
                                        ?>
                                        <tr style="background:#EBF8FF">
                                            <td>
                                                <input type="hidden" name="kombis[<?= $n ?>][key]" value="<?= htmlspecialchars($k['key']) ?>">
                                                <input type="checkbox" name="kombis[<?= $n ?>][selected]" value="1" checked>
                                            </td>
                                            <td><input type="text" name="kombis[<?= $n ?>][artikelnummer]" class="erp-input" style="width:160px" value="<?= htmlspecialchars($vorschlagNr) ?>"></td>
                                            <td><input type="text" name="kombis[<?= $n ?>][name]" class="erp-input" style="width:100%" value="<?= htmlspecialchars($vorschlagName) ?>"></td>
                                            <td><input type="text" name="kombis[<?= $n ?>][ean]" class="erp-input" style="width:130px" value="" placeholder="optional"></td>
                                            <td><input type="number" name="kombis[<?= $n ?>][aufpreis]" class="erp-input" style="width:80px" value="<?= number_format($aufpreis, 2, '.', '') ?>" step="0.01"></td>
                                            <td><span class="chip" style="background:#BEE3F8; color:#2B6CB0">● neu</span>
                                                <?php foreach ($hinweise as $hw): ?>
                                                    <span style="display:inline-block;font-size:11px;padding:1px 6px;margin:2px 2px 0 0;border-radius:3px;border:1px solid #C05621;color:#C05621"><?= htmlspecialchars($hw) ?></span>
                                                <?php endforeach; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>

                            <?php if (!empty($neueKombis)): ?>
                                <div style="display:flex; justify-content:flex-end; margin-top:var(--space-md)">
                                    <button type="submit" id="gen-submit-btn" class="btn btn-primary">▶ Ausgewählte generieren (<?= count($neueKombis) ?>)</button>
                                </div>
                            <?php else: ?>
                                <p style="color:var(--color-text-muted); font-size:13px; margin-top:var(--space-md)">✓ Alle möglichen Kombinationen sind bereits angelegt.</p>
                            <?php endif; ?>
                        </form>
                    <?php endif; ?>
                </div>

            </div>

            <!-- Panel: Kinder-Liste -->
            <div id="var-panel-kinder" class="versteckt">
                <!-- Kinder-Tabelle -->
                <?php if (empty($kinder)): ?>
                    <p style="color:var(--color-text-muted); font-size:13px">Noch keine Varianten vorhanden.</p>
                <?php else: ?>
                    <?php $inaktiveKinder = count(array_filter($kinder, fn($k) => !$k['aktiv'])); ?>
                    <?php if ($inaktiveKinder > 0): ?>
                        <label style="display:inline-flex;align-items:center;gap:6px;font-size:13px;margin-bottom:var(--space-sm);cursor:pointer">
                            <input type="checkbox" onchange="document.querySelectorAll('#var-panel-kinder tr.kind-inaktiv').forEach(z => z.classList.toggle('versteckt', !this.checked))">
                            Auch inaktive (<?= $inaktiveKinder ?>)
                        </label>
                    <?php endif; ?>
                    <div class="card">
                        <table class="erp-table">
                            <thead>
                                <tr>
                                    <th>Artikelnummer</th>
                                    <th>Bezeichnung</th>
                                    <th>EAN</th>
                                    <th>Preis</th>
                                    <th>Bestand</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($kinder as $k): ?>
                                    <tr <?= !$k['aktiv'] ? 'class="row-inaktiv kind-inaktiv versteckt"' : '' ?>>
                                        <td><a href="detail.php?id=<?= $k['id'] ?>&von_vater=<?= $id ?>"><?= htmlspecialchars($k['artikelnummer']) ?></a></td>
                                        <td><?= htmlspecialchars($k['name']) ?></td>
                                        <td><?= htmlspecialchars($k['gtin'] ?? '–') ?></td>
                                        <td><?= $k['brutto_vk'] ? number_format($k['brutto_vk'], 2, ',', '.') . ' €' : '–' ?></td>
                                        <td><?= Menge::text($k['gesamtbestand']) ?></td>
                                        <td><?= $k['aktiv'] ? '<span class="chip chip-aktiv">Aktiv</span>' : '<span class="chip chip-inaktiv">Inaktiv</span>' ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

            </div>

        </div>
    <?php endif; ?>

    <div id="tab-preise" class="versteckt">

        <?php $hatKgPreise = !empty(array_filter($kundengruppenPreise, fn($kp) => $kp['brutto_vk'] !== null)); ?>

        <!-- Preisinfo: UVP · Grundpreis · Marge -->
        <div class="card" style="margin-bottom:var(--space-lg)">
            <div style="display:flex;justify-content:space-evenly;align-items:flex-start;padding:var(--space-xs) 0">

                <!-- UVP -->
                <div style="flex:1;padding:0 var(--space-lg);border-right:1px solid var(--color-border);text-align:center">
                    <div style="font-size:11px;font-weight:600;text-transform:uppercase;color:var(--color-text-muted);margin-bottom:4px">UVP</div>
                    <div style="display:flex;align-items:center;justify-content:center;gap:var(--space-sm)">
                        <span id="uvp-anzeige" style="font-size:18px;font-weight:600">
                            <?= $artikel['uvp'] ? number_format((float)$artikel['uvp'], 2, ',', '.') . ' €' : '–' ?>
                        </span>
                        <button class="btn btn-sm" onclick="uvpBearbeiten()" title="UVP bearbeiten">✏️</button>
                    </div>
                    <div style="font-size:11px;color:var(--color-text-muted);margin-top:2px">nur setzen, wenn es eine echte UVP des Herstellers gibt</div>
                    <div id="uvp-edit" style="display:none;margin-top:var(--space-xs)">
                        <input class="erp-input" type="number" step="0.01" min="0" id="uvp-input"
                            value="<?= htmlspecialchars($artikel['uvp'] ?? '') ?>" style="width:120px">
                        <button class="btn btn-primary btn-sm" onclick="uvpSpeichern()" style="margin-left:4px">✓</button>
                        <button class="btn btn-sm" onclick="uvpAbbrechen()" style="margin-left:2px">✕</button>
                    </div>
                </div>

                <!-- Grundpreis -->
                <div style="flex:1;padding:0 var(--space-lg);border-right:1px solid var(--color-border);text-align:center">
                    <div style="font-size:11px;font-weight:600;text-transform:uppercase;color:var(--color-text-muted);margin-bottom:4px">Grundpreis (Endkunde)</div>
                    <?php if ($grundpreisAnzeige): ?>
                        <div style="font-size:18px;font-weight:600"><?= htmlspecialchars($grundpreisAnzeige) ?></div>
                        <div style="font-size:11px;color:var(--color-text-muted);margin-top:2px">
                            aus <?= number_format((float)$artikel['inhalt_menge'], 0, ',', '.') ?> <?= htmlspecialchars($artikel['inhalt_einheit'] ?? '') ?> Inhalt
                        </div>
                    <?php elseif (!$artikel['grundpreis_anzeigen']): ?>
                        <div style="color:var(--color-text-muted);font-size:13px">Deaktiviert (Stammdaten)</div>
                    <?php else: ?>
                        <div style="color:var(--color-text-muted);font-size:13px">– (Endkunden-Preis fehlt)</div>
                    <?php endif; ?>
                </div>

                <!-- Marge -->
                <div style="flex:1;padding:0 var(--space-lg);text-align:center">
                    <div style="font-size:11px;font-weight:600;text-transform:uppercase;color:var(--color-text-muted);margin-bottom:4px">Marge (Endkunde / Std.-Lief.)</div>
                    <?php if ($margeInfo): ?>
                        <div style="font-size:18px;font-weight:600;color:<?= $margeInfo['prozent'] < 20 ? 'var(--color-danger)' : ($margeInfo['prozent'] < 35 ? 'var(--color-warning)' : 'var(--color-success)') ?>">
                            <?= number_format($margeInfo['prozent'], 1, ',', '.') ?> %
                        </div>
                        <div style="font-size:11px;color:var(--color-text-muted);margin-top:2px">
                            <?= number_format($margeInfo['absolut'], 2, ',', '.') ?> € netto pro Stk.<?= $margeQuelle ? ' · EK von ' . htmlspecialchars($margeQuelle) : '' ?>
                        </div>
                    <?php elseif (!$stdLieferant): ?>
                        <div style="display:flex;align-items:center;justify-content:center;gap:6px;font-size:13px;color:var(--color-text-muted)">
                            <span style="display:inline-flex;align-items:center;justify-content:center;background:#2563EB;color:#fff;border-radius:50%;width:16px;height:16px;font-size:10px;font-weight:700;flex-shrink:0" title="Kein Standard-Lieferant gesetzt">!</span>
                            Kein Standard-Lieferant
                        </div>
                    <?php else: ?>
                        <div style="color:var(--color-text-muted);font-size:13px">– (Preise fehlen)</div>
                    <?php endif; ?>
                </div>

            </div>
        </div>

        <!-- SALE-Override -->
        <?php
        $hatSaleOverrides       = !empty($saleOverrides);
        $hatAktiveSaleOverrides = !empty(array_filter($saleOverrides, fn($s) => $s['ist_aktiv']));
        ?>
        <div class="card" style="margin-bottom:var(--space-lg)">
            <div style="display:flex;justify-content:space-between;align-items:center;cursor:pointer"
                onclick="togglePreisSektion('sale-body', this)">
                <div style="display:flex;align-items:center;gap:var(--space-sm)">
                    <h3 style="margin:0">Sale-Preis</h3>
                    <?php if ($hatAktiveSaleOverrides): ?>
                        <span style="background:#dc2626;color:#fff;font-size:11px;font-weight:700;padding:2px 8px;border-radius:10px">
                            <?= count(array_filter($saleOverrides, fn($s) => $s['ist_aktiv'])) ?> aktiv
                        </span>
                    <?php endif; ?>
                </div>
                <span id="sale-toggle"><?= $hatSaleOverrides ? '▲' : '▼' ?></span>
            </div>
            <div id="sale-body" style="margin-top:var(--space-md);<?= $hatSaleOverrides ? '' : 'display:none' ?>">
                <?php if ($hatSaleOverrides): ?>
                    <table class="erp-table" style="margin-bottom:var(--space-sm)">
                        <thead>
                            <tr>
                                <th>Kundengruppe</th>
                                <th style="text-align:right">Sale-Preis</th>
                                <th style="text-align:right">Vorher</th>
                                <th style="white-space:nowrap">Gültig ab</th>
                                <th style="white-space:nowrap">Gültig bis</th>
                                <th>Bis Lagerstand 0</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($saleOverrides as $s): ?>
                                <tr>
                                    <td><?= $s['kg_name'] ? htmlspecialchars($s['kg_name']) : '<span style="color:var(--color-text-muted)">Alle</span>' ?></td>
                                    <td style="text-align:right;font-weight:600"><?= number_format((float)$s['brutto_vk'], 2, ',', '.') ?> €</td>
                                    <td style="text-align:right;color:var(--color-text-muted)">
                                        <?= $s['preis_vorher_brutto'] ? number_format((float)$s['preis_vorher_brutto'], 2, ',', '.') . ' €' : '–' ?>
                                    </td>
                                    <td style="white-space:nowrap"><?= $s['gueltig_ab'] ? date('d.m.Y H:i', strtotime($s['gueltig_ab'])) : '–' ?></td>
                                    <td style="white-space:nowrap"><?= $s['gueltig_bis'] ? date('d.m.Y H:i', strtotime($s['gueltig_bis'])) : '–' ?></td>
                                    <td style="text-align:center"><?= $s['bis_lagerstand_null'] ? '✓' : '–' ?></td>
                                    <td>
                                        <?php if ($s['ist_aktiv']): ?>
                                            <span style="background:#dcfce7;color:#166534;font-size:12px;padding:2px 8px;border-radius:10px;font-weight:600">aktiv</span>
                                        <?php else: ?>
                                            <span style="background:#f1f5f9;color:#64748b;font-size:12px;padding:2px 8px;border-radius:10px">inaktiv</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="white-space:nowrap">
                                        <button class="btn btn-sm" onclick="saleModalOeffnen(<?= htmlspecialchars(json_encode($s)) ?>)">✏️</button>
                                        <button class="btn btn-sm btn-danger" onclick="saleLoeschen(<?= $s['id'] ?>)">🗑</button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
                <button class="btn btn-secondary btn-sm" onclick="saleModalOeffnen(null)">+ Sale-Preis anlegen</button>
            </div>
        </div>

        <!-- Preis-Aktionen (Kategorie-Aktionen) -->
        <?php
        $heute             = date('Y-m-d');
        $hatAktionen       = !empty($preisAktionen);
        $hatAktiveAktionen = !empty(array_filter(
            $preisAktionen,
            fn($a) =>
            $a['gestartet'] && $a['gueltig_ab'] <= $heute && $a['gueltig_bis'] >= $heute
        ));
        ?>
        <div class="card" style="margin-bottom:var(--space-lg)">
            <div style="display:flex;justify-content:space-between;align-items:center;cursor:pointer"
                onclick="togglePreisSektion('aktionen-body', this)">
                <div style="display:flex;align-items:center;gap:var(--space-sm)">
                    <h3 style="margin:0">Preis-Aktionen</h3>
                    <?php if ($hatAktiveAktionen): ?>
                        <span style="background:#16a34a;color:#fff;font-size:11px;font-weight:700;padding:2px 8px;border-radius:10px">
                            aktiv
                        </span>
                    <?php endif; ?>
                </div>
                <span id="aktionen-toggle"><?= $hatAktionen ? '▲' : '▼' ?></span>
            </div>
            <div id="aktionen-body" style="margin-top:var(--space-md);<?= $hatAktionen ? '' : 'display:none' ?>">
                <?php if ($hatAktionen): ?>
                    <table class="erp-table">
                        <thead>
                            <tr>
                                <th>Aktion</th>
                                <th>Kategorie</th>
                                <th>Kundengruppe</th>
                                <th style="text-align:right">Aktionspreis</th>
                                <th style="white-space:nowrap">Gültig ab</th>
                                <th style="white-space:nowrap">Gültig bis</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($preisAktionen as $a):
                                $istAktiv = $a['gestartet'] && $a['gueltig_ab'] <= $heute && $a['gueltig_bis'] >= $heute;
                            ?>
                                <tr>
                                    <td><?= htmlspecialchars($a['aktion_name']) ?></td>
                                    <td><?= $a['kategorie_name'] ? htmlspecialchars($a['kategorie_name']) : '–' ?></td>
                                    <td><?= $a['kundengruppen_name'] ? htmlspecialchars($a['kundengruppen_name']) : '<span style="color:var(--color-text-muted)">Alle</span>' ?></td>
                                    <td style="text-align:right"><?= number_format((float)$a['brutto_vk'], 2, ',', '.') ?> €</td>
                                    <td style="white-space:nowrap"><?= date('d.m.Y', strtotime($a['gueltig_ab'])) ?></td>
                                    <td style="white-space:nowrap"><?= date('d.m.Y', strtotime($a['gueltig_bis'])) ?></td>
                                    <td>
                                        <?php if ($istAktiv): ?>
                                            <span style="background:#dcfce7;color:#166534;font-size:12px;padding:2px 8px;border-radius:10px;font-weight:600">aktiv</span>
                                        <?php elseif (!$a['gestartet']): ?>
                                            <span style="background:#f1f5f9;color:#64748b;font-size:12px;padding:2px 8px;border-radius:10px">Entwurf</span>
                                        <?php else: ?>
                                            <span style="background:#fef9c3;color:#854d0e;font-size:12px;padding:2px 8px;border-radius:10px">
                                                <?= $a['gueltig_ab'] > $heute ? 'geplant' : 'abgelaufen' ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p style="color:var(--color-text-muted);font-size:13px">Keine Aktionen für diesen Artikel.</p>
                <?php endif; ?>
                <div style="margin-top:var(--space-sm)">
                    <a href="../aktionen/" class="btn btn-secondary btn-sm">Aktionen verwalten →</a>
                </div>
            </div>
        </div>

        <!-- Kundengruppen-Preise -->
        <div class="card" style="margin-bottom:var(--space-lg)">
            <div style="display:flex;justify-content:space-between;align-items:center;cursor:pointer"
                onclick="togglePreisSektion('kg-preise-body', this)">
                <h3 style="margin:0">Kundengruppen-Preise</h3>
                <span id="kg-preise-toggle"><?= $hatKgPreise ? '▲' : '▼' ?></span>
            </div>
            <div id="kg-preise-body" style="margin-top:var(--space-md);<?= $hatKgPreise ? '' : 'display:none' ?>">
                <table class="erp-table">
                    <thead>
                        <tr>
                            <th>Kundengruppe</th>
                            <th style="text-align:right">Brutto VK</th>
                            <th style="text-align:right">Netto VK</th>
                            <th style="white-space:nowrap;min-width:90px">Gültig ab</th>
                            <th style="white-space:nowrap;min-width:90px">Gültig bis</th>
                            <th style="width:80px;white-space:nowrap"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($kundengruppenPreise as $kp): ?>
                            <tr class="artikel-zeile" data-kg-id="<?= $kp['id'] ?>"
                                data-brutto="<?= htmlspecialchars($kp['brutto_vk'] ?? '') ?>"
                                data-netto="<?= htmlspecialchars($kp['netto_vk'] ?? '') ?>"
                                data-ab="<?= htmlspecialchars($kp['gueltig_ab'] ?? '') ?>"
                                data-bis="<?= htmlspecialchars($kp['gueltig_bis'] ?? '') ?>">
                                <td>
                                    <?php if ($kp['ist_standard']): ?><span style="color:#FFB300" title="Standard-Kundengruppe">★</span> <?php endif; ?>
                                    <?= htmlspecialchars($kp['name']) ?>
                                </td>
                                <td style="text-align:right">
                                    <?= $kp['brutto_vk'] !== null
                                        ? number_format((float)$kp['brutto_vk'], 2, ',', '.') . ' €'
                                        : '<span style="color:var(--color-text-muted)">–</span>' ?>
                                </td>
                                <td style="text-align:right">
                                    <?= $kp['netto_vk'] !== null
                                        ? number_format((float)$kp['netto_vk'], 2, ',', '.') . ' €'
                                        : '<span style="color:var(--color-text-muted)">–</span>' ?>
                                </td>
                                <td style="white-space:nowrap"><?= $kp['gueltig_ab'] ? date('d.m.Y', strtotime($kp['gueltig_ab'])) : '–' ?></td>
                                <td style="white-space:nowrap"><?= $kp['gueltig_bis'] ? date('d.m.Y', strtotime($kp['gueltig_bis'])) : '–' ?></td>
                                <td class="row-aktionen" style="white-space:nowrap">
                                    <?php if ($kp['brutto_vk'] !== null): ?>
                                        <button class="btn btn-sm" onclick="preisModalOeffnen(<?= $kp['id'] ?>);event.stopPropagation()" title="Bearbeiten">✏️</button>
                                        <?php if ($kp['id'] != 1): ?>
                                            <button class="btn btn-sm" style="color:var(--color-danger)" onclick="preisLoeschen(<?= $kp['id'] ?>);event.stopPropagation()" title="Löschen">🗑️</button>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <button class="btn btn-sm btn-primary" onclick="preisModalOeffnen(<?= $kp['id'] ?>);event.stopPropagation()" title="Preis anlegen">+</button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Staffelpreise -->
        <?php $hatStaffelpreise = !empty($staffelpreise); ?>
        <div class="card" style="margin-bottom:var(--space-lg)">
            <div style="display:flex;justify-content:space-between;align-items:center;cursor:pointer"
                onclick="togglePreisSektion('staffel-body', this)">
                <h3 style="margin:0">Staffelpreise</h3>
                <span id="staffel-toggle"><?= $hatStaffelpreise ? '▲' : '▼' ?></span>
            </div>
            <div id="staffel-body" style="margin-top:var(--space-md);<?= $hatStaffelpreise ? '' : 'display:none' ?>">
                <?php if ($hatStaffelpreise): ?>
                    <table class="erp-table">
                        <thead>
                            <tr>
                                <th>Kundengruppe</th>
                                <th style="text-align:right">Menge ab</th>
                                <th style="text-align:right">Brutto VK</th>
                                <th style="text-align:right">Netto VK</th>
                                <th style="width:80px;white-space:nowrap"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($staffelpreise as $sp): ?>
                                <tr class="artikel-zeile" data-sp-id="<?= $sp['id'] ?>"
                                    data-kg-id="<?= $sp['kundengruppen_id'] ?>"
                                    data-menge="<?= htmlspecialchars($sp['menge_ab']) ?>"
                                    data-brutto="<?= htmlspecialchars($sp['brutto_vk']) ?>"
                                    data-netto="<?= htmlspecialchars($sp['netto_vk']) ?>">
                                    <td><?= htmlspecialchars($sp['kundengruppen_name']) ?></td>
                                    <td style="text-align:right"><?= formatBestand($sp['menge_ab']) ?></td>
                                    <td style="text-align:right"><?= number_format((float)$sp['brutto_vk'], 2, ',', '.') ?> €</td>
                                    <td style="text-align:right"><?= number_format((float)$sp['netto_vk'], 4, ',', '.') ?> €</td>
                                    <td class="row-aktionen" style="white-space:nowrap">
                                        <button class="btn btn-sm" onclick="staffelModalOeffnen(<?= $sp['id'] ?>);event.stopPropagation()" title="Bearbeiten">✏️</button>
                                        <button class="btn btn-sm" style="color:var(--color-danger)" onclick="staffelLoeschen(<?= $sp['id'] ?>);event.stopPropagation()" title="Löschen">🗑️</button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p style="color:var(--color-text-muted);font-size:13px">Noch keine Staffelpreise vorhanden.</p>
                <?php endif; ?>
                <div style="margin-top:var(--space-sm)">
                    <button class="btn btn-secondary btn-sm" onclick="staffelModalOeffnen()">+ Staffelpreis hinzufügen</button>
                </div>
            </div>
        </div>

    </div>
    <div id="tab-lager" class="versteckt">

        <?php if (!empty($_GET['we_fehler'])): ?>
            <div style="background:#fee2e2;color:#991b1b;padding:var(--space-sm) var(--space-md);border-radius:6px;margin-bottom:var(--space-md);font-size:13px">
                ⚠ <?= htmlspecialchars($_GET['we_fehler']) ?>
            </div>
        <?php endif; ?>

        <!-- Lagerplatz: Stammplatz (Verkaufsfach) + Nachfüllplatz -->
        <div class="card" style="margin-bottom:var(--space-md)">
            <div class="pagination-bar"><div style="font-weight:600">Lagerplatz</div></div>
            <?php if (count($kinder) > 0): ?>
                <p style="font-size:13px;color:var(--color-text-muted);margin:0">
                    Lagerplätze werden je Variante gesetzt — in der Variante selbst oder für alle Varianten auf einmal hier:
                </p>
            <?php endif; ?>
            <div style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap;margin-top:8px">
                <?php foreach (['stammplatz_id' => 'Stammplatz (Verkaufsfach)', 'nachfuellplatz_id' => 'Nachfüllplatz'] as $feld => $label): ?>
                <div>
                    <label class="form-label" style="display:block"><?= $label ?></label>
                    <select id="lp-<?= $feld ?>" class="erp-select" style="min-width:200px">
                        <option value="">— keiner —</option>
                        <?php foreach ($lagerplatzOptionen as $lagerName => $plaetze): ?>
                            <optgroup label="<?= htmlspecialchars($lagerName) ?>">
                            <?php foreach ($plaetze as $lpOpt): ?>
                                <option value="<?= (int)$lpOpt['id'] ?>" <?= (int)($artikel[$feld] ?? 0) === (int)$lpOpt['id'] ? 'selected' : '' ?>><?= htmlspecialchars($lpOpt['bezeichnung']) ?></option>
                            <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endforeach; ?>
                <button class="btn btn-primary btn-sm" onclick="lagerplatzSpeichern(<?= (int)$artikel['id'] ?>, <?= count($kinder) ?>)"><?= count($kinder) > 0 ? 'Für alle ' . count($kinder) . ' Varianten setzen' : 'Speichern' ?></button>
                <?php if (empty($lagerplatzOptionen)): ?>
                    <span style="font-size:12px;color:var(--color-text-muted)">Noch keine Lagerplätze angelegt — <a href="<?= BASE_PATH ?>/lager/lagerplaetze.php">Lager → Lagerplätze</a></span>
                <?php endif; ?>
            </div>
        </div>
        <script>
        function lagerplatzSpeichern(id, kinder) {
            if (kinder > 0 && !confirm('Lagerplatz für alle ' + kinder + ' Varianten setzen?')) return;
            fetch(window.BASE_PATH + '/artikel/lagerplatz_speichern.php', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ ids: [id],
                    stammplatz_id: document.getElementById('lp-stammplatz_id').value || null,
                    nachfuellplatz_id: document.getElementById('lp-nachfuellplatz_id').value || null })
            }).then(r => r.json()).then(function (d) {
                alert(d.erfolg ? 'Lagerplatz gespeichert (' + d.anzahl + ' Artikel).' : (d.fehler || ['Fehler']).join(' '));
            });
        }
        </script>

        <!-- Bestandsübersicht -->
        <div class="card">
            <div class="pagination-bar">
                <div style="font-weight:600">Lagerbestand</div>
                <div style="display:flex;gap:8px">
                    <button class="btn btn-secondary btn-sm" disabled title="In Entwicklung">Umlagerung →</button>
                    <?php if (count($kinder) === 0 && Auth::kann('inventur.anlegen')): /* Bestand je Lager/Charge setzen, mit Grund (js/bestand_korrektur.js) */ ?>
                    <button class="btn btn-secondary btn-sm" onclick="bestandKorrekturOeffnen(<?= (int)$artikel['id'] ?>)">± Bestand korrigieren</button>
                    <?php endif; ?>
                    <button class="btn btn-secondary btn-sm" onclick="weModalOeffnen()">+ Wareneingang buchen</button>
                </div>
            </div>

            <?php if (!empty($lagerGruppen)): ?>
                <div style="font-size:13px;color:var(--color-text-muted);padding:var(--space-xs) 0 var(--space-sm)">
                    Gesamtbestand: <strong style="color:var(--color-text)"><?= formatBestand($lagerGesamtBestand) ?></strong>
                    in <strong style="color:var(--color-text)"><?= $lagerAnzahlLager ?></strong> <?= $lagerAnzahlLager === 1 ? 'Lager' : 'Lagern' ?>
                    <?php if ($lagerAnzahlChargen > 0): ?>
                        &nbsp;·&nbsp; <strong style="color:var(--color-text)"><?= $lagerAnzahlChargen ?></strong> verschiedene <?= $lagerAnzahlChargen === 1 ? 'Charge' : 'Chargen' ?>
                    <?php endif; ?>
                    &nbsp;·&nbsp; Letzte Inventur:
                    <strong style="color:var(--color-text)"><?= $artikel['letzte_inventur_am'] ? date('d.m.Y', strtotime($artikel['letzte_inventur_am'])) : '–' ?></strong>
                </div>
            <?php endif; ?>

            <?php if (empty($lagerGruppen)): ?>
                <p style="color:var(--color-text-muted);font-size:13px;padding:var(--space-sm) 0">Kein Lagerbestand vorhanden.</p>
            <?php else: ?>
                <table class="erp-table">
                    <thead>
                        <tr>
                            <th>Lager</th>
                            <th style="text-align:right">Gesamt</th>
                            <th style="text-align:right">Mindestbestand</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lagerGruppen as $lid => $lg): ?>
                            <?php $hatChargen = !empty($lg['chargen']); ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($lg['name']) ?></strong></td>
                                <td style="text-align:right;<?= (float)$lg['gesamt'] <= 0 ? 'color:var(--color-danger)' : ((float)$lg['gesamt'] <= (float)$lg['mindestbestand'] ? 'color:var(--color-warning)' : '') ?>">
                                    <?= formatBestand($lg['gesamt']) ?>
                                </td>
                                <td style="text-align:right"><?= formatBestand($lg['mindestbestand']) ?></td>
                                <td>
                                    <?php if ($hatChargen): ?>
                                        <button class="btn btn-secondary btn-sm" onclick="toggleChargen(this, <?= $lid ?>)" data-count="<?= count($lg['chargen']) ?>">
                                            ▲ Chargen (<?= count($lg['chargen']) ?>)
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php if ($hatChargen): ?>
                                <tr id="chargen-<?= $lid ?>">
                                    <td colspan="4" style="padding:0">
                                        <table class="erp-table" style="margin:0;background:#f8fafc">
                                            <thead>
                                                <tr>
                                                    <th style="padding-left:32px">Charge</th>
                                                    <th>Status</th>
                                                    <th style="text-align:right">Menge</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($lg['chargen'] as $ch): ?>
                                                    <tr>
                                                        <td style="padding-left:32px">
                                                            <?php if ($ch['charge'] === null): ?>
                                                                <em style="color:var(--color-danger)">— ohne Charge —</em>
                                                            <?php else: ?>
                                                                <?= htmlspecialchars($ch['charge']) ?>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td><?= htmlspecialchars($ch['charge_status'] ?? '–') ?></td>
                                                        <td style="text-align:right"><?= formatBestand($ch['bestand']) ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <?php if (!empty($zustandsArtikelListe)): ?>
            <!-- Zustandsartikel -->
            <div class="card" style="margin-top:var(--space-md)">
                <div class="pagination-bar">
                    <div style="font-weight:600">
                        B-Ware / Zustandsartikel
                        <span style="margin-left:8px;font-size:12px;font-weight:400;color:var(--color-text-muted)"><?= count($zustandsArtikelListe) ?> Artikel</span>
                    </div>
                    <a href="neu.php" class="btn btn-secondary btn-sm">+ Zustandsartikel anlegen</a>
                </div>
                <table class="erp-table" style="margin-top:var(--space-sm)">
                    <thead>
                        <tr>
                            <th>Artikelnummer</th>
                            <th>Zustand</th>
                            <th style="text-align:right">Bestand</th>
                            <th>Status</th>
                            <th style="width:60px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $zustandLabels = [
                            'gebraucht'          => ['GEB', '#dbeafe', '#1e40af'],
                            'generalueberholt'   => ['GUE', '#d1fae5', '#065f46'],
                            'beschaedigt'        => ['BSC', '#fee2e2', '#991b1b'],
                            'retour'             => ['RET', '#fff7ed', '#9a3412'],
                            'demo'               => ['DMO', '#f5f3ff', '#5b21b6'],
                            'muster'             => ['MST', '#fef9c3', '#713f12'],
                            'ausstellungsstueck' => ['AST', '#f0fdf4', '#14532d'],
                        ];
                        foreach ($zustandsArtikelListe as $za):
                            [$zl, $zbg, $zfg] = $zustandLabels[$za['zustand']] ?? [strtoupper($za['zustand']), '#f3f4f6', '#374151'];
                        ?>
                            <tr>
                                <td>
                                    <a href="detail.php?id=<?= $za['id'] ?>&von_vater=<?= $id ?>"><?= htmlspecialchars($za['artikelnummer']) ?></a>
                                </td>
                                <td>
                                    <span style="display:inline-block;padding:2px 8px;border-radius:10px;font-size:12px;font-weight:600;background:<?= $zbg ?>;color:<?= $zfg ?>">
                                        <?= $zl ?>
                                    </span>
                                </td>
                                <td style="text-align:right;<?= (float)$za['gesamtbestand'] <= 0 ? 'color:var(--color-danger)' : '' ?>">
                                    <?= formatBestand($za['gesamtbestand']) ?>
                                </td>
                                <td>
                                    <?php if (!$za['aktiv']): ?>
                                        <span class="sc sc-deaktiviert">Inaktiv</span>
                                    <?php else: ?>
                                        <span style="font-size:12px;color:var(--color-success)">Aktiv</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="detail.php?id=<?= $za['id'] ?>&von_vater=<?= $id ?>" class="btn btn-secondary btn-xs">✏️</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <!-- Bewegungslog -->
        <div class="card" style="margin-top:var(--space-md)">
            <div style="display:flex;align-items:center;justify-content:space-between;padding-bottom:var(--space-xs);margin-bottom:var(--space-sm);border-bottom:1px solid var(--color-border)">
                <div style="font-weight:600" id="bewegungslog-titel">Letzte Lagerbewegungen</div>
                <?php if (!empty($chargenFuerArtikel)): ?>
                <div style="display:flex;align-items:center;gap:6px">
                    <label for="bewegung-charge-filter" style="font-size:12px;color:var(--color-text-muted)">Charge:</label>
                    <select id="bewegung-charge-filter" class="erp-select" style="font-size:12px;padding:3px 6px" onchange="bewegungslogChargeFilterAendern(this.value)">
                        <option value="">Letzte 10 (alle Chargen)</option>
                        <?php foreach ($chargenFuerArtikel as $ch): ?>
                            <option value="<?= htmlspecialchars($ch) ?>"><?= htmlspecialchars($ch) ?> — vollständiger Verlauf</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
            </div>
            <div id="bewegungslog-inhalt">
                <?php include __DIR__ . '/bewegungslog_tabelle.php'; ?>
            </div>
        </div>

    </div>
    <div id="tab-bilder" class="versteckt">
        <div class="card">

            <!-- Drop-Zone -->
            <div id="bild-dropzone"
                style="border:2px dashed #93c5fd;border-radius:8px;background:#eff6ff;
                        padding:32px 20px;text-align:center;cursor:pointer;margin-bottom:20px;
                        transition:background .15s,border-color .15s">
                <div style="font-size:28px;color:#93c5fd;margin-bottom:8px">⬆</div>
                <div style="color:#1d4ed8;font-weight:500;font-size:13px">
                    Bilder hier reinziehen oder klicken
                </div>
                <div style="color:#94a3b8;font-size:11px;margin-top:4px">
                    JPG, PNG, WEBP &middot; Mehrere Dateien gleichzeitig möglich &middot; max. 10 MB pro Datei
                </div>
                <input type="file" id="bild-datei-input" multiple
                    accept="image/jpeg,image/png,image/webp"
                    style="display:none">
            </div>

            <!-- Infozeile + Upload-Fortschritt -->
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;min-height:28px">
                <span id="bild-anzahl" style="color:#64748b;font-size:12px">
                    <?= count($bilder) ?> <?= count($bilder) === 1 ? 'Bild' : 'Bilder' ?>
                </span>
                <div id="bild-upload-status" style="font-size:12px;color:#64748b"></div>
            </div>

            <!-- Bild-Grid -->
            <div id="bild-grid" data-artikel-id="<?= $id ?>" style="display:flex;flex-wrap:wrap;gap:16px">
                <?php foreach ($bilder as $i => $bild): ?>
                    <?php
                    $bildUrl  = BASE_PATH . '/uploads/artikel/' . $id . '/' . htmlspecialchars($bild['dateiname']);
                    $istHaupt = $i === 0;
                    ?>
                    <div class="bild-karte" data-bild-id="<?= $bild['id'] ?>" data-artikel-id="<?= $id ?>"
                        style="width:200px;border:1px solid #e2e8f0;border-radius:6px;
                                background:white;box-shadow:0 1px 4px #0000000f;overflow:hidden;flex-shrink:0">

                        <!-- Bild -->
                        <div class="bild-img-overlay" style="position:relative">
                            <img src="<?= $bildUrl ?>" alt="<?= htmlspecialchars($bild['alt_text']) ?>"
                                style="width:100%;height:140px;object-fit:cover;display:block">
                            <?php if ($istHaupt): ?>
                                <span style="position:absolute;top:8px;left:8px;
                                             background:#f59e0b;color:white;font-size:10px;
                                             font-weight:600;padding:3px 8px;border-radius:3px">
                                    ★ Hauptbild
                                </span>
                            <?php else: ?>
                                <button class="btn-hauptbild"
                                    style="position:absolute;top:8px;left:8px;
                                               background:rgba(255,255,255,.9);border:1px solid #e2e8f0;
                                               color:#64748b;font-size:10px;padding:3px 7px;
                                               border-radius:3px;cursor:pointer;white-space:nowrap"
                                    title="Als Hauptbild setzen">
                                    ☆ Hauptbild
                                </button>
                            <?php endif; ?>
                        </div>

                        <!-- Steuerung -->
                        <div style="padding:8px 8px 0">
                            <!-- Pfeile + Löschen -->
                            <div class="bild-steuer" style="display:flex;gap:6px;margin-bottom:8px;align-items:center">
                                <?php if ($istHaupt): ?>
                                    <span style="font-size:10px;color:#94a3b8;font-style:italic;flex:1">
                                        nicht verschiebbar
                                    </span>
                                <?php else: ?>
                                    <button class="btn-pos-hoch"
                                        style="padding:3px 8px;border:1px solid #e2e8f0;border-radius:4px;
                                                   background:#f8fafc;cursor:pointer;font-size:13px"
                                        title="Weiter vorne">↑</button>
                                    <button class="btn-pos-runter"
                                        style="padding:3px 8px;border:1px solid #e2e8f0;border-radius:4px;
                                                   background:#f8fafc;cursor:pointer;font-size:13px"
                                        title="Weiter hinten">↓</button>
                                    <span style="flex:1"></span>
                                <?php endif; ?>
                                <button class="btn-bild-loeschen"
                                    style="padding:3px 8px;border:1px solid #fca5a5;border-radius:4px;
                                               background:#fef2f2;color:#ef4444;cursor:pointer;font-size:13px"
                                    title="Bild löschen">✕</button>
                            </div>

                            <!-- Alt-Text -->
                            <input type="text"
                                class="erp-input bild-alt-text"
                                placeholder="Alt-Text (SEO)..."
                                value="<?= htmlspecialchars($bild['alt_text']) ?>"
                                style="width:100%;font-size:11px;margin-bottom:8px;box-sizing:border-box">
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if (empty($bilder)): ?>
                <div id="bild-leer-hinweis" style="color:#94a3b8;font-size:13px;padding:8px 0">
                    Noch keine Bilder hochgeladen.
                </div>
            <?php endif; ?>

        </div>
    </div>
    <?php if (!empty($artikel['artikeltyp_ist_download'])): ?>
    <div id="tab-download" class="versteckt">
        <div class="card" style="margin-bottom:16px">
            <div class="form-section-header">Download-Datei</div>

            <?php if (!empty($artikel['download_dateiname'])): ?>
                <div id="download-datei-info" style="display:flex;align-items:center;gap:12px;padding:10px 0">
                    <span style="font-size:20px">📄</span>
                    <a href="<?= BASE_PATH ?>/uploads/downloads/<?= $id ?>/<?= rawurlencode($artikel['download_dateiname']) ?>"
                        target="_blank"><?= htmlspecialchars($artikel['download_dateiname']) ?></a>
                    <button type="button" class="btn btn-danger btn-sm" id="download-datei-loeschen">Löschen</button>
                </div>
            <?php else: ?>
                <div id="download-datei-info" style="color:var(--color-text-muted);font-size:13px;padding:8px 0">
                    Noch keine Datei hochgeladen.
                </div>
            <?php endif; ?>

            <div id="download-dropzone"
                style="border:2px dashed #93c5fd;border-radius:8px;background:#eff6ff;
                        padding:32px 20px;text-align:center;cursor:pointer;margin-top:12px;
                        transition:background .15s,border-color .15s">
                <div style="font-size:28px;color:#93c5fd;margin-bottom:8px">⬆</div>
                <div style="color:#1d4ed8;font-weight:500;font-size:13px">
                    Datei hier reinziehen oder klicken
                </div>
                <div style="color:#94a3b8;font-size:11px;margin-top:4px">
                    PDF, ZIP &middot; eine Datei &middot; max. 30 MB &middot; ersetzt eine vorhandene Datei
                </div>
                <input type="file" id="download-datei-input" accept=".pdf,.zip,application/pdf,application/zip"
                    style="display:none">
            </div>
            <div id="download-upload-status" style="font-size:12px;color:#64748b;margin-top:8px"></div>
        </div>

        <div class="card">
            <div class="form-section-header">Download-Limit</div>
            <form id="download-limit-form" action="download_limit_speichern.php" method="POST">
                <input type="hidden" name="artikel_id" value="<?= $id ?>">
                <div class="form-row">
                    <label class="form-label">Wie oft je Bestellung herunterladbar</label>
                    <input type="number" name="download_limit" class="erp-input" style="max-width:120px" min="1"
                        value="<?= htmlspecialchars((string)($artikel['download_limit'] ?? '')) ?>"
                        placeholder="Standard: <?= htmlspecialchars($downloadLimitStandard !== '' ? $downloadLimitStandard : 'unbegrenzt') ?>">
                </div>
                <div style="color:var(--color-text-muted);font-size:12px;margin:4px 0 12px">
                    Leer lassen = folgt der globalen Vorbelegung aus den System-Einstellungen.
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Speichern</button>
            </form>
        </div>
    </div>
    <?php endif; ?>
    <?php if ($istWorkshop) require __DIR__ . '/../workshops/_tab_termine.php'; ?>
    <div id="tab-merkmale" class="versteckt">
        <?php if (empty($merkmaleFuerTyp)): ?>
            <div class="card" style="color:var(--color-text-muted);font-size:13px">
                Für diesen Artikeltyp sind keine Merkmale konfiguriert.
                <a href="<?= BASE_PATH ?>/artikel/merkmale_verwalten.php">Merkmale verwalten →</a>
            </div>
        <?php else: ?>
            <div class="card">
                <div class="form-section-header" style="margin-bottom:var(--space-sm)">Merkmale</div>

                <?php foreach ($merkmaleFuerTyp as $m): ?>
                    <?php
                    $gesetzteWerte = array_filter($artikelMerkmale, fn($am) => $am['merkmal_id'] == $m['id']);
                    $gesetzteWerteIds = array_column(array_values($gesetzteWerte), 'merkmal_wert_id');
                    ?>
                    <div class="form-row" style="align-items:flex-start;margin-bottom:var(--space-sm)">
                        <label class="form-label" style="min-width:160px;padding-top:4px">
                            <?= htmlspecialchars($m['name']) ?>
                            <?php if ($m['mehrfach_auswahl']): ?>
                                <span style="font-size:10px;color:var(--color-text-muted)">(mehrere)</span>
                            <?php endif; ?>
                        </label>
                        <div style="flex:1">
                            <!-- Chip-Anzeige der gewählten Werte -->
                            <div id="merk-chips-<?= $m['id'] ?>" style="display:flex;flex-wrap:wrap;gap:4px;margin-bottom:4px">
                                <?php foreach ($gesetzteWerteIds as $wid): ?>
                                    <?php $w = array_filter($m['werte'], fn($v) => $v['id'] == $wid);
                                    $w = reset($w); ?>
                                    <?php if ($w): ?>
                                        <span class="chip chip-aktiv" style="font-size:12px;text-transform:none"><?= htmlspecialchars($w['wert']) ?></span>
                                        <input type="hidden" name="merk[<?= $m['id'] ?>][]" value="<?= $wid ?>">
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                <?php if (empty($gesetzteWerteIds)): ?>
                                    <span style="font-size:12px;color:var(--color-text-muted)">–</span>
                                <?php endif; ?>
                            </div>
                            <?php if (in_array($m['slug'] ?? '', ['lauflaenge_bereich', 'maschenprobe_10cm'], true)): ?>
                                <span style="font-size:11px;color:var(--color-text-muted)">wird automatisch aus <?= $m['slug'] === 'lauflaenge_bereich' ? '„Gewicht/Länge“' : '„Maschenprobe“' ?> gesetzt</span>
                            <?php else: ?>
                                <button type="button" class="btn btn-secondary btn-sm"
                                    onclick="merkmalWaehlen(<?= $m['id'] ?>, <?= (int)$m['mehrfach_auswahl'] ?>, <?= htmlspecialchars(json_encode($m['werte'])) ?>, <?= htmlspecialchars(json_encode($gesetzteWerteIds)) ?>)">
                                    Wählen
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <div style="margin-top:var(--space-md)">
                    <button type="button" class="btn btn-primary btn-sm" onclick="merkmaleSpeichern(<?= $id ?>)">💾 Merkmale speichern</button>
                    <?php if (count($kinder) > 0): ?>
                        <span style="font-size:12px;color:var(--color-text-muted);margin-left:8px">Wird beim Speichern an alle Kind-Artikel übernommen.</span>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <div id="tab-lieferanten" class="versteckt">
        <div class="card">
            <div class="pagination-bar">
                <div>Lieferanten</div>
                <button class="btn btn-secondary btn-sm" onclick="liefModalOeffnen()">+ Lieferant hinzufügen</button>
            </div>
        </div>
        <?php if (empty($lieferanten)): ?>
            <p style="color:var(--color-text-muted); font-size:13px">Noch keine Lieferanten vorhanden.</p>
        <?php else: ?>
            <div class="card">
                <table class="erp-table">
                    <thead>
                        <tr>
                            <th>Lieferant</th>
                            <th>Lief.-Art.-Nr.</th>
                            <th>EK (netto)</th>
                            <th>EK (brutto)</th>
                            <th>Whg</th>
                            <th>VPE</th>
                            <th>VPE-EAN</th>
                            <th>LZ</th>
                            <th>MindBestMg.</th>
                            <th>Std.</th>
                            <th title="Dropshipping (Strecke): Lieferant schickt direkt an den Kunden">Strecke</th>
                            <th>AKTION</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lieferanten as $l): ?>
                            <tr data-al-id="<?= $l['id'] ?>"
                                data-lieferant-id="<?= $l['lieferant_id'] ?>"
                                data-artnr="<?= htmlspecialchars($l['artikelnummer_lieferant'] ?? '') ?>"
                                data-ek="<?= $l['netto_ek'] ?? '' ?>"
                                data-brutto-ek="<?= $l['brutto_ek'] ?? '' ?>"
                                data-waehrung="<?= htmlspecialchars($l['waehrung']) ?>"
                                data-vpe="<?= $l['vpe_menge'] ?? '' ?>"
                                data-vpe-ean="<?= htmlspecialchars($l['vpe_ean'] ?? '') ?>"
                                data-lz="<?= $l['lieferzeit_tage'] ?? '' ?>"
                                data-mba="<?= $l['mindestabnahme'] ?? '' ?>"
                                data-standard="<?= $l['standard_lieferant'] ? '1' : '' ?>"
                                data-dropship="<?= $l['dropshipping'] === null ? '' : (int)$l['dropshipping'] ?>"
                                <?= !$l['aktiv'] ? 'class="row-inaktiv"' : '' ?>>
                                <td><?= htmlspecialchars($l['lieferant_name']) ?></td>
                                <td><?= htmlspecialchars($l['artikelnummer_lieferant'] ?? '–') ?></td>
                                <td><?= $l['netto_ek'] ? number_format($l['netto_ek'], 2, ',', '.') . ' €' : '–' ?></td>
                                <td><?= ($l['brutto_ek'] ?? null) ? number_format($l['brutto_ek'], 2, ',', '.') . ' €' : '–' ?></td>
                                <td><?= htmlspecialchars($l['waehrung']) ?></td>
                                <td><?= $l['vpe_menge'] ?? '-' ?></td>
                                <td><?= htmlspecialchars($l['vpe_ean'] ?? '-') ?></td>
                                <td><?= $l['lieferzeit_tage'] ?? '-' ?></td>
                                <td><?= $l['mindestabnahme'] ?? '-' ?></td>
                                <td><?= $l['standard_lieferant'] ? '⭐' : '' ?></td>
                                <td><?php
                                    $dsEffektiv = $l['dropshipping'] === null ? (int)$l['lieferant_dropshipping'] : (int)$l['dropshipping'];
                                    echo $dsEffektiv ? 'ja' : '–';
                                    if ($l['dropshipping'] !== null && (int)$l['dropshipping'] !== (int)$l['lieferant_dropshipping']) {
                                        echo ' <span style="font-size:11px;color:var(--color-text-muted)">(abweichend)</span>';
                                    }
                                ?></td>
                                <td class="aktionen">
                                    <button class="btn btn-secondary btn-sm" onclick="liefModalOeffnen(<?= $l['id'] ?>)">✏️</button>
                                    <button type="button" class="btn btn-secondary btn-sm" title="Lieferanten-Zuordnung entfernen"
                                        onclick="liefZuordnungEntfernen(<?= (int) $l['id'] ?>, <?= htmlspecialchars(json_encode($l['lieferant_name'] ?? $l['name'] ?? 'Lieferant'), ENT_QUOTES) ?>)">🗑️</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <div id="tab-seo" class="versteckt">
        <div class="card">
            <div class="form-section-header">SEO & URLs</div>
            <div>
                <form id="seo-form" action="seo_speichern.php" method="POST">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <div class="form-group">
                        <label class="form-label" for="url_slug">URL Slug</label>
                        <input class="erp-input" style="width:100%" type="text" name="url_slug" placeholder="z.B. rote-wolle-100g" value="<?= htmlspecialchars($artikel['url_slug'] ?? '') ?>">
                        <span style="font-size:12px;color:var(--color-text-muted)">Leer lassen → wird beim Shop-Export automatisch aus dem Artikelname generiert</span>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="meta_titel">Meta-Titel</label>
                        <input class="erp-input" style="width:100%" type="text" name="meta_titel" maxlength="60" placeholder="max. 60 Zeichen" value="<?= htmlspecialchars($artikel['meta_titel']       ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="meta_description">Meta-Beschreibung</label>
                        <textarea class="erp-textarea" rows="4" cols="50" name="meta_description" maxlength="160" placeholder="max. 160 Zeichen"><?= htmlspecialchars($artikel['meta_description'] ?? '') ?></textarea>
                    </div>

                    <button class="btn btn-secondary btn-sm" type="submit">Speichern</button>
                </form>
            </div>
        </div>
    </div><!-- /tab-seo -->

    <?php
    function renderKatBaumModal(array $nodes, int $tiefe = 0): string
    {
        $html = '';
        $last = count($nodes) - 1;
        foreach ($nodes as $idx => $node) {
            $isLast   = ($idx === $last);
            $pl       = $tiefe * 20;
            $linie    = $tiefe > 0
                ? '<span class="kat-linie">' . ($isLast ? '└─' : '├─') . '</span>'
                : '';
            $labelCls = $tiefe === 0 ? 'kat-label kat-wurzel' : 'kat-label';
            $count    = $node['artikel_anzahl'] > 0
                ? ' <span class="kat-count">' . (int)$node['artikel_anzahl'] . '</span>'
                : '';
            $aktionsSymbol = '';
            if (!empty($node['ist_aktions_kategorie'])) {
                $farbe = !empty($node['aktion_aktiv']) ? '#e67e22' : '#aaa';
                $titel = !empty($node['aktion_aktiv']) ? 'Aktions-Kategorie (aktiv)' : 'Aktions-Kategorie (geplant/inaktiv)';
                $aktionsSymbol = ' <span title="' . $titel . '" style="color:' . $farbe . '">⏰</span>';
            }
            $html .= '<label class="kat-zeile" data-tiefe="' . $tiefe . '" style="padding-left:' . $pl . 'px">'
                . $linie
                . '<input type="checkbox" value="' . (int)$node['id'] . '"'
                . ' data-name="' . htmlspecialchars($node['name']) . '"'
                . ' data-parent-id="' . (int)($node['parent_id'] ?? 0) . '">'
                . '<span class="' . $labelCls . '">' . htmlspecialchars($node['name']) . $aktionsSymbol . '</span>'
                . $count
                . '</label>';
            if (!empty($node['kinder'])) {
                $html .= renderKatBaumModal($node['kinder'], $tiefe + 1);
            }
        }
        return $html;
    }
    ?>
    <div id="kat-backdrop" class="modal-backdrop" onclick="katModalSchliessen()">
        <div id="kat-modal" class="modal" onclick="event.stopPropagation()">
            <div class="modal-header">Kategorien zuweisen</div>

            <div id="kat-checkboxen">
                <?= renderKatBaumModal($kategorienBaum) ?>
            </div>

            <hr style="border:none;border-top:1px solid var(--color-border);margin:var(--space-sm) 0">

            <div id="kat-neu">
                <div style="font-size:12px;font-weight:600;color:var(--color-text-muted);text-transform:uppercase;margin-bottom:4px">Neue Kategorie anlegen</div>
                <div style="display:flex;gap:var(--space-sm);align-items:center">
                    <select id="neue-kat-parent" class="erp-select" style="width:160px">
                        <option value="">– Obergruppe (Root) –</option>
                        <?php foreach ($alleKategorien as $k): ?>
                            <option value="<?= $k['id'] ?>"><?= htmlspecialchars($k['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="text" id="neue-kat-name" class="erp-input" placeholder="Name..." style="flex:1">
                    <button type="button" class="btn btn-secondary btn-sm" onclick="katAnlegen()">Anlegen</button>
                </div>
            </div>

            <div id="kat-aktionen" style="margin-top:var(--space-sm);display:flex;gap:var(--space-sm);justify-content:flex-end">
                <button type="button" class="btn btn-secondary" onclick="katModalSchliessen()">Abbrechen</button>
                <button type="button" class="btn btn-primary" onclick="katUebernehmen()">Übernehmen</button>
            </div>
        </div>
    </div>

    <div id="we-backdrop" class="modal-backdrop" onclick="weModalSchliessen()">
        <div id="we-modal" class="modal" onclick="event.stopPropagation()">
            <div style="font-size:15px;font-weight:600;padding-bottom:var(--space-sm);border-bottom:1px solid var(--color-border);margin-bottom:var(--space-xs)">
                Wareneingang buchen
            </div>
            <form method="POST" action="lager_schnell_we.php" style="display:flex;flex-direction:column;gap:var(--space-sm)">
                <input type="hidden" name="artikel_id" value="<?= $id ?>">
                <div class="form-row">
                    <label class="form-label">Lager *</label>
                    <select name="lager_id" class="erp-select" style="width:100%" required>
                        <option value="">– Lager auswählen –</option>
                        <?php foreach ($alleLager as $l): ?>
                            <option value="<?= $l['id'] ?>"><?= htmlspecialchars($l['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <label class="form-label">Menge *</label>
                    <input type="number" name="menge" class="erp-input" style="width:100%"
                        step="<?= $artikel['artikeltyp_teilbar'] ? '0.001' : '1' ?>"
                        min="<?= $artikel['artikeltyp_teilbar'] ? '0.001' : '1' ?>" required>
                </div>
                <?php if ($artikel['charge_pflicht']): ?>
                    <div class="form-row">
                        <label class="form-label">Charge *</label>
                        <input type="text" name="charge" class="erp-input" style="width:100%" required>
                    </div>
                <?php else: ?>
                    <div class="form-row">
                        <label class="form-label">Charge</label>
                        <input type="text" name="charge" class="erp-input" style="width:100%" placeholder="optional">
                    </div>
                <?php endif; ?>
                <div class="form-row">
                    <label class="form-label">Notiz</label>
                    <input type="text" name="notiz" class="erp-input" style="width:100%" placeholder="optional">
                </div>
                <div style="display:flex;justify-content:flex-end;gap:var(--space-sm);padding-top:var(--space-sm)">
                    <button type="button" class="btn btn-secondary btn-sm" onclick="weModalSchliessen()">Abbrechen</button>
                    <button type="submit" class="btn btn-primary btn-sm">Buchen</button>
                </div>
            </form>
        </div>
    </div>

    <div id="lief-backdrop" class="modal-backdrop" onclick="liefModalSchliessen()">
        <div id="lief-modal" class="modal" onclick="event.stopPropagation()">
            <div id="lief-titel" style="font-size:15px; font-weight:600; padding-bottom:var(--space-sm); border-bottom:1px solid var(--color-border); margin-bottom:var(--space-xs)">
                Lieferant bearbeiten:
            </div>
            <form style="display:flex; flex-direction:column; gap:var(--space-sm)" action="">
                <input type="hidden" name="artikel_id" value="<?= $id ?>">
                <input type="hidden" name="al_id" id="lief-al-id" value="">
                <div class="form-row">
                    <label class="form-label">Lieferant</label>
                    <select class="erp-select" style="width:100%" name="lieferant_id" id="lief-lieferant-id">
                        <option value="">– Lieferant auswählen –</option>
                        <?php foreach ($alleLieferanten as $l): ?>
                            <option value="<?= $l['id'] ?>">
                                <?= htmlspecialchars($l['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <label class="form-label">Artikelnummer beim Lieferant</label>
                    <input class="erp-input" style="width:100%" type="text" name="artikelnummer_lieferant" id="lief-artnr"
                        value="">
                </div>
                <div class="form-row">
                    <label class="form-label">Netto-EK</label>
                    <input class="erp-input" style="width:100%" type="number" step="0.0001" name="netto_ek" id="lief-ek" value=""
                        oninput="liefCalcBrutto()">
                </div>
                <div class="form-row">
                    <label class="form-label">Brutto-EK</label>
                    <input class="erp-input" style="width:100%" type="number" step="0.0001" name="brutto_ek" id="lief-brutto-ek" value=""
                        oninput="liefCalcNetto()">
                    <span style="font-size:11px;color:var(--color-text-muted);margin-top:2px">bei <?= (float)($artikel['steuersatz'] ?? 20) ?>% MwSt.</span>
                </div>
                <div class="form-row">
                    <label class="form-label">Währung</label>
                    <input class="erp-input" style="width:100%" type="text" name="waehrung" id="lief-waehrung"
                        value="">
                </div>
                <div class="form-row">
                    <label class="form-label">VPE</label>
                    <input class="erp-input" style="width:100%" type="number" step="1" min="1" name="vpe_menge" id="lief-vpe"
                        value="">
                </div>
                <div class="form-row">
                    <label class="form-label">VPE-EAN</label>
                    <input class="erp-input" style="width:100%" type="text" name="vpe_ean" id="lief-vpe-ean"
                        maxlength="13" placeholder="z.B. 7071723011379" value="">
                </div>
                <div class="form-row">
                    <label class="form-label">Lieferzeit</label>
                    <input class="erp-input" style="width:100%" type="number" step="1" min="1" name="lieferzeit_tage" id="lief-lz"
                        value="">
                </div>
                <div class="form-row">
                    <label class="form-label">Mindestbestellmenge</label>
                    <input class="erp-input" style="width:100%" type="number" step="0.1" name="mindestabnahme" id="lief-mba"
                        value="">
                </div>
                <div class="form-row">
                    <label class="form-label">Ist Standardlieferant</label>
                    <input type="checkbox" name="standard_lieferant" id="lief-standard" value="1">
                </div>
                <div class="form-row">
                    <label class="form-label">Dropshipping (Strecke)</label>
                    <select class="erp-select" style="width:100%" name="dropshipping" id="lief-dropship">
                        <option value="">wie beim Lieferanten</option>
                        <option value="1">ja</option>
                        <option value="0">nein – ausgenommen</option>
                    </select>
                </div>
                <div style="display:flex; gap:var(--space-sm); justify-content:flex-end; margin-top:var(--space-sm)">
                    <button type="button" class="btn btn-primary btn-sm" onclick="liefSpeichern()">Übernehmen</button>
                    <button type="button" class="btn btn-secondary btn-sm" onclick="liefModalSchliessen()">Abbrechen</button>
                </div>
            </form>
        </div>
    </div>

    <div id="staffel-backdrop" class="modal-backdrop" onclick="staffelModalSchliessen()">
        <div id="staffel-modal" class="modal" onclick="event.stopPropagation()">
            <div style="font-size:15px;font-weight:600;padding-bottom:var(--space-sm);border-bottom:1px solid var(--color-border);margin-bottom:var(--space-md)">
                <span id="staffel-titel">Staffelpreis hinzufügen</span>
            </div>
            <form id="staffel-form" style="display:flex;flex-direction:column;gap:var(--space-sm)">
                <input type="hidden" name="artikel_id" value="<?= $id ?>">
                <input type="hidden" name="id" id="staffel-id" value="">
                <div class="form-row">
                    <label class="form-label">Kundengruppe</label>
                    <select class="erp-select" style="width:100%" name="kundengruppen_id" id="staffel-kg">
                        <option value="">– bitte wählen –</option>
                        <?php foreach ($kundengruppenPreise as $kp): ?>
                            <option value="<?= $kp['id'] ?>"><?= htmlspecialchars($kp['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <label class="form-label">Menge ab</label>
                    <input class="erp-input" style="width:100%" type="number" step="1" min="1"
                        name="menge_ab" id="staffel-menge" placeholder="z.B. 10">
                </div>
                <div class="form-row">
                    <label class="form-label">Brutto VK (€)</label>
                    <input class="erp-input" style="width:100%" type="number" step="0.01" min="0"
                        name="brutto_vk" id="staffel-brutto" placeholder="0,00" oninput="staffelNettoBerechnen()">
                </div>
                <div class="form-row">
                    <label class="form-label">Netto VK (€) <span style="font-size:11px;color:var(--color-text-muted)">(auto)</span></label>
                    <input class="erp-input" style="width:100%" type="number" step="0.0001" min="0"
                        name="netto_vk" id="staffel-netto" placeholder="0,0000">
                </div>
                <div style="display:flex;gap:var(--space-sm);justify-content:flex-end;margin-top:var(--space-sm)">
                    <button type="button" class="btn btn-primary btn-sm" onclick="staffelSpeichern()">Speichern</button>
                    <button type="button" class="btn btn-secondary btn-sm" onclick="staffelModalSchliessen()">Abbrechen</button>
                </div>
            </form>
        </div>
    </div>

    <div id="preis-backdrop" class="modal-backdrop" onclick="preisModalSchliessen()">
        <div id="preis-modal" class="modal" onclick="event.stopPropagation()">
            <div style="font-size:15px;font-weight:600;padding-bottom:var(--space-sm);border-bottom:1px solid var(--color-border);margin-bottom:var(--space-md)">
                Preis — <span id="preis-kg-name"></span>
            </div>
            <form id="preis-form" style="display:flex;flex-direction:column;gap:var(--space-sm)">
                <input type="hidden" name="artikel_id" value="<?= $id ?>">
                <input type="hidden" name="kundengruppen_id" id="preis-kg-id" value="">
                <div class="form-row">
                    <label class="form-label">Brutto VK (€)</label>
                    <input class="erp-input" style="width:100%" type="number" step="0.01" min="0"
                        name="brutto_vk" id="preis-brutto" placeholder="0,00" oninput="preisNettoBerechnen()">
                </div>
                <div class="form-row">
                    <label class="form-label">Netto VK (€) <span style="font-size:11px;color:var(--color-text-muted)">(auto)</span></label>
                    <input class="erp-input" style="width:100%" type="number" step="0.0001" min="0"
                        name="netto_vk" id="preis-netto" placeholder="0,0000">
                </div>
                <div class="form-row">
                    <label class="form-label">Gültig ab</label>
                    <input class="erp-input" style="width:100%" type="date" name="gueltig_ab" id="preis-ab">
                </div>
                <div class="form-row">
                    <label class="form-label">Gültig bis</label>
                    <input class="erp-input" style="width:100%" type="date" name="gueltig_bis" id="preis-bis">
                </div>
                <div style="display:flex;gap:var(--space-sm);justify-content:flex-end;margin-top:var(--space-sm)">
                    <button type="button" class="btn btn-primary btn-sm" onclick="preisSpeichern()">Speichern</button>
                    <button type="button" class="btn btn-secondary btn-sm" onclick="preisModalSchliessen()">Abbrechen</button>
                </div>
            </form>
        </div>
    </div>

    <!-- SALE-Override-Modal -->
    <div id="sale-backdrop" class="modal-backdrop" style="display:none" onclick="saleModalSchliessen()">
        <div id="sale-modal" class="modal" onclick="event.stopPropagation()">
            <div style="font-size:15px;font-weight:600;padding-bottom:var(--space-sm);border-bottom:1px solid var(--color-border);margin-bottom:var(--space-md)">
                Sale-Preis
            </div>
            <form id="sale-form" style="display:flex;flex-direction:column;gap:var(--space-sm)">
                <input type="hidden" name="id" id="sale-id" value="">
                <input type="hidden" name="artikel_id" value="<?= $id ?>">
                <div class="form-row">
                    <label class="form-label">Kundengruppe <span style="font-size:11px;color:var(--color-text-muted)">(leer = alle)</span></label>
                    <select class="erp-select" style="width:100%" name="kundengruppen_id" id="sale-kg">
                        <option value="">– Alle Kundengruppen –</option>
                        <?php foreach ($kundengruppenPreise as $kp): ?>
                            <option value="<?= $kp['id'] ?>"><?= htmlspecialchars($kp['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <label class="form-label">Sale-Preis Brutto (€)</label>
                    <input class="erp-input" style="width:100%" type="number" step="0.01" min="0"
                        name="brutto_vk" id="sale-brutto" placeholder="0,00" oninput="saleNettoBerechnen()">
                </div>
                <div class="form-row">
                    <label class="form-label">Sale-Preis Netto (€) <span style="font-size:11px;color:var(--color-text-muted)">(auto)</span></label>
                    <input class="erp-input" style="width:100%" type="number" step="0.0001" min="0"
                        name="netto_vk" id="sale-netto" placeholder="0,0000">
                </div>
                <div class="form-row">
                    <label class="form-label">Preis vorher Brutto (€) <span style="font-size:11px;color:var(--color-text-muted)">(optional, für Streichpreis)</span></label>
                    <input class="erp-input" style="width:100%" type="number" step="0.01" min="0"
                        name="preis_vorher_brutto" id="sale-vorher" placeholder="0,00">
                </div>
                <div class="form-row">
                    <label class="form-label">Gültig ab</label>
                    <input class="erp-input" style="width:100%" type="datetime-local" name="gueltig_ab" id="sale-ab">
                </div>
                <div class="form-row">
                    <label class="form-label">Gültig bis</label>
                    <input class="erp-input" style="width:100%" type="datetime-local" name="gueltig_bis" id="sale-bis">
                </div>
                <div style="display:flex;align-items:center;gap:var(--space-sm)">
                    <input type="checkbox" name="bis_lagerstand_null" id="sale-lagerstand" value="1">
                    <label for="sale-lagerstand" style="cursor:pointer">Endet wenn Lagerstand = 0</label>
                </div>
                <div style="display:flex;gap:var(--space-sm);justify-content:flex-end;margin-top:var(--space-sm)">
                    <button type="button" class="btn btn-primary btn-sm" onclick="saleSpeichern()">Speichern</button>
                    <button type="button" class="btn btn-secondary btn-sm" onclick="saleModalSchliessen()">Abbrechen</button>
                </div>
            </form>
        </div>
    </div>

    <?php if ($aktionspreisOffen): ?>
        <!-- Aktionspreis-Schnelleingabe-Modal (nach Kategorie-Zuweisung) -->
        <div id="aktpreis-backdrop" class="modal-backdrop" style="display:flex">
            <div class="modal" style="max-width:640px;max-height:88vh;display:flex;flex-direction:column;overflow:hidden" onclick="event.stopPropagation()">
                <div class="modal-header">
                    Aktionspreise eintragen
                    <span style="font-size:12px;font-weight:400;color:#94a3b8;margin-left:8px">
                        (<?= count($aktionspreisOffen['aktionen']) ?> Aktion<?= count($aktionspreisOffen['aktionen']) > 1 ? 'en' : '' ?>)
                    </span>
                </div>
                <div style="padding:var(--space-md);overflow-y:auto;flex:1">
                    <p style="font-size:13px;color:var(--color-text-muted);margin:0 0 var(--space-md)">
                        Dieser Artikel wurde einer oder mehreren Aktions-Kategorien zugewiesen.
                        Preise hier direkt eintragen — leere Felder werden übersprungen.
                    </p>

                    <?php foreach ($aktionspreisOffen['aktionen'] as $akt):
                        $istAktiv       = (int)($akt['ist_aktiv'] ?? 0);
                        $statusLabel    = $istAktiv ? 'aktiv' : 'geplant';
                        $statusBg       = $istAktiv ? '#fef3c7' : '#eff6ff';
                        $statusColor    = $istAktiv ? '#92400e' : '#1e40af';
                        $statusBorder   = $istAktiv ? '#f59e0b' : '#93c5fd';
                        $vorhandene     = $akt['vorhandene_preise'] ?? [];
                    ?>
                        <div style="margin-bottom:var(--space-lg);border:1px solid var(--color-border);border-radius:6px;overflow:hidden">
                            <div style="display:flex;align-items:center;gap:8px;padding:8px 12px;background:#f8fafc;border-bottom:1px solid var(--color-border)">
                                <span style="font-size:13px;font-weight:600"><?= htmlspecialchars($akt['aktion_name']) ?></span>
                                <span style="font-size:11px;font-weight:600;padding:2px 8px;border-radius:10px;
                                background:<?= $statusBg ?>;color:<?= $statusColor ?>;border:1px solid <?= $statusBorder ?>">
                                    <?= $statusLabel ?>
                                </span>
                                <?php if (!$istAktiv && !empty($akt['naechster_start'])): ?>
                                    <span style="font-size:11px;color:#64748b">ab <?= date('d.m.Y', strtotime($akt['naechster_start'])) ?></span>
                                <?php endif; ?>
                            </div>
                            <table class="erp-table" style="font-size:13px;margin:0">
                                <thead>
                                    <tr>
                                        <th>Kundengruppe</th>
                                        <?php if (!empty($aktionspreisOffen['sub_achsen'])): ?>
                                            <?php foreach ($aktionspreisOffen['sub_achsen'] as $sa): ?>
                                                <th style="text-align:right"><?= htmlspecialchars($sa['name']) ?></th>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <th style="text-align:right">Brutto VK</th>
                                        <?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($aktionspreisOffen['kundengruppen'] as $kg): ?>
                                        <tr>
                                            <td>
                                                <?php if ($kg['ist_standard']): ?><span style="color:#FFB300">★</span> <?php endif; ?>
                                                <?= htmlspecialchars($kg['name']) ?>
                                            </td>
                                            <?php if (!empty($aktionspreisOffen['sub_achsen'])): ?>
                                                <?php foreach ($aktionspreisOffen['sub_achsen'] as $sa):
                                                    $vKey = $kg['id'] . ':' . $sa['id'];
                                                    $vVal = isset($vorhandene[$vKey]) ? number_format($vorhandene[$vKey], 2, '.', '') : '';
                                                ?>
                                                    <td style="text-align:right">
                                                        <input type="number" step="0.01" min="0"
                                                            class="erp-input aktpreis-input"
                                                            style="width:90px;text-align:right"
                                                            value="<?= $vVal ?>"
                                                            data-aktion-id="<?= $akt['aktion_id'] ?>"
                                                            data-kg-id="<?= $kg['id'] ?>"
                                                            data-artikel-id="<?= $id ?>"
                                                            data-sub-achse-id="<?= $sa['id'] ?>"
                                                            data-mwst="<?= $aktionspreisOffen['mwst_satz'] ?>"
                                                            placeholder="0.00">
                                                    </td>
                                                <?php endforeach; ?>
                                            <?php else:
                                                $vKey = $kg['id'] . ':0';
                                                $vVal = isset($vorhandene[$vKey]) ? number_format($vorhandene[$vKey], 2, '.', '') : '';
                                            ?>
                                                <td style="text-align:right">
                                                    <input type="number" step="0.01" min="0"
                                                        class="erp-input aktpreis-input"
                                                        style="width:90px;text-align:right"
                                                        value="<?= $vVal ?>"
                                                        data-aktion-id="<?= $akt['aktion_id'] ?>"
                                                        data-kg-id="<?= $kg['id'] ?>"
                                                        data-artikel-id="<?= $id ?>"
                                                        data-sub-achse-id=""
                                                        data-mwst="<?= $aktionspreisOffen['mwst_satz'] ?>"
                                                        placeholder="0.00">
                                                </td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div style="display:flex;gap:var(--space-sm);justify-content:flex-end;align-items:center;padding:var(--space-sm) var(--space-md);border-top:1px solid var(--color-border)">
                    <span id="aktpreis-info" style="font-size:12px;color:var(--color-text-muted);flex:1"></span>
                    <button class="btn btn-secondary" onclick="aktpreisModalSchliessen()">Später eintragen</button>
                    <button class="btn btn-primary" onclick="aktpreisSpeichern()">Preise speichern</button>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Merkmal-Auswahl-Modal -->
    <div id="merk-backdrop" class="modal-backdrop" style="display:none" onclick="merkmalModalSchliessen()">
        <div class="modal" style="max-width:420px;max-height:70vh;display:flex;flex-direction:column" onclick="event.stopPropagation()">
            <div class="modal-header" id="merk-modal-titel">Merkmal wählen</div>
            <div style="padding:var(--space-sm) var(--space-sm) 0">
                <input type="text" id="merk-suche" class="erp-input" style="width:100%" placeholder="Suchen oder neuen Wert eintippen…" oninput="merkmalSuchen()"
                       onkeydown="if(event.key==='Enter'){event.preventDefault();if(document.getElementById('merk-neu').style.display==='block')merkmalWertAnlegen();}">
                <button type="button" id="merk-neu" class="btn btn-secondary btn-sm" style="display:none;margin-top:6px;width:100%;text-align:left" onclick="merkmalWertAnlegen()"></button>
            </div>
            <div id="merk-modal-liste" style="overflow-y:auto;flex:1;padding:var(--space-sm)"></div>
            <div style="display:flex;gap:var(--space-sm);justify-content:flex-end;padding:var(--space-sm);border-top:1px solid var(--color-border)">
                <button class="btn btn-secondary" onclick="merkmalModalSchliessen()">Abbrechen</button>
                <button class="btn btn-primary" onclick="merkmalUebernehmen()">Übernehmen</button>
            </div>
        </div>
    </div>

    <script>
        window.MEALANA_ARTIKEL_ID = <?= $id ?>;
        window.MEALANA_MWST_SATZ = <?= (float)($artikel['steuersatz'] ?? 20) ?>;
    </script>
    <script src="<?= BASE_PATH ?>/js/tinymce/tinymce.min.js"></script>
    <script src="<?= BASE_PATH ?>/js/artikel_detail.js"></script>
    <script src="<?= BASE_PATH ?>/js/bestand_korrektur.js"></script>

    <?php if (!$istKind): ?>
        <!-- ── Achsen-Modal ────────────────────────────────────────────────── -->
        <div id="achsen-backdrop" class="modal-backdrop" onclick="achsenModalSchliessen()">
            <div class="modal" style="max-width:520px;max-height:80vh;display:flex;flex-direction:column" onclick="event.stopPropagation()">
                <div class="modal-header" style="flex-shrink:0">
                    Achsen &amp; Variantenwerte
                    <button onclick="achsenModalSchliessen()" class="modal-close">✕</button>
                </div>
                <div style="overflow-y:auto;flex:1;padding:var(--space-md)">
                    <?php if (empty($alleGlobalenAchsen)): ?>
                        <p style="color:var(--color-text-muted);font-size:13px">
                            Keine Achsen im System — erst
                            <a href="<?= BASE_PATH ?>/achsen/liste.php" target="_blank">Achsen anlegen ↗</a>
                        </p>
                    <?php else: ?>
                        <?php foreach ($alleGlobalenAchsen as $ga):
                            $istChecked      = in_array($ga['id'], $zugewieseneAchsenIds);
                            $werteVorhanden  = $werteProAchse[$ga['id']] ?? [];
                            $achseGesperrt   = !empty(array_filter(
                                $werteVorhanden,
                                fn($w) => isset($wertIdsInUseSet[$w['id']])
                            ));
                        ?>
                            <div style="margin-bottom:var(--space-md);padding-bottom:var(--space-sm);border-bottom:1px solid var(--color-border)">
                                <label style="display:flex;align-items:center;gap:8px;font-weight:600;cursor:pointer;font-size:13px">
                                    <input type="checkbox" class="achse-checkbox"
                                        data-achse-id="<?= $ga['id'] ?>"
                                        <?= $istChecked ? 'checked' : '' ?>
                                        <?= $achseGesperrt ? 'data-has-locked="1"' : '' ?>
                                        onchange="achseToggle(this)">
                                    <?= htmlspecialchars($ga['name']) ?>
                                    <span style="font-size:11px;color:var(--color-text-muted);font-weight:400"><?= htmlspecialchars($ga['darstellungsform']) ?></span>
                                    <?php if ($achseGesperrt): ?>
                                        <span style="font-size:11px;color:var(--color-text-muted)">— hat Kind-Artikel</span>
                                    <?php endif; ?>
                                </label>
                                <div id="achse-werte-<?= $ga['id'] ?>" style="margin-top:8px;margin-left:22px;<?= !$istChecked ? 'display:none' : '' ?>">
                                    <div id="achse-chips-<?= $ga['id'] ?>" style="margin-bottom:6px">
                                        <?php foreach ($werteVorhanden as $w):
                                            $wertGesperrt = isset($wertIdsInUseSet[$w['id']]);
                                        ?>
                                            <div class="achse-wert-zeile" style="display:flex;align-items:center;justify-content:space-between;padding:4px 6px;background:#F7FAFC;border:1px solid #E2E8F0;border-radius:4px;margin-bottom:3px">
                                                <span class="achse-chip-text" style="font-size:13px"><?= htmlspecialchars($w['wert']) ?></span>
                                                <div style="display:flex;gap:2px;flex-shrink:0;align-items:center">
                                                    <button type="button" onclick="achseWertHoch(this)" class="btn btn-secondary btn-xs" title="Nach oben">▲</button>
                                                    <button type="button" onclick="achseWertRunter(this)" class="btn btn-secondary btn-xs" title="Nach unten">▼</button>
                                                    <?php if ($wertGesperrt): ?>
                                                        <span title="Wird von einem Kind-Artikel verwendet — kann nicht entfernt werden"
                                                            style="font-size:12px;color:var(--color-text-muted);padding:0 4px;cursor:default">🔒</span>
                                                    <?php else: ?>
                                                        <button type="button" onclick="achseZeileEntfernen(this)" class="btn btn-danger btn-xs" title="Entfernen">✕</button>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <div style="display:flex;gap:4px">
                                        <input type="text" class="erp-input achse-wert-input"
                                            data-achse-id="<?= $ga['id'] ?>"
                                            placeholder="Wert eingeben + Enter"
                                            style="font-size:12px;padding:4px 8px;flex:1"
                                            onkeydown="if(event.key==='Enter'||event.key==='Tab'){event.preventDefault();achseWertHinzufuegen(<?= $ga['id'] ?>)}">
                                        <button type="button" class="btn btn-secondary btn-xs"
                                            onclick="achseWertHinzufuegen(<?= $ga['id'] ?>)">+</button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div style="flex-shrink:0;padding:var(--space-sm) var(--space-md);border-top:1px solid var(--color-border);display:flex;gap:var(--space-sm);justify-content:flex-end">
                    <button onclick="achsenModalSchliessen()" class="btn btn-secondary btn-sm">Abbrechen</button>
                    <button id="achsen-speichern-btn" onclick="achsenSpeichern()" class="btn btn-primary btn-sm">Speichern</button>
                </div>
            </div>

        </div>

    <?php endif; ?>

    <script src="<?= BASE_PATH ?>/js/bilder.js"></script>
    <?php if (!empty($artikel['artikeltyp_ist_download'])): ?>
        <script src="<?= BASE_PATH ?>/js/artikel_download.js"></script>
    <?php endif; ?>
    <?php require_once __DIR__ . '/../includes/shell_bottom.php'; ?>