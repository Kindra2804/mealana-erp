<?php
$moduleLabel = match ($activeModule ?? '') {
    'artikel'     => 'Artikel',
    'lager'       => 'Lager',
    'kunden'      => 'Kunden',
    'verkauf'     => 'Verkauf',
    'versand'     => 'Versand',
    'retouren'    => 'Retouren',
    'einkauf'     => 'Einkauf',
    'buchhaltung'   => 'Buchhaltung',
    'lieferanten' => 'Lieferanten',
    'hersteller'  => 'Hersteller',
    'partner'      => 'Partner',
    'gutscheine'   => 'Gutscheine',
    'benutzer'     => 'Benutzer',
    'rollen'       => 'Rollen & Rechte',
    'einstellungen' => 'Einstellungen',
    default       => '',
};

$sidebarItems = match ($activeModule ?? '') {
    'artikel' => [
        ['icon' => '📋', 'label' => 'Liste',            'href' => BASE_PATH . '/artikel/liste.php'],
        ['icon' => '➕', 'label' => 'Neu erstellen',     'href' => BASE_PATH . '/artikel/neu.php'],
        // Gruppen klappen auf/zu (Entwurf docs/design/artikel_sidebar_gruppen_mockup.svg), damit der
        // Kategoriebaum darunter Platz hat. Die Gruppe mit der aktuellen Seite ist immer offen.
        ['type' => 'gruppe', 'label' => 'Stammdaten', 'items' => [
            ['icon' => '🗂', 'label' => 'Kategorien',   'href' => BASE_PATH . '/artikel/kategorien_verwalten.php'],
            ['icon' => '🏷', 'label' => 'Merkmale',     'href' => BASE_PATH . '/artikel/merkmale_verwalten.php'],
            ['icon' => '🏭', 'label' => 'Hersteller',   'href' => BASE_PATH . '/hersteller/liste.php'],
            ['icon' => '⚖️', 'label' => 'Grundpreise',  'href' => BASE_PATH . '/artikel/grundpreise.php', 'recht' => 'artikel.bearbeiten'],
            ['icon' => '🧹', 'label' => 'GPSR-Texte',   'href' => BASE_PATH . '/artikel/gpsr_texte.php', 'recht' => 'artikel.bearbeiten'],
        ]],
        ['type' => 'gruppe', 'label' => 'Preise', 'items' => [
            ['icon' => '💲', 'label' => 'Preise / Aktionen', 'href' => BASE_PATH . '/aktionen/liste.php'],
        ]],
        ['type' => 'gruppe', 'label' => 'Preisschilder', 'items' => [
            ['icon' => '🖨', 'label' => 'Schilder drucken',    'href' => BASE_PATH . '/schilder/auswahl.php'],
            ['icon' => '🧾', 'label' => 'Kassen-Liste',        'href' => BASE_PATH . '/schilder/kassenliste.php'],
            ['icon' => '🔁', 'label' => 'Veraltete Schilder',  'href' => BASE_PATH . '/schilder/veraltet.php'],
            ['icon' => '🧩', 'label' => 'Schild-Bausteine',    'href' => BASE_PATH . '/konfigurator/bausteine.php'],
        ]],
        ['type' => 'gruppe', 'label' => 'Shop', 'items' => [
            ['icon' => '🖼', 'label' => 'Shop-Slider', 'href' => BASE_PATH . '/slider/liste.php', 'recht' => 'slider.verwalten'],
            ['icon' => '🧭', 'label' => 'Shop-Menü',   'href' => BASE_PATH . '/slider/menue.php', 'recht' => 'slider.verwalten'],
        ]],
    ],
    'lager' => [
        ['icon' => '📦', 'label' => 'Übersicht',          'href' => BASE_PATH . '/lager/uebersicht.php'],
        ['icon' => '📥', 'label' => 'Wareneingang ohne Bestellung','href' => BASE_PATH . '/lager/wareneingang.php'],
        ['icon' => '🔖', 'label' => 'Chargen-Nachtrag',  'href' => BASE_PATH . '/lager/nachtrag_liste.php'],
        ['icon' => '🔍', 'label' => 'Chargen-Suche',      'href' => BASE_PATH . '/lager/chargen_nachverfolgung.php'],
        ['icon' => '📋', 'label' => 'Picklisten',         'href' => BASE_PATH . '/lager/picklisten.php'],
        ['icon' => '📦', 'label' => 'Verpackungen',        'href' => BASE_PATH . '/lager/verpackungen.php', 'nur_verpackung' => true],
        ['icon' => '🗄️', 'label' => 'Lagerverwaltung',    'href' => BASE_PATH . '/lager/verwaltung.php'],
        ['icon' => '📍', 'label' => 'Lagerplätze',         'href' => BASE_PATH . '/lager/lagerplaetze.php'],
        ['icon' => '🔢', 'label' => 'Inventur',            'href' => BASE_PATH . '/inventur/liste.php'],
        ['icon' => '🔁', 'label' => 'JTL-Abgleich',        'href' => BASE_PATH . '/lager/jtl_abgleich.php', 'nur_jtl' => true],
        ['icon' => '💶', 'label' => 'Lagerwert',           'href' => BASE_PATH . '/lager/lagerwert.php', 'recht' => 'buchhaltung.anzeigen'],
    ],
    'verkauf' => [
        ['icon' => '📋', 'label' => 'Aufträge',           'href' => BASE_PATH . '/auftraege/liste.php'],
        ['icon' => '➕', 'label' => 'Neuer Auftrag',      'href' => BASE_PATH . '/auftraege/neu.php'],
        ['icon' => '📁', 'label' => 'Dokumentenarchiv',   'href' => BASE_PATH . '/dokumente/index.php'],
        ['icon' => '📊', 'label' => 'Statistik',          'href' => BASE_PATH . '/auftraege/statistik.php'],
        // Badge = Aufträge mit offenem Zahlungseingang (Bedingung wie AuftragRepository::findOffeneZahlungseingaenge)
        ['icon' => '💶', 'label' => 'Zahlungseingänge',   'href' => BASE_PATH . '/auftraege/zahlungseingaenge.php', 'recht' => 'auftraege.bearbeiten',
         'badge' => ($activeModule ?? '') === 'verkauf'
             ? (int)Database::getInstance()->query("SELECT COUNT(*) FROM auftraege
                    WHERE zahlungsstatus IN ('ausstehend','teilbezahlt') AND lieferstatus <> 'storniert'
                      AND kanal NOT IN ('kasse','jtl_archiv') AND zahlungsart IN ('vorkasse','rechnung','paypal','nachnahme','gemischt')")->fetchColumn()
             : 0],
        // Badge = Mahnungen zur Freigabe (Abfrage nur, wenn das Verkauf-Menü sichtbar ist)
        ['icon' => '📨', 'label' => 'Mahnwesen',          'href' => BASE_PATH . '/auftraege/mahnwesen.php',
         'badge' => ($activeModule ?? '') === 'verkauf'
             ? (int)Database::getInstance()->query("SELECT COUNT(*) FROM mahnungen WHERE status = 'vorgeschlagen'")->fetchColumn()
             : 0],
        // Badge = Widerrufe aus den Shops: ungeklärt (Cron-Zähler je Shop) + Entscheidung offen
        ['icon' => '↩', 'label' => 'Widerrufe',           'href' => BASE_PATH . '/auftraege/widerrufe.php',
         'badge' => ($activeModule ?? '') === 'verkauf'
             ? (int)Database::getInstance()->query("SELECT (SELECT COALESCE(SUM(widerrufe_ungeklaert), 0) FROM shops WHERE ist_aktiv = 1)
                                                         + (SELECT COUNT(*) FROM auftraege WHERE widerruf_status = 'beantragt')")->fetchColumn()
             : 0],
        // Badge = Artikel mit offenen „Benachrichtigen, wenn wieder verfügbar“-Wünschen (Migration 267)
        ['icon' => '🔔', 'label' => 'Wartelisten',         'href' => BASE_PATH . '/auftraege/wartelisten.php',
         'badge' => ($activeModule ?? '') === 'verkauf'
             ? (int)Database::getInstance()->query("SELECT COUNT(DISTINCT artikel_id) FROM verfuegbar_wuensche WHERE status = 'offen'")->fetchColumn()
             : 0],
        ['icon' => '🎓', 'label' => 'Workshops',          'href' => BASE_PATH . '/workshops/planung.php', 'recht' => 'workshops.verwalten'],
        ['icon' => '🎁', 'label' => 'Gutscheine',         'href' => BASE_PATH . '/gutscheine/liste.php'],
        ['icon' => '🏬', 'label' => 'Händler',            'href' => BASE_PATH . '/haendler/liste.php'],
    ],
    'gutscheine' => [
        ['icon' => '📋', 'label' => 'Liste',              'href' => BASE_PATH . '/gutscheine/liste.php'],
        ['icon' => '➕', 'label' => 'Neuer Gutschein',    'href' => BASE_PATH . '/gutscheine/neu.php'],
        ['icon' => '◀',  'label' => 'Zurück: Verkauf',    'href' => BASE_PATH . '/auftraege/liste.php', 'type' => 'back'],
    ],
    'einkauf' => [
        ['icon' => '📋', 'label' => 'Bestellungen',    'href' => BASE_PATH . '/bestellungen/liste.php'],
        ['icon' => '➕', 'label' => 'Neue Bestellung', 'href' => BASE_PATH . '/bestellungen/neu.php'],
        ['icon' => '📥', 'label' => 'Wareneingang zur Bestellung','href' => BASE_PATH . '/wareneingang/index.php'],
        ['icon' => '🏢', 'label' => 'Lieferanten',     'href' => BASE_PATH . '/lieferanten/liste.php'],
    ],
    'lieferanten' => [
        ['icon' => '📋', 'label' => 'Liste',        'href' => BASE_PATH . '/lieferanten/liste.php'],
        ['icon' => '➕', 'label' => 'Neu',          'href' => BASE_PATH . '/lieferanten/neu.php'],
        ['icon' => '◀',  'label' => 'Zurück: Einkauf', 'href' => BASE_PATH . '/bestellungen/liste.php', 'type' => 'back'],
    ],
    'kunden' => [
        ['icon' => '📋', 'label' => 'Liste',        'href' => BASE_PATH . '/kunden/liste.php'],
        ['icon' => '➕', 'label' => 'Neuer Kunde',  'href' => BASE_PATH . '/kunden/neu.php'],
        ['icon' => '⬇', 'label' => 'JTL-Import',   'href' => BASE_PATH . '/kunden/jtl_import.php', 'recht' => 'kunden.anlegen', 'nur_jtl' => true],
        ['icon' => '📧', 'label' => 'Newsletter-Empfänger', 'href' => BASE_PATH . '/newsletter/empfaenger.php'],
        ['icon' => '✉️', 'label' => 'Newsletter verfassen', 'href' => BASE_PATH . '/newsletter/liste.php'],
    ],
    'hersteller' => [
        ['icon' => '📋', 'label' => 'Liste',            'href' => BASE_PATH . '/hersteller/liste.php'],
        ['icon' => '◀',  'label' => 'Zurück: Artikel',  'href' => BASE_PATH . '/artikel/liste.php', 'type' => 'back'],
    ],
    'versand' => [
        ['icon' => '⚙️', 'label' => 'PLC-Einstellungen', 'href' => BASE_PATH . '/versand/index.php'],
        ['icon' => '📦', 'label' => 'Packplatz',          'href' => BASE_PATH . '/packplatz/warenausgang/index.php', 'neuer_tab' => true],
        ['icon' => '↩️', 'label' => 'Retouren',           'href' => BASE_PATH . '/packplatz/retoure/index.php', 'neuer_tab' => true],
    ],
    'partner' => [
        ['icon' => '👥', 'label' => 'Partner',           'href' => BASE_PATH . '/partner/liste.php'],
        ['icon' => '🗄',  'label' => 'Mietfächer',       'href' => BASE_PATH . '/partner/mietfaecher.php'],
    ],
    'buchhaltung' => [
        ['icon' => '🏷', 'label' => 'Artikelgruppen',   'href' => BASE_PATH . '/buchhaltung/artikel_gruppen.php'],
        ['icon' => '📇', 'label' => 'Kreditoren',       'href' => BASE_PATH . '/buchhaltung/kreditoren.php'],
        ['icon' => '🧮', 'label' => 'Lieferantenrechnungen', 'href' => BASE_PATH . '/buchhaltung/lieferantenrechnungen.php'],
        ['icon' => '📒', 'label' => 'Kontenplan',       'href' => BASE_PATH . '/buchhaltung/kontenplan.php'],
        ['icon' => '💳', 'label' => 'Zahlungsart-Konten', 'href' => BASE_PATH . '/buchhaltung/zahlungsart_konten.php'],
        ['icon' => '🧾', 'label' => 'Steuer-Konten',    'href' => BASE_PATH . '/buchhaltung/steuerklassen_konten.php'],
        ['icon' => '📤', 'label' => 'DATEV/CSV-Export', 'href' => BASE_PATH . '/buchhaltung/export.php'],
        ['icon' => '🔍', 'label' => 'Zahlungs-Kontrolle', 'href' => BASE_PATH . '/buchhaltung/zahlungskontrolle.php'],
    ],
    'einstellungen' => [
        // gleiche Reihenfolge wie die Reiter oben in einstellungen/index.php
        ['icon' => '🏢', 'label' => 'Firma',                 'href' => BASE_PATH . '/einstellungen/index.php?tab=firma'],
        ['icon' => '📍', 'label' => 'Abholorte',             'href' => BASE_PATH . '/einstellungen/index.php?tab=abholorte'],
        ['icon' => '🛍', 'label' => 'Kanäle',                'href' => BASE_PATH . '/einstellungen/index.php?tab=kanaele'],
        ['icon' => '🔄', 'label' => 'Shop-Synchronisierung', 'href' => BASE_PATH . '/einstellungen/index.php?tab=shopsync'],
        ['icon' => '✉️', 'label' => 'Mail / SMTP',           'href' => BASE_PATH . '/einstellungen/index.php?tab=mail'],
        ['icon' => '⚙️', 'label' => 'System',                'href' => BASE_PATH . '/einstellungen/index.php?tab=system'],
        ['icon' => '🖨️', 'label' => 'Kassen',                'href' => BASE_PATH . '/einstellungen/index.php?tab=kassen'],
        ['icon' => '🔢', 'label' => 'Nummernkreise',         'href' => BASE_PATH . '/einstellungen/index.php?tab=nummernkreise'],
        ['icon' => '📏', 'label' => 'Einheiten',             'href' => BASE_PATH . '/einstellungen/index.php?tab=einheiten'],
        ['icon' => '✂️', 'label' => 'Mindestabnahme',        'href' => BASE_PATH . '/einstellungen/index.php?tab=mindestabnahme'],
    ],
    default => [],
};

// $currentPath = $_SERVER['PHP_SELF'] ?? '';
$currentPath = strtok($_SERVER['REQUEST_URI'] ?? '', '?');

// Lizenz: Menüpunkt eines nicht gekauften Moduls ausgegraut mit Schloss (bleibt klickbar → Lese-Seite oder Hinweis)
require_once __DIR__ . '/../../src/core/Lizenz.php';
// Einrichtungs-Assistent: Superadmin sieht, wie viele Schritte (je Lizenz) noch offen sind
require_once __DIR__ . '/../../src/modules/einrichtung/OnboardingService.php';
require_once __DIR__ . '/../../src/modules/verpackung/VerpackungService.php';   // Menüpunkt Lager → Verpackungen
$einrichtungOffen = Auth::kann('lizenz.verwalten') ? OnboardingService::anzahlOffen() : 0;
$lzSperre = fn(string $href): string => Lizenz::linkGesperrt($href)
    ? ' style="opacity:.45" title="Modul nicht lizenziert"'
    : '';
$lzSchloss = fn(string $href): string => Lizenz::linkGesperrt($href) ? ' <span style="filter:grayscale(1);font-size:.85em">🔒</span>' : '';

?>


<!DOCTYPE html>
<html lang="de">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script>window.BASE_PATH = <?= json_encode(BASE_PATH) ?>;</script>
    <link rel="stylesheet" href="<?= BASE_PATH ?>/css/variables.css">
    <link rel="stylesheet" href="<?= BASE_PATH ?>/css/layout.css">
    <link rel="stylesheet" href="<?= BASE_PATH ?>/css/components.css">
    <title><?= htmlspecialchars($pageTitle ?? 'NAHTLOS') ?></title>
</head>

<body>
    <div class="erp-shell<?= (empty($sidebarItems) && empty($kategorienBaum)) ? ' no-sidebar' : '' ?>">
        <nav class="erp-topnav">
            <a href="#" class="erp-nav-logo">
                <img src="<?= BASE_PATH ?>/img/nahtlos_icon.png" alt="NahtlOS">
            </a>
            <div class="erp-nav-links">
                <a href="<?= BASE_PATH ?>/dashboard.php" class="erp-nav-link <?= ($activeModule ?? '') === 'dashboard' ? 'active' : '' ?>">🏠</a>
                <div class="erp-nav-divider"></div>
                <a href="<?= BASE_PATH ?>/artikel/liste.php" class="erp-nav-link <?= in_array($activeModule ?? '', ['artikel', 'hersteller']) ? 'active' : '' ?>">Artikel</a>
                <a href="<?= BASE_PATH ?>/kunden/liste.php" class="erp-nav-link <?= ($activeModule ?? '') === 'kunden'      ? 'active' : '' ?>">Kunden</a>
                <a href="<?= BASE_PATH ?>/auftraege/liste.php" class="erp-nav-link <?= in_array($activeModule ?? '', ['verkauf', 'gutscheine']) ? 'active' : '' ?>">Verkauf</a>
                <a href="<?= BASE_PATH ?>/lager/picklisten.php" class="erp-nav-link <?= ($activeModule ?? '') === 'lager'       ? 'active' : '' ?>">Lager</a>
                <a href="<?= BASE_PATH ?>/versand/index.php" class="erp-nav-link <?= ($activeModule ?? '') === 'versand'     ? 'active' : '' ?>">Versand</a>
                <div class="erp-nav-divider"></div>
                <a href="<?= BASE_PATH ?>/bestellungen/liste.php" class="erp-nav-link <?= in_array($activeModule ?? '', ['einkauf', 'lieferanten']) ? 'active' : '' ?>">Einkauf</a>
                <a href="<?= BASE_PATH ?>/partner/liste.php" class="erp-nav-link <?= ($activeModule ?? '') === 'partner'     ? 'active' : '' ?>"<?= $lzSperre(BASE_PATH . '/partner/liste.php') ?>>Partner<?= $lzSchloss(BASE_PATH . '/partner/liste.php') ?></a>
                <a href="<?= BASE_PATH ?>/buchhaltung/artikel_gruppen.php" class="erp-nav-link <?= ($activeModule ?? '') === 'buchhaltung' ? 'active' : '' ?>">Buchhaltung</a>
            </div>
            <div class="erp-nav-icons">
                <a href="<?= htmlspecialchars(HANDBUCH_URL) ?>" target="_blank" rel="noopener" title="Handbuch (öffnet in neuem Tab)" class="erp-nav-icon">📖</a>
                <a href="<?= BASE_PATH ?>/einstellungen/index.php" title="Einstellungen" class="erp-nav-icon <?= ($activeModule ?? '') === 'einstellungen' ? 'active' : '' ?>">⚙️</a>
                <div class="erp-nav-more" id="erp-nav-more-wrap">
                    <button class="erp-nav-icon erp-nav-more-btn" onclick="erpNavMoreToggle()" title="Weitere Bereiche">···</button>
                    <div class="erp-nav-more-menu" id="erp-nav-more-menu">
                        <a href="<?= BASE_PATH ?>/kasse/bon.php" target="_blank" rel="noopener" class="erp-nav-more-item"<?= $lzSperre(BASE_PATH . '/kasse/bon.php') ?>>🛒 Kasse<?= $lzSchloss(BASE_PATH . '/kasse/bon.php') ?></a>
                        <a href="<?= BASE_PATH ?>/packplatz/index.php" target="_blank" rel="noopener" class="erp-nav-more-item">📦 Packplatz</a>
                        <div class="erp-nav-more-sep"></div>
                        <a href="<?= BASE_PATH ?>/benutzer/liste.php" class="erp-nav-more-item">👤 Benutzerverwaltung</a>
                        <a href="<?= BASE_PATH ?>/rollen/matrix.php" class="erp-nav-more-item">🔐 Rollen & Rechte</a>
                        <?php if (Auth::kann('system.log')): ?>
                            <a href="<?= BASE_PATH ?>/admin/aktivitaeten.php" class="erp-nav-more-item">📜 Aktivitäten-Log</a>
                        <?php endif; ?>
                        <?php if (Auth::kann('lizenz.verwalten')): ?>
                            <a href="<?= BASE_PATH ?>/lizenz/index.php" class="erp-nav-more-item">🔑 Lizenzverwaltung</a>
                            <a href="<?= BASE_PATH ?>/update/index.php" class="erp-nav-more-item">🔄 Updates</a>
                            <?php if ($einrichtungOffen): ?>
                                <a href="<?= BASE_PATH ?>/einrichtung/index.php" class="erp-nav-more-item">🛠 Einrichtung (<?= $einrichtungOffen ?> offen)</a>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="erp-nav-user">
                <a href="<?= BASE_PATH ?>/benutzer/profil.php" style="color:white;text-decoration:none">👤 <?= htmlspecialchars(Auth::benutzer()['formularname']) ?></a>
                <a class="btn" href="<?= BASE_PATH ?>/logout.php" style="color:white;font-size:11px;margin-left:6px">Abmelden</a>
            </div>
        </nav>
        <div class="erp-actionbar"><?= $actionBarContent ?? '' ?></div>
        <aside class="erp-sidebar">
            <?php if ($moduleLabel): ?>
                <div class="sidebar-module-header"><?= htmlspecialchars($moduleLabel) ?></div>
            <?php endif; ?>
            <nav class="erp-sidebar-nav">
                <?php
                // Ein normaler Menüpunkt (auch innerhalb einer Gruppe)
                $sbNavLink = function (array $item, string $extraKlasse = '') use ($currentPath, $lzSperre, $lzSchloss): void {
                    $isActive = !empty($item['active'])
                        || ($item['href'] !== '#' && $currentPath === $item['href']);
                    ?>
                    <a href="<?= $item['href'] ?>"<?= !empty($item['neuer_tab']) ? ' target="_blank" rel="noopener"' : '' ?> class="erp-sidebar-item <?= $extraKlasse ?> <?= $isActive ? 'active' : '' ?>"<?= $lzSperre($item['href']) ?>>
                        <?= $item['icon'] ?> <?= htmlspecialchars($item['label']) ?><?= $lzSchloss($item['href']) ?>
                        <?php if (!empty($item['badge'])): ?>
                            <span class="badge" style="margin-left:auto"><?= (int)$item['badge'] ?></span>
                        <?php endif; ?>
                    </a>
                    <?php
                };
                ?>
                <?php foreach ($sidebarItems as $item): ?>
                    <?php if (!empty($item['recht']) && !Auth::kann($item['recht'])) continue; ?>
                    <?php if (!empty($item['nur_jtl']) && !Firma::jtlUebernahme()) continue; ?>
                    <?php if (!empty($item['nur_verpackung']) && !VerpackungService::aktiv()) continue; ?>
                    <?php $typ = $item['type'] ?? 'nav'; ?>
                    <?php if ($typ === 'gruppe'): ?>
                        <?php
                        $sbGruppePunkte = array_values(array_filter($item['items'], fn($k) => (empty($k['recht']) || Auth::kann($k['recht'])) && (empty($k['nur_jtl']) || Firma::jtlUebernahme())));
                        if (!$sbGruppePunkte) continue;
                        $sbGruppeAktiv = (bool)array_filter($sbGruppePunkte, fn($k) => $currentPath === $k['href']);
                        ?>
                        <details class="sidebar-gruppe" data-gruppe="<?= htmlspecialchars(($activeModule ?? '') . ':' . $item['label']) ?>"
                                 <?= $sbGruppeAktiv ? 'open data-aktiv="1"' : '' ?>>
                            <summary class="erp-sidebar-item sidebar-gruppe-kopf"><?= htmlspecialchars($item['label']) ?></summary>
                            <?php foreach ($sbGruppePunkte as $sbPunkt) $sbNavLink($sbPunkt, 'sidebar-gruppe-punkt'); ?>
                        </details>
                    <?php elseif ($typ === 'separator'): ?>
                        <div class="sidebar-sep"></div>
                    <?php elseif ($typ === 'back'): ?>
                        <a href="<?= $item['href'] ?>" class="erp-sidebar-item" style="font-size:13px; color:var(--color-text-muted)">
                            ← <?= htmlspecialchars($item['label']) ?>
                        </a>
                    <?php elseif ($typ === 'context'): ?>
                        <div class="sidebar-context-box">
                            <div class="artnr"><?= htmlspecialchars($item['artNr']) ?></div>
                            <div class="name"><?= htmlspecialchars($item['name']) ?></div>
                        </div>
                    <?php elseif ($typ === 'grayed'): ?>
                        <a href="#" class="erp-sidebar-item sidebar-grayed">
                            <?= $item['icon'] ?> <?= htmlspecialchars($item['label']) ?>
                        </a>
                    <?php else: ?>
                        <?php $sbNavLink($item); ?>
                    <?php endif; ?>
                <?php endforeach; ?>

            </nav>

            <?php if (!empty($kategorienBaum)): ?>
                <?php
                require_once __DIR__ . '/../../src/core/Database.php';
                $alleShopsFuerLegende = Database::getInstance()->query("SELECT id, name FROM shops WHERE ist_aktiv = 1 ORDER BY id")->fetchAll();
                // Für den Tooltip der Kanal-Chips im Baum (voller Shop-Name statt nur "S1") --
                // Legende selbst bleibt unverändert bei "S1"/"S2"/"S3".
                $shopNameByCode = [];
                foreach ($alleShopsFuerLegende as $s) {
                    $shopNameByCode['S' . $s['id']] = $s['name'];
                }
                ?>
                <div class="sidebar-kat-wrapper">
                    <div class="sidebar-kat-header">
                        <span>Kategorien</span>
                        <a href="<?= BASE_PATH ?>/artikel/kategorien_verwalten.php"
                            style="background:none;border:none;cursor:pointer;font-size:14px;color:var(--color-nav);padding:0 2px;line-height:1"
                            title="Kategorieverwaltung">🗂</a>
                    </div>
                    <nav class="sidebar-kat-tree" id="kat-tree">
                        <?php
                        $aktivKatId = $aktivKategorieId ?? null;

                        function renderKatKnoten(array $knoten, int $tiefe, ?int $aktivKatId, array $shopNameByCode): void
                        {
                            $hatKinder    = !empty($knoten['kinder']);
                            $istAktiv     = ($aktivKatId !== null && $knoten['id'] === $aktivKatId);
                            $einzug       = 12 + $tiefe * 14;
                            $nodeId       = 'kat-' . $knoten['id'];
                            $toggleId     = 'kattog-' . $knoten['id'];
                            $anzahl       = (int)($knoten['artikel_anzahl'] ?? 0);
                            $istAktionKat  = (int)($knoten['ist_aktions_kategorie'] ?? 0);
                            $aktionAktiv   = (int)($knoten['aktion_aktiv']   ?? 0);
                            $aktionZukunft = (int)($knoten['aktion_zukunft'] ?? 0);
                            $aktionInfo    = $knoten['aktion_info'] ?? '';
                            $aktionSymbol  = '';
                            $katOpacity    = '';
                            if ($istAktionKat) {
                                if ($aktionAktiv) {
                                    $titel = 'Aktions-Kategorie (aktiv)' . ($aktionInfo ? "\n" . $aktionInfo : '');
                                    $aktionSymbol = '<span title="' . htmlspecialchars($titel) . '" style="color:#e67e22;margin-right:2px;font-size:11px">⏰</span>';
                                } elseif ($aktionZukunft) {
                                    $titel = 'Aktions-Kategorie (geplant)' . ($aktionInfo ? "\n" . $aktionInfo : '');
                                    $aktionSymbol = '<span title="' . htmlspecialchars($titel) . '" style="color:#e67e22;margin-right:2px;font-size:11px">⏰</span>';
                                    $katOpacity   = 'opacity:.45;';
                                } else {
                                    $titel = 'Aktions-Kategorie (abgelaufen)' . ($aktionInfo ? "\n" . $aktionInfo : '');
                                    $aktionSymbol = '<span title="' . htmlspecialchars($titel) . '" style="filter:grayscale(1);opacity:.5;margin-right:2px;font-size:11px">⏰</span>';
                                    $katOpacity   = 'opacity:.45;';
                                }
                            }
                        ?>
                            <div class="kat-knoten" data-shops="<?= htmlspecialchars(implode(',', $knoten['shop_codes'] ?? [])) ?>">
                                <a href="liste.php?kategorie_id=<?= $knoten['id'] ?>"
                                    class="kat-zeile <?= $istAktiv ? 'aktiv' : '' ?>"
                                    title="<?= htmlspecialchars($knoten['name']) ?>"
                                    style="padding-left:<?= $einzug ?>px;<?= $katOpacity ?>">
                                    <?php if ($hatKinder): ?>
                                        <span class="kat-toggle" id="<?= $toggleId ?>"
                                            onclick="event.preventDefault();katToggle('<?= $nodeId ?>','<?= $toggleId ?>')">▶</span>
                                    <?php else: ?>
                                        <span class="kat-toggle-leer"></span>
                                    <?php endif; ?>
                                    <?php if (!empty($knoten['shop_codes'])): ?>
                                        <span class="kat-chips-inline">
                                            <?php foreach ($knoten['shop_codes'] as $code): ?>
                                                <span class="kc kc-inline kc-<?= strtolower($code) ?>"
                                                    title="<?= htmlspecialchars($shopNameByCode[$code] ?? $code) ?>"><?= (int) substr($code, 1) ?></span>
                                            <?php endforeach; ?>
                                        </span>
                                    <?php endif; ?>
                                    <span class="kat-zeile-name"><?= $aktionSymbol ?><?= htmlspecialchars($knoten['name']) ?></span>
                                    <?php if ($anzahl > 0): ?>
                                        <span class="kat-anzahl"><?= $anzahl ?></span>
                                    <?php endif; ?>
                                </a>
                                <?php if ($hatKinder): ?>
                                    <div id="<?= $nodeId ?>" class="kat-kinder versteckt">
                                        <?php foreach ($knoten['kinder'] as $kind): ?>
                                            <?php renderKatKnoten($kind, $tiefe + 1, $aktivKatId, $shopNameByCode); ?>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php
                        }

                        foreach ($kategorienBaum as $wurzel) {
                            renderKatKnoten($wurzel, 0, $aktivKatId, $shopNameByCode);
                        }
                        ?>
                        <?php if ($aktivKatId): ?>
                            <a href="liste.php" class="kat-filter-aufheben">✕ Filter aufheben</a>
                        <?php endif; ?>
                    </nav>
                    <?php if (!empty($alleShopsFuerLegende)): ?>
                        <div class="sidebar-kanal-legende">
                            <div class="sidebar-kanal-legende-titel">
                                <span>Kanal-Legende</span>
                                <a href="#" id="kat-shopfilter-aufheben" class="kat-shopfilter-aufheben" style="display:none" onclick="event.preventDefault();katShopFilterReset()">✕ Vorschau beenden</a>
                            </div>
                            <?php foreach ($alleShopsFuerLegende as $s): ?>
                                <div class="sidebar-kanal-legende-zeile sidebar-kanal-legende-zeile-klickbar"
                                     id="kat-shopfilter-zeile-S<?= $s['id'] ?>"
                                     title="Nur Kategorien zeigen, die im Kanal &quot;<?= htmlspecialchars($s['name'], ENT_QUOTES) ?>&quot; sichtbar wären"
                                     onclick="katShopFilterToggle('S<?= $s['id'] ?>')">
                                    <span class="kc kc-s<?= $s['id'] ?>">S<?= $s['id'] ?></span>
                                    <span><?= htmlspecialchars($s['name']) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <script>
                    window.MEALANA_AKTIV_KAT = <?= (int)($aktivKatId ?? 0) ?>;
                </script>
                <!-- Neue Kategorie Modal -->
                <div id="kat-neu-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:1000;align-items:center;justify-content:center">
                    <div style="background:#fff;border-radius:8px;padding:20px;width:320px;box-shadow:0 4px 24px rgba(0,0,0,.2)">
                        <div style="font-weight:700;font-size:14px;margin-bottom:12px;color:var(--color-nav)">Neue Kategorie</div>
                        <label style="font-size:12px;color:var(--color-text-muted);display:block;margin-bottom:3px">Name *</label>
                        <input id="kat-neu-name" type="text" class="erp-input" style="width:100%;margin-bottom:10px"
                            placeholder="z.B. Merinowolle"
                            onkeydown="if(event.key==='Enter')katNeuSpeichern();if(event.key==='Escape')katNeuSchliessen()">
                        <label style="font-size:12px;color:var(--color-text-muted);display:block;margin-bottom:3px">Oberkategorie (optional)</label>
                        <select id="kat-neu-parent" class="erp-select" style="width:100%;margin-bottom:12px">
                            <option value="">– Keine (Hauptkategorie) –</option>
                            <?php
                            function renderKatOption(array $knoten, int $tiefe): void
                            {
                                $einzug = str_repeat('  ', $tiefe);
                                echo '<option value="' . $knoten['id'] . '">'
                                    . htmlspecialchars($einzug . ($tiefe > 0 ? '↳ ' : '') . $knoten['name'])
                                    . '</option>';
                                foreach ($knoten['kinder'] as $kind) {
                                    renderKatOption($kind, $tiefe + 1);
                                }
                            }
                            foreach ($kategorienBaum as $w) {
                                renderKatOption($w, 0);
                            }
                            ?>
                        </select>
                        <div id="kat-neu-fehler" style="font-size:12px;color:var(--color-danger);min-height:16px;margin-bottom:8px"></div>
                        <div style="display:flex;gap:8px;justify-content:flex-end">
                            <button onclick="katNeuSchliessen()" class="btn btn-secondary btn-sm">Abbrechen</button>
                            <button onclick="katNeuSpeichern()" class="btn btn-primary btn-sm">Speichern</button>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </aside>
        <script src="<?= BASE_PATH ?>/js/shell.js"></script>
        <main class="erp-main">
            <?php if (Demo::aktiv()): ?>
                <div style="margin-bottom:10px;padding:6px 12px;font-size:12px;border-left:3px solid #d97706;background:#fffbeb;color:#92400e">
                    🎭 <?= htmlspecialchars(Demo::HINWEIS) ?>
                </div>
            <?php endif; ?>
            <?php if ($einrichtungOffen && !Demo::aktiv() && basename(dirname($_SERVER['SCRIPT_FILENAME'])) !== 'einrichtung'): ?>
                <div style="margin-bottom:10px;padding:6px 12px;font-size:12px;border-left:3px solid #2563eb;background:var(--color-surface,#fff)">
                    Einrichtung: noch <?= $einrichtungOffen ?> Schritt<?= $einrichtungOffen > 1 ? 'e' : '' ?> offen.
                    <a href="<?= BASE_PATH ?>/einrichtung/index.php">← zum Assistenten</a>
                </div>
            <?php endif; ?>
            <?php
            // Systemwächter: Shop-Abgleich läuft nicht / Komplettabgleich hängt (shell.js prüft danach stündlich nach)
            require_once __DIR__ . '/../../src/core/Systemwaechter.php';
            $sbSystemProbleme = Demo::aktiv() ? [] : Systemwaechter::probleme();
            ?>
            <div id="systemwaechter" data-aktiv="<?= Demo::aktiv() ? '0' : '1' ?>">
                <?php foreach ($sbSystemProbleme as $sbP): ?>
                    <div class="systemwaechter-hinweis">
                        <span class="systemwaechter-zeichen">!</span>
                        <span><?= htmlspecialchars($sbP['text']) ?>
                            <?php if ($sbP['link']): ?><a href="<?= BASE_PATH . htmlspecialchars($sbP['link']) ?>">öffnen</a><?php endif; ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if (Lizenz::wartungAbgelaufen() && Auth::kann('lizenz.verwalten')): ?>
                <div style="margin-bottom:10px;padding:6px 12px;font-size:12px;border-left:3px solid #2563eb;background:var(--color-surface,#fff)">
                    Wartung abgelaufen seit <?= date('d.m.Y', strtotime(Lizenz::wartungBis())) ?> — das ERP läuft weiter, neue Updates gibt es erst nach Verlängerung.
                    <a href="<?= BASE_PATH ?>/lizenz/index.php">Lizenzverwaltung</a>
                </div>
            <?php endif; ?>