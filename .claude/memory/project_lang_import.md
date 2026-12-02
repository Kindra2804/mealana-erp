---
name: project-lang-import
description: "2026-11-16 Lang-Yarns-Import gebaut (bdd367a, 0dd1a24, Migr. 254): Artikelstamm-CSV → Garne + dt. Bücher, Abwahl, Preisänderungen, Strecke, ohne UVP; Live offen"
metadata:
  node_type: memory
  type: project
  originSessionId: c93adcf2-ed10-4b2f-ab3a-cb436120bb32
  modified: 2026-11-16T20:53:06.514Z
---

**Gebaut 2026-11-16** (Commit bdd367a + 0dd1a24, für Paket 1.0.23, Migration 254; nächste 255): Artikelliste → „⬇ Lang-Import“ (`artikel/lang_import.php`, `js/lang_import.js`, `src/modules/import/LangImportService.php` + `LangImportRepository.php`). Upload nach `storage/lang_import/`, Probelauf, Import je 20 Väter per AJAX, idempotent.

**Datei** (`import/LangYarns_Artikelstamm.csv`, Windows-1252, `;`): am Ende ~206 Zeilen HTML vom Lang-Webshop („Scripte“) → ignoriert. Status 99 = Vater, Kind `749.0003` → `LY-749-0003`. EP/KG = EK je kg (× KnGWEDI; ohne Gewicht = Stückpreis), VP/KN = UVP brutto, Spalten „… K“ = Kopien. HGrp 10 Garne, 20 RAW, 30 Bücher, 40 Nadeln, 50 Deco.

**Entscheidungen Jacky:** Status 35/40/55/61 nicht anlegen, vorhandene → Auslauf; nur HGrp 10 + 30, Zolltarifnummer mit (8-stellig aus Zollnummer_DE); EK + UVP immer, VK nur bei neuen; neue aktiv ohne Shop; ERP-LY nicht in Datei nur anzeigen („evtl. falsche Nummer, auf jeden Fall checken“).
**Bestätigt Jacky:** Bücher = Einzelartikel, nur deutsche Fassungen; Vater mit eigenem Bestand bekommt keine neuen Farben; EAN-Treffer behalten ihre Nummer, aber markiert anführen → Babsi bessert auf Lang-Nummer aus („damit alle Garne gleich aussehen“).
**Nachtrag 2026-11-16 (0dd1a24, Migr. 254 `import_ausschluss`):** Väter abwählbar im Probelauf (bleibt gespeichert, quelle 'lang' + Vaternummer); Preisänderungen markiert (EK alt/neu ▲▼ gruppiert je Garn, unser VK vs. Lang-VP; Dev: 548 Farben EK gestiegen); **UVP wird nicht übernommen** (VP nur als VK neuer Artikel + Vergleich); Garne aus der Liste `artikel_lieferanten.dropshipping = 1`, Auslauf = 0. **Strecke (Jacky, 7036a3c):** „grundsätzlich Strecke“ war nur Kompromiss ohne Liste → Import stellt Lieferant `dropshipping_aktiv = 0` (Pauschale bleibt, Anzeige „Nur markierte Artikel“), Garne aus der Liste = 1, Auslauf = 0, nicht mehr gelistete mit händischem 1 → NULL. Eigener Bestand anderer Lang-Artikel nur noch aus unserem Lager.

**Dev-Probelauf:** 48 Väter + 1.063 Farben + 24 Bücher neu, 1.479 aktualisieren, 401 Auslauf, 1.620 nicht in Datei (57 mit Bestand), 9 EAN-Treffer; kompletter Lauf 19 s in Rollback-Transaktion, 2. Lauf legt nichts doppelt an. Merkmale (Wollqualität, Pflegesymbole) nicht gesetzt; neue Artikel ohne Kategorie.

**Paket 1.0.23 neu gebaut** 2026-11-16 (D:/ERP/pakete/nahtlos-1.0.23.zip, Commit a133f42, Migr. 254 + 255; nächste 256) – 1.0.23 war nur auf Dev, deshalb Fix hineingenommen statt 1.0.24.
**Fund Jacky (LY-1168-0002):** `VariantenRepository::insertKindArtikel` speicherte nur 10 der ~25 Vater-Felder (Inhalt, Gewicht, Grundpreis, Texte, Maße, TARIC fehlten bei JEDEM Generator-Kind, bis der Vater gespeichert wurde – wohl auch Ursache der 841 Väter vom 2026-08-11). Gefixt (alle Felder) + Migration 255 füllt nur LEERE Kinderfelder vom Vater (eigene Werte bleiben; nicht `backfill_vater_kind_sync.php`, das überschreibt). Dev: 1.129 Kinder repariert, 66 davon im Shop. **Live:** 1.0.23 eingespielt 2026-11-16 (Jacky). **Offen:** Lang-Import auf Live (Jacky 2026-11-17) (vorher DB-Sicherung, upload_max_filesize ≥ 10 MB), Kategorien für neue Lang-Artikel, Nicht-in-Datei-Liste durchgehen. Browser-Test `.claude-browser-tools/lang_import_ui_test.js` (nur lesend).

Siehe [[project-dropshipping]] (Lieferant 36 Lang Garn & Wolle GmbH), [[project-roadmap-reihenfolge]].

**EAN-Umzug (2026-11-17, 7b9208c, Jacky-Idee):** 9 Farben unter LY-945 LUSSO trugen die EANs von 845 MILLE COLORI BABY (LUSSO hatte eigene Mehrfarben-Reihe, Lang führt LUSSO nicht mehr, alle 42 LUSSO-Kinder ohne Bestand/Verkäufe, Preis 0,00). Regel jetzt: EAN-Treffer bei **anderem LY-Garn** (Vaternummer ≠ Lang-Vater) → Artikel wie in der Lang-Liste neu anlegen, EAN vom alten entfernen (Liste „⚑ EAN zieht um“, Log artikel.ean_umgezogen); gleiches Garn → wie bisher „über die EAN gefunden“. Test mit Rollback: LY-845 bekommt 14 Kinder. Umhänge-Skript wieder entfernt. Dev: Lang-Import nochmal laufen lassen (Probelauf zeigt 9 Umzüge). Live: normal importieren.


## Früherer Index-Eintrag (aus MEMORY.md verschoben 2026-11-18)
- [🧶 Lang-Yarns-Import](project_lang_import.md) — ✅ 2026-11-16 gebaut (bdd367a, 0dd1a24, Migr. 254+255 → nächste 256; Fix Varianten erben alle Vater-Felder): CSV → Garne + dt. Bücher, Abwahl, Preisänderungen, Strecke, ohne UVP; 1.0.23 LIVE 2026-11-16, Lang-Import auf Live nach Paket 1.0.24 (EAN-Umzug, 2026-11-17)

2026-12-02: Fix fd00ee1 (→ 1.0.36): Auslauf-Farben (Status 35/40/55/61) bekommen jetzt auch Lief.-Nr. + EK (vorher nur Auslauf; Dev 340 betroffen). Farben, die nicht mehr in der Datei stehen, bleiben bewusst unberührt. Nach 1.0.36 am Live Lang-Import erneut laufen lassen.
2026-12-02: 1d901aa (→ 1.0.36): Kategorie-Auswahl im Probelauf (je neuem Garn/Buch, Farben erben), Väter mit Zusatz in der Nummer (z.B. LY-1030 TC, LY-1014a) über gleichen Namen erkannt – vorher Duplikat LY-1030 (Live + Dev). Offen: Duplikat LY-1030 am Live löschen; Frage an Jacky: 378 LY-Artikel mit Lieferant Langendorf & Keller (306 als Standard), 120 mit plus H – richtig?
2026-12-02 (Forts.): 7ed9d57 Lang immer Standard-Lieferant (andere bleiben Alternative, Jacky). adddbbc fehlende Merkmale bei vorhandenen Garnen + Auszeichnung mulesingfrei. VPE: Jacky will NICHT setzen (Datei hat keine Packungsgröße). Offen: Pflegesymbole aus PFMW/PFMC/PFMT/PFMB/PFMR (Codes W_15, C_36, T_59, B_40, R_44 …) – Zuordnung zu unseren Symbolen von Jacky per Banderole bestätigen lassen; Farbfamilie-Merkmal (Lang Farbe_DE hat 1031 Werte → Familien, auch für JTL/andere Garne aus Farbname); Shop-Filter-Blöcke (Schritt 4 aus project_shop_anzeige_merkmale) nie gemacht.
2026-12-02 (Abend): 1.0.36 gesammelt, noch NICHT gebaut: Lang-Fixes, Pflegecodes (alle bis auf W_17 SOFTHAIR; C_16=C_36 Tippfehler, B_37->buegeln1), Merkmal Farbfamilie Migr. 269 (auf Dev eingespielt, scripts/farbfamilien_setzen.php am Live nach Update), Hersteller-Beschreibung leer Migr. 270 (auf Dev NICHT eingespielt, damit Dev nichts in echte Shops schickt) → nächste Migr. 271. Offen: Hash-Prüfung (Hintergrund), Shop-Filterblöcke je Shop (SOW zuerst mit Babsi).
