---
name: feedback-connector-gleich
description: NAHTLOS Connector immer in allen Woo-Shops auf derselben Version halten (MeaLana, SOW, bio-wolle, indra-design)
metadata:
  type: feedback
---

Jacky 2026-12-11: „Die Connectoren werden wir immer in allen Shops gleich halten.“ Jede neue Connector-Version kommt in **alle** Woo-Shops, nicht nur in den, für den sie gebaut wurde.

**Why:** Einheitlicher Stand = weniger Fehlersuche, ERP (`ShopVerbindungstest::AKTUELLER_CONNECTOR`) prüft gegen eine Version.

**How to apply:** Nach jedem Connector-Bau ohne Rückfrage einplanen: SOW/Bio/indra per `LIB=sow_lib|bio_lib|wp_lib node wp_plugin_installieren.js <zip> nahtlos-connector/nahtlos-connector`, MeaLana per Plesk (Jacky, ZIP-Upload im WP gibt 403). Danach Caches leeren + Menü/Seite kurz prüfen. Neue Funktionen so bauen, dass sie ohne ERP-Einstellung nichts ändern (Standard aus), damit das gleichzeitige Ausrollen gefahrlos ist. Siehe [[project-mealana-shop-design]].
