// Verkauf → Workshops (Planung): Termin aufklappen, Teilnehmer pflegen (Migration 276)

function wsToggle(id) {
    const z = document.getElementById('ws-detail-' + id);
    const offen = z.style.display !== 'none';
    z.style.display = offen ? 'none' : '';
    const kopf = z.previousElementSibling;
    kopf.classList.toggle('offen', !offen);
    const s = kopf.querySelector('strong');
    s.textContent = s.textContent.replace(/^[▸▾]/, offen ? '▸' : '▾');
}

async function wsTnPost(daten) {
    const fd = new FormData();
    Object.entries(daten).forEach(([k, v]) => fd.append(k, v));
    try {
        const r = await fetch(window.BASE_PATH + '/workshops/teilnehmer_aktion.php', { method: 'POST', body: fd });
        return await r.json();
    } catch (e) {
        return { erfolg: false, fehler: 'Verbindung fehlgeschlagen' };
    }
}

function wsNeuLaden(terminId) {
    const url = new URL(location.href);
    url.searchParams.set('termin', terminId);
    location.href = url.toString();
}

async function wsName(inp) {
    const d = await wsTnPost({ aktion: 'name', id: inp.dataset.id, name: inp.value });
    if (!d.erfolg) {
        alert(d.fehler || 'Fehler');
        inp.value = inp.dataset.alt;
        return;
    }
    inp.dataset.alt = inp.value;
    inp.style.background = '#E6F4EA';
    setTimeout(() => inp.style.background = '', 900);
}

async function wsAnwesend(id, wert) {
    const d = await wsTnPost({ aktion: 'anwesend', id, anwesend: wert ? 1 : 0 });
    if (!d.erfolg) alert(d.fehler || 'Fehler');
}

async function wsAbmelden(id) {
    const grund = prompt('Abmelden – der Platz wird frei.\nGeld zurück / Gutschein bitte im Auftrag bzw. an der Kasse.\n\nGrund (optional):', '');
    if (grund === null) return;
    const d = await wsTnPost({ aktion: 'abmelden', id, grund });
    if (!d.erfolg) return alert(d.fehler || 'Fehler');
    wsNeuLaden(d.termin_id);
}

async function wsUmbuchen(id, vaterId, aktuellerTermin) {
    const ziele = (window.WS_TERMINE_JE_WORKSHOP[vaterId] || []).filter(t => t.id !== aktuellerTermin && t.frei > 0);
    if (!ziele.length) return alert('Es gibt keinen anderen kommenden Termin mit freien Plätzen.');
    const liste = ziele.map((t, i) => `${i + 1}) ${t.text} – noch ${t.frei} frei`).join('\n');
    const wahl = prompt('Auf welchen Termin umbuchen? Nummer eingeben:\n\n' + liste, '1');
    if (wahl === null) return;
    const ziel = ziele[parseInt(wahl, 10) - 1];
    if (!ziel) return alert('Bitte eine Nummer aus der Liste eingeben.');
    const d = await wsTnPost({ aktion: 'umbuchen', id, termin_id: ziel.id });
    if (!d.erfolg) return alert(d.fehler || 'Fehler');
    wsNeuLaden(ziel.id);
}

async function wsOhneBeleg(terminId, frei) {
    if (frei <= 0 && !confirm('Der Termin ist voll. Trotzdem einen zusätzlichen Platz vergeben?')) return;
    const namen = prompt('Platz ohne Beleg (z. B. Gratisplatz, Begleitung der Kursleitung, Nachtrag).\n'
        + 'Bezahlte Anmeldungen bitte über Auftrag oder Kasse.\n\nName(n), mehrere mit Komma trennen:', '');
    if (!namen) return;
    const d = await wsTnPost({ aktion: 'ohne_beleg', termin_id: terminId, namen, ueberbuchen: frei <= 0 ? 1 : 0 });
    if (!d.erfolg) return alert(d.fehler || 'Fehler');
    wsNeuLaden(terminId);
}
