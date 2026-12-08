<?php
/**
 * NAHTLOS Connector — Workshops & Kurse (ab 1.12.0, ERP-Migration 276)
 *
 * Das ERP überträgt einen Workshop als variables Produkt, jeder Termin ist eine Variation:
 *  - Bestand der Variation = freie Plätze (Woo zählt gleichzeitige Bestellungen selbst),
 *    nach dem Buchungsschluss 0, nach dem Ende wird der Termin im ERP inaktiv und verschwindet.
 *  - Meta `_nahtlos_workshop` am Produkt: Dauer, Ort, max. Plätze, Material inklusive, Mitbringen.
 *  - Meta `_nahtlos_termin` an der Variation: Termintext, Teile, Buchungsschluss (ISO), Ort, Hinweis.
 *
 * Hier im Shop:
 *  - Info-Zeile unter dem Preis (Dauer · Ort · max. Teilnehmer, Material, Mitbringen)
 *  - Verfügbarkeit „noch 3 Plätze“ / „ausgebucht“ statt „vorrätig“, Ort je Termin
 *  - je Platz ein Name (Pflicht), Menge im Warenkorb fest (die Namen gehören zur Menge)
 *  - Namen ans Line-Item: sichtbar „Teilnehmer“, für das ERP `_nahtlos_teilnehmer` (JSON-Liste)
 *  - Hinweis „kein Rücktrittsrecht“ (FAGG § 18 Abs. 1 Z 10) auf der Produktseite und als
 *    Pflicht-Häkchen im Checkout, sobald ein Workshop im Warenkorb liegt
 */
if (!defined('ABSPATH')) exit;

/** Text für Produktseite + Checkout – vom Rechtstext-Anbieter prüfen lassen */
function nahtlos_ws_fagg_text(): string
{
    return 'Bei Workshops mit festem Termin besteht kein Rücktrittsrecht (§ 18 Abs. 1 Z 10 FAGG). '
         . 'Kannst du nicht teilnehmen, melde dich bitte – vielleicht freut sich jemand anderer über deinen Platz.';
}

/** Workshop-Daten des Produkts (bei Variation: des Elternprodukts) oder null */
function nahtlos_ws_daten($produkt): ?array
{
    if (!$produkt instanceof WC_Product) return null;
    $id = $produkt->is_type('variation') ? $produkt->get_parent_id() : $produkt->get_id();
    $json = get_post_meta($id, '_nahtlos_workshop', true);
    if (!$json) return null;
    $d = json_decode((string) $json, true);
    return is_array($d) ? $d : null;
}

function nahtlos_ws_termin($variation): ?array
{
    if (!$variation instanceof WC_Product || !$variation->is_type('variation')) return null;
    $json = get_post_meta($variation->get_id(), '_nahtlos_termin', true);
    if (!$json) return null;
    $d = json_decode((string) $json, true);
    return is_array($d) ? $d : null;
}

function nahtlos_ws_ist_workshop_id(int $produktId): bool
{
    return (bool) get_post_meta($produktId, '_nahtlos_workshop', true);
}

function nahtlos_ws_dauer(?int $min): string
{
    if (!$min) return '';
    $h = intdiv($min, 60); $m = $min % 60;
    if ($h && $m) return $h . ' Std. ' . $m . ' Min.';
    return $h ? ($h === 1 ? '1 Stunde' : $h . ' Stunden') : $m . ' Minuten';
}

// ── Produktseite: Info-Zeile, Namensfelder, FAGG-Hinweis ─────────────────────

add_action('woocommerce_single_product_summary', function () {
    global $product;
    $d = nahtlos_ws_daten($product);
    if (!$d) return;
    $teile = [];
    if ($t = nahtlos_ws_dauer($d['dauer_minuten'] ?? null)) $teile[] = '⏱ ' . esc_html($t);
    if (!empty($d['ort']['name'])) $teile[] = '📍 ' . esc_html($d['ort']['name']);
    if (!empty($d['plaetze_max'])) $teile[] = '👥 max. ' . (int) $d['plaetze_max'] . ' Teilnehmer';
    echo '<div class="nahtlos-ws-info">';
    if ($teile) echo '<div>' . implode(' · ', $teile) . '</div>';
    echo '<div>🧶 ' . (!empty($d['material_inklusive']) ? 'Material inklusive' : 'Material nicht inklusive') . '</div>';
    if (!empty($d['mitbringen'])) echo '<div>🎒 Bitte mitbringen: ' . esc_html($d['mitbringen']) . '</div>';
    echo '</div>';
}, 15);

// Je Platz ein Name – Felder wachsen mit der Menge (JS unten)
add_action('woocommerce_before_add_to_cart_button', function () {
    global $product;
    if (!nahtlos_ws_daten($product)) return;
    $alt = isset($_POST['nahtlos_teilnehmer']) && is_array($_POST['nahtlos_teilnehmer'])
        ? array_map('sanitize_text_field', wp_unslash($_POST['nahtlos_teilnehmer'])) : [];
    echo '<div class="nahtlos-ws-namen" data-alt="' . esc_attr(wp_json_encode(array_values($alt))) . '">'
       . '<div class="nahtlos-ws-namen-titel">Wer nimmt teil?</div><div class="nahtlos-ws-namen-felder"></div></div>';
});

add_action('woocommerce_after_add_to_cart_button', function () {
    global $product;
    $d = nahtlos_ws_daten($product);
    if (!$d) return;
    // Stornoregel des Workshops (ERP, Migration 278) – vor der Bestellung sichtbar
    if (!empty($d['storno'])) echo '<p class="nahtlos-ws-fagg">↩ ' . esc_html($d['storno']) . '</p>';
    echo '<p class="nahtlos-ws-fagg">ℹ️ ' . esc_html(nahtlos_ws_fagg_text()) . '</p>';
});

// Ort/Hinweis je Termin unter der Terminauswahl; vorbei/geschlossen gar nicht anbieten
add_filter('woocommerce_available_variation', function ($daten, $produkt, $variation) {
    $t = nahtlos_ws_termin($variation);
    if (!$t) return $daten;
    $zeilen = [];
    if (!empty($t['ort']['name'])) {
        $zeilen[] = '📍 ' . esc_html($t['ort']['name']) . (!empty($t['ort']['adresse']) ? ', ' . esc_html($t['ort']['adresse']) : '');
    }
    if (!empty($t['ort']['hinweis'])) $zeilen[] = esc_html($t['ort']['hinweis']);
    if (!empty($t['hinweis'])) $zeilen[] = esc_html($t['hinweis']);
    // eigene Stornoregel nur für diesen Termin (die des Workshops steht schon unter dem Knopf)
    $vater = nahtlos_ws_daten($produkt);
    if (!empty($t['storno']) && $t['storno'] !== ($vater['storno'] ?? '')) $zeilen[] = '↩ Für diesen Termin: ' . esc_html($t['storno']);
    if (!empty($t['schluss']) && strtotime($t['schluss']) > time()) {
        $zeilen[] = 'Anmeldeschluss: ' . esc_html(wp_date('D d.m.Y, H:i', strtotime($t['schluss']))) . ' Uhr';
    }
    if ($zeilen) $daten['variation_description'] = '<p class="nahtlos-ws-termin">' . implode('<br>', $zeilen) . '</p>' . ($daten['variation_description'] ?? '');
    return $daten;
}, 10, 3);

add_filter('woocommerce_variation_is_active', function ($aktiv, $variation) {
    $t = nahtlos_ws_termin($variation);
    // Buchungsschluss vorbei (z. B. gecachte Seite, bevor das ERP Bestand 0 geschickt hat)
    if ($t && !empty($t['schluss']) && strtotime($t['schluss']) <= time()) return false;
    return $aktiv;
}, 10, 2);

add_filter('woocommerce_get_availability_text', function ($text, $produkt) {
    if (!nahtlos_ws_termin($produkt)) return $text;
    $frei = (int) $produkt->get_stock_quantity();
    if (!$produkt->is_in_stock() || $frei <= 0) return 'ausgebucht';
    return $frei === 1 ? 'noch 1 Platz frei' : 'noch ' . $frei . ' Plätze frei';
}, 20, 2);

// ── Warenkorb ────────────────────────────────────────────────────────────────

add_filter('woocommerce_add_to_cart_validation', function ($ok, $produktId, $menge) {
    if (!$ok || !nahtlos_ws_ist_workshop_id((int) $produktId)) return $ok;
    $namen = isset($_POST['nahtlos_teilnehmer']) && is_array($_POST['nahtlos_teilnehmer'])
        ? array_map('sanitize_text_field', wp_unslash($_POST['nahtlos_teilnehmer'])) : [];
    $namen = array_values(array_filter(array_map('trim', $namen), fn($n) => $n !== ''));
    if (count($namen) < (int) $menge) {
        wc_add_notice('Bitte für jeden Platz den Namen der Person eintragen, die teilnimmt.', 'error');
        return false;
    }
    return $ok;
}, 10, 3);

add_filter('woocommerce_add_cart_item_data', function ($daten, $produktId) {
    if (!nahtlos_ws_ist_workshop_id((int) $produktId) || empty($_POST['nahtlos_teilnehmer'])) return $daten;
    $namen = array_map('sanitize_text_field', wp_unslash((array) $_POST['nahtlos_teilnehmer']));
    $namen = array_values(array_filter(array_map(fn($n) => mb_substr(trim($n), 0, 150), $namen), fn($n) => $n !== ''));
    $daten['nahtlos_teilnehmer'] = $namen;
    $daten['nahtlos_ws_key'] = md5(wp_json_encode($namen) . microtime());   // eigene Zeile je Anmeldung
    return $daten;
}, 10, 2);

add_filter('woocommerce_get_item_data', function ($zeilen, $item) {
    if (!empty($item['nahtlos_teilnehmer'])) {
        $zeilen[] = ['name' => 'Teilnehmer', 'value' => esc_html(implode(', ', $item['nahtlos_teilnehmer']))];
    }
    return $zeilen;
}, 10, 2);

// Menge im Warenkorb fest – sonst passen Namen und Plätze nicht mehr zusammen
add_filter('woocommerce_cart_item_quantity', function ($html, $key, $item) {
    if (empty($item['nahtlos_teilnehmer'])) return $html;
    return '<span class="nahtlos-ws-menge">' . (int) $item['quantity'] . '</span>'
         . '<input type="hidden" name="cart[' . esc_attr($key) . '][qty]" value="' . (int) $item['quantity'] . '">';
}, 10, 3);

add_action('woocommerce_checkout_create_order_line_item', function ($item, $key, $werte) {
    if (empty($werte['nahtlos_teilnehmer'])) return;
    $item->add_meta_data('Teilnehmer', implode(', ', $werte['nahtlos_teilnehmer']), true);
    $item->add_meta_data('_nahtlos_teilnehmer', wp_json_encode(array_values($werte['nahtlos_teilnehmer'])), true);
    $t = nahtlos_ws_termin($item->get_product());
    if ($t && !empty($t['ort']['name'])) $item->add_meta_data('Ort', $t['ort']['name'] . (!empty($t['ort']['adresse']) ? ', ' . $t['ort']['adresse'] : ''), true);
}, 10, 3);

// ── Checkout: Pflicht-Häkchen „kein Rücktrittsrecht“ ─────────────────────────

function nahtlos_ws_im_warenkorb(): bool
{
    if (!function_exists('WC') || !WC()->cart) return false;
    foreach (WC()->cart->get_cart() as $item) {
        if (nahtlos_ws_ist_workshop_id((int) $item['product_id'])) return true;
    }
    return false;
}

// Mit Germanized (alle Shops): als dessen Pflicht-Checkbox – erscheint in der klassischen UND der Block-Kasse,
// Germanized prüft das Häkchen selbst. Sichtbar nur, wenn ein Workshop im Warenkorb liegt (bzw. in der Bestellung).
add_action('woocommerce_gzd_register_legal_checkboxes', function () {
    wc_gzd_register_legal_checkbox('nahtlos_workshop', [
        'html_id'              => 'nahtlos_ws_fagg',
        'html_name'            => 'nahtlos_ws_fagg',
        'html_wrapper_classes' => ['legal'],
        'label'                => nahtlos_ws_fagg_text(),
        'error_message'        => 'Bitte bestätige den Hinweis zum Rücktrittsrecht bei Workshops.',
        'is_mandatory'         => true,
        'is_enabled'           => true,
        'is_shown'             => false,
        'priority'             => 3,
        'admin_name'           => 'Workshops (NAHTLOS)',
        'admin_desc'           => 'Kein Rücktrittsrecht bei Workshops mit festem Termin – nur sichtbar, wenn ein Workshop im Warenkorb liegt.',
        'locations'            => ['checkout', 'pay_for_order'],
        'supporting_locations' => ['checkout', 'pay_for_order'],
    ]);
});
foreach (['checkout', 'pay_for_order'] as $nahtlosOrt) {
    add_filter("woocommerce_gzd_checkbox_show_conditionally_{$nahtlosOrt}_args", function ($args, $checkbox, $id, $manager, $kontext) {
        if ($id !== 'nahtlos_workshop') return $args;
        if ($kontext === 'order') {
            $args['is_shown'] = false;
            $orderId = absint(get_query_var('order-pay'));
            if ($orderId && ($order = wc_get_order($orderId))) {
                foreach ($order->get_items() as $i) {
                    if (nahtlos_ws_ist_workshop_id((int) $i->get_product_id())) { $args['is_shown'] = true; break; }
                }
            }
        } else {
            $args['is_shown'] = nahtlos_ws_im_warenkorb();
        }
        return $args;
    }, 10, 5);
}
// Block-Kasse: Bestätigung an der Bestellung vermerken (Germanized hat das Häkchen zu dem Zeitpunkt schon geprüft)
add_action('woocommerce_store_api_checkout_order_processed', function ($order) {
    if (!function_exists('wc_gzd_register_legal_checkbox')) return;
    foreach ($order->get_items() as $i) {
        if (nahtlos_ws_ist_workshop_id((int) $i->get_product_id())) {
            $order->update_meta_data('_nahtlos_ws_fagg', current_time('mysql') . ' – ' . nahtlos_ws_fagg_text());
            $order->save();
            return;
        }
    }
});

// Ohne Germanized: eigene Checkbox (nur klassische Kasse)
add_action('woocommerce_review_order_before_submit', function () {
    if (function_exists('wc_gzd_register_legal_checkbox') || !nahtlos_ws_im_warenkorb()) return;
    echo '<p class="form-row validate-required nahtlos-ws-fagg-check"><label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">'
       . '<input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" name="nahtlos_ws_fagg" value="1"> '
       . '<span>' . esc_html(nahtlos_ws_fagg_text()) . ' <abbr class="required" title="erforderlich">*</abbr></span></label></p>';
});

add_action('woocommerce_checkout_process', function () {
    if (!function_exists('wc_gzd_register_legal_checkbox') && nahtlos_ws_im_warenkorb() && empty($_POST['nahtlos_ws_fagg'])) {
        wc_add_notice('Bitte bestätige den Hinweis zum Rücktrittsrecht bei Workshops.', 'error');
    }
});

add_action('woocommerce_checkout_create_order', function ($order) {
    if (!empty($_POST['nahtlos_ws_fagg'])) {
        $order->update_meta_data('_nahtlos_ws_fagg', current_time('mysql') . ' – ' . nahtlos_ws_fagg_text());
    }
});

// ── Aussehen + Namensfelder (JS) ─────────────────────────────────────────────

add_action('wp_footer', function () {
    if (!is_product()) return;
    global $product;
    if (!nahtlos_ws_daten($product)) return;
    ?>
    <style>
        .nahtlos-ws-info{margin:6px 0 14px;font-size:.95em;line-height:1.7}
        .nahtlos-ws-namen{margin:10px 0 14px;width:100%}
        .nahtlos-ws-namen-titel{font-weight:600;margin-bottom:6px}
        .nahtlos-ws-namen label{display:block;font-size:.85em;margin:6px 0 2px;opacity:.8}
        .nahtlos-ws-namen input{width:100%;max-width:360px}
        .nahtlos-ws-fagg{font-size:.85em;opacity:.85;margin-top:10px;clear:both}
        .nahtlos-ws-termin{margin:6px 0;font-size:.9em}
        /* 1.13.0 (Shop-Test 2026-12-08): Workshops werden nicht verschickt → Germanized-„zzgl. Versandkosten“ weg
           (das variable Hauptprodukt kann in Woo nicht „virtuell“ sein). PayPal-Express auf der Produktseite weg:
           er legt am eigenen Formular vorbei in den Warenkorb (ohne Teilnehmernamen) – in der Kasse bleibt PayPal. */
        .single-product .shipping-costs-info{display:none!important}
        .single-product .ppc-button-wrapper,.single-product [id^="ppc-button-ppcp-gateway"],.single-product .ppcp-messages{display:none!important}
    </style>
    <script>
    (function () {
        var box = document.querySelector('.nahtlos-ws-namen');
        if (!box) return;
        var form = box.closest('form');
        var qty = form ? form.querySelector('input.qty') : null;
        var felder = box.querySelector('.nahtlos-ws-namen-felder');
        var werte = [];
        try { werte = JSON.parse(box.dataset.alt || '[]'); } catch (e) {}
        function zeichnen() {
            felder.querySelectorAll('input').forEach(function (i, n) { werte[n] = i.value; });
            var anzahl = Math.max(1, parseInt(qty ? qty.value : '1', 10) || 1);
            felder.innerHTML = '';
            for (var n = 0; n < anzahl; n++) {
                var l = document.createElement('label');
                l.textContent = 'Teilnehmer ' + (n + 1);
                var i = document.createElement('input');
                i.type = 'text'; i.name = 'nahtlos_teilnehmer[]'; i.required = true; i.maxLength = 150;
                i.placeholder = 'Vor- und Nachname'; i.autocomplete = n === 0 ? 'name' : 'off';
                i.value = werte[n] || '';
                l.appendChild(i);
                felder.appendChild(l);
            }
        }
        if (qty) { qty.addEventListener('input', zeichnen); qty.addEventListener('change', zeichnen); }
        document.addEventListener('click', function (e) {   // +/- Knöpfe mancher Themes
            if (e.target.closest && e.target.closest('.plus, .minus, .quantity-button')) setTimeout(zeichnen, 0);
        });
        zeichnen();
    })();
    </script>
    <?php
});
