# Auffälligkeiten beim Schreiben des Online-Handbuchs

Gesammelt beim Durchklicken der Demo (Stand 1.0.38, Dezember 2026). Zum gemeinsamen Durchgehen. ✅ = erledigt (mit Version/Commit). #23 und #47 sind derselbe Punkt.

Spalte **Art:** Fehler = funktioniert falsch · Optik = Darstellung/Lesbarkeit · Text = Begriffe/Sprache · Demo = nur die Demo-Daten · Idee = Vorschlag

| # | Wo | Was | Art |
|---|---|---|---|
| 1 | Kasse → Bon-Journal | Betragsspalte in sehr hellem Grau, kaum lesbar | Optik ✅ 1.0.39 |
| 2 | Kasse → Kassenbuch | „Einlage“ / „Entnahme“ in der Liste fast unsichtbar | Optik ✅ 1.0.39 |
| 3 | Auftrag → Bereich Dokumente | Knöpfe sehen ungestaltet aus (wie rohe Browser-Knöpfe) | Optik ✅ 1.0.39 |
| 4 | Demo → Kassenstand | ca. 98.800 € in der Lade – Generator bucht nie Entnahmen | Demo ✅ Generator |
| 5 | Statuszeile unten | zeigt v1.0.23 – `erp/VERSION` im Repo nicht nachgezogen | Fehler ✅ 1.0.39 (9e74bb3) |
| 6 | Dashboard → Umsatz-Vergleich | Monatsname „December“ auf Englisch (Kachel + Balken) | Text ✅ 1.0.39 |
| 7 | Dashboard | „Kunden-Rechnungen: 31 offene Rechnungen“ und „Offene Rechnungen: 9 Rechnungen“ nebeneinander – zählen Verschiedenes (offene Aufträge vs. offene Rechnungsbelege), für Laien verwirrend | Text ✅ 1.0.39 |
| 8 | Artikelliste | Knöpfe „alle zuklappen“ und „Suchen“ sehen roh aus (Browser-Standard) – gleiches Muster wie #3; auch Kundenliste „Suchen“, Gutscheine „Filtern“ | Optik ✅ 1.0.39 |
| 9 | Artikelliste | System-Artikel „Diverses (Kasse)“ und „Fachmiete“ stehen in der normalen Liste mit rotem „Kein Kat.“ – wirkt wie ein Fehler | Idee ✅ 1.0.39 |
| 10 | Artikel (Vater) Kopf | Vater zeigt „Bestand: 0“ in Rot, obwohl die Farben zusammen 1.498 haben (Liste zeigt 1.498) | Fehler ✅ 1.0.39 (47edb6f) |
| 11 | Artikel → Preise | Grundpreis „13,00 € / 100 g“ – bei Garn soll laut Preisauszeichnung je kg gezeigt werden (Shop + Schild tun das) | Text ✅ 1.0.39 |
| 12 | Artikel → Preise | Überschrift „SALE-Override“ – Fachwort, für Laien unklar (Vorschlag: „Sale-Preis“) | Text ✅ 1.0.39 |
| 13 | Demo → Merkmale | „Nadelstärke (Garn)“ und „Maschenprobe“ leer, aber „Maschenprobe/10 cm“ gesetzt – Generator setzt sie nicht | Demo ✅ Generator |
| 14 | Lager → Übersicht | Bestand mit 3 Nachkommastellen: „7.000“, „585.000“ – liest sich wie sieben- bzw. fünfhundertfünfundachtzigtausend | Fehler ✅ 1.0.39 (56a2f48) |
| 15 | Lager → Übersicht | keine Suche/kein Filter (bei vielen Artikeln sehr lange Liste) | Idee ✅ 1.0.39 |
| 16 | Einkauf → Bestellungen | Status „ERLEDIGT“ in Rot – Rot wirkt wie ein Problem; offene Mengen „(1,453 offen)“ / „(18,200 offen)“ mit Kommastellen | Optik ✅ 1.0.39 |
| 17 | Einkauf → Bestellungen | Auswahl oben rechts heißt „>Alle Status“ (verirrtes „>“) | Text ✅ 1.0.39 |
| 18 | Lager → Wareneingang / Einkauf → Wareneingang | zwei verschiedene Wareneingang-Seiten mit gleichem Namen (frei vs. zur Bestellung) – verwirrend; EK-Preis-Platzhalter „0.0000“ mit Punkt | Text ✅ 1.0.39 |
| 19 | Packplatz → Warenausgang | Knopf „Refresh“ englisch | Text ✅ 1.0.39 |
| 20 | Demo | keine Gutscheine, keine Inventur, keine Partner/Mietfächer, keine Händler, keine Shop-Slides – Generator ergänzen (sonst leere Seiten für Interessenten) | Demo ✅ Generator (DemoExtras) |
| 21 | Inventur | Spalte/Begriff „Scope“ – Fachwort (Vorschlag: „Umfang“ oder „Was wird gezählt“) | Text ✅ 1.0.39 |
| 22 | Kundenliste, Einkauf → Wareneingang | Knopf ✏ (Bearbeiten) bzw. Zeilen-Knöpfe ohne Beschriftung/Tooltip; in den Handbuch-Bildern erscheint ✏ nur als Strich (Schrift des Aufnahme-Browsers) – lieber Text „Bearbeiten“ oder ein Symbol aus der eigenen Icon-Schrift | Optik ✅ 1.0.39 |
| 23 | Einstellungen | Seitenleiste zeigt 5 Punkte, oben gibt es 10 Reiter (Abholorte, Shop-Sync, Nummernkreise, Einheiten, Mindestabnahme fehlen links) | Idee ✅ 1.0.39 |
| 24 | Einstellungen → Firma | Formular-Raster: „Straße“ links, „PLZ“ ganz rechts mit großer Lücke dazwischen | Optik ✅ 1.0.39 |
| 25 | Partner-Seiten | Kopfzeile/Knopf „+ Neuer Partner“ etwas anders als auf den übrigen Seiten (kleiner, andere Höhe) | Optik ✅ 1.0.39 |
| 26 | Gutscheine (Code, Kasse „Gutschein abfragen“) | Gutscheincodes beginnen fest mit **„MEA-“** (`GutscheinService.php`, Zeile ~516) – auch in der Demo und bei jeder anderen Firma; Platzhalter an der Kasse ebenso. In den Handbuch-Bildern ausgeblendet | Fehler ✅ 1.0.39 (5b4143e, Migr. 272) |
| 27 | Buchhaltung → DATEV-Einstellungen | Platzhalter Mandanten-Nr. „z.B. MEA25“ (MeaLana-Kürzel) | Text ✅ 1.0.39 |
| 28 | Shop-Slider → Neue Slide | Platzhalter „z. B. UNTERSETZER MIT AUGENZWINKERN“ (Indra-Design-Text) – bei anderen Firmen fremd | Text ✅ 1.0.39 |
| 29 | Demo → Kasse | kein Gutschein-Artikel angelegt → „Gutschein verkaufen“ an der Demo-Kasse meldet nur einen Fehler | Demo ✅ Generator |
| 30 | Demo | keine Preis-Aktionen, keine Mengen-Aktionen, keine Lagerplätze, keine Newsletter/Empfänger, kein Shop-Menü – leere Seiten | Demo ✅ Generator (DemoExtras) |
| 31 | Lager-Seitenleiste, Kunden-Seitenleiste | „JTL-Abgleich“ bzw. „JTL-Import“ für alle sichtbar – für Firmen ohne JTL verwirrend (nur einblenden, wenn gebraucht?) | Idee ✅ 1.0.39 |
| 32 | Lager → Chargen-Suche | Kopf zeigt „Art.-Nr. GS-1101“ (Vater) statt der gesuchten Farbe GS-1101-04 | Fehler ✅ 1.0.39 (8574680) |
| 33 | Inventur → Zählliste | Zeilen zeigen „Merino Soft (GS-1101)“ statt der Farbe „Merino Soft 04 Rost (GS-1101-04)“ – beim Zählen sieht man nicht, welche Farbe | Fehler ✅ 1.0.39 |
| 34 | Einkauf → Bestellung / Wareneingang | Statusspalte zeigt nur ein lila Kästchen ohne Erklärung; EK-Preis mit 4 Nachkommastellen „4,4000 €“; Knopf „Bestellung abschliessen“ ohne ß | Optik ✅ 1.0.39 |
| 35 | Demo → Bestellung BE-2026-0253 | dieselbe Farbe (Highland Tweed 04 Distel) zweimal in einer Bestellung | Demo ✅ Generator |
| 36 | Packplatz, Kasse (Startseite) | Fußzeile zeigt ebenfalls „v1.0.23“ (siehe #5) | Fehler ✅ 1.0.39 (9e74bb3) |
| 37 | Buchhaltung → Export (Demo) | 11 Rechnungen „Versandkosten ohne Erlöskonto – manuell buchen“ – Versandklassen der Demo ohne Artikelgruppe | Demo ✅ Generator |
| 38 | Rollen & Rechte | Rechte heißen technisch („artikel.anlegen“, „api.zugriff“) – für Laien schwer lesbar (Vorschlag: Klartext + Gruppenüberschrift) | Text ✅ 1.0.39 |
| 39 | Rollen (Vorgabe) | Rolle „Praktikant“ darf Artikel anlegen und bearbeiten, „Kassier“ darf keine Aufträge sehen (Abholung an der Kasse?) – Vorgaben prüfen | Idee ✅ 1.0.39 (Kassier + Aufträge ansehen, Migr. 274) |
| 40 | Gutschein neu | Formular hat keine Felder für Empfänger/E-Mail, obwohl die Liste eine Spalte „Empfänger“ hat (nur bei Versandart Mail?) | Idee – Formular hat die Felder; E-Mail-Feld an der Kasse ⏸ kommt mit den Gutschein-Vorlagen (Babsi) |
| 41 | Artikel → Preise | „Marge: Kein Standard-Lieferant“ beim Vater, obwohl die Farben Lieferanten haben | Idee ✅ 1.0.39 |
| 42 | Benutzerverwaltung | Knöpfe ✉️ und 🗑️ fast unsichtbar (blasse Kästchen), nur ✎ erkennbar | Farbe ✅ 1.0.39 |
| 43 | Benutzerliste | Rollen technisch klein („superadmin“, „kassier“); Demo: Anna Berger ohne Rolle („–“) | Text/Demo ✅ 1.0.39 (Rollennamen; Demo: Anna ohne Rolle offen → Gruppe E) |
| 44 | Rollen | „readonly“ heißt technisch so – im Handbuch „Nur lesen“; Anzeigenamen vereinheitlichen | Text ✅ 1.0.39 |
| 45 | Benutzerliste | 🗑️ bedeutet „Deaktivieren“ – Mülleimer klingt nach Löschen (anderes Zeichen?) | Knopf ✅ 1.0.39 |
| 46 | Einkauf → Wareneingang | Kacheln ohne Bestellnummer (BE-…) – zwei offene Bestellungen beim selben Lieferanten schwer zu unterscheiden | Idee ✅ 1.0.39 |
| 47 | Einstellungen | Seitenleiste links zeigt 5 Bereiche, die Reiter oben 10 (Abholorte, Shop-Sync, Nummernkreise, Einheiten, Mindestabnahme fehlen links) | Idee ✅ 1.0.39 |
| 48 | Artikel → Eigentümer, Massenaktion „Gehört“, Einstellungen → Mail | fest eingebautes „MEALANA KG (Hauptfirma)“ bzw. Vorgabe „MEALANA KG“ statt des eingetragenen Firmennamens (weitere Stellen nur Rückfall, wenn kein Firmenname gesetzt) | Text ✅ 1.0.39 |
| 49 | Menü oben | „Retouren“ führte nur zum Packplatz (kein Weg zurück) – entfernt; Kasse + Packplatz öffnen im neuen Tab (Jacky) | Optik ✅ 1.0.39 |
| 50 | Bedienungsanleitung im ERP, einige Seiten | nennt noch „MeaLana ERP“ / MeaLana-Abläufe (JTL-Parallelbetrieb) – für andere Firmen umschreiben | Text ✅ 1.0.39 (📖 → Online-Handbuch, alte Anleitung entfernt) |
