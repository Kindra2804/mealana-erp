---
name: project_lieferzeit
description: Voraussichtliche Lieferzeit wie JTL (Lieferant + Bearbeitung / Standard 14 / manuell, je Kanal) – 2026-12-09 ERP gebaut (Migr. 282), Shop-Übertragung an Germanized noch AUS bis REST-Test
metadata:
  type: project
---

Wunsch Jacky 2026-12-09 (wie JTL). Entscheidungen: Lieferzeit **immer** anzeigen, lagernd „2–4 Werktage“, alles in **Werktagen**, Bearbeitungszeit + Standard-Lieferzeit **je Kanal** (MeaLana 4 / 14). indra-design: Jacky stellt nicht lagernde Schilder auf ÜV → dort greift die Standard-Lieferzeit (14 = Produktion), nichts extra.

**Gebaut (bcac6b6, Notiz docs/versionen/1.0.45.md, nächste Migration 283):**
- Migr. 282: `shops.lieferzeit_lager_text/bearbeitungszeit_tage/ersatz_lieferzeit_tage`, `artikel.lieferzeit_modus` (berechnet|standard|manuell; bestehende lieferzeit_text → manuell).
- `src/modules/shop/LieferzeitService.php`: lagernd → Kanaltext; nicht lagernd + ÜV → Modus (Kind nimmt Modus/Text vom Vater; Lieferanten-Tage: Standard-Lieferant-Zeile Kind → Vater → lieferanten.lieferzeit_tage; + Bearbeitung; sonst Ersatz); ohne ÜV → null; Typ ohne Lager → null; keine_lagerbestandsfuehrung → immer Nachbestell-Lieferzeit.
- Artikel → Stammdaten „Lieferzeit“: Auswahl + Anzeige Ergebnis/Quelle (Kind: „kommt vom Vater“). Einstellungen → Kanäle: 3 Felder, Änderung markiert alle Artikel des Kanals für den Abgleich. Lieferanten-Lieferzeit / Artikel-Lieferant geändert → betroffene Artikel markiert.
- Belege (DokumentService::ladePositionen, nur lagergeführte Artikel mit Bestand ≤ 0) + AB-Mail (dokument_erstellen.php) nehmen die berechnete Lieferzeit.
- Shop: `ShopSyncService::baueLieferzeitFelder()` → Germanized `delivery_time: {name: …}` je Variante/Einzelartikel (nicht am variablen Vater, nicht Workshops). **Schalter `LIEFERZEIT_SENDEN = false`** – REST-Format (Anlegen per name, Löschen) erst an einem Shop testen (Test gegen echten SOW wurde blockiert → Jacky um OK für neu.mealana.at gefragt). Ausverkauft ohne ÜV bekommt die Nachbestell-Zeit (Germanized soll sie bei „nicht vorrätig“ ausblenden – Einstellung prüfen).

**Offen:** REST-Test + Schalter an, Germanized-Option „Lieferzeit bei nicht vorrätig ausblenden“ je Shop, Handbuch (Kanäle + Artikel), Paket 1.0.45; nach Live-Einspielen läuft ein voller Abgleich (alle Artikel markiert), wenn Kanal gespeichert wird.
