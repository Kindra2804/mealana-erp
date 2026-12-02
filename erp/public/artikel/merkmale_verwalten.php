<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/artikel/MerkmaleRepository.php';
require_once __DIR__ . '/../../src/modules/artikel/ArtikelService.php';
require_once __DIR__ . '/../../src/core/Database.php';
require_once __DIR__ . '/../../src/modules/merkmale/MerkmalService.php';

$repo     = new MerkmaleRepository();
$merkmale = $repo->findAllMitWerten();
$nutzung  = (new MerkmalService())->nutzung();   // wert_id => Anzahl Artikel
$artikelService = new ArtikelService();
$db       = Database::getInstance();
$artikeltypen = $db->query("SELECT id, name FROM artikel_typen ORDER BY name")->fetchAll();

$pageTitle    = 'Merkmale verwalten';
$activeModule = 'artikel';
$kategorienBaum = $artikelService->getKategorienBaum();

$actionBarContent = <<<HTML
<button onclick="merkmalNeu()" class="btn btn-primary btn-sm">+ Neues Merkmal</button>
HTML;

require_once __DIR__ . '/../includes/shell_top.php';
?>

<div style="padding:var(--space-md)">

    <?php if (empty($merkmale)): ?>
        <div class="card" style="color:var(--color-text-muted);font-size:13px">
            Noch keine Merkmale angelegt. Klicke auf „+ Neues Merkmal".
        </div>
    <?php endif; ?>

    <?php if (count($merkmale) > 1): ?>
        <div style="font-size:12px;color:var(--color-text-muted);margin-bottom:var(--space-sm)">
            Reihenfolge ändern: am Griff <span class="mv-griff-hinweis">⠿</span> ziehen (Merkmale und Werte) oder bei einem Wert auf <strong>↕</strong> → Ziel wählen. Wird sofort gespeichert.
        </div>
    <?php endif; ?>

    <div id="merkmal-liste">
    <?php foreach ($merkmale as $mi => $m): ?>
        <div class="card mv-karte" style="margin-bottom:var(--space-sm)" id="merkmal-<?= $m['id'] ?>" data-id="<?= $m['id'] ?>">

            <div style="display:flex;align-items:center;gap:var(--space-sm);flex-wrap:wrap">
                <span class="mv-griff mv-griff-merkmal" draggable="true" title="Ziehen zum Verschieben">⠿</span>
                <strong style="font-size:14px;flex:1"><?= htmlspecialchars($m['name']) ?></strong>

                <?php if ($m['slug']): ?>
                    <span style="font-size:11px;color:var(--color-text-muted);font-family:monospace">pa_<?= htmlspecialchars($m['slug']) ?></span>
                <?php endif; ?>

                <span class="chip <?= $m['mehrfach_auswahl'] ? 'chip-aktiv' : '' ?>" style="font-size:11px">
                    <?= $m['mehrfach_auswahl'] ? 'Multi' : 'Single' ?>
                </span>

                <?php if ($m['filterbar']): ?>
                    <span class="chip chip-aktiv" style="font-size:11px;background:#d1fae5;color:#065f46;border-color:#6ee7b7">Filterbar</span>
                <?php endif; ?>

                <?php if (!empty($m['artikeltyp_ids'])): ?>
                    <?php foreach ($artikeltypen as $at): ?>
                        <?php if (in_array($at['id'], $m['artikeltyp_ids'])): ?>
                            <span class="chip" style="font-size:11px;background:#ede9fe;color:#5b21b6;border-color:#c4b5fd"><?= htmlspecialchars($at['name']) ?></span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php else: ?>
                    <span style="font-size:11px;color:var(--color-text-muted)">Alle Typen</span>
                <?php endif; ?>

                <div style="display:flex;gap:4px;margin-left:auto">
                    <?php if (count($m['werte']) > 2): ?>
                        <button class="btn btn-secondary btn-xs" onclick="werteAlphabetisch(<?= $m['id'] ?>)" title="Alle Werte alphabetisch sortieren">A–Z</button>
                    <?php endif; ?>
                    <button class="btn btn-secondary btn-xs" onclick="merkmalBearbeiten(<?= $m['id'] ?>, <?= htmlspecialchars(json_encode($m)) ?>)">Bearb.</button>
                    <button class="btn btn-danger btn-xs" onclick="merkmalLoeschen(<?= $m['id'] ?>, <?= htmlspecialchars(json_encode($m['name'])) ?>)">Löschen</button>
                </div>
            </div>

            <!-- Werte -->
            <div style="margin-top:var(--space-sm);padding-top:var(--space-sm);border-top:1px solid var(--color-border)">
                <?php if (count($m['werte']) > 12): ?>
                    <input type="text" class="erp-input" style="width:100%;margin-bottom:6px" placeholder="<?= count($m['werte']) ?> Werte durchsuchen…" oninput="werteFiltern(<?= $m['id'] ?>, this.value)">
                <?php endif; ?>
                <div id="werte-<?= $m['id'] ?>" class="mw-liste" data-merkmal="<?= $m['id'] ?>">
                    <?php foreach ($m['werte'] as $wi => $w): ?>
                        <?php $n = (int)($nutzung[$w['id']] ?? 0); ?>
                        <div class="mw-zeile" id="wert-<?= $w['id'] ?>" data-id="<?= $w['id'] ?>" data-merkmal="<?= $m['id'] ?>" data-wert="<?= htmlspecialchars($w['wert']) ?>" data-n="<?= $n ?>" style="display:flex;align-items:center;gap:var(--space-sm);padding:3px 0">
                            <?php if (count($m['werte']) > 1): ?><span class="mv-griff mv-griff-wert" draggable="true" title="Ziehen zum Verschieben">⠿</span><?php endif; ?>
                            <span style="font-size:13px;flex:1"><?= htmlspecialchars($w['wert']) ?>
                                <span style="font-size:11px;color:<?= $n ? 'var(--color-text-muted)' : '#d97706' ?>;margin-left:6px"><?= $n ? $n . ' Artikel' : 'unbenutzt' ?></span>
                            </span>
                            <div style="display:flex;gap:2px">
                                <?php if (count($m['werte']) > 1): ?>
                                    <button class="btn btn-secondary btn-xs" title="Verschieben nach …" onclick="wertVerschieben(<?= $w['id'] ?>)">↕</button>
                                <?php endif; ?>
                                <button class="btn btn-secondary btn-xs" onclick="wertBearbeiten(<?= $w['id'] ?>, <?= htmlspecialchars(json_encode($w['wert'])) ?>)">✏️</button>
                                <?php if (count($m['werte']) > 1): ?>
                                    <button class="btn btn-secondary btn-xs" title="Mit einem anderen Wert zusammenführen" onclick="wertZusammenfuehren(<?= $w['id'] ?>)">⇢</button>
                                <?php endif; ?>
                                <button class="btn btn-danger btn-xs" onclick="wertLoeschen(<?= $w['id'] ?>, <?= htmlspecialchars(json_encode($w['wert'])) ?>)">✕</button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div style="display:flex;gap:var(--space-sm);margin-top:var(--space-xs)">
                    <input type="text" id="neu-wert-<?= $m['id'] ?>" class="erp-input" style="flex:1" placeholder="Neuer Wert...">
                    <button class="btn btn-secondary btn-sm" onclick="wertNeu(<?= $m['id'] ?>)">+ Wert</button>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
    </div>

</div>

<style>
.mv-griff{cursor:grab;color:var(--color-text-muted);font-size:16px;line-height:1;padding:0 2px;user-select:none}
.mv-griff:hover{color:var(--color-primary,#2b6cb0)}
.mv-griff-hinweis{font-size:14px}
.mw-zeile.mv-zieht,.mv-karte.mv-zieht{opacity:.4}
.mw-zeile.mv-ziel-oben{box-shadow:0 -2px 0 var(--color-primary,#2b6cb0)}
.mw-zeile.mv-ziel-unten{box-shadow:0 2px 0 var(--color-primary,#2b6cb0)}
.mv-karte.mv-ziel-oben{box-shadow:0 -3px 0 var(--color-primary,#2b6cb0)}
.mv-karte.mv-ziel-unten{box-shadow:0 3px 0 var(--color-primary,#2b6cb0)}
.mw-zeile.mv-gemerkt{background:#fefcbf;transition:background 1.5s}
</style>

<!-- Modal: Wert verschieben nach … -->
<div id="vs-backdrop" class="modal-backdrop" style="display:none" onclick="vsSchliessen()">
    <div class="modal" style="max-width:480px" onclick="event.stopPropagation()">
        <div class="modal-header">„<span id="vs-wert"></span>“ verschieben</div>
        <div style="display:flex;gap:var(--space-sm);margin:var(--space-sm) 0">
            <button class="btn btn-secondary btn-sm" onclick="vsAusfuehren('oben')">⤒ ganz nach oben</button>
            <button class="btn btn-secondary btn-sm" onclick="vsAusfuehren('unten')">⤓ ganz nach unten</button>
        </div>
        <p style="font-size:13px;margin:var(--space-sm) 0 4px">… oder <strong>nach</strong> diesem Wert einreihen:</p>
        <input type="text" id="vs-suche" class="erp-input" style="width:100%;margin-bottom:6px" placeholder="Wert suchen…" oninput="vsFiltern()">
        <select id="vs-ziel" class="erp-select" size="10" style="width:100%;height:220px" ondblclick="vsAusfuehren('nach')"></select>
        <div style="display:flex;gap:var(--space-sm);justify-content:flex-end;margin-top:var(--space-sm)">
            <button class="btn btn-secondary" onclick="vsSchliessen()">Abbrechen</button>
            <button class="btn btn-primary" onclick="vsAusfuehren('nach')">Hierhin verschieben</button>
        </div>
    </div>
</div>

<!-- Modal: Merkmal anlegen / bearbeiten -->
<div id="merkmal-backdrop" class="modal-backdrop" style="display:none" onclick="merkmalModalSchliessen()">
    <div class="modal" style="max-width:480px" onclick="event.stopPropagation()">
        <div class="modal-header">Merkmal</div>
        <input type="hidden" id="mf-id">

        <div class="form-group" style="margin-top:var(--space-sm)">
            <label class="form-label">Name *</label>
            <input type="text" id="mf-name" class="erp-input" style="width:100%" placeholder="z.B. Maschenprobe">
        </div>
        <div class="form-group">
            <label class="form-label">Slug (WooCommerce)</label>
            <input type="text" id="mf-slug" class="erp-input" style="width:100%" placeholder="z.B. maschenprobe">
            <span style="font-size:11px;color:var(--color-text-muted)">Wird als pa_{slug} in WooCommerce exportiert</span>
        </div>
        <div style="display:flex;gap:var(--space-md);margin-top:var(--space-sm)">
            <label class="form-check">
                <input type="checkbox" id="mf-mehrfach"> Mehrfach-Auswahl
            </label>
            <label class="form-check">
                <input type="checkbox" id="mf-filterbar"> Im Shop filterbar
            </label>
        </div>
        <div class="form-group" style="margin-top:var(--space-sm)">
            <label class="form-label">Nur für Artikeltypen (leer = alle)</label>
            <div id="mf-typen" style="display:flex;flex-wrap:wrap;gap:var(--space-xs)">
                <?php foreach ($artikeltypen as $at): ?>
                    <label class="form-check" style="margin:0">
                        <input type="checkbox" class="mf-typ-cb" value="<?= $at['id'] ?>">
                        <?= htmlspecialchars($at['name']) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div id="mf-fehler" style="color:var(--color-danger);font-size:13px;min-height:18px"></div>
        <div style="display:flex;gap:var(--space-sm);justify-content:flex-end;margin-top:var(--space-sm)">
            <button class="btn btn-secondary" onclick="merkmalModalSchliessen()">Abbrechen</button>
            <button class="btn btn-primary" id="mf-btn-speichern" onclick="merkmalSpeichern()">Speichern</button>
        </div>
    </div>
</div>

<!-- Modal: Werte zusammenführen -->
<div id="zf-backdrop" class="modal-backdrop" style="display:none" onclick="zfSchliessen()">
    <div class="modal" style="max-width:480px" onclick="event.stopPropagation()">
        <div class="modal-header">Werte zusammenführen</div>
        <p style="font-size:13px;margin:var(--space-sm) 0">
            „<strong id="zf-quelle"></strong>“ (<span id="zf-anzahl"></span>) wird bei allen Artikeln ersetzt durch:
        </p>
        <input type="text" id="zf-suche" class="erp-input" style="width:100%;margin-bottom:6px" placeholder="Zielwert suchen…" oninput="zfFiltern()">
        <select id="zf-ziel" class="erp-select" size="10" style="width:100%;height:220px"></select>
        <p style="font-size:12px;color:var(--color-text-muted);margin-top:6px">Der alte Wert wird danach gelöscht. Das lässt sich nicht rückgängig machen.</p>
        <div style="display:flex;gap:var(--space-sm);justify-content:flex-end;margin-top:var(--space-sm)">
            <button class="btn btn-secondary" onclick="zfSchliessen()">Abbrechen</button>
            <button class="btn btn-primary" id="zf-btn" onclick="zfAusfuehren()">Zusammenführen</button>
        </div>
    </div>
</div>

<script src="<?= BASE_PATH ?>/js/merkmale_verwalten.js"></script>

<?php require_once __DIR__ . '/../includes/shell_bottom.php'; ?>
