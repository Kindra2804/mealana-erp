/**
 * Lang-Yarns-Import (artikel/lang_import.php): Import in Abschnitten zu je 20 Vätern,
 * damit auch tausende Artikel ohne Zeitüberschreitung durchlaufen. Fortschritt + Fehlerliste.
 */
(function () {
    'use strict';
    const start = document.getElementById('li-start');
    if (!start) return;
    const balken = document.getElementById('li-balken');
    const text   = document.getElementById('li-text');
    const box    = document.getElementById('li-fortschritt');
    const ergebnisBox = document.getElementById('li-ergebnis');
    const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

    // ── Väter ab-/anwählen (bleibt gespeichert, Kacheln rechnen mit) ──
    const zahl = id => parseInt((document.getElementById(id)?.textContent || '0').replace(/\./g, ''), 10) || 0;
    const setze = (id, n) => { const el = document.getElementById(id); if (el) el.textContent = n.toLocaleString('de-DE'); };
    document.querySelectorAll('.li-wahl-cb').forEach(function (cb) {
        cb.addEventListener('change', function () {
            const tr = cb.closest('tr');
            const ab = !cb.checked;
            cb.disabled = true;
            fetch(window.BASE_PATH + '/artikel/lang_import.php', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ aktion: 'abwahl', vnr: tr.dataset.vnr, name: tr.dataset.name, abwaehlen: ab })
            }).then(r => r.json()).then(function (d) {
                cb.disabled = false;
                if (!d.erfolg) { cb.checked = ab; alert(d.fehler || 'Fehler'); return; }
                tr.style.opacity = ab ? '.45' : '';
                const n = parseInt(tr.dataset.anzahl, 10) * (ab ? -1 : 1);
                if (tr.dataset.typ === 'buch') setze('li-k-buecher', zahl('li-k-buecher') + n);
                else setze('li-k-farben', zahl('li-k-farben') + n);
                if (tr.dataset.vaterNeu === '1') setze('li-k-vaeter', zahl('li-k-vaeter') + (ab ? -1 : 1));
                const weg = [...document.querySelectorAll('.li-wahl')].filter(r => !r.querySelector('.li-wahl-cb').checked)
                    .reduce((s, r) => s + parseInt(r.dataset.anzahl, 10), 0);
                document.getElementById('li-abgewaehlt-info').textContent = weg ? weg + ' Artikel abgewählt.' : '';
            }).catch(() => { cb.disabled = false; cb.checked = ab; alert('Keine Verbindung zum Server – bitte Netzwerk/WLAN prüfen und nochmal versuchen. Hält es länger an: Server prüfen bzw. Support anrufen.'); });
        });
    });

    // ── Kategorie für neue Garne/Bücher: oben wählen -> in alle leeren Zeilen eintragen ──
    document.getElementById('li-kat-uebernehmen')?.addEventListener('click', function () {
        const wert = document.getElementById('li-kat-alle').value;
        if (!wert) return;
        document.querySelectorAll('.li-kat').forEach(s => { if (!s.value) s.value = wert; });
    });
    function kategorien() {
        const k = {};
        document.querySelectorAll('.li-wahl').forEach(function (tr) {
            const s = tr.querySelector('.li-kat');
            if (s && s.value) k[tr.dataset.vnr] = parseInt(s.value, 10);
        });
        return k;
    }

    function abschnitt(von, kat) {
        return fetch(window.BASE_PATH + '/artikel/lang_import.php', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ aktion: 'ausfuehren', datei: window.LI_DATEI, lieferant_id: window.LI_LIEFERANT, von: von, kategorien: kat })
        }).then(r => r.json());
    }

    start.addEventListener('click', async function () {
        const kat = kategorien();
        const ohne = [...document.querySelectorAll('.li-wahl')]
            .filter(tr => tr.querySelector('.li-kat') && !tr.querySelector('.li-kat').value && tr.querySelector('.li-wahl-cb').checked).length;
        const frage = 'Import jetzt starten? Vorher macht das ERP automatisch eine Datenbank-Sicherung.'
            + (ohne ? `\n\n${ohne} neue Garne/Bücher haben noch keine Kategorie.` : '');
        if (!confirm(frage)) return;
        start.disabled = true;
        box.style.display = 'block';
        const summe = {}; const fehler = [];
        let von = 0, gesamt = 1, gesichert = '';
        text.textContent = 'Datenbank wird gesichert …';
        try {
            while (von < gesamt) {
                const d = await abschnitt(von, kat);
                if (!d.erfolg) throw new Error(d.fehler || 'Fehler');
                if (d.sicherung) gesichert = `Vorher gesichert: ${esc(d.sicherung.datei)} (${String(d.sicherung.mb).replace('.', ',')} MB – zurückspielen unter ··· → Updates).`;
                gesamt = d.gesamt;
                von = d.bis;
                Object.entries(d.ergebnis).forEach(([k, v]) => summe[k] = (summe[k] || 0) + v);
                fehler.push(...d.fehler);
                balken.style.width = Math.round(von / Math.max(gesamt, 1) * 100) + '%';
                text.textContent = `${von} von ${gesamt} Vätern verarbeitet …`;
                if (gesamt === 0) break;
            }
            text.textContent = 'Fertig.';
        } catch (e) {
            text.innerHTML = `<span style="color:#9B2C2C">✗ ${esc(e.message)} – abgebrochen nach ${von} von ${gesamt}. Erneut starten ist gefahrlos (Vorhandenes wird nicht doppelt angelegt).</span>`;
            start.disabled = false;
        }
        ergebnisBox.innerHTML = `<div class="card" style="padding:var(--space-md);margin-top:var(--space-sm);font-size:13px">
            <strong>Ergebnis:</strong> ${summe.vaeter_neu || 0} Väter neu, ${summe.kinder_neu || 0} Farben neu, ${summe.einzel_neu || 0} Bücher neu,
            ${summe.aktualisiert || 0} aktualisiert, ${summe.auslauf || 0} auf Auslauf, ${summe.uebersprungen || 0} übersprungen.
            ${fehler.length ? `<div style="color:#9B2C2C;margin-top:8px"><strong>${fehler.length} Fehler</strong> (dieser Vater wurde komplett ausgelassen):<br>${fehler.map(esc).join('<br>')}</div>` : ''}
            ${gesichert ? `<div style="margin-top:8px;color:var(--color-text-muted)">${gesichert}</div>` : ''}
            <div style="margin-top:8px"><a href="liste.php?q=LY-" class="btn btn-secondary btn-sm">Zur Artikelliste</a></div>
        </div>`;
    });
})();
