---
name: project-an-vater-haengen
description: "2026-12-02 Massenaktion „An Vater hängen“ (5e62bb1) + „Überverkauf erlauben/nicht erlauben“ (8407e13) gebaut, Live mit nächstem Paket"
metadata:
  node_type: memory
  type: project
  originSessionId: 22e4a643-5ede-4767-9294-287086582872
  modified: 2026-12-02T06:32:45.769Z
---

**Anlass (Jacky 2026-12-02):** Im Live liegen Garne als Einzelartikel neben ihrem Vater (aus JTL falsch angelegt): LY-16 (7), LY-698 (6), LY-20 (2), LY-197 (2), LY-786 (1). Jacky wollte eine Aktion, weil das beim Eingeben immer wieder vorkommen kann.

**Gebaut (5e62bb1):** `AnVaterHaengenService`, `artikel/an_vater_haengen.php`, `js/an_vater_haengen.js`, Recht artikel.bearbeiten. Vater aus Nummer geraten, Farbwert aus Name (oder vorhandener unbenutzter Vater-Wert mit gleicher Nummer), Nummer/Name über ArtikelBenennung; Artikel bleibt derselbe; Woo-Einzelprodukt wird gelöscht, Kind bekommt Shops des Vaters, Vater neu synchronisiert. Sperren: Variante, Vater/Achsen, B-Ware, mehrere Dimensionen, Farbe schon als Kind. Test mit Rollback ok (Service öffnet eigene Transaktion nur, wenn keine läuft).

**Fund Dev:** LY-9-0059 „orange“ gibt es als Kind LY-9-0028 schon → wohl doppelt.

**ÜV-Massenaktion (8407e13):** `ArtikelRepository::setUeberverkauf` (Artikel + Kinder), Aktion in massenupdate.php.

**Paket 1.0.34 gebaut** 2026-12-02 (D:/ERP/pakete/nahtlos-1.0.34.zip, Commit 37358c6, keine Migration, nächste Migr. weiter 269; Handbücher + docs/versionen/1.0.34.md). **✅ 1.0.34 LIVE 2026-12-02**, Jacky hat die 18 Garne im Live umgehängt – passt. 

Siehe [[project_artikel_benennung]], [[project-varianten-muster]], [[project-1-0-check]].

**Alle Treffer auswählen (2026-12-02):** Jacky: Pagination (wegen Ladezeit) bremst Massenaktionen. Entscheidung: kein „alle“-Scroll (22.000 Zeilen zu schwer), sondern Link „→ alle N Treffer auswählen (inkl. Varianten)“ nach dem Kopf-Häkchen; IDs über `liste.php?nur_ids=1` (`ArtikelService::findeAlleTrefferIds`, ohne Zustandsartikel), ohne Filter 1,7 s. Formular-Aktionen schicken `ids` als ein Feld (max_input_vars).
Danach (Jacky): Seitengröße „alle“ in der Pagination (Rückfrage ab 300, nicht im Zustand gemerkt, Lang 226 Väter = 4,6 s) + Sicherheitsfrage bei „alle Treffer“ oder > 100 Artikeln. Klicktest `.claude-browser-tools/artikelliste_alle_test.js` (nur lesend) ✅.
Danach (Jacky): Baum-Kanal (Legende S1–S4) ↔ kanal_filter der Artikelliste in beide Richtungen, Kategorie-Klick nimmt Kanal mit; gemerkte Artikel-Tabs (localStorage artikel_tab_*) werden bei Baum-Klick/Kanal/Filter/Reset gelöscht (`js/shell.js`). Test `.claude-browser-tools/baum_kanal_tab_test.js` ✅.
