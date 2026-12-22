---
name: project-finanzpruefung-export
description: §131-Export (DEP131) + DEP7 + Datensatzbeschreibung + E131 + Handbuch „Finanzprüfung“ – Stand 2026-12-22 vor Live-Kasse/Inventur
metadata:
  node_type: memory
  type: project
  originSessionId: 4fee98f2-d62f-41f1-b31d-f7f24c2bf4a4
  modified: 2026-12-22T20:35:24.109Z
---

Jacky 2026-12-22: Vor Inventur + Live-Start von Kasse/ERP im Geschäft alles Finanztechnische prüfen, §131-Export nach Vorgaben, Datensatzbeschreibung, DEP7, Handbuch-Kapitel „Ich habe eine Finanzprüfung, was muss ich tun“.

**Gebaut 2026-12-22 (Paketnotiz `docs/versionen/1.0.51.md`, keine Migration):**
- `PruefExportBeschreibung.php` = einzige Quelle für Datensatzbeschreibung (ZIP, Handbuch, Test `erp/tests/pruef_export_beschreibung_test.php` – schlägt an, wenn eine Kassentabelle eine neue Spalte bekommt → dort beschreiben).
- Export neu: protokoll.csv (aktivitaeten kasse.* + manager_override), gutscheine/gutschein_buchungen, messe_mobilbelege, Datensatzbeschreibung.txt, E131_Beschreibung.txt (Vorlage `erp/templates/pruefung/e131_beschreibung.txt`), Lückenkontrolle Belegnr./Z-Bons in LIESMICH. Ohne paperless_url/sync_token.
- Protokoll-Lücken zu: geparkten Bon löschen / beim Laden verwerfen / Auftrag ersetzen → `kasse.bon_abbrechen` mit quelle; Kassenlade mit kasse_id.
- `kasse/nullbelege.php`: Nullbelege mit QR drucken (Jahresbeleg bis 15.2. mit BMF Belegcheck).
- Handbuch-Kapitel `finanzpruefung.md`; Tabellen + Downloads per `php tools/handbuch/pruefung_abschnitte.php`, dann bauen.py; bauen.py kopiert `docs/handbuch-online/dateien/`.

**Fakten aus der Recherche:** E 131 = Verfahrensdoku laut BMF-Info 11.7.2013 (Kassentyp, Radierverbot, Nachweis, Zusatzmaßnahmen, Herstellererklärung „im Auslieferungszustand sicher“). Dazu erwartet die Kassenrichtlinie ein IKS-Blatt vom Betreiber. RKSV-Novelle 1.7.2026 ändert nur Betrag-Satz-Besonders (19 %/4,9 %) – für uns ohne Folgen. DEP mind. vierteljährlich extern sichern.

**Dev-Befund:** K1 fehlen 23/40/43 = alte X/Z-Nummern vor Migr. 212 (Altlast, Live nicht betroffen).

**✅ 2026-12-22:** Handbuch online (finanzpruefung.html), Paket D:/ERP/pakete/nahtlos-1.0.51.zip gebaut (Commit 502d6b1). **Offen / vor Live:** 1.0.51 am Live einspielen; am Live Cron `z_bon_auto` + BFR einrichten; Jahresbeleg-Frage an BONit (wo druckt der BFR seinen Jahresbeleg?); Probe-Export der Steuerberatung zeigen; Klicktest Jacky: Bon parken→löschen, Kassenlade, Export-ZIP.

Siehe [[project-rksv-exporte-fremdumsatz]], [[project-rksv-bfr]], [[project-handbuch-webseite]].
