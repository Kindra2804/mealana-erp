<?php
/**
 * „Dieser Artikel ist derzeit nicht erhältlich“ statt Fehlerseite (1.15.4, Jacky 2026-12-17).
 *
 * Nimmt Babsi einen Artikel im ERP aus dem Shop-Kanal, setzt der Abgleich das Produkt auf
 * Entwurf (ShopSyncService, „kürzlich deaktiviert“) → seine Adresse gibt eine 404. Alte Links
 * (Google, geteilte Links, Lesezeichen) landen dann auf „Seite nicht gefunden“.
 *
 * Jetzt: Gibt es zur angefragten Produktadresse ein Produkt als Entwurf / ausstehend / privat,
 * zeigt der Shop Bild + Name mit dem Hinweis und darunter Artikel aus derselben Kategorie.
 * Der Statuscode bleibt 404 (für Google: Seite gibt es gerade nicht), die Kundin sieht aber
 * keine Fehlerseite. Kommt der Artikel zurück in den Kanal, ist die normale Seite wieder da.
 * Gelöschte Produkte (gibt es gar nicht mehr) bekommen weiter die normale 404.
 */

defined('ABSPATH') || exit;

add_action('template_redirect', function () {
    if (!is_404() || !function_exists('wc_get_product')) return;

    $slug = get_query_var('product');
    if (!$slug && get_query_var('post_type') === 'product') $slug = get_query_var('name');
    if (!$slug || !is_string($slug)) return;

    $treffer = get_posts([
        'post_type'        => 'product',
        'name'             => sanitize_title($slug),
        'post_status'      => ['draft', 'pending', 'private'],
        'numberposts'      => 1,
        'suppress_filters' => true,
    ]);
    if (!$treffer) return;
    $produkt = wc_get_product($treffer[0]->ID);
    if (!$produkt) return;

    // Unterste Kategorie des Produkts für „ähnliche Artikel“
    $kategorie = null;
    foreach (wc_get_product_term_ids($produkt->get_id(), 'product_cat') as $tid) {
        $t = get_term($tid, 'product_cat');
        if (!$t || is_wp_error($t) || $t->count < 1) continue;
        if (!$kategorie || count(get_ancestors($t->term_id, 'product_cat')) > count(get_ancestors($kategorie->term_id, 'product_cat'))) {
            $kategorie = $t;
        }
    }

    if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);   // WP Super Cache: nicht einfrieren
    status_header(404);
    nocache_headers();
    add_filter('wp_robots', fn($r) => array_merge($r, ['noindex' => true, 'follow' => true]));
    add_filter('document_title_parts', function ($teile) use ($produkt) {
        $teile['title'] = $produkt->get_name() . ' – derzeit nicht erhältlich';
        return $teile;
    });

    get_header();
    ?>
    <main id="main" class="site-main">
      <div class="ct-container" style="padding:50px 0 70px">
        <div class="nahtlos-nicht-erhaeltlich" style="display:flex;gap:32px;align-items:center;flex-wrap:wrap;margin-bottom:40px">
          <div style="width:220px;max-width:100%;opacity:.75">
            <?php echo $produkt->get_image('woocommerce_thumbnail', ['style' => 'width:100%;height:auto;aspect-ratio:1/1;object-fit:contain;background:#fff;border-radius:8px']); ?>
          </div>
          <div style="flex:1;min-width:260px">
            <h1 style="margin:0 0 10px"><?php echo esc_html($produkt->get_name()); ?></h1>
            <p style="font-size:1.15em;margin:0 0 18px">Dieser Artikel ist derzeit nicht erhältlich.</p>
            <p style="margin:0">
              <?php if ($kategorie): ?>
                <a class="button" href="<?php echo esc_url(get_term_link($kategorie)); ?>">Mehr aus „<?php echo esc_html($kategorie->name); ?>“</a>
              <?php endif; ?>
              <a class="button" style="margin-left:8px" href="<?php echo esc_url(wc_get_page_permalink('shop')); ?>">Zum Shop</a>
            </p>
          </div>
        </div>
        <?php if ($kategorie): ?>
          <h2 style="font-size:1.3em;margin-bottom:16px">Ähnliche Artikel</h2>
          <?php echo do_shortcode('[products category="' . esc_attr($kategorie->slug) . '" limit="4" columns="4" orderby="popularity"]'); ?>
        <?php endif; ?>
      </div>
    </main>
    <?php
    get_footer();
    exit;
}, 5);
