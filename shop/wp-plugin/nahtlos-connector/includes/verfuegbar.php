<?php
/**
 * NAHTLOS Connector — „Benachrichtigen, wenn wieder verfügbar“ (ab 1.10.0, ERP-Migration 267)
 *
 * Shop-Seite:
 *  - Ist ein Artikel/eine Farbe nicht vorrätig UND kein Überverkauf erlaubt (das ERP schickt dann
 *    backorders = no), hängt unter „Nicht vorrätig“ ein kleines Formular: E-Mail + Pflicht-Häkchen.
 *    Auslaufgarn sieht man hier nie — das deaktiviert das ERP bei Bestand 0, es verschwindet aus dem Shop.
 *  - Funktioniert auch für Varianten: Woo baut die Verfügbarkeits-Anzeige je Farbe über denselben
 *    Filter (woocommerce_get_stock_html) und tauscht sie per JavaScript aus → Absenden per Delegation.
 *  - Absenden per fetch an POST /wp-json/nahtlos/v1/verfuegbar/anmelden (öffentlich, ohne Nonce —
 *    WP Super Cache liefert sonst veraltete Nonces aus; Schutz: Honeypot + Limit je IP).
 *    SKU und Link ermittelt der Server aus der Produkt-ID, nie aus dem Browser.
 *
 * ERP-Seite (Application-Password, manage_woocommerce):
 *  - GET  /verfuegbar/wuensche           → offene Anmeldungen (das ERP holt sie im Shop-Sync alle 15 min)
 *  - POST /verfuegbar/wuensche/erledigt  → {ids:[…]} löscht sie hier. Die Daten liegen danach nur im ERP,
 *    das auch die (gebündelte) Mail verschickt.
 */
if (!defined('ABSPATH')) exit;

const NAHTLOS_VW_DB_VERSION = '1';

function nahtlos_vw_tabelle(): string
{
    global $wpdb;
    return $wpdb->prefix . 'nahtlos_verfuegbar';
}

// Tabelle beim ersten Aufruf nach dem Update anlegen (kein Aktivierungs-Hook nötig: Plugin wird per ZIP ersetzt)
add_action('plugins_loaded', function () {
    if (get_option('nahtlos_vw_db_version') === NAHTLOS_VW_DB_VERSION) return;
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta('CREATE TABLE ' . nahtlos_vw_tabelle() . ' (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        email VARCHAR(200) NOT NULL,
        produkt_id BIGINT UNSIGNED NOT NULL,
        sku VARCHAR(100) NOT NULL,
        url VARCHAR(500) NOT NULL,
        zustimmung VARCHAR(500) NOT NULL,
        zeit DATETIME NOT NULL,
        PRIMARY KEY  (id),
        KEY produkt_email (produkt_id, email)
    ) ' . $wpdb->get_charset_collate() . ';');
    update_option('nahtlos_vw_db_version', NAHTLOS_VW_DB_VERSION, false);
});

/** Darf man sich für dieses Produkt/diese Variante eintragen? */
function nahtlos_vw_moeglich($produkt): bool
{
    if (!$produkt instanceof WC_Product) return false;
    if ($produkt->is_type('variable') || $produkt->is_type('grouped') || $produkt->is_type('external')) return false;
    if ($produkt->is_in_stock() || $produkt->backorders_allowed()) return false;   // vorrätig oder Überverkauf
    if (function_exists('nahtlos_ws_daten') && nahtlos_ws_daten($produkt)) return false;   // Workshop: Warteliste kommt aus dem ERP (Schritt 3)
    return $produkt->get_sku() !== '';   // SKU = ERP-Artikelnummer, ohne kann das ERP nichts zuordnen
}

function nahtlos_vw_zustimmungstext(): string
{
    return 'Ja, ich möchte einmalig per E-Mail informiert werden, sobald dieser Artikel wieder verfügbar ist. '
         . 'Meine E-Mail-Adresse wird nur dafür verwendet.';
}

// ── Formular unter „Nicht vorrätig“ ─────────────────────────────────────────

add_filter('woocommerce_get_stock_html', function ($html, $produkt) {
    if (!is_product() && !wp_doing_ajax()) return $html;   // nur auf der Produktseite (Varianten kommen per AJAX/JSON)
    if (!nahtlos_vw_moeglich($produkt)) return $html;

    $id   = 'nvw-' . $produkt->get_id();
    $ds   = function_exists('get_privacy_policy_url') ? get_privacy_policy_url() : '';
    $text = nahtlos_vw_zustimmungstext();
    ob_start(); ?>
    <?php /* Bewusst KEIN <form>: bei Varianten setzt Woo diese Anzeige IN das Warenkorb-Formular ein,
             ein verschachteltes <form> wirft der Browser weg (1.10.0-Fehler). Darum div + eigener Knopf,
             Felder ohne name/required (sonst würden sie mit dem Warenkorb-Formular abgeschickt/blockieren). */ ?>
    <div class="nahtlos-vw" id="<?php echo esc_attr($id); ?>" data-produkt="<?php echo (int)$produkt->get_id(); ?>"
          data-ziel="<?php echo esc_url(rest_url('nahtlos/v1/verfuegbar/anmelden')); ?>">
        <div class="nvw-titel">🔔 Benachrichtige mich, wenn der Artikel wieder verfügbar ist</div>
        <div class="nvw-zeile">
            <input type="email" class="nvw-email" placeholder="E-Mail-Adresse" autocomplete="email" maxlength="200">
            <button type="button" class="button wp-element-button nvw-knopf">Benachrichtigen</button>
        </div>
        <div class="nvw-hp" aria-hidden="true"><input type="text" class="nvw-website" tabindex="-1" autocomplete="off"></div>
        <label class="nvw-ok"><input type="checkbox" class="nvw-zustimmung">
            <span><?php echo esc_html($text); ?><?php if ($ds): ?> Mehr in der <a href="<?php echo esc_url($ds); ?>" target="_blank">Datenschutzerklärung</a>.<?php endif; ?></span>
        </label>
        <div class="nvw-meldung" role="status"></div>
    </div>
    <?php
    return $html . ob_get_clean();
}, 20, 2);

// ── Ausverkaufte Farben erkennbar machen (1.10.2, Babsi) ────────────────────
// Seit „Nicht vorrätige ausblenden“ aus ist, sehen alle Farbfelder gleich aus. Darum liefert das Plugin je
// Variantenartikel eine kleine Liste (Attribute + ausverkauft ja/nein) mit; das Script unten streicht die Felder
// ausverkaufter Farben durch – anklickbar bleiben sie (dann erscheint der Benachrichtigen-Kasten).
// Eigene Liste statt data-product_variations, weil Woo die ab 30 Varianten nicht mehr mitschickt (viele Garne!).
add_action('woocommerce_after_variations_table', function () {
    global $product;
    if (!$product instanceof WC_Product || !$product->is_type('variable')) return;
    $liste = [];
    foreach ($product->get_children() as $kindId) {
        $v = wc_get_product($kindId);
        if (!$v || !$v->exists() || $v->get_status() !== 'publish') continue;
        $liste[] = ['a' => $v->get_variation_attributes(), 'aus' => !$v->is_in_stock() && !$v->backorders_allowed()];
    }
    if (!array_filter(array_column($liste, 'aus'))) return;   // nichts ausverkauft → nichts ausgeben
    echo '<script type="application/json" class="nahtlos-vw-aus">' . wp_json_encode($liste) . '</script>';
});

add_action('wp_enqueue_scripts', function () {
    if (!function_exists('is_product') || !is_product()) return;
    wp_register_style('nahtlos-vw', false, [], NAHTLOS_VERSION);
    wp_enqueue_style('nahtlos-vw');
    wp_add_inline_style('nahtlos-vw', '
        .nahtlos-vw { margin: 12px 0 18px; padding: 12px 14px; border: 1px solid rgba(0,0,0,.12); border-radius: 8px; background: rgba(0,0,0,.02); max-width: 520px; }
        .nahtlos-vw .nvw-titel { font-weight: 600; margin-bottom: 8px; }
        .nahtlos-vw .nvw-zeile { display: flex; gap: 8px; flex-wrap: wrap; }
        .nahtlos-vw input[type=email] { flex: 1 1 200px; padding: 8px 10px; }
        .nahtlos-vw .nvw-ok { display: flex; gap: 8px; align-items: flex-start; font-size: 12px; line-height: 1.5; margin-top: 8px; }
        .nahtlos-vw .nvw-hp { position: absolute; left: -9999px; width: 1px; height: 1px; overflow: hidden; }
        .nahtlos-vw .nvw-meldung { font-size: 13px; margin-top: 6px; }
        .nahtlos-vw .nvw-meldung.ok { color: #1e7b3a; font-weight: 600; }
        .nahtlos-vw .nvw-meldung.fehler { color: #b42318; }
        /* ausverkaufte Farbe: blass + diagonal durchgestrichen, aber klickbar */
        .variable-item.nahtlos-ausverkauft { opacity: .55; }
        .variable-item.nahtlos-ausverkauft .variable-item-span { text-decoration: line-through; }
        /* Farb-/Bildfelder haben keinen Text → dort ein Diagonalstrich */
        .color-variable-item.nahtlos-ausverkauft .variable-item-contents,
        .image-variable-item.nahtlos-ausverkauft .variable-item-contents { position: relative; }
        .color-variable-item.nahtlos-ausverkauft .variable-item-contents::after,
        .image-variable-item.nahtlos-ausverkauft .variable-item-contents::after { content: ""; position: absolute; inset: 0; pointer-events: none; z-index: 2;
            background: linear-gradient(to top right, transparent calc(50% - 1px), rgba(110,110,110,.9) 50%, transparent calc(50% + 1px)); }
        .variable-item.nahtlos-ausverkauft.selected { opacity: .9; }
        select option.nahtlos-ausverkauft { color: #999; }
    ');
    wp_register_script('nahtlos-vw', false, [], NAHTLOS_VERSION, true);
    wp_enqueue_script('nahtlos-vw');
    // Delegiert: das Formular einer Variante wird erst nach der Farbauswahl eingesetzt
    wp_add_inline_script('nahtlos-vw', <<<'JS'
function nahtlosVwSenden(f) {
    var m = f.querySelector('.nvw-meldung'), b = f.querySelector('.nvw-knopf'),
        email = f.querySelector('.nvw-email'), ok = f.querySelector('.nvw-zustimmung');
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim())) {
        m.className = 'nvw-meldung fehler'; m.textContent = 'Bitte eine gültige E-Mail-Adresse eingeben.'; email.focus(); return;
    }
    if (!ok.checked) { m.className = 'nvw-meldung fehler'; m.textContent = 'Bitte das Häkchen setzen.'; return; }
    m.className = 'nvw-meldung'; m.textContent = '…'; b.disabled = true;
    fetch(f.dataset.ziel, {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ produkt: parseInt(f.dataset.produkt, 10), email: email.value.trim(),
                               zustimmung: ok.checked, website: f.querySelector('.nvw-website').value })
    }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
      .then(function (x) {
        if (x.ok) {
            m.className = 'nvw-meldung ok';
            m.textContent = 'Danke! Wir schicken dir eine E-Mail, sobald der Artikel wieder da ist.';
            email.disabled = true; ok.disabled = true;
        } else {
            m.className = 'nvw-meldung fehler'; m.textContent = (x.d && x.d.message) || 'Das hat leider nicht geklappt.'; b.disabled = false;
        }
      })
      .catch(function () { m.className = 'nvw-meldung fehler'; m.textContent = 'Keine Verbindung – bitte später nochmal versuchen.'; b.disabled = false; });
}
// Delegiert: bei Varianten wird der Kasten erst nach der Farbauswahl eingesetzt
document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('.nahtlos-vw .nvw-knopf') : null;
    if (b) { e.preventDefault(); nahtlosVwSenden(b.closest('.nahtlos-vw')); }
});
// Ausverkaufte Farben markieren: ein Wert gilt als ausverkauft, wenn ALLE Varianten mit diesem Wert ausverkauft sind
// (bei mehreren Achsen, z. B. Farbe + Stärke, nur dann). Leere Attribute in Woo heißen „beliebig“.
function nahtlosVwMarkieren() {
    document.querySelectorAll('script.nahtlos-vw-aus').forEach(function (s) {
        var liste; try { liste = JSON.parse(s.textContent); } catch (e) { return; }
        var form = s.closest('form') || document;
        var status = {};   // attribut → wert → {alle, aus}
        liste.forEach(function (v) {
            Object.keys(v.a).forEach(function (attr) {
                var w = v.a[attr]; if (w === '') return;
                status[attr] = status[attr] || {};
                var st = status[attr][w] = status[attr][w] || { alle: 0, aus: 0 };
                st.alle++; if (v.aus) st.aus++;
            });
        });
        Object.keys(status).forEach(function (attr) {
            Object.keys(status[attr]).forEach(function (w) {
                var aus = status[attr][w].aus === status[attr][w].alle;
                form.querySelectorAll('[data-attribute_name="' + attr + '"] .variable-item').forEach(function (li) {
                    if (li.getAttribute('data-value') !== w) return;
                    li.classList.toggle('nahtlos-ausverkauft', aus);
                    if (aus && li.title.indexOf('nicht lieferbar') < 0) li.title = (li.title ? li.title + ' – ' : '') + 'derzeit nicht lieferbar';
                });
                form.querySelectorAll('select[data-attribute_name="' + attr + '"] option').forEach(function (o) {
                    if (o.value === w) o.classList.toggle('nahtlos-ausverkauft', aus);
                });
            });
        });
    });
}
document.addEventListener('DOMContentLoaded', nahtlosVwMarkieren);
// Swatches baut seine Felder teils erst nach dem Laden (und nach „Zurücksetzen“) neu → nachziehen
if (window.jQuery) jQuery(document).on('woocommerce_update_variation_values reset_data wc_variation_form', function () { setTimeout(nahtlosVwMarkieren, 50); });
// Enter im E-Mail-Feld: nicht das Warenkorb-Formular abschicken, sondern uns
document.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && e.target.classList && e.target.classList.contains('nvw-email')) {
        e.preventDefault(); nahtlosVwSenden(e.target.closest('.nahtlos-vw'));
    }
});
JS);
});

// ── REST ────────────────────────────────────────────────────────────────────

add_action('rest_api_init', function () {
    register_rest_route('nahtlos/v1', '/verfuegbar/anmelden', [
        'methods'             => 'POST',
        'permission_callback' => '__return_true',   // öffentlich (Kunden), Schutz siehe nahtlos_vw_anmelden()
        'callback'            => 'nahtlos_vw_anmelden',
    ]);
    $erp = fn() => current_user_can('manage_woocommerce');
    register_rest_route('nahtlos/v1', '/verfuegbar/wuensche', [
        'methods' => 'GET', 'permission_callback' => $erp, 'callback' => 'nahtlos_vw_liste',
    ]);
    register_rest_route('nahtlos/v1', '/verfuegbar/wuensche/erledigt', [
        'methods' => 'POST', 'permission_callback' => $erp, 'callback' => 'nahtlos_vw_erledigt',
    ]);
});

function nahtlos_vw_anmelden(WP_REST_Request $r)
{
    global $wpdb;
    if (trim((string)$r->get_param('website')) !== '') {
        return ['ok' => true];   // Honeypot: Bot bekommt „ok“, gespeichert wird nichts
    }
    // höchstens 10 Anmeldungen je IP und Stunde
    $ipSchluessel = 'nahtlos_vw_' . md5((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    $anzahl = (int)get_transient($ipSchluessel);
    if ($anzahl >= 10) {
        return new WP_Error('nahtlos_vw_limit', 'Zu viele Anmeldungen – bitte später nochmal versuchen.', ['status' => 429]);
    }
    if (!$r->get_param('zustimmung')) {
        return new WP_Error('nahtlos_vw_zustimmung', 'Bitte das Häkchen setzen.', ['status' => 400]);
    }
    $email = strtolower(trim(sanitize_email((string)$r->get_param('email'))));
    if (!is_email($email)) {
        return new WP_Error('nahtlos_vw_email', 'Bitte eine gültige E-Mail-Adresse eingeben.', ['status' => 400]);
    }
    $produkt = wc_get_product((int)$r->get_param('produkt'));
    if (!nahtlos_vw_moeglich($produkt)) {
        return new WP_Error('nahtlos_vw_produkt', 'Dieser Artikel ist bereits verfügbar oder nicht vormerkbar.', ['status' => 400]);
    }
    set_transient($ipSchluessel, $anzahl + 1, HOUR_IN_SECONDS);

    // gleiche Adresse für dasselbe Produkt schon vorgemerkt (und vom ERP noch nicht abgeholt) → nicht doppelt
    $schon = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . nahtlos_vw_tabelle() . ' WHERE produkt_id = %d AND email = %s', $produkt->get_id(), $email));
    if (!$schon) {
        $wpdb->insert(nahtlos_vw_tabelle(), [
            'email'      => $email,
            'produkt_id' => $produkt->get_id(),
            'sku'        => $produkt->get_sku(),
            'url'        => $produkt->get_permalink(),   // bei Varianten mit vorausgewählter Farbe
            'zustimmung' => nahtlos_vw_zustimmungstext(),
            'zeit'       => current_time('mysql', true),  // UTC
        ]);
    }
    return ['ok' => true];
}

function nahtlos_vw_liste()
{
    global $wpdb;
    $zeilen = $wpdb->get_results('SELECT id, email, produkt_id, sku, url, zustimmung, zeit FROM ' . nahtlos_vw_tabelle() . ' ORDER BY id LIMIT 500', ARRAY_A);
    foreach ($zeilen as &$z) {
        $z['zeit'] = $z['zeit'] . ' UTC';
    }
    return ['wuensche' => $zeilen ?: []];
}

function nahtlos_vw_erledigt(WP_REST_Request $r)
{
    global $wpdb;
    $ids = array_values(array_filter(array_map('intval', (array)$r->get_param('ids'))));
    if (!$ids) return ['geloescht' => 0];
    $ph = implode(',', array_fill(0, count($ids), '%d'));
    $n = $wpdb->query($wpdb->prepare('DELETE FROM ' . nahtlos_vw_tabelle() . " WHERE id IN ($ph)", ...$ids));
    return ['geloescht' => (int)$n];
}
