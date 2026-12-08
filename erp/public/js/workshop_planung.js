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

const wsEuro = n => Number(n).toLocaleString('de-AT', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';

async function wsAbmelden(id) {
    const grund = prompt('Abmelden – der Platz wird frei.\n\nGrund (optional):', '');
    if (grund === null) return;

    // Stornogebühr: Vorschlag laut Stornoregel, änderbar (Kulanz → Grund Pflicht)
    const v = await wsTnPost({ aktion: 'storno_vorschlag', id });
    let gebuehr = '', kulanz = '';
    if (v.erfolg && v.preis !== null) {
        const info = v.regel
            ? `Stornoregel „${v.regel}“: ${v.tage} Tage vor Beginn → ${String(v.prozent).replace('.', ',')} % = ${wsEuro(v.gebuehr)}`
            : 'Für diesen Termin gilt keine Stornoregel.';
        const eingabe = prompt(`${info}\nPreis des Platzes: ${wsEuro(v.preis)}\n\n`
            + 'Stornogebühr in € (0 = alles zurück; Ersatzperson oder Platz nachbesetzt → meist 0):',
            String(v.gebuehr ?? 0).replace('.', ','));
        if (eingabe === null) return;
        gebuehr = eingabe.trim() === '' ? '0' : eingabe.trim();
        const zahl = parseFloat(gebuehr.replace(',', '.'));
        if (isNaN(zahl) || zahl < 0) return alert('Bitte einen Betrag eingeben.');
        if (v.gebuehr !== null && Math.abs(zahl - v.gebuehr) > 0.004) {
            kulanz = prompt('Die Gebühr weicht von der Stornoregel ab. Grund (wird protokolliert):', 'Kulanz');
            if (kulanz === null || kulanz.trim() === '') return;
        }
    }

    const d = await wsTnPost({ aktion: 'abmelden', id, grund, gebuehr, kulanz });
    if (!d.erfolg) return alert(d.fehler || 'Fehler');
    const betrag = d.erstattung !== null && d.erstattung !== undefined
        ? `\n\nStornogebühr ${wsEuro(d.gebuehr)} → Erstattung ${wsEuro(d.erstattung)}` : '';
    if (d.auftrag) {
        if (d.erstattung === 0) {
            alert('Abgemeldet – der Platz ist frei.' + betrag + '\n\nKeine Erstattung: der Platz bleibt am Auftrag ' + d.auftrag.nr + ' verrechnet.');
            return wsNeuLaden(d.termin_id);
        }
        // Platz bleibt am Auftrag verrechnet, bis die Menge verringert bzw. gutgeschrieben wird
        const ziel = d.auftrag.beleg
            ? { text: 'Rechnungskorrektur (Gutschrift) erstellen', url: '/auftraege/gutschrift_erstellen.php?auftrag_id=' + d.auftrag.id }
            : { text: 'Auftrag bearbeiten und die Menge um 1 verringern'
                      + (d.auftrag.bezahlt ? ' – schon bezahlt: danach Rechnung erstellen, dann „Rückerstattung buchen“' : ''),
                url: '/auftraege/bearbeiten.php?id=' + d.auftrag.id };
        const geld = confirm('Abgemeldet – der Platz ist frei.' + betrag + '\n\nJetzt das Geld zurückgeben bzw. den Platz aus der Rechnung nehmen?\n\n'
            + 'OK = ' + ziel.text + ' (' + d.auftrag.nr + ')\n'
            + 'Abbrechen = später, der Platz bleibt vorerst verrechnet');
        if (geld) { location.href = window.BASE_PATH + ziel.url; return; }
    } else if (d.bon_nr) {
        alert('Abgemeldet – der Platz ist frei.' + betrag
            + (d.erstattung === 0 ? '\n\nKeine Erstattung.' : '\n\nGeld zurück: an der Kasse als Retoure zum Bon ' + d.bon_nr + ' buchen.'));
    }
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
    const mail = confirm('Soll die Kundin den neuen Termin per Mail bekommen (mit Kalender-Eintrag)?\n\nOK = Mail schicken, Abbrechen = ohne Mail umbuchen');
    const d = await wsTnPost({ aktion: 'umbuchen', id, termin_id: ziel.id, mail: mail ? 1 : 0 });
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

// ── Warteliste (Migration 279) ──────────────────────────────────────────────
async function wsWlPost(daten) {
    const fd = new FormData();
    Object.entries(daten).forEach(([k, v]) => fd.append(k, v));
    try {
        const r = await fetch(window.BASE_PATH + '/workshops/warteliste_aktion.php', { method: 'POST', body: fd });
        return await r.json();
    } catch (e) {
        return { erfolg: false, fehler: 'Verbindung fehlgeschlagen' };
    }
}

async function wsWlEintragen(terminId) {
    const box = document.getElementById('ws-wl-form-' + terminId);
    const daten = { aktion: 'eintragen', termin_id: terminId };
    box.querySelectorAll('input').forEach(i => daten[i.name] = i.value);
    const d = await wsWlPost(daten);
    if (!d.erfolg) { alert(d.fehler || 'Fehler'); return; }
    if (d.doppelt) alert('Diese E-Mail-Adresse steht schon auf der Warteliste.');
    wsNeuLaden(terminId);
}

async function wsWl(aktion, id, terminId) {
    if (aktion === 'anbieten' && !confirm('Platz anbieten?\n\nDer Platz wird 24 Stunden reserviert. Ist eine E-Mail-Adresse da, geht sofort eine Mail hinaus.')) return;
    if (aktion === 'entfernen' && !confirm('Von der Warteliste entfernen?')) return;
    if (aktion === 'zusagen' && !confirm('Hat zugesagt?\n\nDie Reservierung fällt weg. Danach bitte wie gewohnt buchen: Auftrag mit dem Termin anlegen oder an der Kasse.')) return;
    const d = await wsWlPost({ aktion, id });
    if (!d.erfolg) { alert(d.fehler || 'Fehler'); return; }
    if (aktion === 'anbieten') {
        const bis = new Date(d.bis.replace(' ', 'T')).toLocaleString('de-AT', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
        alert(d.mail ? `Mail ist hinaus. Reserviert bis ${bis}.`
                     : `Keine E-Mail-Adresse – bitte anrufen${d.telefon ? ': ' + d.telefon : ''}.\nReserviert bis ${bis}.`);
    }
    wsNeuLaden(terminId);
}
