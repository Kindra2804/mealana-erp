(function () {
    var LS_KEY = 'mealana_kat_offen';

    function getState() {
        try { return JSON.parse(localStorage.getItem(LS_KEY) || '{}'); }
        catch (e) { return {}; }
    }

    function setState(s) {
        localStorage.setItem(LS_KEY, JSON.stringify(s));
    }

    var state = getState();
    document.querySelectorAll('.kat-kinder').forEach(function (el) {
        var id      = el.id;
        var toggleEl = document.getElementById('kattog-' + id.replace('kat-', ''));
        var istOffen = state[id] !== false;
        el.classList.toggle('versteckt', !istOffen);
        if (toggleEl) toggleEl.textContent = istOffen ? '▼' : '▶';
    });

    if (window.MEALANA_AKTIV_KAT) {
        (function aufklappen(nodeId) {
            var el = document.getElementById(nodeId);
            if (!el) return;
            el.classList.remove('versteckt');
            var toggleEl = document.getElementById('kattog-' + nodeId.replace('kat-', ''));
            if (toggleEl) toggleEl.textContent = '▼';
            var parent = el.parentElement;
            while (parent) {
                if (parent.classList.contains('kat-kinder')) {
                    parent.classList.remove('versteckt');
                    var pid = parent.id;
                    var pt  = document.getElementById('kattog-' + pid.replace('kat-', ''));
                    if (pt) pt.textContent = '▼';
                }
                parent = parent.parentElement;
            }
        })('kat-' + window.MEALANA_AKTIV_KAT);

        var aktiveZeile = document.querySelector('.kat-zeile.aktiv');
        if (aktiveZeile) aktiveZeile.scrollIntoView({ block: 'center', behavior: 'instant' });
    }

    window.katToggle = function (nodeId, toggleId) {
        var el = document.getElementById(nodeId);
        var t  = document.getElementById(toggleId);
        if (!el) return;
        var wirdGeoeffnet = el.classList.contains('versteckt');
        el.classList.toggle('versteckt', !wirdGeoeffnet);
        if (t) t.textContent = wirdGeoeffnet ? '▼' : '▶';
        var s = getState();
        s[nodeId] = wirdGeoeffnet;
        setState(s);
    };

    // Shop-Vorschau im Kategoriebaum (Babsi-Wunsch 2026-08-05): blendet Kategorien aus, die im
    // gewählten Kanal nicht erscheinen würden. Nutzt kat-knoten.data-shops (schon serverseitig
    // rekursiv berechnet, inkl. Vererbung + Ausschluss -- siehe ArtikelService::berechneShopChips()).
    // Rein clientseitig. Die Wahl bleibt im Browser-Tab gemerkt (sessionStorage), damit sie nach dem
    // Klick auf eine Kategorie (= Seitenneuladen) nicht verloren geht (Jacky 2026-11-26).
    var SHOP_FILTER_KEY = 'mealana_kat_shopfilter';
    var aktiverShopFilter = null;

    // Gemerkte Artikel-Tabs (js/artikel_detail.js, localStorage artikel_tab_<id>) vergessen, sobald im Baum oder
    // im Listenfilter etwas geändert wird – sonst öffnet ein Artikel Tage später noch im Tab Bilder/Merkmale (Jacky 2026-12-02)
    window.artikelTabsVergessen = function () {
        try {
            Object.keys(localStorage).filter(function (k) { return k.indexOf('artikel_tab_') === 0; })
                .forEach(function (k) { localStorage.removeItem(k); });
        } catch (e) {}
    };
    var IST_ARTIKELLISTE = /\/artikel\/liste\.php$/.test(location.pathname);

    // ohneNavigation = true: nur den Baum umschalten (beim Laden der Seite), sonst in der Artikelliste
    // auch den Kanal-Filter oben setzen/entfernen (Jacky 2026-12-02: Baum S3 gewählt, Liste zeigte trotzdem alle Kanäle)
    window.katShopFilterToggle = function (code, ohneNavigation) {
        aktiverShopFilter = (aktiverShopFilter === code) ? null : code;
        if (!ohneNavigation) {
            window.artikelTabsVergessen();
            if (IST_ARTIKELLISTE) {
                var q = new URLSearchParams(location.search);
                if (aktiverShopFilter) q.set('kanal_filter', aktiverShopFilter.slice(1)); else q.delete('kanal_filter');
                q.delete('seite');
                try { if (aktiverShopFilter) sessionStorage.setItem(SHOP_FILTER_KEY, aktiverShopFilter); else sessionStorage.removeItem(SHOP_FILTER_KEY); } catch (e) {}
                var loader = document.getElementById('page-loader');
                if (loader) loader.style.display = 'flex';
                location.href = 'liste.php?' + q.toString();
                return;
            }
        }
        try {
            if (aktiverShopFilter) sessionStorage.setItem(SHOP_FILTER_KEY, aktiverShopFilter);
            else sessionStorage.removeItem(SHOP_FILTER_KEY);
        } catch (e) {}
        document.querySelectorAll('.kat-knoten').forEach(function (knoten) {
            if (!aktiverShopFilter) { knoten.style.display = ''; return; }
            var shops = (knoten.dataset.shops || '').split(',').filter(Boolean);
            knoten.style.display = shops.indexOf(aktiverShopFilter) !== -1 ? '' : 'none';
        });
        document.querySelectorAll('.sidebar-kanal-legende-zeile-klickbar').forEach(function (zeile) {
            zeile.classList.toggle('sidebar-kanal-legende-zeile-aktiv', zeile.id === 'kat-shopfilter-zeile-' + aktiverShopFilter);
        });
        var aufhebenLink = document.getElementById('kat-shopfilter-aufheben');
        if (aufhebenLink) aufhebenLink.style.display = aktiverShopFilter ? '' : 'none';
    };

    window.katShopFilterReset = function () {
        if (aktiverShopFilter) window.katShopFilterToggle(aktiverShopFilter);
    };

    // Gemerkten Filter nach dem Neuladen wieder anwenden (nur, wenn es den Kanal noch gibt).
    // In der Artikelliste gilt der Kanal-Filter oben (URL) – so passen Baum und Liste immer zusammen.
    var gemerkt = null;
    try { gemerkt = sessionStorage.getItem(SHOP_FILTER_KEY); } catch (e) {}
    if (IST_ARTIKELLISTE) {
        var kf = new URLSearchParams(location.search).get('kanal_filter');
        gemerkt = kf ? 'S' + kf : null;
        try { if (gemerkt) sessionStorage.setItem(SHOP_FILTER_KEY, gemerkt); else sessionStorage.removeItem(SHOP_FILTER_KEY); } catch (e) {}
    }
    if (gemerkt && document.getElementById('kat-shopfilter-zeile-' + gemerkt)) {
        window.katShopFilterToggle(gemerkt, true);
    }

    // Klick auf eine Kategorie im Baum: Tabs vergessen + gewählten Kanal in die Liste mitnehmen
    document.addEventListener('click', function (e) {
        var link = e.target.closest && e.target.closest('a.kat-zeile');
        if (!link || e.target.closest('.kat-toggle')) return;
        window.artikelTabsVergessen();
        if (aktiverShopFilter && aktiverShopFilter.charAt(0) === 'S') {
            var url = new URL(link.href, location.href);
            url.searchParams.set('kanal_filter', aktiverShopFilter.slice(1));
            link.href = url.toString();
        }
    });

    // Artikelliste: Filter oben geändert oder Reset → Tabs vergessen
    document.addEventListener('submit', function (e) {
        if (e.target.matches && e.target.matches('form.filter-bar')) window.artikelTabsVergessen();
    });
    document.addEventListener('click', function (e) {
        if (e.target.closest && e.target.closest('a[href*="fresh=1"]')) window.artikelTabsVergessen();
    });
})();

window.erpNavMoreToggle = function () {
    var menu = document.getElementById('erp-nav-more-menu');
    if (!menu) return;
    menu.classList.toggle('open');
};

document.addEventListener('click', function (e) {
    var wrap = document.getElementById('erp-nav-more-wrap');
    if (wrap && !wrap.contains(e.target)) {
        var menu = document.getElementById('erp-nav-more-menu');
        if (menu) menu.classList.remove('open');
    }
});

window.katNeuOeffnen = function () {
    document.getElementById('kat-neu-modal').style.display = 'flex';
    document.getElementById('kat-neu-name').focus();
};
window.katNeuSchliessen = function () {
    document.getElementById('kat-neu-modal').style.display = 'none';
    document.getElementById('kat-neu-name').value          = '';
    document.getElementById('kat-neu-parent').value        = '';
    document.getElementById('kat-neu-fehler').textContent  = '';
};
window.katNeuSpeichern = function () {
    var name   = document.getElementById('kat-neu-name').value.trim();
    var parent = document.getElementById('kat-neu-parent').value;
    var fehler = document.getElementById('kat-neu-fehler');
    if (!name) { fehler.textContent = 'Name ist Pflichtfeld'; return; }
    fehler.textContent = '';
    fetch(window.BASE_PATH + '/artikel/kategorie_erstellen.php', {
        method:  'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body:    'name=' + encodeURIComponent(name) + '&parent_id=' + encodeURIComponent(parent)
    })
    .then(function (r) { return r.json(); })
    .then(function (d) {
        if (d.erfolg) { katNeuSchliessen(); window.location.reload(); }
        else { fehler.textContent = d.fehler || 'Fehler beim Speichern'; }
    });
};

// Artikel-Bild-Vorschau beim Darüberfahren: neben das Bild setzen und unten/rechts im Fenster halten
// (die Vorschau ist position:fixed, sonst schneidet der Tabellen-Behälter sie ab).
document.addEventListener('mouseover', function (e) {
    var thumb = e.target.closest && e.target.closest('.thumb-hat-bild');
    if (!thumb) return;
    var vorschau = thumb.querySelector('.thumb-preview');
    if (!vorschau) return;
    var r = thumb.getBoundingClientRect();
    var hoehe = vorschau.offsetHeight || 200;
    var breite = vorschau.offsetWidth || 150;
    var links = r.right + 8;
    if (links + breite > window.innerWidth - 8) links = Math.max(8, r.left - breite - 8);
    var oben = Math.min(r.top, window.innerHeight - hoehe - 8);
    vorschau.style.left = links + 'px';
    vorschau.style.top = Math.max(8, oben) + 'px';
});

// Seitenleisten-Gruppen: offen/zu je Gruppe merken (nur Bequemlichkeit, darf fehlen).
// Die Gruppe mit der aktuellen Seite (data-aktiv) bleibt immer offen.
(function () {
    var SCHLUESSEL = 'erp_sidebar_gruppen';
    var stand = {};
    try { stand = JSON.parse(localStorage.getItem(SCHLUESSEL) || '{}') || {}; } catch (e) { stand = {}; }
    document.querySelectorAll('details.sidebar-gruppe').forEach(function (d) {
        var name = d.dataset.gruppe;
        if (!d.dataset.aktiv && stand[name] === true) d.open = true;
        d.addEventListener('toggle', function () {
            stand[name] = d.open;
            try { localStorage.setItem(SCHLUESSEL, JSON.stringify(stand)); } catch (e) {}
        });
    });
})();

// Klappmenüs in der Aktionsleiste: Klick daneben oder Esc schließt sie
document.addEventListener('click', function (e) {
    document.querySelectorAll('details.actionbar-menue[open]').forEach(function (d) {
        if (!d.contains(e.target)) d.open = false;
    });
});
document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    document.querySelectorAll('details.actionbar-menue[open]').forEach(function (d) { d.open = false; });
});

// Systemwächter: offene Tabs fragen stündlich nach, ob Shop-Abgleich & Co. noch laufen
// (beim Seitenaufruf prüft shell_top.php schon am Server). Ist der Server gar nicht
// erreichbar, zeigt der Browser das selbst an. Abgelaufene Anmeldung → nichts ändern.
(function () {
    var INTERVALL = 60 * 60 * 1000;
    var zuletzt = Date.now();

    function zeichne(probleme) {
        var box = document.getElementById('systemwaechter');
        if (!box) return;
        box.innerHTML = '';
        probleme.forEach(function (p) {
            var zeile = document.createElement('div');
            zeile.className = 'systemwaechter-hinweis';
            var zeichen = document.createElement('span');
            zeichen.className = 'systemwaechter-zeichen';
            zeichen.textContent = '!';
            var text = document.createElement('span');
            text.textContent = p.text + ' ';
            if (p.link) {
                var a = document.createElement('a');
                a.href = (window.BASE_PATH || '') + p.link;
                a.textContent = 'öffnen';
                text.appendChild(a);
            }
            zeile.appendChild(zeichen);
            zeile.appendChild(text);
            box.appendChild(zeile);
        });
    }

    function pruefe() {
        var box = document.getElementById('systemwaechter');
        if (!box || box.dataset.aktiv !== '1') return;
        zuletzt = Date.now();
        fetch((window.BASE_PATH || '') + '/system_status.php', { cache: 'no-store', credentials: 'same-origin' })
            .then(function (r) {
                // Weiterleitung zum Login oder PHP-Fehler: kein Urteil über den Server möglich
                if (r.redirected || !r.ok) return null;
                return r.json().catch(function () { return null; });
            })
            .then(function (d) { if (d && d.erfolg) zeichne(d.probleme || []); })
            .catch(function () {
                zeichne([{ text: 'Der ERP-Server ist nicht erreichbar (seit ' +
                    new Date().toLocaleTimeString('de-AT', { hour: '2-digit', minute: '2-digit' }) +
                    ') – bitte Server und Netzwerk prüfen. Ungespeicherte Eingaben auf dieser Seite nicht verwerfen.', link: null }]);
            });
    }

    setInterval(pruefe, INTERVALL);
    // Laptop aus dem Ruhezustand / Tab lange im Hintergrund: beim Zurückkommen gleich prüfen
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible' && Date.now() - zuletzt >= INTERVALL) pruefe();
    });
})();
