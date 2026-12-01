---
name: bug_messe_chargen_verlust
description: Messe verlor Chargen bei Artikeln mit Chargen ohne Chargenpflicht – behoben 2026-12-01 (1.0.33), Reparatur-Skript messe_chargen_reparieren.php für Live
metadata:
  type: project
---

Gefunden von Jacky 2026-12-01 (Papier-Messe → Rücklagerung → ERP→JTL-Export #3 zeigte Paare „+n ohne Charge / −n Charge X“).

**Ursache:** messe_vorbereiten.js öffnete die Chargen-Auswahl nur bei charge_pflicht. Artikel mit Chargen ohne Pflicht (z. B. KSW-…) gingen mit charge NULL raus; LagerRepository::reduziereBestand(NULL) nimmt still die größte Charge, Messe-Lager bekam „ohne Charge“, Rückkehr buchte „ohne Charge“ zurück.

**Fix (Commit 795e979):** Auswahl auch bei `hat_chargen`; `MesseSyncService::chargenAufteilen()` verteilt chargenlose Positionen serverseitig auf echten Bestand (erst ohne Charge, dann älteste Charge). Test Hin/Rück mit Charge ✅.

**Live-Reparatur offen (Jacky nach 1.0.33 – 1.0.32 war ohne den Fix schon eingespielt):** `php scripts/messe_chargen_reparieren.php` (Liste) → `--sync=N` (Plan) → `--ausfuehren` (chargeNachtragen, einzige Charge bzw. größter Fehlbestand ggü. JTL-Basis, sonst manuell). Danach offenen JTL-Export #3 **verwerfen** und neu erstellen – NICHT den alten einspielen.

Nebenbefund: `tools/paket/bauen.php` stürzt manchmal mit PHP-Segfault ab (keine Meldung, ZIP fehlt) → einfach nochmal bauen und ZIP prüfen.

**How to apply:** Überall, wo Ware ohne Charge bewegt wird, an reduziereBestand(NULL) denken (nimmt irgendeine Charge!). Verwandt: [[project_kasse_naechste_punkte]], [[project_jtl_parallelbetrieb]].
