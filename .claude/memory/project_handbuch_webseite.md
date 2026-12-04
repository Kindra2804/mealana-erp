---
name: project-handbuch-webseite
description: Ausführliches Online-Handbuch auf nahtlos.indranet.at/handbuch/ – Entscheidungen + Stand
metadata:
  node_type: memory
  type: project
  originSessionId: 0952cd1e-7056-4342-8a02-ba088e9d0912
  modified: 2026-12-03T12:24:09.406Z
---

Jacky-Wunsch 2026-12-03: Neben der knappen Anleitung im ERP (bedienungsanleitung.php / docs/handbuch, für Technik-Affine) ein ausführliches Handbuch auf der Homepage im Unterordner `/handbuch/` – schön aufbereitet, Screenshots, Suchfunktion, ausführlich, „damit man mich nicht jedes Mal anrufen muss“.

**Entscheidungen (Jacky 2026-12-03):**
- **Öffentlich** (kein Passwort) – dient auch als Werbung.
- Anrede **„Sie“** (wie Teaser-Webseite; anders als Kundenmails, die „du“ sind – [[project-kunden-anrede]]).
- Vorgehen: erst Gerüst (Startseite, Suche, Design) + 2 Probekapitel (Kasse + Aufträge), Jacky/Babsi prüfen, dann Rest im selben Stil.

**Regeln:**
- Screenshots NUR aus der Demo (Garnstube Muster GmbH), nie aus Dev – Dev hat ~6.700 echte JTL-Kunden. Siehe [[project-demo-datenbank]].
- Statische Seiten (World4You ohne PHP nötig), Quelle Markdown im Repo, Build-Skript, Screenshot-Skript wiederholbar.
- MeaLana nicht nennen (wie Teaser-Webseite).

**Why:** Babsi/Mitarbeiter und künftige Kunden sollen sich selbst helfen können.
**How to apply:** Bei neuen Funktionen nicht nur docs/handbuch + bedienungsanleitung.php ([[feedback-beide-handbuecher]]), sondern auch das Online-Handbuch nachziehen (größere Funktionen).

**Stand 2026-12-03:** Gerüst + Kapitel Kasse und Aufträge fertig, lokal gebaut (`website/handbuch/`, Entwurf/noindex), noch nicht hochgeladen, nicht committet. Quelle `docs/handbuch-online/` (README dort: bauen, Screenshots, Hochladen). 22 Screenshots aus der lokalen Demo. Nächster Schritt: Jacky + Babsi lesen Probe → Rückmeldung → restliche 14 Kapitel im selben Stil.

**Stand 2026-12-03 abends:** Jacky: Probe „genau so hab ich es mir vorgestellt“. **Alle 16 Kapitel fertig** und als Entwurf online: https://nahtlos.indranet.at/entwurf/handbuch/ (noindex), damit Babsi von der Arbeit aus lesen kann. Hochladen: Skript nach Muster `tools/demo/webspace_aktualisieren.zugang()` + paramiko sftp nach `web/nahtlos/entwurf/handbuch/` (Ordner vorher leeren). Nicht committet.
- Jacky-Vorgehen: **erst großes Korrekturlesen** (gesammelt oder kapitelweise), Auffälligkeiten am Programm (Knöpfe, Farben …) **nur sammeln** in `docs/handbuch-online/AUFFAELLIGKEITEN.md` (Stand 47 Punkte) → gemeinsam durchgehen, nicht eigenmächtig ändern.
- Später: Entwurf → `/handbuch/` (ohne noindex, `bauen.py` ohne `--entwurf`).
- Vorsicht Screenshot-Skript: Inventur-Abschnitt hat einmal versehentlich eine Vollinventur in der lokalen Demo gestartet (Kasse gesperrt) – jetzt bricht es laufende Inventuren vorher ab.
- 2026-12-03 spät (Jacky-Wunsch): neues Kapitel **Module & Rollen** (`module.md`, Tabelle „Wer darf was“ wird aus KAPITEL in bauen.py erzeugt), farbige Chips `{{modul:x}}` violett, `{{grundmodul}}` grün, `{{rolle:X+}}` blau, `{{rolle-sehen:X}}` gestrichelt; Steckbrief-Kasten (Modul + Rollen) unter jedem Kapiteltitel. Rollen = Stand ab Werk (Rechte-Tabelle Demo-DB). Keine Preise im Handbuch, nur Link auf Webseite #preise. RKSV überall nur „wenn registrierkassenpflichtig + Kasse angemeldet“.
- 2026-12-03 abends: AUFFAELLIGKEITEN Gruppe B (Texte) ✅ a21c58d (1.0.39): Datum::monat, Dashboard „Unbezahlte Aufträge“, Garn-Grundpreis je kg im Artikel, Sale-Preis, Umfang statt Scope, Wareneingang ohne/zur Bestellung, RechteTexte (Klartext Rechte + Rollennamen). Neu #48 (fest eingebautes „MEALANA KG“) offen. Weiter mit C (Optik), D (Ideen), E (Demo).
- 2026-12-03 spät: Gruppe C (Optik) + #48 Firmenname (Firma::name()) + Menü (Retouren raus, Kasse/Packplatz target=_blank) ✅ 78fac95. Offen: #50 Bedienungsanleitung nennt MeaLana; Gruppe D (Ideen) + E (Demo). Handbuch-Screenshots zeigen noch altes Menü mit „Retouren“ → beim nächsten Screenshot-Lauf neu.
- 2026-12-03 nachts: Gruppe D ✅ b21a244 (Migr. 273): Systemartikel-Flag + Filter, JTL-Schalter Einstellungen → Firma (`Firma::jtlUebernahme()`, Menüpunkte mit `nur_jtl`), Lagersuche, Einstellungen-Leiste 10 Bereiche, Marge Vater aus 1. Farbe, Wareneingang-Kacheln BE-Nr + bestellt von. #39 ✅ Migr. 274 (baae8d0), Dokument-Knöpfe gleich hoch, Kachel „bestellt bei“. #40 ⏸ kommt mit Gutschein-Vorlagen (project_gutscheine). Danach E (Demo) + #50.
- 2026-12-03 nachts: Gruppe E ✅ (d3ee78a Korrekturen: Abschöpfung, Filter-Merkmale, Gutschein-Artikel, eine Bestellzeile je Farbe, Versandkonto 4090; 976c071 neuer Teil `scripts/demo/DemoExtras.php`: Gutscheine, Winter-Sale, 3 für 2, Lagerplätze A–D, Inventur, 2 Partner + Mietfächer + Fachmiete, Händler-Außenlager, 160 Newsletter-Empfänger + Newsletter, Slides/Kacheln + Shop-Menü), Online-Demo neu erzeugt. #50 ✅: 📖 → `HANDBUCH_URL` (bootstrap), docs/handbuch + alte Anleitung entfernt. **Alle Auffälligkeiten durch.** Nebenbei gesehen: Inventur-Chip „Abgeschlossen“ ist rot.

**2026-12-04: ONLINE** unter https://nahtlos.indranet.at/handbuch/ (Jacky: nichts mehr gefunden). Ohne noindex gebaut, Link „Handbuch“ in Kopf + Fuß der Webseite, `web/nahtlos/entwurf/handbuch/.htaccess` leitet 301 nach /handbuch/ (Live-ERP 1.0.39/1.0.40 zeigt noch auf den Entwurf). HANDBUCH_URL im Code geändert (6077a3b) → mit 1.0.41 im Live. Hochladen: `tools/handbuch/hochladen.py` (prüft, dass nicht als Entwurf gebaut). Babsis Korrekturen später einpflegen.
