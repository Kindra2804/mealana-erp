<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/artikel/ArtikelController.php';
require_once __DIR__ . '/../../src/modules/artikel/ArtikelService.php';
require_once __DIR__ . '/../../src/modules/partner/ArtikelEigentumService.php';
require_once __DIR__ . '/../../src/modules/artikel/BilderRepository.php';
require_once __DIR__ . '/../../src/core/Database.php';

// === LISTEN-ZUSTAND PERSISTENZ ===
// ?fresh=1 → State löschen und wirklich neu starten
if (isset($_GET['fresh'])) {
    unset($_SESSION['artikel_liste_state']);
    header('Location: liste.php');
    exit;
}
// Keine GET-Parameter = Nav-Klick → gespeicherten Zustand wiederherstellen
if (empty($_GET) && !empty($_SESSION['artikel_liste_state'])) {
    header('Location: liste.php?' . http_build_query($_SESSION['artikel_liste_state']));
    exit;
}
// GET-Parameter vorhanden → aktuellen Zustand speichern
if (!empty($_GET) && !isset($_GET['nur_ids'])) {
    $_SESSION['artikel_liste_state'] = $_GET;
    // „alle auf einer Seite“ nicht merken – sonst lädt jeder spätere Aufruf der Liste lange
    if (($_GET['pro_seite'] ?? '') === 'alle') unset($_SESSION['artikel_liste_state']['pro_seite']);
}

// Flash-Banner (Massenaktionen aus massenupdate.php schreiben hierher, siehe unten) --
// muss VOR dem State-Redirect oben gelesen werden, sonst würde die Session-Nachricht den
// Redirect überstehen und irgendwo auf der nächsten Seite auftauchen, die diese Konvention
// nutzt (Fund 2026-08-26: liste.php selbst hatte diese Anzeige bisher komplett vergessen --
// die Nachricht blieb einfach in der Session hängen, bis irgendeine andere Seite sie zeigte).
$flashErfolg = $_SESSION['erfolg'] ?? null;
$flashFehler = $_SESSION['fehler'] ?? null;
unset($_SESSION['erfolg'], $_SESSION['fehler']);

$controller = new ArtikelController();
$service = new ArtikelService();

$db = Database::getInstance();
$alleHersteller   = $db->query("SELECT id, name FROM hersteller WHERE aktiv = 1 ORDER BY name")->fetchAll();
$alleArtikeltypen = $db->query("SELECT id, name FROM artikel_typen ORDER BY name")->fetchAll();
$alleShops        = $db->query("SELECT id, name FROM shops WHERE ist_aktiv = 1 ORDER BY id")->fetchAll();
$shopNamenById     = array_column($alleShops, 'name', 'id');

// === SPALTEN-KONFIGURATION ===
$alleSpaltenDef = [
    'status'          => ['label' => 'Status',          'default' => true,  'baubar' => true],
    'shops'           => ['label' => 'Shops',           'default' => true,  'baubar' => true],
    'bestand'         => ['label' => 'Bestand',         'default' => true,  'baubar' => true],
    'preis'           => ['label' => 'Preis',           'default' => true,  'baubar' => true],
    'hersteller'      => ['label' => 'Hersteller',      'default' => false, 'baubar' => true],
    'artikeltyp'      => ['label' => 'Typ',             'default' => false, 'baubar' => true],
    'ean'             => ['label' => 'EAN',             'default' => false, 'baubar' => true],
    'einheit'         => ['label' => 'Einheit',         'default' => false, 'baubar' => true],
    'kategorie'       => ['label' => 'Kategorie',       'default' => false, 'baubar' => true],
    'geaendert_am'    => ['label' => 'Geändert am',     'default' => false, 'baubar' => true],
    'ek'              => ['label' => 'EK-Preis',        'default' => false, 'baubar' => true],
    'marge'           => ['label' => 'Marge %',         'default' => false, 'baubar' => true],
    'charge'          => ['label' => 'Charge-Pfl.',     'default' => false, 'baubar' => true],
    'merkmale'        => ['label' => 'Merkmale',        'default' => false, 'baubar' => true],
    'lagerplatz'      => ['label' => 'Lagerplatz',      'default' => false, 'baubar' => false],
    'letzte_inventur' => ['label' => 'Letzte Inventur', 'default' => false, 'baubar' => true],
    'artikelgruppe'   => ['label' => 'Artikelgruppe',   'default' => false, 'baubar' => true],
];
$defaultSpalten = array_keys(array_filter($alleSpaltenDef, fn($s) => $s['default']));

$spStmt = $db->prepare("SELECT wert FROM benutzer_einstellungen WHERE benutzer_id = :uid AND schluessel = 'artikel_liste.spalten'");
$spStmt->execute(['uid' => $_SESSION['benutzer']['id']]);
$spRow = $spStmt->fetch();
$aktiveSpalten = $spRow ? json_decode($spRow['wert'], true) : $defaultSpalten;
$aktiveSpalten = array_values(array_filter($aktiveSpalten, fn($s) => isset($alleSpaltenDef[$s])));

function sp(string $key, array $aktiv): bool
{
    return in_array($key, $aktiv);
}

// Renderer für Spalten-Header (TH)
function spalteHeader(string $key, string $aktSort, string $aktDir, array $getParams): string
{
    switch ($key) {
        case 'status':
            return '<th style="width:130px">STATUS</th>';
        case 'shops':
            return '<th style="width:100px">SHOPS</th>';
        case 'bestand':
            return '<th style="width:80px;text-align:right" title="Ist · Reserviert · Verfügbar">' . sortKopf('bestand', 'BESTAND', $aktSort, $aktDir, $getParams) . '</th>';
        case 'preis':
            return '<th style="width:90px;text-align:right">' . sortKopf('preis', 'PREIS', $aktSort, $aktDir, $getParams) . '</th>';
        case 'hersteller':
            return '<th style="width:110px">' . sortKopf('hersteller', 'HERSTELLER', $aktSort, $aktDir, $getParams) . '</th>';
        case 'artikeltyp':
            return '<th style="width:80px">' . sortKopf('artikeltyp', 'TYP', $aktSort, $aktDir, $getParams) . '</th>';
        case 'ean':
            return '<th style="width:130px">EAN</th>';
        case 'einheit':
            return '<th style="width:70px">EINHEIT</th>';
        case 'artikelgruppe':
            return '<th style="width: 70px">ARTIKELGRUPPE</th>';
        case 'kategorie':
            return '<th style="min-width:120px;max-width:200px">KATEGORIE</th>';
        case 'geaendert_am':
            return '<th style="width:110px">' . sortKopf('geaendert_am', 'GEÄNDERT AM', $aktSort, $aktDir, $getParams) . '</th>';
        case 'ek':
            return '<th style="width:80px;text-align:right">EK</th>';
        case 'marge':
            return '<th style="width:70px;text-align:right">MARGE</th>';
        case 'charge':
            return '<th style="width:60px;text-align:center">' . sortKopf('charge', 'CHARGE', $aktSort, $aktDir, $getParams) . '</th>';
        case 'merkmale':
            return '<th style="width:100px">MERKMALE</th>';
        case 'lagerplatz':
            return '<th style="width:100px">LAGERPLATZ</th>';
        case 'letzte_inventur':
            return '<th style="width:100px">INVENTUR</th>';
    }
    return '';
}

// Prüft ob eine EAN mehrfach in der DB vergeben ist -- fürs Hervorheben der EAN-Zelle,
// damit man beim Aufklappen einer Vater/Kind-Familie nicht jede EAN von Hand mit allen
// anderen vergleichen muss (Jackys Wunsch 2026-08-26). Lazy + statisch gecacht: die Liste
// wird nur einmal pro Seitenaufruf geladen, und nur dann, wenn die EAN-Spalte überhaupt
// eine Zelle rendert (spart die Abfrage bei jedem normalen Listenaufruf ohne EAN-Spalte).
/** Stammplatz (fett) + Nachfüllplatz; Väter ohne eigenen Platz zeigen nichts (Plätze hängen an den Varianten). */
function lagerplatzZelle(array $a): string
{
    if (empty($a['stammplatz']) && empty($a['nachfuellplatz'])) {
        return '<td style="font-size:12px;color:var(--color-text-muted)">–</td>';
    }
    return '<td style="font-size:12px;font-family:monospace;white-space:nowrap">'
        . '<strong>' . htmlspecialchars($a['stammplatz'] ?? '–') . '</strong>'
        . (!empty($a['nachfuellplatz']) ? ' <span style="color:var(--color-text-muted)" title="Nachfüllplatz">/ ' . htmlspecialchars($a['nachfuellplatz']) . '</span>' : '')
        . '</td>';
}

function istDoppelteEanWert(?string $ean): bool
{
    static $doppelteCodes = null;
    if ($ean === null || $ean === '') return false;
    if ($doppelteCodes === null) {
        $doppelteCodes = array_flip((new ArtikelRepository())->findDoppelteEanCodes());
    }
    return isset($doppelteCodes[$ean]);
}

// Renderer für Vater-Zeilen-Zellen (TD)
function spalteVaterTd(string $key, array $a, string $bstKlasse, string $bstTitle, string $statusChips, bool $hatTeureresKind, array $shopNamenById): string
{
    switch ($key) {
        case 'status':
            return '<td class="status-cell">' . $statusChips . '</td>';
        case 'shops':
            return '<td class="kanal-cell">' . renderShopChips($a, $shopNamenById) . '</td>';
        case 'bestand':
            $ist  = (float)$a['gesamtbestand'];
            $res  = (float)($a['reserviert'] ?? 0);
            $verf = $ist - $res;
            $vc   = $verf <= 0 && $ist > 0 ? '#dc2626' : ($verf <= 2 && $res > 0 ? '#d97706' : '#059669');
            $html = formatBestand($ist);
            if ($res > 0) {
                $html .= ' / <span style="font-size:11px;color:#d97706">' . formatBestand($res) . '</span>'
                    . ' / <span style="font-size:11px;color:' . $vc . ';font-weight:600">' . formatBestand($verf) . '</span>';
            }
            return '<td style="text-align:right;white-space:nowrap" class="' . $bstKlasse . '" ' . $bstTitle . '>' . $html . '</td>';
        case 'preis':
            if (!$a['brutto_vk']) return '<td style="text-align:right" class="preis-cell">–</td>';
            $ab = $hatTeureresKind ? '<span style="font-size:10px;color:var(--color-text-muted)">ab </span>' : '';
            return '<td style="text-align:right" class="preis-cell">' . $ab . number_format((float)$a['brutto_vk'], 2, ',', '.') . ' €</td>';
        case 'hersteller':
            return '<td>' . htmlspecialchars($a['hersteller'] ?? '–') . '</td>';
        case 'artikeltyp':
            return '<td style="font-size:12px;color:var(--color-text-muted)">' . htmlspecialchars($a['artikeltyp_name'] ?? '–') . '</td>';
        case 'ean':
            if (istDoppelteEanWert($a['ean'] ?? null)) {
                return '<td style="font-size:12px;color:#dc2626;font-weight:600" title="Diese EAN ist mehrfach vergeben">⚠ ' . htmlspecialchars($a['ean']) . '</td>';
            }
            return '<td style="font-size:12px;color:var(--color-text-muted)">' . htmlspecialchars($a['ean'] ?? '–') . '</td>';
        case 'einheit':
            return '<td>' . htmlspecialchars($a['einheit_kuerzel'] ?? '–') . '</td>';
        case 'artikelgruppe':
            return '<td>' . htmlspecialchars($a['artikelgruppe'] ?? '–') . '</td>';
        case 'kategorie':
            $kat = htmlspecialchars($a['kategorien'] ?? '');
            return '<td style="font-size:12px;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="' . $kat . '">' . ($kat ?: '–') . '</td>';
        case 'geaendert_am':
            return '<td style="font-size:12px;color:var(--color-text-muted)">' . ($a['geaendert_am'] ? date('d.m.Y', strtotime($a['geaendert_am'])) : '–') . '</td>';
        case 'ek':
            return '<td style="text-align:right;font-size:12px">' . ($a['standard_ek'] !== null ? number_format((float)$a['standard_ek'], 2, ',', '.') . ' €' : '–') . '</td>';
        case 'marge':
            $m = '–';
            if ($a['brutto_vk'] && $a['standard_ek'] !== null && $a['steuersatz']) {
                $nVk = (float)$a['brutto_vk'] / (1 + (float)$a['steuersatz'] / 100);
                if ($nVk > 0) $m = round((($nVk - (float)$a['standard_ek']) / $nVk) * 100, 1) . ' %';
            }
            return '<td style="text-align:right;font-size:12px">' . $m . '</td>';
        case 'charge':
            return '<td style="text-align:center">' . ($a['charge_pflicht'] ? '✓' : '') . '</td>';
        case 'merkmale':
            $mrk = htmlspecialchars($a['merkmale'] ?? '');
            return '<td style="font-size:12px;color:var(--color-text-muted);max-width:100px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="' . $mrk . '">' . ($mrk ?: '–') . '</td>';
        case 'lagerplatz':
            return lagerplatzZelle($a);
        case 'letzte_inventur':
            $datum = $a['letzte_inventur_am'] ?? null;
            return '<td style="font-size:12px;color:var(--color-text-muted)">'
                . ($datum ? date('d.m.Y', strtotime($datum)) : '–') . '</td>';
    }
    return '<td></td>';
}

// Renderer für Kind-Zeilen -- zeigt seit 2026-08-05 dieselben Spalten wie
// spalteTd() (Vater), nicht mehr nur bestand/preis/ean/status/shops/charge.
// Grund: bei aufgeklappten Kindern sonst unschöne Lücken in der Anzeige +
// erschwerte Fehlersuche (z.B. fehlender Hersteller bei einzelnen Kindern
// fällt so sofort auf, siehe [[bug_hersteller_modal_insert]]-artige Fälle).
// findKinderFuerListe() lädt dafür dieselben Felder wie die Vater-Query.
function spalteKindTd(string $key, array $k, string $kindBstKlasse, string $kindBstTitle, string $kindStatusChips, array $shopNamenById): string
{
    switch ($key) {
        case 'status':
            return '<td class="status-cell">' . $kindStatusChips . '</td>';
        case 'shops':
            return '<td class="kanal-cell">' . renderShopChips($k, $shopNamenById) . '</td>';
        case 'bestand':
            $kist  = (float)$k['gesamtbestand'];
            $kres  = (float)($k['reserviert'] ?? 0);
            $kverf = $kist - $kres;
            $kvc   = $kverf <= 0 && $kist > 0 ? '#dc2626' : ($kverf <= 2 && $kres > 0 ? '#d97706' : '#059669');
            $khtml = formatBestand($kist);
            if ($kres > 0) {
                $khtml .= ' / <span style="font-size:11px;color:#d97706">' . formatBestand($kres) . '</span>'
                    . ' / <span style="font-size:11px;color:' . $kvc . ';font-weight:600">' . formatBestand($kverf) . '</span>';
            }
            return '<td style="text-align:right;font-size:12px;white-space:nowrap" class="' . $kindBstKlasse . '" ' . $kindBstTitle . '>' . $khtml . '</td>';
        case 'preis':
            return '<td style="text-align:right;font-size:12px" class="preis-cell">' . ($k['brutto_vk'] ? number_format((float)$k['brutto_vk'], 2, ',', '.') . ' €' : '–') . '</td>';
        case 'hersteller':
            return '<td>' . htmlspecialchars($k['hersteller'] ?? '–') . '</td>';
        case 'artikeltyp':
            return '<td style="font-size:12px;color:var(--color-text-muted)">' . htmlspecialchars($k['artikeltyp_name'] ?? '–') . '</td>';
        case 'ean':
            if (istDoppelteEanWert($k['ean'] ?? null)) {
                return '<td style="font-size:12px;color:#dc2626;font-weight:600" title="Diese EAN ist mehrfach vergeben">⚠ ' . htmlspecialchars($k['ean']) . '</td>';
            }
            return '<td style="font-size:12px;color:var(--color-text-muted)">' . htmlspecialchars($k['ean'] ?? '–') . '</td>';
        case 'einheit':
            return '<td>' . htmlspecialchars($k['einheit_kuerzel'] ?? '–') . '</td>';
        case 'artikelgruppe':
            return '<td>' . htmlspecialchars($k['artikelgruppe'] ?? '–') . '</td>';
        case 'kategorie':
            $kat = htmlspecialchars($k['kategorien'] ?? '');
            return '<td style="font-size:12px;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="' . $kat . '">' . ($kat ?: '–') . '</td>';
        case 'geaendert_am':
            return '<td style="font-size:12px;color:var(--color-text-muted)">' . ($k['geaendert_am'] ? date('d.m.Y', strtotime($k['geaendert_am'])) : '–') . '</td>';
        case 'ek':
            return '<td style="text-align:right;font-size:12px">' . ($k['standard_ek'] !== null ? number_format((float)$k['standard_ek'], 2, ',', '.') . ' €' : '–') . '</td>';
        case 'marge':
            $m = '–';
            if ($k['brutto_vk'] && $k['standard_ek'] !== null && $k['steuersatz']) {
                $nVk = (float)$k['brutto_vk'] / (1 + (float)$k['steuersatz'] / 100);
                if ($nVk > 0) $m = round((($nVk - (float)$k['standard_ek']) / $nVk) * 100, 1) . ' %';
            }
            return '<td style="text-align:right;font-size:12px">' . $m . '</td>';
        case 'charge':
            return '<td style="text-align:center">' . ($k['charge_pflicht'] ? '✓' : '') . '</td>';
        case 'merkmale':
            $mrk = htmlspecialchars($k['merkmale'] ?? '');
            return '<td style="font-size:12px;color:var(--color-text-muted);max-width:100px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="' . $mrk . '">' . ($mrk ?: '–') . '</td>';
        case 'lagerplatz':
            return lagerplatzZelle($k);
        case 'letzte_inventur':
            $datum = $k['letzte_inventur_am'] ?? null;
            return '<td style="font-size:12px;color:var(--color-text-muted)">'
                . ($datum ? date('d.m.Y', strtotime($datum)) : '–') . '</td>';
    }
    return '<td></td>';
}

// Renderer für Zustandsartikel-Zeilen
function spalteZustandTd(string $key, array $za, string $zaBstKlasse, string $zaSuffix): string
{
    switch ($key) {
        case 'status':
            $chips = '<span class="sc" style="background:#dbeafe;color:#1e40af;border:1px solid #93c5fd">' . $zaSuffix . '</span>';
            if (!$za['aktiv']) $chips .= '<span class="sc sc-deaktiviert">Deaktiviert</span>';
            return '<td class="status-cell">' . $chips . '</td>';
        case 'bestand':
            return '<td style="text-align:right;font-size:12px" class="' . $zaBstKlasse . '">' . formatBestand($za['gesamtbestand']) . '</td>';
        case 'preis':
            return '<td style="text-align:right;font-size:12px">–</td>';
    }
    return '<td></td>';
}


$statusFilter     = $_GET['status_filter'] ?? '';
$aktivKategorieId = (int)($_GET['kategorie_id'] ?? 0) ?: null;

// Sortierung
$erlaubtSort = ['artikelnummer', 'name', 'bestand', 'preis', 'hersteller', 'artikeltyp', 'geaendert_am', 'charge'];
$aktSort = in_array($_GET['sort'] ?? '', $erlaubtSort) ? $_GET['sort'] : 'artikelnummer';
$aktDir  = ($_GET['dir'] ?? '') === 'desc' ? 'desc' : 'asc';
$sortMap = [
    'artikelnummer' => 'a.artikelnummer',
    'name'          => 'a.name',
    'bestand'       => 'gesamtbestand',
    'preis'         => 'COALESCE(ap.brutto_vk, 0)',
    'hersteller'    => 'h.name',
    'artikeltyp'    => 'at.name',
    'geaendert_am'  => 'a.geaendert_am',
    'charge'        => 'a.charge_pflicht',
];
$sortSpalteSQL = $sortMap[$aktSort];
$sortDirSQL    = strtoupper($aktDir);

// Kategorie-Filter auf alle Nachkommen ausweiten (damit "Wolle" auch Unterkategorien zeigt)
// - außer die Checkbox "nur direkt zugeordnet" ist gesetzt
$nurDirekteKategorie = isset($_GET['nurDirekteKategorie']);
$alleKatIds = null;
if ($aktivKategorieId) {
    $alleKatIds = $nurDirekteKategorie
        ? [$aktivKategorieId]
        : array_merge([$aktivKategorieId], $service->getAlleNachkommenIds($aktivKategorieId));
}

$qualitaetFilter = in_array($statusFilter, ['keine_ean', 'doppelte_ean', 'keine_bilder', 'keine_gruppe', 'keine_hersteller', 'kein_ek']) ? $statusFilter : '';

$filter = [
    'q'               => trim($_GET['q'] ?? ''),
    'hersteller_id'   => (int)($_GET['hersteller_id'] ?? 0) ?: null,
    'artikeltyp_id'   => (int)($_GET['artikeltyp_id'] ?? 0) ?: null,
    'nurMitBestand'   => isset($_GET['nurMitBestand']),
    'mitInaktiven'    => isset($_GET['inaktive']) || $statusFilter === 'inaktiv',
    'status_filter'   => $statusFilter,
    'kategorie_ids'   => $alleKatIds,
    'nurKategorielos' => $statusFilter === 'ohnekat',
    'qualitaet'       => $qualitaetFilter,
    'kanal_shop_id'   => (int)($_GET['kanal_filter'] ?? 0) ?: null,
    'lagerplatz_id'   => (int)($_GET['lagerplatz_id'] ?? 0) ?: null,
    'mit_partnerware' => !empty($_GET['partnerware']),
    'sort'            => $aktSort,
    'dir'             => $aktDir,
];

// „Alle Treffer auswählen“: nur die IDs aller Seiten als JSON (Massenaktionen über die Seitengrenze hinweg)
if (isset($_GET['nur_ids'])) {
    header('Content-Type: application/json');
    echo json_encode(['ids' => $service->findeAlleTrefferIds($filter)]);
    exit;
}

$kategorienBaum = $service->getKategorienBaum();

// Lagerplätze für Massenaktion "Lagerplatz zuweisen" + Filter-Hinweis
require_once __DIR__ . '/../../src/modules/lager/LagerService.php';
$lagerplatzOptionen = [];
$lagerplatzFilterName = null;
foreach ((new LagerService())->getAlleLagerplaetze(0, 1) as $lpOpt) {
    $lagerplatzOptionen[$lpOpt['lager_name']][] = $lpOpt;
    if ((int)$lpOpt['id'] === (int)($filter['lagerplatz_id'] ?? 0)) $lagerplatzFilterName = $lpOpt['bezeichnung'];
}

$seite = (int)($_GET['seite'] ?? 1);
// „alle“ = eine lange Seite (für Massenaktionen über große Gruppen) – Ladezeit bewusst in Kauf genommen
$alleAufEinerSeite = ($_GET['pro_seite'] ?? '') === 'alle';
$proSeite = $alleAufEinerSeite ? 1000000 : max(1, (int)($_GET['pro_seite'] ?? 12));

$offset = ($seite - 1) * $proSeite;

$artikel = $controller->index($filter, $proSeite, $offset);
$preisStatus = $service->getPreisStatusFuerListe(array_column($artikel, 'id'));

$vaterIds = array_column($artikel, 'id');

$alleKinder = $service->getKinderFuerListe($vaterIds, $sortSpalteSQL, $sortDirSQL);
// Inaktive Kinder wie inaktive Hauptartikel nur mit "Auch inaktive" (oder Status "Inaktiv") zeigen
if (!$filter['mitInaktiven']) {
    $alleKinder = array_values(array_filter($alleKinder, fn($k) => (int) $k['aktiv'] === 1));
}
$kinderNachVater = [];
foreach ($alleKinder as $k) {
    $kinderNachVater[$k['vaterartikel_id']][] = $k;
}

$zustandsNachVater = $service->getZustandsArtikelFuerListe($vaterIds);

// Zustandsartikel auch für Kind-Artikel (Varianten) prüfen
$kindIds = array_column($alleKinder, 'id');
$zustandsNachKind = [];
if (!empty($kindIds)) {
    $zsKinder = $service->getZustandsArtikelFuerListe($kindIds);
    foreach ($zsKinder as $kindId => $zsListe) {
        foreach ($zsListe as $zs) {
            if ((float)$zs['gesamtbestand'] > 0) {
                $zustandsNachKind[$kindId] = true;
                break;
            }
        }
    }
}

// Hauptbilder für alle sichtbaren Zeilen (Väter+Kinder+Zustandsartikel) auf einmal holen
$alleThumbIds = $vaterIds;
foreach ($alleKinder as $k) {
    $alleThumbIds[] = $k['id'];
}
foreach ($zustandsNachVater as $zsListe) {
    foreach ($zsListe as $za) {
        $alleThumbIds[] = $za['id'];
    }
}
$hauptbilder = (new BilderRepository())->findHauptbilderByArtikelIds($alleThumbIds);

// Rendert die Thumbnail-Zelle: Hauptbild wenn vorhanden, sonst der graue Platzhalter.
// $kind = true → kleinere Variante der Box (Kind-/Zustandsartikel-Zeilen).
// Bei Hover zeigt reines CSS (siehe .thumb-preview) eine größere Vorschau mit Name+Preis.
function renderThumbCell(int $artikelId, array $hauptbilder, string $name, ?float $preis, bool $kind = false): string
{
    $klasse = $kind ? 'artikel-thumb artikel-thumb-kind' : 'artikel-thumb';
    if (!isset($hauptbilder[$artikelId])) {
        return "<div class=\"$klasse\"></div>";
    }
    $bild = $hauptbilder[$artikelId];
    $url  = BASE_PATH . '/uploads/artikel/' . $artikelId . '/' . htmlspecialchars($bild['dateiname']);
    $alt  = htmlspecialchars($bild['alt_text']);
    $preisText = $preis !== null ? number_format($preis, 2, ',', '.') . ' €' : '–';

    return "<div class=\"$klasse thumb-hat-bild\">"
        . "<img src=\"$url\" alt=\"$alt\" loading=\"lazy\">"
        . "<div class=\"thumb-preview\">"
        .   "<img src=\"$url\" alt=\"$alt\">"
        .   "<div class=\"thumb-preview-name\">" . htmlspecialchars($name) . "</div>"
        .   "<div class=\"thumb-preview-preis\">$preisText</div>"
        . "</div></div>";
}

$gesamt = $controller->count($filter);
$seitenAnzahl = (int) ceil($gesamt / $proSeite);

// Bestand-Anzeige: ohne Nachkomma wenn ganzzahlig
function formatBestand(int|float|string $wert): string
{
    $f = (float)$wert;
    return ($f == floor($f)) ? number_format((int)$f, 0, ',', '.') : number_format($f, 3, ',', '.');
}

// Smart Pagination mit "…" bei vielen Seiten
function buildPaginierung(int $aktuelleSeite, int $gesamtSeiten, int $fenster = 2): array
{
    if ($gesamtSeiten <= 1) return [];
    $seiten = [1];
    $von = max(2, $aktuelleSeite - $fenster);
    $bis = min($gesamtSeiten - 1, $aktuelleSeite + $fenster);
    if ($von > 2) $seiten[] = '…';
    for ($i = $von; $i <= $bis; $i++) $seiten[] = $i;
    if ($bis < $gesamtSeiten - 1) $seiten[] = '…';
    $seiten[] = $gesamtSeiten;
    return $seiten;
}

// Hilfsfunktion: klickbarer Spaltenheader mit Sort-Indikator
function sortKopf(string $spalte, string $label, string $aktSort, string $aktDir, array $getParams): string
{
    $istAktiv = $aktSort === $spalte;
    $neueDir  = ($istAktiv && $aktDir === 'asc') ? 'desc' : 'asc';
    $p  = array_merge($getParams, ['sort' => $spalte, 'dir' => $neueDir, 'seite' => 1]);
    $qs = http_build_query($p);
    $pfeil = $istAktiv ? ($aktDir === 'asc' ? ' ▲' : ' ▼') : ' ↕';
    $farbe = $istAktiv ? 'color:var(--color-nav)' : 'color:inherit;opacity:.7';
    return '<a href="liste.php?' . $qs . '" style="' . $farbe . ';text-decoration:none;white-space:nowrap;cursor:pointer">'
        . htmlspecialchars($label) . $pfeil . '</a>';
}


function renderShopChips(array $artikel, array $shopNamenById): string
{
    // K-Kanäle (Kassen) werden nicht angezeigt — sie gelten immer für alle Artikel.
    // S-Kanäle (Shops) kommen aus artikel_shops, Code "S{shop_id}" (siehe ArtikelRepository::findAll()/findKinderFuerListe()).
    $html = '';
    foreach (explode(',', $artikel['shop_kanaele'] ?? '') as $code) {
        $code = trim($code);
        if ($code === '') continue;
        $shopId = (int) substr($code, 1);
        $name = $shopNamenById[$shopId] ?? $code;
        $html .= '<span class="kc kc-s' . $shopId . '" title="' . htmlspecialchars($name) . '">' . htmlspecialchars($code) . '</span>';
    }
    // Nur bei Kind-Zeilen befüllt (siehe ArtikelRepository::findKinderFuerListe()):
    // Kind selbst ist für den Kanal aktiv, aber unsichtbar, weil der Vater es dort
    // nicht ist -- hellgrau statt farbig, damit der gespeicherte Wunsch nicht
    // einfach spurlos verschwindet (Fund 06.08.2026).
    foreach (explode(',', $artikel['shop_kanaele_blockiert'] ?? '') as $code) {
        $code = trim($code);
        if ($code === '') continue;
        $shopId = (int) substr($code, 1);
        $name = $shopNamenById[$shopId] ?? $code;
        $html .= '<span class="kc kc-blockiert" title="' . htmlspecialchars($name)
            . ' — für diesen Kanal aktiv, aber unsichtbar, weil der Vater dort nicht aktiv ist">'
            . htmlspecialchars($code) . '</span>';
    }
    return $html !== '' ? $html : '–';
}

/**
 * Prüft ob ein Artikel-Array alle Suchwörter enthält (Name + Nr + EAN).
 * Alle Terme müssen matchen (AND-Logik).
 */
function matchesSuche(array $artikel, array $terms): bool
{
    $haystack = strtolower(($artikel['name'] ?? '') . ' ' . ($artikel['artikelnummer'] ?? '') . ' ' . ($artikel['ean'] ?? ''));
    foreach ($terms as $term) {
        if (!str_contains($haystack, $term)) return false;
    }
    return true;
}

function kindAbweichungen(array $kind, array $vater): array
{
    $abw = [];
    if (!$kind['aktiv'] && $vater['aktiv']) {
        $abw[] = 'Inaktiv';
    }
    if ((int)$kind['ist_auslaufartikel'] !== (int)$vater['ist_auslaufartikel']) {
        $abw[] = 'Auslauf';
    }
    $kp = $kind['brutto_vk'] !== null ? (float)$kind['brutto_vk'] : null;
    $vp = $vater['brutto_vk'] !== null ? (float)$vater['brutto_vk'] : null;
    if ($kp !== $vp) {
        $abw[] = 'Preis';
    }
    if ((int)$kind['ueberverkauf_erlaubt'] !== (int)$vater['ueberverkauf_erlaubt']) {
        $abw[] = 'Überverkauf';
    }
    return $abw;
}

$pageTitle    = "Artikelliste";
$activeModule = "artikel";

// Picker-Zeilen als HTML-String vorbereiten (kein PHP in heredoc möglich)
ob_start();
foreach ($alleSpaltenDef as $key => $def):
    $isPlaceholder = !$def['baubar'] ? ' placeholder' : '';
    $checked  = sp($key, $aktiveSpalten) ? ' checked' : '';
    $disabled = !$def['baubar'] ? ' disabled' : '';
    $label    = htmlspecialchars($def['label']) . (!$def['baubar'] ? ' ⏳' : '');
    $sortierbtn = $def['baubar']
        ? '<button class="spalten-sortierbtn" data-dir="up" title="Nach oben">↑</button>'
        . '<button class="spalten-sortierbtn" data-dir="down" title="Nach unten">↓</button>'
        : '';
    echo "<div class=\"spalten-panel-zeile{$isPlaceholder}\" data-key=\"{$key}\">"
        . "<input type=\"checkbox\" id=\"sp-{$key}\"{$checked}{$disabled}>"
        . "<label for=\"sp-{$key}\">{$label}</label>"
        . "{$sortierbtn}</div>\n";
endforeach;
$pickerZeilenHtml = ob_get_clean();

$exportParams = $_GET;
unset($exportParams['seite']);
$queryOhneSeite = htmlspecialchars(http_build_query($exportParams));

$jtlImportLinks = Firma::jtlUebernahme()
    ? '<a href="jtl_import.php">JTL Vater+Kind-Import</a><a href="jtl_bilder_import.php">JTL Bilder-Import</a>'
    : '';
$jtlBenennungLink = Firma::jtlUebernahme() ? '<a href="jtl_benennung.php">JTL: neue Nummern (Vorschau)</a>' : '';
$actionBarContent = <<<HTML
<a href="neu.php" class="btn btn-primary btn-sm">+ Neu</a>
<button class="btn btn-secondary btn-sm">Kopieren</button>
<div class="actionbar-sep"></div>
<details class="actionbar-menue">
    <summary class="btn btn-secondary btn-sm">⬇ Import ▾</summary>
    <div class="actionbar-menue-liste">
        <a href="import.php">CSV-Import</a>
        {$jtlImportLinks}
        <a href="lang_import.php">Lang-Yarns-Import</a>
        {$jtlBenennungLink}
    </div>
</details>
<a href="liste_export.php?{$queryOhneSeite}" class="btn btn-secondary btn-sm" title="Kontrollliste als CSV (Typ/Gruppe/Einheit/Hersteller)">⬆ Export</a>
<div class="actionbar-right">
    <span style="color:var(--color-text-muted);font-size:13px">Ausgewählt:</span>
    <span id="ausgewaehlt-count" style="color:var(--color-text-muted);font-size:13px">0</span>
    <a href="#" id="alle-treffer" style="display:none;font-size:13px" title="Auch die Artikel auf den anderen Seiten (gleicher Filter) – inkl. Varianten"></a>
    <select id="massen-aktion" class="btn btn-secondary btn-sm">
        <option value="">Aktion ▼</option>
        <option value="aktivieren">Aktivieren</option>
        <option value="deaktivieren">Deaktivieren</option>
        <option value="ist_auslaufartikel">ist Auslaufartikel</option>
        <option value="kein_auslaufartikel">kein Auslaufartikel</option>
        <option value="uv_erlauben">Überverkauf erlauben (Üv)</option>
        <option value="uv_verbieten">Überverkauf nicht erlauben</option>
        <option value="kategorie_zuweisen">Kategorie zuweisen</option>
        <option value="kategorie_entfernen">Kategorie entfernen</option>
        <option value="kanal_zuweisen">Kanal zuweisen</option>
        <option value="kanal_neu_synchronisieren">Erneut synchronisieren (Shop)</option>
        <option value="lagerplatz_zuweisen">Lagerplatz zuweisen</option>
        <option value="merkmal_setzen">Merkmal setzen (z.B. Pflege)</option>
        <option value="preise_aendern">💶 Preise ändern</option>
        <option value="varianten_muster">🧬 Varianten-Muster übernehmen</option>
        <option value="an_vater_haengen">🔗 An Vater hängen</option>
        <option value="mengen_aktion">🛒 Zu Mengen-Aktion hinzufügen</option>
        <option value="preisschilder">🏷 Preisschilder drucken</option>
        <option value="kuvert_etikett">🖨 Kuvert-Etiketten drucken</option>
        <option value="kassenliste">🧾 Kassen-Liste drucken</option>
        <option value="eigentuemer">Eigentümer setzen (Hauptfirma / Partner)</option>
        <option value="mietfach_export">📦 Für Mietfach exportieren</option>
    </select>
    <button id="massen-ausfuehren" class="btn btn-primary btn-sm">Ausführen</button>
    <div class="actionbar-sep"></div>
    <div class="spalten-picker-wrap">
        <button id="spalten-picker-btn" class="btn btn-secondary btn-sm" title="Spalten konfigurieren">⚙ Spalten</button>
        <div class="spalten-panel" id="spalten-panel">
            <div class="spalten-panel-titel">Sichtbare Spalten</div>
            $pickerZeilenHtml
            <div class="spalten-panel-footer">
                <button id="spalten-reset" class="btn btn-secondary btn-sm">Zurück zum Standard</button>
                <button id="spalten-anwenden" class="btn btn-primary btn-sm">Anwenden</button>
            </div>
        </div>
    </div>
</div>
HTML;

require_once __DIR__ . '/../includes/shell_top.php';

?>

<?php if (!empty($filter['lagerplatz_id'])): ?>
    <div style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;padding:8px 14px;border-radius:6px;margin-bottom:10px;font-size:13px">
        📍 Gefiltert nach Lagerplatz <strong style="font-family:monospace"><?= htmlspecialchars($lagerplatzFilterName ?? ('#' . (int)$filter['lagerplatz_id'])) ?></strong>
        (Stamm- oder Nachfüllplatz) — <a href="?<?= htmlspecialchars(http_build_query(array_diff_key($_GET, ['lagerplatz_id' => 1, 'seite' => 1]))) ?>">Filter entfernen</a>
    </div>
<?php endif; ?>
<?php if ($flashErfolg): ?>
    <div class="success-banner" id="flash-php">✓ <?= htmlspecialchars(is_array($flashErfolg) ? implode(', ', $flashErfolg) : $flashErfolg) ?></div>
<?php endif; ?>
<?php if ($flashFehler): ?>
    <div class="error-banner" id="flash-php-err">✗ <?= htmlspecialchars(is_array($flashFehler) ? implode(' · ', $flashFehler) : $flashFehler) ?></div>
<?php endif; ?>
<?php if ($flashErfolg || $flashFehler): ?>
<script>
    (function () {
        ['flash-php', 'flash-php-err'].forEach(function (id) {
            var el = document.getElementById(id);
            if (el) setTimeout(function () { el.style.display = 'none'; }, 3000);
        });
    })();
</script>
<?php endif; ?>

<div class="card">
    <form method="GET" action="liste.php" class="filter-bar">
        <input type="text" name="q" class="erp-input"
            value="<?= htmlspecialchars($_GET['q'] ?? '') ?>"
            placeholder="🔍 Suche Artikel, EAN, Name…" style="min-width:240px">
        <select name="hersteller_id" class="erp-select" onchange="this.form.requestSubmit()">
            <option value="">– Hersteller –</option>
            <?php foreach ($alleHersteller as $h): ?>
                <option value="<?= $h['id'] ?>" <?= ($_GET['hersteller_id'] ?? '') == $h['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($h['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <select name="artikeltyp_id" class="erp-select" onchange="this.form.requestSubmit()">
            <option value="">– Artikel-Typ –</option>
            <?php foreach ($alleArtikeltypen as $t): ?>
                <option value="<?= $t['id'] ?>" <?= ($_GET['artikeltyp_id'] ?? '') == $t['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($t['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <select name="status_filter" class="erp-select" onchange="this.form.requestSubmit()">
            <option value="">– Status / Qualität –</option>
            <optgroup label="Status">
                <option value="auslauf" <?= $statusFilter === 'auslauf'  ? 'selected' : '' ?>>Auslaufartikel</option>
                <option value="uv" <?= $statusFilter === 'uv'       ? 'selected' : '' ?>>Überverkauf aktiv</option>
                <option value="fehlbest" <?= $statusFilter === 'fehlbest' ? 'selected' : '' ?>>Fehlbestand / Unterdeckung</option>
                <option value="inaktiv" <?= $statusFilter === 'inaktiv'  ? 'selected' : '' ?>>Inaktiv</option>
                <option value="ohnekat" <?= $statusFilter === 'ohnekat'  ? 'selected' : '' ?>>Ohne Kategorie</option>
                <option value="system" <?= $statusFilter === 'system'  ? 'selected' : '' ?>>Systemartikel (Diverses, Fachmiete)</option>
            </optgroup>
            <optgroup label="Qualitätsprüfung">
                <option value="keine_ean" <?= $statusFilter === 'keine_ean'    ? 'selected' : '' ?>>Keine EAN</option>
                <option value="doppelte_ean" <?= $statusFilter === 'doppelte_ean' ? 'selected' : '' ?>>Doppelte EAN</option>
                <option value="keine_bilder" <?= $statusFilter === 'keine_bilder' ? 'selected' : '' ?>>Keine Bilder</option>
                <option value="keine_gruppe" <?= $statusFilter === 'keine_gruppe' ? 'selected' : '' ?>>Keine Artikelgruppe</option>
                <option value="keine_hersteller" <?= $statusFilter === 'keine_hersteller' ? 'selected' : '' ?>>Kein Hersteller</option>
                <option value="kein_ek" <?= $statusFilter === 'kein_ek' ? 'selected' : '' ?>>Kein EK (mit Bestand)</option>
            </optgroup>
            <optgroup label="Zustand (B-Ware, mit Bestand)">
                <option value="zustand_alle" <?= $statusFilter === 'zustand_alle' ? 'selected' : '' ?>>Alle Zustandsartikel</option>
                <option value="zustand_retour" <?= $statusFilter === 'zustand_retour' ? 'selected' : '' ?>>Retour (-RET)</option>
                <option value="zustand_gebraucht" <?= $statusFilter === 'zustand_gebraucht' ? 'selected' : '' ?>>Gebraucht (-GEB)</option>
                <option value="zustand_beschaedigt" <?= $statusFilter === 'zustand_beschaedigt' ? 'selected' : '' ?>>Beschädigt (-BSC)</option>
            </optgroup>
        </select>
        <select name="kanal_filter" class="erp-select" onchange="this.form.requestSubmit()">
            <option value="">– Kanal –</option>
            <option disabled title="Kassen gelten immer für alle Artikel, kein eigenes Flag">K1 Kassa Boutique</option>
            <option disabled title="Kassen gelten immer für alle Artikel, kein eigenes Flag">K2 Kassa Messe</option>
            <?php foreach ($alleShops as $s): ?>
                <option value="<?= $s['id'] ?>" <?= (int)($_GET['kanal_filter'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>>
                    S<?= $s['id'] ?> <?= htmlspecialchars($s['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <label>
            <input onchange="this.form.requestSubmit()" type="checkbox" name="nurMitBestand" <?= isset($_GET['nurMitBestand']) ? 'checked' : '' ?>> Nur mit Bestand
        </label>
        <label><input onchange="this.form.requestSubmit()" type="checkbox" name="inaktive" <?= isset($_GET['inaktive']) ? 'checked' : '' ?>> Auch inaktive</label>
        <label title="Ware von Partnern (Mietfach/Kommission) — gepflegt wird sie beim jeweiligen Partner"><input onchange="this.form.requestSubmit()" type="checkbox" name="partnerware" <?= !empty($_GET['partnerware']) ? 'checked' : '' ?>> inkl. Partnerware</label>
        <?php if ($aktivKategorieId): ?>
            <input type="hidden" name="kategorie_id" value="<?= $aktivKategorieId ?>">
            <label title="Blendet Artikel aus, die nur über eine Unterkategorie hierher gehören">
                <input onchange="this.form.requestSubmit()" type="checkbox" name="nurDirekteKategorie" <?= $nurDirekteKategorie ? 'checked' : '' ?>> Nur direkt zugeordnet (ohne Unterkategorien)
            </label>
        <?php endif; ?>
        <button type="submit" class="btn btn-secondary btn-sm">Suchen</button>
        <?php if (!empty($_GET)): ?>
            <a href="liste.php?fresh=1" class="btn btn-secondary btn-sm" title="Alle Filter zurücksetzen und von vorn starten">× Reset</a>
        <?php endif; ?>
    </form>
</div>

<div class="card">
    <div style="overflow-x:auto">
        <table class="erp-table artikel-liste-table">
            <?php $getOhnePagSort = array_diff_key($_GET, array_flip(['seite', 'sort', 'dir'])); ?>
            <thead>
                <tr>
                    <th class="cb-sticky" style="width:28px; text-align:center"><input type="checkbox" id="alle-auswaehlen" title="Alle auswählen"></th>
                    <th style="width:42px"></th>
                    <th style="width:100px"><?= sortKopf('artikelnummer', 'ART.-NR.', $aktSort, $aktDir, $getOhnePagSort) ?></th>
                    <th><?= sortKopf('name', 'ARTIKELNAME', $aktSort, $aktDir, $getOhnePagSort) ?></th>
                    <?php foreach ($aktiveSpalten as $sp_key): echo spalteHeader($sp_key, $aktSort, $aktDir, $getOhnePagSort);
                    endforeach; ?>
                    <th style="width:80px"><button type="button" id="alle-toggle-btn" class="btn btn-secondary btn-xs" onclick="alleToggle()">alle zuklappen</button></th>
                </tr>
            </thead>
            <tbody>
                <?php
                // Such-Terme für Render-Filter vorbereiten (leer = keine Suche aktiv)
                $suchAktiv = !empty($filter['q']);
                $renderTerms = $suchAktiv ? array_values(array_filter(explode(' ', strtolower(trim($filter['q']))))) : [];
                ?>
                <?php foreach ($artikel as $a):
                    $kinder = $kinderNachVater[$a['id']] ?? [];

                    // Kinder filtern: nur matchende anzeigen wenn Vater selbst nicht matcht
                    // Gilt für Text-Suche UND Status-Filter die Kinder einschließen
                    $kinderGefiltertFuerSuche = false;
                    if (!empty($kinder)) {
                        if ($suchAktiv && !matchesSuche($a, $renderTerms)) {
                            $kinder = array_values(array_filter($kinder, fn($k) => matchesSuche($k, $renderTerms)));
                            $kinderGefiltertFuerSuche = true;
                        } elseif ($filter['status_filter'] === 'auslauf' && !$a['ist_auslaufartikel']) {
                            // Vater matcht nur wegen Kind-Auslauf → nur Auslauf-Kinder zeigen
                            $kinder = array_values(array_filter($kinder, fn($k) => $k['ist_auslaufartikel']));
                            $kinderGefiltertFuerSuche = true;
                        } elseif ($filter['status_filter'] === 'uv' && !$a['ueberverkauf_erlaubt']) {
                            // Vater matcht nur wegen Kind-ÜV → nur ÜV-Kinder zeigen
                            $kinder = array_values(array_filter($kinder, fn($k) => $k['ueberverkauf_erlaubt']));
                            $kinderGefiltertFuerSuche = true;
                        }
                    }

                    // Auto-Expand: bei aktiver Suche ODER wenn Kinder gefiltert wurden
                    $autoExpand = $suchAktiv || $kinderGefiltertFuerSuche;

                    $hatKinder = count($kinder) > 0;
                    // Status-Chips für Vater
                    $statusChips = '';
                    if (!empty($a['partner_id']))
                        $statusChips .= '<span class="sc sc-partner" title="Gehört: ' . htmlspecialchars($a['partner_name'] ?? '') . '">' . htmlspecialchars($a['partner_kurz'] ?? 'Partner') . '</span>';
                    if (!$a['aktiv'])
                        $statusChips .= '<span class="sc sc-deaktiviert">Deaktiviert</span>';
                    if ($a['aktiv'] && $a['ist_auslaufartikel'])
                        $statusChips .= '<span class="sc sc-auslauf">Auslauf</span>';
                    if ($a['ueberverkauf_erlaubt'])
                        $statusChips .= '<span class="sc sc-uv" title="Überverkauf aktiviert">Üv</span>';
                    // Fehlbest. nur wenn Reservierungen den physischen Bestand übersteigen
                    if ($a['aktiv'] && (float)($a['reserviert'] ?? 0) > (float)$a['gesamtbestand'])
                        $statusChips .= '<span class="sc sc-fehlbest" title="Reserviert: ' . (int)($a['reserviert'] ?? 0) . ' / Bestand: ' . (int)$a['gesamtbestand'] . '">Fehlbest.</span>';
                    if (!empty($a['ist_systemartikel']))
                        $statusChips .= '<span class="sc" style="background:#e5e7eb;color:#4b5563" title="Hilfsartikel, den das Programm braucht (z. B. freier Verkauf an der Kasse) – nicht löschen">System</span>';
                    elseif ((int)($a['kat_anzahl'] ?? 1) === 0)
                        $statusChips .= '<span class="sc sc-ohnekat" title="Kein Kategorie-Eintrag – Artikel erscheint in keinem Shop">Kein Kat.</span>';
                    // Preis-Aktions-Chips
                    $ps = $preisStatus[$a['id']] ?? null;
                    if ($ps) {
                        if ($ps['hat_sale'] && $ps['hat_aktion']) {
                            $statusChips .= '<span class="sc sc-sale" title="Manueller SALE-Preis aktiv (überschreibt Kategorie-Aktion)">SALE</span>';
                            $statusChips .= '<span class="sc sc-aktion-grau" title="Kategorie-Aktion vorhanden, aber durch SALE überschrieben">⏰</span>';
                        } elseif ($ps['hat_sale']) {
                            $statusChips .= '<span class="sc sc-sale" title="Manueller SALE-Preis aktiv">SALE</span>';
                        } elseif ($ps['hat_aktion']) {
                            $statusChips .= '<span class="sc sc-aktion" title="Kategorie-Aktion aktiv">⏰</span>';
                        }
                    }

                    // Qualitäts-Chips (nur sichtbar wenn der Qualitäts-Filter aktiv ist)
                    if ($qualitaetFilter === 'keine_ean') {
                        $statusChips .= '<span class="sc" style="background:#fef3c7;color:#92400e;border:1px solid #f59e0b" title="Kein EAN-Code vorhanden">Kein EAN</span>';
                    } elseif ($qualitaetFilter === 'doppelte_ean') {
                        $statusChips .= '<span class="sc" style="background:#fee2e2;color:#991b1b;border:1px solid #fca5a5" title="EAN-Code ist mehrfach vergeben">EAN-Duplikat</span>';
                    } elseif ($qualitaetFilter === 'keine_bilder') {
                        $statusChips .= '<span class="sc" style="background:#f3f4f6;color:#374151;border:1px solid #d1d5db" title="Keine Bilder hinterlegt">Kein Bild</span>';
                    } elseif ($qualitaetFilter === 'keine_hersteller') {
                        $statusChips .= '<span class="sc" style="background:#f3f4f6;color:#374151;border:1px solid #d1d5db" title="Kein Hersteller zugewiesen">Kein Hersteller</span>';
                    } elseif ($qualitaetFilter === 'kein_ek') {
                        $statusChips .= '<span class="sc" style="background:#fef3c7;color:#92400e;border:1px solid #f59e0b" title="Bestand vorhanden, aber kein Einkaufspreis (Artikel oder Variante) — zählt im Lagerwert mit 0 €">Kein EK</span>';
                    }

                    // ⚠ Vater-Badge
                    $vaterAbwTypen = [];
                    foreach ($kinder as $k) {
                        foreach (kindAbweichungen($k, $a) as $abw) {
                            $vaterAbwTypen[$abw] = true;
                        }
                    }
                    $vaterHatAbweichung = !empty($vaterAbwTypen);
                    $hatZustandsArtikel = !empty(array_filter($zustandsNachVater[$a['id']] ?? [], fn($z) => (float)$z['gesamtbestand'] > 0));

                    $bstKlasse = ((float)$a['gesamtbestand'] <= 0 && $a['aktiv']) ? 'bst-null' : '';
                    $bstTitle  = '';
                    if ((float)($a['reserviert'] ?? 0) > 0) {
                        $vk = (float)$a['gesamtbestand'] - (float)$a['reserviert'];
                        $bstTitle = 'title="' . formatBestand($a['gesamtbestand']) . ' physisch · '
                            . formatBestand($a['reserviert']) . ' reserviert · '
                            . formatBestand($vk) . ' verkaufbar"';
                    }

                    // "ab"-Preis: mind. ein Kind ist teurer als der Vater
                    $hatTeureresKind = false;
                    if ($a['brutto_vk'] !== null) {
                        foreach ($kinder as $k) {
                            if ($k['brutto_vk'] !== null && (float)$k['brutto_vk'] > (float)$a['brutto_vk']) {
                                $hatTeureresKind = true;
                                break;
                            }
                        }
                    }
                ?>
                    <tr class="artikel-zeile<?= !$a['aktiv'] ? ' row-inaktiv' : '' ?>">
                        <td class="cb-sticky" style="text-align:center; width:28px">
                            <input type="checkbox" class="zeile-cb" value="<?= $a['id'] ?>">
                            <?php if ($hatKinder || $hatZustandsArtikel): ?>
                                <?php $pfeilStart = $autoExpand ? '▼' : '▶'; ?>
                                <br><span id="pfeil-<?= $a['id'] ?>" onclick="toggleKinder(<?= $a['id'] ?>)"
                                    class="expand-arrow"><?= $pfeilStart ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="thumb-cell">
                            <?= renderThumbCell((int)$a['id'], $hauptbilder, $a['name'], $a['brutto_vk'] !== null ? (float)$a['brutto_vk'] : null) ?>
                        </td>
                        <td class="artnr-cell">
                            <a href="detail.php?id=<?= $a['id'] ?>"><?= htmlspecialchars($a['artikelnummer']) ?></a>
                        </td>
                        <td>
                            <span class="artikel-name"><?= htmlspecialchars($a['name']) ?></span>
                            <?php if ($hatKinder): ?>
                                <span class="varianten-count"><?= count($kinder) ?> Var.</span>
                            <?php endif; ?>
                            <?php if ($vaterHatAbweichung): ?>
                                <span class="warn-badge" title="Kind-Abweichungen: <?= htmlspecialchars(implode(', ', array_keys($vaterAbwTypen))) ?>">!</span>
                            <?php endif; ?>
                            <?php if ($hatZustandsArtikel): ?>
                                <span class="warn-badge" style="background:#2563EB" title="B-Ware / Zustandsartikel vorhanden">!</span>
                            <?php endif; ?>
                            <?php if (!empty($a['kinder_blockiert_kanaele'])): ?>
                                <?php
                                $blockierteNamen = array_map(
                                    fn($c) => $shopNamenById[(int)substr(trim($c), 1)] ?? trim($c),
                                    explode(',', $a['kinder_blockiert_kanaele'])
                                );
                                ?>
                                <span class="warn-badge" style="background:#B45309" title="Vater hier deaktiviert, aber Kinder sind noch aktiv im Kanal: <?= htmlspecialchars(implode(', ', $blockierteNamen)) ?>">!</span>
                            <?php endif; ?>
                        </td>
                        <?php foreach ($aktiveSpalten as $sp_key): echo spalteVaterTd($sp_key, $a, $bstKlasse, $bstTitle, $statusChips, $hatTeureresKind, $shopNamenById);
                        endforeach; ?>
                        <td class="aktion-cell">
                            <span class="row-aktionen">
                                <a href="detail.php?id=<?= $a['id'] ?>" class="btn btn-secondary btn-xs" title="Bearbeiten">✏️</a>
                                <a href="kopieren.php?id=<?= $a['id'] ?>" class="btn btn-secondary btn-xs" title="Kopieren">📋</a>
                                <a href="delete.php?id=<?= $a['id'] ?>" class="btn btn-secondary btn-xs" title="Deaktivieren"
                                    style="color:var(--color-danger)"
                                    onclick="return confirm('Artikel wirklich deaktivieren?')">🗑️</a>
                            </span>
                        </td>
                    </tr>

                    <?php foreach ($kinder as $k):
                        $kindAbw = kindAbweichungen($k, $a);
                        $kindStatusChips = '';
                        // Eigentümer beim Kind nur zeigen, wenn er vom Vater abweicht
                        if (!empty($k['partner_id']) && (int)$k['partner_id'] !== (int)($a['partner_id'] ?? 0))
                            $kindStatusChips .= '<span class="sc sc-partner" title="Gehört: ' . htmlspecialchars($k['partner_name'] ?? '') . '">' . htmlspecialchars($k['partner_kurz'] ?? 'Partner') . '</span>';
                        if (!$k['aktiv'])
                            $kindStatusChips .= '<span class="sc sc-deaktiviert">Deaktiviert</span>';
                        if ($k['aktiv'] && $k['ist_auslaufartikel'])
                            $kindStatusChips .= '<span class="sc sc-auslauf">Auslauf</span>';
                        if ($k['ueberverkauf_erlaubt'])
                            $kindStatusChips .= '<span class="sc sc-uv" title="Überverkauf aktiviert">Üv</span>';
                        if ($k['aktiv'] && (float)($k['reserviert'] ?? 0) > (float)$k['gesamtbestand'])
                            $kindStatusChips .= '<span class="sc sc-fehlbest" title="Reserviert: ' . (int)($k['reserviert'] ?? 0) . ' / Bestand: ' . (int)$k['gesamtbestand'] . '">Fehlbest.</span>';
                        $kindBstKlasse = ((float)$k['gesamtbestand'] <= 0 && $k['aktiv']) ? 'bst-null' : '';
                        $kindBstTitle  = '';
                        if ((float)($k['reserviert'] ?? 0) > 0) {
                            $kvk = (float)$k['gesamtbestand'] - (float)$k['reserviert'];
                            $kindBstTitle = 'title="' . formatBestand($k['gesamtbestand']) . ' physisch · '
                                . formatBestand($k['reserviert']) . ' reserviert · '
                                . formatBestand($kvk) . ' verkaufbar"';
                        }
                    ?>
                        <tr class="kind-zeile-<?= $a['id'] ?><?= $autoExpand ? '' : ' versteckt' ?> kind-zeile<?= !$k['aktiv'] ? ' row-inaktiv' : '' ?>">
                            <td class="cb-sticky" style="text-align:center"><input type="checkbox" class="zeile-cb" value="<?= $k['id'] ?>"></td>
                            <td class="thumb-cell">
                                <?= renderThumbCell((int)$k['id'], $hauptbilder, $k['name'], $k['brutto_vk'] !== null ? (float)$k['brutto_vk'] : null, true) ?>
                            </td>
                            <td class="artnr-cell" style="padding-left:20px; color:var(--color-text-muted); font-size:12px">
                                ↳ <a href="detail.php?id=<?= $k['id'] ?>"><?= htmlspecialchars($k['artikelnummer']) ?></a>
                            </td>
                            <td>
                                <span style="font-size:12px; color:var(--color-text-muted)"><?= htmlspecialchars($k['name']) ?></span>
                                <?php if (!empty($kindAbw)): ?>
                                    <span class="warn-badge" title="Abweicht vom Vater: <?= htmlspecialchars(implode(', ', $kindAbw)) ?>">!</span>
                                <?php endif; ?>
                                <?php if (!empty($zustandsNachKind[$k['id']])): ?>
                                    <span class="warn-badge" style="background:#2563EB" title="B-Ware / Zustandsartikel vorhanden">!</span>
                                <?php endif; ?>
                            </td>
                            <?php foreach ($aktiveSpalten as $sp_key): echo spalteKindTd($sp_key, $k, $kindBstKlasse, $kindBstTitle, $kindStatusChips, $shopNamenById);
                            endforeach; ?>
                            <td class="aktion-cell">
                                <span class="row-aktionen">
                                    <a href="detail.php?id=<?= $k['id'] ?>" class="btn btn-secondary btn-xs" title="Bearbeiten">✏️</a>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <?php
                    $zustandsArtikel = $zustandsNachVater[$a['id']] ?? [];
                    foreach ($zustandsArtikel as $za):
                        $zaBstKlasse = ((float)$za['gesamtbestand'] <= 0 && $za['aktiv']) ? 'bst-null' : '';
                        $zustandLabels = [
                            'gebraucht'          => 'GEB',
                            'generalueberholt'   => 'GUE',
                            'beschaedigt'        => 'BSC',
                            'retour'             => 'RET',
                            'demo'               => 'DMO',
                            'muster'             => 'MST',
                            'ausstellungsstueck' => 'AST',
                        ];
                        $zaSuffix = $zustandLabels[$za['zustand']] ?? strtoupper($za['zustand']);
                    ?>
                        <tr class="kind-zeile-<?= $a['id'] ?><?= $autoExpand ? '' : ' versteckt' ?> kind-zeile<?= !$za['aktiv'] ? ' row-inaktiv' : '' ?>">
                            <td class="cb-sticky" style="text-align:center"><input type="checkbox" class="zeile-cb" value="<?= $za['id'] ?>"></td>
                            <td class="thumb-cell">
                                <?= renderThumbCell((int)$za['id'], $hauptbilder, $za['name'], null, true) ?>
                            </td>
                            <td class="artnr-cell" style="padding-left:20px; font-size:12px">
                                ↳ <a href="detail.php?id=<?= $za['id'] ?>"><?= htmlspecialchars($za['artikelnummer']) ?></a>
                            </td>
                            <td><span style="font-size:12px; color:var(--color-text-muted)"><?= htmlspecialchars($za['name']) ?></span></td>
                            <?php foreach ($aktiveSpalten as $sp_key): echo spalteZustandTd($sp_key, $za, $zaBstKlasse, $zaSuffix);
                            endforeach; ?>
                            <td class="aktion-cell">
                                <span class="row-aktionen">
                                    <a href="detail.php?id=<?= $za['id'] ?>" class="btn btn-secondary btn-xs" title="Bearbeiten">✏️</a>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<div class="card">
    <div class="pagination-bar">
        <div class="">
            <?php if ($gesamt > 0): ?>Zeige <?= $offset + 1 ?>–<?= min($offset + $proSeite, $gesamt) ?> von <?= $gesamt ?> Hauptartikeln<?php else: ?>Keine Artikel gefunden<?php endif; ?>
        </div>
        <div class="pagination">
            <?php foreach (buildPaginierung($seite, $seitenAnzahl) as $eintrag):
                if ($eintrag === '…'): ?>
                    <span class="pagination-dots">…</span>
                <?php else:
                    $params = $_GET;
                    $params['seite'] = $eintrag;
                    $qs = http_build_query($params);
                    $aktiv = ($eintrag == $seite) ? 'active' : '';
                ?>
                    <a class="<?= $aktiv ?>" href="liste.php?<?= $qs ?>"><?= $eintrag ?></a>
            <?php endif;
            endforeach; ?>
        </div>
        <div class="">
            Hauptartikel/Seite:
            <select name="pro_seite" onchange="
            if (this.value === 'alle' && <?= (int)$gesamt ?> > 300 && !confirm('<?= (int)$gesamt ?> Hauptartikel auf einer Seite – das Laden kann eine Weile dauern. Weiter?')) { this.value = '<?= $alleAufEinerSeite ? 'alle' : (int)$proSeite ?>'; return; }
            document.getElementById('page-loader').style.display='flex';
            var p = new URLSearchParams(window.location.search);
            p.set('pro_seite', this.value);
            p.set('seite', 1);
            window.location.href = 'liste.php?' + p.toString();
        ">
                <option value="12" <?= $proSeite == 12 ? 'selected' : '' ?>>12</option>
                <option value="25" <?= $proSeite == 25 ? 'selected' : '' ?>>25</option>
                <option value="50" <?= $proSeite == 50 ? 'selected' : '' ?>>50</option>
                <option value="100" <?= $proSeite == 100 ? 'selected' : '' ?>>100</option>
                <option value="alle" <?= $alleAufEinerSeite ? 'selected' : '' ?> title="Alle Treffer auf einer Seite – kann länger laden">alle</option>
            </select>
        </div>
    </div>


</div>

<!-- SHOP-LEGENDE -->
<div class="kanal-legende" id="kanal-legende-bar">
    <span class="kanal-legende-label">Shops:</span>
    <span id="kanal-legende-inhalt">
        <?php foreach ($alleShops as $i => $s): ?>
            <?php if ($i > 0): ?><span class="kanal-legende-sep">·</span><?php endif; ?>
            <span class="kc kc-s<?= $s['id'] ?>">S<?= $s['id'] ?></span> <span class="kanal-legende-text"><?= htmlspecialchars($s['name']) ?></span>
        <?php endforeach; ?>
        <span class="kanal-legende-note">(K1/K2 Kassen = immer alle Artikel, kein eigenes Flag)</span>
    </span>
    <button onclick="legendeToggle()" id="legende-toggle-btn"
        style="margin-left:auto;background:none;border:none;cursor:pointer;font-size:11px;color:var(--color-text-muted);padding:0 4px"
        title="Legende ein-/ausblenden">▲</button>
</div>
<script>
    (function() {
        var offen = localStorage.getItem('mealana_legende') !== 'zu';
        var inhalt = document.getElementById('kanal-legende-inhalt');
        var btn = document.getElementById('legende-toggle-btn');

        function anwenden() {
            inhalt.style.display = offen ? '' : 'none';
            btn.textContent = offen ? '▲' : '▼';
        }
        anwenden();
        window.legendeToggle = function() {
            offen = !offen;
            localStorage.setItem('mealana_legende', offen ? 'auf' : 'zu');
            anwenden();
        };
    })();
</script>


<script>
    const EXPANDED_KEY = 'mealana_expanded_artikel';

    function getExpanded() {
        try {
            return new Set(JSON.parse(localStorage.getItem(EXPANDED_KEY) || '[]').map(String));
        } catch (e) {
            return new Set();
        }
    }

    function saveExpanded(set) {
        localStorage.setItem(EXPANDED_KEY, JSON.stringify([...set]));
    }

    function toggleKinder(vaterId) {
        vaterId = String(vaterId);
        document.querySelectorAll('.kind-zeile-' + vaterId).forEach(r => r.classList.toggle('versteckt'));
        const p = document.getElementById('pfeil-' + vaterId);
        const istJetztOffen = p.textContent === '▶';
        p.textContent = istJetztOffen ? '▼' : '▶';

        const expanded = getExpanded();
        istJetztOffen ? expanded.add(vaterId) : expanded.delete(vaterId);
        saveExpanded(expanded);
    }

    function alleToggle() {
        const pfeile = document.querySelectorAll('[id^="pfeil-"]');
        const sindAlleZu = Array.from(pfeile).every(p => p.textContent === '▶');
        if (!sindAlleZu) {
            pfeile.forEach(p => {
                if (p.textContent === '▼') toggleKinder(p.id.replace('pfeil-', ''));
            });
        }
    }

    // Aufgeklappte Zeilen nach Seitenlade wiederherstellen
    (function() {
        const expanded = getExpanded();
        expanded.forEach(id => {
            const pfeil = document.getElementById('pfeil-' + id);
            if (pfeil && pfeil.textContent === '▶') toggleKinder(id);
        });
    })();



    // „Alle Treffer auswählen“ (über alle Seiten): IDs kommen vom Server (liste.php?…&nur_ids=1), null = nur angehakte
    let alleTrefferIds = null;
    const alleTrefferLink = document.getElementById('alle-treffer');
    const GESAMT_TREFFER = <?= (int)$gesamt ?>;
    const SEITEN_ANZAHL  = <?= (int)$seitenAnzahl ?>;

    function zaehlerAktualisieren() {
        var checkedSum = 0;
        document.querySelectorAll('.zeile-cb').forEach(cb => {
            if (cb.checked) checkedSum++;
        })
        document.getElementById('ausgewaehlt-count').innerText = alleTrefferIds ? alleTrefferIds.length + ' (alle Seiten)' : checkedSum;
        if (alleTrefferIds) {
            alleTrefferLink.style.display = '';
            alleTrefferLink.textContent = '× nur diese Seite';
        } else if (SEITEN_ANZAHL > 1 && document.getElementById('alle-auswaehlen').checked) {
            alleTrefferLink.style.display = '';
            alleTrefferLink.textContent = '→ alle ' + GESAMT_TREFFER.toLocaleString('de-AT') + ' Treffer auswählen (inkl. Varianten)';
        } else {
            alleTrefferLink.style.display = 'none';
        }
    }

    alleTrefferLink.addEventListener('click', function(e) {
        e.preventDefault();
        if (alleTrefferIds) { alleTrefferIds = null; zaehlerAktualisieren(); return; }
        const q = new URLSearchParams(window.location.search);
        q.delete('seite'); q.set('nur_ids', '1');
        alleTrefferLink.textContent = '… lädt';
        fetch('liste.php?' + q.toString())
            .then(r => r.json())
            .then(d => { alleTrefferIds = (d.ids || []).map(String); zaehlerAktualisieren(); })
            .catch(() => { alert('Treffer konnten nicht geladen werden'); zaehlerAktualisieren(); });
    });

    document.querySelectorAll('.zeile-cb').forEach(cb => {
        cb.addEventListener('change', function() {
            alleTrefferIds = null;   // einzelne Änderung → wieder nur die angehakten
            zaehlerAktualisieren();
        });
    });

    document.getElementById('alle-auswaehlen').addEventListener('change', function() {
        document.querySelectorAll('.zeile-cb').forEach(cb => cb.checked = this.checked);
        alleTrefferIds = null;
        zaehlerAktualisieren();
    });

    document.getElementById('massen-ausfuehren').addEventListener('click', function() {
        const ids = alleTrefferIds || [...document.querySelectorAll('.zeile-cb:checked')].map(cb => cb.value);
        const aktion = document.getElementById('massen-aktion').value;
        if (ids.length === 0) {
            alert('Bitte Artikel auswählen');
            return;
        }
        if (aktion === '') {
            alert('Bitte Aktion wählen');
            return;
        }
        // Sicherheitsfrage bei großen Mengen (vor allem „alle Treffer“ über alle Seiten) – ein Fehlklick trifft sonst tausende Artikel
        if (alleTrefferIds || ids.length > 100) {
            const aktText = document.getElementById('massen-aktion').selectedOptions[0].textContent.trim();
            if (!confirm('„' + aktText + '“ für ' + ids.length.toLocaleString('de-AT') + ' Artikel'
                    + (alleTrefferIds ? ' auf allen Seiten (inkl. Varianten)' : '') + ' ausführen?')) {
                return;
            }
        }

        if (aktion === 'kategorie_zuweisen') {
            bulkKatOeffnen(ids, 'zuweisen');
            return;
        }

        if (aktion === 'kategorie_entfernen') {
            bulkKatOeffnen(ids, 'entfernen');
            return;
        }

        if (aktion === 'kanal_zuweisen') {
            bulkKanalOeffnen(ids);
            return;
        }

        if (aktion === 'lagerplatz_zuweisen') {
            bulkLpOeffnen(ids);
            return;
        }

        if (aktion === 'merkmal_setzen') {
            merkmalMassenDialog(ids);   // js/merkmal_massen.js
            return;
        }

        if (aktion === 'mengen_aktion') {
            mengenAktionDialog(ids);   // js/mengen_aktionen.js
            return;
        }

        if (aktion === 'preise_aendern') {
            // eigene Seite im neuen Tab: Einstellungen → Vorschau alt/neu → Übernehmen (artikel/preise_massen.php)
            const f = document.createElement('form');
            f.method = 'post'; f.action = window.BASE_PATH + '/artikel/preise_massen.php'; f.target = '_blank';
            { const i = document.createElement('input'); i.type = 'hidden'; i.name = 'ids'; i.value = ids.join(','); f.appendChild(i); }   // ein Feld statt ids[] – sonst kappt max_input_vars bei „alle Treffer“
            document.body.appendChild(f); f.submit(); f.remove();
            return;
        }

        if (aktion === 'mietfach_export') {
            // eigene Seite im neuen Tab: Vorschau → Datei herunterladen (artikel/mietfach_export.php)
            const f = document.createElement('form');
            f.method = 'post'; f.action = window.BASE_PATH + '/artikel/mietfach_export.php'; f.target = '_blank';
            { const i = document.createElement('input'); i.type = 'hidden'; i.name = 'ids'; i.value = ids.join(','); f.appendChild(i); }   // ein Feld statt ids[] – sonst kappt max_input_vars bei „alle Treffer“
            document.body.appendChild(f); f.submit(); f.remove();
            return;
        }

        if (aktion === 'an_vater_haengen') {
            // eigene Seite im neuen Tab: Vorschau (Vater + Farbwert) → Anhängen (artikel/an_vater_haengen.php)
            const f = document.createElement('form');
            f.method = 'post'; f.action = window.BASE_PATH + '/artikel/an_vater_haengen.php'; f.target = '_blank';
            { const i = document.createElement('input'); i.type = 'hidden'; i.name = 'ids'; i.value = ids.join(','); f.appendChild(i); }   // ein Feld statt ids[] – sonst kappt max_input_vars bei „alle Treffer“
            document.body.appendChild(f); f.submit(); f.remove();
            return;
        }

        if (aktion === 'varianten_muster') {
            // eigene Seite im neuen Tab: Master wählen → Vorschau → Übernehmen (artikel/varianten_muster.php)
            const f = document.createElement('form');
            f.method = 'post'; f.action = window.BASE_PATH + '/artikel/varianten_muster.php'; f.target = '_blank';
            { const i = document.createElement('input'); i.type = 'hidden'; i.name = 'ids'; i.value = ids.join(','); f.appendChild(i); }   // ein Feld statt ids[] – sonst kappt max_input_vars bei „alle Treffer“
            document.body.appendChild(f); f.submit(); f.remove();
            return;
        }

        if (aktion === 'preisschilder' || aktion === 'kassenliste') {
            // Auswahlseite im neuen Tab (Preisschilder: Farben -> Garnqualität; Kassen-Liste: jede Variante einzeln)
            const f = document.createElement('form');
            f.method = 'post'; f.action = window.BASE_PATH + (aktion === 'kassenliste' ? '/schilder/kassenliste.php' : '/schilder/auswahl.php'); f.target = '_blank';
            { const i = document.createElement('input'); i.type = 'hidden'; i.name = 'ids'; i.value = ids.join(','); f.appendChild(i); }   // ein Feld statt ids[] – sonst kappt max_input_vars bei „alle Treffer“
            document.body.appendChild(f); f.submit(); f.remove();
            return;
        }

        if (aktion === 'eigentuemer') {
            eigentuemerDialog(ids);   // js/eigentuemer_massen.js
            return;
        }

        if (aktion === 'kuvert_etikett') {
            kuvertEtikettDialog(ids);   // js/kuvert_etikett.js -- PDF im neuen Tab, nichts wird geändert
            return;
        }

        fetch('massenupdate.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    ids: ids,
                    aktion: aktion
                })
            })
            .then(r => r.json())
            .then(data => {
                if (data.fehler) {
                    alert(data.fehler);
                    return;
                }
                location.reload();
            });

    });

    // === SPALTEN-PICKER ===
    (function() {
        const btn = document.getElementById('spalten-picker-btn');
        const panel = document.getElementById('spalten-panel');
        const defaultSpalten = <?= json_encode($defaultSpalten) ?>;
        const alleSpalten = <?= json_encode(array_keys($alleSpaltenDef)) ?>;

        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            panel.classList.toggle('offen');
        });

        document.addEventListener('click', function(e) {
            if (!panel.contains(e.target) && e.target !== btn) {
                panel.classList.remove('offen');
            }
        });

        function getSpalten() {
            return [...panel.querySelectorAll('.spalten-panel-zeile:not(.placeholder)')]
                .filter(z => z.querySelector('input[type=checkbox]').checked)
                .map(z => z.dataset.key);
        }

        function speichernUndLaden() {
            fetch('spalten_einstellung_speichern.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    spalten: getSpalten()
                })
            }).then(() => location.reload());
        }

        // Sortier-Buttons: nur DOM-Reihenfolge ändern, kein Reload
        panel.querySelectorAll('.spalten-sortierbtn').forEach(function(sortBtn) {
            sortBtn.addEventListener('click', function(e) {
                e.stopPropagation();
                const zeile = this.closest('.spalten-panel-zeile');
                if (this.dataset.dir === 'up') {
                    const prev = zeile.previousElementSibling;
                    if (prev && prev.classList.contains('spalten-panel-zeile')) {
                        panel.insertBefore(zeile, prev);
                    }
                } else {
                    const next = zeile.nextElementSibling;
                    if (next && next.classList.contains('spalten-panel-zeile')) {
                        panel.insertBefore(next, zeile);
                    }
                }
            });
        });

        // Zurück zum Standard: nur Checkboxen zurücksetzen, kein Reload
        document.getElementById('spalten-reset').addEventListener('click', function(e) {
            e.stopPropagation();
            alleSpalten.forEach(function(key) {
                const cb = document.getElementById('sp-' + key);
                if (cb && !cb.disabled) cb.checked = defaultSpalten.includes(key);
            });
        });

        // Anwenden: speichern + neu laden
        document.getElementById('spalten-anwenden').addEventListener('click', function(e) {
            e.stopPropagation();
            speichernUndLaden();
        });
    })();
</script>

<script src="<?= BASE_PATH ?>/js/kuvert_etikett.js"></script>
<script>window.EIGENTUEMER_PARTNER = <?= json_encode((new ArtikelEigentumService())->moeglichePartner(), JSON_UNESCAPED_UNICODE) ?>;</script>
<script>window.FIRMENNAME = <?= json_encode(Firma::name()) ?>;</script>
<script src="<?= BASE_PATH ?>/js/eigentuemer_massen.js"></script>
<script src="<?= BASE_PATH ?>/js/merkmal_massen.js"></script>
<script src="<?= BASE_PATH ?>/js/mengen_aktionen.js"></script>
<!-- Bulk-Kategorie Modal -->
<!-- Massenaktion: Lagerplatz zuweisen (Väter geben den Platz an alle Varianten weiter) -->
<div id="bulk-lp-backdrop" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:1500;align-items:center;justify-content:center">
    <div style="background:#fff;border-radius:8px;padding:20px;width:420px;box-shadow:0 8px 32px rgba(0,0,0,.2)">
        <div style="font-weight:700;font-size:14px;margin-bottom:4px;color:var(--color-nav)">Lagerplatz zuweisen</div>
        <div id="bulk-lp-info" style="font-size:12px;color:var(--color-text-muted);margin-bottom:12px"></div>
        <?php foreach (['stammplatz_id' => 'Stammplatz (Verkaufsfach)', 'nachfuellplatz_id' => 'Nachfüllplatz'] as $feld => $label): ?>
        <label class="form-label" style="display:block;margin-top:8px"><?= $label ?></label>
        <select id="bulk-lp-<?= $feld ?>" class="erp-select" style="width:100%">
            <option value="__">— nicht ändern —</option>
            <option value="">— entfernen —</option>
            <?php foreach ($lagerplatzOptionen as $lagerName => $plaetze): ?>
                <optgroup label="<?= htmlspecialchars($lagerName) ?>">
                <?php foreach ($plaetze as $lpOpt): ?>
                    <option value="<?= (int)$lpOpt['id'] ?>"><?= htmlspecialchars($lpOpt['bezeichnung']) ?></option>
                <?php endforeach; ?>
                </optgroup>
            <?php endforeach; ?>
        </select>
        <?php endforeach; ?>
        <div style="font-size:11px;color:var(--color-text-muted);margin-top:8px">Bei Vater-Artikeln gilt der Platz für alle Varianten.</div>
        <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:16px">
            <button onclick="document.getElementById('bulk-lp-backdrop').style.display='none'" class="btn btn-secondary btn-sm">Abbrechen</button>
            <button onclick="bulkLpSpeichern()" class="btn btn-primary btn-sm">Zuweisen</button>
        </div>
    </div>
</div>
<script>
    var _bulkLpIds = [];
    function bulkLpOeffnen(ids) {
        _bulkLpIds = ids;
        document.getElementById('bulk-lp-info').textContent = ids.length + ' Artikel ausgewählt';
        document.getElementById('bulk-lp-backdrop').style.display = 'flex';
    }
    function bulkLpSpeichern() {
        var daten = { ids: _bulkLpIds };
        ['stammplatz_id', 'nachfuellplatz_id'].forEach(function (f) {
            var v = document.getElementById('bulk-lp-' + f).value;
            if (v !== '__') daten[f] = v || null;
        });
        if (Object.keys(daten).length === 1) { alert('Bitte mindestens einen Platz wählen.'); return; }
        fetch('lagerplatz_speichern.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(daten) })
            .then(r => r.json()).then(function (d) {
                if (!d.erfolg) { alert((d.fehler || ['Fehler']).join(' ')); return; }
                location.reload();
            });
    }
</script>

<div id="bulk-kat-backdrop" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:1500;align-items:center;justify-content:center">
    <div style="background:#fff;border-radius:8px;padding:20px;width:420px;max-height:80vh;display:flex;flex-direction:column;box-shadow:0 4px 24px rgba(0,0,0,.2)">
        <div id="bulk-kat-titel" style="font-weight:700;font-size:14px;margin-bottom:4px;color:var(--color-nav)">Kategorie zuweisen</div>
        <div id="bulk-kat-info" style="font-size:12px;color:var(--color-text-muted);margin-bottom:12px"></div>
        <div id="bulk-kat-auswahl" style="font-size:12px;color:#1e40af;font-weight:600;min-height:18px;margin-bottom:8px"></div>
        <div style="border:1px solid #e2e8f0;border-radius:6px;overflow-y:auto;flex:1;padding:6px 0">
            <?php
            function renderKatModalKnoten(array $k, int $tiefe): void
            {
                $pad = 10 + $tiefe * 14;
                echo '<div style="padding:5px 8px 5px ' . $pad . 'px;cursor:pointer;border-radius:4px;margin:1px 4px"'
                    . ' class="bulk-kat-zeile" data-id="' . $k['id'] . '" data-name="' . htmlspecialchars($k['name'], ENT_QUOTES) . '"'
                    . ' onclick="bulkKatWaehlen(this)">'
                    . htmlspecialchars($k['name']) . '</div>';
                foreach ($k['kinder'] ?? [] as $kind) {
                    renderKatModalKnoten($kind, $tiefe + 1);
                }
            }
            foreach ($kategorienBaum as $wurzel) {
                renderKatModalKnoten($wurzel, 0);
            }
            ?>
        </div>
        <div style="display:flex;gap:8px;margin-top:14px;justify-content:flex-end">
            <button onclick="bulkKatSchliessen()" class="btn btn-secondary btn-sm">Abbrechen</button>
            <button id="bulk-kat-speichern" onclick="bulkKatSpeichern()" class="btn btn-primary btn-sm" disabled>Zuweisen</button>
        </div>
    </div>
</div>

<script>
    var _bulkKatSelectedId = null;
    var _bulkKatSelectedIds = [];
    var _bulkKatModus = 'zuweisen';

    function bulkKatOeffnen(ids, modus) {
        _bulkKatSelectedId = null;
        _bulkKatSelectedIds = ids;
        _bulkKatModus = modus || 'zuweisen';
        document.getElementById('bulk-kat-titel').textContent = _bulkKatModus === 'entfernen' ? 'Kategorie entfernen' : 'Kategorie zuweisen';
        document.getElementById('bulk-kat-info').textContent = ids.length + ' Artikel ausgewählt';
        document.getElementById('bulk-kat-auswahl').textContent = '';
        var speichernBtn = document.getElementById('bulk-kat-speichern');
        speichernBtn.disabled = true;
        speichernBtn.textContent = _bulkKatModus === 'entfernen' ? 'Entfernen' : 'Zuweisen';
        speichernBtn.className = _bulkKatModus === 'entfernen' ? 'btn btn-danger btn-sm' : 'btn btn-primary btn-sm';
        document.querySelectorAll('.bulk-kat-zeile').forEach(z => z.style.background = '');
        var bd = document.getElementById('bulk-kat-backdrop');
        bd.style.display = 'flex';
    }

    function bulkKatSchliessen() {
        document.getElementById('bulk-kat-backdrop').style.display = 'none';
    }

    function bulkKatWaehlen(el) {
        document.querySelectorAll('.bulk-kat-zeile').forEach(z => z.style.background = '');
        el.style.background = '#dbeafe';
        _bulkKatSelectedId = parseInt(el.dataset.id);
        document.getElementById('bulk-kat-auswahl').textContent = '▶ ' + el.dataset.name;
        document.getElementById('bulk-kat-speichern').disabled = false;
    }

    function bulkKatSpeichern() {
        if (!_bulkKatSelectedId) return;
        var btn = document.getElementById('bulk-kat-speichern');
        btn.disabled = true;
        btn.textContent = '...';
        fetch('bulk_kategorie_speichern.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    ids: _bulkKatSelectedIds,
                    kategorie_id: _bulkKatSelectedId,
                    modus: _bulkKatModus
                })
            })
            .then(r => r.json())
            .then(data => {
                bulkKatSchliessen();
                if (data.fehler) {
                    alert(data.fehler);
                    return;
                }
                location.reload();
            });
    }

    document.getElementById('bulk-kat-backdrop').addEventListener('click', function(e) {
        if (e.target === this) bulkKatSchliessen();
    });
</script>

<!-- Bulk-Kanal Modal -->
<div id="bulk-kanal-backdrop" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:1500;align-items:center;justify-content:center">
    <div style="background:#fff;border-radius:8px;padding:20px;width:380px;box-shadow:0 4px 24px rgba(0,0,0,.2)">
        <div style="font-weight:700;font-size:14px;margin-bottom:4px;color:var(--color-nav)">Kanal zuweisen</div>
        <div id="bulk-kanal-info" style="font-size:12px;color:var(--color-text-muted);margin-bottom:12px"></div>
        <div style="border:1px solid #e2e8f0;border-radius:6px;padding:6px 0;margin-bottom:12px">
            <?php foreach ($alleShops as $s): ?>
                <div style="padding:5px 10px;cursor:pointer;border-radius:4px;margin:1px 4px"
                    class="bulk-kanal-zeile" data-id="<?= $s['id'] ?>" data-name="<?= htmlspecialchars($s['name'], ENT_QUOTES) ?>"
                    onclick="bulkKanalWaehlen(this)">
                    <?= htmlspecialchars($s['name']) ?>
                </div>
            <?php endforeach; ?>
        </div>
        <div id="bulk-kanal-auswahl" style="font-size:12px;color:#1e40af;font-weight:600;min-height:18px;margin-bottom:8px"></div>
        <div style="display:flex;gap:14px;margin-bottom:14px">
            <label style="display:flex;align-items:center;gap:4px;cursor:pointer"><input type="radio" name="bulk-kanal-status" value="1" checked> Aktivieren</label>
            <label style="display:flex;align-items:center;gap:4px;cursor:pointer"><input type="radio" name="bulk-kanal-status" value="0"> Deaktivieren</label>
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end">
            <button onclick="bulkKanalSchliessen()" class="btn btn-secondary btn-sm">Abbrechen</button>
            <button id="bulk-kanal-speichern" onclick="bulkKanalSpeichern()" class="btn btn-primary btn-sm" disabled>Zuweisen</button>
        </div>
    </div>
</div>

<script>
    var _bulkKanalSelectedId = null;
    var _bulkKanalSelectedIds = [];

    function bulkKanalOeffnen(ids) {
        _bulkKanalSelectedId = null;
        _bulkKanalSelectedIds = ids;
        document.getElementById('bulk-kanal-info').textContent = ids.length + ' Artikel ausgewählt';
        document.getElementById('bulk-kanal-auswahl').textContent = '';
        document.getElementById('bulk-kanal-speichern').disabled = true;
        document.querySelectorAll('.bulk-kanal-zeile').forEach(z => z.style.background = '');
        document.getElementById('bulk-kanal-backdrop').style.display = 'flex';
    }

    function bulkKanalSchliessen() {
        document.getElementById('bulk-kanal-backdrop').style.display = 'none';
    }

    function bulkKanalWaehlen(el) {
        document.querySelectorAll('.bulk-kanal-zeile').forEach(z => z.style.background = '');
        el.style.background = '#dbeafe';
        _bulkKanalSelectedId = parseInt(el.dataset.id);
        document.getElementById('bulk-kanal-auswahl').textContent = '▶ ' + el.dataset.name;
        document.getElementById('bulk-kanal-speichern').disabled = false;
    }

    function bulkKanalSpeichern() {
        if (!_bulkKanalSelectedId) return;
        var aktiv = document.querySelector('input[name="bulk-kanal-status"]:checked').value;
        var btn = document.getElementById('bulk-kanal-speichern');
        btn.disabled = true;
        btn.textContent = '...';
        fetch('bulk_shop_speichern.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    ids: _bulkKanalSelectedIds,
                    shop_id: _bulkKanalSelectedId,
                    aktiv: aktiv === '1'
                })
            })
            .then(r => r.json())
            .then(data => {
                bulkKanalSchliessen();
                if (data.fehler) {
                    alert(data.fehler);
                    return;
                }
                location.reload();
            });
    }

    document.getElementById('bulk-kanal-backdrop').addEventListener('click', function(e) {
        if (e.target === this) bulkKanalSchliessen();
    });
</script>

<?php require_once __DIR__ . '/../includes/shell_bottom.php'; ?>