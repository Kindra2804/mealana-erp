/**
 * Massenaktion "An Vater hängen" (artikel/an_vater_haengen.php)
 * Vorschau (Vater + Farbwert änderbar) → Anhängen, ein Artikel nach dem anderen (Fortschritt sichtbar).
 */
(function () {
    'use strict';
    const URL_SEITE = window.BASE_PATH + '/artikel/an_vater_haengen.php';
    const ergebnis  = document.getElementById('avh-ergebnis');
    const aktionen  = document.getElementById('avh-aktionen');
    if (!ergebnis || !window.AVH_IDS.length) return;

    let zeilen = [];
    const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

    function post(daten) {
        return fetch(URL_SEITE, {
            method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(daten)
        }).then(r => r.json());
    }

    /** Eingaben aus der Tabelle: nur, was vom Vorschlag abweicht, geht als Vorgabe mit */
    function vorgabeAus(tr) {
        const z = zeilen.find(x => x.id === parseInt(tr.dataset.id, 10));
        const v = {};
        const vater = tr.querySelector('.avh-vater').value.trim();
        const wert  = tr.querySelector('.avh-wert').value.trim();
        const achse = tr.querySelector('.avh-achse');
        if (vater && (!z.vater || vater !== z.vater.artikelnummer)) v.vater_nr = vater;
        else if (z.vater) v.vater_nr = z.vater.artikelnummer;
        if (wert) v.wert = wert;
        if (achse) v.achse_id = parseInt(achse.value, 10);
        return v;
    }

    function ladeVorschau(vorgaben) {
        aktionen.style.display = 'none';
        post({ aktion: 'vorschau', ids: window.AVH_IDS, vorgaben: vorgaben || {} }).then(function (d) {
            if (!d.erfolg) { ergebnis.innerHTML = `<div class="error-banner">✗ ${esc(d.fehler)}</div>`; return; }
            zeilen = d.zeilen;
            zeichne();
        }).catch(() => { ergebnis.innerHTML = '<div class="error-banner">✗ Keine Verbindung zum Server – bitte Netzwerk/WLAN prüfen und nochmal versuchen. Hält es länger an: Server prüfen bzw. Support anrufen.</div>'; });
    }

    function zeichne() {
        let ok = 0;
        let html = `<div class="card" style="padding:0;overflow-x:auto"><table class="erp-table"><thead><tr>
            <th>Artikel jetzt</th><th>Vater</th><th>Farbwert (Achse)</th><th>Wird zu</th><th style="width:150px">Status</th>
            </tr></thead><tbody>`;
        zeilen.forEach(function (z) {
            if (!z.fehler) ok++;
            const achsen = z.achsen.length > 1 && !z.wert_vorhanden
                ? `<select class="erp-select avh-achse" style="margin-top:4px">${z.achsen.map(a =>
                      `<option value="${a.id}"${a.id === z.achse_id ? ' selected' : ''}>${esc(a.name)}</option>`).join('')}</select>`
                : (z.achse_id ? `<input type="hidden" class="avh-achse" value="${z.achse_id}">` : '');
            const achsName = (z.achsen.find(a => a.id === z.achse_id) || {}).name || '';
            html += `<tr data-id="${z.id}"${z.fehler ? ' style="background:#FFF5F5"' : ''}>
                <td><strong>${esc(z.nr_alt)}</strong><br><span style="font-size:12px;color:var(--color-text-muted)">${esc(z.name_alt)}</span></td>
                <td><input type="text" class="erp-input avh-vater" style="width:110px" value="${esc(z.vater ? z.vater.artikelnummer : '')}" placeholder="Vater-Nr.">
                    ${z.vater ? `<div style="font-size:12px;color:var(--color-text-muted)">${esc(z.vater.name)}</div>` : ''}</td>
                <td><input type="text" class="erp-input avh-wert" style="width:170px" value="${esc(z.wert)}" placeholder="z. B. 0096 grasgrün">
                    ${achsen}
                    <div style="font-size:12px;color:var(--color-text-muted)">${z.wert_vorhanden ? 'schon beim Vater vorhanden' : (z.achse_id ? 'neu bei ' + esc(achsName) : '')}</div></td>
                <td>${z.nr_neu ? `<strong>${esc(z.nr_neu)}</strong><br><span style="font-size:12px">${esc(z.name_neu)}</span>` : '–'}
                    ${z.hinweise.map(h => `<div style="font-size:12px;color:#2B6CB0"><strong>!</strong> ${esc(h)}</div>`).join('')}
                    ${z.shops.map(s => `<div style="font-size:12px;color:var(--color-text-muted)">🛒 ${esc(s)}</div>`).join('')}</td>
                <td class="avh-status" style="font-size:13px">${z.fehler
                    ? `<span style="color:#9B2C2C">✗ ${esc(z.fehler)}</span>`
                    : '<span class="chip" style="background:#BEE3F8;color:#2B6CB0">bereit</span>'}</td>
            </tr>`;
        });
        html += '</tbody></table></div>';
        ergebnis.innerHTML = html;
        document.getElementById('avh-zusammenfassung').textContent =
            ok ? `${ok} von ${zeilen.length} Artikeln bereit` : 'Nichts anzuhängen';
        document.getElementById('avh-speichern').disabled = !ok;
        aktionen.style.display = 'flex';
    }

    // Enter in einem Feld = Vorschau aktualisieren
    ergebnis.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && e.target.matches('input')) { e.preventDefault(); aktualisieren(); }
    });

    function aktualisieren() {
        const vorgaben = {};
        ergebnis.querySelectorAll('tr[data-id]').forEach(tr => { vorgaben[tr.dataset.id] = vorgabeAus(tr); });
        ladeVorschau(vorgaben);
    }
    document.getElementById('avh-aktualisieren').addEventListener('click', aktualisieren);

    document.getElementById('avh-speichern').addEventListener('click', async function () {
        // Felder geändert, aber Vorschau nicht aktualisiert? Dann erst neu rechnen.
        const geaendert = [...ergebnis.querySelectorAll('tr[data-id]')].some(function (tr) {
            const z = zeilen.find(x => x.id === parseInt(tr.dataset.id, 10));
            const achse = tr.querySelector('select.avh-achse');
            return tr.querySelector('.avh-wert').value.trim() !== (z.wert || '')
                || tr.querySelector('.avh-vater').value.trim() !== (z.vater ? z.vater.artikelnummer : '')
                || (achse && parseInt(achse.value, 10) !== z.achse_id);
        });
        if (geaendert) { alert('Du hast etwas geändert – bitte zuerst „Vorschau aktualisieren“.'); return; }

        const bereit = zeilen.filter(z => !z.fehler);
        if (!confirm(`${bereit.length} Artikel jetzt an ihren Vater hängen?`)) return;
        this.disabled = true;
        document.getElementById('avh-aktualisieren').disabled = true;
        let ok = 0, fehler = 0;
        for (const z of bereit) {
            const tr = ergebnis.querySelector(`tr[data-id="${z.id}"]`);
            const status = tr.querySelector('.avh-status');
            status.textContent = '… läuft';
            try {
                const d = await post({ aktion: 'anhaengen', id: z.id, vorgabe: vorgabeAus(tr) });
                if (d.erfolg) {
                    ok++;
                    status.innerHTML = `<span class="chip chip-aktiv">✓ angehängt</span>`
                        + (d.shop_geloescht.length ? `<div style="font-size:12px">Shop: altes Produkt gelöscht (${esc(d.shop_geloescht.join(', '))})</div>` : '');
                } else {
                    fehler++;
                    status.innerHTML = `<span style="color:#9B2C2C">✗ ${esc(d.fehler)}</span>`;
                }
            } catch (e) {
                fehler++;
                status.innerHTML = '<span style="color:#9B2C2C">✗ Keine Verbindung zum Server – bitte Netzwerk/WLAN prüfen und nochmal versuchen. Hält es länger an: Server prüfen bzw. Support anrufen.</span>';
            }
        }
        document.getElementById('avh-zusammenfassung').textContent =
            `Fertig: ${ok} angehängt` + (fehler ? `, ${fehler} mit Fehler` : '');
    });

    ladeVorschau();
})();
