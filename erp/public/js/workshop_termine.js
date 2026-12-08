// Artikel → Tab „Termine“ (Workshops, Migration 276)
// Daten: window.WS_TERMINE, window.WS_VORGABEN (aus workshops/_tab_termine.php)

const WS_TAGE = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
const WS_MONATE = ['Jänner', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
const WS_FARBEN = {
    offen:       { bg: '#E6F4EA', rand: '#2F855A', text: '#2F855A', label: 'findet statt' },
    mindestzahl: { bg: '#FFF4E5', rand: '#DD6B20', text: '#C05621', label: 'Mindestzahl fehlt' },
    voll:        { bg: '#FDECEA', rand: '#C53030', text: '#C53030', label: 'ausgebucht' },
    geschlossen: { bg: '#EDF2F7', rand: '#718096', text: '#4A5568', label: 'Buchung geschlossen' },
    vorbei:      { bg: '#F7FAFC', rand: '#CBD5E0', text: '#A0AEC0', label: 'vorbei' },
    abgesagt:    { bg: '#F7FAFC', rand: '#CBD5E0', text: '#A0AEC0', label: 'abgesagt' },
};

let wsAnsicht = (() => {
    // Startmonat: nächster kommender Termin, sonst heute
    const jetzt = new Date();
    const naechster = (window.WS_TERMINE || []).filter(t => t.beginn && new Date(t.beginn.replace(' ', 'T')) >= jetzt)
        .sort((a, b) => a.beginn.localeCompare(b.beginn))[0];
    const d = naechster ? new Date(naechster.beginn.replace(' ', 'T')) : jetzt;
    return { jahr: d.getFullYear(), monat: d.getMonth() };
})();
let wsSerieModus = false;

function wsEsc(s) {
    return String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}
function wsIso(d) {
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
}

// ── Kalender ────────────────────────────────────────────────────────────────
function wsMonat(schritt) {
    if (schritt === 0) {
        const d = new Date();
        wsAnsicht = { jahr: d.getFullYear(), monat: d.getMonth() };
    } else {
        const d = new Date(wsAnsicht.jahr, wsAnsicht.monat + schritt, 1);
        wsAnsicht = { jahr: d.getFullYear(), monat: d.getMonth() };
    }
    wsKalender();
}

function wsKalender() {
    const { jahr, monat } = wsAnsicht;
    document.getElementById('ws-monat-titel').textContent = WS_MONATE[monat] + ' ' + jahr;

    // Einträge je Tag: jeder Teil eines Termins
    const proTag = {};
    (window.WS_TERMINE || []).forEach(t => {
        t.einheiten.forEach((e, i) => {
            (proTag[e.datum] = proTag[e.datum] || []).push({ t, e, folgeTeil: i > 0, teil: i + 1 });
        });
    });

    const erster = new Date(jahr, monat, 1);
    const versatz = (erster.getDay() + 6) % 7;              // Montag = 0
    const start = new Date(jahr, monat, 1 - versatz);
    const heute = wsIso(new Date());
    let html = '<table style="width:100%;border-collapse:collapse;table-layout:fixed"><tr>';
    ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'].forEach(n => html += `<th style="font-size:11px;color:#718096;font-weight:600;padding:4px">${n}</th>`);
    html += '</tr>';
    for (let w = 0; w < 6; w++) {
        const wochenStart = new Date(start.getFullYear(), start.getMonth(), start.getDate() + w * 7);
        if (w > 3 && wochenStart.getMonth() !== monat) break;
        html += '<tr>';
        for (let i = 0; i < 7; i++) {
            const d = new Date(wochenStart.getFullYear(), wochenStart.getMonth(), wochenStart.getDate() + i);
            const iso = wsIso(d);
            const imMonat = d.getMonth() === monat;
            html += `<td onclick="wsTerminNeu('${iso}')" title="Termin am ${d.getDate()}.${d.getMonth() + 1}. anlegen"
                        style="border:1px solid #E2E8F0;vertical-align:top;height:74px;padding:3px;cursor:pointer;background:${imMonat ? '#fff' : '#F8FAFC'}">
                        <div style="font-size:11px;color:${iso === heute ? '#2D5FA6' : (imMonat ? '#718096' : '#CBD5E0')};font-weight:${iso === heute ? 700 : 400}">${d.getDate()}</div>`;
            (proTag[iso] || []).forEach(({ t, e, folgeTeil, teil }) => {
                const f = WS_FARBEN[t.status] || WS_FARBEN.offen;
                const unter = folgeTeil ? `Teil ${teil} von ${t.einheiten.length}`
                    : (t.status === 'voll' ? 'ausgebucht' : (t.status === 'mindestzahl' ? `mind. ${t.plaetze_min}!` : f.label));
                html += `<div onclick="event.stopPropagation();wsTerminBearbeiten(${t.id})" title="${wsEsc(t.text)}"
                            style="margin-top:2px;padding:2px 4px;border-radius:4px;font-size:11px;line-height:1.25;cursor:pointer;
                                   background:${f.bg};border:1px ${folgeTeil ? 'dashed' : 'solid'} ${f.rand};color:${f.text};overflow:hidden">
                            <strong>${e.von} · ${t.gebucht}/${t.plaetze_max}</strong><br><span style="font-size:10px">${wsEsc(unter)}</span></div>`;
            });
            html += '</td>';
        }
        html += '</tr>';
    }
    document.getElementById('ws-kalender').innerHTML = html + '</table>';
}

// ── Liste ───────────────────────────────────────────────────────────────────
function wsListe() {
    const alle = document.getElementById('ws-vergangene').checked;
    const zeilen = (window.WS_TERMINE || []).filter(t => alle || !['vorbei', 'abgesagt'].includes(t.status));
    const tbody = document.getElementById('ws-liste');
    if (!zeilen.length) {
        tbody.innerHTML = `<tr><td colspan="6" style="color:var(--color-text-muted);padding:12px">${(window.WS_TERMINE || []).length ? 'Keine kommenden Termine.' : 'Noch keine Termine – oben „+ Termin“ oder einen Tag im Kalender anklicken.'}</td></tr>`;
        return;
    }
    tbody.innerHTML = zeilen.map(t => {
        const f = WS_FARBEN[t.status] || WS_FARBEN.offen;
        const grau = ['vorbei', 'abgesagt'].includes(t.status) ? 'color:#A0AEC0' : '';
        return `<tr style="${grau}">
            <td>${wsEsc(t.text)}<div style="font-size:11px;color:var(--color-text-muted)">${wsEsc(t.nr)}</div></td>
            <td>${wsEsc(t.ort || '–')}</td>
            <td>${wsEsc(t.leitung)}</td>
            <td style="text-align:right">${t.gebucht} / ${t.plaetze_max}${t.plaetze_min ? `<div style="font-size:11px;color:var(--color-text-muted)">mind. ${t.plaetze_min}</div>` : ''}</td>
            <td style="color:${f.text}">${f.label}</td>
            <td style="text-align:right;white-space:nowrap">
                <a href="${window.BASE_PATH}/workshops/planung.php?termin=${t.id}" title="Teilnehmer">👥</a>
                <a href="#" onclick="wsTerminBearbeiten(${t.id});return false" title="Bearbeiten" style="margin-left:8px">✎</a>
            </td></tr>`;
    }).join('');
}

// ── Vorgaben ────────────────────────────────────────────────────────────────
function wsVorgabenUmschalten() {
    const f = document.getElementById('ws-vorgaben-form');
    const a = document.getElementById('ws-vorgaben-anzeige');
    const offen = f.style.display !== 'none';
    f.style.display = offen ? 'none' : 'block';
    a.style.display = offen ? 'flex' : 'none';
}

async function wsVorgabenSpeichern(ev) {
    ev.preventDefault();
    const d = await wsPost(new FormData(ev.target));
    if (d.erfolg) wsNeuLaden('Vorgaben gespeichert');
    else showFlash(d.fehler || 'Fehler beim Speichern', 'fehler');
    return false;
}

// ── Modal ───────────────────────────────────────────────────────────────────
function wsEinheitZeile(e) {
    const box = document.getElementById('ws-einheiten');
    const n = box.children.length;
    const div = document.createElement('div');
    div.style.cssText = 'display:flex;gap:6px;align-items:center;margin-bottom:6px';
    div.innerHTML = `<span style="width:44px;font-size:12px;color:#4A5568">Teil ${n + 1}</span>
        <input type="date" name="einheiten[${n}][datum]" class="erp-input" style="width:150px" value="${e?.datum || ''}" required>
        <input type="time" name="einheiten[${n}][von]" class="erp-input" style="width:100px" value="${e?.von || ''}" required>
        –
        <input type="time" name="einheiten[${n}][bis]" class="erp-input" style="width:100px" value="${e?.bis || ''}" required>
        ${n > 0 ? '<a href="#" title="Teil entfernen" style="color:var(--color-danger)" onclick="wsEinheitEntfernen(this);return false">🗑</a>' : ''}`;
    box.appendChild(div);
    // Folgeteil: gleiche Uhrzeit, eine Woche später vorschlagen
    if (!e && n > 0) {
        const vorher = box.children[n - 1];
        const datum = vorher.querySelector('input[type=date]').value;
        if (datum) {
            const d = new Date(datum + 'T12:00');
            d.setDate(d.getDate() + 7);
            div.querySelector('input[type=date]').value = wsIso(d);
        }
        div.querySelectorAll('input[type=time]')[0].value = vorher.querySelectorAll('input[type=time]')[0].value;
        div.querySelectorAll('input[type=time]')[1].value = vorher.querySelectorAll('input[type=time]')[1].value;
    }
}

function wsEinheitEntfernen(a) {
    a.parentElement.remove();
    // neu nummerieren
    [...document.getElementById('ws-einheiten').children].forEach((z, i) => {
        z.querySelector('span').textContent = 'Teil ' + (i + 1);
        z.querySelectorAll('input').forEach(inp => inp.name = inp.name.replace(/einheiten\[\d+\]/, `einheiten[${i}]`));
    });
}

function wsBsSetzen(form, stunden) {
    if (stunden === null || stunden === undefined) {
        form.buchungsschluss_wert.value = '';
        form.buchungsschluss_einheit.value = 'tage';
    } else if (stunden % 24 === 0) {
        form.buchungsschluss_wert.value = stunden / 24;
        form.buchungsschluss_einheit.value = 'tage';
    } else {
        form.buchungsschluss_wert.value = stunden;
        form.buchungsschluss_einheit.value = 'stunden';
    }
}

function wsLeitungAnzeigen() {
    const form = document.getElementById('ws-termin-form');
    const art = (form.querySelector('input[name=leitung_art]:checked') || {}).value || 'eigen';
    document.getElementById('ws-honorar').style.display = art === 'gast_honorar' ? 'flex' : 'none';
    document.getElementById('ws-partner').style.display = art === 'gast_partner' ? 'block' : 'none';
    form.leitung_benutzer_id.disabled = art !== 'eigen';
}

function wsModalOeffnen(titel, termin) {
    const form = document.getElementById('ws-termin-form');
    form.reset();
    document.getElementById('ws-modal-titel').textContent = titel;
    document.getElementById('ws-modal-fehler').style.display = 'none';
    document.getElementById('ws-einheiten').innerHTML = '';
    document.getElementById('ws-serie').style.display = wsSerieModus ? 'block' : 'none';
    const v = termin || window.WS_VORGABEN;
    form.termin_id.value = termin ? termin.id : '';
    form.plaetze_max.value = v.plaetze_max ?? '';
    form.plaetze_min.value = v.plaetze_min ?? '';
    wsBsSetzen(form, v.buchungsschluss_stunden);
    form.ort_id.value = v.ort_id ?? '';
    const art = termin ? termin.leitung_art : 'eigen';
    form.querySelector(`input[name=leitung_art][value=${art}]`).checked = true;
    form.leitung_benutzer_id.value = termin?.leitung_benutzer_id ?? '';
    form.leitung_name.value = termin?.leitung_name ?? '';
    form.honorar_betrag.value = termin?.honorar_betrag ? String(termin.honorar_betrag).replace('.', ',') : '';
    form.honorar_je.value = termin?.honorar_je || 'termin';
    form.leitung_partner_id.value = termin?.leitung_partner_id ?? '';
    form.hinweis.value = termin?.hinweis ?? '';
    form.stornoregel_id.value = termin?.stornoregel_id ?? '';
    wsLeitungAnzeigen();

    const neu = !termin;
    document.getElementById('ws-btn-loeschen').style.display = neu || termin.gebucht > 0 ? 'none' : '';
    document.getElementById('ws-btn-absagen').style.display = neu || termin.status === 'abgesagt' ? 'none' : '';
    document.getElementById('ws-btn-reaktivieren').style.display = !neu && termin.status === 'abgesagt' ? '' : 'none';
    document.getElementById('ws-backdrop').style.display = 'flex';
}

function wsTerminNeu(datum, serie) {
    wsSerieModus = !!serie;
    const v = window.WS_VORGABEN;
    if (!datum) {
        const d = new Date();
        d.setDate(d.getDate() + 7);
        datum = wsIso(d);
    }
    wsModalOeffnen(serie ? 'Termin-Serie anlegen' : 'Neuer Termin', null);
    const [h, m] = (v.beginn_zeit || '10:00').split(':').map(Number);
    const ende = h * 60 + m + (v.dauer_minuten || 180);
    const bis = String(Math.floor(ende / 60) % 24).padStart(2, '0') + ':' + String(ende % 60).padStart(2, '0');
    wsEinheitZeile({ datum, von: v.beginn_zeit || '10:00', bis });
}

function wsTerminBearbeiten(id) {
    const t = (window.WS_TERMINE || []).find(x => x.id === id);
    if (!t) return;
    wsSerieModus = false;
    wsModalOeffnen('Termin bearbeiten · ' + t.nr, t);
    t.einheiten.forEach(e => wsEinheitZeile(e));
}

function wsModalSchliessen() {
    document.getElementById('ws-backdrop').style.display = 'none';
}

function wsModalFehler(text) {
    const el = document.getElementById('ws-modal-fehler');
    el.textContent = '✗ ' + text;
    el.style.display = 'block';
}

async function wsPost(fd) {
    try {
        const r = await fetch(window.BASE_PATH + '/workshops/termin_aktion.php', { method: 'POST', body: fd });
        return await r.json();
    } catch (e) {
        return { erfolg: false, fehler: 'Verbindung fehlgeschlagen' };
    }
}

function wsNeuLaden(meldung) {
    sessionStorage.setItem('ws_meldung', meldung);
    const url = new URL(location.href);
    url.searchParams.set('tab', 'termine');
    location.href = url.toString();
}

async function wsTerminSpeichern(ev) {
    ev.preventDefault();
    const form = ev.target;
    const fd = new FormData(form);
    const id = form.termin_id.value;
    fd.set('aktion', id ? 'termin_speichern' : (wsSerieModus ? 'serie_anlegen' : 'termin_anlegen'));
    const d = await wsPost(fd);
    if (!d.erfolg) return wsModalFehler(d.fehler || 'Fehler beim Speichern'), false;
    wsNeuLaden(d.meldung || 'Gespeichert');
    return false;
}

async function wsTerminLoeschen() {
    const form = document.getElementById('ws-termin-form');
    if (!confirm('Termin endgültig löschen?')) return;
    const fd = new FormData();
    fd.set('aktion', 'termin_loeschen');
    fd.set('termin_id', form.termin_id.value);
    const d = await wsPost(fd);
    if (!d.erfolg) return wsModalFehler(d.fehler);
    wsNeuLaden('Termin gelöscht');
}

async function wsTerminAbsagen() {
    const form = document.getElementById('ws-termin-form');
    const t = (window.WS_TERMINE || []).find(x => x.id === Number(form.termin_id.value));
    const grund = prompt((t && t.gebucht > 0
        ? `Achtung: ${t.gebucht} Teilnehmer sind angemeldet. Rückerstattung bitte im jeweiligen Auftrag bzw. an der Kasse.\n\n` : '')
        + 'Grund für die Absage:');
    if (grund === null) return;
    const mail = t && t.gebucht > 0
        ? confirm('Sollen die Angemeldeten eine Mail bekommen („Termin abgesagt“ mit dem Grund)?\n\nOK = Mail schicken, Abbrechen = ohne Mail')
        : false;
    const fd = new FormData();
    fd.set('aktion', 'termin_absagen');
    fd.set('termin_id', form.termin_id.value);
    fd.set('grund', grund);
    fd.set('mail', mail ? '1' : '');
    const d = await wsPost(fd);
    if (!d.erfolg) return wsModalFehler(d.fehler);
    wsNeuLaden('Termin abgesagt – er ist nicht mehr buchbar' + (d.mails ? ` · ${d.mails} Mail(s) verschickt` : ''));
}

async function wsTerminReaktivieren() {
    const form = document.getElementById('ws-termin-form');
    const fd = new FormData();
    fd.set('aktion', 'termin_reaktivieren');
    fd.set('termin_id', form.termin_id.value);
    const d = await wsPost(fd);
    if (!d.erfolg) return wsModalFehler(d.fehler);
    wsNeuLaden('Termin wieder aufgenommen');
}

document.addEventListener('DOMContentLoaded', () => {
    wsKalender();
    wsListe();
    const m = sessionStorage.getItem('ws_meldung');
    if (m) {
        sessionStorage.removeItem('ws_meldung');
        if (typeof showFlash === 'function') showFlash(m, 'ok');
    }
});
