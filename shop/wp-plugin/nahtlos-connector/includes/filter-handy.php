<?php
/**
 * Filter-Seitenleiste: Gruppen einklappen (1.11.1), am Computer ein-/ausblendbar (1.11.2) + Knopf „Filter“ am Handy/Tablet
 * (1.11.0, Jacky/Babsi 2026-12-02).
 *
 * Computer (ab 1000 px, 1.11.2): Knopf über den Artikeln blendet die Filter-Spalte aus/ein; ausgeblendet bekommen die
 * Artikel die volle Breite. Standard = ausgeblendet; ist ein Filter aktiv, wird sie gezeigt. Die Wahl des Kunden merkt
 * sich der Browser (localStorage nahtlos_filter_spalte = auf|zu). Zustand wird schon im <head> gesetzt (kein Springen).
 *
 * Blocksy blendet die Seitenleiste (aside#sidebar mit den Woo-Filtern) unter 1000 px ganz aus.
 * Dieses Modul setzt dort über die Produktliste einen Knopf „Filter“ (mit Anzahl aktiver Filter), der genau
 * diese Seitenleiste als Fenster von links einblendet – ohne Filter doppelt zu pflegen. Ein Klick auf einen
 * Filter lädt die Seite neu (klassische Woo-Filter), das Fenster ist dann wieder zu.
 * Nur auf Shop-/Kategorie-/Attributseiten und nur, wenn die Seitenleiste Widgets enthält.
 * Farben: Blocksy-Palette (--theme-palette-color-1 …), Rückfall auf neutrale Werte.
 */
if (!defined('ABSPATH')) exit;

/**
 * Filtergruppen einklappen (1.11.1, Jacky 2026-12-02): In der Seitenleiste ist jede Filtergruppe zu und zeigt nur ihre
 * Überschrift mit Pfeil; Klick klappt auf. Offen bleiben: „Aktive Filter“, Gruppen mit einer Auswahl (li.chosen bzw.
 * Preis gesetzt) und Gruppen, die man in dieser Sitzung aufgeklappt hat (sessionStorage).
 * Die Regel steht im <head> (kein Aufblitzen) und greift nur mit JavaScript (html.nahtlos-js) – ohne JS bleibt alles offen.
 */
// Preisfilter in 1-€-Schritten statt Woo-Standard 10 € (Garne kosten meist 3–10 €, 1.11.3)
add_filter('woocommerce_price_filter_widget_step', fn() => 1);

function nahtlos_filter_seite(): bool
{
    return function_exists('is_shop') && (is_shop() || is_product_taxonomy()) && is_active_sidebar('sidebar-woocommerce');
}

add_action('wp_head', function () {
    if (!nahtlos_filter_seite()) return;
    ?>
<script>(function () {
  var h = document.documentElement, p = null;
  h.classList.add('nahtlos-js');
  try { p = localStorage.getItem('nahtlos_filter_spalte'); } catch (e) {}
  var aktiv = /[?&](filter_[^=&]+|min_price|max_price)=/.test(location.search);
  if (!aktiv && p !== 'auf') h.classList.add('nahtlos-filter-zu');
})();</script>
<style id="nahtlos-filter-klappen">
html.nahtlos-js aside#sidebar .ct-widget:not(.widget_layered_nav_filters):not(.nahtlos-auf) > :not(.widget-title){display:none}
aside#sidebar .ct-widget:not(.widget_layered_nav_filters) > .widget-title{cursor:pointer;display:flex;justify-content:space-between;align-items:center;gap:8px;user-select:none}
aside#sidebar .ct-widget:not(.widget_layered_nav_filters) > .widget-title::after{content:'';width:8px;height:8px;flex:none;margin-right:4px;
  border-right:2px solid currentColor;border-bottom:2px solid currentColor;transform:rotate(45deg);opacity:.6}
html.nahtlos-klappen-bereit aside#sidebar .ct-widget > .widget-title::after{transition:transform .2s}
aside#sidebar .ct-widget.nahtlos-auf > .widget-title::after{transform:rotate(-135deg)}
html.nahtlos-js aside#sidebar .ct-widget:not(.widget_layered_nav_filters):not(.nahtlos-auf){margin-bottom:14px}
/* Preis-Schieberegler (1.11.3): Blocksy lädt die Woo-Standardoptik nicht -> Regler war 0 px hoch und unsichtbar */
aside#sidebar .price_slider{position:relative;height:4px;margin:18px 10px 22px;border:0;border-radius:2px;background:rgba(0,0,0,.12)}
aside#sidebar .price_slider .ui-slider-range{position:absolute;top:0;height:100%;border-radius:2px;background:var(--theme-palette-color-1,#333)}
aside#sidebar .price_slider .ui-slider-handle{position:absolute;top:50%;z-index:2;width:20px;height:20px;margin-left:-10px;transform:translateY(-50%);
  border:2px solid var(--theme-palette-color-1,#333);border-radius:50%;background:#fff;cursor:grab;outline:none;touch-action:none;box-sizing:border-box}
aside#sidebar .price_slider .ui-slider-handle:focus-visible{box-shadow:0 0 0 3px rgba(0,0,0,.15)}
aside#sidebar .price_slider .ui-slider-handle.ui-state-active{cursor:grabbing}
aside#sidebar .price_slider_amount{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px}
aside#sidebar .price_slider_amount .price_label{order:-1;width:100%;font-size:14px}
aside#sidebar .price_slider_amount .clear{display:none}
@media (min-width:1000px){
  html.nahtlos-filter-zu .ct-container[data-sidebar]{grid-template-columns:minmax(0,1fr)!important}
  html.nahtlos-filter-zu .ct-container[data-sidebar] > aside#sidebar{display:none!important}
  html.nahtlos-filter-zu .ct-container[data-sidebar] > section{grid-column:1/-1!important}
}
</style>
    <?php
}, 50);

add_action('wp_footer', function () {
    if (!nahtlos_filter_seite()) return;
    ?>
<style id="nahtlos-filter-handy">
.nahtlos-filter-knopf{display:none}
/* Fensterteile fürs Handy: am Computer immer weg (1.14.2 – standen vorher als Text unten auf der Seite) */
.nahtlos-filter-schatten,.nahtlos-filter-kopf,.nahtlos-filter-fuss{display:none}
@media (min-width:1000px){
  .nahtlos-filter-knopf{display:inline-flex;align-items:center;gap:8px;margin:0 0 18px;padding:7px 16px;border:1px solid var(--theme-palette-color-1,#333);
    border-radius:999px;background:transparent;color:var(--theme-palette-color-1,#333);font:inherit;font-size:14px;font-weight:600;cursor:pointer}
  .nahtlos-filter-knopf:hover{background:var(--theme-palette-color-1,#333);color:#fff}
  .nahtlos-filter-knopf svg{width:16px;height:16px}
  .nahtlos-filter-knopf .nahtlos-filter-zahl{background:var(--theme-palette-color-1,#333);color:#fff;border-radius:999px;min-width:20px;
    padding:0 6px;font-size:12px;line-height:20px;text-align:center}
}
@media (max-width:999.98px){
  .nahtlos-filter-knopf{display:inline-flex;align-items:center;gap:8px;margin:0 0 16px;padding:10px 18px;border:0;border-radius:999px;
    background:var(--theme-palette-color-1,#333);color:#fff;font:inherit;font-weight:600;cursor:pointer}
  .nahtlos-filter-knopf svg{width:18px;height:18px}
  .nahtlos-filter-knopf .nahtlos-filter-zahl{background:#fff;color:var(--theme-palette-color-1,#333);border-radius:999px;min-width:20px;
    padding:0 6px;font-size:12px;line-height:20px;text-align:center}
  body.nahtlos-filter-offen aside#sidebar.ct-hidden-sm,body.nahtlos-filter-offen aside#sidebar.ct-hidden-md,body.nahtlos-filter-offen aside#sidebar{
    display:block!important;position:fixed!important;top:0;left:0;bottom:0;width:min(360px,88vw);max-width:none;z-index:100000;
    margin:0;padding:64px 22px 96px;overflow-y:auto;background:var(--theme-palette-color-8,#fff);box-shadow:4px 0 24px rgba(0,0,0,.25)}
  .nahtlos-filter-schatten{display:none}
  body.nahtlos-filter-offen .nahtlos-filter-schatten{display:block;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:99999}
  body.nahtlos-filter-offen{overflow:hidden}
  .nahtlos-filter-kopf{display:none}
  body.nahtlos-filter-offen .nahtlos-filter-kopf{display:flex;justify-content:space-between;align-items:center;position:fixed;top:0;left:0;
    width:min(360px,88vw);z-index:100001;padding:14px 22px;background:var(--theme-palette-color-8,#fff);border-bottom:1px solid rgba(0,0,0,.08);
    font-weight:700;font-size:18px;box-sizing:border-box}
  .nahtlos-filter-kopf button{border:0;background:none;font-size:28px;line-height:1;cursor:pointer;color:inherit;padding:0 4px}
  .nahtlos-filter-fuss{display:none}
  body.nahtlos-filter-offen .nahtlos-filter-fuss{display:block;position:fixed;bottom:0;left:0;width:min(360px,88vw);z-index:100001;
    padding:14px 22px;background:var(--theme-palette-color-8,#fff);border-top:1px solid rgba(0,0,0,.08);box-sizing:border-box}
  .nahtlos-filter-fuss button{width:100%;padding:12px;border:0;border-radius:999px;background:var(--theme-palette-color-1,#333);color:#fff;font:inherit;font-weight:600;cursor:pointer}
}
</style>
<div class="nahtlos-filter-schatten" aria-hidden="true"></div>
<div class="nahtlos-filter-kopf"><span>Filter</span><button type="button" aria-label="Filter schließen">&times;</button></div>
<div class="nahtlos-filter-fuss"><button type="button">Ergebnisse anzeigen</button></div>
<script id="nahtlos-filter-klappen-js">
(function () {
  var MERK = 'nahtlos_filter_offen', offen = {};
  try { offen = JSON.parse(sessionStorage.getItem(MERK) || '{}'); } catch (e) {}
  var preisAktiv = /[?&](min|max)_price=/.test(location.search);
  document.querySelectorAll('aside#sidebar .ct-widget:not(.widget_layered_nav_filters)').forEach(function (w) {
    var titel = w.querySelector(':scope > .widget-title');
    if (!titel) { w.classList.add('nahtlos-auf'); return; }
    var gewaehlt = w.querySelector('.chosen, .woocommerce-widget-layered-nav-list__item--chosen')
      || (preisAktiv && w.classList.contains('widget_price_filter'));
    if (gewaehlt || offen[w.id]) w.classList.add('nahtlos-auf');
    titel.setAttribute('role', 'button');
    titel.setAttribute('tabindex', '0');
    titel.setAttribute('aria-expanded', w.classList.contains('nahtlos-auf') ? 'true' : 'false');
    var umschalten = function () {
      var auf = w.classList.toggle('nahtlos-auf');
      titel.setAttribute('aria-expanded', auf ? 'true' : 'false');
      if (w.id) { if (auf) offen[w.id] = 1; else delete offen[w.id]; try { sessionStorage.setItem(MERK, JSON.stringify(offen)); } catch (e) {} }
    };
    titel.addEventListener('click', umschalten);
    titel.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); umschalten(); } });
  });
  // Pfeil-Animation erst nach dem Anfangszustand einschalten (sonst dreht er sich beim Laden sichtbar)
  setTimeout(function () { document.documentElement.classList.add('nahtlos-klappen-bereit'); }, 50);
})();
</script>
<script id="nahtlos-filter-handy-js">
(function () {
  var seitenleiste = document.querySelector('aside#sidebar');
  if (!seitenleiste || !seitenleiste.querySelector('.widget, [class*="widget"]')) return;
  // Anzahl aktiver Filter aus der Adresse (filter_farbfamilie=ff_blau,ff_rot … + Preis)
  var q = new URLSearchParams(location.search), aktiv = 0;
  q.forEach(function (wert, name) {
    if (name.indexOf('filter_') === 0) aktiv += wert.split(',').filter(Boolean).length;
    if (name === 'min_price' || name === 'max_price') aktiv += 0.5;
  });
  aktiv = Math.ceil(aktiv);
  var knopf = document.createElement('button');
  knopf.type = 'button';
  knopf.className = 'nahtlos-filter-knopf';
  knopf.setAttribute('aria-controls', 'sidebar');
  knopf.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 5h18l-7 8v6l-4-2v-4z"/></svg>'
    + '<span class="nahtlos-filter-text">Filter</span>' + (aktiv ? '<span class="nahtlos-filter-zahl">' + aktiv + '</span>' : '');
  var gross = window.matchMedia('(min-width:1000px)'), html = document.documentElement;
  var beschriften = function () {
    var t = knopf.querySelector('.nahtlos-filter-text');
    if (!gross.matches) { t.textContent = 'Filter'; knopf.removeAttribute('aria-expanded'); return; }
    var zu = html.classList.contains('nahtlos-filter-zu');
    t.textContent = zu ? 'Filter anzeigen' : 'Filter ausblenden';
    knopf.setAttribute('aria-expanded', zu ? 'false' : 'true');
  };
  beschriften();
  if (gross.addEventListener) gross.addEventListener('change', beschriften);
  var ziel = document.querySelector('.woo-listing-top') || document.querySelector('.woocommerce-result-count') || document.querySelector('ul.products');
  if (!ziel) return;
  ziel.parentNode.insertBefore(knopf, ziel);
  // Blocksy-Container bilden eine eigene Ebene (z-index wirkt nur darin) -> Seitenleiste beim Öffnen direkt an <body>
  // hängen, beim Schließen an ihren Platz zurück (Platzhalter merkt sich die Stelle)
  var platz = document.createComment('nahtlos-filter-platz');
  seitenleiste.parentNode.insertBefore(platz, seitenleiste);
  var auf = function () {
    document.body.appendChild(seitenleiste);
    document.body.classList.add('nahtlos-filter-offen');
    seitenleiste.scrollTop = 0;
  };
  var zu = function () {
    document.body.classList.remove('nahtlos-filter-offen');
    platz.parentNode.insertBefore(seitenleiste, platz.nextSibling);
  };
  knopf.addEventListener('click', function () {
    if (!gross.matches) { auf(); return; }   // Handy/Tablet: Fenster
    var zu = html.classList.toggle('nahtlos-filter-zu');   // Computer: Spalte ein-/ausblenden
    try { localStorage.setItem('nahtlos_filter_spalte', zu ? 'zu' : 'auf'); } catch (e) {}
    beschriften();
  });
  document.querySelector('.nahtlos-filter-schatten').addEventListener('click', zu);
  document.querySelector('.nahtlos-filter-kopf button').addEventListener('click', zu);
  document.querySelector('.nahtlos-filter-fuss button').addEventListener('click', zu);
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') zu(); });
})();
</script>
    <?php
}, 50);
