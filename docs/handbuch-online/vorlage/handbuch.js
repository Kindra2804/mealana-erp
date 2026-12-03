/* NAHTLOS Handbuch – Suche (ohne Server, Index aus suche.js), Bild vergrößern, Handy-Menü, „Auf dieser Seite“ */
(function () {
  'use strict';
  const INDEX = window.HANDBUCH_SUCHE || [];

  // ── Suche ─────────────────────────────────────────────────────────────
  // Vergleich ohne Groß/klein, Umlaute und Bindestriche: „Z-Bon“ = „zbon“, „Grösse“ = „Größe“
  const norm = s => s.toLowerCase().replace(/ß/g, 'ss').normalize('NFD').replace(/[̀-ͯ]/g, '')
    .replace(/[-–_/.]/g, '').replace(/\s+/g, ' ');
  // Wörter, die oft anders gesucht werden, als sie im Text stehen
  const AUCH = { storno: 'stornieren', retoure: 'rueckgabe', rueckgabe: 'retoure', tagesabschluss: 'zbon', zbon: 'tagesabschluss',
    abholung: 'abholen', mahnung: 'mahnwesen', rabatt: 'nachlass', ec: 'karte', bankomat: 'karte', quittung: 'bon', beleg: 'bon' };
  const EINTRAEGE = INDEX.map(e => ({ ...e, nt: norm(e.t), nx: norm(e.x), nk: norm(e.k) }));

  function suchen(frage) {
    const woerter = norm(frage).split(' ').filter(w => w.length > 1);
    if (!woerter.length) return [];
    const erg = [];
    for (const e of EINTRAEGE) {
      let punkte = 0, alle = true;
      for (const w of woerter) {
        const alt = AUCH[w];
        const imTitel = e.nt.includes(w) || (alt && e.nt.includes(alt));
        const imText = e.nx.includes(w) || (alt && e.nx.includes(alt)) || e.nk.includes(w);
        if (!imTitel && !imText) { alle = false; break; }
        punkte += imTitel ? 10 : 0;
        punkte += imText ? Math.min(5, (e.nx.split(w).length - 1)) : 0;
        if (e.nt.startsWith(w)) punkte += 4;
      }
      if (alle) erg.push({ e, punkte: punkte + (e.h === 2 ? 2 : 0) });
    }
    return erg.sort((a, b) => b.punkte - a.punkte).slice(0, 12).map(x => x.e);
  }

  const esc = s => s.replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  function hervorheben(text, frage) {
    let h = esc(text);
    for (const w of frage.trim().split(/\s+/).filter(w => w.length > 1)) {
      h = h.replace(new RegExp('(' + w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + ')', 'gi'), '<mark>$1</mark>');
    }
    return h;
  }
  function ausschnitt(text, frage) {
    const w = frage.trim().split(/\s+/)[0] || '';
    const i = text.toLowerCase().indexOf(w.toLowerCase());
    const start = Math.max(0, i - 60);
    return (start > 0 ? '… ' : '') + text.slice(start, start + 170) + (text.length > start + 170 ? ' …' : '');
  }

  function verbinde(feld, box) {
    let gewaehlt = -1;
    const zeigen = () => {
      const frage = feld.value.trim();
      if (frage.length < 2) { box.hidden = true; return; }
      const erg = suchen(frage);
      gewaehlt = -1;
      box.innerHTML = erg.length
        ? erg.map(e => `<a href="${e.u}" role="option"><div class="t-kopf"><span class="t-titel">${hervorheben(e.t, frage)}</span>`
            + `<span class="t-kapitel">${e.s} ${esc(e.k)}</span></div><div class="t-text">${hervorheben(ausschnitt(e.x, frage), frage)}</div></a>`).join('')
        : `<div class="leer">Nichts gefunden zu „${esc(frage)}“. Versuchen Sie ein anderes Wort, z. B. „Bon“ statt „Quittung“.</div>`;
      box.hidden = false;
    };
    feld.addEventListener('input', zeigen);
    feld.addEventListener('focus', zeigen);
    feld.addEventListener('keydown', ev => {
      const links = [...box.querySelectorAll('a')];
      if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') {
        ev.preventDefault();
        if (!links.length) return;
        gewaehlt = (gewaehlt + (ev.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length;
        links.forEach((a, i) => a.classList.toggle('gewaehlt', i === gewaehlt));
        links[gewaehlt].scrollIntoView({ block: 'nearest' });
      } else if (ev.key === 'Enter') {
        const ziel = links[gewaehlt >= 0 ? gewaehlt : 0];
        if (ziel) { ev.preventDefault(); location.href = ziel.href; box.hidden = true; feld.blur(); }
      } else if (ev.key === 'Escape') {
        box.hidden = true; feld.blur();
      }
    });
    box.addEventListener('click', ev => { if (ev.target.closest('a')) box.hidden = true; });
    document.addEventListener('click', ev => { if (!ev.target.closest('.suche')) box.hidden = true; });
  }

  // Kopf-Suche; auf der Startseite wandert sie groß in den Inhalt
  const kopfSuche = document.querySelector('.kopf .suche');
  const gross = document.querySelector('[data-suche-gross]');
  if (gross && kopfSuche) { gross.appendChild(kopfSuche); kopfSuche.querySelector('input').placeholder = 'Wonach suchen Sie?  z. B. Tagesabschluss'; }
  const feld = document.getElementById('suchfeld');
  if (feld) verbinde(feld, document.getElementById('treffer'));
  document.addEventListener('keydown', ev => {
    if (ev.key === '/' && !/input|textarea/i.test(document.activeElement.tagName)) { ev.preventDefault(); feld && feld.focus(); }
  });
  // ?suche=… (Link von außen) gleich ausführen
  const q = new URLSearchParams(location.search).get('suche');
  if (q && feld) { feld.value = q; feld.focus(); }

  // ── Bild vergrößern ───────────────────────────────────────────────────
  const lk = document.getElementById('leuchtkasten');
  document.addEventListener('click', ev => {
    const k = ev.target.closest('.bild-zoom');
    if (k) {
      const img = k.querySelector('img');
      lk.querySelector('img').src = img.src;
      lk.querySelector('p').textContent = img.alt;
      lk.hidden = false;
    } else if (ev.target.closest('#leuchtkasten')) {
      lk.hidden = true;
    }
  });
  document.addEventListener('keydown', ev => { if (ev.key === 'Escape') lk.hidden = true; });

  // ── Handy: Kapitel-Menü ───────────────────────────────────────────────
  const mk = document.querySelector('.menue-knopf');
  if (mk) {
    mk.addEventListener('click', () => {
      const offen = document.body.classList.toggle('menue-offen');
      mk.setAttribute('aria-expanded', offen);
    });
    document.getElementById('seitenleiste').addEventListener('click', ev => {
      if (ev.target.closest('a')) document.body.classList.remove('menue-offen');
    });
  }

  // ── „Auf dieser Seite“: aktuellen Abschnitt markieren ─────────────────
  const ueber = [...document.querySelectorAll('.inhalt h2[id]')];
  const links = [...document.querySelectorAll('.auf-seite a, .abschnitt-liste a')];
  if (ueber.length && links.length && 'IntersectionObserver' in window) {
    const sichtbar = new Map();
    const markieren = () => {
      let aktiv = null;
      for (const h of ueber) { if (h.getBoundingClientRect().top < 140) aktiv = h.id; }
      links.forEach(a => a.classList.toggle('hier', a.getAttribute('href') === '#' + aktiv));
    };
    const io = new IntersectionObserver(eintr => { eintr.forEach(e => sichtbar.set(e.target.id, e.isIntersecting)); markieren(); }, { rootMargin: '0px 0px -60% 0px' });
    ueber.forEach(h => io.observe(h));
    addEventListener('scroll', markieren, { passive: true });
  }
})();
