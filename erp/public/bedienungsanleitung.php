<?php
require_once __DIR__ . '/includes/auth_check.php';

$pageTitle        = 'Bedienungsanleitung';
$activeModule     = '';
$actionBarContent = '<span style="font-size:13px;color:var(--color-text-muted)">Bedienungsanleitung — MeaLana ERP</span>';
require_once __DIR__ . '/includes/shell_top.php';
?>

<style>
    .ba-layout {
        display: grid;
        grid-template-columns: 220px 1fr;
        gap: 24px;
        align-items: start;
        max-width: 1100px;
        margin: 0 auto;
    }

    .ba-toc {
        position: sticky;
        top: 12px;
        background: var(--color-card);
        border: 1px solid var(--color-border);
        border-radius: 6px;
        padding: 16px;
        font-size: 13px;
    }

    .ba-toc h3 {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .06em;
        color: var(--color-text-muted);
        margin: 0 0 10px;
    }

    .ba-toc a {
        display: block;
        padding: 4px 6px;
        color: var(--color-text);
        text-decoration: none;
        border-radius: 4px;
        line-height: 1.4;
    }

    .ba-toc a:hover { background: var(--color-bg); }

    .ba-toc a.sub {
        padding-left: 18px;
        font-size: 12px;
        color: var(--color-text-muted);
    }

    .ba-content h2 {
        font-size: 18px;
        font-weight: 700;
        color: var(--color-nav);
        margin: 36px 0 8px;
        padding-top: 12px;
        border-top: 2px solid var(--color-border);
    }

    .ba-content h2:first-child { margin-top: 0; border-top: none; }

    .ba-content h3 {
        font-size: 14px;
        font-weight: 600;
        margin: 20px 0 6px;
        color: var(--color-text);
    }

    .ba-badge {
        display: inline-block;
        font-size: 10px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .05em;
        padding: 2px 7px;
        border-radius: 10px;
        vertical-align: middle;
        margin-left: 8px;
    }

    .ba-badge-fertig  { background: #dcfce7; color: #166534; }
    .ba-badge-arbeit  { background: #fef9c3; color: #854d0e; }
    .ba-badge-geplant { background: #f1f5f9; color: #64748b; }

    .ba-content p {
        font-size: 13px;
        line-height: 1.7;
        margin: 6px 0 12px;
        color: var(--color-text);
    }

    .ba-content ul, .ba-content ol {
        font-size: 13px;
        line-height: 1.8;
        padding-left: 20px;
        margin: 6px 0 12px;
        color: var(--color-text);
    }

    .ba-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
        margin: 10px 0 16px;
    }

    .ba-table th {
        text-align: left;
        padding: 6px 10px;
        background: var(--color-bg);
        border-bottom: 2px solid var(--color-border);
        font-weight: 600;
        font-size: 12px;
    }

    .ba-table td {
        padding: 6px 10px;
        border-bottom: 1px solid var(--color-border);
        vertical-align: top;
    }

    .ba-hint {
        background: #eff6ff;
        border-left: 3px solid #3b82f6;
        border-radius: 0 4px 4px 0;
        padding: 10px 14px;
        font-size: 13px;
        margin: 10px 0 16px;
        color: #1e40af;
    }

    .ba-warn {
        background: #fff7ed;
        border-left: 3px solid #f97316;
        border-radius: 0 4px 4px 0;
        padding: 10px 14px;
        font-size: 13px;
        margin: 10px 0 16px;
        color: #9a3412;
    }

    .ba-step {
        display: flex;
        gap: 10px;
        margin: 4px 0;
        font-size: 13px;
        line-height: 1.6;
    }

    .ba-step-nr {
        flex-shrink: 0;
        width: 22px;
        height: 22px;
        background: var(--color-nav);
        color: #fff;
        border-radius: 50%;
        font-size: 11px;
        font-weight: 700;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-top: 2px;
    }

    .ba-placeholder {
        background: var(--color-bg);
        border: 1px dashed var(--color-border);
        border-radius: 6px;
        padding: 16px 20px;
        color: var(--color-text-muted);
        font-size: 13px;
        margin: 8px 0 16px;
    }
</style>

<div class="card" style="padding:24px">
    <div class="ba-layout">

        <!-- ── Inhaltsverzeichnis ──────────────────────────────────────────── -->
        <nav class="ba-toc">
            <h3>Inhalt</h3>
            <a href="#einleitung">Einleitung</a>
            <a href="#navigation">Navigation</a>
            <a href="#artikel">Artikel</a>
            <a href="#artikel-kopieren" class="sub">↳ Artikel kopieren</a>
            <a href="#artikel-varianten" class="sub">↳ Varianten & Achsen</a>
            <a href="#artikel-bilder" class="sub">↳ Bilder</a>
            <a href="#mietfach-export" class="sub">↳ Für Mietfach exportieren</a>
            <a href="#artikel-merkmale" class="sub">↳ Merkmale</a>
            <a href="#artikel-jtl-nummern" class="sub">↳ JTL-Übernahme: neue Nummern</a>
            <a href="#artikel-preise" class="sub">↳ Preise & Aktionen</a>
            <a href="#artikel-slider" class="sub">↳ Shop-Slider & Kacheln</a>
            <a href="#artikel-menue" class="sub">↳ Shop-Menü</a>
            <a href="#artikel-grundpreise" class="sub">↳ Grundpreise prüfen</a>
            <a href="#artikel-gpsr-texte" class="sub">↳ GPSR-Texte bereinigen</a>
            <a href="#lager">Lager</a>
            <a href="#lager-lagerplaetze" class="sub">↳ Lagerplätze</a>
            <a href="#lager-lagerwert" class="sub">↳ Lagerwert</a>
            <a href="#lager-wareneingang" class="sub">↳ Wareneingang</a>
            <a href="#packplatz">Packplatz</a>
            <a href="#packplatz-scan" class="sub">↳ Artikel scannen</a>
            <a href="#packplatz-versenden" class="sub">↳ Versenden</a>
            <a href="#packplatz-rueck" class="sub">↳ Rücklagerungen</a>
            <a href="#einkauf">Einkauf & Bestellungen</a>
            <a href="#verkauf">Aufträge & Verkauf</a>
            <a href="#zahlungseingaenge" class="sub">↳ Zahlungseingänge (Kontencheck)</a>
            <a href="#wartelisten" class="sub">↳ Wartelisten (wieder verfügbar)</a>
            <a href="#mahnwesen" class="sub">↳ Mahnwesen</a>
            <a href="#haendler" class="sub">↳ Händler-Außenlager</a>
            <a href="#dropshipping" class="sub">↳ Dropshipping (Strecke)</a>
            <a href="#kunden">Kunden</a>
            <a href="#partner">Partner & Mietfächer</a>
            <a href="#partner-lager" class="sub">↳ Partner-Lager & Partnerware</a>
            <a href="#mietfach-import" class="sub">↳ Artikel aus NAHTLOS-Datei übernehmen</a>
            <a href="#partner-konto" class="sub">↳ Partner-Konto & Auszahlung</a>
            <a href="#buchhaltung">Buchhaltung</a>
            <a href="#buchhaltung-export" class="sub">↳ DATEV/CSV-Export + Zahlungs-Kontrolle</a>
            <a href="#inventur">Inventur</a>
            <a href="#einstellungen">Einstellungen</a>
            <a href="#einstellungen-mail" class="sub">↳ Mail / SMTP</a>
            <a href="#lieferanten">Lieferanten</a>
            <a href="#hersteller">Hersteller</a>
            <a href="#benutzer">Benutzer & Rechte</a>
            <a href="#kasse">Kasse</a>
            <a href="#kasse-bon" class="sub">↳ Bon erstellen</a>
            <a href="#kasse-paperless" class="sub">↳ Beleg per QR (Paperless)</a>
            <a href="#kasse-abholbereit" class="sub">↳ Abholbereit / Aufträge</a>
            <a href="#kasse-sammelabholung" class="sub">↳ Sammelabholung</a>
            <a href="#kasse-rechnung-bezahlen" class="sub">↳ Rechnung bezahlen (Zahlbeleg)</a>
            <a href="#kasse-freitext-retour" class="sub">↳ Freitext-Retour</a>
            <a href="#kasse-kassensturz" class="sub">↳ Kassensturz / Z-Bon</a>
            <a href="#gutscheine">Gutscheine</a>
            <a href="#gutscheine-verkaufen" class="sub">↳ An der Kasse verkaufen</a>
            <a href="#gutscheine-bezahlen" class="sub">↳ Mit Gutschein bezahlen</a>
            <a href="#gutscheine-storno" class="sub">↳ Storno</a>
            <a href="#gutscheine-shop" class="sub">↳ Online-Shop</a>
            <a href="#inventur">Inventur</a>
        </nav>

        <!-- ── Kapitel ────────────────────────────────────────────────────── -->
        <div class="ba-content">

            <!-- EINLEITUNG -->
            <h2 id="einleitung">Einleitung <span class="ba-badge ba-badge-fertig">Fertig</span></h2>
            <p>MeaLana ERP ist das Warenwirtschaftssystem der Wollboutique MeaLana. Es umfasst Artikelverwaltung, Lager, Einkauf, Aufträge, Packplatz und die Anbindung an WooCommerce-Shops.</p>
            <p>Das System läuft lokal auf einem Windows-PC. Geöffnet wird es im Browser unter <strong>http://localhost<?= BASE_PATH ?>/</strong> — oder über VPN von unterwegs.</p>
            <p>Der <strong>Packplatz</strong> hat eine eigene dunkle Oberfläche: <strong>http://localhost<?= BASE_PATH ?>/packplatz/</strong></p>

            <!-- NAVIGATION -->
            <h2 id="navigation">Navigation <span class="ba-badge ba-badge-fertig">Fertig</span></h2>
            <p>Die <strong>Hauptnavigation</strong> befindet sich oben: Artikel · Lager · Aufträge · Einstellungen. Ausgegraut = noch nicht fertig.</p>
            <p>Links befindet sich die <strong>Sidebar</strong> mit Unterseiten des aktiven Moduls.</p>
            <p>Nach jeder Aktion erscheint kurz ein farbiger Balken oben:</p>
            <table class="ba-table">
                <tr><th>Farbe</th><th>Bedeutung</th></tr>
                <tr><td>Grün</td><td>Aktion erfolgreich (verschwindet nach ~3 Sek.)</td></tr>
                <tr><td>Rot</td><td>Fehler — bitte lesen was drinsteht</td></tr>
                <tr><td>Gelb (!)</td><td>Hinweis — Aktion wurde trotzdem gespeichert</td></tr>
            </table>

            <!-- ARTIKEL -->
            <h2 id="artikel">Artikel <span class="ba-badge ba-badge-fertig">Fertig</span></h2>
            <p>Unter <em>Artikel → Liste</em> sieht man alle Artikel. Filter: aktiv/inaktiv, Typ, Kategorie, fehlende EAN, fehlende Bilder. Spalten können über den Spalten-Picker (Zahnrad rechts oben) angepasst werden.</p>
            <p><strong>Menü links:</strong> Unter Liste und Neu erstellen liegen vier Gruppen zum Aufklappen: <strong>Stammdaten</strong> (Kategorien, Merkmale, Hersteller, Grundpreise, GPSR-Texte), <strong>Preise</strong> (Preise/Aktionen), <strong>Preisschilder</strong> (Schilder drucken, Kassen-Liste, Veraltete Schilder, Schild-Bausteine) und <strong>Shop</strong> (Slider, Menü). Die Gruppe der gerade offenen Seite ist automatisch offen, sonst merkt sich das ERP je Gerät, was auf- oder zugeklappt war. So bleibt Platz für den Kategoriebaum. Alle Importe stecken oben im Knopf <strong>⬇ Import ▾</strong>.</p>

            <h3>Neuen Artikel anlegen</h3>
            <div class="ba-step"><div class="ba-step-nr">1</div><div><strong>Artikelnummer</strong> eingeben — muss eindeutig sein (z.B. DROPS-LIMA-50)</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div><strong>Name</strong> eingeben — erscheint im Shop und auf Dokumenten</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div><strong>Artikeltyp</strong> wählen: Standard oder Varianten-Vater (bei Farben/Größen)</div></div>
            <div class="ba-step"><div class="ba-step-nr">4</div><div>Hersteller, Einheit, Steuerklasse auswählen</div></div>
            <div class="ba-step"><div class="ba-step-nr">5</div><div><strong>EAN/GTIN</strong> eingeben — wichtig für den Packplatz-Scanner!</div></div>
            <div class="ba-step"><div class="ba-step-nr">6</div><div>Brutto-VK eingeben, Kategorien zuweisen → Speichern</div></div>
            <div class="ba-hint">💡 Ohne EAN kann der Barcode-Scanner am Packplatz den Artikel nicht erkennen. EAN immer eintragen!</div>
            <p>Einheit ist mit <strong>Stück</strong> vorbelegt. Der Grundpreis ist beim neuen Artikel aus — bei Garn schaltet er sich automatisch ein (Bezugsmenge 100), sobald Inhalt/Menge und Einheit eingetragen sind; bei Meterware selbst einschalten.</p>

            <h3 id="artikel-eigentuemer">Wem gehört ein Artikel? (Partner-Artikel)</h3>
            <p>Artikel eines Partners, der online verkauft (z.B. Indra-Design), tragen in der Artikelliste ein lila Badge mit seinem Kürzel (<strong>INDRA</strong>). Beim neuen Artikel gibt es dafür das Feld <strong>„Gehört“</strong> (nur sichtbar, wenn es solche Partner gibt). Kopien und neue Varianten gehören automatisch demselben wie das Original bzw. der Vater. Nachträglich ändern: Artikelliste → Aktion „Eigentümer setzen“.</p>

            <h3 id="mietfach-export">Artikel für ein Mietfach exportieren <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Für dein eigenes Mietfach bei einem anderen Geschäft, das auch NAHTLOS verwendet – dort muss dann niemand abtippen.</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Artikelliste → Artikel anhaken (Vater nimmt alle aktiven Varianten mit) → Aktion <strong>„📦 Für Mietfach exportieren“</strong>.</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Vorschau im neuen Tab: jede Variante = eigener Artikel. Blaues <strong>!</strong> = ohne EAN bzw. ohne Preis.</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div><strong>⬇ Datei herunterladen</strong> und dem Mietfach-Betreiber schicken. Er liest sie unter Partner → Artikel → <strong>📥 Aus NAHTLOS-Datei übernehmen</strong> ein (<a href="#mietfach-import">so geht's</a>).</div></div>
            <div class="ba-hint">💡 Mit dabei: Nummer, Name, EAN, Preis, MwSt, Kurztext, Inhalt + Grundpreis, ein Bild. Nicht dabei: Bestand und Einkaufspreise. Artikel ohne Verkaufspreis kann der Betreiber nicht übernehmen.</div>

            <h3 id="artikel-loeschen">Deaktivieren &amp; Löschen <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p><strong>Deaktivieren</strong> (Artikel-Detail, oben): Artikel bzw. Variante bleibt im System, ist aber nicht mehr verkaufbar. Beim Vater werden die aktiven Varianten mit deaktiviert. Inaktive Artikel <em>und</em> inaktive Varianten sieht man in der Artikelliste nur mit Häkchen <strong>„Auch inaktive“</strong>, im Tab Varianten ebenso über „Auch inaktive (Anzahl)“. Zurück mit <strong>Aktivieren</strong>.</p>
            <p><strong>Löschen</strong> entfernt eine Fehleingabe endgültig, auch im Shop. Das geht nur, wenn mit dem Artikel noch nie etwas passiert ist: keine Lagerbewegung, kein Bestand, kein Auftrag, Bon, keine Rechnung oder Bestellung usw. Ein Vater lässt sich erst löschen, wenn seine Varianten weg sind. Wurde der Artikel schon benutzt, ist der Knopf blass und zeigt den Grund an. Dann bleibt nur Deaktivieren, weil Belege und Bewegungen erhalten bleiben müssen.</p>

            <h3 id="artikel-kopieren">Artikel kopieren <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Artikel öffnen → <strong>Kopieren</strong></div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Neuen Namen und neue Artikelnummer eintragen (vorbelegt mit „-KOPIE“)</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Auswählen, was mitkommen soll (Preise, Kategorien, Merkmale, Lieferanten, Überverkauf) → <strong>Artikel kopieren</strong>. Die Kopie ist sofort aktiv.</div></div>
            <p>Übernommen werden alle Stammdaten inkl. Hersteller, Steuerklasse, Artikelgruppe, Einheit, Inhalt, Gewicht, Maße, Grundpreis und Mindestabnahme.</p>
            <div class="ba-hint">💡 <strong>Nicht mitkopiert</strong> (bei Bedarf in der Kopie selbst eintragen): UVP, „Konfigurierbar“, „Keine Lagerbestandsführung“, „Hervorgehoben“, Plattenmaß (Schilder), Bilder, EAN, Lagerbestand und Shop-Kanäle.</div>
            <p><strong>Varianten mitkopieren:</strong> Hat der Artikel Varianten, gibt es das Häkchen „Varianten mitkopieren“. Die Kopie bekommt dieselben aktiven Varianten — neue Nummer/neuer Name + Kürzel der Variante (z.B. ID-U-K20-KLS → ID-U-A80-KLS), ohne Bestand und EAN, Preisaufschläge einzelner Varianten kommen mit.</p>

            <h3 id="artikel-varianten">Varianten & Achsen <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Varianten-Artikel bestehen aus einem <strong>Vater-Artikel</strong> (z.B. "DROPS Lima") und mehreren <strong>Kind-Artikeln</strong> (je eine Farbe/Größe).</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Vater-Artikel öffnen → Tab <strong>Varianten</strong></div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div><strong>Achsen zuweisen</strong> (z.B. "Farbe") und Werte eingeben (z.B. "Rot", "Blau")</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Tab Varianten → <strong>Kombinationen erstellen</strong> → Artikelnummern vergeben → Erstellen</div></div>
            <p>Stammdaten werden automatisch vom Vater an alle Kinder weitergegeben — beim Erstellen der Kinder, und bei jeder Änderung am Vater-Artikel.</p>
            <div class="ba-hint">💡 <strong>Artikel hat schon Lagerbestand?</strong> Dann fragt der Generator, welche Variante den Bestand übernimmt (Bewegungslog „Übergabe an Variante“). Hat ein Vater noch eigenen Bestand von früher, zeigt der Tab Varianten einen blauen Hinweis mit <strong>Bestand übergeben</strong> — sonst wäre der Bestand unsichtbar.</div>

            <h4 id="artikel-varianten-muster">Varianten-Muster auf andere Artikel übertragen</h4>
            <p>Für viele gleich aufgebaute Artikel (Untersetzer in Kork / Kunstleder / Schiefer, Anhänger): einmal einen <strong>Master</strong> mit allen möglichen Varianten anlegen, dann das Muster übertragen.</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Artikelliste → Artikel anhaken, die das Muster bekommen sollen (Master gern mit anhaken, er wird vorgeschlagen)</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Aktion <strong>🧬 Varianten-Muster übernehmen</strong> → Ausführen (neuer Tab)</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Master wählen → <strong>Vorschau</strong> (je Artikel „neu“ / „schon da“ / „Nummer belegt“) → <strong>Übernehmen</strong></div></div>
            <p>Es wird <strong>nur ergänzt</strong>, nie gelöscht — vorhandene Varianten bleiben samt Bestand. Nummer/Name = eigene Nummer bzw. eigener Name + Kürzel der Master-Variante. Preis = eigener Preis + Aufschlag der Master-Variante (Schiefer beim Master +3 € → überall +3 €). Neue Varianten sind aktiv, ohne Bestand und EAN, in denselben Shops wie ihr Vater. Hat ein Artikel noch eigenen Bestand, wird in der Vorschau gefragt, welche Variante ihn übernimmt. Inaktive Varianten des Masters gehören nicht zum Muster.</p>

            <h4 id="artikel-an-vater-haengen">Einzelartikel an einen Vater hängen</h4>
            <p>Liegt eine Farbe als eigener Artikel neben ihrem Vater (z.B. <code>LY-698-0096</code> neben <code>LY-698</code>):</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Artikelliste → die Einzelartikel anhaken → Aktion <strong>🔗 An Vater hängen</strong> → Ausführen (neuer Tab)</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Vorschau prüfen: Vater, Farbwert (z.B. „0096 grasgrün“), neue Nummer + Name. Fehlt der Farbname → eintragen und <strong>Vorschau aktualisieren</strong> (oder Enter)</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div><strong>Anhängen</strong></div></div>
            <p>Der Artikel bleibt derselbe (Bestand, Chargen, Bilder, EAN, Preis, Verkäufe). War er als eigenes Produkt im Shop, wird es dort gelöscht – er kommt als Farbe des Vaters wieder. Gesperrt: schon eine Variante, selbst ein Vater, B-Ware, Väter mit mehreren Achsen und Farben, die der Vater schon hat (dann ist der Artikel wohl doppelt → deaktivieren).</p>

            <h4 id="artikel-massen-alle-seiten">Massenaktionen über mehrere Seiten</h4>
            <p>Oben links <strong>„alle“</strong> anhaken → neben „Ausgewählt“ erscheint <strong>→ alle N Treffer auswählen (inkl. Varianten)</strong>: die Aktion gilt dann für alles, was der Filter findet. Unten bei <strong>Hauptartikel/Seite</strong> gibt es auch <strong>alle</strong> (lädt länger, wird nicht gemerkt). Bei mehr als 100 Artikeln fragt das ERP vor dem Ausführen nach. Neu als Massenaktion: <strong>Überverkauf erlauben / nicht erlauben</strong> (inkl. Varianten). Ein Kanal in der Legende unter dem Kategoriebaum setzt auch den Kanal-Filter der Liste (und umgekehrt).</p>

            <h4>Was wird vom Vater an die Kinder weitergegeben?</h4>
            <table class="ba-table">
                <thead><tr><th>Feld</th><th>Vererbt?</th></tr></thead>
                <tbody>
                    <tr><td>Hersteller</td><td>✅ ja</td></tr>
                    <tr><td>Steuerklasse (MwSt.)</td><td>✅ ja</td></tr>
                    <tr><td>Artikeltyp</td><td>✅ ja</td></tr>
                    <tr><td>Kurzbeschreibung</td><td>✅ ja</td></tr>
                    <tr><td>Beschreibung (Langtext)</td><td>✅ ja</td></tr>
                    <tr><td>Technische Details</td><td>✅ ja</td></tr>
                    <tr><td>Interne Beschreibung</td><td>✅ ja</td></tr>
                    <tr><td>Meta-Titel / Meta-Description</td><td>✅ ja</td></tr>
                    <tr><td>Einheit</td><td>✅ ja</td></tr>
                    <tr><td>Inhaltsmenge / Inhalt-Einheit</td><td>✅ ja</td></tr>
                    <tr><td>Gewicht (Artikel + Versand)</td><td>✅ ja</td></tr>
                    <tr><td>Abmessungen (L × B × H)</td><td>✅ ja</td></tr>
                    <tr><td>Herkunftsland / TARIC-Code</td><td>✅ ja</td></tr>
                    <tr><td>Grundpreis-Bezugsmenge / Anzeigen</td><td>✅ ja</td></tr>
                    <tr><td>Charge-Pflicht</td><td>✅ ja</td></tr>
                    <tr><td>Überverkauf erlaubt</td><td>✅ ja</td></tr>
                    <tr><td>Kategorien</td><td>✅ ja (beim Kategorien-Speichern)</td></tr>
                    <tr><td>Artikelnummer</td><td>❌ nein — jedes Kind hat eigene</td></tr>
                    <tr><td>Name</td><td>❌ nein — jedes Kind hat eigenen</td></tr>
                    <tr><td>Preis</td><td>❌ nein — Kinder können eigene Preise haben</td></tr>
                    <tr><td>Aktiv / Inaktiv</td><td>❌ nein — Kind kann separat deaktiviert sein</td></tr>
                    <tr><td>Auslaufartikel-Flag</td><td>❌ nein — Kind kann separat Auslauf sein</td></tr>
                    <tr><td>EAN</td><td>❌ nein — jedes Kind hat eigene EAN</td></tr>
                    <tr><td>Bilder</td><td>❌ nein — jedes Kind hat eigene Bilder</td></tr>
                </tbody>
            </table>

            <h3 id="artikel-bilder">Bilder <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Artikel-Detail → Tab <strong>Bilder</strong>: Bild per Drag &amp; Drop hochladen. Das System verkleinert automatisch auf max. 1920px (JPG 85%).</p>
            <ul>
                <li><strong>Hauptbild:</strong> Stern ☆ klicken</li>
                <li><strong>Reihenfolge:</strong> Pfeile ↑ / ↓</li>
                <li><strong>Alt-Text:</strong> Bildbeschreibung für Barrierefreiheit und Google. Leer lassen ist okay — der Shop-Abgleich schickt dann automatisch den Artikelnamen (auch bei Bildern aus dem JTL-Import). Eigener Text nur, wenn das Bild mehr zeigt als den Artikel.</li>
            </ul>
            <div class="ba-hint">💡 Erlaubte Formate: JPG, PNG, GIF, WebP. Das Original wird vor der Verkleinerung gespeichert.</div>

            <h3 id="artikel-merkmale">Merkmale <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Merkmale sind technische Eigenschaften (Nadelstärke, Material …). Sie erscheinen im Shop als Produktattribute, bei Garnen auch auf den Preisschildern.</p>
            <p><strong>Im Online-Shop:</strong> Der Abgleich überträgt die Merkmale von Vater-/Einzelartikeln an WooCommerce (Reiter „Zusätzliche Informationen“; „Lauflänge je 100 g“ und „Maschenprobe/10 cm“ nur als Filter). Pflege erscheint mit dem Connector-Plugin ab 1.9.0 als Kasten „Pflegehinweise“ mit Symbolen, Auszeichnungen (GOTS, BIO …) als Badges unter Titel und Preis. Ein Sale erscheint im Shop als Badge „SALE 36%“ (bei unterschiedlichen Varianten „SALE bis …“) mit der Zeile „Alter Preis: <del>5,50 €</del>“ – rechtlich muss der alte Preis der niedrigste der letzten 30 Tage sein, derzeit wird der Normalpreis verwendet. Änderungen gehen beim nächsten Abgleich mit. <strong>Filter einmal je Shop einrichten:</strong> WordPress → Widgets/Website-Editor → Block „Nach Attribut filtern“ in die Seitenleiste der Shop-Seiten, Attribut wählen (z. B. Garngruppe, Nadelstärke, Wollqualität). Neue Werte erscheinen danach von selbst.</p>
            <table class="ba-table">
                <tr><th>Merkmal</th><th>Wofür</th><th>Beispiel</th></tr>
                <tr><td>Wollqualität</td><td>Shop-Filter (mehrere möglich)</td><td>Schurwollmischung, Sockenwolle</td></tr>
                <tr><td>Zusammensetzung</td><td>genauer Wert fürs Schild</td><td>75% Schurwolle, 25% Polyamid</td></tr>
                <tr><td>Gewicht/Länge</td><td>genauer Wert fürs Schild</td><td>50 g = 125 m</td></tr>
                <tr><td>Lauflänge je 100 g</td><td>Shop-Filter, <strong>automatisch</strong> aus Gewicht/Länge</td><td>151–250 m</td></tr>
                <tr><td>Nadelstärke</td><td>Shop-Filter (mehrere möglich)</td><td>3, 3,5, 3-3,5</td></tr>
                <tr><td>Maschenprobe</td><td>genauer Wert fürs Schild</td><td>10 x 10 cm = 21 M x 28 R</td></tr>
                <tr><td>Maschenprobe/10 cm</td><td>Shop-Filter, <strong>automatisch</strong> aus der Maschenprobe</td><td>21–25 M</td></tr>
                <tr><td>Garngruppe</td><td>Shop-Filter nach Drops-Garngruppen A–F</td><td>B 22 - 20 Maschen</td></tr>
                <tr><td>Auszeichnung</td><td>Badges am Schild</td><td>BIO, GOTS, Handgefärbt</td></tr>
                <tr><td>Pflege</td><td>Pflegesymbole am Schild (mehrere)</td><td>Handwäsche, Nicht bleichen</td></tr>
            </table>
            <p><strong>Setzen:</strong> Artikel-Detail → Tab <strong>Merkmale</strong> → <strong>Wählen</strong> → suchen und anhaken. Fehlt ein Wert: eintippen und „… als neuen Wert anlegen“. Bei Einzelwerten entfernt „– keine Angabe –“ den Wert. Danach <strong>Merkmale speichern</strong>.</p>
            <div class="ba-hint">💡 Beim <strong>Vater-Artikel</strong> gespeichert, übernehmen alle Farben dieselben Merkmale. Am besten immer beim Vater pflegen.</div>
            <p><strong>Reihenfolge ändern</strong> (Artikel → Merkmale): am Griff <strong>⠿</strong> ziehen (Werte und Merkmale), bei langen Listen <strong>↕</strong> → ganz oben / ganz unten / nach Wert … (mit Suche), <strong>A–Z</strong> sortiert alle Werte alphabetisch. Wird sofort gespeichert, die Seite bleibt an ihrer Stelle.</p>
            <p><strong>Nadelstärke-Filter</strong>: <strong>Nadelstärke (Garn)</strong> aus der Nadelstärke des Garns, Bereiche aufgefächert („2,5-3,5“ → 2,5 / 3 / 3,5 mm); <strong>Nadelstärke (Nadel)</strong> aus den Stärken der Nadel-Varianten bzw. dem Namen einer Einzelnadel. Beide setzt das ERP selbst (auch beim Speichern einer Einzelnadel), für den Bestand einmal <code>scripts/nadelstaerken_setzen.php</code>. Sonderfälle im Tab Merkmale von Hand setzen – bleibt stehen, solange das ERP nichts erkennt.</p>
            <p><strong>Farbfamilie</strong> (Filter „nach Farbe“ im Shop): jede Farbe bekommt automatisch eine oder mehrere Familien (weiß, beige/natur, braun, grau, schwarz, rot, rosa/pink, lila, blau, türkis, grün, gelb, orange, bunt) aus dem Farbnamen – bei neuen Varianten von selbst, für den Bestand einmal <code>scripts/farbfamilien_setzen.php</code>. Nicht erkannte (Nummern, Fantasienamen) per „Merkmal setzen“ nachtragen. Wird nicht vom Vater vererbt; das Shop-Produkt bekommt die Familien aller aktiven Farben.</p>
            <p><strong>Viele Artikel auf einmal</strong> (z.B. Pflegesymbole): Artikelliste → Väter anhaken → Aktion „Merkmal setzen (z.B. Pflege)“ → Ausführen → Merkmal wählen, Werte anhaken → <strong>hinzufügen</strong> (vorhandene bleiben), <strong>ersetzen</strong> (nur noch diese) oder <strong>entfernen</strong> (nichts angehakt = ganz weg). Väter nehmen ihre Farben mit, andere Merkmale bleiben unberührt.</p>            <p><strong>Werte aufräumen</strong> (Artikel → Merkmale): Neben jedem Wert steht, wie viele Artikel ihn nutzen. Doppelte Schreibweise (z.B. „Acryl“ / „Polyacryl“)? Beim falschen auf <strong>⇢</strong>, richtigen Wert suchen, <strong>Zusammenführen</strong> — alle Artikel werden umgestellt, der falsche Wert gelöscht.</p>
            <p><strong>Aus JTL übernehmen:</strong> JTL-Ameise-Export „Artikelmerkmale“, am Server <code>php scripts/jtl_merkmale_import.php &lt;datei.csv&gt; --dry-run</code> (Probelauf), danach ohne <code>--dry-run</code>. Der Bericht liegt neben der CSV; der Import ist wiederholbar.</p>

            <h3 id="artikel-lang-import">Lang-Yarns-Import <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Artikelliste → <strong>⬇ Import ▾ → Lang-Yarns-Import</strong>: Artikelstamm-CSV aus dem Lang-Händlerportal hochladen → <strong>Probelauf</strong> (ändert nichts) → <strong>Import starten</strong> (läuft in Abschnitten, Abbruch = einfach nochmal starten, nichts doppelt). Vorher Datenbank-Sicherung!</p>
            <ul>
                <li>Nur <strong>Garne</strong> (Hauptgruppe 10) und <strong>Bücher</strong> (30, nur deutsche Fassungen, als Einzelartikel mit 10 %).</li>
                <li>Status 99 = Vater; <code>749.0003</code> → <code>LY-749-0003</code>, Originalnummer = Lief-Art.-Nr., Achse „Farbe“.</li>
                <li>Status 35/40/55/61: gar nicht importieren; nur schon vorhandene → <strong>Auslaufartikel</strong> (ohne Bestand gleich inaktiv, keine Strecke), Lief-Art.-Nr. + EK werden trotzdem übernommen.</li>
                <li><strong>Lang ist immer Standard-Lieferant</strong>, andere Lieferanten bleiben als Alternative.</li>
                <li><strong>Merkmale:</strong> neue Garne komplett, vorhandene nur fehlende ergänzen (Gepflegtes bleibt); „no mulesing“ → Auszeichnung <strong>mulesingfrei</strong>. <strong>Pflegesymbole</strong> aus Langs Pflegecodes (nur wenn alle Codes bekannt sind).</li>
                <li>Väter mit <strong>Zusatz in der Nummer</strong> (aus JTL, z.B. <code>LY-1030 TC</code>) werden erkannt, wenn der Name gleich ist wie bei Lang; ihre Farben behalten ihre Nummern.</li>
                <li><strong>EK</strong> (EP/kg × Knäuelgewicht), EAN, Zolltarifnummer aus der Datei; bestehende Verkaufspreise bleiben, neue Artikel bekommen den Lang-VP. Keine UVP.</li>
                <li><strong>Strecke nur noch für Garne aus der Liste:</strong> der Import stellt beim Lieferanten „für alle Artikel“ aus, markiert die Garne, nimmt nicht mehr gelisteten das „ja“.</li>
                <li><strong>Neue Garne auswählen:</strong> Häkchen weg = nicht importieren (z.B. Zusammensetzung passt nicht) – bleibt gespeichert, auch für den nächsten Import.</li>
                <li><strong>⚑ Preisänderungen</strong> (EK ▲/▼ je Garn, unser VK, abweichender Lang-VP) und <strong>⚑ über die EAN gefunden</strong> (Nummer ausbessern) sind markiert, beide als CSV.</li>
                <li><strong>⚑ EAN zieht um:</strong> Steht die EAN im ERP bei einem <em>anderen</em> Lang-Garn (z.B. LUSSO statt MILLE COLORI BABY), ist sie dort falsch: Der Artikel wird wie in der Lang-Liste angelegt und bekommt die EAN, beim alten wird nur die EAN entfernt. Mit Bestand: Ware am Etikett prüfen.</li>
                <li>Neue Artikel: aktiv, <strong>in keinem Shop</strong>; Vater mit Beschreibung, Pflege und Merkmalen. <strong>Kategorie</strong> im Probelauf je neuem Garn/Buch wählen (oder oben einmal → „bei allen leeren eintragen“), die Farben erben sie.</li>
                <li><strong>Nicht mehr in der Datei</strong>: werden nicht verändert, nur zum Prüfen (⬇ CSV).</li>
            </ul>

            <h3 id="artikel-jtl-nummern">JTL-Übernahme: neue Nummern <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Artikelliste → <strong>⬇ Import ▾ → JTL: neue Nummern</strong>. Beim Umstieg von JTL bekommen die Artikel ein einheitliches Schema; <strong>in JTL bleibt alles, wie es ist</strong>, das ERP merkt sich die JTL-Nummer.</p>
            <ul>
                <li><strong>Nummer</strong> Herstellerkürzel-Vater-Farbe, Farbe 4-stellig (<code>LN-113-0001</code>); <strong>Name</strong> „Vater Farbe [Art] (0001)“, z.B. „Karisma natur [Uni] (0001)“. Nadeln/Größen: Nummer bleibt, Name „Vater Länge Stärke“.</li>
                <li><strong>Kürzel</strong> (max. 3) und <strong>Weitere Namen</strong> (z.B. „DROPS“ für DROPS Design) beim Hersteller.</li>
                <li><strong>Vorschau:</strong> zwei JTL-Exporte hochladen (Artikelstammdaten + Variationskombinationen, alle Artikel). Häkchen = wird übernommen (speichert sofort), Kacheln filtern, <strong>✎</strong> = Nummer vorgeben und/oder Hersteller zuordnen. Hier wird nichts am Artikelstamm geändert.</li>
                <li><strong>Hinweise</strong> anklicken = nur diese zeigen. „Nummer bei anderem Artikel“, „Nummer doppelt“ und „länger als 30 Zeichen“ vor dem Import klären – solche Artikel legt der Import nicht an.</li>
                <li><strong>Import:</strong> ⬇ Import ▾ → JTL Vater+Kind, Häkchen „Babsis Liste + neues Nummernschema anwenden“: Ausgeschlossenes und Ungeprüftes wird übersprungen, die Kontrollliste zeigt die neuen Nummern (JTL-Nummer darunter); Artikel mit alter JTL-Nummer werden umnummeriert.</li>
                <li>Die JTL-Nummer nutzen Lagerabgleich (Export nach JTL mit JTL-Nummer), Archiv-Aufträge, JTL-Bilder/-Merkmale und die Kasse (alte JTL-Etiketten scannbar). Der VarKombi-Generator schlägt neue Varianten nach demselben Schema vor.</li>
                <li><strong>Dev → Live:</strong> <code>php scripts/datentransfer.php export --teile=jtl_liste</code>, am Live <code>import --datei=… --probelauf</code>, dann ohne – samt Herstellern und Kürzeln, wiederholbar.</li>
            </ul>

            <h3 id="artikel-preise">Preise & Aktionen <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Preis-Priorität (höchste gewinnt):</p>
            <table class="ba-table">
                <tr><th>Priorität</th><th>Typ</th><th>Wo setzen</th></tr>
                <tr><td>1 — höchste</td><td>Sale-Preis</td><td>Artikel → Preise → Sale-Preis</td></tr>
                <tr><td>2</td><td>Aktionspreis</td><td>Artikel → Aktionen</td></tr>
                <tr><td>3</td><td>Kundengruppen-Preis</td><td>Artikel → Preise → Zeile je KG</td></tr>
                <tr><td>4 — niedrigste</td><td>Standard-Preis</td><td>Artikel → Preise → Standard-KG</td></tr>
            </table>
            <p><strong>Aktionen</strong> gelten für ganze Kategorien und laufen zeitlich begrenzt. Sie werden täglich um 0:00 Uhr automatisch aktiviert/deaktiviert (Cronjob).</p>
            <p><strong>Mengen-Aktionen</strong> (Preise / Aktionen → 🛒 Mengen-Aktionen): <strong>4 für 12 €</strong> (teuerste Stücke ins Paket), <strong>3 für 2</strong> (günstigstes gratis) oder <strong>Paketpreise</strong> mit mehreren Größen (z.B. Raunzmarker 2 für 4,50 · 4 für 8 · 8 für 15 · 12 für 20 €, die Menge wird möglichst günstig aus Paketen zusammengesetzt, der Rest einzeln). Gilt für Kategorien (inkl. Unterkategorien) und einzeln zugeordnete Artikel (Artikelliste → „🛒 Zu Mengen-Aktion hinzufügen“), gemischt, wiederholt sich. Kasse und Shops anhaken, Zeitraum. Der Rabatt wird gleichmäßig auf die Paket-Stücke verteilt (faire Teil-Retoure). Kein doppelter Rabatt: Sale-/Aktionsartikel und Zeilen mit Kassen-Rabatt nehmen nicht teil, nur Endkunden. Kasse und Bon zeigen den alten Preis durchgestrichen und die Ersparnis, der Shop (Connector ≥ 1.7.0) Badge, Hinweis und Warenkorb-Tipp „noch x Stück“. Sale- und Aktionspreise gelten jetzt auch an der Kasse.</p>
            <p><strong>Preise vieler Artikel ändern</strong> (z.B. Preiserhöhung eines Herstellers): Jedes Kind hat einen eigenen Preis, eine Änderung am Vater ändert die Kinder nicht. Darum: Artikelliste → Artikel/Väter anhaken → Aktion „💶 Preise ändern“ → Ausführen (neuer Tab, Väter nehmen ihre Kinder mit). Einstellen: <strong>welcher Preis</strong> (Standardpreis, Kundengruppe z.B. Händler, UVP), <strong>Basis</strong> (z.B. Händler = Standardpreis − 30 %), <strong>Änderung</strong> (± %, ± €, fester Preis) und <strong>Rundung</strong> (immer aufwärts: 10 Cent, ,00/,50, ,90, ,95, ,99, volle Euro). Die <strong>Vorschau</strong> zeigt alt → neu, jeder Preis ist überschreibbar. Kinder mit eigenem Preis haben ein blaues <strong>!</strong> und sind nicht angehakt. <strong>Übernehmen</strong> → Shop-Abgleich und „Schilder veraltet“ ziehen nach. Jede Änderung steht im Aktivitäten-Protokoll (<code>preis.massen</code>, mit Artikelnummer und Name).</p>
            <p><strong>UVP</strong> (unverbindliche Preisempfehlung): nur eintragen, wenn es eine echte UVP des Herstellers gibt, sonst leer lassen. Sie ist kein Streichpreis — durchgestrichen wird im Shop nur bei echtem Sale oder Aktion. Neue Artikel bekommen keine UVP mehr automatisch; im Shop wird sie derzeit nicht angezeigt.</p>

            <h3 id="artikel-slider">Shop-Slider & Kacheln <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Artikel → <strong>Shop-Slider</strong>. Den großen Bildwechsler auf der Startseite und Banner oben auf Kategorieseiten pflegt ihr hier, je Shop eigene Slides.</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div><strong>+ Neue Slide</strong> → Startseite oder Kategorieseite, <em>Bild + Text</em> (Text kommt live über das Bild) oder <em>Fertiges Bild</em> (z. B. aus Canva, ganze Slide ist ein Link). Bild Desktop ideal 1920 × 700 px, Handy-Bild optional.</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Titel, Text, bis zu 2 Buttons (Ziel: Kategorie, Artikel, Hersteller oder Adresse), Text-Position und helle/dunkle Schrift. Die Vorschau zeigt das Ergebnis.</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div><strong>Sichtbar:</strong> immer, im Zeitraum (von/bis) oder solange eine Preis-Aktion läuft. Reihenfolge per Ziehen am ≡, Kopieren auch in einen anderen Shop (Kopie startet ausgeschaltet).</div></div>
            <div class="ba-step"><div class="ba-step-nr">4</div><div><strong>An Shop übertragen</strong> bringt alles online. Ein- und Ausblenden nach Datum macht der Shop danach selbst, auch wenn das ERP aus ist.</div></div>
            <p><strong>Kacheln</strong> (Bild-Karten auf der Startseite): bei <em>Wo</em> „Kachel (Startseite)“ wählen → Bild (quadratisch, leer = Kategoriebild), kleiner Titel, Titel, Ziel. Am Computer 4 je Reihe, am Handy 2.</p>
            <p>Voraussetzung im Shop: WordPress-Plugin <strong>NAHTLOS Connector</strong> aktiv und auf der Startseite die Platzhalter <code>[nahtlos_slider]</code> und <code>[nahtlos_kacheln]</code>. Details: Handbuch Kapitel 16.</p>

            <h3 id="artikel-menue">Shop-Menü <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Artikel → <strong>Shop-Menü</strong>: das Hauptmenü je Shop, höchstens 3 Ebenen. Footer-Menüs bleiben in WordPress.</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Leeres Menü: <strong>Aus Kategoriebaum vorschlagen</strong> legt die Hauptkategorien an (je mit Unterkategorien automatisch).</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Menüpunkte zeigen auf eine <strong>Kategorie</strong> (optional Unterkategorien automatisch), <strong>Alle Hersteller</strong> (automatisch, in Spalten), einen Hersteller, Artikel oder eine Adresse. „Nur zeigen, wenn Artikel drin sind“ z. B. für Sale.</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Sortieren am ≡, „+ Unterpunkt“ für die nächste Ebene, dann <strong>An Shop übertragen</strong>.</div></div>

            <h3 id="artikel-google">Google & Suchmaschinen (SEO) <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Der Shop-Abgleich schickt mit: <strong>EAN als GTIN</strong> (nur eindeutige EANs, doppelte würden den Artikel blockieren), <strong>Meta-Titel/-Beschreibung</strong> aus dem Reiter SEO an Yoast (leer = Yoast-Standard), <strong>Alt-Texte</strong> der Bilder (ohne eigenen Alt-Text = Artikelname). Für Bilder, die schon im Shop sind: <code>php scripts/alt_texte_nachziehen.php &lt;shop-slug&gt; --probelauf</code>, dann ohne. Marke für Google Shopping = Attribut „Hersteller“ (im Plugin „Google for WooCommerce“ zuordnen). Bestehende Artikel bekommen die Felder mit dem nächsten Abgleich — alle auf einmal per <strong>Komplettabgleich</strong> (abends). Läuft ein Vorgang, beendet <strong>⏹ Abbrechen</strong> ihn nach dem aktuellen Paket; hängt „Vorgang läuft…“ ohne laufenden Prozess (Protokoll 10 Min. unverändert), löst derselbe Knopf die Sperre.</p>

            <h3 id="artikel-grundpreise">Grundpreise prüfen <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Artikel → <strong>Grundpreise</strong>: alle Vater- und Einzelartikel mit Inhalt, Einheit, Bezugsmenge und „Grundpreis anzeigen“ – und daneben, <strong>wie es der Shop zeigt</strong> (z. B. „79,50 € / kg · enthält 0,1 kg“).</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Filter: Kanal (z. B. nur sockenwolle-online), Artikeltyp, Suche. Standard: <strong>nur Problemfälle</strong> – Inhalt fehlt, „100 kg – wohl g?“, Garn ohne Grundpreis, Kinder weichen vom Vater ab.</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Werte direkt in der Zeile ändern – oder Zeilen markieren und oben <strong>„Für markierte setzen“</strong> bzw. die Schnellknöpfe <strong>Garn 50 g / 100 g / 150 g</strong> oder „kein Grundpreis“ (Nadeln, Bücher).</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div><strong>Änderungen speichern</strong>: Die Angaben gehen an alle Kinder (wie beim Speichern eines Vaters), der Shop-Abgleich überträgt sie. „Markierte an Kinder vererben“ gibt die Vater-Angaben ohne Änderung weiter.</div></div>
            <div class="ba-hint">💡 Garn mit Einheit g zeigt der Shop immer je 1 kg (Preisauszeichnungsgesetz) – die Bezugsmenge ist dabei egal.</div>

            <h3 id="artikel-gpsr-texte">GPSR-Texte bereinigen <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Artikel → <strong>GPSR-Texte</strong>: Aus JTL stehen bei vielen Artikeln (KnitPro, TOPP, Addi, ProLana …) die Herstellerangaben „Kontaktinformation / Verantwortliche Person gem. Art. 19 EU GPSR“ in der Beschreibung. Im Shop stand das doppelt – die Pflichtangaben zeigt der Shop ohnehin im Reiter <strong>Produktsicherheit</strong> aus den Hersteller-Stammdaten.</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Seite öffnen: Sie zeigt, wie viele Artikel betroffen sind, nach Hersteller, und ob danach eigener Text bleibt. Es wird noch nichts geändert.</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Steht oben ein blaues <strong>!</strong> „Adresse fehlt“: zuerst unter Artikel → Hersteller die Adresse nachtragen.</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div><strong>„GPSR-Texte bei … Artikeln entfernen“</strong>: schneidet ab der ersten GPSR-Überschrift ab (Väter und Kinder, Lang- und Kurzbeschreibung) und merkt die Artikel für den Shop-Abgleich vor.</div></div>
            <div class="ba-hint">💡 Die alten Texte werden vorher in <code>erp/storage/gpsr_sicherung/</code> gesichert (JSON mit Artikelnummer und altem Text).</div>

            <!-- LAGER -->
            <h3 id="artikel-schilder">Konfigurator: Schild-Bausteine &amp; fertige Schilder <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p><strong>Artikel → Preisschilder → Schild-Bausteine:</strong> Jeder Wert der Schild-Layouts (Durchmesser, Farben, Hintergrund …) bekommt hier <strong>einmal für alle Layouts</strong> ein <strong>Kürzel</strong> und optional ein <strong>Rohmaterial</strong> (Artikelnummer des Lagerartikels, z.B. Filzplatte rot). Die Ampel zeigt den Materialbestand.</p>
            <p>Häkchen <strong>nur intern</strong>: Der Wert kommt nicht in den Shop, ist aber beim Anlegen fertiger Schilder und an der Kasse wählbar (z.B. „Sonderlackierung“ mit +5 € Aufpreis im Layout).</p>
            <p>Häkchen <strong>Text</strong> + <strong>max.</strong> (Personalisierung): Wählt der Kunde diesen Wert, muss er einen Text eingeben (höchstens so viele Zeichen, leer = 30). Personalisierbare Designs: Achse „Personalisierung“ <strong>nur bei diesen Layouts</strong> anlegen, mit genau <strong>einem</strong> Wert, den das Design vorgibt („Metallfeld“ oder „Name aufgeklebt“, z.B. +10 €). Eine Achse mit nur einem Wert ist im Shop und an der Kasse automatisch vorgewählt — der Text ist damit Pflicht. Der Text kommt mit der Bestellung ins ERP (Auftrag, Pickliste, Rechnung); an der Kasse gibt es dasselbe Textfeld.</p>
            <div class="ba-hint">💡 Rohmaterial mit Bestand 0: Im Shop ist der Wert ausgegraut („derzeit nicht verfügbar“) und kann nicht bestellt werden, an der Kasse erscheint nur ein Hinweis „Material leer“. Sobald wieder Material eingebucht ist, gibt der nächste Sync den Wert frei.</div>
            <p><strong>Fertiges Schild anlegen:</strong> Im Layout-Artikel (Reiter Varianten, Karte Konfigurator) → „Fertiges Schild anlegen / einbuchen“. Werte des gebauten Schilds wählen, Menge und Lager, beim ersten Mal die Kategorie (z.B. „Fertige Schilder“, wird gemerkt).</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Die Artikelnummer entsteht aus Layout-Nummer + Kürzeln, z.B. <code>ID-W01-20-2F-BL-WS-FI-TU</code> (höchstens 30 Zeichen).</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Gibt es die Kombination schon, wird <strong>nur eingebucht</strong> (und der Artikel wieder aktiviert) — kein doppelter Artikel.</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Ein neuer Artikel übernimmt Hersteller, Gruppe, Steuer und Shop-Kanäle vom Layout; Preis = Konfigurator-Preis. Foto des fertigen Schilds danach im Artikel hochladen.</div></div>
            <div class="ba-hint">💡 <strong>Sonder-Eintrag:</strong> Jede Auswahl hat zusätzlich „Sonder … (Freitext)“ — z.B. Sonderfarbe Moosgummi, Filz, Lack, Sondergröße oder Holzdicke. Text, Kürzel (leer = S) und Aufpreis eintragen. Der Text steht im Namen, auf Kuvert-Etikett und Preisschild. Ein Sonderschild wird <strong>immer als eigener Artikel</strong> angelegt (Nummer bei Bedarf mit -2, -3 …).</div>
            <div class="ba-hint">💡 <strong>Personalisiert:</strong> Hat das Layout einen Wert mit Texteingabe (z.B. „Metallschild“), erscheint ein Textfeld (Pflicht). Gleicher Text bei gleicher Kombination = derselbe Artikel (nur einbuchen), anderer Text = neuer Artikel.</div>
            <p><strong>Kuvert-Etikett drucken:</strong> A4-Blatt mit 2 Etiketten (je 210 × 148 mm) für Kuvert, Tüte oder Karton. Links das Bild, rechts Name, Größe, Aufbau, Preis und die <strong>Artikelnummer als Strichcode</strong>. Die Kasse findet das Schild über diesen Strichcode, ein EAN ist nicht nötig.</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div><strong>Ein Schild:</strong> nach dem Anlegen in der grünen Meldung „🖨 Kuvert-Etikett drucken“, bei „Fertige Schilder aus diesem Layout“ das 🖨 je Zeile oder im fertigen Schild oben „🖨 Kuvert-Etikett“.</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div><strong>Mehrere auf einmal:</strong> Artikelliste → links Kategorie „Fertige Schilder“ → Häkchen bei den gewünschten Schildern (Häkchen in der Kopfzeile = alle) → Aktion „🖨 Kuvert-Etiketten drucken“ → Ausführen.</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Im Fenster <strong>Oben</strong> (neues Blatt) oder <strong>Unten</strong> (obere Hälfte schon verbraucht) wählen, Schnittlinie ja/nein (wird gemerkt) → Drucken. Das PDF öffnet in einem neuen Tab.</div></div>
            <div class="ba-hint">💡 Gedruckt wird der Standardpreis (kein Aktionspreis). Hat das Schild kein eigenes Foto, kommt das Foto des Layouts. Vater-Artikel und Layouts selbst werden übersprungen. Tippt der Scanner „ß“ statt „-“, gleicht die Kasse das automatisch aus.</div>
            <p><strong>Optionen auf andere Layouts übertragen:</strong> Im fertig gepflegten Layout (Karte Konfigurator) → „Optionen auf andere Layouts übertragen“ → Ziel-Layouts anhaken → <strong>Probelauf</strong> → „Jetzt übertragen“. Die Ziele bekommen dieselben Achsen, Werte, Reihenfolge, Aufpreise und Bedingungen; gleichnamige Werte werden aktualisiert, überzählige entfernt. Der Grundpreis je Layout bleibt. Werte, die schon in Aufträgen stehen, bleiben erhalten und werden gemeldet.</p>
            <div class="ba-hint">💡 Ein Wert ohne Kürzel fällt aus der Nummer (z.B. Glitzer „nein, Danke“) — aber nur, wenn er in seiner Achse der einzige ohne Kürzel ist. Sonst meldet die Vorschau, welches Kürzel fehlt.</div>

            <h3 id="artikel-preisschilder">Preisschilder drucken <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p><strong>Messe-Schild</strong> (8 pro A4, je 95 × 60 mm, wie die alte Vorlage): Name, Hersteller, Zusammensetzung, Gewicht/Lauflänge, Nadelstärke, Preis und Grundpreis. Eines je <strong>Garnqualität</strong>, Farben werden zu ihrem Vater zusammengefasst. Die Texte kommen aus den <a href="#artikel-merkmale">Merkmalen</a>.</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div><strong>Messe:</strong> Kasse → Messe vorbereiten → bei der Messe auf „🏷 Preisschilder“ (alle zugebuchten Qualitäten sind angehakt). <strong>Beliebige Artikel:</strong> Artikelliste → Häkchen → Aktion „🏷 Preisschilder drucken“ → Ausführen.</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Häkchen prüfen. „Zuletzt gedruckt“ zeigt Datum und Preis des letzten Drucks, „Preis geändert“ heißt nachdrucken.</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div><strong>Start bei Feld</strong> 1–8 (1 2 / 3 4 / 5 6 / 7 8 von oben links) für angefangene Blätter, optional <strong>Messepreis</strong> (% billiger, wird mit „statt“ gedruckt) und <strong>QR</strong> „Farbe nicht da? Online bestellen“ zu einem Shop, Schnittlinien an/aus → <strong>🖨 Drucken</strong>.</div></div>
            <div class="ba-hint">💡 Grundpreis bei Garn immer <strong>je kg</strong> (gesetzliche Bezugsmenge), wie im Shop. Unterschiedliche Farbpreise → „ab“. Laufende Aktionen erscheinen mit „statt“. Jeder Druck wird gemerkt (Datum, Preis, Texte, Badges).</div>
            <p><strong>Schilder veraltet</strong> (Artikel → Preisschilder → 🔁 Veraltete Schilder, Hinweis auch am Dashboard): gedruckte Laden-Schilder, deren Preis, Aktion, Grundpreis, Texte oder Badges sich geändert haben oder deren Artikel inaktiv ist, mit Grund (z.B. „Preis 3,20 → 3,75 · weg: NEU“). Haken → <strong>Ausgewählte nachdrucken</strong>, oder <strong>ist erledigt</strong> ohne Druck. Messe-Schilder sind ausgeblendet („auch Messe-Schilder zeigen“).</p>            <p><strong>Laden-Schild</strong> (8 pro A4, je 95 × 68 mm): oben auf <strong>🏪 Laden-Schild</strong> umschalten, die Auswahl bleibt. Streifen und Name in der <strong>Hausfarbe</strong> (MeaLana-Blau, Sockenwolle-Weinrot, bio-wolle-Grün, grau), dazu Zusammensetzung, Lauflänge, Nadel in mm, Maschenprobe, <strong>Pflegesymbole</strong> (Merkmal „Pflege“) und optional <strong>mit Bild</strong>.</p>
            <p><strong>Weitere Vorlagen</strong> (oben auf der Druckseite umschalten):</p>
            <table class="ba-table">
                <tr><th>Vorlage</th><th>Format</th><th>Besonderheit</th></tr>
                <tr><td>⛺ Tischaufsteller</td><td>A4 quer, 2 Stück</td><td>In der Mitte falten, steht als Zelt; beide Seiten gleich. Großer QR „Alle x Farben ansehen &amp; bestellen“</td></tr>
                <tr><td>📏 IVAR-Streifen</td><td>40 × 150 mm, 5 pro A4</td><td>Für die Seite der IVAR-Regale; Preis und QR unten</td></tr>
                <tr><td>🔖 Anhänger</td><td>50 × 90 mm, 12 pro A4</td><td>Loch zum Anbinden, Strichcode der Artikelnummer; fertige Schilder mit Größe und Aufbau</td></tr>
            </table>
            <p><strong>Anhänger ohne Artikel</strong> (Babsis Strickstücke): Druckseite → „✂ Anhänger ohne Artikel“ → „+ Neuer Anhänger“ (Kopfzeile, Name, Material, Größe, Zusatz, Preis, Badge, Pflegesymbole) → Speichern. Zum Drucken anhaken, Anzahl wählen → „Angehakte drucken“. Verkaufte Stücke ausblenden.</p>
            <h4>Kassen-Liste, Preisliste, Mini-Anhänger</h4>
            <p>Für Kleinkram ohne eigene EAN (Fachmieter, Indra-Anhänger): Artikel → Preisschilder → <strong>🧾 Kassen-Liste</strong>, oder in der Artikelliste anhaken → Aktion <strong>🧾 Kassen-Liste drucken</strong> (Väter bringen alle Varianten mit). Anders als bei den Preisschildern steht hier <strong>jede Variante einzeln</strong> mit eigener Nummer. Filter: Partner (Fachmieter), Hersteller, Kategorie (mit Unterkategorien); <strong>nur lagernde</strong> ist vorab angehakt. Preis = Standardpreis (die Kasse nimmt beim Scannen ohnehin einen Aktionspreis), Barcode = EAN, sonst die Artikelnummer (Code 128). Neben <strong>Alle</strong>/<strong>Keine</strong> hat jede Kategoriezeile ein eigenes Häkchen, das alle Artikel dieser Kategorie an- oder abwählt.</p>
            <table class="ba-table">
                <tr><th>Vorlage</th><th>Format</th><th>Wofür</th></tr>
                <tr><td>🧾 Kassen-Liste</td><td>A4, ca. 12 Zeilen</td><td>Neben die Kasse legen: Bild, Name, Artikelnummer, Preis, Barcode zum Scannen</td></tr>
                <tr><td>📄 Preisliste</td><td>A4, ca. 25 Zeilen (ohne Bild ca. 40)</td><td>Normale Preisliste ohne Barcode</td></tr>
                <tr><td>🔖 Mini-Anhänger</td><td>60 × 30 mm, 27 pro A4</td><td>Loch links, Kategorie klein, Kurzname, Preis, Barcode mit Nummer</td></tr>
            </table>
            <p>Bei den <strong>Mini-Anhängern</strong> erscheinen in der Liste die Spalten <strong>Kurzname</strong> und <strong>Anzahl</strong> (vorbelegt mit dem Bestand, 0 = keiner) sowie „Start bei Feld“ und Schnittlinien. Der Kurzname (max. 40 Zeichen, z.B. „Wollsüchtig - dunkelbr.“) wird beim Drucken je Artikel gespeichert. Leer = automatisch: Text in „…“ plus Zusatz nach dem Strich (grau als Vorschlag im Feld).</p>
            <table class="ba-table">
                <tr><th>Badge</th><th>Wann</th></tr>
                <tr><td>AKTION −x %</td><td>Aktion oder SALE läuft (mit „statt“ und „Aktion bis …“)</td></tr>
                <tr><td>AUSLAUF</td><td>Auslaufartikel (beim Vater: alle aktiven Farben)</td></tr>
                <tr><td>LETZTE CHANCE</td><td>Auslauf und höchstens 3 Stück im eigenen Lager (ohne Messe)</td></tr>
                <tr><td>NEU</td><td>jünger als 60 Tage (nicht bei Auslauf)</td></tr>
                <tr><td>HANDGEFÄRBT / BIO / GOTS</td><td>Merkmal „Auszeichnung“ am Artikel</td></tr>
            </table>
            <div class="ba-hint">💡 Die Spalte <strong>Badges</strong> in der Auswahl zeigt vorab, was gedruckt wird. „keine Pflege“ = Pflegesymbole fehlen noch.</div>            <h2 id="lager">Lager <span class="ba-badge ba-badge-fertig">Fertig</span></h2>
            <p>Das Lager-Modul verwaltet Bestände und Bewegungen. Zwei Lager: <strong>Standardlager</strong> und <strong>Lager Messe</strong>.</p>
            <p>Bestand = <strong>Ist</strong> (physisch vorhanden) − <strong>Reserviert</strong> (für offene Aufträge) = <strong>Verfügbar</strong> (kann noch verkauft werden).</p>
            <div class="ba-warn">⚠ Bestände nie direkt in der Datenbank ändern! Immer über Wareneingang oder Storno. Direkte Änderungen zerstören das Bewegungsprotokoll.</div>
            <h3 id="lager-lagerplaetze">Lagerplätze <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Lager → Lagerplätze. Kürzel aus Bereich (optional), Regal und Fach: Regal 3 / Fach 12 → <code>R3-F12</code>, Bereich K / Regal 1 / Fach 4 → <code>K-R1-F4</code>. Sortierung nach Laufweg.</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div><strong>+ Regal mit Fächern</strong> legt ein ganzes Regal an (z.B. Fach 1–20), <strong>+ Neuer Lagerplatz</strong> ein einzelnes Fach</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div><strong>🏷 Etiketten drucken</strong>: A4, 3 × 8 Etiketten (70 × 37 mm) mit QR-Code — der Code öffnet die Zählung des Fachs</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Artikeln <strong>Stammplatz</strong> (Verkaufsfach) und optional <strong>Nachfüllplatz</strong> geben: Artikel → Lager-Reiter, Massenaktion „Lagerplatz zuweisen“ in der Artikelliste oder „+ Platz“ im Wareneingang. Beim Vater gilt der Platz für alle Varianten.</div></div>
            <p>Angezeigt auf Pickliste und Packplatz (nach Laufweg sortiert) und im Wareneingang („Gehört in …“). Mehrere Chargen dürfen im selben Fach liegen. Bestand wird weiter je Lager geführt, nicht je Fach.</p>

            <h3 id="lager-lagerwert">Lagerwert <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Lager → Lagerwert (Recht „Buchhaltung anzeigen“). Wert des Bestands zu Einkaufspreisen netto, getrennt nach <strong>eigenen Lagern</strong> und <strong>bei Händlern</strong>. Partnerware zählt nie mit.</p>
            <p>EK-Reihenfolge: letzter Wareneingang → Standardlieferant → günstigster Lieferant → Vater-/Originalartikel → sonst 0 €.</p>
            <div class="ba-hint">💡 Kachel „Artikel ohne EK“ → Link zur Artikelliste mit Filter „Kein EK (mit Bestand)“ zum Nachpflegen.</div>
            <p>Automatisch festgehalten am <strong>Monatsende</strong> (Cronjob <code>cron/lagerwert.php</code>) sowie bei <strong>Start und Abschluss jeder Inventur</strong>. Je Stichtag gibt es eine CSV mit der bewerteten Bestandsliste.</p>

            <h3 id="lager-jtl-abgleich">JTL-Abgleich (Parallelbetrieb) <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Solange der MeaLana-Shop und der Laden noch in JTL buchen und SOW im ERP, werden die Bestände mindestens einmal täglich abgeglichen: Lager → JTL-Abgleich. <strong>Immer zuerst Schritt 1, dann Schritt 2.</strong></p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div><strong>ERP → JTL:</strong> „Export erstellen“, Datei herunterladen, in der JTL-Ameise unter Artikel → Preise/Bestände (QuickSync) einspielen (Semikolon, windows-1252, „Eigenen Lagerbestand aktualisieren“ = „Neuen und alten Lagerbestand addieren“). Danach „In JTL eingespielt“ klicken.</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div><strong>JTL → ERP:</strong> In JTL den eigenen Export „Lagerabgleich_ERP“ ausführen (alle Artikel, auch mit Bestand 0), hochladen, Vorschau prüfen, „Abgleich buchen“. Abweichungen werden als Lagerbewegung „Korrektur durch JTL-Lagerstandsabgleich“ gebucht.</div></div>
            <p>Schritt 2 ist gesperrt, solange es ERP-Änderungen gibt, die noch nicht exportiert und bestätigt sind. Was zwischen Export und Import im ERP verkauft wird, geht nicht verloren: Es kommt mit dem nächsten Export nach JTL. Verkäufe ohne Charge werden in der Exportdatei von der ältesten Charge abgezogen.</p>
            <div class="ba-hint">💡 Beim allerersten Mal (Erstabgleich) gibt es keinen Schritt 1: Die JTL-Datei setzt den Startbestand. Artikel, die es nur im ERP gibt (z.B. indra-design), bleiben immer unberührt. Würde ein Abgleich mehr als 10 % der Artikel mit Bestand auf 0 setzen, muss man die Vollständigkeit der Datei ausdrücklich bestätigen.</div>
            <div class="ba-hint">💡 Inventur im ERP geht auch im Parallelbetrieb: direkt vorher einen Abgleich machen; die Inventur-Differenzen gehen mit dem nächsten Export nach JTL.</div>

            <h3 id="lager-korrektur">Bestand korrigieren <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Artikel → Reiter Lager → <strong>„± Bestand korrigieren“</strong>: Lager (und Charge) wählen, <strong>neuen Bestand</strong> eintragen (die Differenz wird angezeigt), <strong>Grund</strong> wählen (Fehlbuchung, Schwund, Bruch, Eigenverbrauch, Gefunden, Sonstiges mit Notiz) → buchen. Steht im Bewegungsprotokoll als „Korrektur“ mit vorher → nachher und Grund, der Shop-Bestand zieht nach. Für einzelne Fehler statt einer Inventur. Recht: wer Inventur anlegen darf.</p>
            <h3 id="lager-wareneingang">Wareneingang <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Lager → Wareneingang ohne Bestellung</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Artikel suchen oder EAN scannen</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Menge, EK-Preis, Lager und optional Charge eingeben</div></div>
            <div class="ba-step"><div class="ba-step-nr">4</div><div>Optional: Lieferschein-Nr. des Lieferanten eintragen</div></div>
            <div class="ba-step"><div class="ba-step-nr">5</div><div>→ Einbuchen</div></div>
            <div class="ba-hint">💡 War ein Auslaufartikel auf Bestand 0 und bekommt jetzt Ware? Das System reaktiviert ihn automatisch.</div>

            <!-- PACKPLATZ -->
            <h2 id="packplatz">Packplatz <span class="ba-badge ba-badge-fertig">Fertig</span></h2>
            <p>Eigene Oberfläche, optimiert für Touchscreen und Barcode-Scanner. Dunkles Design.</p>
            <p>Adresse: <strong>http://localhost<?= BASE_PATH ?>/packplatz/</strong></p>
            <p>Hauptmenü: Warenausgang (fertig) · Wareneingang (fertig) · Intern (fertig) · Retoure (fertig) · Rücklagerungen (fertig)</p>

            <h3 id="packplatz-scan">Artikel scannen <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Packplatz → Warenausgang</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Auftrag wählen: Pickliste scannen/anklicken <em>oder</em> Auftragsnummer direkt eingeben</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Jeden Artikel scannen — Zeile wird <span style="color:#22c55e;font-weight:600">grün</span> wenn Menge vollständig, <span style="color:#ef4444;font-weight:600">rot</span> wenn zu viel</div></div>
            <div class="ba-hint">💡 Vorwahl: Zahl eingeben und dann einmal scannen → bucht mehrere auf einmal. Bild des Artikels erscheint rechts.</div>
            <div class="ba-hint">💡 Artikel ohne EAN? Doppelklick auf die EAN-Zelle (oder "⚠ Kein EAN — nachtragen") öffnet ein Eingabefeld direkt auf dem Scan-Bildschirm — speichert sofort und kann direkt weitergescannt werden.</div>

            <h3 id="packplatz-versenden">Versenden <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <div class="ba-step"><div class="ba-step-nr">4</div><div>Wenn alle Zeilen grün: Button <strong>Verpacken</strong> wird aktiv</div></div>
            <div class="ba-step"><div class="ba-step-nr">5</div><div>Overlay: <strong>Gewicht</strong> prüfen/korrigieren (aus Artikelgewichten vorausgefüllt)</div></div>
            <div class="ba-step"><div class="ba-step-nr">6</div><div><strong>Trackingnummer</strong> vom aufgedruckten Label abscannen</div></div>
            <div class="ba-step"><div class="ba-step-nr">7</div><div>→ Abschließen: Status wird auf "versendet" gesetzt, Versandmail (mit Lieferschein) an den Kunden, <strong>(Teil-)Rechnung</strong> über genau diese Lieferung wird automatisch erstellt und per eigener Mail geschickt</div></div>
            <p>Für <strong>Teillieferung</strong> (nicht alle Artikel lieferbar): Button "Teillieferung" statt "Verpacken" → gleicher Overlay-Flow. Die Teilrechnung zeigt nicht Geliefertes als „Noch ausständig“.</p>
            <div class="ba-hint">💡 Kunde ohne E-Mail-Adresse: nach dem Abschließen erscheint <strong>🖨 Rechnung drucken</strong> — ausdrucken und ins Paket legen. Schon an der Kasse bezahlte Ware kommt nicht nochmal auf die Rechnung.</div>
            <div class="ba-hint">💡 <strong>Restbetrag offen</strong> (z.B. nach Umstellung Abholung → Versand): rechts sichtbar, beim Verpacken kommt „Wirklich versenden?“ — Abbrechen lässt den Auftrag bis zur Zahlung liegen.</div>

            <h3 id="packplatz-rueck">Rücklagerungen <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Nach einer Kassen-Retoure (bar oder als Gutschein, zu einem Auftrag oder als Freitext-Retour) oder einer ERP-Rechnungskorrektur mit <strong>"Ware zur Prüfung an den Packplatz"</strong> ist nur das Geld erledigt — die Ware ist noch nicht im Lagerbestand. Bei Gutschriften sind Charge und Lager aus dem ursprünglichen Verkauf vorbefüllt (eine Zeile pro verkaufter Charge).</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Packplatz → <strong>Rücklagerungen</strong> (Badge zeigt Anzahl offener Einträge)</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Zeile suchen → <strong>Einbuchen</strong></div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Ziel-Lager + <strong>Zustand</strong> wählen (siehe Tabelle)</div></div>
            <div class="ba-step"><div class="ba-step-nr">4</div><div>Bei chargenpflichtigen Artikeln: Charge prüfen/eintragen (Pflicht, außer bei "Defekt")</div></div>
            <table class="ba-table">
                <tr><th>Zustand</th><th>Wohin wird gebucht</th></tr>
                <tr><td><strong>Neu</strong></td><td>Originalartikel</td></tr>
                <tr><td><strong>Retour / Gebraucht / Beschädigt</strong></td><td>Zustandsartikel mit Anhang (<code>D-101071-RET</code>, <code>-GEB</code>, <code>-BSC</code>) — wird bei Bedarf automatisch angelegt, <strong>zählt nie für den Onlineshop</strong>. Zu finden über Artikelliste → Status / Qualität → Zustand (B-Ware).</td></tr>
                <tr><td><strong>Defekt</strong></td><td>nicht in den Bestand — wird als Retoure-Eingang und sofort als <strong>Schwund</strong> ausgebucht, steht also in der Lagerverfolgung (Bewegungslog) des Artikels</td></tr>
            </table>
            <p><strong>Welche Aufträge?</strong> Online-/manuelle Aufträge, auch an der Kasse bezahlte Abholungen (Rechnungskorrektur bezieht sich dann auf den Kassenbon, Rückzahlung über „Rückerstattung buchen“ oder bar an der Kasse). Reine Kassenverkäufe (K1-…) nur an der Kasse.</p>
            <p><strong>Retoure (Rücksendung per Post):</strong> Packplatz → Retoure → pro Position Menge · Charge · Zustand (Charge aus dem Verkauf vorbefüllt, <strong>＋ Charge</strong> für mehrere Chargen/Zustände). Möglich ist nur die Menge, die noch nicht zurückgekommen bzw. gutgeschrieben ist — schützt vor Doppelbuchung mit der Kasse.</p>

            <!-- EINKAUF -->
            <h2 id="einkauf">Einkauf & Bestellungen <span class="ba-badge ba-badge-fertig">Fertig</span></h2>
            <p>Hier werden Bestellungen bei Lieferanten verwaltet (Einkauf = wir bestellen bei Lieferanten, nicht: Kunden bestellen bei uns). Lieferanten selbst siehe <a href="#lieferanten">Lieferanten</a>.</p>
            <h3>Neue Bestellung anlegen</h3>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Bestellungen → Neue Bestellung → Lieferant auswählen</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Artikel + Menge + EK-Preis eintragen</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Speichern → Bestellnummer wird generiert</div></div>
            <h3>Bestellung als PDF erstellen & an Lieferant senden</h3>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Bestellung öffnen → Bereich "Bestellung an Lieferant" → <strong>PDF erstellen</strong> (öffnet automatisch zum Ansehen/Drucken)</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Nur falls per Mail nötig: <strong>Per Mail senden</strong> → Vorschau mit Empfänger/Betreff/Text prüfen/anpassen → Mail senden</div></div>
            <div class="ba-hint">💡 Kann mehrfach neu erstellt werden (z.B. nach Mengenänderung). Bei Lieferanten mit eigenem B2B-Bestellportal reicht meist das PDF ohne Mail-Versand.</div>
            <h3>Wareneingang zur Bestellung buchen</h3>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Bestellung öffnen → "Wareneingang buchen"</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Tatsächlich gelieferte Mengen + EK-Preis bestätigen</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Optional: Charge eingeben → Einbuchen</div></div>
            <p>Bei Teillieferungen: nur die gelieferten Mengen eingeben → Status "Teilweise geliefert". Beim nächsten Eingang erneut buchen.</p>

            <!-- AUFTRÄGE -->
            <h2 id="verkauf">Aufträge & Verkauf <span class="ba-badge ba-badge-fertig">Fertig</span></h2>
            <p>Jeder Auftrag hat zwei getrennte Status:</p>
            <table class="ba-table">
                <tr><th>Status</th><th>Werte</th></tr>
                <tr><td><strong>Zahlungsstatus</strong></td><td>ausstehend · bezahlt · teilbezahlt · storniert</td></tr>
                <tr><td><strong>Lieferstatus</strong></td><td>neu · in Bearbeitung · versandbereit · versendet · teilgeliefert · abgeschlossen · Retoure offen · storniert</td></tr>
            </table>

            <h3 id="abgeschlossen">Wann ist ein Auftrag „Abgeschlossen“?</h3>
            <p>Automatisch — nur wenn <strong>alles ausgeliefert</strong>, <strong>alles auf einem Beleg</strong> (Rechnung oder Kassenbon), <strong>keine Retoure offen</strong> und der <strong>Saldo aus den Belegen 0</strong> ist (Rechnungen/Bons − Korrekturen − Zahlungen). Sonst bleibt er „versendet“ bzw. „teilgeliefert“.</p>
            <p><strong>Retoure offen:</strong> Kommt Ware zurück, öffnet sich der Auftrag automatisch wieder — bis die Ware am Packplatz eingelagert und gutgeschrieben/erstattet ist. Danach schließt er sich von selbst. Ist dem Kunden nach einer Rechnungskorrektur noch Geld zurückzuzahlen, steht im Auftrag „Rückerstattung offen“ mit <strong>↩ Rückerstattung buchen</strong> (bar: an der Kasse den Auftrag laden).</p>

            <h3 id="belege">Belege: Rechnung, Teilrechnung, Bon</h3>
            <p>Jede Ware, die das Haus verlässt, steht auf <strong>genau einem</strong> Beleg — nie auf Rechnung UND Bon.</p>
            <table class="ba-table">
                <tr><th>Fall</th><th>Beleg</th></tr>
                <tr><td>Versand (auch Teillieferung)</td><td>Teilrechnung über genau diese Lieferung — automatisch am Packplatz</td></tr>
                <tr><td>An der Kasse bezahlt</td><td>Kassenbon (= Rechnung), A4 an der Abholmail</td></tr>
                <tr><td>Vorab bezahlt + abgeholt</td><td>Rechnung, an der Abholmail</td></tr>
                <tr><td>Gutschein-Bestellung (Shop)</td><td>Rechnung mit 0 %</td></tr>
                <tr><td>Retoure / Erstattung</td><td>Rechnungskorrektur bzw. Stornorechnung oder Bon mit Minus-Zeilen</td></tr>
            </table>
            <p>Teilrechnung: nur Geliefertes, darunter „Noch ausständig“ ohne Preise; Versandkosten auf der ersten Rechnung. Jede Rechnung zeigt die <strong>Zahlungen zum Auftrag</strong> und den offenen Betrag. Im Auftrag: 🖨 neben jeder Rechnung = Nachdruck mit aktueller Zahlungsinfo. „(Teil-)Rechnung erstellen“ erscheint nur, wenn es ausgelieferte, noch nicht verrechnete Ware gibt.</p>
            <div class="ba-hint">💡 Mengen, die schon auf Rechnung/Bon stehen, lassen sich beim Bearbeiten nicht mehr verringern — dafür eine Rechnungskorrektur.</div>

            <h3 id="rechnungskorrektur">Rechnungskorrektur / Stornorechnung (statt „Gutschrift“)</h3>
            <p>Eine „Gutschrift“ stellt nur der Leistungsempfänger aus — wir korrigieren mit einer <strong>Rechnungskorrektur</strong> (einzelne Positionen) oder <strong>Stornorechnung</strong> (alles Offene). Nummernkreis bleibt GS-….</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Auftrag → Dokumente → <strong>Rechnungskorrektur / Storno</strong></div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Art wählen, Positionen/Mengen angeben (nur Verrechnetes, noch nicht Korrigiertes), Grund eintragen (steht auf dem Beleg)</div></div>
            <div class="ba-hint">💡 Der Beleg nennt die Originalrechnung(en) mit Nummer und Datum; Mengen, Entgelte und Steuer stehen mit Minus. Versandkosten: bei Stornorechnung automatisch, bei Korrektur per Häkchen. Das PDF öffnet sich im neuen Tab.</div>

            <h3 id="belege-spalte">Belege-Spalte + offene Werte</h3>
            <p>In der Auftragsliste zeigt die Spalte <strong>Belege</strong> je Auftrag: AB · LS · AZ · RG · RK (Rechnungskorrektur) · Bon — farbig = vorhanden, grau = noch keiner, Zahl = mehrere. Klick öffnet das PDF (bei mehreren klappt eine Liste auf). <strong>Blaues !</strong> = ausgeliefert, aber noch kein Beleg → Rechnung erstellen.</p>
            <p>Die Kacheln <strong>Auftragsbestand · Geliefert, nicht verrechnet · Offene Rechnungen · Retoure offen</strong> stehen oben auf Buchhaltung → Zahlungs-Kontrolle und im Dashboard; Klick öffnet die gefilterte Auftragsliste. Der Auftragsbestand ist nur „erwarteter Umsatz“ — er zählt nicht für Steuer/Buchhaltung.</p>

            <h3>Auftrag manuell anlegen</h3>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Aufträge → Neuer Auftrag → Kunden suchen oder neu anlegen (Pflicht — jeder Auftrag braucht ein Kundenkonto)</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Zahlungsart und Lieferart wählen</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Artikel hinzufügen (EAN scannen oder Artikelnummer eingeben), Mengen anpassen</div></div>
            <div class="ba-step"><div class="ba-step-nr">4</div><div>Notizen eintragen → Speichern</div></div>
            <div class="ba-hint">💡 Auftragsnummer wird automatisch generiert (A-2026-00001).</div>

            <h3 id="versandart">Versandart ändern (Abholung ↔ Versand)</h3>
            <p>Auftrag → neben dem Lieferstatus <strong>⇄ Versandart ändern</strong>. Versand: Versandklasse wählen (Kosten vorgeschlagen, änderbar); Abholung: Versandkosten fallen weg.</p>
            <table class="ba-table"><tr><th></th><th>Abholung → Versand</th><th>Versand → Abholung</th></tr>
                <tr><td>Gepackte Ware</td><td>aus dem Abholfach zurück ins Lager (gleiche Charge), Auftrag „in Bearbeitung“ → normal über den Packplatz</td><td>schon Verschicktes gilt als übergeben</td></tr>
                <tr><td>Schon bezahlt</td><td><strong>teilbezahlt</strong> + Mail mit Restbetrag; Packplatz fragt „wirklich versenden?“</td><td><strong>Guthaben</strong> — Kasse zahlt bei Abholung bar oder als Gutschein aus</td></tr>
            </table>
            <div class="ba-hint">💡 Gesperrt, wenn schon ganz verschickt/abgeholt oder die Versandkosten schon auf einer Rechnung stehen (dann Rechnungskorrektur). Der Shop wird nicht automatisch umgestellt. „Abgeschlossen“/„Retoure offen“ lassen sich nicht von Hand setzen.</div>

            <h3>Zahlungseingang buchen</h3>
            <p>Auftrag öffnen → <strong>Zahlung buchen</strong> → Betrag, Datum und <strong>Zahlungsweg</strong> (Überweisung/PayPal/Nachnahme/Sonstige — steht dann in der Zahlungsinfo der Rechnung) → Zahlungsstatus wechselt auf "bezahlt" bzw. "teilbezahlt".</p>
            <div class="ba-warn">⚠ Bar- oder Kartenzahlung nicht hier buchen, sondern an der Kasse: Menü → <strong>💶 Rechnung bezahlen</strong> (RKSV-Zahlbeleg).</div>

            <h3 id="widerruf">Widerruf aus dem Shop (Widerrufsbutton) <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Seit 19.06.2026 Pflicht (EU-RL 2023/2673). Germanized setzt die Shop-Bestellung nach einem Klick auf „Vertrag widerrufen“ auf <strong>„Widerruf ausstehend“</strong>. Der Abgleich markiert den Auftrag im ERP mit <strong>„Widerruf beantragt“</strong> (Liste: <strong>WIDERRUF</strong>) und <strong>sperrt</strong> ihn für Pickliste, Packplatz und Abholung an der Kasse. Das ERP meldet dann keinen Status mehr an den Shop.</p>
            <p>Entschieden wird <strong>im ERP</strong> (keine Anmeldung im Shop nötig). Der Auftrag zeigt die widerrufenen Artikel (alle oder Teilwiderruf):</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div><strong>✓ Widerruf bestätigen</strong> — nicht versendet: Auftrag wird automatisch storniert · schon versendet: Retoure abwarten · Teilwiderruf: zuerst die Positionen über „Bearbeiten“ herausnehmen, dann bestätigen</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div><strong>Ablehnen</strong> — Grund eintragen (geht an den Kunden), der Auftrag ist wieder frei</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Die Mail an den Kunden schickt der Shop; das ERP schickt dabei keine eigene Storno-Mail</div></div>
            <p><strong>Ohne Zuordnung:</strong> Widerruft jemand ohne Kundenkonto mit falscher/fehlender Bestellnummer oder anderer E-Mail, findet der Shop keine Bestellung. Solche Anträge stehen unter <strong>Verkauf → Widerrufe</strong> (Zähler im Menü, Hinweis im Dashboard) mit Vorschlägen passender Aufträge (E-Mail, Name, Nummer). <strong>Zuordnen</strong> → Auftrag wird gesperrt, dort bestätigen/ablehnen · <strong>Ablehnen</strong> mit Grund, wenn es keine Shop-Bestellung ist. Darunter: alle Aufträge mit offener Entscheidung.</p>
            <div class="ba-hint">💡 Retouren bereits versendeter Ware gehen an der Kasse weiterhin. Germanized-Einstellungen: WooCommerce → Einstellungen → Germanized → Allgemein → Widerrufsbutton. Benötigt das Plugin NAHTLOS Connector im Shop (Entscheiden ab 1.5.0, ohne Zuordnung ab 1.6.0).</div>

            <h3 id="zahlungseingaenge">Zahlungseingänge (Kontencheck) <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Alle Aufträge, bei denen noch Geld per Bank, PayPal oder Nachnahme erwartet wird, in einer Liste — zum Einbuchen direkt neben dem Kontoauszug, ohne jeden Auftrag einzeln zu öffnen. Das Zahlungsfeld im Auftrag bleibt wie gehabt.</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Verkauf → <strong>💶 Zahlungseingänge</strong> (Zahl im Menü = offene Aufträge), Kontoauszug daneben öffnen</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Ins Suchfeld Auftrags- oder Rechnungsnummer, Namen <strong>oder den Betrag</strong> tippen (z.B. <code>47,90</code>) → <strong>Enter</strong> springt in die erste Zeile</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Betrag (= offener Betrag), Datum (= heute) und „Eingang auf“ sind vorausgefüllt → <strong>Enter</strong> bucht und springt zur nächsten Zeile</div></div>
            <div class="ba-step"><div class="ba-step-nr">4</div><div>8 Sekunden lang ist <strong>↩ Rückgängig</strong> möglich. Erst danach wird wirklich gebucht — mit Zahlungsmail und Shop-Status wie im Auftrag</div></div>
            <div class="ba-step"><div class="ba-step-nr">5</div><div>Am Ende „Heute von dir gebucht“ mit der Summe am Kontoauszug vergleichen</div></div>
            <div class="ba-hint">💡 Kleinerer Betrag = Teilzahlung, der Rest bleibt in der Liste. Größerer Betrag → Rückfrage „Überzahlung“. Auszug von gestern? Oben „Buchungsdatum vorbelegen“ ändern. Fällig = älteste Rechnung, ohne Rechnung Bestelldatum + 14 Tage. Sortierung nach Fälligkeit, Bestellung, Zahlart oder Betrag; Chips filtern nach Zahlart oder „überfällig“. Tasten: ↑ ↓ Zeile wechseln, Esc zurück zur Suche.</div>
            <div class="ba-warn">⚠ Nicht in der Liste: Kassen-Aufträge, Bar/Karte bei Abholung, PayPal-Bestellungen aus dem Shop (kommen bezahlt an), JTL-Archiv. Während der 8 Sekunden die Seite nicht schließen — sonst wird diese Zahlung nicht gebucht (der Browser warnt).</div>

            <h3 id="wartelisten">Wartelisten – „Benachrichtigen, wenn wieder verfügbar“ <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Ist ein Artikel oder eine Farbe im Shop ausverkauft, können sich Kunden unter „Nicht vorrätig“ mit ihrer E-Mail-Adresse eintragen. Gilt nur für Artikel, die wiederkommen: Auslaufartikel verschwinden bei Bestand 0 aus dem Shop, bei „Überverkauf erlaubt“ kann man ohnehin bestellen.</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Die Anmeldungen holt das ERP alle 15 Minuten aus den Shops (dort werden sie gelöscht) → Verkauf → <strong>🔔 Wartelisten</strong> (Zahl im Menü = Artikel mit Wartenden)</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div><strong>Täglich 07:00</strong> prüft das ERP, welche Artikel wieder verfügbar sind (Bestand der eigenen Lager ohne Messe, minus Reservierungen – eine schon verkaufte Lieferung zählt also nicht)</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Je E-Mail-Adresse und Shop geht <strong>eine</strong> Mail mit allen wieder lieferbaren Artikeln raus (Bild + Link). Danach steht die Anmeldung unter „Bereits benachrichtigt“</div></div>
            <div class="ba-hint">💡 Die <strong>Bestellvorschläge</strong> zeigen „🔔 x warten“ (oben in der Liste) und schlagen mindestens so viele Stück vor, wie Kunden warten. Einzelne Anmeldungen kann man unter „Anmeldungen zeigen“ mit ✕ entfernen (z. B. Kunde hat angerufen).</div>
            <div class="ba-warn">⚠ Voraussetzungen je Shop: NAHTLOS Connector ab 1.10.0 · WooCommerce → Einstellungen → Produkte → Lager: „Nicht vorrätige Artikel im Katalog ausblenden“ <strong>aus</strong> · Windows-Aufgabe <code>cron/verfuegbar_benachrichtigen.php</code> täglich 07:00.</div>

            <h3 id="mahnwesen">Mahnwesen <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Der Cronjob läuft täglich.</p>
            <table class="ba-table">
                <tr><th>Zahlungsart</th><th>Wann</th><th>Aktion</th></tr>
                <tr><td><strong>Vorkasse</strong></td><td>14 Tage nach Bestellung</td><td>Zahlungserinnerung per Mail</td></tr>
                <tr><td><strong>Vorkasse</strong></td><td>30 Tage nach Bestellung</td><td>Automatische Stornierung (Reservierungen frei)</td></tr>
                <tr><td><strong>Rechnung</strong></td><td>7 Tage nach Fälligkeit</td><td>Zahlungserinnerung per Mail (automatisch)</td></tr>
                <tr><td><strong>Rechnung</strong></td><td>14 Tage nach Erinnerung</td><td>1. Mahnung (5 €) — Vorschlag zur Freigabe</td></tr>
                <tr><td><strong>Rechnung</strong></td><td>14 Tage nach 1. Mahnung</td><td>2. Mahnung (10 €) — Vorschlag zur Freigabe</td></tr>
            </table>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Verkauf → <strong>Mahnwesen</strong> (Zahl im Menü = offene Vorschläge)</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div><strong>Freigeben</strong> → PDF + Mail an den Kunden, Gebühr wird fällig. Ohne E-Mail-Adresse: PDF ausdrucken (Verlauf → PDF)</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Kulanz: <strong>Gebühr erlassen</strong>. Nach abgelaufener 2. Mahnung steht der Auftrag unter „Manuell klären“</div></div>
            <div class="ba-hint">💡 Fälligkeit = Zahlungsbedingung von Auftrag oder Kunde (sonst 14 Tage). Tage und Gebühren: Einstellungen → System → Mahnwesen. Die Mahngebühr zählt zum offenen Betrag — erst wenn auch sie bezahlt oder erlassen ist, steht der Auftrag auf „bezahlt“.</div>
            <div class="ba-warn">⚠ Bei Rechnung gibt es nie einen automatischen Storno — die Ware ist meist schon beim Kunden.</div>

            <!-- KUNDEN -->
            <h3 id="haendler">Händler-Außenlager (Kommission) <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Ware liegt beim Händler, bleibt aber euer Bestand, bis er den Verkauf meldet. Einrichten: Kunde öffnen → <strong>🏬 Als Händler einrichten</strong>. Übersicht: Verkauf → <strong>Händler</strong> (dort auch der Standard-Händlerrabatt in % auf den Endkunden-VK; ein eigener Händlerpreis am Artikel hat Vorrang).</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div><strong>🚚 Ware liefern</strong> → Lieferschein (HL) mit Händlerpreis netto + empfohlenem VK. Der Preis gilt ab Lieferung.</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div><strong>🧾 Verkauf melden</strong> — „was verkauft wurde“ oder „was noch da ist“; Preise korrigierbar, Schwund-Spalte wird nicht verrechnet → Auftrag + Rechnung (netto + USt), erst dann Lagerabbuchung.</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div><strong>↩ Rücknahme</strong> (HR) zurück ins eigene Lager, <strong>⚠ Schwund</strong> (HS, Grund Pflicht).</div></div>
            <p>Verschiedene Lieferpreise: die älteste Lieferung wird zuerst verrechnet. Zahlung, Mahnung und Export laufen über den normalen Auftrag.</p>

            <h3 id="dropshipping">Dropshipping (Strecke) <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Der Lieferant (derzeit nur <strong>Lang Yarns</strong>) schickt direkt an den Kunden, ohne Packplatz und ohne Lagerbuchung. <strong>Nur wenn der ganze Auftrag per Strecke geht</strong>, sonst normal bestellen und gemeinsam verschicken. Nicht bei Abholung, Nachnahme oder Kassen-Aufträgen.</p>
            <p>Einrichten: Lieferant bearbeiten → Karte <strong>Dropshipping</strong> (Haken = alle Artikel, ohne Haken = nur einzeln markierte; Pauschale pro Lieferung, derzeit 11 € netto). Einzelne Artikel: Artikel → Lieferanten → ✏️ → „Dropshipping (Strecke)“. <strong>Lang:</strong> ohne Haken – der Lang-Import markiert die Garne aus der Lang-Liste, alles andere nur aus unserem Lager.</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Auftragsliste → Lieferung <strong>Dropshipping: Strecke bereit</strong> (bezahlt oder Zahlungsart Rechnung) → Auftrag öffnen → <strong>Per Dropshipping bestellen</strong></div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Im <strong>Lang-Händlerportal</strong> bestellen: Adresse + Artikel aus der Karte kopieren (⧉). Als E-Mail <strong>unsere</strong> Adresse angeben, dann kommt die Versandmail zu uns.</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Versandmail von Lang da → Filter <strong>Dropshipping: bestellt, Tracking offen</strong> → Auftrag → Tracking eintragen → <strong>Versendet + Tracking</strong>. Rechnung + Versandmail gehen an den Kunden.</div></div>
            <div class="ba-hint">💡 Lang kann nicht liefern → in der Karte <strong>Dropship-Bestellung stornieren</strong>, dann läuft der Auftrag normal über den Packplatz. Lang-Rechnung (IGL, 10 Tage netto) = EK + Pauschale, in der Strecke-Bestellung unter Einkauf erfassen. Retouren kommen zu uns (normaler Ablauf). In der Pickliste zeigt das Badge <strong>Strecke möglich</strong> nur einen Hinweis: lagernde Ware normal packen, Exoten über das Badge im Auftrag bestellen.</div>

            <h2 id="kunden">Kunden <span class="ba-badge ba-badge-fertig">Fertig</span></h2>
            <p>Privat- und Geschäftskunden verwalten. Datenschutz-sensible Felder sind AES-256-verschlüsselt gespeichert (DSGVO-konform).</p>
            <p><strong>Neuen Kunden anlegen:</strong> Kunden → Neuer Kunde → Typ wählen (Privat / B2B) → Felder ausfüllen → Speichern.</p>
            <div class="ba-hint">💡 Wichtig: E-Mail-Adresse eintragen — sie wird für Auftragsbestätigungen und Mahnungen benötigt.</div>
            <p>Shop-Kunden aus WooCommerce werden automatisch importiert und per E-Mail-Adresse mit bestehenden Kunden verknüpft.</p>
            <h3 id="kunden-jtl-import">JTL-Import Kunden + Aufträge</h3>
            <p>Kunden → <strong>⬇ JTL-Import</strong> (vorher Datenbank-Sicherung): erst den <strong>Kundendaten-Export</strong>, dann den <strong>Auftrags-Export</strong> aus JTL hochladen, jeweils <strong>🔍 Probelauf</strong> → <strong>⬇ Import starten</strong>. Beliebig oft wiederholbar – schon Importiertes wird übersprungen, Kunden mit gleicher E-Mail werden nur verknüpft. Aufträge kommen als <em>Archiv</em> mit den Preisen von damals, fehlende Artikel als inaktiver Platzhalter <code>JTL-…</code>.</p>
            <p><strong>Zahlung:</strong> Aufträge ohne Zahlungseingang in JTL, die <strong>älter als 1 Jahr</strong> sind, gelten als bezahlt. <strong>Jüngere</strong> stehen in der <strong>Prüfliste</strong>: alle als erledigt angehakt – nur die wirklich offenen abhaken und speichern.</p>
            <div class="ba-hint">💡 Auch der 90-MB-Voll-Export geht: die Datei wird in Stücken hochgeladen und abschnittsweise verarbeitet. Bei einem Abbruch Seite neu laden und „fortsetzen“. Nach dem Import wird die Datei gelöscht.</div>
            <p><strong>DSGVO-Löschung:</strong> Kunden-Detail → "Kunden löschen (DSGVO)" — persönliche Daten werden kryptografisch gelöscht, Bestellhistorie bleibt anonymisiert erhalten.</p>

            <!-- PARTNER -->
            <h3 id="kunden-newsletter">Newsletter-Empfänger <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Kunden → <strong>📧 Newsletter</strong>: Empfänger je Shop, Status bestätigt / wartet auf Bestätigung / abgemeldet, <strong>Nachweis</strong> (Zeitpunkt + IP jeder An-/Abmeldung), Abmelden von Hand. <strong>⤓ Import aus JTL-Shop</strong>: fertige Abfrage für phpMyAdmin, CSV mit Kopfzeile exportieren, Probelauf, importieren — bestätigte Abonnenten mit Opt-in-Nachweis, Blacklist wird „abgemeldet“. CSV danach löschen.</p>
            <p><strong>🧩 Anmeldeformular:</strong> fertiger Shortcode für WooCommerce (Connector ab 1.8.0) bzw. HTML für JTL. Anmeldung → Bestätigungs-Mail vom Shop-Postfach (binnen ~15 Min.) → Klick = bestätigt. <strong>➕ Empfänger eintragen</strong> (z.B. im Laden) schickt die Bestätigungs-Mail sofort. Website + Hausfarbe je Shop unter Einstellungen → Kanäle. Voraussetzung: Belegseite eingerichtet (Einstellungen → System → Paperless).</p>
            <p><strong>✉️ Newsletter verfassen:</strong> Shop wählen → ➕ Neuer Newsletter. Bausteine Kopfbild, Text, Bild, Artikel, Knopf, Aktion/Gutschein, Trenner — mit ↑ ↓ verschieben. Artikel suchen: Bild, aktueller Preis und Link kommen automatisch. Im Text <code>{vorname}</code>, <code>**fett**</code>, Leerzeile = Absatz. Logo, Hausfarbe und Adresse kommen vom Shop. <strong>💾 Speichern + Vorschau</strong> zeigt die fertige Mail, <strong>✉ Testmail</strong> schickt sie mit „[TEST]“ an dich. Kopieren für den nächsten Newsletter; Verschicktes ist gesperrt.</p>
            <p><strong>🚀 Versand starten</strong> (erst nach Testmail): Mails gehen nach und nach raus, höchstens 100 pro Stunde je Postfach (Cron „Newsletter-Versand“ alle 5 Min., Mailversand muss an sein). Abgemeldete werden übersprungen, jede Mail hat Abmeldelink + Ein-Klick-Abmeldung. Bilder und Links laufen über die Belegseite; Klicks werden nur als Summe je Link gezählt. Oben im Editor: Fortschritt, Klicks, ⏸ Anhalten / ▶ Fortsetzen, Versand beenden.</p>
            <p><strong>🎯 Zielgruppen</strong> (vorbereitet, Häkchen in der Newsletter-Liste schaltet sie ein): Karte „Empfänger“ im Editor — nur Kunden / Nicht-Kunden, Land, Kundengruppe, angemeldet seit, gekauft aus Kategorie / von Hersteller in den letzten N Monaten, letzter Kauf innerhalb / länger her (Schläfer). „Empfänger zählen“ zeigt X von Y. Ohne Auswahl: alle bestätigten Empfänger.</p>

            <h2 id="partner">Partner & Mietfächer <span class="ba-badge ba-badge-fertig">Fertig</span></h2>
            <table class="ba-table">
                <tr><th>Verkaufsart</th><th>Was ist das?</th></tr>
                <tr><td><strong>Fremdrechnung</strong></td><td>Verkauf im Namen und auf Rechnung des Partners — nie unser Umsatz, keine RKSV, keine Provision. Partner bekommt Aufstellung + Zahlungsaviso, keine Rechnung.</td></tr>
                <tr><td><strong>Kommission</strong></td><td>Unser Umsatz (normal RKSV). Partner stellt uns Rechnung zum EK (= netto − Provision), Buchung wie normaler Einkauf.</td></tr>
                <tr><td><strong>Spende</strong></td><td>Durchlauf (z.B. Yarnpride), eigene Kassenlade, Liste bei der Übergabe</td></tr>
            </table>
            <p>Jeder Partner hat genau eine Verkaufsart. Ein <strong>Mietfach</strong> ist zusätzlich bei jeder Verkaufsart möglich — die Fachmiete ist immer eine eigene Rechnung, nie verrechnet. Im Partner-Formular: Adresse (steht am Bon), bei Kommission Provision % (netto) + Lieferant, bei Kleinunternehmern optional ein eigener Bon-Text.</p>
            <p><strong>Fach vermieten:</strong> Partner → Mietfächer → <strong>Vermieten</strong> → Partner, Miete/Monat netto, <strong>Mietbeginn immer Monatserster</strong>. <strong>Kündigen</strong> immer zum Monatsletzten (ein schon verrechneter Monat nicht mehr). Vertragshistorie bleibt erhalten.</p>
            <p><strong>Fachmiete verrechnen:</strong> normale Rechnung an den Partner, nie mit Verkäufen verrechnet, monatlich im Voraus — ab 2 Tage vor Monatsende für den Folgemonat. Karte <strong>Fachmiete verrechnen</strong> auf der Mietfächer-Seite → <strong>Jetzt verrechnen</strong> (läuft zusätzlich täglich per <code>cron/fachmiete.php</code>). Je Partner und Monat eine Rechnung (eigener Nummernkreis MR-), eine Zeile pro Fach, Konto 4800. Standard-Mietpreis am Fach ist netto; „Fach aktiv“ abhaken sperrt nur neue Vermietungen, ein laufender Vertrag wird weiter verrechnet. Kunde wird beim ersten Mal aus den Partnerdaten angelegt (Adresse nötig). Danach wie jeder Auftrag: Zahlung buchen, Kasse „Rechnung bezahlen“, Mahnwesen.</p>

            <h3 id="partner-lager">Partner-Lager und Partnerware <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Partner → Name anklicken → <strong>Partner-Lager anlegen</strong>. Die gemieteten Fächer werden Lagerplätze im Lager des Partners; neue Mietverträge kommen automatisch dazu.</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Reiter <strong>Artikel</strong>: Partner-Artikel anlegen — Nummer immer <code>XP</code> + Partner-ID (z.B. <code>XP01-SEIFE-LAV</code>, leer = automatisch <code>XP01-0001</code>), Preis, MwSt, EAN, Fach. Nicht in der normalen Artikelliste, nie im Onlineshop. Partnerware nie über die normale Artikelanlage anlegen (Gruppe „Partnerware“ wird dort abgelehnt). Beim <strong>Ware übernehmen</strong> geht's auch direkt mit <strong>+ Neuer Artikel</strong>.</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Reiter <strong>Bestand</strong> → <strong>📥 Ware übernehmen</strong> (Mengen eintragen, oder EAN scannen / Nummer bzw. Name tippen — Liste filtert, Enter = +1) → Übernahmeschein (US-Nr.) zum Unterschreiben. <strong>📤 Rückgabe</strong> → Rückgabeschein (RS-Nr.).</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Die <strong>Kasse</strong> bucht Partner-Artikel automatisch aus dem Partner-Lager ab (Storno zurück dorthin).</div></div>
            <p id="mietfach-import"><strong>Artikel aus dem NAHTLOS des Partners übernehmen</strong> (wenn der Partner selbst NAHTLOS verwendet): Der Partner exportiert in seiner Artikelliste mit <strong>„📦 Für Mietfach exportieren“</strong>. Hier Reiter <strong>Artikel</strong> → <strong>📥 Aus NAHTLOS-Datei übernehmen</strong> → Datei → <strong>Vorschau</strong> (neu / geändert / unverändert / ohne Preis) → Fach für neue Artikel → <strong>Übernehmen</strong>. Danach wie immer <strong>📥 Ware übernehmen</strong> – der Import bringt keinen Bestand. Varianten werden einzelne Partnerartikel. Inhalt und Grundpreis (z. B. „250 g · Grundpreis je 100 g“) kommen wie beim Partner eingestellt mit.</p>
            <div class="ba-hint">💡 Wiederholen ist sicher: bekannte Artikel werden wiedererkannt (Nummer des Partners, beim ersten Mal auch EAN), nichts doppelt. Es gilt der Preis des Partners – ein von Hand geänderter Preis ist euer <strong>eigener Fachpreis</strong> und bleibt; ein neuer Partnerpreis erscheint dann nur als Hinweis zum Anhaken. Fach, aktiv/inaktiv und EK bleiben unberührt. Protokoll: „partner.mietfach_import“.</div>
            <p><strong>Am Kassenbon</strong> (immer ein Bon, ein Zahlbetrag): <strong>Kommission</strong> = normale Zeile, normal signiert. <strong>Fremdrechnung</strong> = eigener Abschnitt „Verkauft im Namen und auf Rechnung von …“ (Name, Adresse, UID) mit eigener <strong>Steuer-Info</strong> des Partners (Satz, Netto, USt, Brutto — getrennt von der Steuer-Info unserer eigenen Umsätze; bei Kleinunternehmern steht dort der KU-Hinweis), nicht signiert, kein eigener Umsatz, Geld bleibt durchlaufend in der Lade. <strong>Spende</strong> = Abschnitt „Spende für …“ (ZVR), nicht signiert, Bar-Anteil kommt in die Spendenlade und zählt nicht zum Kassenstand. Im Warenkorb steht klein „im Namen von …“ / „Spende für …“.</p>
            <div class="ba-hint">💡 Z-Bon/X-Bon: „Umsatz“ = nur eigener Umsatz; „Kassiert gesamt (inkl. Partnerware)“ + Abschnitt <strong>Partnerumsätze</strong> je Partner. Ein Bon nur mit Partnerware hat keine RKSV-Signatur (steht am Bon).</div>

            <h3 id="partner-konto">Partner-Konto, Auszahlung, Kontrollliste <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p><strong>Fremdrechnung/Spende</strong> — Reiter <strong>Konto &amp; Auszahlung</strong>: offener Saldo (Verkäufe − Auszahlungen), bei Spenden auch der Inhalt der Spendenlade. Keine Rechnung/Gutschrift von uns, nur Aufstellung + Zahlungsaviso.</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Zeitraum wählen → <strong>📄 Verkaufsaufstellung</strong> bzw. <strong>Spendenliste</strong> (PDF)</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div><strong>Auszahlung buchen</strong>: Betrag, Datum, Art (Überweisung / Bar aus der Kasse = Kassenbuch-Entnahme / Spendenlade übergeben) → <strong>Zahlungsaviso</strong> ZA-… öffnet sich als PDF</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Falsch gebucht? <strong>↶</strong> storniert die Auszahlung (Bar wird per Einlage zurückgebucht)</div></div>
            <p><strong>Kommission</strong> — beim Partner den Lieferanten hinterlegen, beim Artikel <strong>EK netto</strong> eintragen („aus Provision“ rechnet vor). Reiter <strong>Kontrollliste</strong>: verkaufte Menge × EK zum Abgleich mit der Partner-Rechnung, die wie ein normaler Einkauf gebucht wird.</p>
            <p>Reiter <strong>Bewegungen</strong> zeigt jede Übernahme, jeden Verkauf, jedes Storno und jede Rückgabe; Reiter <strong>Belege &amp; Verkaufsliste</strong> alle Scheine und eine Verkaufsliste als PDF für einen frei wählbaren Zeitraum.</p>
            <p><strong>Buchhaltungs-Export:</strong> Fremdrechnung → Verrechnungskonto Partner (3710), Spende → Durchlaufende Spenden (3720, nur unbar), Kommission → Erlös (4080), Auszahlungen gegen Kassa/Bank — siehe <a href="#buchhaltung-export">DATEV/CSV-Export</a>.</p>

            <!-- BUCHHALTUNG -->
            <h3 id="partner-online">Online-Verkauf im eigenen Namen (z.B. Indra-Design) <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Partner mit Verkaufsart <strong>Fremdrechnung</strong> → bearbeiten → <strong>„Verkauft online im eigenen Namen“</strong> + <strong>Nummernkreis-Kürzel</strong> (5–10 Zeichen, z.B. INDRA → Rechnungen <code>R-INDRA-2026-00001</code>; gesperrt ab dem ersten Beleg).</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div><strong>Artikel übergeben:</strong> Artikelliste → anhaken → Aktion „Eigentümer setzen“ → Partner. Kinder und fertige Schilder wechseln mit, der Bestand wird ins Partner-Lager umgebucht. Schild-Layouts auch im Artikel → Konfigurator → „Gehört: … ändern“.</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div><strong>Verkauf:</strong> Shop-Bestellungen dieser Ware werden Partner-Aufträge. Belege und Mails laufen auf den Partner (Name, Adresse, Bank, Kleinunternehmer-Text). Ein Auftrag enthält nur Ware eines Eigentümers.</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div><strong>Geld:</strong> Zahlungen und eingelöste MEALANA-Gutscheine gehören dem Partner (Partner-Konto). Nichts wird gegenverrechnet. Im Export: kein Erlös der KG, Zahlungen gegen 3710.</div></div>
            <div class="ba-step"><div class="ba-step-nr">4</div><div><strong>Versandkosten:</strong> gehören der KG. Monatlich eine eigene KG-Rechnung an den Partner (20 %, eine Zeile je Partner-Rechnung des Vormonats, Korrekturen abgezogen) — automatisch per Cron oder Partner → Konto &amp; Auszahlung → „Versandkosten an den Partner verrechnen“.</div></div>

            <h2 id="buchhaltung">Buchhaltung <span class="ba-badge ba-badge-fertig">Fertig</span></h2>
            <p>MeaLana führt keine eigene Fibu — nur Kontenzuordnung + Export für den Steuerberater.</p>
            <table class="ba-table">
                <tr><th>Seite</th><th>Wofür?</th></tr>
                <tr><td><strong>Artikelgruppen</strong></td><td>Erlöskonto je Warengruppe (Wolle, Nadeln, ...)</td></tr>
                <tr><td><strong>Kontenplan</strong></td><td>Zentrale Kontenliste — neu anlegen/bearbeiten, nie löschen (nur deaktivieren)</td></tr>
                <tr><td><strong>Kreditoren</strong></td><td>Kreditorenkonto je Lieferant, manuell zugewiesen</td></tr>
                <tr><td><strong>Lieferantenrechnungen</strong></td><td>Kreditoren-Übersicht: offene/bezahlte Einkaufsrechnungen, Fälligkeit + Skonto-Frist aus den Lieferanten-Stammdaten berechnet</td></tr>
                <tr><td><strong>Zahlungsart-/Steuer-Konten</strong></td><td>Welches Konto für bar/Bank/PayPal/... bzw. 20%/10%/13%/0%</td></tr>
            </table>
            <p><strong>Debitorennummer (Kunde):</strong> wird bei Neuanlage automatisch vorgeschlagen, ist aber überschreibbar — auf der Kunde-Detailseite draufklicken zum Ändern (wichtig bei Bestandskunden mit vorhandener Nummer aus der bisherigen Buchhaltung).</p>
            <p><strong>Lieferantenrechnungen:</strong> Rechnungsdaten (Nummer/Betrag/Datum) werden weiterhin auf der Bestellung selbst erfasst (Bestellungen → Detail) — die neue Übersicht sammelt sie nur zentral und rechnet Fälligkeit/Skonto aus. Zahlungen (Überweisung oder Guthaben-Verrechnung) werden im Zahlungsverlauf auf der Bestellung gebucht; der Status (offen/teilbezahlt/bezahlt) ergibt sich automatisch aus der Summe.</p>
            <p><strong>Lieferanten-Guthaben (DROPS-Modell):</strong> Wird eine Bestellung im Wareneingang mit "Rest streichen" abgeschlossen und dabei ein Gutschriftbetrag eingetragen, landet der als Guthaben-Zugang auf dem Lieferanten-Konto (sichtbar auf der Lieferanten-Detailseite). Bei der nächsten Bestellung kann dieses Guthaben als eigene Zahlungsart "Guthaben-Verrechnung" genutzt werden — begrenzt auf den tatsächlich verfügbaren Saldo.</p>

            <h3 id="buchhaltung-export">DATEV/CSV-Export</h3>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Einmalig <strong>DATEV-Einstellungen</strong> eintragen (Berater-Nr., Mandanten-Nr. — vom Steuerberater erfragen)</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div><strong>Zeitraum</strong> wählen (Von/Bis oder Schnellwahl Monat/Quartal/Jahr)</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Gelbe <strong>Hinweise</strong> prüfen — diese Positionen wurden NICHT automatisch gebucht und müssen von Hand nachgetragen werden</div></div>
            <div class="ba-step"><div class="ba-step-nr">4</div><div><strong>CSV</strong> (funktioniert überall) oder <strong>DATEV</strong> herunterladen und an den Steuerberater übergeben</div></div>
            <p><strong>Umsatz kommt nur aus Belegen</strong> — Kassenbon, Rechnung, Rechnungskorrektur/Stornorechnung. Aufträge allein sind nur „erwarteter Umsatz“. MEALANA ist eine KG (Soll-Versteuerung): Rechnungen und Gutschriften werden zum <strong>Rechnungsdatum</strong> gegen das Kundenkonto gebucht, jeder Zahlungseingang (Überweisung, PayPal, …) zum Buchungsdatum als Bank an Kundenkonto. Zahlbelege an der Kasse: Kassa an Kundenkonto, 0 % (USt steht schon auf der Rechnung).</p>
            <p><strong>Kassenbons = Tageslosung je Kasse:</strong> eine Zeile pro Tag × Kasse × Warengruppe × Steuersatz × Zahlart, Belegnummer = Bon-Spanne (z.B. K1-2026-000029–000041) — so lässt sich jede Zeile mit dem Z-Bon der Kasse gegenrechnen. Nacherfasste Papier-Messe-Belege bekommen eine eigene Losung am <strong>Belegdatum</strong> (Text „Messe 2 Belege 1–13“); im Z-Bon stehen sie am Tag der Nacherfassung unter „Davon Nacherfassungen“.</p>
            <p><strong>Gutscheine</strong> laufen über das Anzahlungskonto 3230 (Verkauf = Anzahlung ohne USt, Einlösung = Zahlung von 3230, Kassen-Retoure mit Erstattung als Gutschein = Erlös- und USt-Minderung gegen 3230). <strong>Gemischte Kassenzahlungen</strong> (Bar + Karte, Gutschein + Rest) werden anteilig auf Kassa, Bank und 3230 aufgeteilt. Versandkosten werden als eigener Erlös mit dem Steuersatz der überwiegenden Leistung gebucht.</p>
            <p><strong>Partnerware an der Kasse</strong> (Konten einstellbar unter <strong>Partner-Konten</strong> auf der Export-Seite): <strong>Fremdrechnung</strong> ist kein Erlös — Kassa/Bank an 3710 Verrechnung Partner, ohne USt. <strong>Spende</strong> — Bank an 3720 Durchlaufende Spenden; der bar bezahlte Teil liegt in der Spendenlade und wird nicht gebucht. <strong>Kommission</strong> ist eigener Umsatz — Erlös 4080 + USt. <strong>Auszahlungen</strong> an Partner: 3710/3720 an Kassa bzw. Bank (Spendenlade-Übergaben nicht). Die Nummern sind Vorschläge — mit dem Steuerberater abstimmen; leeres Konto = Hinweis „manuell buchen“.</p>
            <p><strong>Zahlungs-Kontrolle</strong> (Buchhaltung → Zahlungs-Kontrolle): listet Kassenbons und Aufträge mit ihren Zahlungen und der Konten-Aufteilung des Exports. Standard: nur gemischte Zahlungen, Gutscheine und Differenzen (orange) — Haken „alle Belege zeigen" für die ganze Liste. Unten die Summe je Konto.</p>
            <p style="color:#c2410c"><strong>Wichtig:</strong> Vor dem ersten echten DATEV-Import unbedingt eine Testdatei mit dem Steuerberater abstimmen.</p>

            <!-- INVENTUR -->
            <h2 id="inventur">Inventur <span class="ba-badge ba-badge-fertig">Fertig</span></h2>
            <p>Ein Inventur-Lauf mit frei wählbarem Umfang: ganzes Lager, ein Lagerplatz, eine Kategorie, ein einzelner Artikel oder ein Mietfach — statt getrennter Module für große und kleine Zählungen.</p>
            <p><strong>Lagerplätze</strong> (Lager → Lagerplätze): Regal/Fach-Struktur unterhalb eines Lagers, siehe <a href="#lager-lagerplaetze">Lagerplätze</a>.</p>
            <p><strong>Fach-QR-Code scannen</strong> (Handy-Kamera oder ins Suchfeld der Zählseite): läuft eine Inventur für das Fach oder das ganze Lager → direkt zur Zählung (Fach vorgewählt), sonst „Zwischenzählung starten“ nur für dieses Fach.</p>
            <p><strong>Artikel am falschen Platz:</strong> beim Zählen in einem fremden Fach erscheint „Gezählt – gehört aber in R3-F12 … Bitte zurückräumen“ (mit der Menge, die am richtigen Platz schon gezählt wurde). Die Zählung gilt trotzdem.</p>
            <p><strong>Inventur starten</strong> (Lager → Inventur): Umfang wählen, "Blind zählen" (Soll-Bestand für den Zähler ausblenden) ist standardmäßig aktiv. Ein laufender Lauf kann pausiert und später fortgesetzt werden (Zwischenstand bleibt erhalten) oder endgültig abgebrochen werden.</p>
            <p><strong>Einzelner Artikel:</strong> Treffer anklicken (oder Enter = erster Treffer) und darunter das <strong>Lager</strong> wählen, dann zeigt die Zählliste nur dieses Lager. Bei einem Fehler bleibt die Auswahl stehen. Für einen einzelnen falschen Bestand ist „± Bestand korrigieren“ im Artikel schneller.</p>
            <p><strong>Zählen</strong> (Button bei einem laufenden Lauf): zeigt die Soll-Liste passend zum Umfang, pro Zeile Ist-Menge + Notiz eintragen und speichern (kein Seiten-Neuladen nötig). Oben kann jederzeit ein Artikel frei erfasst werden, der nicht auf der Liste steht (neue Charge, unerwarteter Fund).</p>
            <p><strong>Mehrere Zähler:</strong> bei Umfang "Ganzes Lager" oben einen Lagerplatz als aktuellen Arbeitsbereich wählen — informativ, warnt nur wenn eine andere Person denselben Platz schon zählt.</p>
            <p><strong>Buchungssperre:</strong> läuft für ein Lager eine Voll-Lager-Inventur, sind Kasse und Wareneingang für genau dieses Lager gesperrt, bis die Inventur abgeschlossen/abgebrochen wird.</p>
            <p><strong>Abschluss</strong> ("Prüfen …"-Link): zeigt zuerst eine Vorschau — die Differenzliste stützt sich auf den Gesamtbestand pro Artikel/Lager (Summe alt vs. neu). Nicht gezählte Artikel werden einfach übersprungen (kein Blocker). Erst nach "Jetzt buchen &amp; abschließen" wird wirklich korrigiert: passt alles genau, wird nur das Inventurdatum gesetzt; hat sich nur die Chargen-/Lagerplatzverteilung geändert, wird umgebucht ohne Lagerbewegung; bei echter Mengenabweichung zusätzlich eine Lagerbewegung (Typ "inventur"/"schwund"). Fehlbestand ohne Notiz wird komplett verweigert. Alternativ: "Ohne Buchung pausieren" oder "Verwerfen ohne Buchung".</p>
            <p><strong>Umfang "Lagerplatz":</strong> Vorher/Nachher bezieht sich hier nur auf diesen einen Platz, nicht den Gesamtbestand des Lagers — ein an einen anderen Platz umgelagerter Artikel ist am alten Platz eine lokale Unterschreitung (Notiz Pflicht), der Rest an anderen Plätzen bleibt unangetastet. Ein anderer, dort neu gefundener Artikel lässt sich ganz normal buchen.</p>
            <p><strong>Letzte Inventur:</strong> wird beim Abschluss für jeden gezählten Artikel gesetzt, sichtbar im Tab "Lager" der Artikel-Detailseite und als optionale Spalte in der Artikelliste.</p>
            <p><strong>Fortschritts-Anzeige:</strong> in der Inventur-Übersicht zeigt jeder laufende/pausierte Lauf einen Balken + Prozent, wie viele Soll-Positionen schon gezählt sind. Bei Umfang "Lagerplatz" ohne bisherige Zuordnung gibt es stattdessen nur eine Anzahl erfasster Funde (kein Prozentwert möglich).</p>
            <p><strong>Manager-Auslauf-Shortcut:</strong> ab Manager-Rang gibt es in der Zählliste pro Zeile einen 🏁-Button, um den Artikel direkt (mit Sicherheitsabfrage) als Auslaufartikel zu markieren.</p>
            <p><strong>Druckversion:</strong> "🖨 Druckversion"-Button auf der Zählseite — druckoptimierte Seite (Browser-Druck/PDF-Export). Bei Umfang "Ganzes Lager" wählbar: gesamte Liste, Suche nach bestimmtem Artikel, oder eine Blanko-Liste für einen einzelnen Lagerplatz zum handschriftlichen Ausfüllen.</p>

            <!-- EINSTELLUNGEN -->
            <h2 id="einstellungen">Einstellungen <span class="ba-badge ba-badge-fertig">Fertig</span></h2>
            <p>Navigation: oben rechts ⚙ Einstellungen. Tabs u.a.: <strong>Firma · Abholorte · Kanäle · Mail/SMTP · System</strong>.</p>
            <p><strong>Einrichtungs-Assistent</strong> (erster Start, nur Superadmin): Pflicht sind <strong>Firma</strong> (UID oder Steuernummer, Hauptlogo), <strong>Superadmin</strong> (eigenes Passwort), <strong>Lizenz</strong> (.lic oder nur Grundmodul), <strong>Steuer</strong> bestätigen und <strong>Lager</strong> („Standardlager“ automatisch). Solange davon etwas fehlt, führt jede Seite zum Assistenten, Mitarbeiter sehen „Einrichtung läuft noch“. Empfohlen je Lizenz: Benutzer (oder „Ich arbeite allein“), Mail, Kasse, Shop + Abholorte (oder „Keine Selbstabholung“). Solange etwas offen ist, kommt der Assistent nach jeder Anmeldung des Superadmins wieder (auch nach einem Lizenz-Upgrade) — zurück über den Hinweis oben oder ··· → 🛠 Einrichtung.</p>
            <p><strong>Firma:</strong> Firmenname, Adresse, <strong>Hauptlogo</strong> — erscheinen auf allen Rechnungen und Dokumenten. Das Hauptlogo gilt für Kasse, Kundenanzeige, Paperless, Partner-/Händler-Belege, Lieferanten-Bestellungen und alle Kanäle ohne eigenes Logo (braucht keinen Kanal). Vor dem ersten Druck ausfüllen!</p>
            <p><strong>Abholorte:</strong> Adresse + Öffnungszeiten für Selbstabholung (z.B. Wollboutique) — erscheint auf Abholzettel, Abholmail, Auftragsbestätigung und im Abholhinweis der Rechnung. Jedem Abholort lassen sich Lager zuordnen: beim Packen gilt der Abholort des Lagers, aus dem die Ware kommt (mehrere Lager → das mit den meisten Artikeln), Lager ohne Abholort → <strong>Standard</strong>. Im Auftrag (nur bei Selbstabholung) Feld <strong>Abholort</strong> zum Ändern von Hand. Kein Abholort angelegt → Firmenadresse wie früher.</p>
            <p><strong>Kanäle:</strong> WooCommerce-Shops verwalten (Name, URL, API-Schlüssel, Logo für Belege/Mails dieses Shops — leer = Hauptlogo, Nummernkreis-Kürzel).</p>
            <p><strong>Nummernkreis-Kürzel:</strong> Jeder Shop außer dem Hauptshop bekommt ein Kürzel (z.B. SOW, BIO) und damit eigene, fortlaufende Nummern für Aufträge, Rechnungen und Rechnungskorrekturen (A-SOW-2026-00001, R-SOW-2026-00001, GS-SOW-2026-00001). Leer = Hauptshop (MeaLana), Nummern ohne Kürzel; auch Telefon-, Händler- und Kassen-Aufträge laufen dort. Laden-Belege (Kassenbon, Z-Bon, Mietrechnung, Partner-/Händler-Belege) bekommen nie ein Kürzel. Nur Buchstaben/Ziffern, max. 5 Zeichen, je Shop verschieden. Gesperrt, sobald der Shop den ersten Auftrag hat.</p>
            <p><strong>Kategorien im Shop ab:</strong> Für Sub-Marken-Shops (z.B. indra-design.at = „IndraDesign“). Die gewählte Kategorie erscheint in diesem Shop nicht, ihre Unterkategorien werden dort zu Hauptkategorien — eine Ebene weniger in Menü und Brotkrümeln. Im Hauptshop leer lassen. Wirkt beim nächsten Sync; von Hand gesetzte Links im Shop (z.B. Startseiten-Kacheln) auf die neuen Adressen anpassen. Nicht verwechseln mit der Shop-Sichtbarkeit an der Kategorie — die blendet den ganzen Ast aus.</p>
            <p><strong>System:</strong> Preisanzeige in Aufträgen (Brutto/Netto), <strong>Kundenansprache</strong> („du“ oder „Sie“ in Mails, Belegen, Kassenbon und Kundenanzeige — Lieferanten/Partner/Händler bleiben bei „Sie“), Kleinunternehmer-Modus, PLC-Polling-Ordner, <strong>Artikelbilder auf Belegen</strong> (je Beleg/Mail ein- und ausschaltbar: Rechnung, Rechnungskorrektur, AB, Lieferschein, Pickliste, Abholzettel, Kassenbon A4, AB-/Abhol-/Versandmail — feste Bildgröße, Kind ohne Bild zeigt das Vaterbild, gilt für neue Belege), Kundenanzeige (Willkommenstext, Beleg-QR anzeigen), <strong>Paperless</strong> (Adresse der Belegseite + API-Schlüssel, Verbindung testen — siehe <a href="#kasse-paperless">Beleg per QR</a>).</p>

            <p><strong>Lizenz</strong> (··· → 🔑 Lizenzverwaltung, nur Superadmin): Module, erlaubte und verwendete Kassen/Shops, Wartung bis; Lizenzdatei (.lic) von NAHTLOS einspielen — gilt nur für Firmenname + UID aus dem Tab Firma. Ohne Lizenz nur Grundmodul. Nicht lizenzierte Module sind im Menü ausgegraut mit 🔒, vorhandene Daten bleiben lesbar (Bon-Journal, Z-Bons, Belege), verkaufte Gutscheine immer einlösbar. Wartung abgelaufen = Programm läuft weiter, nur keine neuen Updates.</p>
            <p><strong>Superadmin-Übergabe</strong> (Login-Seite, ohne Anmeldung): nur mit Übergabe-Schlüssel von NAHTLOS (schriftliche Anfrage vom Inhaber/Geschäftsführung, gilt ~7 Tage, einmal, nur für diese Firma). Neuen Superadmin wählen oder anlegen, bisherige herabstufen oder deaktivieren (nie löschen); deren Anmeldungen enden beim nächsten Klick.</p>
            <p><strong>Updates</strong> (··· → 🔄 Updates, nur Superadmin): Paket <code>nahtlos-x.y.z.zip</code> von NAHTLOS hochladen → Prüfung (Signatur, Version, Wartung) + „Was ist neu“ → bestätigen (Kassen abgeschlossen, niemand arbeitet) → <strong>Update jetzt einspielen</strong>. Vorher werden Datenbank (Pflicht) und Programmdateien gesichert, Mitarbeiter sehen solange „Update läuft“. Schlägt es fehl: <strong>↩ Sicherung zurückspielen</strong>. Zurückspielen nach einem erfolgreichen Update verwirft alles, was seither erfasst wurde. Wartung abgelaufen → neuere Pakete werden abgelehnt; Testversion ohne Lizenz → keine Updates. Einspielen auch als Dienstleistung bei NAHTLOS buchbar. Bei Sprüngen über mehrere Versionen zeigt „Was ist neu“ alle Zwischenversionen. Veraltete Programmdateien (früher ausgeliefert, jetzt weggefallen) entfernt das Update selbst, vorher gesichert; eigene Dateien bleiben. Einmalig nach dem Update auf 1.0.17: Karte <strong>🧹 Veraltete Dateien entfernen</strong>.</p>

            <h3 id="einstellungen-mail">Mail / SMTP <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <table class="ba-table">
                <tr><th>Feld</th><th>Beispiel</th></tr>
                <tr><td>SMTP-Host</td><td>mail.gmx.net</td></tr>
                <tr><td>SMTP-Port</td><td>587</td></tr>
                <tr><td>Verschlüsselung</td><td>tls</td></tr>
                <tr><td>Absender-Name</td><td>Ihr Firmenname</td></tr>
                <tr><td><strong>Mail aktiv</strong></td><td>Muss auf "Ja" stehen!</td></tr>
            </table>
            <p><strong>Test-Mail:</strong> E-Mail-Adresse eingeben → "Test-Mail senden" → Postfach prüfen.</p>
            <div class="ba-hint">💡 "Mail aktiv = Nein": System protokolliert intern, sendet aber nichts. Gut zum Testen.</div>
            <p><strong>Absender je Kanal:</strong> Unten im Tab den Shop aufklappen → Absender-Name, Absender-Adresse und den SMTP-Zugang <em>dieses</em> Postfachs eintragen → Speichern → oben Test-Adresse eintragen → beim Kanal „Test“. Alle Mails zu Aufträgen dieses Shops (Bestätigung, Rechnung, Versand, Zahlung, Mahnung, Retoure, Abholung, Gutschein) gehen dann unter der Shop-Adresse hinaus, mit Kontakt-Adresse, Website, Logo und „Ihr …-Team“ des Shops. Leere Felder = Standard; SMTP-Host leer = Standard-Server. Kasse, Lieferanten- und Passwort-Mails bleiben beim Standard.</p>
            <div class="ba-hint">💡 Je Domain SPF/DKIM/DMARC prüfen (mail-tester.com), sonst landen die Mails im Spam.</div>

            <!-- LIEFERANTEN -->
            <h2 id="lieferanten">Lieferanten <span class="ba-badge ba-badge-fertig">Fertig</span></h2>
            <p>Lieferanten sind ein <strong>eigenständiges Modul</strong> unter Einkauf → Lieferanten (nicht mehr Teil der Artikel-Stammdaten).</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Stammdaten: Name/Firma, Land (Dropdown), UStID, Steuerregel, Adresse, Kontaktdaten</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Konditionen: Zahlungsziel, Skonto, Mindestbestellwert, Standard-Lieferzeit/-kosten</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Bankverbindung (IBAN/BIC) — nur bei Bedarf sichtbar</div></div>
            <div class="ba-step"><div class="ba-step-nr">4</div><div>Tab <strong>Vertreter</strong>: beliebig viele Ansprechpartner je Lieferant</div></div>
            <div class="ba-step"><div class="ba-step-nr">5</div><div>Tab <strong>Zugänge</strong>: Login-Daten für Händlerportale (Passwort per Klick einblendbar)</div></div>
            <div class="ba-warn">⚠ Zugangs-Passwörter werden unverschlüsselt gespeichert — nur für unkritische Portal-Logins verwenden.</div>
            <p>Tabs <strong>Artikel</strong> und <strong>Bestellungen</strong> zeigen alle Verknüpfungen zu diesem Lieferanten. Siehe auch <a href="#einkauf">Einkauf & Bestellungen</a>.</p>

            <!-- HERSTELLER -->
            <h2 id="hersteller">Hersteller <span class="ba-badge ba-badge-fertig">Fertig</span></h2>
            <p>Hersteller anlegen: Artikel → Hersteller → Neu. Felder: Name, Logo, Website, GPSR-Kontakt (EU-Produktsicherheitsverordnung). Hersteller werden dann bei jedem Artikel zugeordnet.</p>

            <!-- BENUTZER -->
            <h2 id="benutzer">Benutzer & Rechte <span class="ba-badge ba-badge-fertig">Fertig</span></h2>
            <p>Rollen: <strong>superadmin</strong> (alles), <strong>admin</strong> (alles außer System), <strong>mitarbeiter</strong> (eingeschränkt).</p>
            <p>Benutzer verwalten: Einstellungen → Benutzer (im Aufbau — aktuell über Datenbankzugriff).</p>

            <!-- KASSE -->
            <h2 id="kasse">Kasse <span class="ba-badge ba-badge-fertig">Fertig</span></h2>
            <p>Das Point-of-Sale-System für das Ladengeschäft. Eigene Oberfläche, optimiert für Touchscreen und Barcode-Scanner.</p>
            <p><strong>Adresse:</strong> <code>http://localhost<?= BASE_PATH ?>/kasse/</code></p>

            <p><strong>Hinweisleiste oben:</strong> gelb = Signaturzertifikat läuft in 60 Tagen ab (neue Karte bestellen), rot = Zertifikat abgelaufen oder <strong>Wartung abgelaufen</strong> (Kasse läuft weiter, keine Updates mehr). Ablaufdatum: Einstellungen → Kassen → RKSV-Registrierung → „Zertifikat gültig bis“ (Vorgabe gemeldet + 5 Jahre). RKSV mit BFR nur mit UID-Nummer in den Firmendaten.</p>

            <h3 id="kasse-bon">Bon erstellen — Normaler Verkauf <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <div class="ba-step"><div class="ba-step-nr">1</div><div><strong>EAN scannen</strong> — Barcode-Scanner auf Ware richten → Artikel erscheint sofort im Warenkorb<br><small>Oder: Lupe-Symbol → Namenssuche (Name/Artikelnummer eintippen)</small></div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Bei <strong>Varianten-Artikeln</strong> (z.B. DROPS Lima mit Farben) öffnet sich automatisch ein Auswahlfeld → Variante wählen</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Bei <strong>Garnen mit Chargen-Pflicht</strong> öffnet sich der Chargen-Dialog → Partie/Charge wählen (FIFO — älteste zuerst)</div></div>
            <div class="ba-step"><div class="ba-step-nr">4</div><div><strong>Zahlart wählen:</strong> Bar (Rückgeld wird berechnet) / Karte extern / Gutschein</div></div>
            <div class="ba-step"><div class="ba-step-nr">5</div><div>→ <strong>Bon erstellen</strong> — Bon wird gedruckt, Lagerabgang automatisch gebucht</div></div>
            <div class="ba-hint">💡 Mehrfachmengen: Zahl eintippen, dann einmal scannen → Menge sofort eingetragen. Rabatt: Position antippen → % eingeben.</div>
            <table class="ba-table">
                <tr><th>Zahlart</th><th>Was passiert</th></tr>
                <tr><td><strong>Bar</strong></td><td>Gegeben-Betrag eingeben → Rückgeld wird angezeigt</td></tr>
                <tr><td><strong>Karte extern</strong></td><td>SumUp/Bankomat — Betrag extern bestätigen, hier nur dokumentiert</td></tr>
                <tr><td><strong>Gutschein</strong></td><td>Code eingeben → Prüfen → Guthaben wird angezeigt; reicht es nicht, Rest bar oder mit Karte (siehe <a href="#gutscheine">Gutscheine</a>)</td></tr>
                <tr><td><strong>Divers</strong></td><td>Freie Position ohne Stammdaten — Artikelgruppe (Kachel) antippen, Preis eintippen</td></tr>
            </table>

            <div class="ba-hint">💡 Kein „Ohne Druck“ mehr (Belegerteilungspflicht): jeder Kunde bekommt einen Beleg, auf Papier oder per QR-Code.</div>

            <h3 id="kasse-paperless">Beleg per QR-Code (Paperless) <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Seit 1.10.2026 darf der Beleg digital übergeben werden, z.B. per QR-Code, den der Kunde vor Ort scannt (BMF, 29.09.2026). Eigenes Lizenz-Modul <strong>Paperless</strong>.</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Nach der Zahlung <strong>📱 Beleg per QR</strong> wählen</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Der A4-Bon geht als PDF auf die Belegseite (z.B. beleg.mealana.at), der QR-Code erscheint im Kassenfenster und auf der Kundenanzeige</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Kunde scannt → <strong>✓ Beleg abgerufen</strong>, das Fenster schließt sich selbst</div></div>
            <div class="ba-step"><div class="ba-step-nr">4</div><div>Will der Kunde keinen → <strong>✓ Fertig</strong> (Kasse sofort frei). Will er doch Papier → <strong>🖨 Trotzdem drucken</strong> bzw. <strong>📄 A4</strong></div></div>
            <div class="ba-hint">💡 Nicht gescannt: nach <strong>60 Sekunden</strong>, beim nächsten Kunden oder bei Druck wird der Beleg auf der Belegseite sofort gelöscht und der QR verschwindet. Spät gescannt → Meldung „✓ Beleg per QR abgerufen“.</div>
            <div class="ba-hint">💡 Kasse fix auf 80mm/A4: mit Paperless kommt trotzdem der Dialog (eingestellter Druck oder QR). Offline-/Messe-Kasse: immer Druck. Auf der Belegseite: abgerufene Belege 30 Tage (nicht abgerufene sofort weg, Sicherheitsnetz 24 h), nur Beleg-Daten, keine Kundendaten.</div>
            <div class="ba-hint">💡 <strong>Einrichten:</strong> Ordner <code>beleg-portal</code> per FTP auf eine Subdomain (HTTPS), dort <code>config.php</code> aus <code>config.example.php</code> anlegen → Einstellungen → System → <strong>Paperless</strong>: Adresse + gleicher API-Schlüssel → <strong>Verbindung testen</strong>. QR auf der Kundenanzeige: Einstellungen → System → Kundenanzeige → „Beleg-QR auf der Kundenanzeige zeigen“.</div>

            <h3 id="kasse-divers">Freier Artikel (Divers) + Gruppen-Tasten <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Optional Menge vorwählen: Zahl am Numpad + <strong>× Mal</strong></div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div><strong>+ Artikel</strong> → <strong>Artikelgruppe</strong> als Kachel antippen (= Erlöskonto in der Buchhaltung). Bezeichnung + Steuer werden vorbelegt, beides änderbar.</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Preis pro Stück über das Numpad im Dialog eingeben → <strong>✓ Hinzufügen</strong></div></div>
            <div class="ba-hint">💡 Gelbe Schnellwahl-Tasten sind <strong>Gruppen-Tasten</strong>: öffnen den Dialog mit fertig gewählter Gruppe. Einrichten über ⚙ neben "SCHNELLWAHL". Welche Gruppen als Kachel erscheinen + Standard-Steuer: Buchhaltung → Artikelgruppen.</div>
            <div class="ba-hint">💡 <strong>Elektronische Messe-Kasse (offline):</strong> "➕ Freier Artikel" hat denselben Dialog. Die Gruppen werden beim Laden der Offline-Kasse mitgenommen — nach Änderungen an den Artikelgruppen neu laden. Mengenvorwahl + Schnellwahl gibt es offline noch nicht (Menge im Warenkorb mit +/−).</div>

            <h3 id="kasse-papier-messe">Papier-Messe (Strichliste + händische Belege) <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Für Messen ohne Gerät/Strom/Internet — und in Deutschland ohne elektronisches Aufzeichnungssystem (keine TSE-Frage). Die elektronische Messe-Kasse gibt es weiterhin daneben.</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div><strong>🎪 Messe</strong> → Variante <strong>📝 Papier-Messe</strong> → Artikel scannen → Umbuchung → <strong>🖨 Strichliste</strong> drucken</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Auf der Messe: Stricherl machen + <strong>händischen Beleg mit Durchschrift</strong> ausstellen</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div><strong>↩ Von Messe zurück</strong>: pro Zeile <em>verkauft</em> + <em>zurück</em> eintragen — Schwund rechnet sich selbst (rot = Zählfehler) → <strong>Lager zurückbuchen</strong></div></div>
            <div class="ba-step"><div class="ba-step-nr">4</div><div><strong>Belege nacherfassen</strong> an der Signatur-Kasse: Nr., Datum, Bar/Bankomat, Zeilen Artikelgruppe + Betrag → jeder Beleg wird ein eigener signierter Bon</div></div>
            <div class="ba-step"><div class="ba-step-nr">5</div><div><strong>🖨 Messe-Abschluss</strong> drucken (Belege von–bis, bar/Bankomat, Abgleich mit der Strichliste) und zu den Durchschriften legen. Die Differenz ist nur Info — woher sie kommt (z.B. Messe-Rabatt), kann optional unter <strong>Begründung Differenz</strong> notiert werden</div></div>
            <div class="ba-hint">💡 Bar-Belege erhöhen den Kassenstand der Kasse, an der nacherfasst wird — Messe-Bargeld einlegen oder als Entnahme buchen. Im Buchhaltungs-Export zählt das Belegdatum. Ein Messe-Auftrag entsteht bewusst nicht (Umsatz kommt über die Belege).</div>
            <div class="ba-hint">💡 <strong>Sale-/Aktionspreise und Mengen-Aktionen auf der Messe:</strong> Die elektronische Messe-Kasse nimmt sie beim Laden mit (Sale-Preis = Stand am Tag des Ladens, Zeitraum der Mengen-Aktion prüft das Gerät je Messetag) und rechnet „3 für 12 €“ & Co. wie die Laden-Kasse. Sale-Artikel zählen nie zur Mengen-Aktion. Preis oder Aktion nach dem Laden geändert → Offline-Kasse neu laden. Die Strichliste der Papier-Messe zeigt Sale-Preis und Mengen-Aktion je Artikel; eine Differenz durch Mengen-Aktionen unter „Begründung Differenz“ festhalten.</div>

            <h3 id="kasse-mobil-messe">Mobil-Messe (Sunmi, Belege ohne Signatur) <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Handgerät (Sunmi V2, 58-mm-Drucker) erteilt nur den <strong>Beleg</strong> (Belegerteilungspflicht), ohne Signatur — wie ein Paragon. Danach werden die Belege an der Signatur-Kasse nacherfasst, ohne Abtippen.</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div><strong>🎪 Messe</strong> → Variante <strong>📱 Mobil-Messe (Sunmi)</strong> → Artikel scannen → Umbuchung</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Am Sunmi (Laden-WLAN) <strong>…/mealana/kasse/mobil.php</strong> öffnen (Lesezeichen), anmelden → Messe antippen → Gerät-Nr. → <strong>📥 Sync-Daten laden</strong>. Danach offline.</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Messe: Kacheln antippen, Menge vorwählen, grüner Knopf → Warenkorb → <strong>✓ Beleg</strong> (wird gleich gedruckt). Belegnummer M‹Messe›-‹Gerät›-‹laufend›.</div></div>
            <div class="ba-step"><div class="ba-step-nr">4</div><div>Zurück im Laden-WLAN: <strong>⤴ Belege hochladen</strong> (doppelt schadet nicht; die Belege bleiben fürs Journal am Gerät, eine andere Messe lädt erst, wenn alles hochgeladen ist)</div></div>
            <div class="ba-step"><div class="ba-step-nr">5</div><div>An der Signatur-Kasse: 🎪 Messe → <strong>🧾 Belege nacherfassen</strong> → <strong>Alle nacherfassen</strong> (je Beleg ein signierter Bon mit Vermerk; Partnerware wie an der Laden-Kasse nicht signiert; ohne Registrierkassenpflicht geht es auch an einer Kasse ohne Signatur)</div></div>
            <div class="ba-step"><div class="ba-step-nr">6</div><div><strong>↩ Von Messe zurück</strong>: verkauft kommt aus den Belegen, nur „zurück“ zählen, Schwund automatisch. Unabhängig von der Nacherfassung. Erst hier wird das Messe-Lager gebucht.</div></div>
            <div class="ba-hint">💡 Am Tablet dieselbe Kasse im Querformat (⇅ im Kopf schaltet um, das Gerät merkt sich die Wahl). Drucken geht über den normalen Android-Druckdialog — am Tablet z.B. mit einem Bluetooth-Bondrucker. 📋 im Kopf = <strong>Journal</strong> (Nachdruck) + <strong>Tagesübersicht</strong> (Bar/Karte/USt/Partner je Tag, zum Kassa-Abzählen — kein Kassenabschluss, der passiert in der Registrierkasse). Belegnummern je Messe und Gerät ab 0001. Abgeschlossene Messen: 🎪 Messe → <strong>Vergangene Mobil-Messen</strong>.</div>

            <h3 id="kasse-abholbereit">Abholbereit+bezahlt — Aufträge übergeben <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Wenn ein ERP-Auftrag auf "Abholbereit" gesetzt und bezahlt ist, erscheint er in der Kasse unter <strong>Offene Auswahl</strong>.</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Kasse → <strong>Offene Auswahl</strong> → Auftrag wählen</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Tatsächlich mitgenommene Mengen eingeben (kann vom Auftrag abweichen)</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>System erkennt automatisch den Fall:</div></div>
            <table class="ba-table">
                <tr><th>Fall</th><th>Was passiert</th></tr>
                <tr><td><strong>Exakt</strong> — Mengen stimmen</td><td>Kein Bon nötig, Auftrag direkt abgeschlossen</td></tr>
                <tr><td><strong>Retour</strong> — Kunde nimmt weniger</td><td>Retour-Bon wird erstellt, Differenz in Bar zurückgezahlt</td></tr>
                <tr><td><strong>Extra</strong> — Kunde nimmt mehr</td><td>Extra-Bon für die Zugaben, Zusatzbetrag einzahlen</td></tr>
                <tr><td><strong>Mix</strong> — teils retour, teils extra</td><td>Retour-Bon + Extra-Bon werden erstellt</td></tr>
            </table>
            <div class="ba-hint">💡 Belege: hier kassierte Ware → Bon (= Rechnung, A4 an der Abholmail). Vorab bezahlte Ware → automatisch eine <strong>Rechnung</strong> an der Abholmail. „Will er nicht“ bei bezahltem Auftrag → Bon-Zeile „Rückzahlung (nicht abgeholt)“ mit 0 % (Anzahlung zurück, kein Umsatz).</div>
            <div class="ba-hint">💡 <strong>Guthaben</strong> (mehr bezahlt als der Auftrag jetzt kostet, z.B. Versand auf Abholung umgestellt): beim Bezahlen fragt die Kasse „Bar auszahlen“ oder „Als Gutschein ausstellen“ — Bon-Zeile „Rückzahlung Guthaben zu Auftrag …“ mit 0 %.</div>

            <h3 id="kasse-sammelabholung">Sammelabholung — mehrere Bestellungen eines Kunden <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Hat ein Kunde mehrere Bestellungen zur Abholung, holt er sie mit <strong>einem</strong> Bon ab.</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div><strong>📦 Auftrag</strong> → eine der Bestellungen suchen und anklicken</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Die Kasse bietet weitere offene Abholungen desselben Kunden an — abholbereite sind angehakt, noch nicht gepackte nicht</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div><strong>Ausgewählte mitladen</strong> — jeder Auftrag erscheint als eigener Block mit Nummer und „bezahlt/unbezahlt“</div></div>
            <div class="ba-step"><div class="ba-step-nr">4</div><div>Nicht Mitgenommenes per <strong>−</strong> auf 0 setzen, Regal-Artikel einfach dazuscannen, dann <strong>Bezahlen</strong></div></div>
            <table class="ba-table">
                <tr><th>Situation</th><th>Was passiert</th></tr>
                <tr><td>Auftrag schon online bezahlt</td><td>Steht nicht im Kassenbetrag, wird nur abgeschlossen</td></tr>
                <tr><td>Auftrag unbezahlt</td><td>Wird mit dem Bon bezahlt (nur die mitgenommenen Mengen)</td></tr>
                <tr><td>Teilabholung</td><td>Kasse fragt je Zeile: „holt er später“ (Rest bleibt im Abholfach, teilgeliefert, kommt beim nächsten Laden wieder) oder „will er nicht“ (Rücklagerung am Packplatz, bezahlt → Geld zurück)</td></tr>
                <tr><td>Von einem Auftrag nichts mitgenommen</td><td>Auftrag bleibt unverändert liegen (✕ nimmt ihn ganz vom Bon)</td></tr>
                <tr><td>Alles bezahlt, alles mitgenommen</td><td>Kein Bon nötig, alle Aufträge werden direkt abgeschlossen</td></tr>
            </table>
            <p>Nur Aufträge <strong>desselben Kunden</strong> lassen sich zusammenfassen. Auf dem Bon steht jeder Auftrag mit seiner Nummer, bereits bezahlte als „Abgeholt, bereits bezahlt: …“. Eine Retoure aus einem älteren Auftrag braucht weiterhin einen eigenen Bon.</p>

            <h3 id="kasse-freitext-retour">Freitext-Retour <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Für Rückgaben ohne Auftrag im ERP (z.B. alte JTL-Verkäufe von vor der Umstellung).</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>⚙ Menü → <strong>↩ Freitext-Retour</strong></div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Artikel suchen, Menge + Rückerstattungs-Preis eintragen</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>Bei chargenpflichtigen Artikeln: Charge eintragen <em>oder</em> "Charge unbekannt" anhaken (Pflicht)</div></div>
            <div class="ba-step"><div class="ba-step-nr">4</div><div>→ <strong>Zurücknehmen</strong> — rote Zeile mit ↩ im Warenkorb, dann normal bezahlen (Auszahlung bei reiner Retoure)</div></div>
            <div class="ba-hint">💡 Ware danach am Packplatz unter "Rücklagerungen" einbuchen — die Kasse bucht nur das Geld, nicht das Lager.</div>

            <h3 id="kasse-rechnung-bezahlen">Rechnung bezahlen (Zahlbeleg) <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p>Kunde zahlt eine <strong>offene Rechnung</strong> bar oder mit Karte im Geschäft.</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>⚙ Menü → <strong>💶 Rechnung bezahlen</strong></div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Rechnungs-/Auftragsnummer (auch Teil) oder Kundenname eintippen — Treffer anklicken (offener Betrag vorausgefüllt, Teilzahlung möglich). Abholung ohne Rechnung → wird normal als Auftrag geladen</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div><strong>+ Hinzufügen</strong> → Zeile „Zahlung zu Auftrag …“ mit 0 % → normal bezahlen</div></div>
            <div class="ba-hint">💡 RKSV-signiert, zählt in Kassenbuch und Tagesabschluss, aber kein neuer Umsatz. Die Zahlung steht beim Auftrag und erscheint im Rechnungs-Nachdruck. Storno des Bons nimmt die Zahlung automatisch zurück. Nicht zusammen mit Abholung/Retoure auf einem Bon.</div>
            <p><strong>🧾 JTL-Rechnung bezahlen</strong> (nur bei der Umstellung von JTL, der Menüpunkt erscheint erst, wenn JTL-Daten im ERP sind): Kunde zahlt im Geschäft eine Online-Rechnung, die noch in JTL steht.</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>⚙ Menü → <strong>🧾 JTL-Rechnung bezahlen</strong> → JTL-Rechnungsnummer + Betrag → <strong>+ Hinzufügen</strong></div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Zeile „Bareingang zu JTL-Rechnung …“ mit 0 % → normal bezahlen, danach die Rechnung <strong>in JTL als bezahlt</strong> markieren</div></div>
            <div class="ba-hint">💡 Wie der Zahlbeleg RKSV-signiert, kein neuer Umsatz. Buchhaltungs-Export: Kassa/Bank an das Gegenkonto „jtl_verrechnung“ (Buchhaltung → Zahlungsart-Konten, mit der Steuerberatung klären) — ohne Konto steht der Betrag als Hinweis „manuell buchen“ im Export.</div>

            <h3 id="kasse-kassensturz">Kassensturz / Tagesabschluss <span class="ba-badge ba-badge-fertig">Fertig</span></h3>
            <p><strong>X-Bon</strong> (Zwischenbericht): Zeigt den aktuellen Stand ohne Abschluss — gut für Zwischenkontrollen.</p>
            <p><strong>Z-Bon</strong> (Tagesabschluss):</p>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>Kasse → <strong>Kassensturz</strong></div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div><strong>Zählhilfe:</strong> Scheine und Münzen einzeln eingeben → Summe wird berechnet</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div>→ <strong>Z-Bon erstellen</strong> — echter Tagesabschluss, Z-Bon wird gedruckt. Nacherfasste Papier-Messe-Belege stehen dort extra unter „Davon Nacherfassungen“ (mit Belegdatum), daneben „Eigene Kassenbelege dieses Tages“</div></div>
            <p><strong>Reihenfolge:</strong> Z-Bons einer Kasse gehen nur der Reihe nach. Z-Bons haben je Kasse einen eigenen, durchlaufenden Nummernkreis (K1-Z-00001, K1-Z-00002 …), X-Bons keine Nummer (nur Kasse + Zeitpunkt) — die Verkaufsbons laufen dadurch lückenlos. Frühere Tage mit Umsatz ohne Z-Bon zeigt der Kassensturz an — erst diese abschließen. Für einen Tag vor dem letzten Z-Bon geht kein Z-Bon mehr. Der nachträgliche Z-Bon zeigt den Kassenstand am Ende jenes Tages. Wird nach dem Z-Bon am selben Tag noch gebucht, gibt es einen zweiten Z-Bon für diesen Tag, nur mit den Buchungen seither.</p>
            <div class="ba-hint">💡 Messe: Nacherfasste Papier-Messe-Belege gehören in den Z-Bon des Nacherfassungstags (ein Z-Bon vom Samstag im Laden bleibt unberührt). Die elektronische Offline-Messekasse ist eine eigene Kasse mit eigenen Z-Bons je Messetag.</div>
            <div class="ba-hint">💡 Automatischer Z-Bon: Hat an einem Tag mit Umsatz niemand einen Z-Bon gemacht, erstellt ihn das System um Mitternacht (Benutzer Jarvis, ohne Zählung).</div>
            <div class="ba-hint">💡 A4-Druck X-/Z-Bon: Ränder sind fix eingebaut, die Einstellung „Ränder“ im Druckdialog spielt keine Rolle.</div>
            <div class="ba-hint">💡 Bon stornieren: Kasse → Bon-Journal → Bon suchen → Stornieren. Lagerabgang wird automatisch rückgebucht. Nur am selben Tag und solange der Bon auf keinem Z-Bon steht — sonst als Retoure buchen. Der Storno-Bon (K1-S-…) wird wie ein Verkaufsbon RKSV-signiert.</div>
            <div class="ba-hint">💡 Druckerkonfiguration: 80mm Thermodrucker als Windows-Standarddrucker setzen. Im Browser: Rand "Keine", Kopfzeile "Aus".</div>
            <p>RKSV-Signatur läuft über den BFR BONit Fiscal Recorder — jeder Bon wird automatisch signiert. Ist BFR kurz nicht erreichbar, verkauft die Kasse trotzdem weiter (Bon zeigt "Sicherheitseinrichtung ausgefallen"), Details unter Kasse → 🔏 RKSV.</p>
            <p><strong>DEP-Export für die Finanzprüfung (RKSV § 7):</strong> Kasse → 🔏 RKSV → je Kasse „⬇ DEP herunterladen“. Holt das komplette Datenerfassungsprotokoll direkt vom BFR als JSON (immer seit der Inbetriebnahme, kürzerer Zeitraum nur im BFR-Programm). Ist der BFR vom Server nicht erreichbar, am BFR-PC im Browser <code>http://127.0.0.1:8787/control/export</code> öffnen.</p>
            <p><strong>Datenexport für die Betriebsprüfung (§ 131 BAO):</strong> Kasse → 🔏 RKSV → Zeitraum + Kasse wählen → „⬇ ZIP erstellen“. ZIP mit einer CSV-Datei je Kassentabelle (TAB-getrennt, öffnet in Excel): Belege, Positionen, Kassenbuch, Tagesabschlüsse, Nullbelege, Ausfälle, Messen + kleine Stammdaten, ohne Artikelstammdaten. Optional mit DEP vom BFR. LIESMICH.txt beschreibt Inhalt und Format, mit Prüfsumme je Datei.</p>
            <div class="ba-hint">💡 Bon parken: ⏸ Parken-Button — mehrere Bons können gleichzeitig geparkt und später wieder abgerufen werden.</div>

            <!-- GUTSCHEINE -->
            <h2 id="gutscheine">Gutscheine <span class="ba-badge ba-badge-fertig">Fertig</span></h2>
            <p>Jeder Gutschein hat einen eigenen Code (<code>VORSILBE-XXXX-XXXX-XXXX</code>, Vorsilbe unter Einstellungen → System → Gutscheine; alte Codes bleiben gültig), ist standardmäßig 10 Jahre gültig und beim Verkauf <strong>steuerfrei</strong> (Mehrzweckgutschein — die Umsatzsteuer fällt erst beim Einkauf damit an). Bei einer <strong>Teileinlösung</strong> wird der alte Code ungültig und der Kunde bekommt für den Rest einen neuen Code. Gutscheine sind an der Kasse und im Online-Shop einlösbar (siehe <a href="#gutscheine-shop">Online-Shop</a>).</p>
            <p><strong>Einmalig einrichten:</strong> Artikel mit <strong>Artikeltyp "Gutschein"</strong> und <strong>Artikelgruppe "4700 – Gutscheine"</strong> anlegen. Die Steuerklasse wird beim Speichern automatisch auf steuerfrei gesetzt, ein Preis ist nicht nötig.</p>

            <h3 id="gutscheine-verkaufen">An der Kasse verkaufen</h3>
            <div class="ba-step"><div class="ba-step-nr">1</div><div>⚙ Menü → <strong>🎁 Gutschein verkaufen</strong> (oder Gutschein-Artikel suchen/scannen)</div></div>
            <div class="ba-step"><div class="ba-step-nr">2</div><div>Betrag eingeben oder Schnellbetrag antippen, optional <strong>Für</strong> (Name des Beschenkten)</div></div>
            <div class="ba-step"><div class="ba-step-nr">3</div><div><strong>+ Hinzufügen</strong> → normal bezahlen (Bar / Karte / Kombi)</div></div>
            <div class="ba-step"><div class="ba-step-nr">4</div><div>Code + <strong>📄 PDF öffnen</strong> erscheinen, danach wie gewohnt der Bon</div></div>
            <div class="ba-hint">💡 Der Code steht zusätzlich auf dem Kassenbon. Auf Gutscheine gibt es keinen Rabatt.</div>

            <h3 id="gutscheine-bezahlen">Mit Gutschein bezahlen</h3>
            <div class="ba-step"><div class="ba-step-nr">1</div><div><strong>BEZAHLEN</strong> → <strong>🎁 Gutschein</strong> → Code eintippen → <strong>Prüfen</strong></div></div>
            <table class="ba-table">
                <tr><th>Fall</th><th>Was passiert</th></tr>
                <tr><td>Guthaben reicht</td><td><strong>✓ Einlösen</strong> — bei Restguthaben bekommt der Kunde einen neuen Code (PDF + auf dem Bon)</td></tr>
                <tr><td>Guthaben reicht nicht</td><td>"Offen: € …" → <strong>Rest bar</strong> (Rückgeld wird angezeigt) oder <strong>Rest Karte</strong></td></tr>
                <tr><td>Code schon eingelöst</td><td>Kasse zeigt den neuen Code, auf dem das Restguthaben liegt</td></tr>
                <tr><td>storniert / abgelaufen / unbekannt</td><td>Rote Meldung, keine Einlösung</td></tr>
            </table>

            <h3 id="gutscheine-storno">Storno &amp; Retoure</h3>
            <p><strong>Retoure als Gutschein:</strong> im Retour-Dialog <strong>🎁 Als Gutschein ausstellen</strong> statt Bargeld auszuzahlen.</p>
            <p><strong>Storno</strong> (Bon-Journal): ein auf dem Bon verkaufter Gutschein wird mitstorniert, solange er unbenutzt ist (sonst Warnung → manuell klären). Wurde mit Gutschein bezahlt, bekommt der Kunde den Betrag als neuen Code zurück.</p>
            <p><strong>Verwaltung:</strong> Verkauf → Gutscheine — Liste, manuell ausstellen, Historie jedes Codes inkl. Nachfolger-Codes, PDF, erneut versenden.</p>
            <p><strong>Abfragen an der Kasse:</strong> ⚙ Menü → <strong>🔍 Gutschein abfragen</strong> — zeigt Status, Restguthaben, Gültigkeit und ggf. den Nachfolger-Code, ohne etwas zu buchen.</p>

            <h3 id="gutscheine-shop">Online-Shop</h3>
            <p><strong>Kaufen:</strong> Gutschein-Artikel im Shop ("ab 10,00 € – Betrag frei wählbar") → Betrag, "Selbst ausdrucken" oder "direkt an den Empfänger senden" (Name, E-Mail, optional Zustelldatum), Grußtext. Sobald die Bestellung bezahlt ist, legt das ERP beim nächsten Abgleich den Gutschein an und verschickt PDF + Mail.</p>
            <p><strong>Einlösen:</strong> Jeder Gutschein (Kasse, ERP oder online gekauft) ist im Shop als Code einlösbar — wird <strong>nach der Steuer</strong> wie ein Zahlungsmittel abgezogen und deckt auch die <strong>Versandkosten</strong>. Bei Teileinlösung steht im Warenkorb "Rest … kommt per E-Mail als neuer Code", der Kunde bekommt ihn nach der Bestellung zugeschickt.</p>
            <div class="ba-hint">💡 An der Kasse eingelöste oder stornierte Gutscheine werden im Shop beim nächsten Abgleich (spätestens nach 15 Minuten) ungültig. Die Codes im wp-admin (Germanized-"Wertgutscheine") verwaltet das ERP — dort nicht von Hand ändern.</div>

            <!-- INVENTUR -->
            <h2 id="inventur">Inventur <span class="ba-badge ba-badge-geplant">Geplant</span></h2>
            <p>Kommt nach der Kasse. Geplant: Mobile Zählliste per EAN-Scan, Abschluss mit Differenzprotokoll, Übernahme in Lagerbestand.</p>

        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/shell_bottom.php'; ?>
