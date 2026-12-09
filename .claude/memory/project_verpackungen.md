---
name: project_verpackungen
description: "Verpackungen (Kartons/Kuverts/Sackerl) als Lagerartikel, Abfrage am Packplatz, ARA-Mengen – gebaut 2026-12-09, Migr. 280 (nächste 281)"
metadata:
  node_type: memory
  type: project
  originSessionId: 3bbb7cce-ce4a-4189-af53-a131602f54ee
  modified: 2026-12-09T07:35:14.272Z
---

Gebaut 2026-12-09 (Commit e09f92f), kommt mit Paket 1.0.43. Anlass: Babsi nutzt das in JTL (Verpackungen als Serviceartikel, Abfrage beim Verpacken) – Jacky wusste es nicht.

Entscheidungen Jacky: Pflicht **einstellbar**; Füllmaterial **nicht** erfassen; Babsi legt Verpackungen **neu an** (kein JTL-Import); Kasse: Tragetasche ist eine Schnellwahl-Taste (kostet was), eigener Schalter „Verpackungen an der Kasse“, damit auch gratis (Preis 0) geht.

Aufbau: Artikeltyp VERPACKUNG + immer ist_systemartikel (Wareneingang/Bestellung/Meldebestand/Inventur laufen normal), `artikel.ara_material`, Gewicht = `gewicht_artikel` (kg, ganze Gramm), Tabelle `verpackung_verbrauch` (Gewicht/Material zum Zeitpunkt). Kasse-Verbrauch wird aus `kassen_bon_positionen` gelesen. Schalter in Einstellungen → System. Code `src/modules/verpackung/`, Seite `lager/verpackungen.php`, Packplatz `warenausgang/_verpackung_auswahl.php`. Browsertest `.claude-browser-tools/verpackung_erp_test.js <auftrag_id>` (schickt kein Paket ab).

**Why:** Nachbestell-Übersicht + ARA-Meldung; nicht jeder Kunde braucht es → alles standardmäßig aus.

**How to apply:** Offen: echter Klicktest „Abschließen“ am Packplatz (Rechnung/Mail auf Dev → nur mit Test-Auftrag ohne echte Mail), Demo-Generator + Teaser-Webseite nachziehen ([[feedback_demo_nachziehen]]), Offline-/Messe-Kasse filtert Verpackungen nicht. Siehe auch [[project_packplatz]].
