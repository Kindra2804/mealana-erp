<?php
/**
 * NAHTLOS Connector — Workshop-Kalender (ab 1.14.0)
 *
 * Shortcode [nahtlos_workshop_kalender] – Monatsansicht am Computer, Liste „Nächste Termine“ am Handy
 * (Entwurf shop/entwuerfe/workshop_kalender.svg). Klick → Produktseite mit vorgewähltem Termin.
 *
 * Optionen:
 *   filter="1"      Filter-Knöpfe nach Produktkategorie der Workshops (erscheinen erst ab 2 Kategorien)
 *   suche="0"       Suchfeld ausblenden (Standard: an; fehlertolerant über Titel, Kurzbeschreibung, Kategorien, Schlagwörter)
 *   ansicht="liste" immer als Liste (Standard: Monat am Computer, Liste am Handy, umschaltbar)
 *   monate="6"      wie weit in die Zukunft (1–24)
 *   versteckte="1"  auch Workshops mit Sichtbarkeit „versteckt“ (nur zum Testen)
 *
 * Daten: kommen NICHT ins Seiten-HTML (WP Super Cache würde alte Platzzahlen ausliefern), sondern per
 * REST GET nahtlos/v1/workshop/kalender – aus den Variationen mit Meta `_nahtlos_termin` (vom ERP)
 * und dem aktuellen Woo-Bestand (= freie Plätze, 0 nach Anmeldeschluss).
 */
if (!defined('ABSPATH')) exit;

const NAHTLOS_KAL_WENIGE = 2;   // ab so wenigen freien Plätzen: „nur noch x Plätze“

add_shortcode('nahtlos_workshop_kalender', function ($atts) {
    $a = shortcode_atts(['filter' => '0', 'suche' => '1', 'ansicht' => '', 'monate' => '6', 'versteckte' => '0'], $atts, 'nahtlos_workshop_kalender');
    $haupt = dirname(__DIR__) . '/nahtlos-connector.php';
    wp_enqueue_style('nahtlos-ws-kalender', plugins_url('assets/workshop-kalender.css', $haupt), [], NAHTLOS_VERSION);
    wp_enqueue_script('nahtlos-ws-kalender', plugins_url('assets/workshop-kalender.js', $haupt), [], NAHTLOS_VERSION, true);
    $url = add_query_arg([
        'monate'     => max(1, min(24, (int) $a['monate'])),
        'versteckte' => $a['versteckte'] === '1' ? 1 : 0,
    ], rest_url('nahtlos/v1/workshop/kalender'));
    return '<div class="nahtlos-kal" data-url="' . esc_url($url) . '" data-filter="' . ($a['filter'] === '1' ? '1' : '0') . '"'
         . ' data-suche="' . ($a['suche'] === '0' ? '0' : '1') . '"'
         . ' data-ansicht="' . esc_attr($a['ansicht'] === 'liste' ? 'liste' : '') . '">'
         . '<p class="nahtlos-kal-laden">Termine werden geladen …</p>'
         . '<noscript>Bitte JavaScript einschalten, um die Termine zu sehen.</noscript></div>';
});

add_action('rest_api_init', function () {
    register_rest_route('nahtlos/v1', '/workshop/kalender', [
        'methods'             => 'GET',
        'permission_callback' => '__return_true',   // öffentlich wie die Produktseiten selbst
        'callback'            => function (WP_REST_Request $r) {
            $monate     = max(1, min(24, (int) ($r->get_param('monate') ?: 6)));
            $versteckte = (int) $r->get_param('versteckte') === 1;
            $schluessel = 'nahtlos_ws_kal_' . $monate . '_' . (int) $versteckte;
            $daten = get_transient($schluessel);
            if ($daten === false) {
                $daten = nahtlos_kal_daten($monate, $versteckte);
                set_transient($schluessel, $daten, 60);   // 1 Minute: Bestellungen sind schnell sichtbar
            }
            $antwort = new WP_REST_Response($daten);
            $antwort->header('Cache-Control', 'public, max-age=60');
            return $antwort;
        },
    ]);
});

/** Alle künftigen (und die vergangenen dieses Monats) Termine der Workshop-Produkte */
function nahtlos_kal_daten(int $monate, bool $versteckte): array
{
    $tz      = wp_timezone();
    $jetzt   = new DateTimeImmutable('now', $tz);
    $von     = $jetzt->modify('first day of this month')->setTime(0, 0);
    $bis     = $jetzt->modify('first day of this month')->modify("+$monate months")->setTime(0, 0);
    $tage    = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
    $termine = [];
    $kats    = [];

    $ids = get_posts([
        'post_type' => 'product', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids',
        'meta_query' => [['key' => '_nahtlos_workshop', 'compare' => 'EXISTS']],
    ]);
    foreach ($ids as $pid) {
        $p = wc_get_product($pid);
        if (!$p || !$p->is_type('variable')) continue;
        if (!$versteckte && $p->get_catalog_visibility() === 'hidden') continue;
        $ws = json_decode((string) get_post_meta($pid, '_nahtlos_workshop', true), true) ?: [];

        $katIds = [];
        $such   = [$p->get_name(), wp_strip_all_tags($p->get_short_description())];
        foreach (wp_get_post_terms($pid, 'product_cat') as $t) {
            if ($t->slug === 'uncategorized' || (int) $t->term_id === (int) get_option('default_product_cat')) continue;
            $katIds[] = (int) $t->term_id;
            $kats[(int) $t->term_id] = $t->name;
            $such[] = $t->name;
        }
        foreach (wp_get_post_terms($pid, 'product_tag') as $t) $such[] = $t->name;   // Schlagwörter = zusätzliche Suchbegriffe
        $suchText = mb_substr(trim(preg_replace('/\s+/u', ' ', html_entity_decode(implode(' ', $such), ENT_QUOTES, 'UTF-8'))), 0, 600);

        foreach ($p->get_children() as $vid) {
            $v = wc_get_product($vid);
            if (!$v || $v->get_status() !== 'publish') continue;
            $t = nahtlos_ws_termin($v);
            if (!$t || empty($t['teile'])) continue;

            $teile = [];
            foreach ($t['teile'] as $teil) {
                try {
                    $b = (new DateTimeImmutable($teil['beginn']))->setTimezone($tz);
                    $e = (new DateTimeImmutable($teil['ende']))->setTimezone($tz);
                } catch (Exception $ex) { continue; }
                $teile[] = ['datum' => $b->format('Y-m-d'), 'wt' => $tage[(int) $b->format('w')],
                            'von' => $b->format('H:i'), 'bis' => $e->format('H:i'), 'ts' => $b->getTimestamp()];
            }
            if (!$teile) continue;
            usort($teile, fn($x, $y) => $x['ts'] <=> $y['ts']);
            $erster = new DateTimeImmutable('@' . $teile[0]['ts']);
            if ($erster < $von || $erster >= $bis) continue;

            // Status: vorbei / Anmeldung geschlossen / ausgebucht / wenige / frei
            $schluss = !empty($t['schluss']) ? new DateTimeImmutable($t['schluss']) : $erster;
            $frei    = $v->managing_stock() ? max(0, (int) $v->get_stock_quantity()) : (int) ($t['frei'] ?? 0);
            if ($erster <= $jetzt)       $status = 'vorbei';
            elseif ($schluss <= $jetzt)  $status = 'geschlossen';
            elseif ($frei <= 0)          $status = 'voll';
            elseif ($frei <= NAHTLOS_KAL_WENIGE) $status = 'wenige';
            else                         $status = 'frei';

            $url = add_query_arg(array_map('rawurlencode', $v->get_variation_attributes()), $p->get_permalink());
            $ort = $t['ort'] ?? ($ws['ort'] ?? null);
            $termine[] = [
                'id'       => $vid,
                'titel'    => html_entity_decode($p->get_name(), ENT_QUOTES, 'UTF-8'),
                'url'      => $url,
                'preis'    => html_entity_decode(wp_strip_all_tags(wc_price(wc_get_price_to_display($v))), ENT_QUOTES, 'UTF-8'),
                'teile'    => array_map(fn($x) => array_diff_key($x, ['ts' => 1]), $teile),
                'ort'      => $ort ? trim(($ort['name'] ?? '') . (!empty($ort['adresse']) ? ', ' . $ort['adresse'] : '')) : '',
                'material' => !empty($ws['material_inklusive']),
                'frei'     => $frei,
                'status'   => $status,
                'kat'      => $katIds,
                'such'     => $suchText,
                'sort'     => $teile[0]['ts'],
            ];
        }
    }
    usort($termine, fn($x, $y) => $x['sort'] <=> $y['sort']);
    asort($kats, SORT_NATURAL | SORT_FLAG_CASE);
    return [
        'heute'      => $jetzt->format('Y-m-d'),
        'wenige'     => NAHTLOS_KAL_WENIGE,
        'kategorien' => array_map(fn($id, $n) => ['id' => $id, 'name' => html_entity_decode($n, ENT_QUOTES, 'UTF-8')], array_keys($kats), $kats),
        'termine'    => array_map(fn($x) => array_diff_key($x, ['sort' => 1]), $termine),
    ];
}

// Neue Bestellung / Bestandsänderung → Kalender sofort neu rechnen
foreach (['woocommerce_variation_set_stock', 'woocommerce_product_set_stock', 'woocommerce_update_product_variation'] as $nahtlosHook) {
    add_action($nahtlosHook, function () {
        global $wpdb;
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_nahtlos\\_ws\\_kal\\_%' OR option_name LIKE '\\_transient\\_timeout\\_nahtlos\\_ws\\_kal\\_%'");
    });
}
