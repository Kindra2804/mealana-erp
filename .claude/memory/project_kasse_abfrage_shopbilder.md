---
name: project_kasse_abfrage_shopbilder
description: "2026-12-17 gebaut – Kasse Bon abbrechen + Artikelabfrage (Migr. 285, nächste 286), Connector 1.15.4 (Bilder ganz, „nicht erhältlich“ statt 404); Rollout + Paket 1.0.50 offen"
metadata:
  node_type: memory
  type: project
  originSessionId: 4a8a69d2-357c-43ce-9397-a82823150721
  modified: 2026-12-17T07:27:26.550Z
---

Wunsch Jacky 2026-12-17, gebaut + committet (2297157, ab36827, 4bff4d0), Notiz `docs/versionen/1.0.50.md`.

- **Bon abbrechen:** Knopf in der Kassen-Kopfzeile, ohne PIN, Protokoll `kasse.bon_abbrechen` (Jacky: ohne PIN, mit Protokoll). Geladene Aufträge sind an der Kasse nicht gesperrt → nur leeren.
- **Artikelabfrage:** `ArtikelAbfrageService` + `kasse/ajax_artikel_abfrage.php`; Bestand nur Kassenlager („nur Hauptlager“, Jacky), Partnerware aus Partnerlager. Kundenanzeige-Zustand `abfrage` (Migr. 285): Kasse schickt nur artikel_id, Server baut den Kundeninhalt (keine Chargen/Lieferanten). „In den Bon“ = `scannenOK()` mit Artikelnummer.
- **Connector 1.15.4** (`D:/ERP/pakete/nahtlos-connector-1.15.4.zip`): Ursache abgeschnittene Bilder = Blocksy-Karte 4:3 + cover UND Woo-Thumbnail 1:1-Zuschnitt (~37 % Bilder nicht quadratisch). Fix: einmalig `woocommerce_thumbnail_cropping=uncropped` + `WC_Regenerate_Images::maybe_regenerate_images()`, Karte 1:1 contain. Nur Übersicht (Jacky: Detail bleibt). `includes/nicht-erhaeltlich.php`: Entwurfs-Produkt (aus Kanal genommen) → Hinweis + ähnliche Artikel, Status 404 + noindex.
- **Shop-Sichtbarkeit „ausverkauft“:** erledigt sich – Babsi steuert über den Kanal (Jacky 2026-12-17), keine Logik „Vater ausblenden“ nötig.

**Stand 2026-12-17 09:35:** Paket 1.0.50 gebaut (Commit 86c64e0), Handbuch hochgeladen, Connector 1.15.4 auf indra/SOW/Bio ✅ geprüft (Übersicht contain 1:1, Entwurfs-Link zeigt „derzeit nicht erhältlich“; Produkt-Basis ist /product/). Vorschaubilder werden im Hintergrund neu erzeugt. MeaLana 1.15.4 per Plesk ✅ (Jacky). indra: Zusatz-CSS (Customizer) um .small-business-info order 6 + .delivery-time-info order 7 ergänzt. 1.0.50 LIVE ✅ (2026-12-17). Offen:, Klicktest Kasse.

**Alt-Offen:** Connector 1.15.4 in alle 4 Shops ([[feedback_connector_gleich]], MeaLana per Plesk) und dort prüfen (Übersicht + Entwurfs-Link); Paket 1.0.50 bauen + Live; Klicktest Kasse (Abfrage/Abbrechen/Kundenanzeige) durch Jacky – Kasse im Browser von Claude nicht testbar, nur Kundenanzeige + nachgebaute Testseite.

**How to apply:** Neue Kundenanzeige-Zustände brauchen ENUM-Erweiterung `kassen_live_state.zustand` + Eintrag in `KundenanzeigeService::schreibeStatus`. Verwandt: [[project-kundenanzeige-modul]], [[project_wieder_verfuegbar_benachrichtigung]].
