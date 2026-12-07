---
name: project-workshop-modul
description: "Idee 2026-12-07 – Modul Workshops (Artikeltyp WORKSHOP, Termine mit Plätzen, Buchung im Shop/Kasse, Planungsseite); Referenz-Check gemacht, Fragen an Babsi offen"
metadata:
  node_type: memory
  type: project
  originSessionId: 90322b74-c780-4bb0-a6ab-f5f5288d7038
  modified: 2026-12-07T20:04:28.421Z
---

Jacky 2026-12-07: Babsis Workshops (Artikelgruppe „Workshops“ id 15, heute Typ Standard; aus JTL als Vater + Kind je Termin, z. B. WS-Zwirn1-001 „… Datum 08.01.2025 15:00“) sollen ein eigenes, kostenpflichtiges Modul werden: Termine per Kalender (mehrere im Voraus), max. Teilnehmer, Kunde wählt im Shop freien Termin, sichtbar im Auftrag + Planungsseite, nur buchbar solange Plätze frei.

Vorschlag (noch nicht entschieden): Artikeltyp WORKSHOP (hat_varianten=1, hat_lagerstand=0); Vater = Workshop, Kind = Termin (passt zu Auftrag/Kasse/Belegen/Woo-Variationen) + Zusatztabelle Termine (Beginn/Ende, Ort → abholorte, Plätze max, Mindestzahl, Buchungsschluss, Status). Shop: Variation je Termin, Woo-Bestand = freie Plätze (Woo zählt gleichzeitige Buchungen selbst, ERP ist nicht live erreichbar), vergangene/volle Termine automatisch aus. Lizenzmodul eigener Schlüssel (Vorschlag 190 €).

Offene Fragen an Babsi: Teilnehmername je Platz, Mindestteilnehmer/Absage, Material inkl./wählbar, mehrtägige Kurse, Warteliste (Wieder-verfügbar wiederverwenden?), Buchungsschluss, Zahlung vor Ort, Erinnerungsmail, Ort, Umbuchen, Gast-Kursleitung (Partner-Modul?), Gutschein.
**Babsis Antworten (über Jacky, 2026-12-07):** 1 jeder Teilnehmer namentlich · 2 Mindestzahl je Workshop verschieden (optional) · 3 Material meist extra aus Lager, ab und zu inkludiert · 4 mehrtägig noch nicht, aber einplanen · 5 Warteliste ja · 6 Buchungsschluss je Workshop · 7 vor Ort zahlen ja · 8 Erinnerungsmail ja + iCal schon in der Anmeldebestätigung · 9 überwiegend Laden, auch eigene Veranstaltungen (eigene Orte-Liste) · 10 Gast-Kursleitung teilweise.
**Entschieden 2026-12-07:** Warteliste von Hand („Platz anbieten“ → nur die Erste bekommt Mail, Platz 24 h reserviert, dann die Nächste); Gast-Leitung BEIDE Varianten bauen (wir verkaufen + Honorar je Termin/je Teilnehmer = heute üblich; Leitung auf eigene Rechnung über Partner-Modul/Fremdrechnung); Teilnehmernamen 12 Monate nach dem Termin löschen.
**Babsi 2026-12-07: Entwürfe passen.** FAGG-Hinweis (kein Rücktrittsrecht bei festem Termin) VOR der Bestellung zeigen (Produktseite + Kasse/Checkout, Pflicht), zusätzlich in Bestätigungsmail/Terminzusage; Häkchen im Checkout nur wenn Workshop im Warenkorb (optional, Germanized-Checkbox möglich). Text vom Rechtstext-Anbieter/WKO prüfen lassen.
**Stornoregeln (Babsi 2026-12-07):** gegen No-Shows Staffel wie „< 30 Tage 100 %, 30–60 Tage 50 %“, Kulanz im Einzelfall. Plan: benannte Stornoregel-Vorlagen (wiederverwendbar, auch für Woolness), am Workshop als Vorgabe, je Termin änderbar; bei Absage schlägt ERP Gebühr vor, frei änderbar (Kulanz, Grund protokolliert); Vorschlag: Gebühr entfällt, wenn Platz nachbesetzt (Warteliste) oder Ersatzperson. Vor Bestellung zeigen + in Mail. Offen Steuerberatung: Stornogebühr mit/ohne USt (Schadenersatz?) für Buchung/Rechnungskorrektur.
SVG-Entwürfe für Babsi: `docs/design/workshop_1_termine_mockup.svg`, `workshop_2_planung_mockup.svg`, `workshop_3_shop_mockup.svg` (noch nicht committed). Nächster Schritt: Babsis Rückmeldung, dann bauen in 4 Schritten (1 Typ/Termine/Planung/Kasse+Auftrag, 2 Shop, 3 Mails/Warteliste, 4 Teilnehmerliste/Umbuchen/JTL-Übernahme).

Rechtlich prüfen: kein Widerrufsrecht bei Freizeit-Terminen (FAGG § 18 Abs. 1 Z 10) → Rechtstext.

**How to apply:** Erst Babsis Antworten, dann ASCII → SVG-Mockup ([[feedback-design-workflow]]), dann bauen. Siehe [[feedback-modul-vorgehen]], [[project-lizenzierung-preise]].

**✅ Schritt 1 gebaut 2026-12-07** (ae122e8, d263504, 7adf625, e35b8d1, 96aa919; Migr. 276 → nächste 277; Lizenzmodul `workshops`):
- Termin = Kind-Artikel (Achse „Termin“ `workshop_termin`), Tabellen workshop_orte/_vorgaben/_termine/_einheiten/_teilnehmer (Name BLOB verschlüsselt).
- Artikel-Reiter 🎓 Termine (`public/workshops/_tab_termine.php`, `js/workshop_termine.js`), Planung `workshops/planung.php`, Druckliste, Kursorte.
- Auftrag: `AuftragService` prüft Plätze (`WorkshopService::pruefeAuftrag`) und gleicht nach Anlegen/Bearbeiten ab (`auftragAbgleichen`, je Workshop-Vater, damit Umbuchungen zählen); Storno (Auftrag/Mahnwesen/Shop) → `auftragStornieren`. Namen: 1. Platz = Kundenname, Rest „Name folgt“ → Karte im Auftrag (`_auftrag_karte.php`). Shop-Aufträge werden nie abgewiesen.
- Kasse: `bon_speichern.php` prüft vor dem Bon (`pruefeKasse`), bucht danach (`bonAbgleichen`), Retour nur Hinweis. Kassen-UI fragt KEINE Namen ab (Hinweis „in Planung eintragen“) — evtl. später Namensfeld in bon.php.
- Cron `cron/workshops.php` (Namen nach 12 Mon. löschen) — **im Aufgabenplaner eintragen (Dev + Live)**.
- Handbuchkapitel `docs/handbuch-online/kapitel/workshops.md` ohne Screenshots, **nicht hochgeladen** (website/handbuch lokal gebaut, nicht committet) → Screenshots + Demo-Daten, wenn Modul fertig.
- Versionsnotiz `docs/versionen/1.0.41.md`. **Live braucht neue Hauslizenz-Ausgabe mit Modul workshops.**
- Dev-Test-Workshop „TEST Zwirnknopf Claude“ (WS-TEST-CL, id 35201, Termine T001–T005) bleibt für Jackys Kassen-Klicktest; danach löschen (erst Teilnehmer, dann Kinder, dann Vater).
- Offen: Schritt 2 Shop, 3 Mails/.ics/Warteliste/Stornoregeln, 4 JTL-Übernahme.
- 2026-12-07 Klicktest-Fixes (b713f54): Kasse kannte Workshop nicht → „Lagerbestand 0“-Popup (Lager wurde aber nie gebucht, Typ hat_lagerstand=0). Jetzt `WorkshopService::sucheAnreichern/kasseAnreichern` setzt bestand_* = freie Plätze + ist_workshop, bon.php lehnt vollen Termin ab. Abmelden: `storno_art` ('abmeldung' = Platz bleibt am Auftrag verrechnet / 'auftrag' = erledigt; in Migr. 276 ergänzt, Dev per ALTER), Abgleich zählt Abgemeldete mit, Rückfrage → Rechnungskorrektur (mit Beleg) bzw. Auftrag bearbeiten; gutschrift_speichern ruft `AuftragService::workshopAbgleich`. Jackys „sofort bezahlt“ war eine von Hand gebuchte Zahlung (Knopf „Buchen“, vorausgefüllt, Weg Überweisung).
- **✅ Schritt 2 Shop gebaut 2026-12-07 (4765958), Connector 1.12.0** (`D:/ERP/pakete/nahtlos-connector-1.12.0.zip`, `includes/workshops.php`): Bestand Variation = freie Plätze (`WorkshopService::shopBestand`, 0 nach Buchungsschluss), Meta `_nahtlos_workshop`/`_nahtlos_termin`, virtual; Repo `shopMarkieren` bei jeder Buchung/Storno/Umbuchung/Terminänderung; cron/shop_sync.php `shopZeitwechsel` (Schluss markieren + vorbei → Kind inaktiv); neue Termine erben artikel_shops; Bestellimport `verarbeiteWorkshopNamen` (Line-Item-Meta `_nahtlos_teilnehmer`). Plugin: Namen je Platz Pflicht, Menge im Warenkorb fest, FAGG-Häkchen (`_nahtlos_ws_fagg` an Bestellung), Verfügbar-Wunsch bei Workshops aus. **Noch NICHT in einem echten Shop getestet** (kein lokales WP); Babsis Workshops sind im MeaLana-Shop (noch JTL) → Testweg mit Jacky klären (z. B. versteckter Test-Workshop in einem Woo-Shop über Dev-Kanal, siehe [[project-shop-tests-ueber-dev]]). Zahlung vor Ort im Shop + Warteliste = Schritt 3.
