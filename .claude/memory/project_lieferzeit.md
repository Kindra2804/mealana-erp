---
name: project_lieferzeit
description: Voraussichtliche Lieferzeit wie JTL (Lieferant + Bearbeitung / Standard 14 / manuell, je Kanal) – 2026-12-09 gebaut + LIVE (1.0.45, Connector 1.15.1 überall); ✅ alle 4 Shops abgeglichen (1.0.47)
metadata:
  type: project
---

Wunsch Jacky 2026-12-09 (wie JTL). Entscheidungen: Lieferzeit **immer** anzeigen, lagernd „2–4 Werktage“, alles in **Werktagen**, Bearbeitungszeit + Standard-Lieferzeit **je Kanal** (MeaLana 4 / 14). indra-design: Jacky stellt nicht lagernde Schilder auf ÜV → dort greift die Standard-Lieferzeit (14 = Produktion), nichts extra.

**Gebaut (bcac6b6, Notiz docs/versionen/1.0.45.md, nächste Migration 283):**
- Migr. 282: `shops.lieferzeit_lager_text/bearbeitungszeit_tage/ersatz_lieferzeit_tage`, `artikel.lieferzeit_modus` (berechnet|standard|manuell; bestehende lieferzeit_text → manuell).
- `src/modules/shop/LieferzeitService.php`: lagernd → Kanaltext; nicht lagernd + ÜV → Modus (Kind nimmt Modus/Text vom Vater; Lieferanten-Tage: Standard-Lieferant-Zeile Kind → Vater → lieferanten.lieferzeit_tage; + Bearbeitung; sonst Ersatz); ohne ÜV → null; Typ ohne Lager → null; keine_lagerbestandsfuehrung → immer Nachbestell-Lieferzeit.
- Artikel → Stammdaten „Lieferzeit“: Auswahl + Anzeige Ergebnis/Quelle (Kind: „kommt vom Vater“). Einstellungen → Kanäle: 3 Felder, Änderung markiert alle Artikel des Kanals für den Abgleich. Lieferanten-Lieferzeit / Artikel-Lieferant geändert → betroffene Artikel markiert.
- Belege (DokumentService::ladePositionen, nur lagergeführte Artikel mit Bestand ≤ 0) + AB-Mail (dokument_erstellen.php) nehmen die berechnete Lieferzeit.
- Shop (0294eef): Germanized-REST nimmt `delivery_time` NUR als `{id}` (oder slug – unbekannter Slug legt Begriff mit Slug als Namen an; `{name}` wird ignoriert; `''` löscht), Taxonomie product_delivery_time hat keine REST-Route → **Connector 1.15.1** `POST nahtlos/v1/lieferzeiten {namen:[…]}` → `{ids:{name:id}}` (wp_insert_term, term_exists abgefangen) und setzt `woocommerce_gzd_delivery_time_disable_not_in_stock=yes`. ERP cached IDs je Lauf (`lieferzeitIds`, false = alter Connector → still weglassen). Variante: Lieferzeit (ausverkauft = Nachbestellzeit, wird ausgeblendet); **variabler Vater: Lagerware-Text nötig**, sonst fehlt der Platz, in den Germanized die Varianten-Lieferzeit einsetzt. Workshops nichts.
- Test neu.mealana.at 2026-12-09 (Jacky-OK) an Merino 19334: nachbestellt „Lieferzeit: ca. 24 Werktage“, lagernd „2–4 Werktage“, ausverkauft versteckt ✅; Varianten + Vater zurückgestellt. Begriffe 7525–7527 bleiben (werden ohnehin gebraucht), Test-Begriffe 7515/7516 gelöscht, Option disable_not_in_stock dort jetzt yes. **Probe-Snippet 24820** (Route lieferzeiten, Funktionsname nahtlos_lz_probe_anlegen) auf MeaLana → mit 19490 löschen, sobald 1.15.1 hochgeladen.
- Alle 4 Shops: Germanized zeigt Lieferzeit auf Produktseite/Liste/Warenkorb/Kasse/Bestellung/Mails (an), disable_not_in_stock war überall aus.

**Stand 2026-12-09 abends:** 1.0.45 LIVE (Jacky), Connector 1.15.1 in allen 4 Shops (MeaLana per Plesk), Probe-Snippets 19490 + 24820 auf MeaLana im Papierkorb, Farbfelder kommen dort aus dem Connector ✅. Handbuch hochgeladen (121 Dateien). Bis dahin noch kein Shop-Artikel mit Lieferzeit (Komplettabgleich ausständig); disable_not_in_stock nur auf MeaLana an – die anderen setzt der Connector beim ersten Lieferzeit-Abruf.

**Befund 2026-12-09 spät:** Komplettabgleich SOW/Bio änderte nichts (indra ok, weil dort Artikel fällig waren) – der Komplettabgleich schickt nur fällige Artikel (`aktualisiert_am > synced_at`). Lösung **1.0.46** (74436cd): Kästchen „alle Artikel neu“ in der Sync-Karte (`shop_sync_start.php` markiert alle Artikel des Shops, Log `shop.komplettabgleich_alle`). Sofort-Umweg ohne Paket: Kanal → Bearbeitung 4→5 speichern, zurück auf 4 speichern (markiert alle), dann Komplettabgleich.

**Endlosschleife neu.mealana (2026-12-09):** CB-Bride + HN-safe-col blieben nach jedem Durchlauf fällig, einzeln geprüft aber nicht. Ursache: Merkmal-Prüfwert (`MERKMALE_HASH_*`) hatte die Kinder-Farbfamilien-Abfrage IN der Aggregat-Abfrage, zwei Ebenen hoch auf a.id → MariaDB-Subquery-Cache rechnet in der Fällig-Liste mit Werten eines anderen Artikels. Fix **1.0.47** (ff191d9): zwei getrennte Unterabfragen, gleiche Werte (Dev 7.213 Väter geprüft); dazu Abbruch nach 3 gleichen Durchläufen mit Artikelnummern + Zeitstempeln (42ffa75). **Lehre:** keine verschachtelten korrelierten Unterabfragen, die über mehrere Ebenen auf die äußere Zeile zeigen.

SOW/Bio/indra 2026-12-09 geprüft ✅ (indra: 21 Holzschilder ID-W ohne Lieferzeit → nochmal „alle Artikel neu“).

**✅ Abgeschlossen 2026-12-09:** 1.0.47 LIVE, alle 4 Shops mit „alle Artikel neu“ abgeglichen. Ohne Lieferzeit nur gewollt: Downloads (MEA-123Hase …), Workshops (MEA-WS-*), Entwürfe. Option ausblenden überall an. (alte Zeile:) MeaLana nach 1.0.47 abgleichen → Stichprobe mit `scratchpad/lz_live_check.js` (Lieferzeit am Vater + Varianten, Option ausblenden an).
