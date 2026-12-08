<?php
/**
 * NAHTLOS Connector — Workshops: Zahlungsart „Bezahlung vor Ort“ (ab 1.13.0, ERP-Schritt 3d)
 *
 * - Eigene Woo-Zahlungsart `nahtlos_vor_ort`, nur sichtbar, wenn im Warenkorb AUSSCHLIESSLICH Workshops liegen
 *   (Garn & Co. werden ja verschickt – dort nie „vor Ort“) und jeder davon „vor Ort zahlen“ erlaubt
 *   (ERP: Vorgaben am Workshop, Standard erlaubt).
 * - Bestellung geht auf „In Wartestellung“ (on-hold): Plätze sind gebucht (Woo zieht den Bestand ab),
 *   im ERP kommt sie als „ausstehend“ mit Zahlungsart „bar“ an → Planung zeigt „zahlt vor Ort“,
 *   kein Mahnwesen (das mahnt nur Vorkasse). Bezahlt wird an der Kasse über „Auftrag laden“.
 * - Nur klassische Kasse (alle Shops, geprüft 2026-12-08); für die Block-Kasse bräuchte es eine JS-Anbindung.
 * - Ein-/ausschalten und Texte ändern: WooCommerce → Einstellungen → Zahlungen → „Bezahlung vor Ort (Workshops)“.
 */
if (!defined('ABSPATH')) exit;

/** Liegen im Warenkorb nur Workshops, die „vor Ort zahlen“ erlauben? (leer = nein) */
function nahtlos_vo_nur_workshops(): bool
{
    // Seite „Bestellung bezahlen“ (order-pay): Positionen der Bestellung prüfen
    $orderId = absint(get_query_var('order-pay'));
    if ($orderId && ($order = wc_get_order($orderId))) {
        $ids = array_map(fn($i) => (int) $i->get_product_id(), $order->get_items());
    } else {
        if (!function_exists('WC') || !WC()->cart || WC()->cart->is_empty()) return false;
        $ids = array_map(fn($i) => (int) $i['product_id'], WC()->cart->get_cart());
    }
    if (!$ids) return false;
    foreach ($ids as $id) {
        // Workshop UND am Workshop „vor Ort zahlen erlaubt“ (ERP: Vorgaben des Workshops, Meta _nahtlos_workshop)
        $d = json_decode((string) get_post_meta($id, '_nahtlos_workshop', true), true);
        if (!is_array($d) || empty($d['vor_ort_zahlen'])) return false;
    }
    return true;
}

add_action('plugins_loaded', function () {
    if (!class_exists('WC_Payment_Gateway')) return;

    class NAHTLOS_Gateway_Vor_Ort extends WC_Payment_Gateway
    {
        public string $anleitung = '';

        public function __construct()
        {
            $this->id                 = 'nahtlos_vor_ort';
            $this->method_title       = 'Bezahlung vor Ort (Workshops)';
            $this->method_description = 'Nur sichtbar, wenn ausschließlich Workshops im Warenkorb liegen. Die Bestellung bleibt „In Wartestellung“, bezahlt wird beim Workshop (NAHTLOS: Auftrag an der Kasse laden).';
            $this->has_fields         = false;
            $this->init_form_fields();
            $this->init_settings();
            $this->title       = $this->get_option('title');
            $this->description = $this->get_option('description');
            $this->anleitung   = (string) $this->get_option('anleitung');
            add_action('woocommerce_update_options_payment_gateways_' . $this->id, [$this, 'process_admin_options']);
            add_action('woocommerce_thankyou_' . $this->id, [$this, 'danke_seite']);
            add_action('woocommerce_email_before_order_table', [$this, 'mail_hinweis'], 10, 3);
        }

        public function init_form_fields()
        {
            $this->form_fields = [
                'enabled'     => ['title' => 'Aktiv', 'type' => 'checkbox', 'label' => 'Bezahlung vor Ort für Workshops anbieten', 'default' => 'yes'],
                'title'       => ['title' => 'Titel', 'type' => 'text', 'default' => 'Bezahlung vor Ort beim Workshop'],
                'description' => ['title' => 'Beschreibung', 'type' => 'textarea', 'default' => 'Du zahlst bar oder mit Karte direkt beim Workshop. Dein Platz ist mit der Bestellung fix reserviert.'],
                'anleitung'   => ['title' => 'Hinweis auf Dankeseite und in der Mail', 'type' => 'textarea', 'default' => 'Bitte bezahle den Workshop vor Ort – bar oder mit Karte.'],
            ];
        }

        public function is_available()
        {
            return parent::is_available() && nahtlos_vo_nur_workshops();
        }

        public function process_payment($orderId)
        {
            $order = wc_get_order($orderId);
            $order->update_status('on-hold', 'Bezahlung vor Ort beim Workshop.');   // nicht „processing“ = im ERP „bezahlt“
            wc_maybe_reduce_stock_levels($orderId);
            WC()->cart->empty_cart();
            return ['result' => 'success', 'redirect' => $this->get_return_url($order)];
        }

        public function danke_seite()
        {
            if ($this->anleitung) echo wp_kses_post(wpautop(wptexturize($this->anleitung)));
        }

        public function mail_hinweis($order, $anAdmin, $nurText = false)
        {
            if ($anAdmin || !$this->anleitung || $order->get_payment_method() !== $this->id || !$order->has_status('on-hold')) return;
            echo $nurText ? wp_kses_post(wptexturize($this->anleitung)) . PHP_EOL : wp_kses_post(wpautop(wptexturize($this->anleitung)));
        }
    }

    add_filter('woocommerce_payment_gateways', function ($gateways) {
        $gateways[] = 'NAHTLOS_Gateway_Vor_Ort';
        return $gateways;
    });
}, 20);
