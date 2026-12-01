---
name: bug_messe_chargen_verlust
description: Messe verlor Chargen bei Artikeln mit Chargen ohne Chargenpflicht – behoben + Live repariert 2026-12-01 (1.0.33), Reparatur-Skript messe_chargen_reparieren.php für Live
metadata:
  type: project
---

Gefunden von Jacky 2026-12-01 (Papier-Messe → Rücklagerung → ERP→JTL-Export #3 zeigte Paare „+n ohne Charge / −n Charge X“).

**Ursache:** messe_vorbereiten.js öffnete die Chargen-Auswahl nur bei charge_pflicht. Artikel mit Chargen ohne Pflicht (z. B. KSW-…) gingen mit charge NULL raus; LagerRepository::reduziereBestand(NULL) nimmt still die größte Charge, Messe-Lager bekam „ohne Charge“, Rückkehr buchte „ohne Charge“ zurück.

**Fix (Commit 795e979):** Auswahl auch bei `hat_chargen`; `MesseSyncService::chargenAufteilen()` verteilt chargenlose Positionen serverseitig auf echten Bestand (erst ohne Charge, dann älteste Charge). Test Hin/Rück mit Charge ✅.

**Live ✅ 2026-12-01:** 1.0.33 eingespielt. Repariert NICHT per Skript (zu viele mehrdeutige Chargen), sondern: Export #3 als „in JTL eingespielt“ bestätigt (ohne Einspielen), dann JTL-Export hochgeladen → ERP = JTL-Stand. Der Fehler hatte auch Menge erfunden (GREATEST(0,…) auf nur einer Charge: 12 raus, nur 10 abgezogen, 12 zurück). Mehrere Chargen pro Farbe getestet (1+4 hin und zurück ✅). Skript `messe_chargen_reparieren.php` bleibt für künftige Fälle.

Nebenbefund: `tools/paket/bauen.php` stürzt manchmal mit PHP-Segfault ab (keine Meldung, ZIP fehlt) → einfach nochmal bauen und ZIP prüfen.

**How to apply:** Überall, wo Ware ohne Charge bewegt wird, an reduziereBestand(NULL) denken (nimmt irgendeine Charge!). Verwandt: [[project_kasse_naechste_punkte]], [[project_jtl_parallelbetrieb]].
