---
name: project_wieder_verfuegbar_benachrichtigung
description: „Benachrichtigen, wenn wieder verfügbar“ – 2026-12-01 gebaut (Migr. 267, Connector 1.10.0, Cron 07:00 gebündelt, Bestellvorschläge); Shop-Test + Live offen
metadata:
  type: project
---

Wunsch Babsi, Entscheidung Jacky 2026-12-01: selbst gebaut (ERP = Quelle der Wahrheit), kein Woo-Plugin.

**Gebaut 2026-12-01** (Commits ee61ba4, 76cf09d; Notiz docs/versionen/1.0.32.md):
- Migr. 267 `verfuegbar_wuensche` (E-Mail verschlüsselt + Hash, status offen/benachrichtigt/entfernt). Nächste Migration **268**.
- `VerfuegbarWunschService`: abholen() im cron/shop_sync.php (Connector GET verfuegbar/wuensche, danach POST …/erledigt löscht im Shop), benachrichtigen() in **cron/verfuegbar_benachrichtigen.php täglich 07:00** (Jacky: dann sind Wareneingänge des Vortags drin und Verkauftes weg), Verfügbarkeit = findBestandInfo (eigene Lager ohne Messe minus Reservierungen), gebündelt je Adresse+Shop, Mail `mails/wieder_verfuegbar.html.twig` mit Bild (BelegBilder::immerAnreichern).
- Seite Verkauf → 🔔 Wartelisten (`auftraege/wartelisten.php`), Bestellvorschläge: „🔔 x warten“, oben, Vorschlag ≥ Wartende.
- Connector 1.10.0 (`includes/verfuegbar.php`): Formular über Filter woocommerce_get_stock_html (auch Varianten), öffentlicher REST POST verfuegbar/anmelden ohne Nonce (WP Super Cache), Honeypot + 10/h je IP; nur wenn nicht vorrätig und backorders nicht erlaubt, SKU nötig.
- Kein Double-Opt-in (Jacky: Pflicht-Häkchen reicht), Häkchen-Text als Nachweis gespeichert.

**Offen:** Plugin in einem Shop testen (keine lokale WP-Instanz), „Nicht vorrätige ausblenden“ je Shop aus, Datenschutz-Satz, Windows-Aufgabe 07:00 am Live, Paket 1.0.32.

**How to apply:** Bei Änderungen an der Shop-Bestandslogik dieselbe Rechnung hier mitziehen. Verwandt: [[project_woo_shop_checkliste]], [[project_shop_anzeige_merkmale]].
