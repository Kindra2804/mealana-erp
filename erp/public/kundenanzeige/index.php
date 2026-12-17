<?php
require_once __DIR__ . '/../../src/core/Firmenlogo.php';
// Bewusst OHNE auth_check.php — Kiosk-Tablet neben der Kasse, nie eingeloggt.
require_once __DIR__ . '/../../config/bootstrap.php';
require_once __DIR__ . '/../../src/core/Database.php';
require_once __DIR__ . '/../../src/core/Anrede.php';

// Darf nie gecacht werden — Kiosk-Tablet muss bei jedem (Neu-)Laden garantiert die
// aktuelle Version bekommen, nicht eine alte (evtl. fehlerhafte) aus dem Browser-Cache.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');

// Aufruf per Kassen-Nummer (z.B. ?kasse=K1) statt interner ID — die Nummer steht
// links oben im Kasse-Header und ist beim Tablet-Einrichten leichter abzulesen/zu tippen.
$kasseNr = trim($_GET['kasse'] ?? '');
$kasseId = 0;

$db = Database::getInstance();

if ($kasseNr !== '') {
    $stmt = $db->prepare("SELECT id FROM kassen WHERE kasse_nr = :nr");
    $stmt->execute([':nr' => $kasseNr]);
    $kasseId = (int)$stmt->fetchColumn();
}

$einstellungen = $db->query("
    SELECT schluessel, wert FROM system_einstellungen
    WHERE schluessel IN ('firmenname', 'kundenanzeige_willkommenstext')
")->fetchAll(PDO::FETCH_KEY_PAIR);

$firmenname = $einstellungen['firmenname'] ?? '';
$willkommenstext = $einstellungen['kundenanzeige_willkommenstext'] ?? '';
if ($willkommenstext === '') {
    $willkommenstext = 'Herzlich willkommen bei ' . $firmenname . '!';
}

$logoUrl = BASE_PATH . '/' . (Firmenlogo::haupt() ?? 'img/logos/kein_logo.png');   // fehlt → onerror blendet aus
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>Kundenanzeige</title>
<link rel="manifest" href="manifest.php?kasse=<?= urlencode($kasseNr) ?>">
<meta name="mobile-web-app-capable" content="yes">
<meta name="theme-color" content="#0f172a">
<style>
    * { margin:0; padding:0; box-sizing:border-box; }
    html, body { height:100%; overflow:hidden; }
    body {
        font-family: -apple-system, Segoe UI, Arial, sans-serif;
        background: #0f172a; color: #f1f5f9;
        display:flex; align-items:stretch; justify-content:stretch;
    }
    #kd-root { width:100vw; height:100vh; display:flex; }

    /* ── Zustand: Idle ── */
    .kd-idle { width:100%; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:28px; text-align:center; padding:40px; }
    .kd-idle img { max-width:340px; max-height:160px; }
    .kd-idle h1 { font-size:38px; font-weight:700; color:#f1f5f9; }

    /* ── Zwei-Spalten-Skelett (Warenkorb + Abrechnen-geteilt) ── */
    .kd-split { width:100%; display:flex; }
    .kd-links, .kd-rechts { flex:1; display:flex; flex-direction:column; align-items:center; justify-content:center; padding:40px; }
    .kd-links { border-right:1px solid #1e293b; }

    .kd-artikelbild { max-width:80%; max-height:50vh; object-fit:contain; border-radius:12px; margin-bottom:24px; }
    .kd-artikelbild-platzhalter { width:220px; height:220px; border-radius:12px; background:#1e293b; display:flex; align-items:center; justify-content:center; font-size:64px; margin-bottom:24px; }
    .kd-artikel-name { font-size:28px; font-weight:700; text-align:center; margin-bottom:8px; }
    .kd-artikel-meta { font-size:18px; color:#94a3b8; text-align:center; }
    .kd-artikel-preis { font-size:24px; font-weight:700; color:#4ade80; margin-top:10px; }

    .kd-bonliste { width:100%; max-width:560px; }
    .kd-bonliste-kopf { display:flex; justify-content:space-between; font-size:13px; color:#64748b; text-transform:uppercase; padding:0 4px 8px; border-bottom:2px solid #334155; }
    .kd-bonzeilen { max-height:52vh; overflow-y:auto; }
    .kd-bon-auftrag-kopf { font-size:15px; font-weight:700; color:#93c5fd; padding:10px 4px 4px; }
    .kd-bon-trenner { font-size:12px; color:#64748b; text-align:center; padding:10px 4px 4px; }
    .kd-bonzeile { display:flex; justify-content:space-between; align-items:baseline; padding:10px 4px; border-bottom:1px solid #1e293b; font-size:18px; }
    .kd-bonzeile-name { flex:1; }
    .kd-bonzeile-menge { width:50px; text-align:center; color:#94a3b8; }
    .kd-bonzeile-summe { width:100px; text-align:right; font-weight:600; }
    .kd-summen { margin-top:14px; padding-top:14px; border-top:2px solid #334155; }
    .kd-summen-zeile { display:flex; justify-content:space-between; font-size:16px; color:#94a3b8; padding:2px 4px; }
    .kd-summen-gesamt { display:flex; justify-content:space-between; font-size:30px; font-weight:800; padding:10px 4px 0; }

    .kd-qr-bild { width:300px; height:300px; background:#fff; border-radius:12px; padding:8px; margin-bottom:20px; image-rendering:pixelated; }
    .kd-qr-ok { width:220px; height:220px; border-radius:50%; background:#16a34a; color:#fff; display:flex; align-items:center; justify-content:center; font-size:110px; margin-bottom:20px; }
    .kd-qr-hinweis { font-size:20px; color:#94a3b8; text-align:center; max-width:320px; }

    /* ── Zustand: Abrechnen zentriert ── */
    .kd-abrechnen-zentriert { width:100%; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:14px; text-align:center; }
    .kd-abrechnen-label { font-size:24px; color:#94a3b8; }
    .kd-abrechnen-betrag { font-size:72px; font-weight:800; }
    .kd-abrechnen-zeile { font-size:28px; margin-top:6px; }
    .kd-abrechnen-rueckgeld { color:#4ade80; font-weight:700; }
    .kd-dank { margin-top:22px; font-size:22px; color:#94a3b8; }

    /* ── Zustand: Artikelabfrage (Migr. 285) ── */
    .kd-abf-bilder { display:flex; flex-direction:column; align-items:center; gap:16px; }
    .kd-abf-bild { max-width:90%; max-height:58vh; object-fit:contain; border-radius:12px; background:#fff; }
    .kd-abf-vater { display:flex; align-items:center; gap:12px; color:#94a3b8; font-size:16px; }
    .kd-abf-vater img { width:110px; height:110px; object-fit:contain; border-radius:10px; background:#fff; }
    .kd-abf-info { width:100%; max-width:560px; }
    .kd-abf-name { font-size:34px; font-weight:800; line-height:1.15; }
    .kd-abf-untername { font-size:18px; color:#94a3b8; margin-top:6px; }
    .kd-abf-preis { font-size:48px; font-weight:800; color:#4ade80; margin:18px 0 6px; }
    .kd-abf-preis s { font-size:24px; color:#64748b; font-weight:400; margin-left:12px; }
    .kd-abf-menge { font-size:22px; margin-bottom:18px; }
    .kd-abf-merkmale { width:100%; border-collapse:collapse; font-size:18px; }
    .kd-abf-merkmale td { padding:8px 4px; border-bottom:1px solid #1e293b; vertical-align:top; }
    .kd-abf-merkmale td:first-child { color:#94a3b8; width:42%; }
</style>
</head>
<body>

<?php if (!$kasseId): ?>
    <div class="kd-idle"><h1>Kasse fehlt oder unbekannt — Aufruf z.B. mit ?kasse=K1 (Kassen-Nr. aus dem Kasse-Header)</h1></div>
<?php else: ?>
    <div id="kd-root"></div>

    <script>
    // Kundenansprache (Einstellungen → System): du oder Sie
    const KD_T = <?= json_encode(Anrede::du()
        ? ['einkauf' => 'Dein Einkauf', 'dank' => 'Vielen Dank für deinen Einkauf!', 'gespeichert' => 'Beleg abgerufen — bitte speichere ihn am Handy', 'beleg' => 'Dein Beleg']
        : ['einkauf' => 'Ihr Einkauf', 'dank' => 'Vielen Dank für Ihren Einkauf!', 'gespeichert' => 'Beleg abgerufen — bitte speichern Sie ihn am Handy', 'beleg' => 'Ihr Beleg'], JSON_UNESCAPED_UNICODE) ?>;
    </script>
    <script>
    const KASSE_ID  = <?= $kasseId ?>;
    const LOGO_URL  = <?= json_encode($logoUrl) ?>;
    const WILLKOMMEN = <?= json_encode($willkommenstext) ?>;
    const STATUS_URL = <?= json_encode(BASE_PATH . '/kundenanzeige/ajax_status.php') ?>;

    const root = document.getElementById('kd-root');
    let letzterAktualisiertAm = null;
    let abrechnenTimer = null;
    let localIdleOverride = false;

    function fmt(n) { return (parseFloat(n) || 0).toFixed(2).replace('.', ','); }
    function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }

    function renderIdle() {
        root.innerHTML = '<div class="kd-idle">'
            + '<img src="' + LOGO_URL + '" onerror="this.style.display=\'none\'">'
            + '<h1>' + esc(WILLKOMMEN) + '</h1>'
            + '</div>';
    }

    function renderWarenkorb(p) {
        const bildHtml = p.artikel_bild
            ? '<img class="kd-artikelbild" src="' + esc(p.artikel_bild) + '">'
            : '<div class="kd-artikelbild-platzhalter">🧶</div>';

        const positionen  = p.positionen || [];
        const hatAuftrag   = positionen.some(function(z) { return z.vonAuftrag; });
        const hatNormal    = positionen.some(function(z) { return !z.vonAuftrag; });
        let sepGesetzt = false, hdrGesetzt = false;

        const zeilenHtml = positionen.map(function(z) {
            let praefix = '';
            if (z.vonAuftrag && !hdrGesetzt && p.auftrag_nr) {
                praefix += '<div class="kd-bon-auftrag-kopf">📦 ' + esc(p.auftrag_nr) + '</div>';
                hdrGesetzt = true;
            }
            if (hatAuftrag && hatNormal && !z.vonAuftrag && !sepGesetzt) {
                praefix += '<div class="kd-bon-trenner">weitere Artikel</div>';
                sepGesetzt = true;
            }
            return praefix + '<div class="kd-bonzeile">'
                + '<div class="kd-bonzeile-name">' + (z.retour ? '↩ ' : '') + esc(z.bezeichnung) + '</div>'
                + '<div class="kd-bonzeile-menge">' + z.menge + '×</div>'
                + '<div class="kd-bonzeile-summe">' + (z.bezahlt ? '<span style="font-size:.7em;color:#16a34a;font-weight:600">bezahlt</span>'
                    : (z.summe < 0 ? '−€ ' + fmt(Math.abs(z.summe)) : '€ ' + fmt(z.summe))) + '</div>'
                + '</div>';
        }).join('');

        root.innerHTML = '<div class="kd-split">'
            + '<div class="kd-links">'
            +   bildHtml
            +   '<div class="kd-artikel-name">' + esc(p.artikel_name || '') + '</div>'
            +   (p.artikel_variante ? '<div class="kd-artikel-meta">' + esc(p.artikel_variante) + '</div>' : '')
            +   (p.artikel_einzelpreis !== null && p.artikel_einzelpreis !== undefined
                    ? '<div class="kd-artikel-preis">€ ' + fmt(p.artikel_einzelpreis) + ' / Stk</div>' : '')
            + '</div>'
            + '<div class="kd-rechts">'
            +   '<div class="kd-bonliste">'
            +     '<div class="kd-bonliste-kopf"><span>Artikel</span><span>' + KD_T.einkauf + '</span></div>'
            +     '<div class="kd-bonzeilen">' + zeilenHtml + '</div>'
            +     '<div class="kd-summen">'
            +       '<div class="kd-summen-zeile"><span>MwSt. inkludiert</span><span></span></div>'
            +       (p.bereits_bezahlt > 0
                        ? '<div class="kd-summen-zeile"><span>Bereits bezahlt</span><span>€ ' + fmt(p.bereits_bezahlt) + '</span></div>'
                        : '')
            +       '<div class="kd-summen-gesamt"><span>' + (p.gesamt < -0.005 ? 'Rückgabe' : (p.bereits_bezahlt > 0 ? 'Zu zahlen' : 'Gesamt')) + '</span><span>€ ' + fmt(Math.abs(p.gesamt)) + '</span></div>'
            +     '</div>'
            +   '</div>'
            + '</div>'
            + '</div>';
    }

    function abrechnenInhalt(p) {
        // Rückgabe als Gutschein: Gutschrift statt Rückgeld
        if (p.gutschein_ausgabe) {
            let gs = '<div class="kd-abrechnen-label">Rückerstattung</div>'
                + '<div class="kd-abrechnen-betrag">€ ' + fmt(Math.abs(p.betrag)) + '</div>'
                + '<div class="kd-abrechnen-zeile">wird als Gutschein ausgegeben'
                + (p.gutschein_code ? '<br>Nr. <strong>' + esc(p.gutschein_code) + '</strong>' : '') + '</div>';
            if (p.abgeschlossen) gs += '<div class="kd-dank">' + KD_T.dank + '</div>';
            return gs;
        }
        // Auszahlung (Rückgabe): aus Kundensicht nichts gegeben, Betrag als Rückgeld
        const auszahlung = p.betrag < -0.005;
        let html = '<div class="kd-abrechnen-label">' + (auszahlung ? 'Rückgabe' : 'Zu zahlen') + '</div>'
            + '<div class="kd-abrechnen-betrag">€ ' + fmt(Math.abs(p.betrag)) + '</div>';
        if (auszahlung) {
            html += '<div class="kd-abrechnen-zeile">Gegeben: € ' + fmt(0) + '</div>'
                  + '<div class="kd-abrechnen-zeile kd-abrechnen-rueckgeld">Rückgeld: € ' + fmt(Math.abs(p.betrag)) + '</div>';
        } else {
            if (p.gegeben !== null && p.gegeben !== undefined) {
                html += '<div class="kd-abrechnen-zeile">Gegeben: € ' + fmt(p.gegeben) + '</div>';
            }
            if (p.rueckgeld !== null && p.rueckgeld !== undefined) {
                html += '<div class="kd-abrechnen-zeile kd-abrechnen-rueckgeld">Rückgeld: € ' + fmt(p.rueckgeld) + '</div>';
            }
        }
        if (p.abgeschlossen) {
            html += '<div class="kd-dank">' + KD_T.dank + '</div>';
        }
        return html;
    }

    // Paperless: nach der Zahlung schickt die Kasse den Beleg-QR mit (beleg_qr), links neben dem Betrag
    function renderAbrechnen(p, qrAktiv) {
        if (!qrAktiv || !p.beleg_qr) {
            root.innerHTML = '<div class="kd-abrechnen-zentriert">' + abrechnenInhalt(p) + '</div>';
            return;
        }
        const links = p.beleg_abgerufen
            ? '<div class="kd-qr-ok">✓</div><div class="kd-qr-hinweis">' + KD_T.gespeichert + '</div>'
            : '<img class="kd-qr-bild" src="' + esc(p.beleg_qr) + '" alt="QR-Code"><div class="kd-qr-hinweis">' + KD_T.beleg + ': QR-Code mit dem Handy scannen</div>';
        root.innerHTML = '<div class="kd-split">'
            + '<div class="kd-links">' + links + '</div>'
            + '<div class="kd-rechts"><div class="kd-abrechnen-zentriert" style="gap:14px">' + abrechnenInhalt(p) + '</div></div>'
            + '</div>';
    }

    function renderAbfrage(p) {
        const hauptbild = p.bild || p.vater_bild;
        let links = hauptbild
            ? '<img class="kd-abf-bild" src="' + esc(hauptbild) + '">'
            : '<div class="kd-artikelbild-platzhalter">🧶</div>';
        if (p.bild && p.vater_bild && p.vater_name) {
            links += '<div class="kd-abf-vater"><img src="' + esc(p.vater_bild) + '"><span>' + esc(p.vater_name) + '</span></div>';
        }
        let menge = '';
        if (p.verkaufbar !== null && p.verkaufbar !== undefined) {
            const n = parseFloat(p.verkaufbar) || 0;
            menge = n > 0
                ? '<span style="color:#4ade80">●</span> ' + n.toLocaleString('de-AT') + ' Stück lagernd'
                : '<span style="color:#f87171">●</span> derzeit nicht lagernd' + (p.nachbestellbar ? ' – gerne bestellen wir nach' : '');
        }
        const merkmale = (p.merkmale || []).map(function(m) {
            return '<tr><td>' + esc(m.name) + '</td><td>' + esc(m.werte) + '</td></tr>';
        }).join('');
        root.innerHTML = '<div class="kd-split">'
            + '<div class="kd-links"><div class="kd-abf-bilder">' + links + '</div></div>'
            + '<div class="kd-rechts"><div class="kd-abf-info">'
            +   '<div class="kd-abf-name">' + esc(p.name) + '</div>'
            +   (p.vater_name && p.name.indexOf(p.vater_name) !== 0 ? '<div class="kd-abf-untername">' + esc(p.vater_name) + '</div>' : '')
            +   '<div class="kd-abf-preis">' + (p.preis_ab ? 'ab ' : '') + '€ ' + fmt(p.preis)
            +     (p.preis_normal ? '<s>€ ' + fmt(p.preis_normal) + '</s>' : '') + '</div>'
            +   (menge ? '<div class="kd-abf-menge">' + menge + '</div>' : '')
            +   (merkmale ? '<table class="kd-abf-merkmale">' + merkmale + '</table>' : '')
            + '</div></div>'
            + '</div>';
    }

    function render(data) {
        if (data.zustand === 'abfrage') {
            renderAbfrage(data.payload);
        } else if (data.zustand === 'warenkorb') {
            renderWarenkorb(data.payload);
        } else if (data.zustand === 'abrechnen') {
            renderAbrechnen(data.payload, !!data.qr_aktiv);
        } else {
            renderIdle();
        }
    }

    function poll() {
        fetch(STATUS_URL + '?kasse_id=' + KASSE_ID)
            .then(r => r.json())
            .then(function(data) {
                if (data.aktualisiert_am !== letzterAktualisiertAm) {
                    // Echte Änderung an der Kasse → jede lokale Idle-Übersteuerung verwerfen
                    letzterAktualisiertAm = data.aktualisiert_am;
                    localIdleOverride = false;
                    if (abrechnenTimer) { clearTimeout(abrechnenTimer); abrechnenTimer = null; }

                    render(data);

                    if (data.zustand === 'abrechnen' && data.payload && data.payload.abgeschlossen) {
                        // Beleg-QR: stehen lassen bis zum Abruf (Kasse räumt nach 60 s ab, hier Sicherheitsnetz 70 s), danach kurz das ✓
                        const p = data.payload;
                        const dauer = p.beleg_qr ? (p.beleg_abgerufen ? 8000 : 70000) : 30000;
                        abrechnenTimer = setTimeout(function() {
                            localIdleOverride = true;
                            renderIdle();
                        }, dauer);
                    }
                }
                // Unverändert seit letztem Poll → nichts tun, aktuelle Anzeige bleibt (inkl. evtl. lokaler Idle-Übersteuerung)
            })
            .catch(function() { /* nächster Poll versucht es erneut */ });
    }

    renderIdle();
    poll();
    setInterval(poll, 1000);
    </script>
<?php endif; ?>

</body>
</html>
