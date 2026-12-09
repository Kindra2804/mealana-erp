<?php
/**
 * Lieferzeiten für Germanized (1.15.1, ERP-Migration 282, Jacky 2026-12-09).
 *
 * Das ERP berechnet je Artikel die voraussichtliche Lieferzeit (lagernd „2–4 Werktage“, sonst Lieferant +
 * Bearbeitungszeit / Standard / manuell) und setzt sie über die Woo-REST-API als Germanized-Lieferzeit.
 * Germanized nimmt dort aber nur die ID (oder den Slug) eines Begriffs der Taxonomie product_delivery_time –
 * mit einem unbekannten Slug legt es einen Begriff mit dem Slug als Namen an („ca-24-werktage“), und die
 * Taxonomie hat keine eigene REST-Route. Darum: POST nahtlos/v1/lieferzeiten {namen: [...]} legt fehlende
 * Begriffe mit dem richtigen Namen an und liefert {name: id}.
 *
 * Gleichzeitig wird „Lieferzeit ausblenden, falls nicht auf Lager“ eingeschaltet: ausverkaufte Artikel
 * (ohne Überverkauf) behalten im Shop die Nachbestell-Lieferzeit, die soll dann nicht sichtbar sein.
 * Lieferrückstand (= wird nachbestellt) zeigt die Lieferzeit weiter an.
 */

defined('ABSPATH') || exit;

add_action('rest_api_init', function () {
    register_rest_route('nahtlos/v1', '/lieferzeiten', [
        'methods'             => 'POST',
        'permission_callback' => fn() => current_user_can('manage_woocommerce'),
        'callback'            => 'nahtlos_lieferzeiten_anlegen',
    ]);
});

function nahtlos_lieferzeiten_anlegen(WP_REST_Request $r)
{
    if (!taxonomy_exists('product_delivery_time')) {
        return new WP_Error('nahtlos_kein_germanized', 'Germanized ist nicht aktiv (keine Lieferzeiten).', ['status' => 409]);
    }
    $ids = [];
    foreach ((array)($r->get_json_params()['namen'] ?? []) as $name) {
        $name = trim(wp_strip_all_tags((string)$name));
        if ($name === '' || mb_strlen($name) > 100) continue;
        $term = get_term_by('name', $name, 'product_delivery_time');
        if (!$term) {
            $neu = wp_insert_term($name, 'product_delivery_time');
            if (is_wp_error($neu)) {
                // gleicher Slug mit anderem Namen (z. B. „2-4 Werktage“ vs. „2–4 Werktage“) → vorhandenen nehmen
                $tid = $neu->get_error_data('term_exists');
                if (!$tid) continue;
                $ids[$name] = (int)$tid;
                continue;
            }
            $ids[$name] = (int)$neu['term_id'];
        } else {
            $ids[$name] = (int)$term->term_id;
        }
    }
    if (get_option('woocommerce_gzd_delivery_time_disable_not_in_stock') !== 'yes') {
        update_option('woocommerce_gzd_delivery_time_disable_not_in_stock', 'yes');
    }
    return ['ids' => $ids];
}
