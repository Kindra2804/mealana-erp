<?php
/**
 * Produktbilder in den Übersichten immer ganz zeigen (1.15.4, Jacky 2026-12-17).
 *
 * Vorher: Blocksy zeigt die Produktkarten im Format 4:3 mit object-fit: cover → bei unseren
 * quadratischen Bildern fehlte oben und unten ein Stück. Dazu schneidet WooCommerce die
 * Vorschaubilder (woocommerce_thumbnail) auf 1:1 zu → bei Hoch-/Querformat (~37 % der
 * ERP-Bilder) fehlte zusätzlich der Rand.
 *
 * Jetzt:
 *  - einmalig Vorschaubilder auf „ungeschnitten“ (dieselbe Einstellung wie im Customizer unter
 *    WooCommerce → Produktbilder). Woo erzeugt die Bilder im Hintergrund neu und – falls noch
 *    nicht geschehen – beim ersten Aufruf (WC_Regenerate_Images::maybe_resize_image).
 *  - Karten-Bild quadratisch, ganzes Bild auf Weiß (contain) → gleichmäßiges Raster.
 * Die Produktseite (großes Bild, Galerie, Zoom) bleibt unverändert. Eigene Kacheln/Slider des
 * Connectors sind keine Produktlisten und bleiben wie sie sind.
 */

defined('ABSPATH') || exit;

const NAHTLOS_BILDER_UNGESCHNITTEN = 'nahtlos_bilder_ungeschnitten';

// Einmal je Shop umstellen (nach dem Update des Connectors). Wer es danach im Customizer
// zurückstellt, wird nicht überstimmt.
add_action('init', function () {
    if (get_option(NAHTLOS_BILDER_UNGESCHNITTEN) === '1' || !class_exists('WooCommerce')) return;
    update_option('woocommerce_thumbnail_cropping', 'uncropped');
    update_option(NAHTLOS_BILDER_UNGESCHNITTEN, '1');
    if (class_exists('WC_Regenerate_Images') && method_exists('WC_Regenerate_Images', 'maybe_regenerate_images')) {
        WC_Regenerate_Images::maybe_regenerate_images();   // Hintergrund-Neuerzeugung, wie nach dem Customizer
    }
}, 20);

add_action('wp_enqueue_scripts', function () {
    // Blocksy-Karten ([data-products] .ct-media-container), klassische Woo-Listen, Woo-Blöcke.
    // !important: Blocksy setzt das Seitenverhältnis als style-Attribut direkt am Bild.
    $css = '
ul.products li.product .ct-media-container img,
ul.products li.product img.wp-post-image,
[data-products] .ct-media-container img,
.wc-block-grid__product-image img,
.wc-block-components-product-image img {
    aspect-ratio: 1 / 1 !important;
    object-fit: contain !important;
    width: 100% !important;
    height: auto !important;
    background: #fff;
}';
    wp_register_style('nahtlos-bilder-uebersicht', false, [], NAHTLOS_VERSION);
    wp_enqueue_style('nahtlos-bilder-uebersicht');
    wp_add_inline_style('nahtlos-bilder-uebersicht', $css);
});
