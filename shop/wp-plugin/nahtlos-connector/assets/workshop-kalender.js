/**
 * NAHTLOS Connector — Workshop-Kalender [nahtlos_workshop_kalender] (ab 1.14.0)
 * Holt die Termine per REST (aktuelle freie Plätze) und zeichnet Monatsansicht oder Liste.
 * Ohne Bibliotheken; Texte auf „du“ (Handarbeits-Shops).
 */
(function () {
    'use strict';
    var MONATE = ['Jänner', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    var WT = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
    var LISTE_ANFANG = 8;

    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined && text !== null) e.textContent = text;
        return e;
    }
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function ym(datum) { return datum.slice(0, 7); }
    function tagMonat(datum) { return parseInt(datum.slice(8, 10), 10) + '.' + parseInt(datum.slice(5, 7), 10) + '.'; }
    function datumObj(s) { return new Date(+s.slice(0, 4), +s.slice(5, 7) - 1, +s.slice(8, 10)); }

    function platzText(t) {
        if (t.status === 'voll') return 'ausgebucht';
        if (t.status === 'geschlossen') return 'Anmeldung geschlossen';
        if (t.status === 'vorbei') return 'vorbei';
        if (t.status === 'wenige') return 'nur noch ' + t.frei + (t.frei === 1 ? ' Platz' : ' Plätze');
        return t.frei + (t.frei === 1 ? ' Platz frei' : ' Plätze frei');
    }
    function kurzStatus(t) {
        if (t.status === 'voll') return 'ausgebucht';
        if (t.status === 'geschlossen') return 'geschlossen';
        if (t.status === 'vorbei') return '';
        return t.frei + ' frei';
    }
    /** „Di 15.12., 18:00–20:30“ bzw. „2 Termine: 15. + 22.12., 18:00–20:30“ / „2 Termine: Fr 1.1. 15:00, Sa 2.1. 09:00“ */
    function wannText(t) {
        var p = t.teile;
        if (p.length === 1) return p[0].wt + ' ' + tagMonat(p[0].datum) + ', ' + p[0].von + '–' + p[0].bis;
        var gleich = p.every(function (x) { return x.von === p[0].von && x.bis === p[0].bis; });
        if (gleich) {
            return p.length + ' Termine: ' + p.map(function (x) { return tagMonat(x.datum); }).join(' + ') + ', ' + p[0].von + '–' + p[0].bis;
        }
        return p.length + ' Termine: ' + p.map(function (x) { return x.wt + ' ' + tagMonat(x.datum) + ' ' + x.von; }).join(', ');
    }
    /** Für die Suche: klein, ohne Umlaute/Akzente, ß → ss, nur Buchstaben/Ziffern */
    function norm(s) {
        return String(s || '').toLowerCase().replace(/ß/g, 'ss').normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .replace(/ae/g, 'a').replace(/oe/g, 'o').replace(/ue/g, 'u').replace(/[^a-z0-9]+/g, ' ').trim();
    }
    /** Tippfehler-Abstand (Levenshtein mit vertauschten Nachbarn = 1 Fehler), bricht ab über max */
    function abstand(a, b, max) {
        if (Math.abs(a.length - b.length) > max) return max + 1;
        var d = [], i, j;
        for (i = 0; i <= a.length; i++) { d[i] = [i]; }
        for (j = 0; j <= b.length; j++) { d[0][j] = j; }
        for (i = 1; i <= a.length; i++) {
            var zeileMin = max + 1;
            for (j = 1; j <= b.length; j++) {
                var k = a[i - 1] === b[j - 1] ? 0 : 1;
                d[i][j] = Math.min(d[i - 1][j] + 1, d[i][j - 1] + 1, d[i - 1][j - 1] + k);
                if (i > 1 && j > 1 && a[i - 1] === b[j - 2] && a[i - 2] === b[j - 1]) d[i][j] = Math.min(d[i][j], d[i - 2][j - 2] + 1);
                if (d[i][j] < zeileMin) zeileMin = d[i][j];
            }
            if (zeileMin > max) return max + 1;
        }
        return d[a.length][b.length];
    }
    /** Passt jedes Suchwort (≥ 2 Zeichen) zu einem Wort im Text? Erlaubt 1 Fehler ab 4, 2 Fehler ab 7 Zeichen, auch angefangene Wörter */
    function passt(suchWoerter, text) {
        var w = text.split(' '), ganz = text.replace(/ /g, '');
        return suchWoerter.every(function (q) {
            if (q.length >= 4 && ganz.indexOf(q) >= 0) return true;          // auch in zusammengesetzten Wörtern
            var tol = q.length <= 3 ? 0 : (q.length <= 6 ? 1 : 2);
            return w.some(function (t) {
                if (t.indexOf(q) === 0) return true;
                if (!tol) return false;
                return abstand(q, t, tol) <= tol || (t.length > q.length && abstand(q, t.slice(0, q.length), tol) <= tol);
            });
        });
    }

    function knopfText(t) {
        if (t.status === 'voll') return 'Zur Warteliste →';
        if (t.status === 'frei' || t.status === 'wenige') return 'Zur Anmeldung →';
        return 'Zum Workshop →';
    }

    function Kalender(box) {
        this.box = box;
        this.filterAn = box.getAttribute('data-filter') === '1';
        this.sucheAn = box.getAttribute('data-suche') !== '0';
        this.q = [];
        this.nurListe = box.getAttribute('data-ansicht') === 'liste';
        this.mobil = window.matchMedia('(max-width: 720px)');
        this.kat = 0;
        this.liste = this.nurListe || this.mobil.matches;
        this.listeAlle = false;
        var self = this;
        fetch(box.getAttribute('data-url'), { credentials: 'omit' })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (d) { self.start(d); })
            .catch(function () { box.innerHTML = ''; box.appendChild(el('p', 'nahtlos-kal-leer', 'Die Termine konnten gerade nicht geladen werden. Bitte versuch es später noch einmal.')); });
        this.mobil.addEventListener && this.mobil.addEventListener('change', function () {
            if (!self.daten) return;
            self.liste = self.nurListe || self.mobil.matches || self.liste;
            self.zeichnen();
        });
        document.addEventListener('click', function (e) {
            if (self.karte && !self.karte.contains(e.target) && !e.target.closest('.nahtlos-kal-eintrag')) self.karteZu();
        });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') self.karteZu(); });
    }

    Kalender.prototype.start = function (d) {
        this.daten = d;
        this.monat = ym(d.heute);
        this.letzterMonat = this.monat;
        var self = this;
        d.termine.forEach(function (t) {
            t.teile.forEach(function (p) { if (ym(p.datum) > self.letzterMonat) self.letzterMonat = ym(p.datum); });
        });
        d.termine.forEach(function (t) { t._such = norm(t.such || t.titel); });
        this.box.innerHTML = '';
        if (this.sucheAn && d.termine.length) this.box.appendChild(this.suchzeile());
        this.inhalt = el('div', 'nahtlos-kal-inhalt');
        this.box.appendChild(this.inhalt);
        this.zeichnen();
    };

    Kalender.prototype.suchzeile = function () {
        var self = this, z = el('div', 'nahtlos-kal-suche'), timer;
        var f = el('input');
        f.type = 'search';
        f.placeholder = 'Workshop suchen … z. B. Socken, Häkeln';
        f.setAttribute('aria-label', 'Workshops durchsuchen');
        f.autocomplete = 'off';
        f.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(function () {
                self.q = norm(f.value).split(' ').filter(function (x) { return x.length >= 2; });
                self.zeichnen();
            }, 150);
        });
        f.addEventListener('keydown', function (e) { if (e.key === 'Escape') { f.value = ''; self.q = []; self.zeichnen(); } });
        this.sucheEl = f;
        z.appendChild(f);
        return z;
    };

    Kalender.prototype.termine = function () {
        var k = this.kat, q = this.q;
        return this.daten.termine.filter(function (t) {
            return (!k || t.kat.indexOf(k) >= 0) && (!q.length || passt(q, t._such));
        });
    };

    Kalender.prototype.zeichnen = function () {
        this.karteZu();
        var b = this.inhalt, sucht = this.q.length > 0;
        b.innerHTML = '';
        this.box.classList.toggle('ist-liste', this.liste || sucht);
        b.appendChild(sucht ? this.suchKopf() : this.leiste());
        if (this.filterAn && this.daten.kategorien.length >= 2) b.appendChild(this.filterLeiste());
        b.appendChild(this.liste || sucht ? this.listeAnsicht() : this.monatAnsicht());
    };

    Kalender.prototype.leiste = function () {
        var self = this, l = el('div', 'nahtlos-kal-leiste');
        if (!this.liste) {
            var j = +this.monat.slice(0, 4), m = +this.monat.slice(5, 7);
            var zurueck = el('button', 'nahtlos-kal-pfeil', '‹'), weiter = el('button', 'nahtlos-kal-pfeil', '›');
            zurueck.type = weiter.type = 'button';
            zurueck.setAttribute('aria-label', 'Voriger Monat'); weiter.setAttribute('aria-label', 'Nächster Monat');
            zurueck.disabled = this.monat <= ym(this.daten.heute);
            weiter.disabled = this.monat >= this.letzterMonat;
            zurueck.onclick = function () { self.monatPlus(-1); };
            weiter.onclick = function () { self.monatPlus(1); };
            l.appendChild(zurueck);
            l.appendChild(el('span', 'nahtlos-kal-monat', MONATE[m - 1] + ' ' + j));
            l.appendChild(weiter);
        } else {
            l.appendChild(el('span', 'nahtlos-kal-monat', 'Nächste Termine'));
        }
        if (!this.nurListe && !this.mobil.matches) {
            var u = el('div', 'nahtlos-kal-umschalter');
            [['Monat', false], ['Liste', true]].forEach(function (x) {
                var k = el('button', x[1] === self.liste ? 'ist-aktiv' : '', x[0]);
                k.type = 'button';
                k.onclick = function () { self.liste = x[1]; self.zeichnen(); };
                u.appendChild(k);
            });
            l.appendChild(u);
        }
        return l;
    };

    Kalender.prototype.suchKopf = function () {
        var self = this, l = el('div', 'nahtlos-kal-leiste');
        var n = this.termine().filter(function (t) { return t.status !== 'vorbei'; }).length;
        l.appendChild(el('span', 'nahtlos-kal-monat', n ? (n === 1 ? '1 Termin gefunden' : n + ' Termine gefunden') : 'Nichts gefunden'));
        var zurueck = el('button', 'nahtlos-kal-mehr', 'Alle Termine anzeigen');
        zurueck.type = 'button';
        zurueck.onclick = function () { self.sucheEl.value = ''; self.q = []; self.zeichnen(); self.sucheEl.focus(); };
        l.appendChild(zurueck);
        return l;
    };

    Kalender.prototype.filterLeiste = function () {
        var self = this, f = el('div', 'nahtlos-kal-filter');
        [{ id: 0, name: 'Alle' }].concat(this.daten.kategorien).forEach(function (k) {
            var c = el('button', k.id === self.kat ? 'ist-aktiv' : '', k.name);
            c.type = 'button';
            c.onclick = function () { self.kat = k.id; self.zeichnen(); };
            f.appendChild(c);
        });
        return f;
    };

    Kalender.prototype.monatPlus = function (n) {
        var j = +this.monat.slice(0, 4), m = +this.monat.slice(5, 7) - 1 + n;
        var d = new Date(j, m, 1);
        this.monat = d.getFullYear() + '-' + pad(d.getMonth() + 1);
        this.zeichnen();
    };

    Kalender.prototype.monatAnsicht = function () {
        var self = this, heute = this.daten.heute;
        var j = +this.monat.slice(0, 4), m = +this.monat.slice(5, 7) - 1;
        var erster = new Date(j, m, 1);
        var start = new Date(j, m, 1 - ((erster.getDay() + 6) % 7));   // Montag davor
        var ende = new Date(j, m + 1, 0);
        var tageBisSonntag = 6 - ((ende.getDay() + 6) % 7);
        var letzter = new Date(j, m + 1, tageBisSonntag);

        // Einträge je Tag
        var jeTag = {};
        this.termine().forEach(function (t) {
            t.teile.forEach(function (p, i) {
                (jeTag[p.datum] = jeTag[p.datum] || []).push({ t: t, p: p, i: i });
            });
        });

        var gitter = el('div', 'nahtlos-kal-gitter');
        WT.forEach(function (w) { gitter.appendChild(el('div', 'nahtlos-kal-wt', w)); });
        for (var d = new Date(start); d <= letzter; d.setDate(d.getDate() + 1)) {
            var s = d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
            var zelle = el('div', 'nahtlos-kal-tag');
            if (d.getMonth() !== m) zelle.classList.add('ist-fremd');
            if (s < heute) zelle.classList.add('ist-vorbei');
            var zahl = el('span', 'nahtlos-kal-zahl', d.getMonth() !== m && d.getDate() === 1 ? '1. ' + MONATE[d.getMonth()].slice(0, 3) : String(d.getDate()));
            if (s === heute) { zelle.classList.add('ist-heute'); zahl.appendChild(el('small', '', 'heute')); }
            zelle.appendChild(zahl);
            (jeTag[s] || []).sort(function (a, b) { return a.p.von < b.p.von ? -1 : 1; }).forEach(function (e) {
                zelle.appendChild(self.eintrag(e.t, e.p, e.i));
            });
            gitter.appendChild(zelle);
        }
        var w = el('div', 'nahtlos-kal-monatsansicht');
        w.appendChild(gitter);
        if (!this.termine().some(function (t) { return t.teile.some(function (p) { return ym(p.datum) === self.monat; }); })) {
            w.appendChild(el('p', 'nahtlos-kal-leer', 'In diesem Monat gibt es keine Workshops.'));
        }
        w.appendChild(this.legende());
        return w;
    };

    Kalender.prototype.eintrag = function (t, p, i) {
        var self = this, n = t.teile.length;
        var b = el('button', 'nahtlos-kal-eintrag st-' + t.status + (i > 0 ? ' ist-teil' : ''));
        b.type = 'button';
        var zeile = p.von + (i > 0 || n > 1 ? ' · Teil ' + (i + 1) + '/' + n : (kurzStatus(t) ? ' · ' + kurzStatus(t) : ''));
        b.appendChild(el('span', 'nahtlos-kal-zeit', zeile));
        b.appendChild(el('span', 'nahtlos-kal-titel', t.titel));
        if (t.status === 'wenige' && i === 0) b.appendChild(el('span', 'nahtlos-kal-punkt'));
        b.setAttribute('aria-label', t.titel + ', ' + wannText(t) + ', ' + platzText(t));
        b.onclick = function (e) { e.stopPropagation(); self.karteAuf(t, b); };
        return b;
    };

    Kalender.prototype.karteAuf = function (t, anker) {
        this.karteZu();
        var k = el('div', 'nahtlos-kal-karte');
        k.setAttribute('role', 'dialog');
        k.appendChild(el('strong', 'nahtlos-kal-karte-titel', t.titel));
        k.appendChild(el('div', '', '📅 ' + wannText(t)));
        if (t.ort) k.appendChild(el('div', '', '📍 ' + t.ort));
        k.appendChild(el('div', '', (t.material ? '🧶 Material inklusive · ' : '') + t.preis));
        k.appendChild(el('span', 'nahtlos-kal-badge st-' + t.status, platzText(t)));
        var a = el('a', 'nahtlos-kal-knopf', knopfText(t));
        a.href = t.url;
        k.appendChild(a);
        var zu = el('button', 'nahtlos-kal-zu', '×');
        zu.type = 'button'; zu.setAttribute('aria-label', 'Schließen');
        var self = this;
        zu.onclick = function () { self.karteZu(); };
        k.appendChild(zu);
        this.box.appendChild(k);
        // neben dem Eintrag, innerhalb der Box
        var bb = this.box.getBoundingClientRect(), ab = anker.getBoundingClientRect();
        var links = ab.right - bb.left + 10;
        if (links + k.offsetWidth > bb.width) links = Math.max(0, ab.left - bb.left - k.offsetWidth - 10);
        k.style.left = links + 'px';
        k.style.top = Math.max(0, ab.top - bb.top - 20) + 'px';
        this.karte = k;
        a.focus({ preventScroll: true });
    };

    Kalender.prototype.karteZu = function () {
        if (this.karte) { this.karte.remove(); this.karte = null; }
    };

    Kalender.prototype.legende = function () {
        var l = el('div', 'nahtlos-kal-legende');
        [['st-frei', 'Plätze frei'], ['st-wenige', 'nur noch wenige'], ['st-voll', 'ausgebucht – Warteliste auf der Workshop-Seite'], ['ist-teil', 'weiterer Teil']].forEach(function (x) {
            var s = el('span');
            s.appendChild(el('i', x[0]));
            s.appendChild(document.createTextNode(x[1]));
            l.appendChild(s);
        });
        return l;
    };

    Kalender.prototype.listeAnsicht = function () {
        var self = this, w = el('div', 'nahtlos-kal-listenansicht');
        var kommend = this.termine().filter(function (t) { return t.status !== 'vorbei'; });
        if (!kommend.length) {
            w.appendChild(el('p', 'nahtlos-kal-leer', this.q.length
                ? 'Dazu haben wir gerade keinen Workshop. Versuch es mit einem anderen Wort – oder schau dir alle Termine an.'
                : 'Gerade sind keine Workshops geplant – schau bald wieder vorbei!'));
            return w;
        }
        var zeigen = this.listeAlle || this.q.length ? kommend : kommend.slice(0, LISTE_ANFANG), monat = '';
        zeigen.forEach(function (t) {
            var p0 = t.teile[0];
            if (ym(p0.datum) !== monat) {
                monat = ym(p0.datum);
                w.appendChild(el('div', 'nahtlos-kal-monatskopf', MONATE[+monat.slice(5, 7) - 1] + ' ' + monat.slice(0, 4)));
            }
            var a = el('a', 'nahtlos-kal-zeile st-' + t.status);
            a.href = t.url;
            var blk = el('span', 'nahtlos-kal-datum');
            blk.appendChild(el('small', '', p0.wt));
            blk.appendChild(el('b', '', String(datumObj(p0.datum).getDate())));
            a.appendChild(blk);
            var txt = el('span', 'nahtlos-kal-text');
            txt.appendChild(el('strong', '', t.titel));
            txt.appendChild(el('span', '', wannText(t) + (t.teile.length === 1 ? ' · ' + t.preis : '')));
            if (t.teile.length > 1 || t.material) txt.appendChild(el('span', '', (t.teile.length > 1 ? t.preis : '') + (t.material ? (t.teile.length > 1 ? ' · ' : '') + 'Material inklusive' : '')));
            txt.appendChild(el('span', 'nahtlos-kal-badge st-' + t.status, platzText(t) + (t.status === 'voll' ? ' · Warteliste ›' : '')));
            a.appendChild(txt);
            a.appendChild(el('span', 'nahtlos-kal-pfeil-r', '›'));
            w.appendChild(a);
        });
        if (!this.listeAlle && !this.q.length && kommend.length > LISTE_ANFANG) {
            var mehr = el('button', 'nahtlos-kal-mehr', 'Weitere Termine');
            mehr.type = 'button';
            mehr.onclick = function () { self.listeAlle = true; self.zeichnen(); };
            w.appendChild(mehr);
        }
        return w;
    };

    function los() {
        document.querySelectorAll('.nahtlos-kal').forEach(function (b) { if (!b._kal) b._kal = new Kalender(b); });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', los); else los();
})();
