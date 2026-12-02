function ajax(action, data) {
    return fetch('merkmal_ajax.php', {
        method:  'POST',
        headers: { 'Content-Type': 'application/json' },
        body:    JSON.stringify(Object.assign({ action: action }, data))
    }).then(function (r) { return r.json(); });
}

// Neu laden, aber an derselben Stelle bleiben (vorher sprang die Seite nach jeder Aktion nach oben)
function reload() {
    try { sessionStorage.setItem('mv_scroll', String(window.scrollY)); } catch (e) {}
    location.reload();
}
(function () {
    try {
        var y = sessionStorage.getItem('mv_scroll');
        if (y !== null) { sessionStorage.removeItem('mv_scroll'); window.scrollTo(0, parseInt(y, 10) || 0); }
    } catch (e) {}
})();

// ── Reihenfolge: speichern ohne Neuladen ──────────────────────────
function werteReihenfolgeSpeichern(merkmalId) {
    var ids = Array.from(document.querySelectorAll('#werte-' + merkmalId + ' > .mw-zeile'))
        .map(function (z) { return parseInt(z.dataset.id, 10); });
    return ajax('werte_reihenfolge', { merkmal_id: merkmalId, ids: ids }).then(function (d) {
        if (!d.erfolg) alert(d.fehler || 'Reihenfolge konnte nicht gespeichert werden');
        return d;
    });
}
function merkmaleReihenfolgeSpeichern() {
    var ids = Array.from(document.querySelectorAll('#merkmal-liste > .mv-karte'))
        .map(function (k) { return parseInt(k.dataset.id, 10); });
    ajax('merkmale_reihenfolge', { ids: ids }).then(function (d) {
        if (!d.erfolg) alert(d.fehler || 'Reihenfolge konnte nicht gespeichert werden');
    });
}
function kurzMarkieren(el) {
    el.classList.add('mv-gemerkt');
    setTimeout(function () { el.classList.remove('mv-gemerkt'); }, 1200);
}

// ── Ziehen mit der Maus (Griff ⠿) – Werte innerhalb ihres Merkmals, Merkmal-Karten untereinander ──
(function () {
    var gezogen = null, art = null, ziel = null, oben = false;
    function aufraeumen() {
        document.querySelectorAll('.mv-ziel-oben, .mv-ziel-unten').forEach(function (e) { e.classList.remove('mv-ziel-oben', 'mv-ziel-unten'); });
    }
    document.addEventListener('dragstart', function (e) {
        var griff = e.target.closest && e.target.closest('.mv-griff');
        if (!griff) return;
        art = griff.classList.contains('mv-griff-wert') ? 'wert' : 'merkmal';
        gezogen = griff.closest(art === 'wert' ? '.mw-zeile' : '.mv-karte');
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', gezogen.id);
        try { e.dataTransfer.setDragImage(gezogen, 10, 10); } catch (x) {}
        setTimeout(function () { gezogen && gezogen.classList.add('mv-zieht'); }, 0);
    });
    document.addEventListener('dragover', function (e) {
        if (!gezogen) return;
        var z = e.target.closest && e.target.closest(art === 'wert' ? '.mw-zeile' : '.mv-karte');
        if (!z || z === gezogen) return;
        if (art === 'wert' && z.dataset.merkmal !== gezogen.dataset.merkmal) return;   // nur im selben Merkmal
        e.preventDefault();
        var r = z.getBoundingClientRect();
        oben = (e.clientY - r.top) < r.height / 2;
        aufraeumen();
        z.classList.add(oben ? 'mv-ziel-oben' : 'mv-ziel-unten');
        ziel = z;
    });
    document.addEventListener('drop', function (e) {
        if (!gezogen || !ziel) return;
        e.preventDefault();
        ziel.parentNode.insertBefore(gezogen, oben ? ziel : ziel.nextSibling);
        if (art === 'wert') werteReihenfolgeSpeichern(parseInt(gezogen.dataset.merkmal, 10));
        else merkmaleReihenfolgeSpeichern();
        if (art === 'wert') kurzMarkieren(gezogen);
    });
    document.addEventListener('dragend', function () {
        if (gezogen) gezogen.classList.remove('mv-zieht');
        aufraeumen();
        gezogen = null; ziel = null;
    });
})();

// ── „↕ Verschieben nach …“ ──────────────────────────────────────
var _vsWert = null;
function wertVerschieben(id) {
    var zeile = document.getElementById('wert-' + id);
    _vsWert = zeile;
    document.getElementById('vs-wert').textContent = zeile.dataset.wert;
    var sel = document.getElementById('vs-ziel');
    sel.innerHTML = '';
    document.querySelectorAll('#werte-' + zeile.dataset.merkmal + ' > .mw-zeile').forEach(function (z, i) {
        if (z === zeile) return;
        var o = document.createElement('option');
        o.value = z.dataset.id;
        o.textContent = (i + 1) + '. ' + z.dataset.wert;
        o.dataset.text = z.dataset.wert.toLowerCase();
        sel.appendChild(o);
    });
    document.getElementById('vs-suche').value = '';
    document.getElementById('vs-backdrop').style.display = 'flex';
    document.getElementById('vs-suche').focus();
}
function vsFiltern() {
    var q = document.getElementById('vs-suche').value.trim().toLowerCase(), erster = null;
    document.querySelectorAll('#vs-ziel option').forEach(function (o) {
        var passt = !q || o.dataset.text.includes(q);
        o.hidden = !passt;
        if (passt && !erster) erster = o;
    });
    if (erster) erster.selected = true;
}
function vsSchliessen() { document.getElementById('vs-backdrop').style.display = 'none'; }
function vsAusfuehren(wohin) {
    var zeile = _vsWert, liste = zeile.parentNode;
    if (wohin === 'oben') liste.insertBefore(zeile, liste.firstElementChild);
    else if (wohin === 'unten') liste.appendChild(zeile);
    else {
        var sel = document.getElementById('vs-ziel');
        if (!sel.value) { alert('Bitte einen Wert wählen, nach dem eingereiht wird'); return; }
        var nach = document.getElementById('wert-' + sel.value);
        liste.insertBefore(zeile, nach.nextSibling);
    }
    vsSchliessen();
    werteReihenfolgeSpeichern(parseInt(zeile.dataset.merkmal, 10)).then(function () {
        zeile.scrollIntoView({ block: 'center', behavior: 'smooth' });
        kurzMarkieren(zeile);
    });
}

// ── A–Z: alle Werte eines Merkmals alphabetisch (Zahlen natürlich: 2 vor 10) ──
function werteAlphabetisch(merkmalId) {
    if (!confirm('Alle Werte dieses Merkmals alphabetisch sortieren? Die bisherige Reihenfolge geht verloren.')) return;
    var liste = document.getElementById('werte-' + merkmalId);
    Array.from(liste.querySelectorAll(':scope > .mw-zeile'))
        .sort(function (a, b) { return a.dataset.wert.localeCompare(b.dataset.wert, 'de', { numeric: true, sensitivity: 'base' }); })
        .forEach(function (z) { liste.appendChild(z); });
    werteReihenfolgeSpeichern(merkmalId);
}

function merkmalNeu() {
    document.getElementById('mf-id').value       = '';
    document.getElementById('mf-name').value     = '';
    document.getElementById('mf-slug').value     = '';
    document.getElementById('mf-mehrfach').checked  = false;
    document.getElementById('mf-filterbar').checked = false;
    document.querySelectorAll('.mf-typ-cb').forEach(function (cb) { cb.checked = false; });
    document.getElementById('mf-fehler').textContent = '';
    document.getElementById('merkmal-backdrop').style.display = 'flex';
    document.getElementById('mf-name').focus();
}

function merkmalBearbeiten(id, m) {
    document.getElementById('mf-id').value       = id;
    document.getElementById('mf-name').value     = m.name;
    document.getElementById('mf-slug').value     = m.slug || '';
    document.getElementById('mf-mehrfach').checked  = !!m.mehrfach_auswahl;
    document.getElementById('mf-filterbar').checked = !!m.filterbar;
    document.querySelectorAll('.mf-typ-cb').forEach(function (cb) {
        cb.checked = (m.artikeltyp_ids || []).includes(parseInt(cb.value));
    });
    document.getElementById('mf-fehler').textContent = '';
    document.getElementById('merkmal-backdrop').style.display = 'flex';
}

function merkmalModalSchliessen() { document.getElementById('merkmal-backdrop').style.display = 'none'; }

function merkmalSpeichern() {
    var id       = document.getElementById('mf-id').value;
    var name     = document.getElementById('mf-name').value.trim();
    var slug     = document.getElementById('mf-slug').value.trim();
    var mehrfach = document.getElementById('mf-mehrfach').checked;
    var filterbar = document.getElementById('mf-filterbar').checked;
    var typIds   = Array.from(document.querySelectorAll('.mf-typ-cb:checked')).map(function (cb) { return parseInt(cb.value); });
    var fehlerEl = document.getElementById('mf-fehler');
    if (!name) { fehlerEl.textContent = 'Name darf nicht leer sein'; return; }
    var action = id ? 'merkmal_bearbeiten' : 'merkmal_neu';
    var btn    = document.getElementById('mf-btn-speichern');
    btn.disabled = true;
    var payload = { name: name, slug: slug, mehrfach_auswahl: mehrfach, filterbar: filterbar, artikeltyp_ids: typIds };
    if (id) payload.id = parseInt(id);
    ajax(action, payload)
        .then(function (d) {
            if (d.erfolg) reload();
            else { fehlerEl.textContent = d.fehler || 'Fehler'; btn.disabled = false; }
        });
}

function merkmalLoeschen(id, name) {
    if (!confirm('Merkmal „' + name + '" und alle zugehörigen Werte löschen?')) return;
    ajax('merkmal_loeschen', { id: id }).then(function (d) {
        if (d.erfolg) reload(); else alert(d.fehler);
    });
}

function wertNeu(merkmalId) {
    var input = document.getElementById('neu-wert-' + merkmalId);
    var wert  = input.value.trim();
    if (!wert) return;
    ajax('wert_neu', { merkmal_id: merkmalId, wert: wert }).then(function (d) {
        if (d.erfolg) reload(); else alert(d.fehler);
    });
}

function wertBearbeiten(id, wertAlt) {
    var neu = prompt('Wert bearbeiten:', wertAlt);
    if (neu === null || neu.trim() === '') return;
    ajax('wert_bearbeiten', { id: id, wert: neu.trim() }).then(function (d) {
        if (d.erfolg) reload(); else alert(d.fehler);
    });
}

// Werte-Liste eines Merkmals durchsuchen (ab 13 Werten eingeblendet)
function werteFiltern(merkmalId, q) {
    q = q.trim().toLowerCase();
    document.querySelectorAll('#werte-' + merkmalId + ' .mw-zeile').forEach(function (z) {
        z.style.display = !q || z.dataset.wert.toLowerCase().includes(q) ? 'flex' : 'none';
    });
}

// Werte zusammenführen: Quellwert geht in einem anderen Wert desselben Merkmals auf
var _zfQuelle = null;
function wertZusammenfuehren(id) {
    var zeile = document.getElementById('wert-' + id);
    _zfQuelle = id;
    document.getElementById('zf-quelle').textContent = zeile.dataset.wert;
    var n = parseInt(zeile.dataset.n, 10);
    document.getElementById('zf-anzahl').textContent = n === 1 ? '1 Artikel' : n + ' Artikel';
    var sel = document.getElementById('zf-ziel');
    sel.innerHTML = '';
    var andere = Array.from(document.querySelectorAll('.mw-zeile[data-merkmal="' + zeile.dataset.merkmal + '"]'))
        .filter(function (z) { return z !== zeile; })
        .sort(function (a, b) { return a.dataset.wert.localeCompare(b.dataset.wert, 'de'); });
    andere.forEach(function (z) {
        var o = document.createElement('option');
        o.value = z.id.replace('wert-', '');
        o.textContent = z.dataset.wert + '  (' + z.dataset.n + ')';
        o.dataset.text = z.dataset.wert.toLowerCase();
        o.dataset.orig = z.dataset.wert;
        sel.appendChild(o);
    });
    document.getElementById('zf-suche').value = '';
    document.getElementById('zf-btn').disabled = false;
    document.getElementById('zf-backdrop').style.display = 'flex';
    document.getElementById('zf-suche').focus();
}
function zfFiltern() {
    var q = document.getElementById('zf-suche').value.trim().toLowerCase();
    var erster = null;
    document.querySelectorAll('#zf-ziel option').forEach(function (o) {
        var passt = !q || o.dataset.text.includes(q);
        o.hidden = !passt;
        if (passt && !erster) erster = o;
    });
    if (erster) erster.selected = true;
}
function zfSchliessen() { document.getElementById('zf-backdrop').style.display = 'none'; }
function zfAusfuehren() {
    var sel = document.getElementById('zf-ziel');
    if (!sel.value) { alert('Bitte einen Zielwert wählen'); return; }
    var zielText = sel.options[sel.selectedIndex].dataset.orig;
    if (!confirm('„' + document.getElementById('zf-quelle').textContent + '“ wirklich in „' + zielText + '“ zusammenführen?')) return;
    document.getElementById('zf-btn').disabled = true;
    ajax('wert_zusammenfuehren', { quelle_id: _zfQuelle, ziel_id: parseInt(sel.value, 10) }).then(function (d) {
        if (d.erfolg) reload();
        else { alert(d.fehler || 'Fehler'); document.getElementById('zf-btn').disabled = false; }
    });
}

function wertLoeschen(id, wert) {
    var n = parseInt((document.getElementById('wert-' + id) || {}).dataset ? document.getElementById('wert-' + id).dataset.n : 0, 10) || 0;
    if (!confirm('Wert „' + wert + '" löschen?' + (n ? '\n\nAchtung: ' + n + ' Artikel verlieren diesen Wert. Zum Umstellen lieber „⇢ Zusammenführen“ nehmen.' : ''))) return;
    ajax('wert_loeschen', { id: id }).then(function (d) {
        if (d.erfolg) reload(); else alert(d.fehler);
    });
}

document.getElementById('mf-name').addEventListener('input', function () {
    var slugField = document.getElementById('mf-slug');
    if (!slugField.dataset.manuell) {
        slugField.value = this.value.toLowerCase()
            .replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss')
            .replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '');
    }
});
document.getElementById('mf-slug').addEventListener('input', function () {
    this.dataset.manuell = this.value ? '1' : '';
});
