// NAHTLOS Probe 2026-12-09: Farbfelder zeigen das Variantenbild statt des Namens (nur Achse „Farbe“,
// Nadelstärken/Größen bleiben Text). Später in den Connector übernehmen.
add_action('woocommerce_after_variations_table', function () {
    global $product;
    if (!$product instanceof WC_Product || !$product->is_type('variable')) return;
    $elternBild = (int)$product->get_image_id();
    $karte = [];
    foreach ($product->get_variation_attributes() as $attr => $werte) {
        $name = wc_attribute_label($attr, $product);
        if (stripos($name, 'farbe') !== 0 || stripos($name, 'farbfamilie') === 0) continue;   // nur „Farbe…“
        $karte['attribute_' . sanitize_title($attr)] = [];
    }
    if (!$karte) return;
    foreach ($product->get_children() as $kindId) {
        $v = wc_get_product($kindId);
        if (!$v || $v->get_status() !== 'publish') continue;
        $bild = (int)$v->get_image_id('edit');
        if (!$bild || $bild === $elternBild) continue;
        $url = wp_get_attachment_image_url($bild, 'woocommerce_gallery_thumbnail');
        if (!$url) continue;
        foreach ($v->get_variation_attributes() as $a => $w) {
            if (isset($karte[$a]) && $w !== '' && !isset($karte[$a][$w])) $karte[$a][$w] = $url;
        }
    }
    $karte = array_filter($karte);
    if ($karte) echo '<script type="application/json" class="nahtlos-farbbilder">' . wp_json_encode($karte) . '</script>';
});

// Farbfelder pro Reihe (Einstellung, Jacky 2026-12-09): Option nahtlos_farbfelder_reihe (Computer, Standard 6)
// und nahtlos_farbfelder_reihe_handy (Standard 4). Die Feldgröße ergibt sich aus der Breite → wächst mit.
add_action('wp_head', function () {
    if (!function_exists('is_product') || !is_product()) return;
    $pc    = max(4, min(12, (int)get_option('nahtlos_farbfelder_reihe', 6)));
    $handy = max(3, min(8, (int)get_option('nahtlos_farbfelder_reihe_handy', 4))); ?>
<style id="nahtlos-farbbilder">
ul.variable-items-wrapper.nahtlos-farbgitter { display: grid !important; grid-template-columns: repeat(<?php echo $pc; ?>, minmax(0, 1fr)); gap: 8px; overflow-x: hidden !important; padding: 4px !important; max-height: 424px !important; }
/* Fensterhöhe fest (Jacky): bei 6 pro Reihe 4 Reihen = 24 Farben + ein Streifen der nächsten Reihe; andere Anzahl → mehr/weniger im Fenster */
@media (max-width: 689px) { ul.variable-items-wrapper.nahtlos-farbgitter { grid-template-columns: repeat(<?php echo $handy; ?>, minmax(0, 1fr)); gap: 6px; max-height: 360px !important; } }
ul.nahtlos-farbgitter > .variable-item { width: auto !important; height: auto !important; aspect-ratio: 1 / 1; margin: 0 !important; padding: 2px !important; border-radius: 8px !important; min-width: 0 !important; }
ul.nahtlos-farbgitter > .variable-item .variable-item-contents { width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; }
ul.nahtlos-farbgitter > .variable-item img { width: 100%; height: 100%; object-fit: cover; border-radius: 6px; display: block; }
/* Farben ohne Bild: Name im gleichen Feld, umgebrochen */
ul.nahtlos-farbgitter > .variable-item:not(.nahtlos-farbbild) .variable-item-span { white-space: normal; text-align: center; font-size: 12px; line-height: 1.25; padding: 2px; overflow-wrap: anywhere; }
ul.nahtlos-farbgitter > .variable-item.selected { box-shadow: 0 0 0 2px #1d4076 !important; }
</style>
<?php });

add_action('wp_footer', function () {
    if (!function_exists('is_product') || !is_product()) return; ?>
<script>
function nahtlosFarbbilder() {
    document.querySelectorAll('script.nahtlos-farbbilder').forEach(function (s) {
        var karte; try { karte = JSON.parse(s.textContent); } catch (e) { return; }
        var form = s.closest('form') || document;
        Object.keys(karte).forEach(function (attr) {
            form.querySelectorAll('[data-attribute_name="' + attr + '"] .variable-item').forEach(function (li) {
                var url = karte[attr][li.getAttribute('data-value')];
                if (!url || li.classList.contains('nahtlos-farbbild')) return;
                var span = li.querySelector('.variable-item-span'), name = span ? span.textContent.trim() : li.getAttribute('data-title') || '';
                var c = li.querySelector('.variable-item-contents') || li;
                c.innerHTML = '';
                var img = document.createElement('img'); img.src = url; img.alt = name; img.loading = 'lazy'; c.appendChild(img);
                li.classList.add('nahtlos-farbbild', 'image-variable-item');
                li.parentElement.classList.add('nahtlos-farbgitter');
                if (!li.title) li.title = name;
                if (!li.getAttribute('data-wvstooltip')) li.setAttribute('data-wvstooltip', name);
            });
        });
    });
}
document.addEventListener('DOMContentLoaded', nahtlosFarbbilder);
if (window.jQuery) jQuery(document).on('woocommerce_update_variation_values reset_data wc_variation_form', function () { setTimeout(nahtlosFarbbilder, 20); });
</script>
<?php }, 5);

// ── Lagerstatus je Feld (Probe 2026-12-09, Jacky) ───────────────────────────
// lagernd → normal · Bestand 0 + Überverkauf erlaubt → gestrichelter grauer Rahmen + Hinweis „längere Lieferzeit“
// Bestand 0 ohne Überverkauf → blass + kräftig schwarz durchgestrichen, anklickbar (Benachrichtigen-Kasten)
// Auslauf mit Bestand 0 → kommt gar nicht an: das ERP deaktiviert den Artikel, die Variante geht auf „Entwurf“.
add_action('woocommerce_after_variations_table', function () {
    global $product;
    if (!$product instanceof WC_Product || !$product->is_type('variable')) return;
    $liste = [];
    foreach ($product->get_children() as $kindId) {
        $v = wc_get_product($kindId);
        if (!$v || $v->get_status() !== 'publish') continue;
        $s = 'lager';
        if (!$v->is_in_stock()) $s = 'aus';
        elseif ($v->managing_stock() && $v->get_stock_quantity() <= 0 && $v->backorders_allowed()) $s = 'uev';
        $liste[] = ['a' => $v->get_variation_attributes(), 's' => $s];
    }
    echo '<script type="application/json" class="nahtlos-lagerstatus">' . wp_json_encode($liste) . '</script>';
});

// Text unter der gewählten Variante bei Nachbestellung
add_filter('woocommerce_get_availability_text', function ($text, $p) {
    if ($p->managing_stock() && $p->get_stock_quantity() <= 0 && $p->backorders_allowed() && $p->is_in_stock()) {
        return 'Derzeit nicht auf Lager – wir bestellen für dich nach. Die Lieferung dauert darum länger.';
    }
    return $text;
}, 20, 2);
// Warenkorb (klassisch) + Bestellung/Mail
add_filter('woocommerce_cart_item_backorder_notification', function () {
    return '<p class="backorder_notification">Wird nachbestellt – längere Lieferzeit</p>';
});
add_filter('woocommerce_backordered_item_meta_name', function () { return 'Wird nachbestellt – längere Lieferzeit'; });

add_action('wp_head', function () {
    if (!function_exists('is_product') || !is_product()) return; ?>
<style id="nahtlos-lagerstatus">
/* ausverkauft: blass, aber Strich kräftig schwarz */
.variable-item.nahtlos-ausverkauft { opacity: 1 !important; }
.variable-item.nahtlos-ausverkauft .variable-item-span { opacity: .45; text-decoration: line-through; text-decoration-color: #000; text-decoration-thickness: 2px; }
.variable-item.nahtlos-ausverkauft img { opacity: .4; }
.variable-item.nahtlos-ausverkauft .variable-item-contents::after { content: ""; position: absolute; inset: 0; pointer-events: none; z-index: 2;
    background: linear-gradient(to top right, transparent calc(50% - 1.5px), #111 calc(50% - 1.5px), #111 calc(50% + 1.5px), transparent calc(50% + 1.5px)) !important; }
.variable-item.nahtlos-ausverkauft .variable-item-contents { position: relative; }
.button-variable-item.nahtlos-ausverkauft:not(.nahtlos-farbbild) .variable-item-contents::after { display: none; }
/* nachbestellbar: gestrichelter grauer Rahmen */
.variable-item.nahtlos-nachbestellt { outline: 2px dashed #6b6b6b !important; outline-offset: 2px !important; }
.nahtlos-legende { font-size: 12px; color: #555; margin: 4px 0 10px; display: flex; gap: 14px; flex-wrap: wrap; }
.nahtlos-legende span::before { content: ""; display: inline-block; width: 14px; height: 14px; margin-right: 5px; vertical-align: -2px; border-radius: 3px; }
.nahtlos-legende .lg-aus::before { border: 1px solid #ccc; background: linear-gradient(to top right, transparent calc(50% - 1px), #111 50%, transparent calc(50% + 1px)); }
.nahtlos-legende .lg-uev::before { border: 2px dashed #8a8a8a; }
</style>
<?php });

add_action('wp_footer', function () {
    if (!function_exists('is_product') || !is_product()) return; ?>
<script>
function nahtlosLagerstatus() {
    document.querySelectorAll('script.nahtlos-lagerstatus').forEach(function (s) {
        var liste; try { liste = JSON.parse(s.textContent); } catch (e) { return; }
        var form = s.closest('form') || document, st = {}, gibt = { aus: 0, uev: 0 };
        liste.forEach(function (v) {
            Object.keys(v.a).forEach(function (attr) {
                var w = v.a[attr]; if (w === '') return;
                st[attr] = st[attr] || {}; var x = st[attr][w] = st[attr][w] || { lager: 0, uev: 0, aus: 0 };
                x[v.s]++;
            });
        });
        Object.keys(st).forEach(function (attr) {
            form.querySelectorAll('[data-attribute_name="' + attr + '"] .variable-item').forEach(function (li) {
                var x = st[attr][li.getAttribute('data-value')]; if (!x) return;
                var zust = x.lager ? 'lager' : (x.uev ? 'uev' : 'aus');
                li.classList.toggle('nahtlos-ausverkauft', zust === 'aus');
                li.classList.toggle('nahtlos-nachbestellt', zust === 'uev');
                var name = li.getAttribute('data-title') || li.getAttribute('data-value');
                if (zust === 'aus') { li.title = name + ' – derzeit nicht lieferbar'; gibt.aus++; }
                else if (zust === 'uev') { li.title = name + ' – nicht lagernd, längere Lieferzeit'; gibt.uev++; }
                else li.title = name;
                li.setAttribute('data-wvstooltip', li.title);
            });
        });
        var tab = form.querySelector('table.variations'), lg = form.querySelector('.nahtlos-legende');
        if (tab && (gibt.aus || gibt.uev)) {
            if (!lg) { lg = document.createElement('div'); lg.className = 'nahtlos-legende'; tab.parentNode.insertBefore(lg, tab.nextSibling); }
            lg.innerHTML = (gibt.aus ? '<span class="lg-aus">ausverkauft – Benachrichtigung möglich</span>' : '')
                         + (gibt.uev ? '<span class="lg-uev">nicht lagernd – wird nachbestellt</span>' : '');
        }
    });
}
document.addEventListener('DOMContentLoaded', function () { setTimeout(nahtlosLagerstatus, 30); });
if (window.jQuery) jQuery(document).on('woocommerce_update_variation_values reset_data wc_variation_form', function () { setTimeout(nahtlosLagerstatus, 80); });
</script>
<?php }, 6);

// Block-Warenkorb/-Kasse: Badge „Verfügbar bei Nachbestellung“ kommt aus den JS-Übersetzungen → dort umschreiben
add_action('wp_enqueue_scripts', function () {
    if (!wp_script_is('wp-hooks', 'registered')) return;
    wp_add_inline_script('wp-hooks', "wp.hooks.addFilter('i18n.gettext_woocommerce','nahtlos/nachbestellt',function(t,o){return o==='Available on backorder'?'Wird nachbestellt – längere Lieferzeit':t;});");
}, 99);

// Eigene Namensschilder für das Farbgitter (2026-12-09): die des Plugins hängen IM Scrollfenster und werden
// am Rand abgeschnitten. Unseres hängt am <body> (position: fixed) und darf über das Fenster hinausragen.
add_action('wp_head', function () {
    if (!function_exists('is_product') || !is_product()) return; ?>
<style id="nahtlos-farbtipp">
ul.nahtlos-farbgitter > .variable-item[data-wvstooltip]::before,
ul.nahtlos-farbgitter > .variable-item[data-wvstooltip]::after { display: none !important; }
.nahtlos-farbtipp { position: fixed; z-index: 99999; pointer-events: none; background: #1d1d1d; color: #fff; font-size: 13px; line-height: 1.3;
    padding: 6px 10px; border-radius: 6px; white-space: nowrap; transform: translate(-50%, -100%); margin-top: -8px; display: none; }
.nahtlos-farbtipp::after { content: ""; position: absolute; left: 50%; top: 100%; margin-left: -6px; border: 6px solid transparent; border-top-color: #1d1d1d; }
</style>
<?php });
add_action('wp_footer', function () {
    if (!function_exists('is_product') || !is_product()) return; ?>
<script>
(function () {
    var tip;
    function zeige(li) {
        if (li.title) { li.setAttribute('data-wvstooltip', li.title); li.removeAttribute('title'); }   // kein doppeltes Browser-Schild
        var t = li.getAttribute('data-wvstooltip') || li.getAttribute('data-title'); if (!t) return;
        if (!tip) { tip = document.createElement('div'); tip.className = 'nahtlos-farbtipp'; document.body.appendChild(tip); }
        tip.textContent = t; tip.style.display = 'block';
        var r = li.getBoundingClientRect(), halb = tip.offsetWidth / 2, x = r.left + r.width / 2;
        x = Math.max(halb + 6, Math.min(window.innerWidth - halb - 6, x));   // nicht aus dem Bildschirm
        tip.style.left = x + 'px'; tip.style.top = r.top + 'px';
    }
    function weg() { if (tip) tip.style.display = 'none'; }
    document.addEventListener('mouseover', function (e) {
        var li = e.target.closest && e.target.closest('ul.nahtlos-farbgitter > .variable-item');
        if (li) zeige(li); else weg();
    });
    document.addEventListener('scroll', weg, true);
    document.addEventListener('click', weg);
})();
</script>
<?php }, 7);
