let msvPositionen = []; // [{artikel_id, bezeichnung, ean, bestand, menge, charge}]
let msvWartenderArtikel = null; // Artikel-Objekt während die Chargen-Auswahl offen ist
let msvChargenListe = []; // [{charge, bestand}] der zuletzt geladenen Chargen-Auswahl

document.addEventListener('DOMContentLoaded', function () {
    const scanFeld = document.getElementById('msv-scan');
    if (!scanFeld) return; // Seite zeigt "keine Offline-Kasse" Hinweis statt Formular

    scanFeld.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { msvTrefferSchliessen(); return; }
        if (e.key !== 'Enter') return;
        e.preventDefault();
        clearTimeout(msvSuchTimer);
        msvTrefferSchliessen();
        msvScannen(scanFeld.value.trim());
        scanFeld.value = '';
    });

    // Namenssuche für Artikel ohne EAN: beim Tippen (nicht beim Scannen) Trefferliste zeigen.
    // Ein Scanner tippt in wenigen ms und schickt Enter – das löscht den Timer, bevor er feuert.
    scanFeld.addEventListener('input', function () {
        clearTimeout(msvSuchTimer);
        const text = scanFeld.value.trim();
        if (text.length < 3 || /^\d+$/.test(text)) { msvTrefferSchliessen(); return; }
        msvSuchTimer = setTimeout(() => msvNamensSuche(text), 350);
    });

    document.addEventListener('click', function (e) {
        if (!e.target.closest('#msv-treffer') && e.target !== scanFeld) msvTrefferSchliessen();
    });

    document.getElementById('msv-submit').addEventListener('click', msvUmbuchungDurchfuehren);
});

function msvFeedback(text, art) {
    const el = document.getElementById('msv-feedback');
    el.textContent = text;
    el.style.color = art === 'fehler' ? '#dc2626' : (art === 'ok' ? '#16a34a' : '#64748b');
}

// ── Namenssuche (Artikel ohne EAN) ──────────────────────────────────────────

let msvSuchTimer = null;

function msvTrefferSchliessen() {
    const box = document.getElementById('msv-treffer');
    if (box) { box.style.display = 'none'; box.innerHTML = ''; }
}

function msvNamensSuche(text) {
    const lagerId = document.getElementById('msv-von-lager').value;
    fetch(window.BASE_PATH + '/kasse/ajax_artikel.php?suche=' + encodeURIComponent(text) + '&lager_id=' + lagerId)
        .then(r => r.json())
        .then(d => {
            // Eingabe hat sich inzwischen geändert (weitergetippt / gescannt) → altes Ergebnis verwerfen
            if (document.getElementById('msv-scan').value.trim() !== text) return;
            const box = document.getElementById('msv-treffer');
            // Väter weglassen – mitgenommen werden immer die einzelnen Farben
            const treffer = (d.ergebnisse || []).filter(a => !parseInt(a.ist_vater, 10));
            if (!d.erfolg || treffer.length === 0) {
                box.innerHTML = '<div style="padding:10px 12px;color:#94a3b8;font-size:13px">Kein Artikel gefunden.</div>';
                box.style.display = 'block';
                return;
            }
            let html = '';
            treffer.forEach(a => {
                const bestand = Math.floor(Number(a.bestand_physisch) || 0);
                html += '<div class="msv-treffer-zeile" data-nr="' + escHtmlMsv(a.artikelnummer) + '" style="display:flex;gap:10px;align-items:center;padding:8px 12px;cursor:pointer;border-bottom:1px solid #f1f5f9' + (bestand <= 0 ? ';opacity:.5' : '') + '">';
                html += '  <div style="flex:1"><div style="font-size:13px;font-weight:600">' + escHtmlMsv(a.bezeichnung) + '</div>';
                html += '  <div style="font-size:11px;color:#94a3b8">' + escHtmlMsv(a.artikelnummer) + (a.ean ? ' · ' + escHtmlMsv(a.ean) : ' · ohne EAN') + '</div></div>';
                html += '  <div style="font-size:12px;color:#64748b;white-space:nowrap">Bestand ' + bestand + '</div>';
                html += '</div>';
            });
            box.innerHTML = html;
            box.style.display = 'block';
            box.querySelectorAll('.msv-treffer-zeile').forEach(z => {
                z.addEventListener('mouseenter', () => z.style.background = '#eff6ff');
                z.addEventListener('mouseleave', () => z.style.background = '');
                z.addEventListener('click', () => {
                    msvTrefferSchliessen();
                    const feld = document.getElementById('msv-scan');
                    feld.value = '';
                    feld.focus();
                    msvScannen(z.dataset.nr); // gleicher Weg wie ein Scan (inkl. Chargen-Auswahl)
                });
            });
        })
        .catch(() => msvFeedback('Fehler bei der Suche.', 'fehler'));
}

function msvScannen(code) {
    if (!code) return;
    const lagerId = document.getElementById('msv-von-lager').value;
    fetch(window.BASE_PATH + '/kasse/ajax_artikel.php?code=' + encodeURIComponent(code) + '&lager_id=' + lagerId)
        .then(r => r.json())
        .then(d => {
            if (!d.erfolg) {
                // Name statt Code eingegeben (+ Enter) → Trefferliste der Namenssuche zeigen
                if (code.length >= 2 && /\D/.test(code)) {
                    document.getElementById('msv-scan').value = code;
                    msvNamensSuche(code);
                    return;
                }
                msvFeedback(d.fehler || 'Nicht gefunden', 'fehler');
                return;
            }
            // Chargen-Auswahl auch bei Artikeln MIT Chargen ohne Chargenpflicht (sonst ging die Ware ohne
            // Charge zur Messe und kam ohne Charge zurück → Charge im Laden verloren, Fix 2026-12-01)
            if (d.charge_pflicht || d.hat_chargen) {
                msvChargenAuswahlOeffnen(d);
            } else {
                msvHinzufuegen(d, null, d.bestand_physisch || 0);
            }
        })
        .catch(() => msvFeedback('Fehler bei der Suche.', 'fehler'));
}

// ── Chargen-Auswahl (bei charge_pflicht-Artikeln) ───────────────────────────

function msvChargenAuswahlOeffnen(artikel) {
    msvWartenderArtikel = artikel;
    document.getElementById('msv-charge-titel').textContent = 'Charge wählen — ' + artikel.bezeichnung;

    const lagerId = document.getElementById('msv-von-lager').value;
    fetch(window.BASE_PATH + '/packplatz/warenausgang/chargen_ajax.php?artikel_id=' + artikel.id + '&lager_id=' + lagerId)
        .then(r => r.json())
        .then(chargen => {
            msvChargenListe = chargen || [];
            msvChargeListeRender();
            document.getElementById('ov-msv-charge').style.display = 'flex';
        })
        .catch(() => msvFeedback('Fehler beim Laden der Chargen.', 'fehler'));
}

// Wie viel von dieser Charge ist schon im Warenkorb (msvPositionen)?
function msvChargeImWarenkorb(charge) {
    const p = msvPositionen.find(p => p.artikel_id === msvWartenderArtikel.id && p.charge === charge);
    return p ? p.menge : 0;
}

function msvChargeListeRender() {
    const liste = document.getElementById('msv-charge-liste');
    if (!msvChargenListe || msvChargenListe.length === 0) {
        liste.innerHTML = '<div style="color:#dc2626;font-size:13px">Keine Charge mit Bestand im Hauptlager gefunden.</div>';
        return;
    }
    let html = '';
    msvChargenListe.forEach((c, idx) => {
        const imWarenkorb = msvChargeImWarenkorb(c.charge);
        const verbleibend = c.bestand - imWarenkorb;
        html += '<div style="display:flex;align-items:center;gap:10px;border:1px solid #e2e8f0;border-radius:6px;padding:8px 10px">';
        html += '  <div style="flex:1">';
        html += '    <div style="font-weight:600;font-size:13px">' + (c.charge ? escHtmlMsv(c.charge) : '<span style="color:#94a3b8">— ohne Charge —</span>') + '</div>';
        html += '    <div style="font-size:11px;color:#94a3b8">verfügbar: ' + verbleibend + (imWarenkorb > 0 ? ' &nbsp;·&nbsp; im Warenkorb: ' + imWarenkorb : '') + '</div>';
        html += '  </div>';
        html += '  <button type="button" class="ks-btn ks-btn-secondary" style="padding:5px 12px;font-size:14px;font-weight:700"' + (imWarenkorb <= 0 ? ' disabled' : '') + ' onclick="msvChargeDelta(' + idx + ', -1)">−</button>';
        html += '  <span style="min-width:24px;text-align:center;font-weight:700">' + imWarenkorb + '</span>';
        html += '  <button type="button" class="ks-btn ks-btn-primary" style="padding:5px 12px;font-size:14px;font-weight:700"' + (verbleibend <= 0 ? ' disabled' : '') + ' onclick="msvChargeDelta(' + idx + ', 1)">+</button>';
        html += '  <button type="button" class="ks-btn ks-btn-secondary" style="padding:5px 10px;font-size:12px" title="Ganze Charge mitnehmen"' + (verbleibend <= 0 ? ' disabled' : '') + ' onclick="msvChargeAlle(' + idx + ')">alle</button>';
        html += '</div>';
    });
    if (msvChargenListe.length > 1) {
        html += '<button type="button" class="ks-btn ks-btn-secondary" style="align-self:flex-end;font-size:12px" onclick="msvChargeAlle(-1)">Alle Chargen komplett</button>';
    }
    liste.innerHTML = html;
}

function msvChargeDelta(idx, delta) {
    const c = msvChargenListe[idx];
    if (!c) return;
    if (delta > 0) {
        const imWarenkorb = msvChargeImWarenkorb(c.charge);
        if (imWarenkorb >= c.bestand) return; // nicht mehr verfügbar
        msvHinzufuegen(msvWartenderArtikel, c.charge, c.bestand, 1);
    } else {
        const p = msvPositionen.find(p => p.artikel_id === msvWartenderArtikel.id && p.charge === c.charge);
        if (!p) return;
        if (p.menge <= 1) {
            msvPositionen.splice(msvPositionen.indexOf(p), 1);
        } else {
            p.menge -= 1;
        }
        msvRender();
    }
    msvChargeListeRender();
}

// idx = -1 → alle Chargen; sonst nur diese eine Charge auf ihren vollen Bestand
function msvChargeAlle(idx) {
    const liste = idx < 0 ? msvChargenListe : [msvChargenListe[idx]];
    liste.forEach(c => {
        if (!c) return;
        const rest = Math.floor(Number(c.bestand)) - msvChargeImWarenkorb(c.charge);
        if (rest > 0) msvHinzufuegen(msvWartenderArtikel, c.charge, c.bestand, rest);
    });
    msvChargeListeRender();
}

function msvChargeAbbrechen() {
    document.getElementById('ov-msv-charge').style.display = 'none';
    msvWartenderArtikel = null;
    msvChargenListe = [];
}

// ── Positionsliste ───────────────────────────────────────────────────────────

function msvHinzufuegen(artikel, charge, bestand, mengeNeu) {
    mengeNeu = mengeNeu || 1;
    const bestehend = msvPositionen.find(p => p.artikel_id === artikel.id && p.charge === charge);
    if (bestehend) {
        bestehend.menge += mengeNeu;
        // zuletzt gescannt = ganz oben (kein Scrollen zum Mengen-Ändern)
        msvPositionen.splice(msvPositionen.indexOf(bestehend), 1);
        msvPositionen.unshift(bestehend);
    } else {
        msvPositionen.unshift({
            artikel_id: artikel.id,
            bezeichnung: artikel.bezeichnung,
            ean: artikel.ean || '',
            bestand: Math.floor(Number(bestand) || 0), // DB liefert Strings wie "12.000"
            menge: mengeNeu,
            charge: charge,
            mitChargen: !!(artikel.charge_pflicht || artikel.hat_chargen),
        });
    }
    msvFeedback(artikel.bezeichnung + (charge ? ' (' + charge + ')' : '') + ' hinzugefügt.', 'ok');
    msvRender();
}

function msvRender() {
    const tbody = document.getElementById('msv-liste');
    const submitBtn = document.getElementById('msv-submit');

    if (msvPositionen.length === 0) {
        tbody.innerHTML = '<tr id="msv-leer"><td colspan="4" style="text-align:center;color:#94a3b8;padding:20px">Noch keine Artikel gescannt.</td></tr>';
        submitBtn.disabled = true;
        return;
    }

    submitBtn.disabled = false;
    let html = '';
    msvPositionen.forEach((p, idx) => {
        const zuHoch = p.menge > p.bestand;
        html += '<tr>';
        html += '  <td>' + escHtmlMsv(p.bezeichnung);
        if (p.charge) html += '<div style="font-size:11px;color:#2563eb">Charge: ' + escHtmlMsv(p.charge) + '</div>';
        else if (p.mitChargen) html += '<div style="font-size:11px;color:#94a3b8">ohne Charge</div>';
        html += (p.ean ? '<div style="font-size:11px;color:#94a3b8">' + escHtmlMsv(p.ean) + '</div>' : '') + '</td>';
        html += '  <td style="text-align:right' + (zuHoch ? ';color:#dc2626;font-weight:700' : '') + '">' + p.bestand + '</td>';
        html += '  <td style="text-align:right;white-space:nowrap"><input type="number" min="1" max="' + (p.charge ? p.bestand : '') + '" value="' + p.menge + '" class="ks-input" style="width:70px;text-align:right;padding:4px 6px" onchange="msvMengeAendern(' + idx + ', this.value)">'
              + ' <button type="button" class="ks-btn ks-btn-secondary" style="padding:4px 8px;font-size:12px" title="Gesamten Bestand mitnehmen"' + (p.bestand > 0 && p.menge !== p.bestand ? '' : ' disabled') + ' onclick="msvMengeAlle(' + idx + ')">alle</button></td>';
        html += '  <td><button type="button" class="ks-btn ks-btn-secondary" style="padding:4px 8px" onclick="msvEntfernen(' + idx + ')">✕</button></td>';
        html += '</tr>';
    });
    tbody.innerHTML = html;
}

function msvMengeAendern(idx, wert) {
    const menge = parseInt(wert, 10);
    msvPositionen[idx].menge = (menge > 0) ? menge : 1;
    msvRender();
}

// „alle“: kompletten Bestand des Quell-Lagers (bzw. der Charge) umbuchen
function msvMengeAlle(idx) {
    const p = msvPositionen[idx];
    if (!p || p.bestand <= 0) return;
    p.menge = p.bestand;
    msvRender();
}

function msvEntfernen(idx) {
    msvPositionen.splice(idx, 1);
    msvRender();
}

function msvUmbuchungDurchfuehren() {
    if (msvPositionen.length === 0) return;

    // Nur bei chargenlosen Artikeln ist "Menge > Bestand" evtl. gewollt (Überverkauf-Fall);
    // bei Chargen ist das <input max="..."> hart begrenzt.
    const zuHoch = msvPositionen.filter(p => !p.charge && p.menge > p.bestand);
    if (zuHoch.length > 0) {
        if (!confirm('Bei ' + zuHoch.length + ' Artikel(n) übersteigt die Menge den Lagerbestand. Trotzdem umbuchen?')) return;
    }

    const variante = msvVariante();
    const kasseId = variante === 'elektronisch' ? document.getElementById('msv-kasse').value : '';
    const lagerId = document.getElementById('msv-lager').value;
    const vonLagerId = document.getElementById('msv-von-lager').value;

    const fd = new FormData();
    fd.append('aktion', 'umbuchung_zur_messe');
    fd.append('variante', variante);
    fd.append('kasse_id', kasseId);
    fd.append('von_lager_id', vonLagerId);
    fd.append('nach_lager_id', lagerId);
    fd.append('positionen', JSON.stringify(msvPositionen.map(p => ({
        artikel_id: p.artikel_id,
        bezeichnung: p.bezeichnung,
        ean: p.ean,
        menge: p.menge,
        charge: p.charge,
    }))));

    document.getElementById('msv-submit').disabled = true;

    fetch(window.BASE_PATH + '/kasse/ajax_messe.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (!d.erfolg) {
                msvFeedback('Fehler: ' + (d.fehler || 'Unbekannt'), 'fehler');
                document.getElementById('msv-submit').disabled = false;
                return;
            }
            location.reload();
        })
        .catch(() => {
            msvFeedback('Keine Verbindung zum Server – bitte Netzwerk/WLAN prüfen und nochmal versuchen. Hält es länger an: Server prüfen bzw. Support anrufen.', 'fehler');
            document.getElementById('msv-submit').disabled = false;
        });
}

function escHtmlMsv(s) {
    const d = document.createElement('div');
    d.textContent = s;
    return d.innerHTML;
}

// ── Messe-Variante (Papier / elektronisch / mobil) ───────────────────────────
// Papier-Messe braucht keine Offline-Kasse → Kassen-Auswahl nur bei "elektronisch".
function msvVariante() {
    const r = document.querySelector('input[name="msv-variante"]:checked');
    return r ? r.value : 'papier';
}
function msvVarianteGeaendert() {
    const feld = document.getElementById('msv-kasse-feld');
    if (feld) feld.style.display = msvVariante() === 'elektronisch' ? '' : 'none';
}
document.addEventListener('DOMContentLoaded', msvVarianteGeaendert);
