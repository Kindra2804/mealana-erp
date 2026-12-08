// Einstellungen → Kanäle: „Verbindung testen“ je Kanal (ruft einstellungen/kanal_test.php auf).
// Schickt die Werte aus dem Formular mit (auch ungespeichert) und zeigt das Ergebnis Schritt für Schritt.
document.addEventListener('click', async (e) => {
    const knopf = e.target.closest('[data-kanal-test]');
    if (!knopf) return;
    const form = knopf.closest('form');
    const feld = form.querySelector('.kanal-test-ergebnis');

    const fd = new FormData();
    fd.append('shop_id', knopf.dataset.kanalTest);
    for (const name of ['wc_url', 'wc_key', 'wc_secret', 'wp_username', 'wp_app_password']) {
        fd.append(name, form.elements[name]?.value ?? '');
    }

    knopf.disabled = true;
    feld.hidden = false;
    feld.style.borderLeft = '3px solid var(--color-border)';
    feld.textContent = 'Prüfe Verbindung …';
    try {
        const antwort = await fetch(BASE_PATH + '/einstellungen/kanal_test.php', { method: 'POST', body: fd });
        const d = await antwort.json();
        feld.replaceChildren();
        if (d.fehler) {
            feld.textContent = d.fehler;
        }
        for (const s of d.schritte || []) {
            const zeile = document.createElement('div');
            zeile.style.padding = '2px 0';
            const zeichen = s.ok === true ? '✓' : s.ok === false ? '✗' : '•';
            const farbe = s.ok === true ? 'var(--color-success)' : s.ok === false ? 'var(--color-danger)' : 'var(--color-text-muted)';
            const b = document.createElement('b');
            b.style.color = farbe;
            b.textContent = `${zeichen} ${s.name}: `;
            zeile.append(b, document.createTextNode(s.text));
            if (s.ms !== null && s.ms !== undefined) {
                const z = document.createElement('span');
                z.style.color = 'var(--color-text-muted)';
                z.textContent = ` (${s.ms} ms)`;
                zeile.append(z);
            }
            feld.append(zeile);
        }
        feld.style.borderLeft = '3px solid ' + (d.erfolg ? 'var(--color-success)' : 'var(--color-danger)');
    } catch (err) {
        feld.textContent = 'Der Test konnte nicht ausgeführt werden (' + err.message + ').';
        feld.style.borderLeft = '3px solid var(--color-danger)';
    } finally {
        knopf.disabled = false;
    }
});
