---
name: project_shop_anzeige_merkmale
description: "2026-11-26 geplant: Merkmale + Auszeichnung als Woo-Attribute/Filter, Pflege-Box mit Symbolen + Badges im Connector-Plugin, Sale-Badge mit % + „Alter Preis“; zuerst sockenwolle-online"
metadata:
  node_type: memory
  type: project
  originSessionId: e3f99429-4c56-407b-a054-e920207a65aa
  modified: 2026-11-26T10:03:25.913Z
---

**Stand 2026-11-26:** Merkmale (inkl. Pflege, Auszeichnung GOTS/BIO/Handgefärbt) gehen NICHT in den Shop – ShopSyncService schickt nur Varianten-Achsen + Hersteller als attributes. Jacky stimmt zu, „gleich einplanen“, zuerst SOW.

Plan (von Jacky abgenommen, gestartet 2026-11-26):
1. ERP→Woo: alle Merkmale außer lauflaenge_bereich/maschenprobe_10cm als globale Attribute (wie Hersteller-Zuweisung), Filter-Archive für Garngruppe, Nadelstärke, Wollqualität, Auszeichnung.
2. Connector-Plugin (nach 1.8.0): Pflege-Box mit Symbolen (Zeichnungen aus src/modules/schilder/PflegeSymbole.php, 22 Schlüssel seit Migr. 265) + Auszeichnungs-Badges.
3. Plugin: Sale-Badge „SALE 36%“ (bei Varianten „bis zu“) + Zeile „Alter Preis: ~~x~~“ wie alter JTL-Shop; Omnibus-30-Tage-Tiefstpreis mit Germanized prüfen.
4. Je Shop einmal Filter-Blöcke „Nach Attribut filtern“ in die Seitenleiste.

- ✅ Schritt 1 (45e11c1, Migr. 266 artikel_shops.merkmale_hash): baueMerkmalAttribute() in ShopSyncService, Attribut je Merkmal über Namen (Cache je Shop, neu mit slug=merkmal-slug, order_by menu_order), Terms slug=merkmal_werte.symbol (hand30, gots, bio, gg_a, lb_450 …) + menu_order; Achse gleichen Namens (Nadelstärke) teilt Attribut; Fälligkeit über MD5 der wert_ids (alle Schreibwege); nur mit Fake-Client getestet, NICHT gegen echten Shop. Wert-Umbenennung im ERP = neuer Term (alter bleibt stehen). Live: nach Merkmal-Import werden alle SOW/Bio-Artikel mit Merkmalen einmal neu übertragen. **Nächste Migr. 267.**

- ✅ Schritt 2 (7edcba2): Connector-Plugin **1.9.0** (ZIP D:/ERP/pakete/nahtlos-connector-1.9.0.zip, noch nicht installiert): includes/pflege-auszeichnung.php – Attribute über NAMEN „Pflege“/„Auszeichnung“ gefunden, Symbol = Term-Slug; Pflege-Kasten summary prio 35, Badges summary prio 6 + Liste über woocommerce_get_price_html prio 25 (wie Mengen-Badge, wegen Blocksy-Karten); GOTS weiß mit grünem Rahmen, BIO grün, Handgefärbt lila, sonst grau. PflegeSymbole.php = Kopie, Prüfung tests/pflege_symbole_test.php. ERP: pflege in MERKMALE_NUR_FILTER (unsichtbar in Zusätzliche Informationen). Nur mit WP-Attrappe getestet – im echten Shop (Blocksy) Position prüfen!

- ✅ Schritt 3 (2026-11-26): includes/sale-anzeige.php im Plugin 1.9.0 – woocommerce_sale_flash → „SALE 36%“/„SALE bis X%“, woocommerce_get_price_html prio 15 → Preis + „Alter Preis: ~~x~~“ (nur bei EINEM Preis, Spannen bleiben Woo). Vergleichspreis zentral in nahtlos_vergleichspreis() = regulärer Preis. **Omnibus offen:** ERP hat KEINE Preis-Historie (artikel_preise ohne Verlauf, preis_aktionen_positionen leer) → 30-Tage-Tiefstpreis bräuchte Verlaufstabelle (z.B. täglicher Schnappschuss effektiver Preis) + Meta an Woo; Jacky noch fragen. Ob Blocksy woocommerce_sale_flash nutzt: im echten Shop prüfen.

- ✅ 2026-11-26: ERP 1.0.31 LIVE (Jacky). Plugin 1.9.0 auf SOW + Bio installiert (Skript .claude-browser-tools/connector_19.js, LIB=sow_lib|bio_lib), Seiten laden ohne Fehler; kein Sale-Artikel in beiden Shops, Badges/Pflege erst nach Merkmal-Import sichtbar. indra-design ebenfalls 1.9.0 (2026-11-26, LIB=wp_lib).

Babsi verschiebt „Zum Filzen geeignet“ im Live von Pflege zu Auszeichnung.

Zusammenhang [[project_merkmale]], [[project_shop_sync]], [[project_preisschilder]].

- ✅ Schritt 4 SOW (2026-12-02): Blocksy woo_categories_has_sidebar=yes, woo_categories_sidebar_position=left; sidebar-woocommerce = klassische Widgets (woocommerce_layered_nav_filters-1, layered_nav-1..6: farbfamilie, hersteller, lauflaenge_bereich, maschenprobe_10cm, wollqualitaet, auszeichnung – alle „oder“, Liste; price_filter-1), gesetzt per Temp-Snippet 39 (/claude/v1/option + /mods, danach AUS). Sicherung vorher: .claude-browser-tools/sow_sidebars_widgets_vorher.json + sow_layered_nav_vorher.json. Getestet: Filter blau -> 21 Treffer. Nadelstärke bewusst weg (Werte uneinheitlich: 2 / 2,00 / 2-2,5). **Offen:** Handy – Blocksy blendet die Seitenleiste mobil aus (keine Filter am Handy) -> Entscheidung Babsi (Filter-Knopf mit Ausklapp-Fenster vs. Seitenleiste oben/unten); Bio + indra danach gleich.
- ✅ Handy (2026-12-02, Babsi/Jacky Variante 1): Connector **1.11.0** (2874778, includes/filter-handy.php): Knopf „Filter (n)“ unter 1000 px, öffnet aside#sidebar als Fenster links (wird dafür an <body> gehängt – Blocksy-Container = eigene Ebene, sonst lag der Schatten drüber). SOW installiert + getestet (Skript .claude-browser-tools/connector_111.js, LIB=…). **Offen:** Bio + indra: Connector 1.11.0 + sow_filter_setzen.js sinngemäß (LIB, Temp-Snippet-ID je Shop prüfen); Nadelstärke-Werte vereinheitlichen, dann als Filter.
- 2026-12-02: Nadelstärke-Filter (d889649, Migr. 271 → nächste 272): nadel_garn (aus nadelstaerke, Bereiche aufgefächert, MerkmalService::bereicheAbleiten) + nadel_nadel (aus Stärke-Achswerten der Nadel-Varianten bzw. Name, am Vater, NUR_KIND), Nadelstaerke.php + NadelstaerkeService, scripts/nadelstaerken_setzen.php. SOW-Widgets layered_nav-7/8 schon gesetzt (unsichtbar bis Werte da). 1.0.37 gesammelt: Merkmal-Sortierung (c2cc1c3) + Nadelstärke-Filter – noch nicht gebaut. Achtung: migrate.php run spielt ALLE offenen ein (270 lief dadurch auch auf Dev, harmlos).
- 2026-12-02: 1.0.37 GEBAUT (2b7dedf): Merkmal-Sortierung, Nadelstärke-Filter, Einzelnadel-Haken; Handwerte bleiben, wenn nichts erkennbar. Live: einspielen + scripts/nadelstaerken_setzen.php.
- 2026-12-02: Connector **1.11.1** (SOW installiert): Filtergruppen eingeklappt (offen: Aktive Filter, Gruppen mit Auswahl, in Sitzung aufgeklappte). connector_111.js nimmt ZIP=… als Umgebungsvariable.
- 2026-12-02: Connector **1.11.2** (SOW installiert): Filter-Spalte am Computer per Knopf über den Artikeln ein-/ausblendbar, Standard aus (Artikel 293 statt 195 px), bei aktivem Filter an, Wahl im localStorage nahtlos_filter_spalte. Offen: Bio + indra (connector_111.js mit ZIP=…, Filter-Widgets wie sow_filter_setzen.js).
- ✅ 2026-12-02 ABGESCHLOSSEN: Connector **1.11.3** in SOW + bio-wolle + indra-design (Preis-Regler sichtbar, 1-€-Schritte). Filter-Seitenleiste in Bio + indra per `.claude-browser-tools/filter_einrichten.js` (LIB=…; Sicherungen <shop>_sidebars_widgets_vorher.json; indra Temp-Snippet 35572 angelegt + deaktiviert, Bio Snippet 34 aus). Test: alle 3 ohne JS-Fehler. Bio zeigt Nadelstärke-Filter erst nach 1.0.37 + scripts/nadelstaerken_setzen.php am Live. MeaLana-Shop später genauso.
