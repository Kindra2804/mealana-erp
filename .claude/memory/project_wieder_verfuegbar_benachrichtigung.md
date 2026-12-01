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

**Shops ✅ 2026-12-01:** Connector **1.10.2** in indra/SOW/Bio (1.10.2: ausverkaufte Farben blass + durchgestrichen über eigene JSON-Liste `script.nahtlos-vw-aus` nach der Variantentabelle, weil Woo ab 30 Varianten kein data-product_variations mitschickt; Text-Felder line-through, Farb-/Bildfelder Diagonale; 1.10.0 hatte `<form>` im Varianten-Warenkorb-Formular → Browser verwirft verschachteltes form; jetzt div + Knopf + Enter-Abfang, Felder ohne name/required), ausblenden = no, Datenschutz-Abschnitt nach Newsletter (Sie-Form, Löschfristen). Klick-Test je Shop mit Testadresse, danach gelöscht. Skript `.claude-browser-tools/connector_110.js` (LIB=wp_lib|sow_lib|bio_lib), wiederholbar. Farbfelder (Swatches) verstecken das select → per jQuery setzen.
- Datenschutz: E-Mail wird nach Versand / Entfernen / 12 Monaten ohne Wiederkehr geleert.

**Offen:** Jacky spielt Paket 1.0.32 am Live ein + Windows-Aufgabe 07:00; erste echte Anmeldung/Mail beobachten. MeaLana-Shop (JTL) bekommt es beim Umzug.

**How to apply:** Bei Änderungen an der Shop-Bestandslogik dieselbe Rechnung hier mitziehen. Verwandt: [[project_woo_shop_checkliste]], [[project_shop_anzeige_merkmale]].
