"""
Online-Handbuch bauen: Markdown-Kapitel -> statische HTML-Seiten + Suchindex.

    python docs/handbuch-online/bauen.py             -> website/handbuch/
    python docs/handbuch-online/bauen.py --entwurf   -> dazu noindex (nur für eine Vorschau; seit 2026-12-04 ist /handbuch/ online)

Quelle: kapitel/*.md (Reihenfolge + Titel stehen unten in KAPITEL), vorlage/ (HTML, CSS, JS).
Bilder: website/handbuch/bilder/ – aufgenommen von screenshots.js aus der DEMO (nie aus echten Daten).

Eigene Schreibweisen in den Kapiteln (zusätzlich zu normalem Markdown):
    [[Bezahlen ▶]]               Knopf/Bedienelement, wie es auf dem Bildschirm steht
    ![Bildunterschrift](datei.png)   allein in einer Zeile = Screenshot mit Rahmen + Vergrößern
    !!! tipp "Überschrift"       Hinweiskasten (tipp, info, achtung, wichtig), Inhalt eingerückt
    Nummerierte Listen           werden als Schritte (große Kreise) dargestellt
    {{modul:kasse}}              violetter Chip „Zusatzmodul“ (Codes wie in erp/src/core/Lizenz.php)
    {{grundmodul}}               grüner Chip „Grundmodul“
    {{rolle:Manager+}}           blauer Rollen-Chip („+“ = und höher), {{rolle-sehen:Nur lesen}} = nur ansehen
    {{rollen-uebersicht}}        Tabelle „Wer darf was“ aus den Angaben in KAPITEL

Je Kapitel in KAPITEL: 'modul' (Liste; leer = Grundmodul, 'grund' = Grundmodul + Zusatzmodul),
'rollen' (darf arbeiten), 'sehen' (darf nur ansehen) – Stand der Rollen ab Werk (Rechte-Tabelle der Demo).
"""
import html
import json
import re
import shutil
import sys
from html.parser import HTMLParser
from pathlib import Path

import markdown

HIER = Path(__file__).resolve().parent
REPO = HIER.parent.parent
ZIEL = REPO / 'website' / 'handbuch'
ENTWURF = '--entwurf' in sys.argv

# Reihenfolge der Startseite. datei=None -> Kapitel ist geplant, noch nicht geschrieben.
KAPITEL = [
    {'slug': 'erste-schritte', 'titel': 'Erste Schritte',          'symbol': '👋', 'kurz': 'Anmelden, Aufbau der Oberfläche, wichtige Begriffe', 'datei': 'erste-schritte.md',
     'modul': [], 'rollen': ['alle'], 'sehen': []},
    {'slug': 'module',         'titel': 'Module & Rollen',         'symbol': '🔑', 'kurz': 'Was im Grundmodul steckt, welche Zusatzmodule es gibt und wer was darf', 'datei': 'module.md',
     'modul': None},
    {'slug': 'kasse',          'titel': 'Kasse',                   'symbol': '🛒', 'kurz': 'Verkaufen, bezahlen, Belege, Abholung, Rückgabe und Tagesabschluss', 'datei': 'kasse.md',
     'modul': ['kasse'], 'rollen': ['Kassier', 'Manager+'], 'sehen': []},
    {'slug': 'auftraege',      'titel': 'Aufträge',                'symbol': '📋', 'kurz': 'Bestellungen aus Shop und Telefon, Zahlungen, Rechnungen und Mahnungen', 'datei': 'auftraege.md',
     'modul': [], 'rollen': ['Manager+'], 'sehen': ['Kassier', 'Nur lesen']},
    {'slug': 'artikel',        'titel': 'Artikel',                 'symbol': '🧶', 'kurz': 'Artikel anlegen, Farben/Varianten, Bilder, Merkmale, Kategorien', 'datei': 'artikel.md',
     'modul': [], 'rollen': ['Praktikant', 'Manager+'], 'sehen': ['Kassier', 'Lager', 'Packplatz', 'Nur lesen']},
    {'slug': 'preise',         'titel': 'Preise & Aktionen',       'symbol': '🏷️', 'kurz': 'Preise ändern, Sale, Mengen-Aktionen wie „3 für 2“, Preisschilder', 'datei': 'preise.md',
     'modul': [], 'rollen': ['Praktikant', 'Manager+'], 'sehen': ['Kassier', 'Lager', 'Packplatz', 'Nur lesen']},
    {'slug': 'lager',          'titel': 'Lager & Wareneingang',    'symbol': '📦', 'kurz': 'Bestand, Chargen, Wareneingang, Umlagern', 'datei': 'lager.md',
     'modul': [], 'rollen': ['Lager', 'Manager+'], 'sehen': ['Nur lesen']},
    {'slug': 'packplatz',      'titel': 'Packplatz & Versand',     'symbol': '📮', 'kurz': 'Picklisten, Pakete packen, Versandetiketten, Rücklagerung', 'datei': 'packplatz.md',
     'modul': [], 'rollen': ['Packplatz', 'Manager+'], 'sehen': []},
    {'slug': 'kunden',         'titel': 'Kunden',                  'symbol': '👥', 'kurz': 'Kundendaten, Adressen, Datenschutz', 'datei': 'kunden.md',
     'modul': [], 'rollen': ['Manager+'], 'sehen': ['Nur lesen']},
    {'slug': 'einkauf',        'titel': 'Einkauf',                 'symbol': '🚚', 'kurz': 'Lieferanten, Bestellungen, Ware einbuchen', 'datei': 'einkauf.md',
     'modul': [], 'rollen': ['Lager', 'Manager+'], 'sehen': ['Nur lesen']},
    {'slug': 'messe',          'titel': 'Messe',                   'symbol': '🎪', 'kurz': 'Ware zur Messe, Handgerät, Papier-Messe, Rückkehr', 'datei': 'messe.md',
     'modul': ['kasse'], 'rollen': ['Kassier', 'Manager+'], 'sehen': []},
    {'slug': 'inventur',       'titel': 'Inventur',                'symbol': '🔢', 'kurz': 'Zählen, Abweichungen, Abschluss', 'datei': 'inventur.md',
     'modul': [], 'rollen': ['Lager', 'Manager+'], 'sehen': ['Nur lesen']},
    {'slug': 'gutscheine',     'titel': 'Gutscheine',              'symbol': '🎁', 'kurz': 'Verkaufen, einlösen, Restguthaben', 'datei': 'gutscheine.md',
     'modul': ['gutscheine'], 'rollen': ['Kassier', 'Manager+'], 'sehen': []},
    {'slug': 'workshops',      'titel': 'Workshops & Kurse',       'symbol': '🎓', 'kurz': 'Termine, Plätze, Teilnehmer, Kursorte und Teilnehmerliste', 'datei': 'workshops.md',
     'modul': ['workshops'], 'rollen': ['Manager+'], 'sehen': []},
    {'slug': 'partner',        'titel': 'Partner & Händler',       'symbol': '🤝', 'kurz': 'Mietfächer, Kommission, Händler-Außenlager', 'datei': 'partner.md',
     'modul': ['partner', 'haendler'], 'rollen': ['Manager+'], 'sehen': ['Nur lesen']},
    {'slug': 'shop',           'titel': 'Online-Shops',            'symbol': '🌐', 'kurz': 'Artikel in den Shop, Slider, Menü, Newsletter', 'datei': 'shop.md',
     'modul': ['shop'], 'rollen': ['Manager+'], 'sehen': []},
    {'slug': 'buchhaltung',    'titel': 'Buchhaltung',             'symbol': '📒', 'kurz': 'Export für die Steuerberatung, Zahlungs-Kontrolle', 'datei': 'buchhaltung.md',
     'modul': ['grund', 'buchhaltung'], 'rollen': ['Manager+'], 'sehen': ['Nur lesen']},
    {'slug': 'finanzpruefung', 'titel': 'Finanzprüfung',           'symbol': '⚖️', 'kurz': 'Ich habe eine Finanzprüfung – was muss ich tun? Export § 131, DEP, Datensatzbeschreibung, E 131, Jahresbeleg', 'datei': 'finanzpruefung.md',
     'modul': ['kasse'], 'rollen': ['Kassier', 'Manager+'], 'sehen': []},
    {'slug': 'einstellungen',  'titel': 'Einstellungen',           'symbol': '⚙️', 'kurz': 'Firma, Benutzer & Rechte, Mail, Kanäle, Kassen', 'datei': 'einstellungen.md',
     'modul': [], 'rollen': ['Assistent+'], 'sehen': ['Nur lesen']},
]

# Zusatzmodule (Codes wie erp/src/core/Lizenz.php::MODULE) – Name im Handbuch
MODULE = {
    'kasse': 'Kasse', 'shop': 'Shop-Anbindung', 'gutscheine': 'Gutscheine', 'plc': 'Versand: PLC',
    'lagerplaetze': 'Lagerplätze & Profi-Inventur', 'partner': 'Partner & Mietfächer', 'haendler': 'Händler-Konsignation',
    'dropshipping': 'Dropshipping', 'buchhaltung': 'Buchhaltungs-Export', 'konfigurator': 'Konfigurator',
    'kundenanzeige': 'Kundenanzeige', 'paperless': 'Beleg per QR-Code', 'workshops': 'Workshops & Kurse',
}
# Rollen von oben nach unten (Rang); „Manager+“ = Manager und alle darüber
ROLLEN = ['Superadmin', 'Admin', 'Assistent', 'Manager', 'Kassier', 'Lager', 'Packplatz', 'Praktikant', 'Nur lesen']


def rollen_aufloesen(liste):
    erg = []
    for r in liste:
        if r == 'alle':
            return list(ROLLEN)
        if r.endswith('+'):
            erg += ROLLEN[:ROLLEN.index(r[:-1]) + 1]
        else:
            erg.append(r)
    return erg


def chip_modul(code: str) -> str:
    if code == 'grund':
        return '<a class="chip chip-grund" href="module.html#das-grundmodul" title="Im Grundmodul enthalten">✓ Grundmodul</a>'
    return (f'<a class="chip chip-modul" href="module.html#die-zusatzmodule" title="Zusatzmodul – nur sichtbar, wenn es freigeschaltet ist">'
            f'🔑 {html.escape(MODULE[code])}</a>')


def chip_rolle(name: str, nur_sehen: bool = False) -> str:
    if name == 'alle':
        return '<span class="chip chip-rolle">👤 alle Rollen</span>'
    text = name[:-1] + ' und höher' if name.endswith('+') else name
    if nur_sehen:
        return f'<span class="chip chip-sehen" title="darf nur ansehen">👁 {html.escape(text)}</span>'
    return f'<span class="chip chip-rolle">👤 {html.escape(text)}</span>'


def steckbrief(k) -> str:
    if k.get('modul') is None:
        return ''
    module = ''.join(chip_modul(c) for c in k['modul']) if k['modul'] else chip_modul('grund')
    rollen = ''.join(chip_rolle(r) for r in k['rollen'])
    sehen = (' <span class="sb-fein">nur ansehen:</span> ' + ''.join(chip_rolle(r, True) for r in k['sehen'])) if k['sehen'] else ''
    return (f'<div class="steckbrief"><div><span class="sb-titel">Modul</span>{module}</div>'
            f'<div><span class="sb-titel">Wer darf das?</span>{rollen}{sehen}'
            f' <a class="sb-fein" href="module.html#wer-darf-was">ab Werk – änderbar</a></div></div>')


def rollen_uebersicht() -> str:
    kopf = ''.join(f'<th>{html.escape(r)}</th>' for r in ROLLEN)
    zeilen = []
    for k in KAPITEL:
        if k.get('modul') is None or not k['datei']:
            continue
        arbeiten, sehen = set(rollen_aufloesen(k['rollen'])), set(rollen_aufloesen(k['sehen']))
        zellen = ''.join('<td class="ja" title="darf arbeiten">✓</td>' if r in arbeiten else
                         '<td class="sehen" title="darf nur ansehen">👁</td>' if r in sehen else '<td class="nein">–</td>'
                         for r in ROLLEN)
        zeilen.append(f'<tr><th><a href="{k["slug"]}.html">{k["symbol"]} {html.escape(k["titel"])}</a></th>{zellen}</tr>')
    return (f'<table class="rollen-tabelle"><thead><tr><th>Bereich</th>{kopf}</tr></thead>'
            f'<tbody>{"".join(zeilen)}</tbody></table>')


FERTIG = [k for k in KAPITEL if k['datei']]


def slugify(text: str, sep: str = '-') -> str:
    t = text.lower()
    for a, b in (('ä', 'ae'), ('ö', 'oe'), ('ü', 'ue'), ('ß', 'ss')):
        t = t.replace(a, b)
    t = re.sub(r'[^a-z0-9]+', sep, t)
    return t.strip(sep)


def vorbereiten(md: str) -> str:
    """Eigene Schreibweisen vor dem Markdown-Umwandeln ersetzen."""
    # [[Knopf]] -> <kbd class="knopf">Knopf</kbd> (nicht in Code-Blöcken – gibt es in den Kapiteln nicht)
    md = re.sub(r'\[\[(.+?)\]\]', lambda m: f'<kbd class="knopf">{html.escape(m.group(1))}</kbd>', md)
    md = md.replace('{{rollen-uebersicht}}', rollen_uebersicht())
    md = md.replace('{{grundmodul}}', chip_modul('grund'))
    md = re.sub(r'\{\{modul:([a-z]+)\}\}', lambda m: chip_modul(m.group(1)), md)
    md = re.sub(r'\{\{rolle-sehen:([^}]+)\}\}', lambda m: chip_rolle(m.group(1), True), md)
    return re.sub(r'\{\{rolle:([^}]+)\}\}', lambda m: chip_rolle(m.group(1)), md)


def png_groesse(pfad: Path):
    """(Breite, Höhe) aus dem PNG-Kopf lesen – ohne Zusatzbibliothek. None, wenn keine PNG-Datei."""
    try:
        kopf = pfad.read_bytes()[:24]
    except OSError:
        return None
    if kopf[:8] != b'\x89PNG\r\n\x1a\n':
        return None
    return int.from_bytes(kopf[16:20], 'big'), int.from_bytes(kopf[20:24], 'big')


def nachbearbeiten(h: str) -> str:
    """Screenshots in <figure> mit Rahmen und Vergrößern verpacken."""
    def bild(m):
        alt = m.group('alt')   # schon HTML-maskiert von Markdown
        # Breite/Höhe mitgeben: sonst schieben nachladende Bilder die Seite weg und Sprungmarken landen falsch
        groesse = png_groesse(ZIEL / 'bilder' / m.group('src'))
        wh = f' width="{groesse[0]}" height="{groesse[1]}"' if groesse else ''
        return (f'<figure class="bild"><button type="button" class="bild-zoom" aria-label="Bild vergrößern">'
                f'<img src="bilder/{m.group("src")}" alt="{alt}"{wh} loading="lazy"></button>'
                f'<figcaption>{alt}</figcaption></figure>')
    h = re.sub(r'<p><img alt="(?P<alt>[^"]*)" src="(?P<src>[^"]+)"\s*/?></p>', bild, h)
    # Tabellen scrollbar machen (Handy)
    h = re.sub(r'(<table[ >])', lambda m: '<div class="tabelle">' + m.group(1), h).replace('</table>', '</table></div>')
    return h


class TextAus(HTMLParser):
    """HTML -> reiner Text (für den Suchindex)."""
    def __init__(self):
        super().__init__(); self.teile = []
    def handle_data(self, d):
        self.teile.append(d)
    def text(self):
        return re.sub(r'\s+', ' ', ''.join(self.teile)).strip()


def nur_text(h: str) -> str:
    p = TextAus(); p.feed(h); return p.text()


def abschnitte(h: str):
    """Kapitel-HTML an <h2>/<h3> zerlegen -> [(ebene, id, titel, text)] für Suche + Inhaltsverzeichnis."""
    erg = []
    teile = re.split(r'(<h[23] id="[^"]+">.*?</h[23]>)', h)
    aktuell = (1, '', '', [])
    for t in teile:
        m = re.match(r'<h([23]) id="([^"]+)">(.*?)</h[23]>', t)
        if m:
            erg.append(aktuell)
            aktuell = (int(m.group(1)), m.group(2), nur_text(m.group(3)), [])
        else:
            aktuell[3].append(t)
    erg.append(aktuell)
    return [(e, i, ti, nur_text(''.join(x))) for e, i, ti, x in erg]


def seitenleiste(aktiv_slug: str, toc_h2) -> str:
    z = ['<ul class="kapitel-liste">', f'<li><a href="index.html"{" class=aktiv" if aktiv_slug == "index" else ""}>🏠 Übersicht</a></li>']
    for k in KAPITEL:
        if not k['datei']:
            z.append(f'<li class="geplant" title="Dieses Kapitel ist in Arbeit"><span>{k["symbol"]} {html.escape(k["titel"])}</span></li>')
            continue
        aktiv = k['slug'] == aktiv_slug
        z.append(f'<li><a href="{k["slug"]}.html"{" class=aktiv" if aktiv else ""}>{k["symbol"]} {html.escape(k["titel"])}</a>')
        if aktiv and toc_h2:
            z.append('<ul class="abschnitt-liste">' + ''.join(f'<li><a href="#{i}">{html.escape(t)}</a></li>' for i, t in toc_h2) + '</ul>')
        z.append('</li>')
    z.append('</ul>')
    return '\n'.join(z)


def seite(vorlage: str, *, titel: str, beschreibung: str, slug: str, inhalt: str, toc_h2=None) -> str:
    rechts = ''
    if toc_h2:
        rechts = ('<div class="auf-seite"><div class="auf-seite-titel">Auf dieser Seite</div><ul>'
                  + ''.join(f'<li><a href="#{i}">{html.escape(t)}</a></li>' for i, t in toc_h2) + '</ul></div>')
    ersetzen = {
        '{{TITEL}}': html.escape(titel),
        '{{BESCHREIBUNG}}': html.escape(beschreibung),
        '{{ROBOTS}}': '<meta name="robots" content="noindex">' if ENTWURF else '',
        '{{SEITENLEISTE}}': seitenleiste(slug, toc_h2 or []),
        '{{INHALT}}': inhalt,
        '{{RECHTS}}': rechts,
        '{{SEITE}}': slug,
    }
    for k, v in ersetzen.items():
        vorlage = vorlage.replace(k, v)
    return vorlage


def startseite() -> str:
    kacheln = []
    for k in KAPITEL:
        if k['datei']:
            kacheln.append(f'<a class="kachel" href="{k["slug"]}.html"><span class="kachel-symbol">{k["symbol"]}</span>'
                           f'<strong>{html.escape(k["titel"])}</strong><span>{html.escape(k["kurz"])}</span></a>')
        else:
            kacheln.append(f'<div class="kachel geplant"><span class="kachel-symbol">{k["symbol"]}</span>'
                           f'<strong>{html.escape(k["titel"])}</strong><span>{html.escape(k["kurz"])}</span>'
                           f'<em class="in-arbeit">in Arbeit</em></div>')
    return f'''
<section class="start-held">
  <h1>Handbuch</h1>
  <p class="start-lead">Schritt für Schritt erklärt – mit Bildern aus dem Programm. Tippen Sie ein, was Sie suchen,
  zum Beispiel <em>„Tagesabschluss“</em>, <em>„Rechnung nachdrucken“</em> oder <em>„Gutschein“</em>.</p>
  <div class="start-suche" data-suche-gross></div>
</section>
<h2 id="kapitel">Kapitel</h2>
<div class="kacheln">{''.join(kacheln)}</div>
<div class="hinweis hinweis-info start-tipps">
  <p class="hinweis-titel">So finden Sie sich zurecht</p>
  <ul>
    <li><kbd class="knopf">Knöpfe</kbd> sind so dargestellt, wie sie im Programm beschriftet sind.</li>
    <li>Die <strong>Nummern ①②③</strong> in den Bildern gehören zu den Erklärungen direkt darunter.</li>
    <li>Ein Klick auf ein Bild vergrößert es.</li>
    <li>Mit der Taste <kbd>/</kbd> springen Sie jederzeit in die Suche.</li>
  </ul>
</div>
<p class="leise">Alle Bilder stammen aus der Demo-Version mit der erfundenen <strong>Garnstube Muster GmbH</strong>.
Namen, Artikel und Beträge sind ausgedacht. Die Demo können Sie selbst ausprobieren:
<a href="https://nahtlos.indranet.at/demo/">nahtlos.indranet.at/demo</a>.</p>
'''


def main():
    vorlage = (HIER / 'vorlage' / 'seite.html').read_text(encoding='utf-8')
    ZIEL.mkdir(parents=True, exist_ok=True)
    (ZIEL / 'bilder').mkdir(exist_ok=True)
    for datei in ('handbuch.css', 'handbuch.js'):
        shutil.copy2(HIER / 'vorlage' / datei, ZIEL / datei)
    # Downloads (z. B. Datensatzbeschreibung, E 131-Muster aus tools/handbuch/pruefung_abschnitte.php)
    if (HIER / 'dateien').is_dir():
        shutil.copytree(HIER / 'dateien', ZIEL / 'dateien', dirs_exist_ok=True)
    logo = REPO / 'erp' / 'public' / 'img' / 'nahtlos_icon.png'
    if logo.exists():
        shutil.copy2(logo, ZIEL / 'bilder' / 'logo.png')

    suche = []
    for n, k in enumerate(FERTIG):
        md = (HIER / 'kapitel' / k['datei']).read_text(encoding='utf-8')
        umw = markdown.Markdown(extensions=['tables', 'attr_list', 'admonition', 'md_in_html', 'sane_lists', 'toc'],
                                extension_configs={'toc': {'slugify': slugify, 'toc_depth': '2-3'}})
        h = nachbearbeiten(umw.convert(vorbereiten(md)))
        teile = abschnitte(h)
        toc_h2 = [(i, t) for e, i, t, _ in teile if e == 2]
        # Weiter/Zurück
        vor = FERTIG[n - 1] if n > 0 else None
        nach = FERTIG[n + 1] if n + 1 < len(FERTIG) else None
        blaettern = '<nav class="blaettern">'
        blaettern += (f'<a class="zurueck" href="{vor["slug"]}.html"><small>Zurück</small>{vor["symbol"]} {html.escape(vor["titel"])}</a>' if vor
                      else '<a class="zurueck" href="index.html"><small>Zurück</small>🏠 Übersicht</a>')
        if nach:
            blaettern += f'<a class="weiter" href="{nach["slug"]}.html"><small>Weiter</small>{nach["symbol"]} {html.escape(nach["titel"])}</a>'
        blaettern += '</nav>'
        pfad = f'<div class="pfad"><a href="index.html">Handbuch</a> › {html.escape(k["titel"])}</div>'
        h = re.sub(r'(</h1>)', lambda m: m.group(1) + steckbrief(k), h, count=1)
        inhalt = pfad + h + blaettern
        (ZIEL / f'{k["slug"]}.html').write_text(
            seite(vorlage, titel=f'{k["titel"]} – NAHTLOS Handbuch', beschreibung=k['kurz'], slug=k['slug'], inhalt=inhalt, toc_h2=toc_h2),
            encoding='utf-8')
        for e, i, t, text in teile:
            if not t and not text:
                continue
            suche.append({'k': k['titel'], 's': k['symbol'], 'u': f'{k["slug"]}.html' + (f'#{i}' if i else ''),
                          't': t or k['titel'], 'x': text[:1500], 'h': 3 if e == 3 else (2 if e == 2 else 1)})
        print('Kapitel:', k['slug'], f'({len(teile)} Abschnitte)')

    (ZIEL / 'index.html').write_text(
        seite(vorlage, titel='NAHTLOS Handbuch – Schritt für Schritt erklärt',
              beschreibung='Ausführliche Anleitung zur Warenwirtschaft NAHTLOS: Kasse, Aufträge, Artikel, Lager und mehr – mit Bildern.',
              slug='index', inhalt=startseite()),
        encoding='utf-8')
    (ZIEL / 'suche.js').write_text('window.HANDBUCH_SUCHE=' + json.dumps(suche, ensure_ascii=False, separators=(',', ':')) + ';\n', encoding='utf-8')

    # Bilder, die ein Kapitel nennt, aber fehlen
    fehlt = []
    for k in FERTIG:
        for b in re.findall(r'!\[[^\]]*\]\(([^)]+)\)', (HIER / 'kapitel' / k['datei']).read_text(encoding='utf-8')):
            if not (ZIEL / 'bilder' / b).exists():
                fehlt.append(b)
    print(f'Fertig: {ZIEL} ({len(suche)} Suchabschnitte)' + (' [ENTWURF, noindex]' if ENTWURF else ''))
    if fehlt:
        print('FEHLENDE BILDER:', ', '.join(fehlt))


if __name__ == '__main__':
    main()
