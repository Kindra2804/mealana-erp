# Finanzprüfung

Kündigt das Finanzamt eine Betriebsprüfung an oder steht die Finanzpolizei für eine Nachschau im Geschäft, will man vor allem eines: die richtigen Unterlagen rasch und vollständig vorlegen. Dieses Kapitel zeigt, was verlangt wird, wo es in NAHTLOS liegt und wie Sie es in wenigen Minuten selbst erstellen, ohne auf den Support zu warten.

!!! info "Keine Steuerberatung"
    Dieses Kapitel beschreibt, was NAHTLOS dafür bereitstellt. Ob Ihre Aufzeichnungen im Einzelfall vollständig sind, klärt Ihre Steuerberatung. Am besten zeigen Sie ihr einen Probe-Export, bevor eine Prüfung kommt.

## Das Wichtigste in Kürze

1. In der Kasse **🔏 RKSV** öffnen.
2. Unter **Datenexport für die Betriebsprüfung (§ 131 BAO)** den Zeitraum der Prüfung wählen, **Alle Kassen**, Häkchen **DEP vom BFR dazulegen** → [[⬇ ZIP erstellen]].
3. In der Datei **LIESMICH.txt** im ZIP prüfen: Steht bei jeder Kasse „Nummernfolge: lückenlos“? Fehlt ein DEP, steht ein Hinweis unten (dann siehe [DEP direkt am Gerät holen](#dep-direkt-am-geraet-holen)).
4. Das ZIP auf einen USB-Stick kopieren bzw. dem Prüfer übergeben. Darin sind auch die **Datensatzbeschreibung** und die **Beschreibung der Kasse (E 131)**.
5. Dazu die Unterlagen auf Papier aus der Liste unten bereitlegen.

Das Recht dazu: „Kasse schließen“ (ab Werk ab der Rolle Kassier). Siehe [Module & Rollen](module.html).

## Was der Prüfer verlangt

| Unterlage | Wozu | Wo in NAHTLOS |
|---|---|---|
| **Datenexport nach § 131 BAO** („DEP 131“) | Alle Kassendaten eines Zeitraums zum Auswerten: Belege, Positionen, Tagesabschlüsse, Kassenbuch, Protokoll | Kasse → 🔏 RKSV → Datenexport (ZIP) |
| **DEP nach § 7 RKSV** („DEP 7“) | Datenerfassungsprotokoll der Signatureinrichtung (JSON), prüft Signaturen und Umsatzzähler | Kasse → 🔏 RKSV → DEP herunterladen, oder im ZIP |
| **Datensatzbeschreibung** | Erklärt jede Datei und jede Spalte des Exports | im ZIP (`Datensatzbeschreibung.txt`), unten im Kapitel, [Download](dateien/Datensatzbeschreibung.txt) |
| **Beschreibung der Einrichtung (E 131)** | Wie die Kasse vollständige und unveränderbare Aufzeichnung sicherstellt | im ZIP (`E131_Beschreibung.txt`, mit Ihren Firmendaten), unten im Kapitel |
| **Tagesabschlüsse (Z-Bons)** | Tageslosung je Kasse | Kasse → 📊 Kassenstand → 📋 Abschluss-Archiv; im ZIP `abschluesse.csv` |
| **Kassenbuch** | Einlagen, Entnahmen, Anfangsbestand | Kasse → 💰 Kassenbuch; im ZIP `kassenbuch.csv` |
| **Startbeleg und Jahresbelege** samt Prüfergebnis der BMF-App | Nachweis der ordnungsgemäßen Inbetriebnahme und Jahresprüfung | Papier-Ordner (siehe [Jahresbeleg prüfen](#jahresbeleg-pruefen)) |
| **Ausfälle der Signatureinrichtung** | Zeiträume ohne Signatur | Kasse → 🔏 RKSV → Historie; im ZIP `rksv_ausfaelle.csv` |
| **Buchhaltungsdaten** | Erlöse, Rechnungen, Zahlungen | [Buchhaltung](buchhaltung.html) → Export für die Steuerberatung |
| **Bedienungsanleitung** | Wie die Kasse bedient wird | dieses Handbuch |
| **Internes Kontrollsystem** | Wie Sie im Betrieb mit Kasse, Wechselgeld und Belegen umgehen | Ihr eigenes Blatt, [Vorlage unten](#internes-kontrollsystem-vorlage) |

## Datenexport erstellen (§ 131 BAO)

![Kasse → RKSV mit DEP-Export und Datenexport für die Betriebsprüfung](finanzpruefung_rksv.png)

1. Kasse öffnen → oben **🔏 RKSV**.
2. Im Kasten **Datenexport für die Betriebsprüfung (§ 131 BAO)**:
    - **Von / Bis**: den Prüfungszeitraum, meist ganze Kalenderjahre (z. B. 01.01.2025 bis 31.12.2027).
    - **Kasse**: in der Regel **Alle Kassen**. Auch stillgelegte Kassen stehen zur Auswahl.
    - **DEP vom BFR dazulegen**: angehakt lassen.
3. [[⬇ ZIP erstellen]]. Bei mehreren Jahren und mit DEP dauert das ein bis zwei Minuten. Danach lädt der Browser die Datei `Kassendaten_alle_<von>_bis_<bis>.zip` herunter.
4. ZIP öffnen und **LIESMICH.txt** lesen (siehe [Vollständigkeitskontrolle lesen](#vollstaendigkeitskontrolle-lesen)).
5. Das ZIP unverändert weitergeben. Jede Datei hat in LIESMICH.txt eine Prüfsumme (SHA-256). Daran sieht der Prüfer, dass nichts nachträglich verändert wurde.

!!! tipp "Öffnen in Excel"
    Die Dateien sind CSV mit Tabulator als Trennzeichen. In Excel: **Daten → Aus Text/CSV**, Dateiursprung „65001: Unicode (UTF-8)“, Trennzeichen „Tabstopp“. Beträge haben einen Dezimal**punkt**. Prüfer verwenden meist das Prüfprogramm IDEA, das die Dateien direkt liest.

### Was im ZIP steht

| Datei | Inhalt |
|---|---|
| `LIESMICH.txt` | Firma, Zeitraum, Kassen, Vollständigkeitskontrolle, Liste aller Dateien mit Zeilenzahl und Prüfsumme |
| `Datensatzbeschreibung.txt` | Bedeutung und Datentyp jeder Spalte |
| `E131_Beschreibung.txt` | Beschreibung der Einrichtung nach § 131 BAO, mit Ihren Firmen- und Kassendaten |
| `bons.csv`, `bon_positionen.csv` | Alle Belege mit allen Positionen (Bezeichnung, Menge, Preis, Rabatt, Steuer) |
| `abschluesse.csv`, `kassenbuch.csv` | Tagesabschlüsse und Bargeldbewegungen |
| `protokoll.csv` | Journal aller Kassenvorgänge, auch **ohne** Beleg: abgebrochene Bons, gelöschte geparkte Bons, Kassenlade geöffnet, Freigaben per Manager-PIN |
| `nullbelege.csv`, `rksv_*.csv` | Nullbelege, Registrierung, Ausfälle der Signatureinrichtung |
| `messen.csv`, `messe_mobilbelege.csv` | Messe-Einsätze und Belege vom Handgerät |
| `gutscheine.csv`, `gutschein_buchungen.csv` | Gutscheine, die an der Kasse verkauft oder eingelöst wurden |
| `kassen.csv`, `benutzer.csv`, `artikelgruppen.csv`, `partner.csv` | Kleine Stammdaten zum Lesen der Schlüssel |
| `DEP_<Kassen-ID>_<Datum>.json` | DEP nach § 7 RKSV je Kasse mit Signatur |

Nicht enthalten sind Artikelstammdaten (Bezeichnung, EAN und Artikelnummer stehen ohnehin auf jeder Position) und Kundendaten (Datenschutz, nur die interne Kundennummer). Verlangt der Prüfer mehr, z. B. Rechnungen aus dem Online-Shop, kommt das aus dem [Buchhaltungs-Export](buchhaltung.html).

### Vollständigkeitskontrolle lesen

In LIESMICH.txt steht je Kasse:

| Zeile | Bedeutung |
|---|---|
| **Belege** | Anzahl der Verkaufs- und Stornobelege, erste und letzte Nummer |
| **Summe brutto** | Summe aller Belege im Zeitraum (Stornos zählen negativ) |
| **Nummernfolge** | „lückenlos“ oder die Liste der **fehlenden** Nummern. Verkauf und Storno teilen sich einen Zähler je Kasse und Jahr. |
| **Tagesabschlüsse** | Anzahl der Z-Bons, erste und letzte Nummer, lückenlos oder fehlende Nummern |

Steht dort **FEHLEND**, klären Sie das, bevor Sie den Export abgeben: Melden Sie sich beim Support. Eine fehlende Nummer muss erklärbar sein (z. B. Testbelege vor der Inbetriebnahme).

## DEP (§ 7 RKSV) holen

Das DEP führt die Signatureinrichtung (BFR) selbst, getrennt von NAHTLOS. Es enthält jeden signierten Beleg seit der Inbetriebnahme und lässt sich mit dem Prüfwerkzeug des BMF prüfen. Ein kürzerer Zeitraum lässt sich nur im BFR-Programm selbst einstellen; der Prüfer filtert sonst selbst.

1. Kasse → **🔏 RKSV** → Kasten **DEP-Export für die Finanzprüfung**.
2. Bei der Kasse [[⬇ DEP herunterladen]]. Datei: `DEP_<Kassen-ID>_<Datum>.json`.

Beim § 131-Export mit Häkchen **DEP vom BFR dazulegen** ist das DEP schon im ZIP.

### DEP direkt am Gerät holen

Erreicht NAHTLOS die Signatureinrichtung nicht (z. B. Messe-Laptop ausgeschaltet oder in einem anderen Netz), zeigt die Seite einen Hinweis. Dann:

1. Den PC einschalten, an dem der BFR läuft (die Kasse mit der Signaturkarte).
2. Dort im Browser `http://127.0.0.1:8787/control/export` aufrufen. Der Browser speichert die Datei `DEP.json`.
3. Die Datei mit ins ZIP bzw. auf den USB-Stick legen.

!!! achtung "DEP vierteljährlich sichern"
    Die RKSV verlangt, das DEP mindestens **vierteljährlich** auf einem externen Datenträger zu sichern. Am einfachsten: Anfang Jänner, April, Juli und Oktober **⬇ DEP herunterladen** und die Datei auf den Sicherungsdatenträger bzw. einen USB-Stick legen, der nicht am Kassen-PC steckt.

## Die Finanzpolizei ist im Geschäft

Bei einer unangekündigten Nachschau:

- **Sie oder eine beauftragte Person bedienen die Kasse.** Die Prüfer schauen zu und dürfen die Kasse nicht selbst bedienen.
- Die Prüfer machen oft einen **Testkauf** und prüfen den Beleg (QR-Code, Belegnummer). Den Beleg aus NAHTLOS bekommen sie wie jeder Kunde, gedruckt oder per QR-Code.
- Verlangen sie einen Export, gehen Sie wie oben vor: [Datenexport erstellen](#datenexport-erstellen-131-bao). Halten Sie dafür einen **leeren USB-Stick** im Geschäft bereit.
- Zeigen Sie auf Wunsch den **heutigen Kassenstand** (Kasse → 📊 Kassenstand) und das Kassenbuch. Ein Kassensturz geht über die Zählhilfe im Kassenstand.
- Fragen nach der Kasse selbst beantwortet die **E 131-Beschreibung** im ZIP (und ausgedruckt im Ordner).

## Jahresbeleg prüfen

Bei Registrierkassenpflicht muss der Jahresbeleg (der Nullbeleg Ende Dezember) **ausgedruckt, aufbewahrt und bis 15. Februar** mit der App **BMF Belegcheck** geprüft werden.

1. Am **letzten Verkaufstag des Jahres** nach dem letzten Verkauf: in der Kasse oben auf die grüne Anzeige **RKSV aktiv** tippen → [[Nullbon erstellen]].
2. Kasse → **🔏 RKSV** → **🧾 Nullbelege / Jahresbeleg** → beim neuesten Nullbeleg [[🖨 QR anzeigen / drucken]] → drucken.
3. Mit der App **BMF Belegcheck** (Zugangsdaten aus FinanzOnline, Menü Registrierkassen) den QR-Code scannen. Grünes Häkchen = in Ordnung.
4. Beleg samt Ergebnis (Bildschirmfoto der App) in den Ordner legen. Aufbewahrung sieben Jahre.

Die Signatureinrichtung erstellt Monats- und Jahresbelege zusätzlich selbst; sie stehen im DEP.

!!! wichtig "Ausfall der Signatureinrichtung"
    Fällt die Signatureinrichtung länger als 48 Stunden aus, muss das über FinanzOnline gemeldet werden. NAHTLOS weist ab 24 Stunden auf der RKSV-Seite rot darauf hin. Jeder Ausfall steht mit Beginn, Ende und betroffenen Belegnummern in der Historie und im Export.

## Vorsorge – solange keine Prüfung ist

| Wann | Was |
|---|---|
| **Jetzt einmal** | Probe-Export für das laufende Jahr erstellen und der Steuerberatung zeigen. E 131-Beschreibung ausdrucken und in den Kassenordner legen. |
| **Täglich** | Datensicherung des Servers (macht die Einrichtung automatisch; ab und zu prüfen, ob sie läuft). Tagesabschluss jeden Abend (fehlende holt NAHTLOS nachts nach). |
| **Vierteljährlich** | DEP herunterladen und extern sichern. |
| **Bis 15. Februar** | Jahresbeleg prüfen. |
| **Bei neuen Mitarbeitenden** | Eigenen Benutzer anlegen (nie gemeinsam anmelden), Rolle passend wählen, in die Kasse einweisen. |

Kassendaten werden in NAHTLOS nie gelöscht. Sie bleiben über die Aufbewahrungsfrist von sieben Jahren hinaus erhalten.

## Internes Kontrollsystem – Vorlage

Die Kassenrichtlinie erwartet, dass Sie die Abläufe im Betrieb kurz schriftlich festhalten. Ein bis zwei Seiten genügen. Gehen Sie diese Punkte durch und schreiben Sie auf, wie es bei Ihnen ist:

- **Wer kassiert?** Namen und Rollen; jede Person meldet sich mit eigenem Benutzer an.
- **Wechselgeld:** Anfangsbestand am Morgen, wer zählt am Abend, was passiert mit Differenzen (Kassenbuch: Einlage/Entnahme mit Grund).
- **Belege:** Jeder Kunde bekommt einen Beleg (gedruckt oder per QR-Code).
- **Storno und Rückgabe:** Storno nur am selben Tag; danach Rückgabe über die Kasse. Wer darf Geld auszahlen (Manager-PIN)?
- **Bon abbrechen:** nur, wenn der Kunde doch nicht kauft. Wird protokolliert.
- **Bargeld zur Bank:** Entnahme im Kassenbuch mit Datum und Betrag.
- **Messen und Märkte:** welche Variante (Handgerät, Papier, Messe-Kasse), wer erfasst nach.
- **Tagesabschluss:** wer macht ihn wann.
- **Datensicherung:** wo, wer prüft sie.
- **Datenexport:** wer kann ihn erstellen (Recht „Kasse schließen“), wo liegt der USB-Stick.
- **Schulung:** wann wurden Mitarbeitende eingewiesen. Unterschreiben lassen.

## Datensatzbeschreibung

Die Datensatzbeschreibung liegt jedem Export als `Datensatzbeschreibung.txt` bei. Hier dieselbe Beschreibung zum Nachschlagen, und als [Download (Text)](dateien/Datensatzbeschreibung.txt).

**Allgemein:** CSV, Zeichensatz UTF-8 mit BOM, Trennzeichen Tabulator, erste Zeile = Spaltennamen. Werte unverändert aus der Datenbank: Dezimalpunkt, Beträge in EUR brutto, Datum `JJJJ-MM-TT`, Datum/Zeit `JJJJ-MM-TT hh:mm:ss` (österreichische Ortszeit), leeres Feld = kein Wert. „→ datei.csv“ heißt: Schlüssel auf die Spalte `id` dieser Datei.

<!-- DATENSATZ:START -->
<details markdown="1"><summary><code>kassen.csv</code> – Kassen</summary>

Stammdaten der Kassen. Eine Zeile je Kasse, auch inaktive Kassen.

| Spalte | Bedeutung | Typ |
|---|---|---|
| `id` | Interner Schlüssel der Kasse (Verweis kasse_id in allen anderen Dateien) | Ganzzahl |
| `name` | Bezeichnung der Kasse | Text (bis 100) |
| `kasse_nr` | Kassennummer, Vorsilbe der Belegnummern (z. B. K1) | Text (bis 10) |
| `lager_id` | Lager, aus dem die Kasse verkauft (interner Schlüssel) | Ganzzahl |
| `modus` | online = Kasse am Server, offline = Messe-/Offline-Kasse | Auswahlwert |
| `ausgabe_format` | Belegausgabe: 80mm-Bondrucker, A4 oder Auswahl nach der Zahlung | Auswahlwert |
| `rksv_kassen_id` | Kassenidentifikationsnummer nach RKSV (bei FinanzOnline gemeldet) | Text (bis 50) |
| `bfr_url` | Netzwerkadresse der Signatureinrichtung (BFR) dieser Kasse | Text (bis 255) |
| `bfr_umsatzzaehler` | Stand des Umsatzzählers laut Kasse in EUR (zur Kontrolle, maßgeblich ist der Zähler im BFR) | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `bfr_aktiv_seit` | Beginn der Signierung (Inbetriebnahme der Signatureinrichtung) | Datum/Zeit JJJJ-MM-TT hh:mm:ss |
| `aktiv` | 1 = Kasse in Verwendung, 0 = stillgelegt | 0/1 |
| `bon_logo` | 1 = Logo auf dem Bon drucken | 0/1 |
| `erstellt_am` | Anlagezeitpunkt der Kasse | Datum/Zeit JJJJ-MM-TT hh:mm:ss |

</details>

<details markdown="1"><summary><code>rksv_registrierungen.csv</code> – RKSV-Registrierungen</summary>

Protokoll der Inbetriebnahme je Kasse (Meldung Signaturerstellungseinheit und Kasse bei FinanzOnline, Prüfung des Startbelegs). Die Meldung selbst erfolgt im Programm der Signatureinrichtung.

| Spalte | Bedeutung | Typ |
|---|---|---|
| `id` | Laufende Nummer | Ganzzahl |
| `kasse_id` | Kasse → kassen.csv | Ganzzahl |
| `rksv_kassen_id` | Gemeldete Kassenidentifikationsnummer | Text (bis 50) |
| `bfr_url` | Netzwerkadresse der Signatureinrichtung bei der Registrierung | Text (bis 255) |
| `uid_nummer` | UID-Nummer, auf die das Signaturzertifikat lautet | Text (bis 30) |
| `vertrauensdiensteanbieter` | Kennung des Vertrauensdiensteanbieters (z. B. AT1 = A-Trust) | Text (bis 50) |
| `zertifikat_seriennr_dez` | Seriennummer des Signaturzertifikats, dezimal | Text (bis 50) |
| `zertifikat_seriennr_hex` | Seriennummer des Signaturzertifikats, hexadezimal | Text (bis 50) |
| `zertifikat_gemeldet_am` | Zeitpunkt der Meldung der Signaturerstellungseinheit | Datum/Zeit JJJJ-MM-TT hh:mm:ss |
| `zertifikat_gueltig_bis` | Ablaufdatum des Zertifikats | Datum JJJJ-MM-TT |
| `kasse_gemeldet_am` | Zeitpunkt der Meldung der Kasse | Datum/Zeit JJJJ-MM-TT hh:mm:ss |
| `startbeleg_geprueft_am` | Zeitpunkt der Prüfung des Startbelegs | Datum/Zeit JJJJ-MM-TT hh:mm:ss |
| `startbeleg_inhalt` | Inhalt (QR-Code-Daten) des Startbelegs | Text (lang) |
| `abgeschlossen_am` | Registrierung abgeschlossen am | Datum/Zeit JJJJ-MM-TT hh:mm:ss |
| `benutzer_id` | Durchgeführt von → benutzer.csv | Ganzzahl |
| `erstellt_am` | Anlagezeitpunkt des Eintrags | Datum/Zeit JJJJ-MM-TT hh:mm:ss |

</details>

<details markdown="1"><summary><code>bons.csv</code> – Belege</summary>

Alle Belege der Kasse im Zeitraum: Verkauf, Storno, Zahlbelege für offene Rechnungen und die Belege der Tagesabschlüsse (Z-Bon) und Zwischenberichte (X-Bon). Ein Storno ist ein eigener Beleg mit negativen Beträgen; der stornierte Beleg bleibt unverändert erhalten.

| Spalte | Bedeutung | Typ |
|---|---|---|
| `id` | Interner Schlüssel des Belegs (Verweis bon_id) | Ganzzahl |
| `bon_nr` | Belegnummer. Verkauf: <Kasse>-<Jahr>-<laufende Nr.>, Storno: <Kasse>-S-<Jahr>-<laufende Nr.> (gleicher Zähler wie Verkauf, je Kasse und Jahr fortlaufend), Z-Bon: <Kasse>-Z-<Nr.> (eigener Zähler), X-Bon: <Kasse>-X-<Datum>-<Uhrzeit> | Text (bis 30) |
| `typ` | verkauf, storno, x_bon (Zwischenbericht), z_bon (Tagesabschluss) | Auswahlwert |
| `kasse_id` | Kasse → kassen.csv | Ganzzahl |
| `auftrag_id` | Zugehöriger Auftrag im Warenwirtschaftssystem (interner Spiegel-Auftrag, kein eigener Beleg) | Ganzzahl |
| `kunden_id` | Kunde (interner Schlüssel, leer = Laufkunde). Kundendaten sind aus Datenschutzgründen nicht im Export. | Ganzzahl |
| `zahlungsart` | bar, karte_extern (Bankomat/Kreditkarte über externes Terminal), gutschein, gutschein_ausgabe (Erstattung als Gutschein), kombi (Aufteilung, siehe bar_betrag/karten_betrag/gutschein_betrag) | Auswahlwert |
| `bruttobetrag` | Belegsumme brutto in EUR (inkl. Fremd- und Spendenanteil) | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `fremd_betrag` | Darin enthaltener Verkauf im Namen und auf Rechnung eines Partners (Fremdrechnung, nicht eigener Umsatz) | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `spende_betrag` | Darin enthaltene Spende (durchlaufend, nicht eigener Umsatz) | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `spende_bar` | Bar erhaltener Spendenanteil (kommt nicht in den Kassenstand, sondern in die Spendenlade) | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `gegeben` | Vom Kunden gegebener Betrag (Barzahlung) | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `rueckgeld` | Ausbezahltes Rückgeld | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `bar_betrag` | Baranteil bei Kombi- oder Gutscheinzahlung | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `karten_betrag` | Kartenanteil bei Kombizahlung | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `gutschein_code` | Code des eingelösten Gutscheins | Text (bis 100) |
| `gutschein_id` | Eingelöster bzw. ausgegebener Gutschein → gutscheine.csv | Ganzzahl |
| `gutschein_betrag` | Mit Gutschein bezahlter Betrag | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `rksv_signatur` | Ergebnis der Signatureinrichtung je Beleg (signierter Beleg bzw. Kennzeichnung „Sicherheitseinrichtung ausgefallen“). Leer bei X-/Z-Bon (nicht signaturpflichtig) und bei Belegen vor bfr_aktiv_seit. | Text (lang) |
| `rksv_qr` | Inhalt des maschinenlesbaren Codes (QR-Code) laut RKSV, wie auf dem Beleg gedruckt | Text (bis 500) |
| `steuer_a` | RKSV-Steuergruppe A: Bruttobetrag mit Normalsteuersatz 20 % | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `steuer_b` | RKSV-Steuergruppe B: Bruttobetrag mit ermäßigtem Satz 10 % | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `steuer_c` | RKSV-Steuergruppe C: Bruttobetrag mit ermäßigtem Satz 13 % | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `steuer_d` | RKSV-Steuergruppe D: Bruttobetrag mit 0 % (steuerfrei, z. B. Zahlbelege, Gutscheinverkauf) | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `steuer_e` | RKSV-Steuergruppe E: Bruttobetrag mit besonderem Steuersatz | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `signiert_am` | Zeitpunkt der Signatur | Datum/Zeit JJJJ-MM-TT hh:mm:ss |
| `benutzer_id` | Kassier → benutzer.csv | Ganzzahl |
| `erstellt_am` | Belegdatum und -uhrzeit | Datum/Zeit JJJJ-MM-TT hh:mm:ss |
| `storniert` | 1 = dieser Beleg wurde durch einen Storno-Beleg aufgehoben | 0/1 |
| `storno_von_id` | Nur bei Storno-Belegen: der stornierte Beleg → bons.csv id | Ganzzahl |
| `gedruckt` | 1 = Beleg wurde gedruckt | 0/1 |
| `notiz` | Vermerk auf dem Beleg (z. B. „Nacherfassung Messe-Beleg Nr. …“) | Text (bis 500) |
| `web_auftrag_id` | An der Kasse abgeholter bzw. bezahlter Online-Auftrag (interner Schlüssel) | Ganzzahl |
| `messe_sync_id` | Nacherfassung einer Messe → messen.csv | Ganzzahl |
| `handbeleg_nr` | Nummer des nacherfassten Handbelegs bzw. Handgeräte-Belegs | Text (bis 30) |
| `handbeleg_datum` | Datum des nacherfassten Handbelegs | Datum JJJJ-MM-TT |
| `paperless_hochgeladen_am` | Beleg wurde elektronisch (QR-Code zum Abholen) bereitgestellt am | Datum/Zeit JJJJ-MM-TT hh:mm:ss |
| `paperless_abgerufen_am` | Erster Abruf des elektronischen Belegs durch den Kunden | Datum/Zeit JJJJ-MM-TT hh:mm:ss |

</details>

<details markdown="1"><summary><code>bon_positionen.csv</code> – Belegpositionen</summary>

Einzelne Zeilen jedes Belegs aus bons.csv (handelsübliche Bezeichnung, Menge, Preis). Zeilensumme = menge × einzelpreis_brutto × (1 − rabatt_prozent/100).

| Spalte | Bedeutung | Typ |
|---|---|---|
| `id` | Laufende Nummer | Ganzzahl |
| `bon_id` | Beleg → bons.csv | Ganzzahl |
| `block` | Art der Zeile: auftrag (Ware eines abgeholten Auftrags), addon (zusätzlich verkauft), storno, retour (Rückgabe, negative Menge), gutschein_kauf (Gutschein verkauft), gutschein_verkauf, zahlung (Zahlung auf offene Rechnung, 0 %) | Auswahlwert |
| `web_auftrag_id` | Zugehöriger Online-Auftrag (interner Schlüssel) | Ganzzahl |
| `fremd_beleg_nr` | Bezahlte Fremdrechnung (z. B. Rechnungsnummer aus dem Vorgängersystem) | Text (bis 40) |
| `artikel_id` | Artikel (interner Schlüssel; leer bei freier Eingabe) | Ganzzahl |
| `artikel_gruppe_id` | Warengruppe mit Erlöskonto → artikelgruppen.csv | Ganzzahl |
| `partner_id` | Partner bei Partnerware → partner.csv | Ganzzahl |
| `partner_modus` | kommission, fremdrechnung (im Namen des Partners) oder spende | Auswahlwert |
| `bezeichnung` | Handelsübliche Bezeichnung wie auf dem Beleg | Text (bis 300) |
| `ean` | EAN/GTIN des Artikels | Text (bis 50) |
| `menge` | Menge (negativ bei Rückgabe/Storno) | Zahl, 3 Nachkommastellen, Dezimalpunkt |
| `einzelpreis_brutto` | Einzelpreis brutto in EUR | Zahl, 4 Nachkommastellen, Dezimalpunkt |
| `preis_vorher_brutto` | Ursprünglicher Einzelpreis vor Aktion oder Preisänderung an der Kasse | Zahl, 4 Nachkommastellen, Dezimalpunkt |
| `mengen_aktion_id` | Angewendete Mengen-Aktion (z. B. „3 für 2“) | Ganzzahl |
| `aktion_hinweis` | Text der Aktion wie auf dem Beleg | Text (bis 60) |
| `rabatt_prozent` | Rabatt in Prozent auf diese Zeile (Zeilen- oder Bonrabatt) | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `steuer_prozent` | Umsatzsteuersatz in Prozent | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `charge` | Charge (Färbepartie) des verkauften Garns | Text (bis 100) |
| `sort_order` | Reihenfolge der Zeile auf dem Beleg | Ganzzahl |
| `artikelnummer` | Artikelnummer (aus dem Artikelstamm dazugelesen) | Text |

</details>

<details markdown="1"><summary><code>bon_auftraege.csv</code> – Beleg ↔ Auftrag</summary>

Welche Aufträge mit einem Beleg abgeholt oder bezahlt wurden (Sammelabholung: mehrere Aufträge auf einem Beleg).

| Spalte | Bedeutung | Typ |
|---|---|---|
| `id` | Laufende Nummer | Ganzzahl |
| `bon_id` | Beleg → bons.csv | Ganzzahl |
| `auftrag_id` | Auftrag (interner Schlüssel) | Ganzzahl |
| `vorher_bezahlt` | 1 = Auftrag war schon bezahlt (z. B. online), an der Kasse nur übergeben | 0/1 |

</details>

<details markdown="1"><summary><code>kassenbuch.csv</code> – Kassenbuch</summary>

Bargeldbewegungen ohne Verkauf: Anfangsbestand, Einlagen, Entnahmen (Kassensturzfähigkeit).

| Spalte | Bedeutung | Typ |
|---|---|---|
| `id` | Laufende Nummer | Ganzzahl |
| `typ` | anfangsbestand, einlage, entnahme | Auswahlwert |
| `betrag` | Betrag in EUR | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `notiz` | Grund / Vermerk | Text (bis 500) |
| `kasse_id` | Kasse → kassen.csv | Ganzzahl |
| `bon_id` | Zugehöriger Beleg, falls vorhanden → bons.csv | Ganzzahl |
| `benutzer_id` | Erfasst von → benutzer.csv | Ganzzahl |
| `erstellt_am` | Zeitpunkt | Datum/Zeit JJJJ-MM-TT hh:mm:ss |

</details>

<details markdown="1"><summary><code>abschluesse.csv</code> – Tagesabschlüsse</summary>

Tagesabschlüsse (Z) und Zwischenberichte (X). Ein Z-Abschluss umfasst lückenlos die Zeit seit dem vorigen Z-Abschluss; für denselben Zeitraum ist kein zweiter möglich. Die Spalte daten enthält alle Abschlusswerte als JSON (Kennzahlen, Zahlungsarten, Steuer je Satz, Umsatz je Warengruppe, erste/letzte Belegnummer, Nacherfassungen, Partnerumsätze).

| Spalte | Bedeutung | Typ |
|---|---|---|
| `id` | Laufende Nummer | Ganzzahl |
| `bon_id` | Beleg des Abschlusses (Z-/X-Bon) → bons.csv | Ganzzahl |
| `kasse_id` | Kasse → kassen.csv | Ganzzahl |
| `kassierer_id` | Erstellt von → benutzer.csv | Ganzzahl |
| `typ` | z = Tagesabschluss, x = Zwischenbericht | Auswahlwert |
| `datum` | Abschlusstag | Datum JJJJ-MM-TT |
| `bis_zeitpunkt` | Ende des abgeschlossenen Zeitraums | Datum/Zeit JJJJ-MM-TT hh:mm:ss |
| `kassenstand` | Gezählter bzw. errechneter Kassenstand in EUR | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `daten` | Vollständige Abschlusswerte als JSON (siehe Inhalt) | Text (lang) |
| `erstellt_am` | Zeitpunkt der Erstellung | Datum/Zeit JJJJ-MM-TT hh:mm:ss |

</details>

<details markdown="1"><summary><code>nullbelege.csv</code> – Nullbelege</summary>

Signierte Nullbelege (Monatsbeleg und manuell ausgelöste Kontroll-Nullbelege). Start-, Jahres- und Sammelbelege erstellt die Signatureinrichtung selbst; sie stehen im DEP.

| Spalte | Bedeutung | Typ |
|---|---|---|
| `id` | Laufende Nummer | Ganzzahl |
| `kasse_id` | Kasse → kassen.csv | Ganzzahl |
| `monat` | Monat, für den der Nullbeleg gilt (JJJJ-MM) | Text (7) |
| `beleg_nr` | Belegnummer (eigener Nummernkreis) | Text (bis 50) |
| `ausgeloest_durch` | automatisch (Monatsbeleg) oder manuell | Auswahlwert |
| `rksv_signatur` | Ergebnis der Signatureinrichtung | Text (bis 255) |
| `rksv_qr` | Inhalt des QR-Codes laut RKSV | Text (bis 500) |
| `benutzer_id` | Ausgelöst von → benutzer.csv (leer = automatisch) | Ganzzahl |
| `erstellt_am` | Zeitpunkt | Datum/Zeit JJJJ-MM-TT hh:mm:ss |
| `signiert_am` | Zeitpunkt der Signatur | Datum/Zeit JJJJ-MM-TT hh:mm:ss |

</details>

<details markdown="1"><summary><code>rksv_ausfaelle.csv</code> – Ausfälle der Signatureinrichtung</summary>

Zeiträume, in denen die Signatureinrichtung nicht erreichbar oder ausgefallen war (Ausfall-Episoden).

| Spalte | Bedeutung | Typ |
|---|---|---|
| `id` | Laufende Nummer (Verweis ausfall_id) | Ganzzahl |
| `kasse_id` | Kasse → kassen.csv | Ganzzahl |
| `erste_erkennung_am` | Beginn des Ausfalls (erste Erkennung) | Datum/Zeit JJJJ-MM-TT hh:mm:ss |
| `letzte_erkennung_am` | Letzte Erkennung während des Ausfalls | Datum/Zeit JJJJ-MM-TT hh:mm:ss |
| `geloest_am` | Ende des Ausfalls (leer = noch offen) | Datum/Zeit JJJJ-MM-TT hh:mm:ss |
| `anzahl_ereignisse` | Anzahl der Ereignisse → rksv_ausfall_ereignisse.csv | Ganzzahl |

</details>

<details markdown="1"><summary><code>rksv_ausfall_ereignisse.csv</code> – Ausfall-Ereignisse</summary>

Einzelereignisse je Ausfall mit den betroffenen Belegnummern.

| Spalte | Bedeutung | Typ |
|---|---|---|
| `id` | Laufende Nummer | Ganzzahl |
| `ausfall_id` | Ausfall → rksv_ausfaelle.csv | Ganzzahl |
| `typ` | dienst_nicht_erreichbar oder sicherheitseinrichtung_ausgefallen | Auswahlwert |
| `bon_nr` | Betroffene Belegnummer | Text (bis 50) |
| `anzahl_versuche` | Anzahl der Signaturversuche | Ganzzahl |
| `aufgetreten_am` | Zeitpunkt | Datum/Zeit JJJJ-MM-TT hh:mm:ss |

</details>

<details markdown="1"><summary><code>messen.csv</code> – Messe-Einsätze</summary>

Einsätze außerhalb des Geschäfts: elektronisch (Offline-Kasse mit eigener Signatureinrichtung), papier (Handbelege, danach einzeln nacherfasst) und mobil (Handgerät ohne Signatureinrichtung, Belege danach nacherfasst, siehe messe_mobilbelege.csv).

| Spalte | Bedeutung | Typ |
|---|---|---|
| `id` | Laufende Nummer (Verweis messe_sync_id) | Ganzzahl |
| `kasse_id` | Kasse → kassen.csv | Ganzzahl |
| `lager_id` | Messelager (interner Schlüssel) | Ganzzahl |
| `typ` | pre = Vorbereitung, post = Rückkehr | Auswahlwert |
| `variante` | elektronisch, papier oder mobil | Auswahlwert |
| `status` | vorbereitet, abgeschlossen, fehler | Auswahlwert |
| `artikel_count` | Anzahl mitgenommener Artikel | Ganzzahl |
| `bon_count` | Anzahl Belege | Ganzzahl |
| `umsatz` | Umsatz in EUR | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `notiz` | Vermerk | Text (bis 500) |
| `differenz_begruendung` | Begründung einer Differenz beim Messe-Abschluss | Text (bis 500) |
| `benutzer_id` | Durchgeführt von → benutzer.csv | Ganzzahl |
| `erstellt_am` | Angelegt am | Datum/Zeit JJJJ-MM-TT hh:mm:ss |
| `abgeschlossen_am` | Abgeschlossen am | Datum/Zeit JJJJ-MM-TT hh:mm:ss |
| `rueckkehr_am` | Rückkehr gebucht am | Datum/Zeit JJJJ-MM-TT hh:mm:ss |

</details>

<details markdown="1"><summary><code>messe_mobilbelege.csv</code> – Handgeräte-Belege (Messe)</summary>

Belege, die auf einer Messe am Handgerät ohne Signatureinrichtung erteilt wurden, fortlaufend nummeriert je Messe und Gerät. Jeder Beleg wird danach in der Kasse als signierter Beleg nacherfasst (Verweis bon_id, dort handbeleg_nr).

| Spalte | Bedeutung | Typ |
|---|---|---|
| `id` | Laufende Nummer | Ganzzahl |
| `sync_id` | Messe → messen.csv | Ganzzahl |
| `beleg_nr` | Belegnummer am Handgerät | Text (bis 30) |
| `geraet` | Gerätekennung | Text (bis 10) |
| `beleg_zeit` | Zeitpunkt des Verkaufs am Handgerät | Datum/Zeit JJJJ-MM-TT hh:mm:ss |
| `zahlungsart` | bar oder karte_extern | Auswahlwert |
| `bruttobetrag` | Belegsumme brutto in EUR | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `daten` | Vollständiger Beleg vom Handgerät als JSON (Positionen, Preise, Steuer) | Text (lang) |
| `hochgeladen_am` | Vom Handgerät übertragen am | Datum/Zeit JJJJ-MM-TT hh:mm:ss |
| `hochgeladen_von` | Übertragen von → benutzer.csv | Ganzzahl |
| `bon_id` | Nacherfasster, signierter Beleg → bons.csv | Ganzzahl |
| `nacherfasst_am` | Nacherfasst am | Datum/Zeit JJJJ-MM-TT hh:mm:ss |

</details>

<details markdown="1"><summary><code>gutschein_buchungen.csv</code> – Gutschein-Buchungen</summary>

Bewegungen auf Gutscheinen, die von einem Beleg dieses Exports ausgelöst wurden (Verkauf, Einlösung, Erstattung).

| Spalte | Bedeutung | Typ |
|---|---|---|
| `id` | Laufende Nummer | Ganzzahl |
| `gutschein_id` | Gutschein → gutscheine.csv | Ganzzahl |
| `auftrag_id` | Zugehöriger Auftrag (interner Schlüssel) | Ganzzahl |
| `kassen_bon_id` | Beleg → bons.csv | Ganzzahl |
| `betrag` | Betrag in EUR: negativ = Einlösung, positiv = Aufladung/Erstattung | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `kanal` | kasse, erp oder woocommerce (Online-Shop) | Auswahlwert |
| `notiz` | Vermerk | Text (bis 255) |
| `benutzer_id` | Gebucht von → benutzer.csv | Ganzzahl |
| `erstellt_am` | Zeitpunkt | Datum/Zeit JJJJ-MM-TT hh:mm:ss |

</details>

<details markdown="1"><summary><code>gutscheine.csv</code> – Gutscheine</summary>

Gutscheine, die in den Belegen oder Gutschein-Buchungen dieses Exports vorkommen (ohne Empfängerdaten).

| Spalte | Bedeutung | Typ |
|---|---|---|
| `id` | Interner Schlüssel (Verweis gutschein_id) | Ganzzahl |
| `code` | Gutschein-Code | Text (bis 30) |
| `betrag` | Ausgestellter Betrag in EUR | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `restguthaben` | Aktuelles Restguthaben in EUR (Stand beim Export) | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `gueltig_bis` | Gültig bis | Datum JJJJ-MM-TT |
| `status` | aktiv, teilweise, eingeloest, abgelaufen, storniert | Auswahlwert |
| `kanal_erstellt` | Wo ausgestellt: kasse, erp, woocommerce, manuell | Auswahlwert |
| `auftrag_id_ursprung` | Auftrag/Beleg, aus dem der Gutschein entstand (Kauf oder Erstattung) | Ganzzahl |
| `erstellt_am` | Ausgestellt am | Datum/Zeit JJJJ-MM-TT hh:mm:ss |

</details>

<details markdown="1"><summary><code>protokoll.csv</code> – Protokoll (Journal der Kasse)</summary>

Fortlaufendes, im Programm nicht änderbares Protokoll aller Kassenvorgänge, auch derjenigen, die zu keinem Beleg geführt haben: abgebrochene Bons (mit Positionen und Betrag), gelöschte geparkte Bons, Öffnen der Kassenlade ohne Verkauf, Stornos, Kassenbuch, Tagesabschlüsse, Freigaben per Manager-PIN, Ausfälle der Signatureinrichtung, Registrierung, Exporte.

| Spalte | Bedeutung | Typ |
|---|---|---|
| `id` | Laufende Nummer (fortlaufend über das ganze System) | Ganzzahl |
| `erstellt_am` | Zeitpunkt | Datum/Zeit JJJJ-MM-TT hh:mm:ss |
| `benutzer_id` | Benutzer → benutzer.csv | Ganzzahl |
| `aktion` | Vorgang, z. B. kasse.bon.erstellt, kasse.bon.storniert, kasse.bon_abbrechen, kasse.bon_geparkt, kasse.bon_geparkt_geholt, kasse.kassenlade, kasse.kassenbuch.einlage/entnahme, kasse.z_bon, kasse.bfr.ausfall_begonnen/geloest, manager_override, kasse.rksv.dep_export, kasse.rksv.pruefexport | Text (bis 255) |
| `referenz_tabelle` | Bezugstabelle: kassen → kassen.csv, kassen_bons → bons.csv, kassen_abschluesse → abschluesse.csv, bfr_ausfaelle → rksv_ausfaelle.csv | Text (bis 50) |
| `referenz_id` | Schlüssel in der Bezugstabelle | Ganzzahl |
| `details` | Einzelheiten als JSON (bei kasse.bon_abbrechen: quelle, summe, positionen mit Artikelnummer, Bezeichnung, Menge, Summe) | Text (lang) |
| `stufe` | info, warn, error | Auswahlwert |

</details>

<details markdown="1"><summary><code>artikelgruppen.csv</code> – Warengruppen</summary>

Warengruppen mit Erlöskonto (Schlüssel artikel_gruppe_id in bon_positionen.csv).

| Spalte | Bedeutung | Typ |
|---|---|---|
| `id` | Interner Schlüssel | Ganzzahl |
| `konto_nr` | Erlöskonto in der Buchhaltung | Text (bis 10) |
| `name` | Bezeichnung | Text (bis 100) |
| `standard_steuer_prozent` | Üblicher Steuersatz der Gruppe | Zahl, 2 Nachkommastellen, Dezimalpunkt |
| `aktiv` | 1 = in Verwendung | 0/1 |

</details>

<details markdown="1"><summary><code>benutzer.csv</code> – Benutzer</summary>

Benutzer und Kassiere (ohne Passwörter).

| Spalte | Bedeutung | Typ |
|---|---|---|
| `id` | Interner Schlüssel (Verweis benutzer_id, kassierer_id) | Ganzzahl |
| `username` | Anmeldename | Text (bis 255) |
| `formularname` | Angezeigter Name | Text (bis 255) |
| `aktiv` | 1 = aktiv, 0 = gesperrt (Benutzer werden nie gelöscht) | 0/1 |

</details>

<details markdown="1"><summary><code>partner.csv</code> – Partner</summary>

Partner, deren Ware an der Kasse verkauft wird (Kommission, Verkauf im fremden Namen, Spende).

| Spalte | Bedeutung | Typ |
|---|---|---|
| `id` | Interner Schlüssel (Verweis partner_id) | Ganzzahl |
| `name` | Name | Text (bis 200) |
| `typ` | fremdrechnung, kommission oder spende | Auswahlwert |
| `uid_nummer` | UID-Nummer des Partners | Text (bis 30) |
| `kleinunternehmer` | 1 = Partner ist Kleinunternehmer | 0/1 |

</details>

<!-- DATENSATZ:ENDE -->

## Beschreibung der Einrichtung (E 131)

Die Kassenrichtlinie verlangt eine Beschreibung, wie die Kasse die vollständige und unveränderbare Aufzeichnung sicherstellt („E 131“). Jeder Export enthält sie mit Ihren Firmen- und Kassendaten als `E131_Beschreibung.txt`. Drucken Sie sie aus und legen Sie sie in den Kassenordner. Hier der Wortlaut zum Nachlesen, und als [Download (Text)](dateien/E131_Beschreibung_Muster.txt).

<!-- E131:START -->
<details markdown="1"><summary>Wortlaut der E 131-Beschreibung anzeigen</summary>

<pre class="e131">BESCHREIBUNG DER EINRICHTUNG NACH § 131 ABS. 2 UND 3 BAO (E 131)
Kassensystem NAHTLOS – Kassenmodul
=================================================================

Hersteller:     Indranet, Karl Indra, Fliegergasse 49, 2700 Wiener Neustadt
Software:       NAHTLOS 1.0.50 (ERP mit Kassenmodul)
Betreiber:      (Ihr Unternehmen – im Export automatisch eingesetzt)
Kassen:         (Ihre Kassen mit RKSV-Kassen-ID – im Export automatisch eingesetzt)
Stand:          22.12.2026


1. KASSENTYP
------------
NAHTLOS ist ein PC-Kassensystem auf Basis einer SQL-Datenbank (MariaDB) mit Bedienung im
Webbrowser. Die Daten liegen auf einem Server des Betreibers im Geschäftsnetz. Nach der
Kassenrichtlinie 2012 (Abschnitt 4) entspricht das System dem Kassentyp 3.

Bei Registrierkassenpflicht ist jede Kasse mit einer Signatureinrichtung nach der
Registrierkassensicherheitsverordnung (RKSV) verbunden: dem Programm BFR (Hersteller BONit)
mit einer Signaturkarte eines Vertrauensdiensteanbieters. Signaturerstellungseinheit und
Kasse sind bei FinanzOnline gemeldet, der Startbeleg ist geprüft.


2. ERFASSUNG, BELEGE, NUMMERIERUNG
----------------------------------
2.1 Jeder abgeschlossene Barumsatz erzeugt einen Beleg mit den Angaben nach § 132a Abs. 3 BAO.
    Der Beleg wird gedruckt (Bondrucker 80 mm oder A4) oder dem Kunden elektronisch über einen
    QR-Code bereitgestellt. Einen Verkauf ohne Beleg sieht das Programm nicht vor.

2.2 Belegnummern werden vom Programm vergeben und können nicht eingegeben oder geändert werden:
    Verkauf und Storno haben je Kasse und Kalenderjahr einen gemeinsamen, fortlaufenden Zähler
    (z. B. K1-2026-000001, Storno K1-S-2026-000002). Tagesabschlüsse (Z) haben einen eigenen,
    fortlaufenden Zähler je Kasse, Zwischenberichte (X) eine Kennung aus Kasse, Datum und Uhrzeit.
    Eine fehlende Nummer ist dadurch sofort erkennbar.

2.3 Jeder Beleg wird mit allen Positionen gespeichert: handelsübliche Bezeichnung, EAN,
    Artikelnummer, Menge, Einzelpreis, ursprünglicher Preis bei Aktion oder Preisänderung,
    Rabatt, Steuersatz, Warengruppe, Charge, Kassier, Zeitpunkt, Zahlungsart und Aufteilung
    (bar, Karte, Gutschein).

2.4 Bei Registrierkassenpflicht wird jeder Beleg vor der Ausgabe an die Signatureinrichtung
    übergeben (Umsatzzähler, Signaturkette, maschinenlesbarer Code auf dem Beleg). Die
    Signatureinrichtung führt das Datenerfassungsprotokoll nach § 7 RKSV (DEP) selbständig und
    getrennt von der Datenbank der Kasse. Monats-, Jahres- und Sammelbelege nach einem Ausfall
    erstellt die Signatureinrichtung selbst; zusätzlich erstellt NAHTLOS je Monat einen
    signierten Nullbeleg.

2.5 Fällt die Signatureinrichtung aus, wird der Beleg mit dem Vermerk „Sicherheitseinrichtung
    ausgefallen“ erteilt. Beginn, Ende und betroffene Belegnummern jedes Ausfalls werden
    gespeichert; ab 24 Stunden weist das Programm auf die Meldepflicht (48 Stunden) hin.

2.6 Einen Trainings- oder Schulungsmodus gibt es nicht. Jeder Beleg ist ein echter Beleg.


3. UNVERÄNDERBARKEIT (ELEKTRONISCHES RADIERVERBOT)
--------------------------------------------------
3.1 Das Programm hat keine Funktion, mit der Belege, Belegpositionen, Kassenbuch-Einträge,
    Tagesabschlüsse, Nullbelege oder Protokolleinträge geändert oder gelöscht werden können.

3.2 Korrekturen sind nur durch neue Belege möglich:
    - Storno: eigener Beleg mit negativen Beträgen und Verweis auf den stornierten Beleg.
      Nur am selben Tag und solange der Beleg noch in keinem Tagesabschluss enthalten ist.
    - Danach nur als Rückgabe (Retoure): neuer Beleg mit negativer Menge. Eine Barauszahlung
      bei Rückgabe eines bezahlten Auftrags braucht das passende Recht oder die Freigabe
      per Manager-PIN (protokolliert).

3.3 Ein Tagesabschluss (Z) umfasst lückenlos den Zeitraum seit dem vorigen Tagesabschluss.
    Für einen bereits abgeschlossenen Zeitraum kann kein zweiter Tagesabschluss erstellt werden.
    Fehlende Tagesabschlüsse erstellt das System in der Nacht automatisch nach.

3.4 Vorgänge ohne Beleg werden protokolliert (Journal, Datei protokoll.csv im Export):
    abgebrochene Bons mit allen Positionen und Betrag, gelöschte und verworfene geparkte Bons,
    Öffnen der Kassenlade ohne Verkauf, Freigaben per Manager-PIN, Einlagen und Entnahmen,
    Stornos, Tagesabschlüsse, Ausfälle der Signatureinrichtung. Das Protokoll ist fortlaufend
    nummeriert und im Programm nicht änderbar. Eine Erfassung, die vor dem Abschluss wieder
    entfernt wird (einzelne Zeile vor dem Bezahlen), gilt nicht als Geschäftsfall.

3.5 Eine Datensicherung kann im Programm nur zurückgespielt werden, wenn seit der Sicherung
    kein Kassenbeleg und kein Nullbeleg entstanden ist. Damit können signierte Belege nicht
    durch Zurückspielen verloren gehen.

3.6 Zugriff auf Datenbank und Server hat nur der Betreiber bzw. dessen IT-Betreuung.
    Eine Veränderung unter Umgehung des Programms wäre erkennbar durch:
    - die Signaturkette und den Umsatzzähler der getrennt geführten Signatureinrichtung (DEP),
    - die fortlaufenden Beleg-, Tagesabschluss- und Protokollnummern,
    - die ausgehändigten Belege und die Tagesabschlüsse mit erster und letzter Belegnummer.


4. TAGESABSCHLUSS UND KASSENSTURZ
---------------------------------
Der Tagesabschluss enthält Firmenname, Kasse, Zeitraum, erste und letzte Belegnummer,
Anzahl der Belege, Umsatz je Zahlungsart, Umsatzsteuer je Steuersatz (netto, Steuer, brutto),
Umsatz je Warengruppe, Stornos, Einlagen und Entnahmen, Nacherfassungen, Partnerumsätze
(Verkauf im fremden Namen, Spenden) und den Kassenstand. Einlagen, Entnahmen und der
Anfangsbestand werden im Kassenbuch erfasst; der Kassenstand ist jederzeit rechnerisch
nachvollziehbar (Kassensturzfähigkeit).


5. VERKAUF AUSSERHALB DES GESCHÄFTS (MESSE)
------------------------------------------
- Offline-Kasse: eigene Kasse mit eigener Signatureinrichtung am Messegerät.
- Papier: Handbelege mit fortlaufender Nummer, danach einzeln als signierte Belege nacherfasst
  (Vermerk mit Handbeleg-Nummer und -Datum).
- Handgerät: Belege ohne Signatureinrichtung, fortlaufend nummeriert je Messe und Gerät,
  danach als signierte Belege nacherfasst (Verweis in messe_mobilbelege.csv).


6. BERECHTIGUNGEN
-----------------
Jeder Benutzer meldet sich persönlich an; jeder Beleg und jeder Protokolleintrag trägt den
Benutzer. Rechte werden über Rollen vergeben (z. B. Kassier, Manager). Tagesabschluss,
Kassenbuch und die Datenexporte erfordern das Recht „Kasse schließen“. Benutzer werden nicht
gelöscht, sondern gesperrt.


7. DATENEXPORT UND AUFBEWAHRUNG
-------------------------------
7.1 Der Betreiber kann die Exporte jederzeit selbst erstellen (Kasse → RKSV):
    - Datenexport nach § 131 BAO: ZIP mit allen Kassendaten eines Zeitraums als CSV-Dateien,
      mit Datensatzbeschreibung, Prüfsummen (SHA-256) und Vollständigkeitskontrolle der
      Belegnummern.
    - DEP nach § 7 RKSV: direkt aus der Signatureinrichtung im vorgeschriebenen JSON-Format,
      prüfbar mit dem Prüfwerkzeug des BMF.

7.2 Kassendaten werden im Programm nicht gelöscht; sie bleiben mindestens für die
    Aufbewahrungsfrist von sieben Jahren (§ 132 BAO) verfügbar. Für die tägliche Sicherung
    der Datenbank auf einen getrennten Datenträger ist der Betreiber verantwortlich.


8. ERKLÄRUNG DES HERSTELLERS
----------------------------
Durch die beschriebenen Maßnahmen (fortlaufende Nummerierung, keine Änderungs- oder
Löschfunktion, Korrektur nur durch neue Belege, Protokoll aller Vorgänge ohne Beleg,
getrennt geführte Signatureinrichtung nach RKSV) ist das System im Auslieferungszustand
als sicher im Sinne des § 131 BAO anzusehen.

Indranet, Karl Indra
</pre>

</details>
<!-- E131:ENDE -->
