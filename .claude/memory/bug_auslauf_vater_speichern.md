---
name: bug-auslauf-vater-speichern
description: "Vater speichern löschte Auslauf-Markierung aller Kinder (bis 1.0.34); Fix 83b39a3 → 1.0.35, Live-Wiederherstellung aus Sicherung offen"
metadata:
  node_type: memory
  type: project
  originSessionId: 4061aa73-47fb-4b2d-b74e-f9c11673e859
  modified: 2026-12-02T15:07:21.033Z
---

2026-12-02 von Jacky bemerkt (Hersteller Adriafil bis Katia durchgearbeitet, nicht nur Lang): `ArtikelService::update()` rief `propagateAuslaufZuKindern()` → alle Kinder bekamen den Auslauf-Wert des Vaters, also gingen einzeln markierte Farben bei jedem Vater-Speichern verloren. „Merkmale speichern“ war NICHT schuld, Preise der Kinder wurden nicht verändert (im Code geprüft).

Fix 83b39a3: nur bei einer Änderung am Vater, über `setAuslaufKinder`/`removeAuslaufKinder` (auslauf_mit_vater). Notiz docs/versionen/1.0.35.md, keine Migration.

**Why:** Live-Daten betroffen, Wiederherstellung hängt an der täglichen Sicherung (30 Tage).
**Erledigt 2026-12-02:** 1.0.35 live, Wiederherstellung aus Sicherung 2026-11-30_2345 → 175 Kinder zurück (BC, DROPS, Elisa, Erika Knight, Katia, Lang), 0 zum Prüfen.
**How to apply:** Falls Jacky meldet, dass vor dem 30.11. schon Väter gespeichert wurden: Skript mit älterer Sicherung (max. 30 Tage) wiederholen. PowerShell kennt `<` nicht → `cmd /c "mysql … < datei.sql"`; vorher prüfen, dass der Dump kein `USE`/`CREATE DATABASE` enthält. `LagerService::wareneingang` (reaktivieren) nutzt die alte Funktion noch — mit Wert 1, harmlos. Siehe [[project-1-0-check]].
