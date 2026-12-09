<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/core/Database.php';
require_once __DIR__ . '/../../src/modules/artikel/EinheitenRepository.php';
require_once __DIR__ . '/../../src/modules/artikel/ArtikelService.php';

$db = Database::getInstance();

// Alle system_einstellungen laden
$rows = $db->query("SELECT schluessel, wert FROM system_einstellungen")->fetchAll(PDO::FETCH_KEY_PAIR);

// Shops laden
$shops = $db->query("SELECT * FROM shops ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
// Auswahl für "Kategorien im Shop ab": Hauptkategorien (Sub-Marken hängen dort als eigener Ast)
$wurzelAuswahl = $db->query("SELECT id, name FROM kategorien WHERE parent_id IS NULL AND aktiv = 1 ORDER BY sortierung, name")->fetchAll(PDO::FETCH_ASSOC);
// Nummernkreis-Kürzel ist ab dem ersten Auftrag des Shops gesperrt (sonst bricht die fortlaufende Nummernfolge)
$shopAuftraege = $db->query("SELECT shop_id, COUNT(*) FROM auftraege WHERE shop_id IS NOT NULL GROUP BY shop_id")->fetchAll(PDO::FETCH_KEY_PAIR);

$e    = $_SESSION['erfolg'] ?? null;
$f    = $_SESSION['fehler'] ?? null;
$aktTab = $_GET['tab'] ?? 'firma';
unset($_SESSION['erfolg'], $_SESSION['fehler']);

$pageTitle        = 'Einstellungen';
$activeModule     = 'einstellungen';
$actionBarContent = '';
require_once __DIR__ . '/../includes/shell_top.php';

$s = fn(string $key, string $fallback = '') => htmlspecialchars($rows[$key] ?? $fallback);
?>

<?php if ($e): ?>
    <div class="card" style="border-left:3px solid var(--color-success);margin-bottom:12px;padding:10px 16px;color:var(--color-success)"><?= htmlspecialchars($e) ?></div>
<?php endif; ?>
<?php if ($f): ?>
    <div class="card" style="border-left:3px solid var(--color-danger);margin-bottom:12px;padding:10px 16px;color:var(--color-danger)"><?= htmlspecialchars(is_array($f) ? implode(', ', $f) : $f) ?></div>
<?php endif; ?>

<!-- Tab-Navigation -->
<div style="display:flex;gap:0;border-bottom:2px solid var(--color-border);margin-bottom:16px">
    <?php foreach (
        [
            'firma'    => 'Firma',
            'abholorte' => 'Abholorte',
            'kanaele'  => 'Kanäle',
            'shopsync' => 'Shop-Synchronisierung',
            'mail'     => 'Mail / SMTP',
            'system'   => 'System',
            'kassen'   => 'Kassen',
            'nummernkreise' => 'Nummernkreise',
            'einheiten' => 'Einheiten',
            'mindestabnahme' => 'Mindestabnahme',
        ] as $tabId => $tabLabel
    ): ?>
        <a href="?tab=<?= $tabId ?>"
            style="padding:8px 20px;font-size:13px;font-weight:600;text-decoration:none;border-bottom:2px solid transparent;margin-bottom:-2px;
                  <?= $aktTab === $tabId ? 'color:var(--color-nav);border-bottom-color:var(--color-nav)' : 'color:var(--color-text-muted)' ?>">
            <?= $tabLabel ?>
        </a>
    <?php endforeach; ?>
</div>

<?php if ($aktTab === 'firma'): ?>
    <!-- ═══════════ TAB: FIRMA ═══════════ -->
    <form method="post" action="speichern.php" enctype="multipart/form-data">
        <input type="hidden" name="tab" value="firma">

        <div class="card" style="margin-bottom:12px">
            <div class="card-header">Firmenangaben (erscheinen auf Dokumenten)</div>
            <style>.firma-raster .erp-input { width:100%; box-sizing:border-box; }</style>
            <div class="firma-raster" style="padding:16px;display:grid;grid-template-columns:1fr 2fr 1fr;gap:12px">

                <div class="form-group" style="grid-column:1/-1">
                    <label class="form-label">Firmenname *</label>
                    <input type="text" name="firmenname" class="erp-input" style="max-width:400px"
                        value="<?= $s('firmenname') ?>" required>
                </div>

                <div class="form-group" style="grid-column:1/-1">
                    <label class="form-label">Straße + Hausnummer</label>
                    <input type="text" name="strasse" class="erp-input" value="<?= $s('strasse') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">PLZ</label>
                    <input type="text" name="plz" class="erp-input" value="<?= $s('plz') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Ort</label>
                    <input type="text" name="ort" class="erp-input" value="<?= $s('ort') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Land</label>
                    <input type="text" name="land" class="erp-input" value="<?= $s('land', 'Österreich') ?>">
                </div>

                <div class="form-group">
                    <label class="form-label">Telefon</label>
                    <input type="text" name="telefon" class="erp-input" value="<?= $s('telefon') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Fax (optional)</label>
                    <input type="text" name="fax" class="erp-input" value="<?= $s('fax') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">E-Mail</label>
                    <input type="email" name="email" class="erp-input" value="<?= $s('email') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Website</label>
                    <input type="text" name="website" class="erp-input" value="<?= $s('website') ?>">
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom:12px">
            <div class="card-header">Umstieg von einem anderen Programm</div>
            <div style="padding:16px">
                <label style="display:flex;gap:8px;align-items:flex-start;cursor:pointer">
                    <input type="checkbox" name="jtl_uebernahme_aktiv" value="1" <?= $s('jtl_uebernahme_aktiv') === '1' ? 'checked' : '' ?> style="margin-top:3px">
                    <span><strong>Daten aus JTL-Wawi übernehmen</strong><br>
                        <span style="font-size:12px;color:var(--color-text-muted)">Zeigt die JTL-Importe (Artikel, Bilder, Kunden + Aufträge), den Lager → JTL-Abgleich und an der Kasse „JTL-Rechnung bezahlen“. Ohne JTL ausgeschaltet lassen.</span></span>
                </label>
            </div>
        </div>

        <div class="card" style="margin-bottom:12px">
            <div class="card-header">Steuer &amp; Bank</div>
            <div class="firma-raster" style="padding:16px;display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px">
                <div class="form-group">
                    <label class="form-label">UID-Nummer (z.B. ATU12345678)</label>
                    <input type="text" name="uid_nummer" class="erp-input" value="<?= $s('uid_nummer') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Steuernummer</label>
                    <input type="text" name="steuernummer" class="erp-input" value="<?= $s('steuernummer') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Bank</label>
                    <input type="text" name="bank_name" class="erp-input" value="<?= $s('bank_name') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">IBAN</label>
                    <input type="text" name="iban" class="erp-input" value="<?= $s('iban') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">BIC</label>
                    <input type="text" name="bic" class="erp-input" value="<?= $s('bic') ?>">
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom:12px">
            <div class="card-header">Online-Präsenz &amp; Social Media</div>
            <div style="padding:16px;display:grid;grid-template-columns:1fr 1fr;gap:12px">
                <div class="form-group">
                    <label class="form-label">Website (URL)</label>
                    <input type="url" name="firma_web" class="erp-input" placeholder="https:/<?= BASE_PATH ?>.at" value="<?= $s('firma_web') ?>">
                </div>
                <div class="form-group"></div>
                <div class="form-group">
                    <label class="form-label">Instagram</label>
                    <input type="url" name="social_instagram" class="erp-input" placeholder="https://instagram.com/ihrefirma" value="<?= $s('social_instagram') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Facebook</label>
                    <input type="url" name="social_facebook" class="erp-input" placeholder="https://facebook.com/ihrefirma" value="<?= $s('social_facebook') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">TikTok</label>
                    <input type="url" name="social_tiktok" class="erp-input" placeholder="https://tiktok.com/@ihrefirma" value="<?= $s('social_tiktok') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">YouTube</label>
                    <input type="url" name="social_youtube" class="erp-input" placeholder="https://youtube.com/@ihrefirma" value="<?= $s('social_youtube') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Pinterest</label>
                    <input type="url" name="social_pinterest" class="erp-input" placeholder="https://pinterest.com/ihrefirma" value="<?= $s('social_pinterest') ?>">
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom:12px">
            <div class="card-header">Hauptlogo (Kasse, Laden-Belege und alle Kanäle ohne eigenes Logo)</div>
            <div style="padding:16px;display:flex;align-items:center;gap:24px">
                <?php
                require_once __DIR__ . '/../../src/core/Firmenlogo.php';
                $logoPfad = Firmenlogo::haupt() ?? '';
                ?>
                <?php if ($logoPfad): ?>
                    <img src="<?= BASE_PATH ?>/<?= htmlspecialchars($logoPfad) ?>" style="max-height:60px;max-width:200px;border:1px solid var(--color-border);border-radius:4px;padding:4px">
                <?php else: ?>
                    <div style="width:200px;height:60px;border:2px dashed var(--color-border);border-radius:4px;display:flex;align-items:center;justify-content:center;font-size:12px;color:var(--color-text-muted)">Kein Logo</div>
                <?php endif; ?>
                <div>
                    <label class="form-label">Logo hochladen (PNG, max. 2 MB)</label>
                    <input type="file" name="logo_datei" accept="image/png,image/jpeg,image/webp" class="erp-input" style="padding:4px">
                    <div style="font-size:11px;color:var(--color-text-muted);margin-top:4px">Empfohlen: 400×120 px, transparenter Hintergrund (PNG)</div>
                </div>
            </div>
        </div>

        <div style="display:flex;justify-content:flex-end">
            <button type="submit" class="btn btn-primary">Firmenangaben speichern</button>
        </div>
    </form>

<?php elseif ($aktTab === 'kanaele'): ?>
    <!-- ═══════════ TAB: KANÄLE ═══════════ -->
    <div class="card" style="margin-bottom:12px">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center">
            <span>Kanäle / Shops</span>
            <button class="btn btn-secondary btn-sm" onclick="document.getElementById('shop-neu-form').style.display='block';this.style.display='none'">+ Kanal hinzufügen</button>
        </div>

        <!-- Neuer Kanal Form (versteckt) -->
        <div id="shop-neu-form" style="display:none;padding:16px;border-bottom:1px solid var(--color-border);background:var(--color-bg)">
            <form method="post" action="speichern.php" enctype="multipart/form-data">
                <input type="hidden" name="tab" value="kanaele_neu">
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr auto;gap:12px;align-items:end">
                    <div class="form-group" style="margin:0">
                        <label class="form-label">Slug (eindeutig, keine Leerzeichen)</label>
                        <input type="text" name="neu_slug" class="erp-input" placeholder="bio-wolle" required pattern="[a-z0-9\-]+">
                    </div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label">Name</label>
                        <input type="text" name="neu_name" class="erp-input" placeholder="bio-wolle.at" required>
                    </div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label">Logo (PNG)</label>
                        <input type="file" name="neu_logo" accept="image/png,image/jpeg,image/webp" class="erp-input" style="padding:4px">
                    </div>
                    <div style="display:flex;gap:8px">
                        <button type="submit" class="btn btn-primary btn-sm">Anlegen</button>
                        <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('shop-neu-form').style.display='none';document.querySelector('[onclick*=shop-neu-form]').style.display=''">Abbrechen</button>
                    </div>
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr auto;gap:12px;margin-top:10px">
                    <div class="form-group" style="margin:0">
                        <label class="form-label">WooCommerce URL</label>
                        <input type="text" name="neu_wc_url" class="erp-input" placeholder="https://shop-test.deinedomain.at">
                    </div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label">REST-API Consumer Key</label>
                        <input type="password" name="neu_wc_key" class="erp-input" placeholder="ck_..." autocomplete="off">
                    </div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label">REST-API Consumer Secret</label>
                        <input type="password" name="neu_wc_secret" class="erp-input" placeholder="cs_..." autocomplete="off">
                    </div>
                    <div></div>
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr auto;gap:12px;margin-top:10px">
                    <div class="form-group" style="margin:0">
                        <label class="form-label">WordPress-Benutzername (für Bilder-Upload)</label>
                        <input type="text" name="neu_wp_username" class="erp-input" placeholder="tatsächlicher Login-Name, NICHT das App-Passwort-Label" autocomplete="off">
                    </div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label">WordPress Application-Passwort</label>
                        <input type="password" name="neu_wp_app_password" class="erp-input" placeholder="xxxx xxxx xxxx xxxx xxxx xxxx" autocomplete="off">
                    </div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label">Nummernkreis-Kürzel</label>
                        <input type="text" name="neu_nr_kuerzel" class="erp-input erp-input-kuerzel" maxlength="5" pattern="[A-Za-z0-9]{0,5}" placeholder="z.B. SOW (leer = Hauptshop)" style="width:100%;box-sizing:border-box">
                    </div>
                    <div></div>
                </div>
            </form>
        </div>

        <!-- Bestehende Shops -->
        <?php foreach ($shops as $shop): ?>
            <form method="post" action="speichern.php" enctype="multipart/form-data" style="padding:16px;border-bottom:1px solid var(--color-border)">
                <input type="hidden" name="tab" value="kanaele_update">
                <input type="hidden" name="shop_id" value="<?= $shop['id'] ?>">
                <div style="display:grid;grid-template-columns:120px 1fr 1fr 120px auto;gap:12px;align-items:center">
                    <!-- Logo -->
                    <div style="text-align:center">
                        <?php if ($shop['logo_pfad'] && file_exists(__DIR__ . '/../' . $shop['logo_pfad'])): ?>
                            <img src="<?= BASE_PATH ?>/<?= htmlspecialchars($shop['logo_pfad']) ?>" style="max-height:40px;max-width:110px">
                        <?php else: ?>
                            <div style="width:110px;height:40px;border:1px dashed var(--color-border);border-radius:3px;display:flex;align-items:center;justify-content:center;font-size:11px;color:var(--color-text-muted)">kein Logo</div>
                        <?php endif; ?>
                        <div style="margin-top:4px"><input type="file" name="shop_logo" accept="image/png,image/jpeg,image/webp" style="font-size:11px;width:110px"></div>
                    </div>
                    <div>
                        <label class="form-label">Name</label>
                        <input type="text" name="shop_name" class="erp-input" value="<?= htmlspecialchars($shop['name']) ?>" required>
                        <div style="font-size:11px;color:var(--color-text-muted);margin-top:2px">Slug: <code><?= htmlspecialchars($shop['slug']) ?></code></div>
                    </div>
                    <div>
                        <label class="form-label">WooCommerce URL</label>
                        <input type="text" name="wc_url" class="erp-input" placeholder="https://shop.example.com" value="<?= htmlspecialchars($shop['wc_url'] ?? '') ?>">
                    </div>
                    <div style="display:flex;flex-direction:column;gap:6px;padding-top:18px">
                        <label style="font-size:13px;cursor:pointer">
                            <input type="checkbox" name="sub_marke" value="1" <?= $shop['sub_marke'] ? 'checked' : '' ?>>
                            Sub-Marke
                        </label>
                        <label style="font-size:13px;cursor:pointer">
                            <input type="checkbox" name="ist_aktiv" value="1" <?= $shop['ist_aktiv'] ? 'checked' : '' ?>>
                            Aktiv
                        </label>
                    </div>
                    <div style="display:flex;gap:8px;align-items:center">
                        <button type="submit" class="btn btn-primary btn-sm">Speichern</button>
                        <button type="button" class="btn btn-secondary btn-sm" data-kanal-test="<?= (int)$shop['id'] ?>"
                                title="Prüft Adresse, WooCommerce-Schlüssel, WordPress-Anwendungspasswort und NAHTLOS Connector – mit den Werten im Formular, auch ungespeichert. Ändert im Shop nichts.">Verbindung testen</button>
                    </div>
                </div>
                <div class="kanal-test-ergebnis" hidden style="margin:10px 0 0 132px;padding:8px 12px;border-radius:4px;font-size:13px;background:var(--color-bg-subtle, #f6f7f9)"></div>
                <div style="display:grid;grid-template-columns:120px 1fr 1fr 120px auto;gap:12px;align-items:end;margin-top:10px">
                    <div></div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label">REST-API Consumer Key</label>
                        <input type="password" name="wc_key" class="erp-input" placeholder="ck_..." value="<?= htmlspecialchars($shop['wc_key'] ?? '') ?>" autocomplete="off">
                    </div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label">REST-API Consumer Secret</label>
                        <input type="password" name="wc_secret" class="erp-input" placeholder="cs_..." value="<?= htmlspecialchars($shop['wc_secret'] ?? '') ?>" autocomplete="off">
                    </div>
                    <div></div>
                    <div></div>
                </div>
                <div style="display:grid;grid-template-columns:120px 1fr 1fr 120px auto;gap:12px;align-items:end;margin-top:10px">
                    <div></div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label">WordPress-Benutzername (für Bilder-Upload)</label>
                        <input type="text" name="wp_username" class="erp-input" placeholder="tatsächlicher Login-Name, NICHT das App-Passwort-Label" value="<?= htmlspecialchars($shop['wp_username'] ?? '') ?>" autocomplete="off">
                    </div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label">WordPress Application-Passwort</label>
                        <input type="password" name="wp_app_password" class="erp-input" placeholder="xxxx xxxx xxxx xxxx xxxx xxxx" value="<?= htmlspecialchars($shop['wp_app_password'] ?? '') ?>" autocomplete="off">
                    </div>
                    <?php $kuerzelGesperrt = !empty($shopAuftraege[$shop['id']]); ?>
                    <div class="form-group" style="margin:0">
                        <label class="form-label">Nr.-Kürzel</label>
                        <input type="text" name="nr_kuerzel" class="erp-input erp-input-kuerzel" maxlength="5" pattern="[A-Za-z0-9]{0,5}" placeholder="leer"
                               value="<?= htmlspecialchars($shop['nr_kuerzel'] ?? '') ?>" style="width:100%;max-width:110px;box-sizing:border-box"
                               <?= $kuerzelGesperrt ? 'disabled title="Gesperrt: Der Kanal hat bereits Aufträge, die Nummernfolge darf sich nicht mehr ändern."' : '' ?>>
                        <div style="font-size:11px;color:var(--color-text-muted);margin-top:2px">
                            <?= ($shop['nr_kuerzel'] ?? '') === '' ? 'Hauptshop' : 'R-' . htmlspecialchars($shop['nr_kuerzel']) . '-…' ?><?= $kuerzelGesperrt ? ' · gesperrt' : '' ?>
                        </div>
                    </div>
                    <div></div>
                </div>
                <div style="display:grid;grid-template-columns:120px 1fr 1fr 120px auto;gap:12px;align-items:end;margin-top:10px">
                    <div></div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label">Kategorien im Shop ab</label>
                        <select name="wurzel_kategorie_id" class="erp-input">
                            <option value="">— ganzer Kategoriebaum —</option>
                            <?php foreach ($wurzelAuswahl as $kat): ?>
                                <option value="<?= $kat['id'] ?>" <?= (int)$shop['wurzel_kategorie_id'] === (int)$kat['id'] ? 'selected' : '' ?>><?= htmlspecialchars($kat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div style="grid-column:span 3;font-size:11px;color:var(--color-text-muted)">
                        Für Sub-Marken-Shops: Die gewählte Kategorie selbst erscheint im Shop nicht, ihre Unterkategorien werden dort zu Hauptkategorien (eine Ebene weniger in Menü und Brotkrümeln). Wirkt beim nächsten Sync-Lauf.
                    </div>
                </div>
                <div style="display:grid;grid-template-columns:120px 1fr 1fr 120px auto;gap:12px;align-items:end;margin-top:10px">
                    <div></div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label">Website (für Newsletter + Belegseite)</label>
                        <input type="text" name="website_url" class="erp-input" maxlength="255" placeholder="<?= htmlspecialchars($shop['wc_url'] ?: 'https://…') ?>"
                               value="<?= htmlspecialchars($shop['website_url'] ?? '') ?>">
                    </div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label">Hausfarbe</label>
                        <div style="display:flex;gap:6px;align-items:center">
                            <input type="color" value="<?= htmlspecialchars($shop['design_farbe'] ?: '#2c3e50') ?>" style="width:42px;height:34px;padding:2px"
                                   oninput="this.nextElementSibling.value = this.value">
                            <input type="text" name="design_farbe" class="erp-input" maxlength="7" pattern="#[0-9A-Fa-f]{6}" placeholder="#2c3e50"
                                   value="<?= htmlspecialchars($shop['design_farbe'] ?? '') ?>" style="width:100px"
                                   oninput="if (/^#[0-9A-Fa-f]{6}$/.test(this.value)) this.previousElementSibling.value = this.value">
                        </div>
                    </div>
                    <div style="grid-column:span 2;font-size:11px;color:var(--color-text-muted)">
                        Website leer = Shop-Adresse oben. Die Hausfarbe nutzen Newsletter, Anmelde-/Abmeldeseiten und Bestätigungs-Mails.
                    </div>
                </div>
                <div style="display:grid;grid-template-columns:120px 1fr 1fr 120px auto;gap:12px;align-items:end;margin-top:10px">
                    <div></div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label">Farbfelder pro Reihe – Computer</label>
                        <select name="farbfelder_reihe" class="erp-input">
                            <?php for ($n = 4; $n <= 12; $n++): ?>
                                <option value="<?= $n ?>" <?= (int)($shop['farbfelder_reihe'] ?? 6) === $n ? 'selected' : '' ?>><?= $n ?><?= $n === 6 ? ' (Standard)' : '' ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label">Farbfelder pro Reihe – Handy</label>
                        <select name="farbfelder_reihe_handy" class="erp-input">
                            <?php for ($n = 3; $n <= 8; $n++): ?>
                                <option value="<?= $n ?>" <?= (int)($shop['farbfelder_reihe_handy'] ?? 4) === $n ? 'selected' : '' ?>><?= $n ?><?= $n === 4 ? ' (Standard)' : '' ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div style="grid-column:span 2;font-size:11px;color:var(--color-text-muted)">
                        Farbauswahl auf der Produktseite (Bilder der Farben). Das Fenster ist immer gleich hoch: mehr pro Reihe = kleinere Felder, mehr Farben auf einen Blick. Wird beim Speichern an den Shop geschickt (NAHTLOS Connector ab 1.15.0).
                    </div>
                </div>
                <div style="display:grid;grid-template-columns:120px 1fr 1fr 120px auto;gap:12px;align-items:end;margin-top:10px">
                    <div></div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label">Lieferzeit lagernd</label>
                        <input type="text" name="lieferzeit_lager_text" class="erp-input" maxlength="50" placeholder="2–4 Werktage"
                               value="<?= htmlspecialchars($shop['lieferzeit_lager_text'] ?? '2–4 Werktage') ?>">
                    </div>
                    <div style="margin:0;display:grid;grid-template-columns:1fr 1fr;gap:8px">
                        <div class="form-group" style="margin:0">
                            <label class="form-label" title="Werktage, die zur Lieferzeit des Lieferanten dazukommen">Bearbeitung</label>
                            <input type="number" name="bearbeitungszeit_tage" class="erp-input" min="0" max="60" style="width:100%"
                                   value="<?= (int)($shop['bearbeitungszeit_tage'] ?? 4) ?>">
                        </div>
                        <div class="form-group" style="margin:0">
                            <label class="form-label" title="Werktage, wenn beim Lieferanten nichts eingetragen ist">Standard</label>
                            <input type="number" name="ersatz_lieferzeit_tage" class="erp-input" min="1" max="365" style="width:100%"
                                   value="<?= (int)($shop['ersatz_lieferzeit_tage'] ?? 14) ?>">
                        </div>
                    </div>
                    <div style="grid-column:span 2;font-size:11px;color:var(--color-text-muted)">
                        In Werktagen. Nicht lagernde Artikel mit Überverkauf: Lieferzeit des Standard-Lieferanten + Bearbeitungszeit; ist beim Lieferanten nichts eingetragen (oder am Artikel „Standard“ gewählt), gilt die Standard-Lieferzeit. Erscheint im Shop (Produktseite, Warenkorb, Mails) und auf Belegen.
                    </div>
                </div>
            </form>
        <?php endforeach; ?>
    </div>
    <script src="<?= BASE_PATH ?>/js/einstellungen_kanal_test.js?v=<?= filemtime(__DIR__ . '/../js/einstellungen_kanal_test.js') ?>"></script>

<?php elseif ($aktTab === 'shopsync'): ?>
    <!-- ═══════════ TAB: SHOP-SYNCHRONISIERUNG ═══════════ -->
    <?php
    require_once __DIR__ . '/../../src/modules/shop/ShopSyncRepository.php';
    require_once __DIR__ . '/shop_sync_aktivitaeten_render.php';
    $syncShops = array_filter($shops, fn($sh) => !empty($sh['wc_url']) && !empty($sh['wc_key']) && !empty($sh['wc_secret']));

    $letzteLaeufe = $db->query("
        SELECT a.referenz_id AS shop_id, a.aktion, a.details, a.erstellt_am, a.stufe
        FROM aktivitaeten a
        WHERE a.referenz_tabelle = 'shops'
          AND a.aktion IN ('shop.sync_lauf', 'shop.cron_fehler', 'shop.komplettabgleich_gestartet',
                            'shop.bilder_ftp_gestartet', 'shop.reconcile_gestartet', 'shop.bilder_export_gestartet')
        ORDER BY a.erstellt_am DESC
        LIMIT 40
    ")->fetchAll(PDO::FETCH_ASSOC);
    $laeufeProShop = [];
    foreach ($letzteLaeufe as $lauf) {
        $laeufeProShop[(int)$lauf['shop_id']][] = $lauf;
    }

    // Badge am "Fehler abgleichen"-Button -- nur 'error'-Zeilen OHNE external_id
    // zählen (der eigentliche Unklar-Fall, siehe ShopSyncService::reconciliereOffeneFehler()),
    // eine fehlgeschlagene UPDATE-Zeile (external_id vorhanden) ist kein Duplikat-Risiko.
    $offeneFehlerProShop = $db->query("
        SELECT shop_id, COUNT(*) AS anzahl
        FROM artikel_shops
        WHERE sync_status = 'error' AND external_id IS NULL
        GROUP BY shop_id
    ")->fetchAll(PDO::FETCH_KEY_PAIR);
    ?>

    <?php if (empty($syncShops)): ?>
        <div class="card"><div style="padding:20px;color:var(--color-text-muted)">Noch kein Shop mit vollständiger WooCommerce-Anbindung (URL + Key + Secret) im Tab "Kanäle" hinterlegt.</div></div>
    <?php endif; ?>

    <?php foreach ($syncShops as $sh): ?>
        <div class="card" style="margin-bottom:16px" data-shopsync-card data-shop-id="<?= $sh['id'] ?>">
            <div class="card-header" style="display:flex;justify-content:space-between;align-items:center">
                <span><?= htmlspecialchars($sh['name']) ?> <code style="font-size:11px;color:var(--color-text-muted)"><?= htmlspecialchars($sh['slug']) ?></code></span>
                <span data-status-badge style="font-size:11px;padding:2px 8px;border-radius:10px;
                    <?= $sh['bulk_import_aktiv'] ? 'background:#fff3e0;color:#e67e22' : ($sh['sync_pausiert'] ? 'background:#f5f5f5;color:var(--color-text-muted)' : 'background:var(--color-success-bg,#e8f5e9);color:var(--color-success)') ?>">
                    <?= $sh['bulk_import_aktiv'] ? 'Vorgang läuft…' : ($sh['sync_pausiert'] ? 'Automatischer Sync pausiert' : 'Bereit') ?>
                </span>
            </div>
            <div style="padding:16px;display:flex;gap:16px;align-items:end;flex-wrap:wrap">
                <div class="form-group" style="margin:0">
                    <label class="form-label">Batch-Größe</label>
                    <input type="number" data-batch-groesse class="erp-input" value="200" min="1" style="width:100px">
                </div>
                <label style="font-size:13px;cursor:pointer;display:flex;align-items:center;gap:6px;padding-bottom:8px">
                    <input type="checkbox" data-mit-bildern checked>
                    mit Bildern
                </label>
                <label style="display:flex;align-items:center;gap:4px;font-size:12px" title="Sonst überträgt der Komplettabgleich nur Artikel, die sich seit dem letzten Abgleich geändert haben. Angehakt gehen alle Artikel dieses Shops neu hinaus (dauert entsprechend länger) – z. B. nach einem Update, das neue Angaben wie die Lieferzeit mitschickt.">
                    <input type="checkbox" data-alle-neu>
                    alle Artikel neu
                </label>
                <button type="button" class="btn btn-primary btn-sm" data-btn-start
                    <?= $sh['bulk_import_aktiv'] ? 'disabled' : '' ?>>Komplettabgleich starten</button>
                <button type="button" class="btn btn-danger btn-sm" data-btn-abbrechen
                    style="<?= $sh['bulk_import_aktiv'] ? '' : 'display:none' ?>" title="Laufenden Vorgang beenden (nach dem aktuellen Paket)">⏹ Abbrechen</button>
                <button type="button" class="btn btn-secondary btn-sm" data-btn-pause data-pausiert="<?= $sh['sync_pausiert'] ?>">
                    <?= $sh['sync_pausiert'] ? 'Automatischen Sync fortsetzen' : 'Automatischen Sync pausieren' ?>
                </button>
                <div style="font-size:11px;color:var(--color-text-muted)">
                    Der 15-Minuten-Cron läuft unabhängig weiter (kleine Häppchen) — der Komplettabgleich hier holt einen großen Rückstau zügig auf und pausiert bei Bedarf automatisch bei einer Rate-Limit-Sperre.
                </div>
            </div>
            <div style="padding:0 16px 16px;display:flex;gap:16px;align-items:end;flex-wrap:wrap;border-top:1px solid var(--color-border);padding-top:16px">
                <div class="form-group" style="margin:0;flex:1;min-width:280px">
                    <label class="form-label">Bilder-Basis-URL (nach FTP-Upload von <code>public/uploads/artikel/</code>)</label>
                    <input type="text" data-bilder-basis-url class="erp-input" style="width:100%"
                        placeholder="https://mealana.at/wp-content/uploads/mealana-erstimport"
                        value="<?= htmlspecialchars($sh['bilder_basis_url'] ?? '') ?>">
                </div>
                <button type="button" class="btn btn-secondary btn-sm" data-btn-bilder-ftp
                    <?= $sh['bulk_import_aktiv'] ? 'disabled' : '' ?>>Bilder-Verknüpfung starten</button>
            </div>
            <div style="padding:0 16px 16px;display:flex;gap:16px;align-items:center;flex-wrap:wrap;border-top:1px solid var(--color-border);padding-top:16px">
                <button type="button" class="btn btn-secondary btn-sm" data-btn-reconcile
                    <?= $sh['bulk_import_aktiv'] ? 'disabled' : '' ?>>Fehler abgleichen<?php
                        $offeneFehler = (int)($offeneFehlerProShop[$sh['id']] ?? 0);
                        if ($offeneFehler > 0): ?> <span style="background:#e67e22;color:#fff;border-radius:10px;padding:1px 7px;font-size:11px;margin-left:4px"><?= $offeneFehler ?></span><?php endif; ?></button>
                <div style="font-size:11px;color:var(--color-text-muted);max-width:340px">
                    Prüft 'error'-Artikel per SKU gegen WooCommerce -- manchmal hat der Shop trotz Timeout/502 doch schon angelegt, nur unsere Rückmeldung kam nicht an.
                </div>
                <div style="flex:1"></div>
                <button type="button" class="btn btn-secondary btn-sm" data-btn-bilder-export
                    <?= $sh['bulk_import_aktiv'] ? 'disabled' : '' ?>>Bilder-Teilexport starten</button>
                <div style="font-size:11px;color:var(--color-text-muted);max-width:280px">
                    Kopiert nur die Bilder der für diesen Shop aktiven Artikel nach <code>storage/shop_export/<?= htmlspecialchars($sh['slug']) ?>/artikel/</code> -- praktisch bei einem Teilsortiment, spart unnötigen FTP-Upload.
                </div>
            </div>
            <pre data-log-tail style="display:<?= $sh['bulk_import_aktiv'] ? 'block' : 'none' ?>;margin:0 16px 16px;padding:10px 12px;background:#1e1e1e;color:#d4d4d4;font-size:11px;max-height:220px;overflow:auto;border-radius:4px"></pre>

            <div data-aktivitaeten-block style="border-top:1px solid var(--color-border);padding:10px 16px;<?= empty($laeufeProShop[$sh['id']]) ? 'display:none' : '' ?>">
                <div style="font-size:11px;color:var(--color-text-muted);margin-bottom:6px">Letzte Cron-/Komplettabgleich-Aktivität</div>
                <div data-aktivitaeten-liste><?= renderShopSyncAktivitaetenZeilen($laeufeProShop[$sh['id']] ?? []) ?></div>
            </div>
        </div>
    <?php endforeach; ?>

    <script>
    (function() {
        function poll(card, shopId, logName) {
            fetch('shop_sync_status.php?shop_id=' + shopId + '&log=' + encodeURIComponent(logName || ''))
                .then(r => r.json())
                .then(d => {
                    if (!d.erfolg) return;
                    const badge     = card.querySelector('[data-status-badge]');
                    const pre       = card.querySelector('[data-log-tail]');
                    const btnStart  = card.querySelector('[data-btn-start]');
                    const btnBilder = card.querySelector('[data-btn-bilder-ftp]');
                    const btnReconcile    = card.querySelector('[data-btn-reconcile]');
                    const btnBilderExport = card.querySelector('[data-btn-bilder-export]');
                    if (d.log_tail) {
                        pre.style.display = 'block';
                        pre.textContent = d.log_tail;
                        pre.scrollTop = pre.scrollHeight;
                    }
                    const aktBlock = card.querySelector('[data-aktivitaeten-block]');
                    const aktListe = card.querySelector('[data-aktivitaeten-liste]');
                    if (d.aktivitaeten_html !== undefined) {
                        aktListe.innerHTML = d.aktivitaeten_html;
                        aktBlock.style.display = d.aktivitaeten_html ? '' : 'none';
                    }
                    if (d.laeuft) {
                        badge.textContent = 'Vorgang läuft…';
                        badge.style.background = '#fff3e0';
                        badge.style.color = '#e67e22';
                        btnStart.disabled = true;
                        card.querySelector('[data-btn-abbrechen]').style.display = '';
                        btnBilder.disabled = true;
                        btnReconcile.disabled = true;
                        btnBilderExport.disabled = true;
                        // d.log: falls logName leer war (z.B. nach Seiten-Reload),
                        // hat shop_sync_status.php den Namen aus der DB nachgeliefert --
                        // ab jetzt direkt verwenden statt jedes Mal neu nachzuschlagen.
                        setTimeout(() => poll(card, shopId, d.log || logName), 3000);
                    } else {
                        badge.textContent = 'Bereit';
                        badge.style.background = 'var(--color-success-bg,#e8f5e9)';
                        badge.style.color = 'var(--color-success)';
                        btnStart.disabled = false;
                        card.querySelector('[data-btn-abbrechen]').style.display = 'none';
                        btnBilder.disabled = false;
                        btnReconcile.disabled = false;
                        btnBilderExport.disabled = false;
                    }
                });
        }

        document.querySelectorAll('[data-shopsync-card]').forEach(card => {
            const shopId = card.dataset.shopId;

            card.querySelector('[data-btn-start]').addEventListener('click', () => {
                const batch  = card.querySelector('[data-batch-groesse]').value || 200;
                const bilder = card.querySelector('[data-mit-bildern]').checked ? '1' : '0';
                const body = new FormData();
                body.append('shop_id', shopId);
                body.append('batch_groesse', batch);
                body.append('mit_bildern', bilder);
                body.append('alle_neu', card.querySelector('[data-alle-neu]').checked ? '1' : '0');
                fetch('shop_sync_start.php', { method: 'POST', body })
                    .then(r => r.json())
                    .then(d => {
                        if (!d.erfolg) { alert(d.meldung); return; }
                        poll(card, shopId, d.log);
                    });
            });

            card.querySelector('[data-btn-bilder-ftp]').addEventListener('click', () => {
                const basisUrl = card.querySelector('[data-bilder-basis-url]').value.trim();
                const body = new FormData();
                body.append('shop_id', shopId);
                body.append('basis_url', basisUrl);
                fetch('shop_sync_bilder_ftp_start.php', { method: 'POST', body })
                    .then(r => r.json())
                    .then(d => {
                        if (!d.erfolg) { alert(d.meldung); return; }
                        poll(card, shopId, d.log);
                    });
            });

            card.querySelector('[data-btn-reconcile]').addEventListener('click', () => {
                const body = new FormData();
                body.append('shop_id', shopId);
                fetch('shop_sync_reconcile_start.php', { method: 'POST', body })
                    .then(r => r.json())
                    .then(d => {
                        if (!d.erfolg) { alert(d.meldung); return; }
                        poll(card, shopId, d.log);
                    });
            });

            card.querySelector('[data-btn-bilder-export]').addEventListener('click', () => {
                const body = new FormData();
                body.append('shop_id', shopId);
                fetch('shop_sync_bilder_export_start.php', { method: 'POST', body })
                    .then(r => r.json())
                    .then(d => {
                        if (!d.erfolg) { alert(d.meldung); return; }
                        poll(card, shopId, d.log);
                    });
            });

            card.querySelector('[data-btn-abbrechen]').addEventListener('click', () => {
                if (!confirm('Laufenden Vorgang abbrechen? Er endet nach dem aktuellen Paket; der automatische Sync macht später weiter.')) return;
                const body = new FormData();
                body.append('shop_id', shopId);
                fetch('shop_sync_abbrechen.php', { method: 'POST', body })
                    .then(r => r.json())
                    .then(d => { alert(d.meldung || (d.erfolg ? 'OK' : 'Fehler')); poll(card, shopId, ''); });
            });

            card.querySelector('[data-btn-pause]').addEventListener('click', () => {
                const btn = card.querySelector('[data-btn-pause]');
                const neuerStatus = btn.dataset.pausiert === '1' ? '0' : '1';
                const body = new FormData();
                body.append('shop_id', shopId);
                body.append('pausiert', neuerStatus);
                fetch('shop_sync_pause.php', { method: 'POST', body })
                    .then(r => r.json())
                    .then(d => {
                        if (!d.erfolg) { alert(d.meldung || 'Fehler'); return; }
                        btn.dataset.pausiert = neuerStatus;
                        btn.textContent = neuerStatus === '1' ? 'Automatischen Sync fortsetzen' : 'Automatischen Sync pausieren';
                        const badge = card.querySelector('[data-status-badge]');
                        if (btn.closest('[data-shopsync-card]').querySelector('[data-btn-start]').disabled) return; // läuft gerade, Badge bleibt orange
                        badge.textContent = neuerStatus === '1' ? 'Automatischer Sync pausiert' : 'Bereit';
                        badge.style.background = neuerStatus === '1' ? '#f5f5f5' : 'var(--color-success-bg,#e8f5e9)';
                        badge.style.color = neuerStatus === '1' ? 'var(--color-text-muted)' : 'var(--color-success)';
                    });
            });

            // Läuft von einem früheren Start (z.B. Seite neu geladen) noch was?
            // Ohne bekannten Log-Dateinamen weiter -- Status-Endpunkt liefert
            // dann einfach keinen log_tail, "läuft"-Flag funktioniert trotzdem.
            if (card.querySelector('[data-btn-start]').disabled) {
                poll(card, shopId, '');
            }
        });
    })();
    </script>

    <div class="card" style="margin-top:4px">
        <div class="card-header">Bilder per FTP statt Byte-Upload (schneller Weg für große Bildmengen)</div>
        <div style="padding:16px;font-size:12px;line-height:1.6;color:var(--color-text-muted)">
            Der Komplettabgleich oben lädt Bilder standardmäßig einzeln per Byte-Upload hoch (langsam,
            ca. 0,4s Pause je Bild). Bei sehr vielen Bildern geht es schneller: "ohne Bilder" abgleichen,
            dann den kompletten lokalen Ordner <code>public/uploads/artikel/</code> <strong>1:1</strong> per FTP auf den
            Webserver kopieren (Ordnerstruktur und Dateinamen müssen exakt gleich bleiben — die Zuordnung
            läuft über Artikel-ID + Dateiname, kein Umbenennen/Umsortieren). Danach bei jedem Shop oben
            die Bilder-Basis-URL eintragen (die Adresse, unter der der hochgeladene <code>artikel/</code>-Ordner
            beim jeweiligen Shop erreichbar ist, z.B. <code>https://mealana.at/wp-content/uploads/mealana-erstimport</code>)
            und auf "Bilder-Verknüpfung starten" klicken — läuft im Hintergrund genau wie der
            Komplettabgleich, kein Kommandozeilen-Zugriff mehr nötig. Bereits verknüpfte
            Bilder werden dabei automatisch übersprungen — der ganze Ordner kann also jederzeit gefahrlos
            erneut hochgeladen/laufen gelassen werden. Voraussetzung: der Text-Sync muss für die Artikel
            schon gelaufen sein (ohne WooCommerce-Produkt-ID kann kein Bild angehängt werden).
            <br><br>
            <strong>Kleinerer Shop mit nur einem Teilsortiment?</strong> Statt den kompletten Ordner
            hochzuladen (unnötig viel Datenvolumen, wenn der Shop nur einen Bruchteil aller Artikel führt):
            "Bilder-Teilexport starten" oben kopiert lokal nur die Bilder-Ordner der Artikel, die für
            diesen Shop im Kanal aktiv sind, nach <code>storage/shop_export/&lt;shop-slug&gt;/artikel/</code>
            — nur diesen (kleineren) Ordner per FTP hochladen. Genauso per Kommandozeile möglich:
            <code>php scripts/bilder_export_fuer_shop.php &lt;shop-slug&gt;</code>.
            <br><br>
            <strong>Nach einem großen Lauf bleiben Fehler stehen?</strong> "Fehler abgleichen" oben prüft
            jede offene Fehler-Zeile per Artikelnummer gegen WooCommerce — bei einem Timeout oder einem
            502 vom Hosting hat WooCommerce das Objekt oft trotzdem fertig angelegt, nur unsere
            Rückmeldung ist nicht angekommen. Echte Treffer werden automatisch nachgetragen, alles
            andere bleibt unangetastet für einen erneuten Sync-Versuch.
            <br><br>
            <strong>Server überlastet (502/503/504/508 oder Zeitüberschreitung)?</strong> Der Komplettabgleich wartet
            von selbst (1 Min., dann 2, 4 … bis 10 Min.), halbiert die Paketgröße und sucht neue Artikel mit
            unklarem Stand vor dem erneuten Anlegen per Artikelnummer im Shop, damit nichts doppelt angelegt wird.
            Nach 6 Überlastungen in Folge gibt er auf, der automatische Sync macht später weiter.
            „Automatischen Sync pausieren“ beendet einen laufenden Komplettabgleich nach dem aktuellen Durchlauf.
        </div>
    </div>

<?php elseif ($aktTab === 'mail'): ?>
    <!-- ═══════════ TAB: MAIL / SMTP ═══════════ -->
    <form method="post" action="speichern.php">
        <input type="hidden" name="tab" value="mail">

        <div class="card" style="margin-bottom:12px">
            <div class="card-header">SMTP-Konfiguration</div>
            <div style="padding:16px;display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px">

                <div class="form-group" style="grid-column:1/3">
                    <label class="form-label">SMTP-Host (z.B. smtp.gmx.at)</label>
                    <input type="text" name="mail_smtp_host" class="erp-input" value="<?= $s('mail_smtp_host') ?>" placeholder="smtp.gmx.at">
                </div>
                <div class="form-group">
                    <label class="form-label">Port</label>
                    <input type="number" name="mail_smtp_port" class="erp-input" value="<?= $s('mail_smtp_port', '587') ?>" style="width:100px">
                </div>
                <div class="form-group">
                    <label class="form-label">Benutzername (meist E-Mail-Adresse)</label>
                    <input type="text" name="mail_smtp_user" class="erp-input" value="<?= $s('mail_smtp_user') ?>" autocomplete="off">
                </div>
                <div class="form-group">
                    <label class="form-label">Passwort</label>
                    <input type="password" name="mail_smtp_pass" class="erp-input"
                        value="<?= $s('mail_smtp_pass') ?>" autocomplete="new-password"
                        placeholder="<?= ($rows['mail_smtp_pass'] ?? '') ? '(gespeichert — leer lassen zum Beibehalten)' : '' ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Verschlüsselung</label>
                    <select name="mail_smtp_encryption" class="erp-select">
                        <?php foreach (['tls' => 'TLS (Port 587)', 'ssl' => 'SSL (Port 465)', '' => 'Keine'] as $val => $lbl): ?>
                            <option value="<?= $val ?>" <?= ($rows['mail_smtp_encryption'] ?? 'tls') === $val ? 'selected' : '' ?>><?= $lbl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom:12px">
            <div class="card-header">Absender</div>
            <div style="padding:16px;display:grid;grid-template-columns:1fr 1fr;gap:12px">
                <div class="form-group">
                    <label class="form-label">Absender-Name</label>
                    <input type="text" name="mail_from_name" class="erp-input" value="<?= $s('mail_from_name', Firma::name()) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Absender-Adresse</label>
                    <input type="email" name="mail_from_address" class="erp-input" value="<?= $s('mail_from_address') ?>">
                </div>
                <div class="form-group" style="grid-column:1/-1">
                    <label style="font-size:13px;cursor:pointer;display:flex;align-items:center;gap:8px">
                        <input type="checkbox" name="mail_aktiv" value="1" <?= ($rows['mail_aktiv'] ?? '0') === '1' ? 'checked' : '' ?>>
                        <span>Mailversand aktiv (deaktiviert = Mails werden nicht versendet, außer Test-Adresse ist gesetzt)</span>
                    </label>
                </div>
                <div class="form-group" style="grid-column:1/-1">
                    <label class="form-label">Test-Adresse (optional)</label>
                    <input type="email" name="mail_test_adresse" class="erp-input"
                        value="<?= htmlspecialchars($rows['mail_test_adresse'] ?? '') ?>"
                        placeholder="z.B. jacky@mealana.at"
                        style="max-width:280px">
                    <div style="font-size:12px;color:var(--color-text-muted);margin-top:4px">
                        Wenn Mailversand deaktiviert und eine Test-Adresse eingetragen ist:
                        Mails werden an diese Adresse umgeleitet (Betreff enthält den echten Empfänger).
                    </div>
                </div>
            </div>
        </div>

        <div style="display:flex;justify-content:flex-end">
            <button type="submit" class="btn btn-primary">SMTP speichern</button>
        </div>
    </form>

    <div class="card" style="margin-top:12px">
        <div class="card-header">Test-Mail</div>
        <div style="padding:16px;display:flex;gap:12px;align-items:flex-end">
            <div class="form-group" style="margin:0;flex:1">
                <label class="form-label">Empfänger-Adresse für Test</label>
                <input type="email" id="test-empfaenger" class="erp-input"
                    placeholder="z.B. jacky@mealana.at"
                    value="<?= htmlspecialchars($_SESSION['benutzer']['email'] ?? $rows['mail_from_address'] ?? '') ?>">
            </div>
            <button type="button" class="btn btn-secondary" onclick="testMail()" id="test-mail-btn" style="white-space:nowrap">Test-Mail senden</button>
        </div>
        <div id="test-mail-result" style="padding:0 16px 12px;font-size:13px;min-height:20px"></div>
    </div>

    <!-- Absender je Kanal (Migration 229): leere Felder = Standard von oben -->
    <div class="card" style="margin-top:12px">
        <div class="card-header">Absender je Kanal</div>
        <div style="padding:12px 16px 4px;font-size:12px;color:var(--color-text-muted)">
            Kundenmails eines Auftrags (Auftragsbestätigung, Rechnung, Versand, Zahlung, Mahnung, Retoure, Abholung)
            gehen unter dem Absender des Kanals hinaus, aus dem der Auftrag stammt. Die Kontakt-Adresse und die Website
            in der Mail werden dann ebenfalls die des Shops. <strong>Leere Felder = Standard von oben.</strong>
            Ein eigener SMTP-Server wird nur verwendet, wenn beim Kanal ein SMTP-Host steht. Die meisten Mailserver
            erlauben nur die eigene Adresse als Absender, deshalb je Shop-Adresse meist auch deren Zugang eintragen.
            Den Test oben (Empfänger-Feld) mit dem Knopf „Test“ je Kanal schicken.
        </div>
        <?php foreach ($shops as $shop):
            $eigenSmtp = trim((string)($shop['mail_smtp_host'] ?? '')) !== '';
            $absAdr    = trim((string)($shop['mail_from_address'] ?? ''));
        ?>
            <details style="border-top:1px solid var(--color-border)">
                <summary style="padding:10px 16px;cursor:pointer;font-size:13px">
                    <strong><?= htmlspecialchars($shop['name']) ?></strong>
                    <span style="color:var(--color-text-muted)">
                        — <?= $absAdr !== '' ? htmlspecialchars(($shop['mail_from_name'] ?? '') . ' <' . $absAdr . '>') : 'Standard-Absender' ?>
                        · SMTP: <?= $eigenSmtp ? htmlspecialchars($shop['mail_smtp_host']) : 'Standard' ?>
                    </span>
                </summary>
                <form method="post" action="speichern.php" style="padding:4px 16px 14px">
                    <input type="hidden" name="tab" value="mail_kanal">
                    <input type="hidden" name="shop_id" value="<?= (int)$shop['id'] ?>">
                    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px">
                        <div class="form-group">
                            <label class="form-label">Absender-Name</label>
                            <input type="text" name="mail_from_name" class="erp-input" maxlength="100" value="<?= htmlspecialchars($shop['mail_from_name'] ?? '') ?>" placeholder="<?= $s('mail_from_name', Firma::name()) ?>">
                        </div>
                        <div class="form-group" style="grid-column:2/4">
                            <label class="form-label">Absender-Adresse</label>
                            <input type="email" name="mail_from_address" class="erp-input" maxlength="190" value="<?= htmlspecialchars($absAdr) ?>" placeholder="<?= $s('mail_from_address') ?>">
                        </div>
                        <div class="form-group" style="grid-column:1/3">
                            <label class="form-label">SMTP-Host (leer = Standard)</label>
                            <input type="text" name="mail_smtp_host" class="erp-input" value="<?= htmlspecialchars($shop['mail_smtp_host'] ?? '') ?>" placeholder="<?= $s('mail_smtp_host') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Port</label>
                            <input type="number" name="mail_smtp_port" class="erp-input" value="<?= htmlspecialchars((string)($shop['mail_smtp_port'] ?? '')) ?>" placeholder="587" style="width:100px">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Benutzername</label>
                            <input type="text" name="mail_smtp_user" class="erp-input" value="<?= htmlspecialchars($shop['mail_smtp_user'] ?? '') ?>" autocomplete="off">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Passwort</label>
                            <input type="password" name="mail_smtp_pass" class="erp-input" autocomplete="new-password"
                                placeholder="<?= ($shop['mail_smtp_pass'] ?? '') !== '' ? '(gespeichert — leer lassen zum Beibehalten)' : '' ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Verschlüsselung</label>
                            <select name="mail_smtp_encryption" class="erp-select">
                                <?php foreach (['tls' => 'TLS (Port 587)', 'ssl' => 'SSL (Port 465)', '' => 'Keine'] as $val => $lbl): ?>
                                    <option value="<?= $val ?>" <?= ($shop['mail_smtp_encryption'] ?? 'tls') === $val ? 'selected' : '' ?>><?= $lbl ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div style="display:flex;gap:8px;align-items:center;justify-content:flex-end">
                        <span id="test-mail-result-<?= (int)$shop['id'] ?>" style="font-size:13px;margin-right:auto"></span>
                        <button type="button" class="btn btn-secondary btn-sm" id="test-mail-btn-<?= (int)$shop['id'] ?>" onclick="testMail(<?= (int)$shop['id'] ?>)">Test</button>
                        <button type="submit" class="btn btn-primary btn-sm">Speichern</button>
                    </div>
                </form>
            </details>
        <?php endforeach; ?>
    </div>

    <script>
        // shopId 0 = Standard-Absender; sonst Absender des Kanals (gespeicherter Stand, vorher speichern)
        function testMail(shopId = 0) {
            const btn = document.getElementById(shopId ? 'test-mail-btn-' + shopId : 'test-mail-btn');
            const res = document.getElementById(shopId ? 'test-mail-result-' + shopId : 'test-mail-result');
            const label = btn.textContent;
            const an = document.getElementById('test-empfaenger').value.trim();
            btn.disabled = true;
            btn.textContent = 'Sende...';
            res.textContent = '';
            const body = new FormData();
            body.append('test_empfaenger', an);
            body.append('shop_id', shopId);
            fetch('test_mail.php', {
                    method: 'POST',
                    body
                })
                .then(r => r.json())
                .then(d => {
                    res.style.color = d.erfolg ? 'var(--color-success)' : 'var(--color-danger)';
                    res.textContent = d.meldung;
                    btn.disabled = false;
                    btn.textContent = label;
                })
                .catch(() => {
                    res.style.color = 'var(--color-danger)';
                    res.textContent = 'Keine Verbindung zum Server – bitte Netzwerk/WLAN prüfen und nochmal versuchen. Hält es länger an: Server prüfen bzw. Support anrufen.';
                    btn.disabled = false;
                    btn.textContent = label;
                });
        }
    </script>

<?php elseif ($aktTab === 'system'): ?>
    <!-- ═══════════ TAB: SYSTEM ═══════════ -->
    <form method="post" action="speichern.php">
        <input type="hidden" name="tab" value="system">

        <div class="card" style="margin-bottom:12px">
            <div class="card-header">Preisanzeige</div>
            <div style="padding:16px">
                <div class="form-group">
                    <label class="form-label">Preisanzeige in Auftragsformularen</label>
                    <select name="preisanzeige_auftrag" class="erp-select" style="max-width:260px">
                        <?php foreach (['brutto' => 'Brutto', 'netto' => 'Netto', 'beides' => 'Brutto + Netto'] as $val => $lbl): ?>
                            <option value="<?= $val ?>" <?= ($rows['preisanzeige_auftrag'] ?? 'brutto') === $val ? 'selected' : '' ?>><?= $lbl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom:12px" id="verpackungen">
            <div class="card-header">Verpackungen (Kartons, Kuverts, Sackerl)</div>
            <div style="padding:16px">
                <label style="display:flex;gap:8px;align-items:flex-start;margin-bottom:10px">
                    <input type="checkbox" name="verpackung_aktiv" value="1" <?= ($rows['verpackung_aktiv'] ?? '0') === '1' ? 'checked' : '' ?>>
                    <span><strong>Verpackungen erfassen</strong><br>
                        <span style="color:var(--color-text-muted);font-size:12px">Menüpunkt Lager → 📦 Verpackungen; am Packplatz wird beim Abschließen
                        gefragt, welche Verpackung verwendet wurde, und vom Lager abgebucht. Ergibt Nachbestell-Übersicht und ARA-Mengen.</span></span>
                </label>
                <label style="display:flex;gap:8px;align-items:flex-start;margin:0 0 10px 24px">
                    <input type="checkbox" name="verpackung_pflicht" value="1" <?= ($rows['verpackung_pflicht'] ?? '0') === '1' ? 'checked' : '' ?>>
                    <span>Verpackung ist Pflicht <span style="color:var(--color-text-muted);font-size:12px">– ohne Auswahl kann ein Paket nicht abgeschlossen werden</span></span>
                </label>
                <label style="display:flex;gap:8px;align-items:flex-start">
                    <input type="checkbox" name="verpackung_kasse" value="1" <?= ($rows['verpackung_kasse'] ?? '0') === '1' ? 'checked' : '' ?>>
                    <span><strong>Verpackungen an der Kasse</strong><br>
                        <span style="color:var(--color-text-muted);font-size:12px">Verpackungen (z.B. Tragetasche) dürfen auf eine Schnellwahl-Taste und werden wie ein Artikel
                        verkauft – mit Preis oder gratis (Preis 0). Zählt mit in Verbrauch und ARA-Mengen.</span></span>
                </label>
            </div>
        </div>

        <div class="card" style="margin-bottom:12px">
            <div class="card-header">Kundenansprache</div>
            <div style="padding:16px">
                <div class="form-group">
                    <label class="form-label">Kunden werden angesprochen mit</label>
                    <select name="kunden_anrede" class="erp-select" style="max-width:260px">
                        <?php foreach (['du' => 'du („Hallo Anna, deine Bestellung …“)', 'sie' => 'Sie („Sehr geehrte Frau …, Ihre Bestellung …“)'] as $val => $lbl): ?>
                            <option value="<?= $val ?>" <?= ($rows['kunden_anrede'] ?? 'sie') === $val ? 'selected' : '' ?>><?= htmlspecialchars($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div style="color:var(--color-text-muted);font-size:12px;margin-top:4px">
                        Gilt für Mails, Belege (Auftragsbestätigung, Rechnung, Mahnung …), Kassenbon und Kundenanzeige.
                        Lieferanten, Partner, Händler und Mitarbeiter werden immer mit „Sie“ angeschrieben.
                    </div>
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom:12px">
            <div class="card-header">Gutscheine</div>
            <div style="padding:16px">
                <div class="form-group">
                    <label class="form-label">Vorsilbe der Gutscheincodes</label>
                    <input type="text" name="gutschein_vorsilbe" class="erp-input" style="max-width:120px;text-transform:uppercase"
                           maxlength="5" pattern="[A-Za-z0-9]{1,5}" value="<?= htmlspecialchars($rows['gutschein_vorsilbe'] ?? 'GS') ?>">
                    <div style="color:var(--color-text-muted);font-size:12px;margin-top:4px">
                        Neue Gutscheine bekommen Codes wie <strong><?= htmlspecialchars($rows['gutschein_vorsilbe'] ?? 'GS') ?>-XXXX-XXXX-XXXX</strong> (1–5 Buchstaben oder Ziffern).
                        Schon ausgegebene Gutscheine behalten ihren Code und werden an der Kasse weiter erkannt.
                    </div>
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom:12px">
            <div class="card-header">Steuerrecht</div>
            <div style="padding:16px">
                <label style="font-size:13px;cursor:pointer;display:flex;align-items:flex-start;gap:10px">
                    <input type="checkbox" name="kleinunternehmer" value="1" style="margin-top:2px"
                        <?= ($rows['kleinunternehmer'] ?? '0') === '1' ? 'checked' : '' ?>>
                    <div>
                        <div style="font-weight:600">Kleinunternehmer-Modus (§ 6 UStG AT)</div>
                        <div style="color:var(--color-text-muted);font-size:12px;margin-top:2px">
                            Kein Steuerausweis auf Rechnungen · Einkaufspreise werden brutto verbucht ·
                            Hinweis "Kein Steuerausweis gemäß § 6 Abs. 1 Z 27 UStG" erscheint auf Dokumenten
                        </div>
                    </div>
                </label>
            </div>
        </div>

        <div class="card" style="margin-bottom:12px">
            <div class="card-header">Downloads</div>
            <div style="padding:16px">
                <div class="form-group">
                    <label class="form-label">Download-Limit, Vorbelegung neuer Download-Artikel</label>
                    <input type="number" name="download_limit_standard" class="erp-input" style="max-width:120px" min="1"
                        value="<?= htmlspecialchars($rows['download_limit_standard'] ?? '') ?>" placeholder="unbegrenzt">
                    <div style="color:var(--color-text-muted);font-size:12px;margin-top:4px">
                        Wie oft eine Datei je Bestellung heruntergeladen werden darf — leer = unbegrenzt. Gilt nur als Vorschlag beim Anlegen; jeder Download-Artikel kann das einzeln überschreiben.
                    </div>
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom:12px">
            <div class="card-header">Mahnwesen (Rechnungskunden)</div>
            <div style="padding:16px">
                <div style="display:grid;grid-template-columns:repeat(3, minmax(0, 220px));gap:12px">
                    <div class="form-group">
                        <label class="form-label">Erinnerung nach … Tagen</label>
                        <input type="number" name="mahnung_erinnerung_tage" class="erp-input" min="0" value="<?= $s('mahnung_erinnerung_tage', '7') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">1. Mahnung … Tage danach</label>
                        <input type="number" name="mahnung_stufe1_tage" class="erp-input" min="1" value="<?= $s('mahnung_stufe1_tage', '14') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">2. Mahnung … Tage danach</label>
                        <input type="number" name="mahnung_stufe2_tage" class="erp-input" min="1" value="<?= $s('mahnung_stufe2_tage', '14') ?>">
                    </div>
                    <div></div>
                    <div class="form-group">
                        <label class="form-label">Mahngebühr 1. Mahnung (€)</label>
                        <input type="text" name="mahnung_gebuehr_stufe1" class="erp-input" value="<?= $s('mahnung_gebuehr_stufe1', '5.00') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Mahngebühr 2. Mahnung (€)</label>
                        <input type="text" name="mahnung_gebuehr_stufe2" class="erp-input" value="<?= $s('mahnung_gebuehr_stufe2', '10.00') ?>">
                    </div>
                </div>
                <div style="color:var(--color-text-muted);font-size:12px;margin-top:4px">
                    Erinnerung gerechnet ab Fälligkeit der Rechnung, geht automatisch raus. Die Mahnungen werden nur vorgeschlagen
                    und erst unter Verkauf → Mahnwesen freigegeben. Die Frist in der Mahnung = Tage bis zur 2. Mahnung.
                    Vorkasse ist davon nicht betroffen (Erinnerung nach 14, Storno nach 30 Tagen).
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom:12px">
            <div class="card-header">Versand / Lieferschein</div>
            <div style="padding:16px">
                <label style="font-size:13px;cursor:pointer;display:flex;align-items:flex-start;gap:10px">
                    <input type="checkbox" name="lieferschein_charge_anzeigen" value="1" style="margin-top:2px"
                        <?= ($rows['lieferschein_charge_anzeigen'] ?? '0') === '1' ? 'checked' : '' ?>>
                    <div>
                        <div style="font-weight:600">Charge auf Lieferschein anzeigen</div>
                        <div style="color:var(--color-text-muted);font-size:12px;margin-top:2px">
                            Zeigt bei chargenpflichtigen Artikeln die Chargennummer unter der Positionsbezeichnung — z.B. damit Kunden bei Nachbestellung gezielt dieselbe Färbung verlangen können. Intern (Auftrags-Detailseite) ist die Charge immer sichtbar, unabhängig von dieser Einstellung.
                        </div>
                    </div>
                </label>
            </div>
        </div>

        <?php require_once __DIR__ . '/../../src/modules/dokumente/BelegBilder.php'; ?>
        <div class="card" style="margin-bottom:12px">
            <div class="card-header">Artikelbilder auf Belegen</div>
            <div style="padding:16px;display:grid;grid-template-columns:1fr 1fr;gap:4px 24px;font-size:13px">
                <?php foreach (['PDF-Belege' => BelegBilder::BELEGE, 'Mails' => BelegBilder::MAILS] as $gruppe => $typen): ?>
                <div>
                    <div style="font-weight:600;margin-bottom:6px"><?= $gruppe ?></div>
                    <?php foreach ($typen as $typ => $label): ?>
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;margin-bottom:5px">
                        <input type="checkbox" name="beleg_bilder[]" value="<?= $typ ?>" <?= ($rows['beleg_bilder_' . $typ] ?? '0') === '1' ? 'checked' : '' ?>>
                        <?= htmlspecialchars($label) ?>
                    </label>
                    <?php endforeach; ?>
                </div>
                <?php endforeach; ?>
                <div style="grid-column:1/-1;color:var(--color-text-muted);font-size:12px;margin-top:6px">
                    Kleines Vorschaubild des Hauptbilds vor der Bezeichnung (feste Größe). Kind-Artikel ohne eigenes Bild zeigen das Bild des Vaters.
                    Gilt für neu erstellte Belege — schon gespeicherte PDFs bleiben, wie sie sind.
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom:12px">
            <div class="card-header">Kundenanzeige</div>
            <div style="padding:16px">
                <div class="form-group">
                    <label class="form-label">Willkommenstext (Idle-Bildschirm)</label>
                    <input type="text" name="kundenanzeige_willkommenstext" class="erp-input" style="width:100%;max-width:480px"
                        value="<?= htmlspecialchars($rows['kundenanzeige_willkommenstext'] ?? '') ?>"
                        placeholder="Herzlich willkommen bei <?= htmlspecialchars(Firma::name()) ?>!">
                </div>
                <label style="font-size:13px;cursor:pointer;display:flex;align-items:flex-start;gap:10px;margin-top:10px">
                    <input type="checkbox" name="kundenanzeige_qr_aktiv" value="1" style="margin-top:2px"
                        <?= ($rows['kundenanzeige_qr_aktiv'] ?? '0') === '1' ? 'checked' : '' ?>>
                    <div>
                        <div style="font-weight:600">Beleg-QR auf der Kundenanzeige zeigen</div>
                        <div style="color:var(--color-text-muted);font-size:12px;margin-top:2px">
                            Paperless: wählt die Kasse „📱 Beleg per QR“, erscheint der QR-Code links neben dem Betrag, nach dem Abruf ein ✓. Aus = QR nur am Kassenbildschirm.
                        </div>
                    </div>
                </label>
            </div>
        </div>

        <?php $ppSchluessel = $rows['paperless_schluessel'] ?? ''; ?>
        <div class="card" style="margin-bottom:12px">
            <div class="card-header">Paperless — Beleg per QR-Code<?= Lizenz::hat('paperless') ? '' : ' <span style="font-weight:400;color:var(--color-text-muted)">(🔒 nicht lizenziert)</span>' ?></div>
            <div style="padding:16px">
                <div style="display:grid;grid-template-columns:minmax(0,360px) minmax(0,360px);gap:12px">
                    <div class="form-group">
                        <label class="form-label">Adresse der Belegseite</label>
                        <input type="url" name="paperless_url" id="pp-url" class="erp-input" style="width:100%"
                            value="<?= $s('paperless_url') ?>" placeholder="https://beleg.mealana.at">
                    </div>
                    <div class="form-group">
                        <label class="form-label">API-Schlüssel <?= $ppSchluessel !== '' ? '<span style="font-weight:400;color:var(--color-text-muted)">(gespeichert, endet auf …' . htmlspecialchars(substr($ppSchluessel, -4)) . ')</span>' : '' ?></label>
                        <div style="display:flex;gap:6px">
                            <input type="text" name="paperless_schluessel" id="pp-schluessel" class="erp-input" style="flex:1;font-family:monospace;font-size:12px"
                                autocomplete="off" placeholder="<?= $ppSchluessel !== '' ? 'leer lassen = unverändert' : 'Schlüssel eintragen oder erzeugen' ?>">
                            <button type="button" class="btn btn-sm" onclick="ppSchluesselErzeugen()" title="Zufälligen Schlüssel erzeugen">🎲 Erzeugen</button>
                        </div>
                    </div>
                </div>
                <div style="display:flex;align-items:center;gap:10px;margin-top:4px">
                    <button type="button" class="btn btn-sm" id="pp-test-btn" onclick="ppTesten()">Verbindung testen</button>
                    <span id="pp-test-ergebnis" style="font-size:13px"></span>
                </div>
                <div style="color:var(--color-text-muted);font-size:12px;margin-top:10px">
                    Der Kunde scannt an der Kasse einen QR-Code und lädt den A4-Bon als PDF herunter, statt einen Papierbon zu bekommen.
                    Die Belegseite (Ordner <code>beleg-portal</code>) läuft am eigenen Webspace; dort in <code>config.php</code> denselben
                    API-Schlüssel eintragen. Gespeichert werden nur Beleg-Daten, keine Kundendaten. Nicht gescannte Belege löscht die Kasse nach 60 Sekunden
                    (Sicherheitsnetz 24 h), abgerufene bleiben 30 Tage.
                </div>
            </div>
        </div>
        <script>
        function ppSchluesselErzeugen() {
            const b = new Uint8Array(32);
            crypto.getRandomValues(b);
            document.getElementById('pp-schluessel').value = Array.from(b, x => x.toString(16).padStart(2, '0')).join('');
        }
        function ppTesten() {
            const btn = document.getElementById('pp-test-btn'), res = document.getElementById('pp-test-ergebnis');
            const fd = new FormData();
            fd.append('url', document.getElementById('pp-url').value);
            fd.append('schluessel', document.getElementById('pp-schluessel').value);
            btn.disabled = true; res.style.color = 'var(--color-text-muted)'; res.textContent = 'Prüfe …';
            fetch('paperless_test.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(d => { res.style.color = d.erfolg ? 'var(--color-success)' : 'var(--color-danger)'; res.textContent = d.meldung; })
                .catch(() => { res.style.color = 'var(--color-danger)'; res.textContent = 'Keine Verbindung zum Server – bitte Netzwerk/WLAN prüfen und nochmal versuchen. Hält es länger an: Server prüfen bzw. Support anrufen.'; })
                .finally(() => { btn.disabled = false; });
        }
        </script>

        <div style="display:flex;justify-content:flex-end">
            <button type="submit" class="btn btn-primary">System-Einstellungen speichern</button>
        </div>
    </form>
<?php elseif ($aktTab === 'kassen'): ?>
    <!-- ═══════════ TAB: KASSEN ═══════════ -->
    <?php
    $kassen = $db->query("
    SELECT k.*, l.name AS lager_name
    FROM kassen k
    LEFT JOIN lager l ON l.id = k.lager_id
    ORDER BY k.id
")->fetchAll(PDO::FETCH_ASSOC);

    $bons = $db->query("
    SELECT 
        kb.id,
        kb.kasse_id,
        kb.bon_nr,
        kb.typ,
        kb.bruttobetrag,
        b.formularname,
        kb.erstellt_am,
        kb.gedruckt
    FROM kassen_bons kb 
    JOIN benutzer b ON b.id = kb.benutzer_id
    WHERE kb.typ IN ('z_bon','x_bon')
    ORDER BY kb.erstellt_am DESC
")->fetchAll();

    $bonsByKasse = [];
    foreach ($bons as $bon) {
        $bonsByKasse[$bon['kasse_id']][] = $bon;
    }
    ?>

    <div style="display:flex;justify-content:flex-end;margin-bottom:12px">
        <a href="kasse_edit.php?neu=1" class="btn btn-primary btn-sm">+ Neue Kasse</a>
    </div>

    <div class="card">
        <div class="card-header">Registrierkassen</div>
        <table class="erp-table" style="width:100%">
            <thead>
                <tr>
                    <th style="width:60px">Nr.</th>
                    <th>Name</th>
                    <th>Lager</th>
                    <th style="width:100px">Modus</th>
                    <th style="width:80px">RKSV-ID</th>
                    <th style="width:60px">Bon-Logo</th>
                    <th style="width:60px">Aktiv</th>
                    <th style="width:80px"></th>
                    <th style="width:80px"></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($kassen as $k): ?>
                    <tr>
                        <td><code><?= htmlspecialchars($k['kasse_nr']) ?></code></td>
                        <td><?= htmlspecialchars($k['name']) ?></td>
                        <td><?= htmlspecialchars($k['lager_name'] ?? '—') ?></td>
                        <td>
                            <span style="font-size:11px;padding:2px 8px;border-radius:10px;
                        background:<?= $k['modus'] === 'online' ? 'var(--color-success-bg,#e8f5e9)' : '#fff3e0' ?>;
                        color:<?= $k['modus'] === 'online' ? 'var(--color-success)' : '#e67e22' ?>">
                                <?= $k['modus'] === 'online' ? 'Online' : 'Offline' ?>
                            </span>
                        </td>
                        <td style="font-size:12px;color:var(--color-text-muted)"><?= htmlspecialchars($k['rksv_kassen_id'] ?? '—') ?></td>
                        <td style="text-align:center"><?= $k['bon_logo'] ? '✓' : '—' ?></td>
                        <td style="text-align:center"><?= $k['aktiv'] ? '✓' : '—' ?></td>
                        <td>
                            <a href="kasse_edit.php?id=<?= $k['id'] ?>" class="btn btn-secondary btn-sm">Bearbeiten</a>
                        </td>
                        <td>
                            <button onclick="var el=document.getElementById('bons-<?= $k['id'] ?>');el.style.display=el.style.display==='none'?'table-row':'none'">▼ Bons</button>
                        </td>
                    </tr>
                    <tr id="bons-<?= $k['id'] ?>" style="display:none">
                        <?php if (empty($bonsByKasse[$k['id']])) { ?>
                            <!-- hier: if leer, sonst Mini-Tabelle -->
                            <td colspan="9" style="text-align:center;color:var(--color-text-muted);padding:20px">Noch keine X/Z-Bons erzeugt.</td>
                        <?php } else { ?>
                            <td colspan="9">
                                <table class="erp-table" style="width:100%">
                                    <thead>
                                        <tr>
                                            <th>X/Z-Bon</th>
                                            <th>Bonnummer</th>
                                            <th>Datum</th>
                                            <th>Bruttobetrag</th>
                                            <th>Benutzer</th>
                                            <th>gedruckt</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($bonsByKasse[$k['id']] as $bons): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($bons['typ'] === 'x_bon' ? 'X-Bon' : 'Z-Bon') ?></td>
                                                <td><?= htmlspecialchars($bons['bon_nr']) ?></td>
                                                <td><?= htmlspecialchars($bons['erstellt_am']) ?></td>
                                                <td><?= htmlspecialchars(number_format($bons['bruttobetrag'], 2, ',', '.') . ' €') ?></td>
                                                <td><?= htmlspecialchars($bons['formularname'] ?? '—') ?></td>
                                                <td><?= htmlspecialchars($bons['gedruckt'] ? '✓' : '—') ?></td>
                                                <td>
                                                    <a href="<?= BASE_PATH ?>/kasse/bon_druck.php?id=<?= $bons['id'] ?>" target="_blank"
                                                        class="btn btn-secondary btn-sm">
                                                        X/Z-Bon <?= htmlspecialchars($bons['bon_nr']) ?> drucken
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </td>

                        <?php } ?>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($kassen)): ?>
                    <tr>
                        <td colspan="9" style="text-align:center;color:var(--color-text-muted);padding:20px">Noch keine Kassen angelegt.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($aktTab === 'nummernkreise'): ?>
    <!-- ═══════════ TAB: NUMMERNKREISE ═══════════ -->
    <?php
    $nummernTypLabels = [
        'auftrag'      => 'Auftrag',
        'rechnung'     => 'Rechnung',
        'gutschrift'   => 'Gutschrift',
        'lieferschein' => 'Lieferschein',
        'mietrechnung' => 'Mietrechnung',
        'abrechnung'   => 'Abrechnung (Partner)',
        'pickliste'    => 'Pickliste',
    ];
    $dokNummern = $db->query("SELECT * FROM dokument_nummern ORDER BY typ, kuerzel, jahr DESC")->fetchAll(PDO::FETCH_ASSOC);

    // Verkauf/Storno: Zähler je Kasse+Jahr; Z-Bon: eigener Kreis je Kasse (KassenService)
    require_once __DIR__ . '/../../src/modules/kasse/KassenService.php';
    $kassenSvc = new KassenService();
    $kassenBonStand = $db->query("SELECT id, kasse_nr, name FROM kassen WHERE aktiv = 1 ORDER BY kasse_nr")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($kassenBonStand as &$kb) {
        $kb['letzte_nr']  = $kassenSvc->letzteBelegLaufnummer((int)$kb['id'], (int)date('Y'));
        $kb['naechste_z'] = $kassenSvc->naechsteZBonNr((int)$kb['id']);
    }
    unset($kb);
    ?>

    <div class="card" style="margin-bottom:12px">
        <div class="card-header">Dokument-Nummernkreise (Auftrag, Rechnung, Gutschrift, ...)</div>
        <table class="erp-table" style="width:100%">
            <thead>
                <tr>
                    <th>Typ</th>
                    <th style="width:90px">Shop-Kürzel</th>
                    <th style="width:80px">Jahr</th>
                    <th style="width:100px">Präfix</th>
                    <th style="width:120px">Letzte Nr.</th>
                    <th style="width:200px">Nächste Nummer wäre</th>
                    <th style="width:100px"></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($dokNummern as $dn): ?>
                <tr>
                    <td><?= htmlspecialchars($nummernTypLabels[$dn['typ']] ?? $dn['typ']) ?></td>
                    <td><?= $dn['kuerzel'] !== '' ? '<code>' . htmlspecialchars($dn['kuerzel']) . '</code>' : '<span style="color:var(--color-text-muted)">–</span>' ?></td>
                    <td><?= (int) $dn['jahr'] ?></td>
                    <td><code><?= htmlspecialchars($dn['praefix']) ?></code></td>
                    <td><?= (int) $dn['letzt_nr'] ?></td>
                    <td style="font-family:monospace;color:var(--color-text-muted)">
                        <?= htmlspecialchars($dn['praefix']) ?>-<?= $dn['kuerzel'] !== '' ? htmlspecialchars($dn['kuerzel']) . '-' : '' ?><?= (int) $dn['jahr'] ?>-<?= str_pad((string)($dn['letzt_nr'] + 1), 5, '0', STR_PAD_LEFT) ?>
                    </td>
                    <td>
                        <button class="btn btn-secondary btn-sm"
                            onclick="nummernkreisBearbeiten(<?= $dn['id'] ?>, '<?= htmlspecialchars(($nummernTypLabels[$dn['typ']] ?? $dn['typ']) . ($dn['kuerzel'] !== '' ? ' ' . $dn['kuerzel'] : ''), ENT_QUOTES) ?>', <?= (int) $dn['jahr'] ?>, '<?= htmlspecialchars($dn['praefix'], ENT_QUOTES) ?>', <?= (int) $dn['letzt_nr'] ?>)">
                            ✏ Bearbeiten
                        </button>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($dokNummern)): ?>
                <tr><td colspan="7" style="text-align:center;color:var(--color-text-muted);padding:20px">Noch keine Nummernkreise angelegt — werden automatisch beim ersten Beleg des jeweiligen Jahres erstellt.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="card">
        <div class="card-header">Kassenbon-Nummernkreise (nicht konfigurierbar)</div>
        <div style="padding:12px 16px;font-size:12px;color:var(--color-text-muted)">
            Kassenbons laufen über einen eigenen Mechanismus — kein fester Nummernkreis-Datensatz, daher hier nur zur Übersicht.
            Verkauf/Storno: <code>Kassennummer-Jahr-Laufnummer</code> je Kasse und Jahr.
            Z-Bon: eigener Kreis <code>Kassennummer-Z-Laufnummer</code> je Kasse, durchlaufend ohne Jahr.
            X-Bons haben keine Nummer (nur Kasse + Zeitpunkt).
        </div>
        <table class="erp-table" style="width:100%">
            <thead>
                <tr>
                    <th>Kasse</th>
                    <th>Name</th>
                    <th style="width:160px">Letzte Belegnr. heuer</th>
                    <th style="width:200px">Nächster Bon wäre</th>
                    <th style="width:160px">Nächster Z-Bon wäre</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($kassenBonStand as $kb): ?>
                <tr>
                    <td><code><?= htmlspecialchars($kb['kasse_nr']) ?></code></td>
                    <td><?= htmlspecialchars($kb['name']) ?></td>
                    <td><?= (int) $kb['letzte_nr'] ?></td>
                    <td style="font-family:monospace;color:var(--color-text-muted)">
                        <?= htmlspecialchars($kb['kasse_nr']) ?>-<?= date('Y') ?>-<?= str_pad((string)($kb['letzte_nr'] + 1), 6, '0', STR_PAD_LEFT) ?>
                    </td>
                    <td style="font-family:monospace;color:var(--color-text-muted)"><?= htmlspecialchars($kb['naechste_z']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Modal: Nummernkreis bearbeiten -->
    <div id="nummernkreis-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:1000;align-items:center;justify-content:center">
        <div style="background:#fff;border-radius:8px;padding:24px;width:360px;box-shadow:0 4px 24px rgba(0,0,0,.2)">
            <div style="font-weight:700;font-size:14px;color:var(--color-nav);margin-bottom:16px" id="nk-modal-titel">Nummernkreis bearbeiten</div>
            <form method="POST" action="nummernkreis_aktualisieren.php">
                <input type="hidden" name="id" id="nk-id">

                <label class="erp-label">Präfix</label>
                <input type="text" name="praefix" id="nk-praefix" class="erp-input" style="width:100%;margin-bottom:12px" maxlength="10" required>

                <label class="erp-label">Letzte vergebene Nummer</label>
                <input type="number" name="letzt_nr" id="nk-letzt-nr" class="erp-input" style="width:100%;margin-bottom:4px" min="0" required>
                <div style="font-size:11px;color:var(--color-text-muted);margin-bottom:16px">
                    ⚠ Vorsicht: Der nächste Beleg bekommt "Letzte Nummer + 1". Nur ändern wenn wirklich nötig
                    (z.B. Korrektur nach einem Fehler) — nie eine Nummer vergeben, die schon mal existiert hat.
                </div>

                <div style="display:flex;gap:8px;justify-content:flex-end">
                    <button type="button" onclick="document.getElementById('nummernkreis-modal').style.display='none'" class="btn btn-secondary btn-sm">Abbrechen</button>
                    <button type="submit" class="btn btn-primary btn-sm">Speichern</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    function nummernkreisBearbeiten(id, typLabel, jahr, praefix, letztNr) {
        document.getElementById('nk-id').value = id;
        document.getElementById('nk-modal-titel').textContent = typLabel + ' ' + jahr + ' bearbeiten';
        document.getElementById('nk-praefix').value = praefix;
        document.getElementById('nk-letzt-nr').value = letztNr;
        document.getElementById('nummernkreis-modal').style.display = 'flex';
    }
    </script>

<?php elseif ($aktTab === 'abholorte'): ?>
    <!-- ═══════════ TAB: ABHOLORTE (Migration 210) ═══════════ -->
    <?php
    require_once __DIR__ . '/../../src/modules/lager/AbholortService.php';
    $abholorte = (new AbholortService())->alle();
    // Nur eigene Lager — Partner-/Händler-Lager sind nie Abholstellen
    $alleLager = $db->query("SELECT id, name, abholort_id FROM lager WHERE (aktiv = 1 OR aktiv IS NULL) AND lager_beziehung = 'eigen' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    $ohneAbholort = array_column(array_filter($alleLager, fn($l) => !$l['abholort_id']), 'name');
    ?>
    <div class="card">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center">
            <span>Abholorte (Adresse auf Abholzettel, Abholmail und Rechnung bei Selbstabholung)</span>
            <button type="button" class="btn btn-primary btn-sm" onclick="abholortBearbeiten(null)">+ Neuer Abholort</button>
        </div>
        <div style="display:grid;grid-template-columns:2fr 2fr 2fr 60px;gap:12px;padding:10px 16px;font-size:12px;color:var(--color-text-muted);border-bottom:1px solid var(--color-border)">
            <div>NAME</div><div>ADRESSE</div><div>LAGER</div><div></div>
        </div>
        <?php foreach ($abholorte as $ao): ?>
            <div style="display:grid;grid-template-columns:2fr 2fr 2fr 60px;gap:12px;padding:10px 16px;border-bottom:1px solid var(--color-border);align-items:start;font-size:13px">
                <div>
                    <strong><?= $ao['ist_standard'] ? '★ ' : '' ?><?= htmlspecialchars($ao['name']) ?></strong>
                    <?php if ($ao['ist_standard']): ?><br><span class="chip" style="font-size:10px;background:#dbeafe;color:#1d4ed8">Standard</span><?php endif; ?>
                </div>
                <div><?= htmlspecialchars($ao['strasse']) ?><br><?= htmlspecialchars($ao['plz'] . ' ' . $ao['ort']) ?></div>
                <div>
                    <?= $ao['lager'] ? htmlspecialchars(implode(', ', array_column($ao['lager'], 'name'))) : '<span style="color:var(--color-text-muted)">—</span>' ?>
                    <?php if ($ao['ist_standard']): ?><br><span style="font-size:11px;color:var(--color-text-muted)">+ alle Lager ohne eigenen Abholort</span><?php endif; ?>
                </div>
                <div style="text-align:right">
                    <button type="button" class="btn btn-secondary btn-sm" title="Bearbeiten"
                            onclick='abholortBearbeiten(<?= htmlspecialchars(json_encode($ao + ["lager_ids" => array_map("intval", array_column($ao["lager"], "id"))], JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>)'>✎</button>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if (!$abholorte): ?>
            <div style="text-align:center;color:var(--color-text-muted);padding:20px">Noch kein Abholort — Abholzettel und Mails zeigen die Firmenadresse.</div>
        <?php elseif ($ohneAbholort): ?>
            <div style="padding:10px 16px;font-size:12px;color:var(--color-text-muted);display:flex;align-items:center;gap:8px">
                <span style="display:inline-flex;align-items:center;justify-content:center;width:18px;height:18px;border-radius:50%;background:#2563eb;color:#fff;font-weight:700;font-size:12px">!</span>
                <?= htmlspecialchars(implode(', ', $ohneAbholort)) ?> <?= count($ohneAbholort) === 1 ? 'hat' : 'haben' ?> keinen eigenen Abholort → es gilt <?= htmlspecialchars($abholorte[0]['name']) ?>.
            </div>
        <?php endif; ?>
    </div>

    <div id="abholort-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:1000;align-items:center;justify-content:center">
        <div style="background:#fff;border-radius:8px;padding:24px;width:560px;max-height:90vh;overflow:auto;box-shadow:0 4px 24px rgba(0,0,0,.2)">
            <div style="font-weight:700;font-size:14px;color:var(--color-nav);margin-bottom:16px" id="ao-titel">Abholort bearbeiten</div>
            <form method="POST" action="abholort_speichern.php">
                <input type="hidden" name="id" id="ao-id">
                <label class="erp-label">Name</label>
                <input type="text" name="name" id="ao-name" class="erp-input" style="width:100%;margin-bottom:10px" maxlength="100" required>
                <label class="erp-label">Straße</label>
                <input type="text" name="strasse" id="ao-strasse" class="erp-input" style="width:100%;margin-bottom:10px" maxlength="150" required>
                <div style="display:grid;grid-template-columns:90px 1fr;gap:8px;margin-bottom:10px">
                    <div><label class="erp-label">PLZ</label><input type="text" name="plz" id="ao-plz" class="erp-input" style="width:100%" maxlength="10" required></div>
                    <div><label class="erp-label">Ort</label><input type="text" name="ort" id="ao-ort" class="erp-input" style="width:100%" maxlength="100" required></div>
                </div>
                <label class="erp-label">Telefon <span style="font-weight:400;color:var(--color-text-muted)">(leer = Firmentelefon)</span></label>
                <input type="text" name="telefon" id="ao-telefon" class="erp-input" style="width:100%;margin-bottom:10px" maxlength="50" placeholder="<?= $s('telefon') ?>">
                <label class="erp-label">Öffnungszeiten <span style="font-weight:400;color:var(--color-text-muted)">(eine Zeile je Tag/Zeitraum)</span></label>
                <textarea name="oeffnungszeiten" id="ao-oeffnungszeiten" class="erp-input" style="width:100%;height:auto;min-height:84px;margin-bottom:10px;font-family:inherit" rows="4"></textarea>
                <label class="erp-label">Hinweis <span style="font-weight:400;color:var(--color-text-muted)">(in der Abholmail)</span></label>
                <input type="text" name="hinweis" id="ao-hinweis" class="erp-input" style="width:100%;margin-bottom:12px" maxlength="500">
                <label class="erp-label">Lager</label>
                <div style="display:flex;flex-wrap:wrap;gap:6px 16px;margin-bottom:12px;font-size:13px">
                    <?php foreach ($alleLager as $l): ?>
                        <label style="display:flex;align-items:center;gap:5px;cursor:pointer">
                            <input type="checkbox" name="lager_ids[]" value="<?= $l['id'] ?>" class="ao-lager"> <?= htmlspecialchars($l['name']) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div style="font-size:11px;color:var(--color-text-muted);margin:-6px 0 12px">Ein Lager gehört zu höchstens einem Abholort — anhaken verschiebt es hierher.</div>
                <label style="display:flex;align-items:center;gap:6px;font-size:13px;margin-bottom:18px;cursor:pointer">
                    <input type="checkbox" name="ist_standard" value="1" id="ao-standard"> Standard-Abholort (gilt für alle Lager ohne eigenen Abholort)
                </label>
                <div style="display:flex;gap:8px;justify-content:space-between">
                    <button type="submit" name="aktion" value="loeschen" id="ao-loeschen" class="btn btn-secondary btn-sm" style="color:var(--color-danger)"
                            formnovalidate onclick="return confirm('Abholort wirklich löschen?')">Löschen</button>
                    <div style="display:flex;gap:8px">
                        <button type="button" onclick="document.getElementById('abholort-modal').style.display='none'" class="btn btn-secondary btn-sm">Abbrechen</button>
                        <button type="submit" name="aktion" value="speichern" class="btn btn-primary btn-sm">Speichern</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    <script src="<?= BASE_PATH ?>/js/einstellungen_abholorte.js?v=<?= filemtime(__DIR__ . '/../js/einstellungen_abholorte.js') ?>"></script>

<?php elseif ($aktTab === 'einheiten'): ?>
    <!-- ═══════════ TAB: EINHEITEN ═══════════ -->
    <?php $einheitenListe = (new EinheitenRepository())->findAllMitVerwendung(); ?>

    <div class="card" style="margin-bottom:12px">
        <div class="card-header">Neue Einheit anlegen</div>
        <form method="post" action="speichern.php">
            <input type="hidden" name="tab" value="einheiten_neu">
            <div style="padding:16px;display:grid;grid-template-columns:2fr 1fr 100px auto;gap:12px;align-items:end">
                <div class="form-group" style="margin:0">
                    <label class="form-label">Name</label>
                    <input type="text" name="name" class="erp-input" placeholder="z.B. Strang" required>
                </div>
                <div class="form-group" style="margin:0">
                    <label class="form-label">Kürzel</label>
                    <input type="text" name="kuerzel" class="erp-input" placeholder="z.B. Str" maxlength="10">
                </div>
                <div class="form-group" style="margin:0">
                    <label class="form-label">Sortierung</label>
                    <input type="number" name="sortierung" class="erp-input" value="0">
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Anlegen</button>
            </div>
        </form>
    </div>

    <div class="card">
        <div class="card-header">Bestehende Einheiten</div>
        <div style="display:grid;grid-template-columns:2fr 1fr 100px 80px auto;gap:12px;padding:10px 16px;font-size:12px;color:var(--color-text-muted);border-bottom:1px solid var(--color-border)">
            <div>Name</div><div>Kürzel</div><div>Sortierung</div><div>Artikel</div><div></div>
        </div>
        <?php foreach ($einheitenListe as $eh): ?>
            <form method="post" action="speichern.php" style="display:grid;grid-template-columns:2fr 1fr 100px 80px auto;gap:12px;padding:10px 16px;border-bottom:1px solid var(--color-border);align-items:center">
                <input type="hidden" name="tab" value="einheiten_update">
                <input type="hidden" name="id" value="<?= $eh['id'] ?>">
                <input type="text" name="name" class="erp-input" value="<?= htmlspecialchars($eh['name']) ?>" required>
                <input type="text" name="kuerzel" class="erp-input" value="<?= htmlspecialchars($eh['kuerzel'] ?? '') ?>" maxlength="10">
                <input type="number" name="sortierung" class="erp-input" value="<?= (int) $eh['sortierung'] ?>">
                <span style="color:var(--color-text-muted)"><?= (int) $eh['artikel_anzahl'] ?></span>
                <div style="display:flex;gap:6px">
                    <button type="submit" class="btn btn-secondary btn-sm">Speichern</button>
                </div>
            </form>
            <?php if ((int) $eh['artikel_anzahl'] === 0): ?>
            <form method="post" action="speichern.php" onsubmit="return confirm('Einheit &quot;<?= htmlspecialchars($eh['name'], ENT_QUOTES) ?>&quot; wirklich löschen?')" style="padding:0 16px 10px;margin-top:-6px;border-bottom:1px solid var(--color-border)">
                <input type="hidden" name="tab" value="einheiten_loeschen">
                <input type="hidden" name="id" value="<?= $eh['id'] ?>">
                <button type="submit" class="btn btn-secondary btn-sm" style="color:var(--color-danger);font-size:11px">Löschen</button>
            </form>
            <?php else: ?>
            <div style="padding:0 16px 10px;margin-top:-6px;border-bottom:1px solid var(--color-border);font-size:11px;color:var(--color-text-muted)">
                🔒 Wird von <?= (int) $eh['artikel_anzahl'] ?> Artikel(n) verwendet — kann nicht gelöscht werden
            </div>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php if (empty($einheitenListe)): ?>
            <div style="text-align:center;color:var(--color-text-muted);padding:20px">Noch keine Einheiten angelegt.</div>
        <?php endif; ?>
    </div>
<?php elseif ($aktTab === 'mindestabnahme'): ?>
    <!-- ═══════════ TAB: MINDESTABNAHME ═══════════ -->
    <?php $teilbareTypen = (new ArtikelService())->getTeilbareArtikelTypen(); ?>

    <div class="card">
        <div class="card-header">Mindestabnahme / Abnahmeintervall je Artikeltyp</div>
        <div style="padding:12px 16px;font-size:12px;color:var(--color-text-muted);border-bottom:1px solid var(--color-border)">
            Vorgabe für Artikel, die diesen Typ nutzen und im Formular auf "Typ-Vorgabe übernehmen" stehen.
            Ein einzelner Artikel kann davon abweichen oder die Mindestabnahme ganz ausschalten (Artikel-Formular, Tab Stammdaten).
            <strong>Angabe in der Inhalt-Einheit des Artikels</strong> (bei Meterware i.d.R. Meter, z.B. 0,2 für 20cm) — nicht in "Stück".
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr auto;gap:12px;padding:10px 16px;font-size:12px;color:var(--color-text-muted);border-bottom:1px solid var(--color-border)">
            <div>Artikeltyp</div><div>Mindestabnahme</div><div>Abnahmeintervall</div><div></div>
        </div>
        <?php foreach ($teilbareTypen as $t): ?>
            <form method="post" action="speichern.php" style="display:grid;grid-template-columns:1fr 1fr 1fr auto;gap:12px;padding:10px 16px;border-bottom:1px solid var(--color-border);align-items:center">
                <input type="hidden" name="tab" value="artikeltyp_mindestabnahme_update">
                <input type="hidden" name="id" value="<?= $t['id'] ?>">
                <div><?= htmlspecialchars($t['name']) ?></div>
                <input type="number" step="0.001" name="mindestabnahme_default" class="erp-input" value="<?= $t['mindestabnahme_default'] ?? '' ?>">
                <input type="number" step="0.001" name="abnahmeintervall_default" class="erp-input" value="<?= $t['abnahmeintervall_default'] ?? '' ?>">
                <button type="submit" class="btn btn-secondary btn-sm">Speichern</button>
            </form>
        <?php endforeach; ?>
        <?php if (empty($teilbareTypen)): ?>
            <div style="text-align:center;color:var(--color-text-muted);padding:20px">Kein teilbarer Artikeltyp vorhanden.</div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/shell_bottom.php'; ?>