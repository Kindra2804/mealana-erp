---
name: project-tablet-wireguard
description: "Idee Jacky 2026-11-15 — Android-Tablet per WireGuard ans Live-ERP hängen, um das ERP unterwegs ohne Laptop dabeizuhaben; „zwischendurch, wenn es passt“ ausprobieren"
metadata:
  node_type: memory
  type: project
  originSessionId: 45fa858c-4d70-4cd6-a73f-aea781e36d6e
  modified: 2026-12-07T16:24:05.642Z
---

Jacky (2026-11-15): Ein Android-Tablet soll per **WireGuard-App für Android** ans Live-ERP (VPN wie Babsis Laptop, Server 10.13.13.1) — dann ist das Live-ERP immer dabei, auch ohne Laptop. Tablet ist schneller eingepackt und hält länger mit Akku. Kein Termin, „zwischendurch, wenn es passt“ gemeinsam probieren.

**Why:** Unterwegs (Messe, Lieferant, Kundenbesuch) aufs ERP zugreifen, ohne den Laptop mitzunehmen.

**How to apply:** Wenn Zeit ist, Ablauf wie in docs/installation.md Anhang C („weiteren Client hinzufügen“: neues Schlüsselpaar, nächste freie IP z.B. 10.13.13.5, Peer am Server, QR-Code in der Android-App scannen). Auf Stolpersteine aus Anhang C achten (Server-Adapter „Privat“, AllowedIPs). ERP-Seiten am Tablet: Login ist seit 1.0.18 handytauglich; die Offline-/Mobil-Kasse hat ein Querformat fürs Tablet (Drucker dort per Bluetooth über den Android-Druckdialog). Siehe [[project-kasse-naechste-punkte]], [[project-infrastruktur]].


## 2026-12-07: Idee Tablet als ONLINE-Messekasse, BFR + Karte am Server
Jacky: Android-Tablet per WireGuard als Online-Kasse auf der Messe, Signatur über BFR + Karte am Server-PC (kein Kartenleser am Tablet). Nur zum Merken/Prüfen, nichts gebaut.
- Geht mit heutigem Code NICHT: Geräte-Sperre (`ArbeitsplatzService::geraetePruefung`) vergleicht Browser-IP mit Host aus `kassen.bfr_url`; bfr_url = 127.0.0.1 → nur Anfragen vom Server selbst gelten als „dieses Gerät“. Lösung später: eigenes Feld „Geräte-IP“ je Kasse (Tablet hat feste WG-IP 10.13.13.x), bfr_url bleibt 127.0.0.1.
- BFR-Fakten (Jacky 2026-12-07): ein installierter BFR = genau EINE Kassen-ID; Anzahl BFR unbegrenzt (nur Kosten), je BFR eigenes Gerät + eigene Signaturkarte. Entscheidung Jacky: Hauptkasse Laden und jede weitere signierende Kasse IMMER getrennt (eigene Kassen-ID, Karte, BFR) – keine gemeinsame Kassen-ID. Passt: Laden-BFR an der Laden-Kasse, Messe-BFR am Server-PC.
- Risiko: Online-Kasse braucht durchgehend Netz (Handy-Hotspot); bei Abbruch kein Kassieren → Rückfall Mobil-Messe/Papier.
- bfr_url-Selbstheilung gibt es nicht mehr (0360ee5), IP-Wechsel = Einstellungen → Kassen → RKSV-Registrierung → BFR-URL ändern.

## Früherer Index-Eintrag (aus MEMORY.md verschoben 2026-11-18)
- [📱 Tablet per WireGuard ans Live-ERP](project_tablet_wireguard.md) — Idee Jacky 2026-11-15, zwischendurch probieren (Android-App, Anhang C)
