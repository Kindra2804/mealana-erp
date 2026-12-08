<?php
/**
 * NAHTLOS Connector — Workshops: Warteliste bei ausgebuchten Terminen (ab 1.13.0, ERP-Migration 279)
 *
 * Shop-Seite:
 *  - Ist ein Termin (Variation mit `_nahtlos_termin`) ausgebucht und der Anmeldeschluss noch nicht vorbei,
 *    hängt unter „ausgebucht“ ein kleines Formular: Name, E-Mail, Plätze, Pflicht-Häkchen.
 *  - Absenden per fetch an POST /wp-json/nahtlos/v1/workshop/warteliste/eintragen (öffentlich, ohne Nonce
 *    wegen WP Super Cache; Schutz: Honeypot + Limit je IP). SKU ermittelt der Server aus der Produkt-ID.
 *
 * ERP-Seite (Application-Password, manage_woocommerce):
 *  - GET  /workshop/warteliste           → Einträge (das ERP holt sie im Shop-Sync alle 15 min)
 *  - POST /workshop/warteliste/erledigt  → {ids:[…]} löscht sie hier. Danach liegen die Daten nur im ERP:
 *    Reihenfolge, „Platz anbieten“ (Mail, 24 h reserviert), Löschen 30 Tage nach dem Termin.
 */
if (!defined('ABSPATH')) exit;

const NAHTLOS_WSWL_DB_VERSION = '1';

function nahtlos_wswl_tabelle(): string
{
    global $wpdb;
    return $wpdb->prefix . 'nahtlos_ws_warteliste';
}

add_action('plugins_loaded', function () {
    if (get_option('nahtlos_wswl_db_version') === NAHTLOS_WSWL_DB_VERSION) return;
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta('CREATE TABLE ' . nahtlos_wswl_tabelle() . ' (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        produkt_id BIGINT UNSIGNED NOT NULL,
        sku VARCHAR(100) NOT NULL,
        name VARCHAR(150) NOT NULL,
        email VARCHAR(200) NOT NULL,
        anzahl TINYINT UNSIGNED NOT NULL DEFAULT 1,
        zustimmung VARCHAR(500) NOT NULL,
        zeit DATETIME NOT NULL,
        PRIMARY KEY  (id),
        KEY produkt_email (produkt_id, email)
    ) ' . $wpdb->get_charset_collate() . ';');
    update_option('nahtlos_wswl_db_version', NAHTLOS_WSWL_DB_VERSION, false);
});

/** Anmeldeschluss des Termins vorbei? */
function nahtlos_wswl_geschlossen(?array $termin): bool
{
    return $termin && !empty($termin['schluss']) && strtotime($termin['schluss']) <= time();
}

/** Ausgebuchter Termin, für den man sich noch auf die Warteliste setzen kann? */
function nahtlos_wswl_moeglich($produkt): bool
{
    $t = function_exists('nahtlos_ws_termin') ? nahtlos_ws_termin($produkt) : null;
    if (!$t || nahtlos_wswl_geschlossen($t)) return false;
    if ($produkt->is_in_stock() && (int) $produkt->get_stock_quantity() > 0) return false;
    return $produkt->get_sku() !== '';
}

function nahtlos_wswl_zustimmungstext(): string
{
    return 'Ja, setzt mich auf die Warteliste und schreibt mir per E-Mail, wenn ein Platz frei wird. '
         . 'Name und E-Mail-Adresse werden nur dafür verwendet und spätestens 30 Tage nach dem Termin gelöscht.';
}

// Nach dem Anmeldeschluss nicht „ausgebucht“, sondern ehrlich „Anmeldung geschlossen“
add_filter('woocommerce_get_availability_text', function ($text, $produkt) {
    $t = function_exists('nahtlos_ws_termin') ? nahtlos_ws_termin($produkt) : null;
    return nahtlos_wswl_geschlossen($t) ? 'Anmeldung geschlossen' : $text;
}, 30, 2);

// ── Formular unter „ausgebucht“ ─────────────────────────────────────────────

add_filter('woocommerce_get_stock_html', function ($html, $produkt) {
    if (!is_product() && !wp_doing_ajax()) return $html;
    if (!nahtlos_wswl_moeglich($produkt)) return $html;
    $ds   = function_exists('get_privacy_policy_url') ? get_privacy_policy_url() : '';
    $max  = (int) ((nahtlos_ws_daten($produkt)['plaetze_max'] ?? 0) ?: 10);
    ob_start(); ?>
    <?php /* kein <form>: Woo setzt die Anzeige bei Variationen IN das Warenkorb-Formular (siehe verfuegbar.php) */ ?>
    <div class="nahtlos-wswl" data-produkt="<?php echo (int) $produkt->get_id(); ?>"
         data-ziel="<?php echo esc_url(rest_url('nahtlos/v1/workshop/warteliste/eintragen')); ?>">
        <div class="wswl-titel">⏳ Auf die Warteliste</div>
        <div class="wswl-text">Wird ein Platz frei, schreiben wir der Reihe nach – du hast dann 24 Stunden Zeit zuzusagen.</div>
        <div class="wswl-zeile">
            <input type="text" class="wswl-name" placeholder="Vor- und Nachname" autocomplete="name" maxlength="150">
            <input type="email" class="wswl-email" placeholder="E-Mail-Adresse" autocomplete="email" maxlength="200">
            <label class="wswl-anz">Plätze <input type="number" class="wswl-anzahl" min="1" max="<?php echo min(20, max(1, $max)); ?>" value="1"></label>
            <button type="button" class="button wp-element-button wswl-knopf">Eintragen</button>
        </div>
        <div class="wswl-hp" aria-hidden="true"><input type="text" class="wswl-website" tabindex="-1" autocomplete="off"></div>
        <label class="wswl-ok"><input type="checkbox" class="wswl-zustimmung">
            <span><?php echo esc_html(nahtlos_wswl_zustimmungstext()); ?><?php if ($ds): ?> Mehr in der <a href="<?php echo esc_url($ds); ?>" target="_blank">Datenschutzerklärung</a>.<?php endif; ?></span>
        </label>
        <div class="wswl-meldung" role="status"></div>
    </div>
    <?php
    return $html . ob_get_clean();
}, 20, 2);

add_action('wp_enqueue_scripts', function () {
    if (!function_exists('is_product') || !is_product()) return;
    global $post;
    if (!$post || !nahtlos_ws_ist_workshop_id((int) $post->ID)) return;
    wp_register_style('nahtlos-wswl', false, [], NAHTLOS_VERSION);
    wp_enqueue_style('nahtlos-wswl');
    wp_add_inline_style('nahtlos-wswl', '
        .nahtlos-wswl { margin: 12px 0 18px; padding: 12px 14px; border: 1px solid rgba(0,0,0,.12); border-radius: 8px; background: rgba(0,0,0,.02); max-width: 560px; }
        .nahtlos-wswl .wswl-titel { font-weight: 600; margin-bottom: 4px; }
        .nahtlos-wswl .wswl-text { font-size: 13px; margin-bottom: 8px; }
        .nahtlos-wswl .wswl-zeile { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
        .nahtlos-wswl .wswl-name, .nahtlos-wswl .wswl-email { flex: 1 1 180px; padding: 8px 10px; }
        .nahtlos-wswl .wswl-anz { font-size: 13px; display: flex; gap: 4px; align-items: center; }
        .nahtlos-wswl .wswl-anzahl { width: 60px; padding: 6px; }
        .nahtlos-wswl .wswl-ok { display: flex; gap: 8px; align-items: flex-start; font-size: 12px; line-height: 1.5; margin-top: 8px; }
        .nahtlos-wswl .wswl-hp { position: absolute; left: -9999px; width: 1px; height: 1px; overflow: hidden; }
        .nahtlos-wswl .wswl-meldung { font-size: 13px; margin-top: 6px; }
        .nahtlos-wswl .wswl-meldung.ok { color: #1e7b3a; font-weight: 600; }
        .nahtlos-wswl .wswl-meldung.fehler { color: #b42318; }
    ');
    wp_register_script('nahtlos-wswl', false, [], NAHTLOS_VERSION, true);
    wp_enqueue_script('nahtlos-wswl');
    wp_add_inline_script('nahtlos-wswl', <<<'JS'
function nahtlosWswlSenden(f) {
    var m = f.querySelector('.wswl-meldung'), b = f.querySelector('.wswl-knopf'),
        name = f.querySelector('.wswl-name'), email = f.querySelector('.wswl-email'),
        anzahl = f.querySelector('.wswl-anzahl'), ok = f.querySelector('.wswl-zustimmung');
    var fehler = function (t, feld) { m.className = 'wswl-meldung fehler'; m.textContent = t; if (feld) feld.focus(); };
    if (name.value.trim().length < 2) return fehler('Bitte deinen Namen eingeben.', name);
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim())) return fehler('Bitte eine gültige E-Mail-Adresse eingeben.', email);
    if (!ok.checked) return fehler('Bitte das Häkchen setzen.');
    m.className = 'wswl-meldung'; m.textContent = '…'; b.disabled = true;
    fetch(f.dataset.ziel, {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ produkt: parseInt(f.dataset.produkt, 10), name: name.value.trim(), email: email.value.trim(),
                               anzahl: parseInt(anzahl.value, 10) || 1, zustimmung: ok.checked,
                               website: f.querySelector('.wswl-website').value })
    }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
      .then(function (x) {
        if (x.ok) {
            m.className = 'wswl-meldung ok';
            m.textContent = 'Danke! Du stehst auf der Warteliste. Wird ein Platz frei, bekommst du eine E-Mail.';
            [name, email, anzahl, ok].forEach(function (i) { i.disabled = true; });
        } else {
            fehler((x.d && x.d.message) || 'Das hat leider nicht geklappt.'); b.disabled = false;
        }
      })
      .catch(function () { fehler('Keine Verbindung – bitte später nochmal versuchen.'); b.disabled = false; });
}
document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('.nahtlos-wswl .wswl-knopf') : null;
    if (b) { e.preventDefault(); nahtlosWswlSenden(b.closest('.nahtlos-wswl')); }
});
document.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && e.target.closest && e.target.closest('.nahtlos-wswl') && e.target.tagName === 'INPUT') {
        e.preventDefault(); nahtlosWswlSenden(e.target.closest('.nahtlos-wswl'));
    }
});
JS);
});

// ── REST ────────────────────────────────────────────────────────────────────

add_action('rest_api_init', function () {
    register_rest_route('nahtlos/v1', '/workshop/warteliste/eintragen', [
        'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => 'nahtlos_wswl_eintragen',
    ]);
    $erp = fn() => current_user_can('manage_woocommerce');
    register_rest_route('nahtlos/v1', '/workshop/warteliste', [
        'methods' => 'GET', 'permission_callback' => $erp, 'callback' => 'nahtlos_wswl_liste',
    ]);
    register_rest_route('nahtlos/v1', '/workshop/warteliste/erledigt', [
        'methods' => 'POST', 'permission_callback' => $erp, 'callback' => 'nahtlos_wswl_erledigt',
    ]);
});

function nahtlos_wswl_eintragen(WP_REST_Request $r)
{
    global $wpdb;
    if (trim((string) $r->get_param('website')) !== '') return ['ok' => true];   // Honeypot
    $ipSchluessel = 'nahtlos_wswl_' . md5((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    $anzahlIp = (int) get_transient($ipSchluessel);
    if ($anzahlIp >= 10) {
        return new WP_Error('nahtlos_wswl_limit', 'Zu viele Einträge – bitte später nochmal versuchen.', ['status' => 429]);
    }
    if (!$r->get_param('zustimmung')) return new WP_Error('nahtlos_wswl_zustimmung', 'Bitte das Häkchen setzen.', ['status' => 400]);
    $name = mb_substr(trim(sanitize_text_field((string) $r->get_param('name'))), 0, 150);
    if (mb_strlen($name) < 2) return new WP_Error('nahtlos_wswl_name', 'Bitte deinen Namen eingeben.', ['status' => 400]);
    $email = strtolower(trim(sanitize_email((string) $r->get_param('email'))));
    if (!is_email($email)) return new WP_Error('nahtlos_wswl_email', 'Bitte eine gültige E-Mail-Adresse eingeben.', ['status' => 400]);
    $produkt = wc_get_product((int) $r->get_param('produkt'));
    if (!$produkt || !nahtlos_wswl_moeglich($produkt)) {
        return new WP_Error('nahtlos_wswl_produkt', 'Für diesen Termin gibt es freie Plätze – oder die Anmeldung ist schon geschlossen.', ['status' => 400]);
    }
    $anzahl = max(1, min(20, (int) $r->get_param('anzahl')));
    set_transient($ipSchluessel, $anzahlIp + 1, HOUR_IN_SECONDS);

    $schon = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . nahtlos_wswl_tabelle() . ' WHERE produkt_id = %d AND email = %s', $produkt->get_id(), $email));
    if (!$schon) {
        $wpdb->insert(nahtlos_wswl_tabelle(), [
            'produkt_id' => $produkt->get_id(), 'sku' => $produkt->get_sku(), 'name' => $name, 'email' => $email,
            'anzahl' => $anzahl, 'zustimmung' => nahtlos_wswl_zustimmungstext(), 'zeit' => current_time('mysql', true),
        ]);
    }
    return ['ok' => true];
}

function nahtlos_wswl_liste()
{
    global $wpdb;
    $zeilen = $wpdb->get_results('SELECT id, sku, name, email, anzahl, zustimmung, zeit FROM ' . nahtlos_wswl_tabelle() . ' ORDER BY id LIMIT 500', ARRAY_A);
    foreach ($zeilen as &$z) $z['zeit'] .= ' UTC';
    return ['eintraege' => $zeilen ?: []];
}

function nahtlos_wswl_erledigt(WP_REST_Request $r)
{
    global $wpdb;
    $ids = array_values(array_filter(array_map('intval', (array) $r->get_param('ids'))));
    if (!$ids) return ['geloescht' => 0];
    $ph = implode(',', array_fill(0, count($ids), '%d'));
    return ['geloescht' => (int) $wpdb->query($wpdb->prepare('DELETE FROM ' . nahtlos_wswl_tabelle() . " WHERE id IN ($ph)", ...$ids))];
}
