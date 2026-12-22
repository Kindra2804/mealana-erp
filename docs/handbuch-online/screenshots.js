/*
 * Screenshots für das Online-Handbuch – NUR aus der Demo (Garnstube Muster GmbH, erfundene Daten).
 *
 *   node docs/handbuch-online/screenshots.js                 alle Bilder
 *   node docs/handbuch-online/screenshots.js kasse_bar       nur Bilder, deren Name so beginnt
 *   DEMO_URL=https://nahtlos.indranet.at/demo node ...       gegen die Online-Demo
 *
 * Braucht Playwright (liegt in C:\Users\indy1\.claude-browser-tools\node_modules, sonst PW_PFAD setzen).
 * Ziel: website/handbuch/bilder/. Danach python docs/handbuch-online/bauen.py.
 *
 * Achtung: Die Aufnahmen spielen echte Abläufe in der Demo durch (Bons, Zahlungen) – darum nie gegen ein echtes ERP!
 */
const path = require('path');
const { chromium } = require(process.env.PW_PFAD || 'C:/Users/indy1/.claude-browser-tools/node_modules/playwright');

const D = (process.env.DEMO_URL || 'http://localhost/nahtlos-demo').replace(/\/$/, '');
const ZIEL = path.resolve(__dirname, '../../website/handbuch/bilder') + path.sep;
const NUR = process.argv[2] || '';
if (!/nahtlos-demo|\/demo/.test(D)) { console.error('Nur gegen die Demo erlaubt: ' + D); process.exit(1); }

// Demo-Banner, Log-Laufleiste und Statuszeile ausblenden – lenken im Handbuch nur ab
const AUFRAEUMEN = `
  main.erp-main > div:first-child[style*="fffbeb"], div[style*="fffbeb"][style*="d97706"] { display:none !important; }
  .erp-logbar *, .erp-statusbar * { visibility:hidden !important; }
  #page-loader, #feedback { display:none !important; }`;

(async () => {
  const browser = await chromium.launch({ args: ['--lang=de-AT'] });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1, locale: 'de-AT' });
  const p = await ctx.newPage();
  p.on('dialog', d => d.accept());
  let neueTabsZu = true;                               // Druckfenster (Bon/A4) gleich wieder zu
  ctx.on('page', np => { if (neueTabsZu) np.close().catch(() => {}); });

  // Nur die Kapitel aufnehmen, zu denen das Namenspräfix passt (leer = alle)
  const teil = pre => !NUR || NUR.startsWith(pre) || pre.startsWith(NUR);

  // Anmelden (die Demo baut morgens evtl. noch auf → 503, dann warten)
  for (let i = 0; i < 30; i++) {
    const r = await p.goto(D + '/login.php');
    if (r.status() === 200) break;
    await p.waitForTimeout(5000);
  }
  if (teil('start_login')) { await p.waitForTimeout(500); await p.screenshot({ path: ZIEL + 'start_login.png' }); console.log('OK start_login'); }
  await p.click('button[type="submit"]'); await p.waitForLoadState('networkidle');

  const geh = async (pfad, warte = 1000) => { await p.goto(D + pfad, { waitUntil: 'load' }); await p.addStyleTag({ content: AUFRAEUMEN }); await p.waitForTimeout(warte); };
  // Detailseite über einen Link öffnen, der auf einer Liste steht (IDs sind in der Demo jeden Tag anders)
  async function oeffneLink(listenPfad, linkLocator, warte = 1000) {
    await geh(listenPfad, 1200);
    const href = await p.locator(linkLocator).first().getAttribute('href').catch(() => null);
    if (!href) { console.log('  (Link nicht gefunden: ' + linkLocator + ')'); return false; }
    await p.goto(new URL(href, p.url()).href, { waitUntil: 'load' }); await p.addStyleTag({ content: AUFRAEUMEN }); await p.waitForTimeout(warte);
    return true;
  }
  // Massenaktion der Artikelliste ausführen, die einen neuen Tab öffnet → Aufnahme dieses Tabs
  async function massenaktionTab(artikelNr, aktion, name, vorher = null) {
    if (NUR && !name.startsWith(NUR)) return;
    await geh('/artikel/liste.php?suche=' + encodeURIComponent(artikelNr), 1200);
    await p.locator(`tr:has(a:text-is("${artikelNr}")) input[type=checkbox]`).first().check();
    await p.selectOption('select:has(option[value="' + aktion + '"])', aktion);
    neueTabsZu = false;
    const [tab] = await Promise.all([ctx.waitForEvent('page'), p.click('button:has-text("Ausführen")')]);
    await tab.waitForLoadState('load'); await tab.addStyleTag({ content: AUFRAEUMEN }); await tab.waitForTimeout(1200);
    if (vorher) await vorher(tab);
    await tab.screenshot({ path: ZIEL + name + '.png' }); console.log('OK', name);
    await tab.close(); neueTabsZu = true;
  }
  const reiter = async t => { await p.evaluate(t => { const a = [...document.querySelectorAll('a.tab')].find(x => (x.getAttribute('onclick') || '').includes("'" + t + "'")); a && a.click(); }, t); await p.waitForTimeout(700); };

  /**
   * Nummern-Kreise ①②③ NEBEN Elemente setzen (verdecken so keine Beschriftung):
   * [[locator, '1', wo], …]  wo = 'l' links daneben (Standard) · 'r' rechts daneben · 'o' darüber · 'u' darunter
   */
  async function nummern(liste) {
    const punkte = [];
    for (const [loc, nr, wo = 'l'] of liste) {
      if (Array.isArray(loc)) { punkte.push({ x: loc[0], y: loc[1], nr }); continue; }   // feste Stelle [x, y] für breite Bereiche
      const box = await loc.first().boundingBox().catch(() => null);
      if (!box) { console.log('  (Nummer ' + nr + ' nicht gefunden)'); continue; }
      const mx = box.x + box.width / 2, my = box.y + box.height / 2;
      const pos = { l: [box.x - 22, my], r: [box.x + box.width + 22, my], o: [Math.min(mx, box.x + 18), box.y - 20], u: [Math.min(mx, box.x + 18), box.y + box.height + 20] }[wo];
      punkte.push({ x: pos[0], y: pos[1], nr });          // = Mitte des Kreises
    }
    await p.evaluate(pkt => {
      document.querySelectorAll('.hb-nr').forEach(e => e.remove());
      for (const { x, y, nr } of pkt) {
        const d = document.createElement('div');
        d.className = 'hb-nr'; d.textContent = nr;
        d.style.cssText = `position:fixed;left:${Math.max(4, x - 15)}px;top:${Math.max(4, y - 15)}px;width:30px;height:30px;border-radius:50%;`
          + 'background:#e11d48;color:#fff;font:700 16px "Segoe UI",Arial,sans-serif;display:flex;align-items:center;justify-content:center;'
          + 'box-shadow:0 0 0 3px #fff,0 4px 12px rgba(0,0,0,.35);z-index:2147483647;pointer-events:none';
        document.body.appendChild(d);
      }
    }, punkte);
  }

  /** Aufnahme; ausschnitt = Locator (Dialog/Bereich) oder null für ganzen Bildschirm */
  async function bild(name, ausschnitt = null, rand = 24) {
    if (NUR && !name.startsWith(NUR)) return;
    await p.waitForTimeout(400);
    const opt = { path: ZIEL + name + '.png' };
    if (ausschnitt) {
      const b = await ausschnitt.first().boundingBox();
      if (b) {
        const vp = p.viewportSize();
        const x = Math.max(0, b.x - rand), y = Math.max(0, b.y - rand);
        opt.clip = { x, y, width: Math.min(vp.width - x, b.width + 2 * rand), height: Math.min(vp.height - y, b.height + 2 * rand) };
      }
    }
    await p.screenshot(opt);
    await p.evaluate(() => document.querySelectorAll('.hb-nr').forEach(e => e.remove()));
    console.log('OK', name);
  }

  const offeneDialoge = () => p.evaluate(() => [...document.querySelectorAll('.ov')].filter(o => getComputedStyle(o).display !== 'none').map(o => o.id));
  async function dialogeZu() {
    for (const id of await offeneDialoge()) await p.evaluate(i => window.ovSchliessen ? ovSchliessen(i) : (document.getElementById(i).style.display = 'none'), id);
    await p.waitForTimeout(300);
  }
  async function scan(nr) {
    await p.fill('#scan-input', nr); await p.press('#scan-input', 'Enter'); await p.waitForTimeout(1300);
    const ok = p.locator('#ov-charge button:visible:has-text("Bestätigen")');
    if (await ok.count()) { await ok.click(); await p.waitForTimeout(800); }
  }

  // ════════════════════════════ KASSE ════════════════════════════
  if (teil('kasse')) {
  await geh('/kasse/index.php');
  await bild('kasse_start');

  await geh('/kasse/bon.php', 1500);
  await scan('GS-1101');                                           // Vater → Farbauswahl
  await bild('kasse_varianten', p.locator('#ov-vater .ov-box'));
  await dialogeZu();
  await p.fill('#scan-input', 'GS-1101-04'); await p.press('#scan-input', 'Enter'); await p.waitForTimeout(1300);
  await bild('kasse_charge', p.locator('#ov-charge .ov-box'));
  await p.locator('#ov-charge button:visible:has-text("Bestätigen")').click(); await p.waitForTimeout(800);
  await scan('KW-3001-04');
  await scan('BU-4001');
  await p.mouse.click(700, 120);                                    // Fokus weg vom Scanfeld
  await nummern([
    [[140, 75], '1'], [[290, 158], '2'], [p.locator('#scan-input'), '3', 'o'],
    [p.locator('.pos-scan button[title="Artikel nach Name suchen"]'), '4', 'o'], [[700, 234], '5'],
    [p.locator('button:visible').filter({ hasText: /^\s*7\s*$/ }), '6', 'o'],          // Ziffernblock
    [p.locator('#btn-bezahlen'), '7', 'l'], [p.locator('button:has-text("⚙ Menü")'), '8', 'l'],
  ]);
  await bild('kasse_bildschirm');

  await p.locator('#bon-liste > *').last().click(); await p.waitForTimeout(500);   // Zeile antippen → −/+/Preis
  await bild('kasse_zeile', p.locator('.pos-links'), 0);
  await p.click('button:has-text("⚙ Menü")'); await p.waitForTimeout(400);
  await bild('kasse_menue', p.locator('#ph-dropdown'), 16);
  await p.mouse.click(300, 700); await p.waitForTimeout(300);

  await p.click('button:has-text("+ Artikel")'); await p.waitForTimeout(500);
  await bild('kasse_freier_artikel', p.locator('#ov-divers .ov-box'));
  await dialogeZu();

  await p.click('button:has-text("📦")'); await p.waitForTimeout(2500);
  await bild('kasse_auftrag_laden', p.locator('#ov-auftrag-laden .ov-box'));
  await dialogeZu();

  await p.click('button:has-text("Mitgeben")'); await p.waitForTimeout(500);
  await bild('kasse_mitgeben', p.locator('#ov-mitgeben .ov-box'));
  await dialogeZu();

  await p.click('#btn-bezahlen'); await p.waitForTimeout(600);
  await bild('kasse_bezahlen', p.locator('#ov-bezahlen .ov-box'));
  await p.locator('#ov-bezahlen button:has-text("Bar")').click(); await p.waitForTimeout(600);
  await p.locator('#ov-bar button:has-text("€ 50")').click(); await p.waitForTimeout(400);
  await bild('kasse_bar', p.locator('#ov-bar .ov-box'));
  await p.locator('#btn-bar-ok').click(); await p.waitForTimeout(3000);
  await bild('kasse_beleg', p.locator('#ov-ausgabe .ov-box'));
  await dialogeZu();

  await geh('/kasse/kassenbuch.php');  await bild('kasse_kassenbuch', p.locator('main, .container, body > div').first(), 0);
  await geh('/kasse/kassensturz.php'); await bild('kasse_kassenstand');
  await geh('/kasse/bon_journal.php'); await bild('kasse_journal');
  }

  // ════════════════════════════ FINANZPRÜFUNG ════════════════════════════
  if (teil('finanzpruefung')) {
  await geh('/kasse/nacherfassung.php', 1200);
  await bild('finanzpruefung_rksv', p.locator('div[style*="max-width:1000px"]').first(), 16);
  }

  // ════════════════════════════ AUFTRÄGE ════════════════════════════
  if (teil('auftraege')) {
  await geh('/auftraege/liste.php', 1500);
  await nummern([
    [p.locator('#suche-input'), '1', 'o'], [p.locator('#filter-zahlung'), '2', 'o'], [p.locator('#filter-lieferung'), '3', 'o'],
    [p.locator('#filter-kanal'), '4', 'o'], [p.locator('#filter-zeitraum'), '5', 'o'], [p.locator('th:has-text("Belege")'), '6', 'l'],
  ]);
  await bild('auftraege_liste');

  await geh('/dashboard.php', 1500);
  await bild('auftraege_dashboard_offen', p.locator('.db-card:has-text("Unbezahlte Aufträge")'), 16);

  // offener Vorkasse-Auftrag im Detail
  await geh('/auftraege/liste.php?zahlung=ausstehend', 1200);
  const offenLink = await p.locator('a[href*="detail.php?id="]').first().getAttribute('href');
  await p.goto(new URL(offenLink, D + '/auftraege/').href, { waitUntil: 'load' }); await p.addStyleTag({ content: AUFRAEUMEN }); await p.waitForTimeout(1000);
  await nummern([
    [p.locator('text=Zahlung buchen'), '1', 'l'], [p.locator('text=Lieferstatus').first(), '2', 'r'], [p.locator('text=Versandart ändern'), '3', 'r'],
    [p.locator('a:has-text("Bearbeiten"), button:has-text("Bearbeiten")'), '4', 'r'], [p.locator('a:has-text("Stornieren"), button:has-text("Stornieren")'), '5', 'l'],
  ]);
  await bild('auftraege_detail');

  // versendeter Auftrag: Dokumente-Bereich
  await geh('/auftraege/liste.php?lieferung=versendet', 1200);
  const versLink = await p.locator('a[href*="detail.php?id="]').first().getAttribute('href');
  await p.goto(new URL(versLink, D + '/auftraege/').href, { waitUntil: 'load' }); await p.addStyleTag({ content: AUFRAEUMEN }); await p.waitForTimeout(1000);
  const dok = p.locator('div:has(> h3:text-is("Dokumente"))').first();
  if (await dok.count()) { await dok.scrollIntoViewIfNeeded(); await p.waitForTimeout(400); await bild('auftraege_dokumente', dok, 12); }
  else console.log('  (Dokumente-Bereich nicht gefunden)');

  await geh('/auftraege/neu.php');            await bild('auftraege_neu');
  await geh('/auftraege/zahlungseingaenge.php', 1500); await bild('auftraege_zahlungseingaenge');
  await geh('/auftraege/mahnwesen.php', 1200); await bild('auftraege_mahnwesen');
  }

  // ════════════════════════════ ERSTE SCHRITTE ════════════════════════════
  if (teil('start')) {
    await geh('/artikel/liste.php', 1500);
    await nummern([
      [[80, 27], '1'], [p.locator('nav >> text=Buchhaltung').first(), '2', 'r'], [[1080, 27], '3'],
      [p.locator('a:has-text("Export"), button:has-text("Export")').first(), '4', 'r'],
      [[150, 145], '5'], [[160, 348], '6'],
      [p.locator('input[placeholder*="Suche Artikel"]'), '7', 'l'], [p.locator('th:has-text("Art.-Nr")').first(), '8', 'o'],
    ]);
    await bild('start_oberflaeche');
    await geh('/dashboard.php', 1500);  await bild('start_dashboard');
    await geh('/benutzer/profil.php');   await bild('start_profil');
  }

  // ════════════════════════════ ARTIKEL ════════════════════════════
  if (teil('artikel')) {
    await geh('/artikel/liste.php', 1500);
    const auf = p.locator('tr:has(a:text-is("GS-1101")) >> text=▶').first();
    if (await auf.count()) { await auf.click(); await p.waitForTimeout(800); }
    await nummern([
      [p.locator('input[placeholder*="Suche Artikel"]'), '1', 'o'], [p.locator('select:has(option:text("– Hersteller –"))'), '2', 'o'],
      [p.locator('select:has(option:text("– Status / Qualität –"))'), '3', 'o'], [p.locator('select:has(option:text("– Kanal –"))'), '4', 'o'],
      [[250, 711], '5'],
      [p.locator('select:has(option[value="preise_aendern"])'), '6', 'u'], [p.locator('button:has-text("Spalten")'), '7', 'u'],
    ]);
    await bild('artikel_liste');
    await geh('/artikel/neu.php', 1200); await bild('artikel_neu');

    if (await oeffneLink('/artikel/liste.php?suche=GS-1101', 'a:text-is("GS-1101")')) {
      await nummern([
        [p.locator('button:has-text("Speichern")').first(), '1', 'u'], [p.locator('button:has-text("Im Shop"), a:has-text("Im Shop")').first(), '2', 'u'],
        [p.locator('a.tab').first(), '3', 'l'], [p.locator('text=EINSTELLUNGEN').first(), '4', 'l'], [p.locator('text=Ändern').first(), '5', 'r'],
      ]);
      await bild('artikel_stammdaten');
      await reiter('varianten'); await bild('artikel_varianten');
      await reiter('bilder');    await bild('artikel_bilder');
      await reiter('merkmale');  await bild('artikel_merkmale');
      await p.locator('button:has-text("Wählen")').first().click().catch(() => {}); await p.waitForTimeout(700);
      await bild('artikel_merkmal_waehlen');
      await p.keyboard.press('Escape'); await p.waitForTimeout(300);
    }
  }

  // ════════════════════════════ PREISE ════════════════════════════
  if (teil('preise')) {
    if (await oeffneLink('/artikel/liste.php?suche=GS-1101', 'a:text-is("GS-1101")')) {
      await reiter('preise'); await bild('preise_artikel');
      await p.locator('text=Sale-Preis').first().click().catch(() => {}); await p.waitForTimeout(600);
      await p.locator('text=Sale-Preis').first().scrollIntoViewIfNeeded().catch(() => {});
      await bild('preise_sale');
    }
    await geh('/aktionen/liste.php', 1200); await bild('preise_aktionen');
    await geh('/aktionen/bearbeiten.php', 1200); await bild('preise_aktion_neu');
    await geh('/aktionen/mengen.php?neu=1', 1200); await bild('preise_mengen');
    await massenaktionTab('GS-1101', 'preise_aendern', 'preise_massen', async t => {
      const proz = t.locator('input[placeholder*="z.B. 5"]').first();
      if (await proz.count()) { await proz.fill('5'); }
      const vs = t.locator('button:has-text("Vorschau")').first();
      if (await vs.count()) { await vs.click(); await t.waitForTimeout(1500); }
    });
    await massenaktionTab('GS-1101', 'preisschilder', 'preise_schilder');
  }

  // ════════════════════════════ LAGER ════════════════════════════
  if (teil('lager')) {
    await geh('/lager/uebersicht.php', 1200); await bild('lager_uebersicht');
    if (await oeffneLink('/artikel/liste.php?suche=GS-1101-04', 'a:text-is("GS-1101-04")')) {
      await reiter('lager'); await bild('lager_artikel');
      const k = p.locator('button:has-text("Bestand korrigieren"), a:has-text("Bestand korrigieren")').first();
      if (await k.count()) { await k.click(); await p.waitForTimeout(700); await bild('lager_korrigieren'); await p.keyboard.press('Escape'); }
    }
    await geh('/lager/wareneingang.php'); await bild('lager_wareneingang');
    await geh('/lager/chargen_nachverfolgung.php');
    await p.fill('#cn-suche', 'GS-1101-04'); await p.waitForTimeout(1500);
    await p.locator('#cn-dropdown > *').first().click().catch(() => {}); await p.waitForTimeout(1500);
    await bild('lager_chargen');
    await geh('/lager/lagerplaetze.php');
    await p.evaluate(() => window.modalSerieOeffnen && modalSerieOeffnen()); await p.waitForTimeout(700);
    await bild('lager_lagerplaetze');
    // Verpackungen (Migration 280): Liste + Verbrauch/ARA, dazu die Schalter in den Einstellungen
    await geh('/lager/verpackungen.php', 1200); await bild('lager_verpackungen');
    await geh('/einstellungen/index.php?tab=system', 1000);
    await p.locator('#verpackungen').scrollIntoViewIfNeeded(); await bild('lager_verpackungen_einstellungen', p.locator('#verpackungen'));
  }

  // ════════════════════════════ PACKPLATZ ════════════════════════════
  if (teil('packplatz')) {
    await geh('/lager/picklisten.php', 1200); await bild('packplatz_picklisten');
    await geh('/packplatz/index.php'); await bild('packplatz_start');
    await geh('/packplatz/warenausgang/index.php', 1200); await bild('packplatz_auswahl');
    const a = p.locator('a:has-text("A-20"), button:has-text("A-20"), div[onclick]:has-text("A-20")').first();
    if (await a.count()) { await a.click(); await p.waitForLoadState('load'); await p.addStyleTag({ content: AUFRAEUMEN }); await p.waitForTimeout(1200); await bild('packplatz_scan');
      // Fenster „Paket fertig“ mit gewählter Verpackung (nur ansehen, nichts abschließen)
      if (await p.locator('#vp-auswahl .vp-kachel').count()) {
        await p.evaluate(() => document.getElementById('overlay-verpacken').classList.add('aktiv'));
        await p.locator('#vp-auswahl .vp-kachel').nth(1).click(); await p.waitForTimeout(300);
        await bild('packplatz_verpackung', p.locator('#overlay-verpacken .pp-overlay-box'));
        await p.evaluate(() => document.getElementById('overlay-verpacken').classList.remove('aktiv'));
      } }
    await geh('/packplatz/retoure/index.php', 1200); await bild('packplatz_retoure');
    { const r = p.locator('a:has-text("A-2026-"), div[onclick]:has-text("A-2026-")').first();
      if (await r.count()) { await r.click(); await p.waitForLoadState('load'); await p.addStyleTag({ content: AUFRAEUMEN }); await p.waitForTimeout(1200); await bild('packplatz_retoure_detail'); } }
    await geh('/packplatz/ruecklagerungen.php', 1200); await bild('packplatz_ruecklagerungen');
  }

  // ════════════════════════════ KUNDEN ════════════════════════════
  if (teil('kunden')) {
    await geh('/kunden/liste.php', 1200); await bild('kunden_liste');
    if (await oeffneLink('/kunden/liste.php', 'a[href*="detail.php"]:not(:has-text("KD-"))')) await bild('kunden_detail');
    await geh('/kunden/neu.php'); await bild('kunden_neu');
  }

  // ════════════════════════════ EINKAUF ════════════════════════════
  if (teil('einkauf')) {
    await geh('/bestellungen/liste.php', 1200); await bild('einkauf_bestellungen');
    await geh('/bestellungen/neu.php', 1200); await bild('einkauf_neu');
    if (await oeffneLink('/bestellungen/liste.php', 'tr:has-text("OFFEN") a:has-text("Detail")')) await bild('einkauf_bestellung');
    await geh('/wareneingang/index.php', 1200); await bild('einkauf_wareneingang');
    const karte = p.locator('a:has-text("Positionen"), div[onclick]:has-text("Positionen")').first();
    if (await karte.count()) { await karte.click(); await p.waitForLoadState('load'); await p.addStyleTag({ content: AUFRAEUMEN }); await p.waitForTimeout(1200); await bild('einkauf_we_detail'); }
    await geh('/lieferanten/liste.php', 1200); await bild('einkauf_lieferanten');
    if (await oeffneLink('/lieferanten/liste.php', 'a[href*="detail.php"]')) await bild('einkauf_lieferant');
  }

  // ════════════════════════════ MESSE ════════════════════════════
  if (teil('messe')) {
    await geh('/kasse/messe_vorbereiten.php', 1200); await bild('messe_vorbereiten');
    await geh('/kasse/messe_rueckkehr.php', 1200); await bild('messe_rueckkehr');
  }

  // ════════════════════════════ INVENTUR ════════════════════════════
  if (teil('inventur')) {
    // laufende Demo-Inventuren über ganze Lager abbrechen (würden die Demo-Kasse sperren)
    await geh('/inventur/liste.php', 800);
    for (const id of await p.evaluate(() => [...document.querySelectorAll('a[href*="zaehlen.php?lauf_id="]')].map(a => new URL(a.href).searchParams.get('lauf_id')))) {
      await p.evaluate(async i => { const f = new FormData(); f.append('id', i); await fetch(window.BASE_PATH + '/inventur/abbrechen.php', { method: 'POST', body: f }); }, id);
    }
    await geh('/inventur/neu.php', 1000);
    await p.selectOption('#scope_tabelle', 'artikel'); await p.waitForTimeout(300);
    await p.locator('#artikel_suche').pressSequentially('GS-1101-04', { delay: 40 }); await p.waitForTimeout(1500);
    await bild('inventur_neu');
    await p.locator('#artikel_treffer div').first().click(); await p.waitForTimeout(500);
    if (await p.inputValue('#scope_id_artikel')) {
      const start = p.locator('form button[type="submit"]').last();
      await start.click(); await p.waitForLoadState('load'); await p.waitForTimeout(800);
    } else console.log('  (Artikel für Inventur nicht gewählt – nicht gestartet)');
    await geh('/inventur/liste.php', 1000); await bild('inventur_liste');
    if (await oeffneLink('/inventur/liste.php', 'a:has-text("Zählen")')) await bild('inventur_zaehlen');
  }

  // ════════════════════════════ GUTSCHEINE ════════════════════════════
  if (teil('gutscheine')) {
    await geh('/gutscheine/neu.php', 1000);
    await p.fill('input[name="betrag"]', '25').catch(() => {});
    await p.fill('input[name="empfaenger_name"]', 'Anna Beispiel').catch(() => {});
    await bild('gutscheine_neu');
    const sp = p.locator('button[type="submit"]').last();
    if (await sp.count()) { await sp.click(); await p.waitForLoadState('load'); await p.addStyleTag({ content: AUFRAEUMEN }); await p.waitForTimeout(1000); await p.evaluate(() => { const w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT); let n; while ((n = w.nextNode())) n.nodeValue = n.nodeValue.replace(/MEA-/g, ''); }); await bild('gutscheine_detail'); }
    await geh('/gutscheine/liste.php', 1000); await p.evaluate(() => { const w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT); let n; while ((n = w.nextNode())) n.nodeValue = n.nodeValue.replace(/MEA-/g, ''); }); await bild('gutscheine_liste');
    await geh('/kasse/index.php'); await geh('/kasse/bon.php', 1500);
    await p.click('button:has-text("⚙ Menü")'); await p.waitForTimeout(300);
    await p.locator('#ph-dropdown >> text=Gutschein abfragen').first().click(); await p.waitForTimeout(600);
    await p.evaluate(() => document.querySelectorAll('[placeholder*="MEA-"]').forEach(e => e.placeholder = e.placeholder.replace('MEA-', '')));
    await bild('gutscheine_abfrage', p.locator('#ov-gs-abfrage .ov-box'));
    await dialogeZu();
  }

  // ════════════════════════════ PARTNER ════════════════════════════
  if (teil('partner')) {
    await geh('/partner/liste.php', 1000);
    await p.locator('a:has-text("Neuer Partner"), button:has-text("Neuer Partner")').first().click().catch(() => {}); await p.waitForTimeout(800);
    await bild('partner_neu');
    await geh('/partner/mietfaecher.php', 1000);
    await p.locator('a:has-text("Neues Fach"), button:has-text("Neues Fach")').first().click().catch(() => {}); await p.waitForTimeout(800);
    await bild('partner_fach');
    await geh('/haendler/liste.php', 1000); await bild('partner_haendler');
  }

  // ════════════════════════════ ONLINE-SHOPS ════════════════════════════
  if (teil('shop')) {
    if (await oeffneLink('/artikel/liste.php?suche=GS-1101', 'a:text-is("GS-1101")')) {
      await p.locator('button:has-text("Im Shop"), a:has-text("Im Shop")').first().click().catch(() => {}); await p.waitForTimeout(500);
      await bild('shop_kanaele_artikel');
    }
    await geh('/slider/liste.php', 1000);
    await p.locator('button:has-text("Erste Slide"), a:has-text("Erste Slide"), button:has-text("Neue Slide")').first().click().catch(() => {}); await p.waitForTimeout(900);
    await bild('shop_slide');
    await geh('/slider/menue.php', 1000); await bild('shop_menue');
    await geh('/newsletter/liste.php', 1000); await bild('shop_newsletter');
    await geh('/newsletter/empfaenger.php', 1000); await bild('shop_empfaenger');
    await geh('/einstellungen/index.php?tab=kanaele', 1200); await bild('shop_einstellungen');
  }

  // ════════════════════════════ BUCHHALTUNG ════════════════════════════
  if (teil('buchhaltung')) {
    await geh('/buchhaltung/export.php', 1500); await bild('buchhaltung_export');
    await geh('/buchhaltung/zahlungskontrolle.php', 1500); await bild('buchhaltung_kontrolle');
    await geh('/buchhaltung/artikel_gruppen.php', 1000); await bild('buchhaltung_gruppen');
    await geh('/lager/lagerwert.php', 1500); await bild('buchhaltung_lagerwert');
  }

  // ════════════════════════════ EINSTELLUNGEN ════════════════════════════
  if (teil('einst')) {
    for (const t of ['firma', 'mail', 'system', 'kassen', 'nummernkreise', 'abholorte']) {
      await geh('/einstellungen/index.php?tab=' + t, 1000); await bild('einst_' + t);
    }
    await geh('/benutzer/liste.php', 1000); await bild('einst_benutzer');
    await geh('/rollen/matrix.php', 1200); await bild('einst_rollen');
  }

  // WEITERE_KAPITEL

  await browser.close();
})().catch(e => { console.error(e); process.exit(1); });
