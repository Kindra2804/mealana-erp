# 03 — Lager

## Konzept

MeaLana hat mehrere Lager:
- **Standardlager** — das normale Hauptlager
- **Lager Messe** — für Messen, kann auf "Messe-Modus" umgestellt werden
- **Externe Lager** — bei Partner-Händlern (Konsignation)

Der **Lagerstand** setzt sich zusammen aus:
- **Ist-Bestand** = physisch vorhanden
- **Reserviert** = für offene Aufträge vorgemerkt (noch nicht versendet)
- **Verfügbar** = Ist minus Reserviert = kann noch verkauft werden

---

## Wareneingang buchen

Wenn eine Lieferung vom Lieferanten eintrifft:

**Navigation:** Lager → Wareneingang ohne Bestellung

1. Artikel suchen (Artikelnummer, Name oder EAN scannen)
2. **Menge** eingeben
3. **EK-Preis** eingeben (aktueller Einkaufspreis)
4. **Lager** auswählen (Standard oder Messe)
5. Optional: **Charge** eingeben (bei Garnen wichtig für Farbkonsistenz)
6. Optional: **Lieferschein-Nr.** des Lieferanten eintragen
7. → **Einbuchen**

> **Wichtig:** Den EK-Preis immer aktuell eintragen — er ist die Basis für die Margen-Berechnung.

> **Auslaufartikel:** Wenn ein Auslaufartikel auf Bestand 0 war und jetzt Ware eingebucht wird, entfernt das System automatisch das Auslauf-Flag und reaktiviert den Artikel.

---

## Lagerbestand prüfen

**Navigation:** Lager → Bestandsübersicht

Die Liste zeigt alle Artikel mit:
- Aktueller Bestand je Lager
- Reservierte Menge
- Verfügbare Menge

**Filtern nach:**
- Artikel mit Bestand = 0
- Artikel unter Mindestbestand
- Einzelnes Lager

---

## Bestand korrigieren

Für einzelne Fehler (versehentlich eingebucht, nicht auffindbar, kaputt) ohne Inventurlauf: Artikel → Reiter **Lager** → **„± Bestand korrigieren“**.

1. **Lager** wählen (Lager mit Bestand stehen oben), bei Chargen die **Charge**.
2. **Neuer Bestand** eintragen, daneben steht die Differenz (z.B. −1).
3. **Grund** wählen: Fehlbuchung, Schwund / nicht auffindbar, Bruch / beschädigt, Eigenverbrauch / Muster, Gefunden / Mehrbestand oder Sonstiges (dann Notiz Pflicht).
4. **Korrektur buchen**.

Die Korrektur steht im Bewegungsprotokoll als **„Korrektur“**, mit vorher → nachher, Grund, Notiz und Benutzer. Der Shop-Bestand zieht automatisch nach. Recht: wer eine Inventur anlegen darf. Bei Vater-Artikeln korrigiert man in der jeweiligen Variante.

## Lagerbewegungen / Protokoll

Jede Buchung wird gespeichert. So lässt sich nachvollziehen warum der Bestand so ist wie er ist.

**Navigation:** Lager → Bewegungen (oder im Artikel-Detail → Tab Lager)

Zu sehen:
- Datum und Uhrzeit der Buchung
- Menge (+ Zugang, − Abgang)
- Typ (Wareneingang, Verkauf, Storno, Umlagerung …)
- Wer gebucht hat

---

## Lagerplätze

**Navigation:** Lager → Lagerplätze

Regal/Fach-Struktur unterhalb eines Lagers. Jeder Platz hat ein **Kürzel** aus Bereich (optional), Regal und Fach:

| Eingabe | Kürzel |
|---------|--------|
| Regal 3, Fach 12 | `R3-F12` |
| Bereich K, Regal 1, Fach 4 (Keller/Nachfüller) | `K-R1-F4` |

Sortiert wird nach Laufweg (R2 vor R10, Fach numerisch).

**Anlegen:**
- **+ Neuer Lagerplatz** — ein einzelnes Fach
- **+ Regal mit Fächern** — ein ganzes Regal auf einmal (z.B. Regal 3, Fach 1–20); vorhandene Fächer werden übersprungen
- Gleiche Kürzel im selben Lager sind nicht möglich

**Etiketten mit QR-Code:** Plätze anhaken → **🏷 Etiketten drucken** (ohne Auswahl: alle angezeigten), oder 🏷 in der Zeile für ein einzelnes Etikett. A4-Bogen mit 3 × 8 Etiketten à 70 × 37 mm. Angebrochener Bogen: `&start=5` an die Adresse anhängen, dann bleiben die ersten 5 Etiketten frei. Der QR-Code öffnet die Zählung dieses Fachs (siehe Inventur) und bleibt gültig, auch wenn das Kürzel später geändert wird.

**Artikel zuordnen — Stammplatz + Nachfüllplatz:**
- **Stammplatz** = das Verkaufsfach, **Nachfüllplatz** = wo der Vorrat liegt (z.B. im Keller). Mehrere Chargen dürfen im selben Fach liegen — der Platz hängt am Artikel, nicht an der Charge.
- Artikel → Reiter **Lager** → Lagerplatz. Beim Vater-Artikel: „Für alle Varianten setzen“.
- Artikelliste → Artikel anhaken → Aktion **Lagerplatz zuweisen** (Vater = alle Varianten).
- Wareneingang → **+ Platz** bei Artikeln, die noch keinen haben.
- Spalte „Lagerplatz“ in der Artikelliste (über den Spalten-Picker einblenden); in der Lagerplatz-Liste führt die Artikelanzahl zur gefilterten Artikelliste.

**Wo der Platz angezeigt wird:** Pickliste (Spalte „Platz“, Positionen nach Laufweg sortiert), Packplatz (📍 unter dem Artikel, gleiche Sortierung), Wareneingang („Gehört in …“).

Der **Bestand** wird weiterhin je Lager geführt, nicht je Fach — Verkauf und Buchungen fragen also nie nach dem Platz.

---

## Lagerwert

**Lager → Lagerwert** (nur mit Recht „Buchhaltung anzeigen“, weil Einkaufswerte zu sehen sind).

Zeigt den aktuellen Wert des Lagerbestands zu Einkaufspreisen (netto), aufgeteilt in **eigene Lager** und **bei Händlern** (Kommissionsware bleibt bis zur Verkaufsmeldung unser Bestand). Partner-Lager und Partnerware zählen nie mit.

**Welcher EK zählt?** Der erste vorhandene in dieser Reihenfolge:
1. echter EK aus dem **letzten Wareneingang** (kommt aus der Bestellung)
2. EK des **Standardlieferanten**
3. **günstigster** EK der übrigen Lieferanten
4. EK des **Vater- bzw. Originalartikels** (Varianten und Zustandsartikel -RET/-GEB/-BSC bekommen keinen eigenen EK)
5. sonst **0 €** — diese Artikel stehen in der Kachel „Artikel ohne EK“. Der Link führt zur Artikelliste mit dem Filter **„Kein EK (mit Bestand)“** zum Nachpflegen.

**Festgehaltene Werte** entstehen automatisch:
- am **Monatsende** (Cronjob `cron/lagerwert.php`, täglich spätabends einplanen — läuft nur am letzten Tag des Monats)
- beim **Start** und beim **Abschluss** jeder Inventur

Zu jedem festgehaltenen Wert gibt es eine **CSV**-Datei mit der bewerteten Bestandsliste (Lager, Artikel, Menge, EK, EK-Quelle, Wert) — z. B. für den Steuerberater. Oben auf der Seite lässt sich auch der aktuelle Stand als CSV herunterladen.

---

## Umlagerung (geplant)

Ware zwischen Lagern verschieben — z.B. Standardlager → Messe-Lager.

> Diese Funktion ist noch in Entwicklung.

---

## JTL-Abgleich (Parallelbetrieb)

Solange der MeaLana-Shop und der Laden noch in JTL buchen und SOW im ERP, gleichen wir die Bestände **mindestens einmal täglich** ab: **Lager → JTL-Abgleich**. Immer zuerst Schritt 1, dann Schritt 2.

1. **ERP → JTL:** „Export erstellen“ → Datei herunterladen → JTL-Ameise → Artikel → *Preise/Bestände (QuickSync)*. Trennzeichen Semikolon, Encoding windows-1252, Kopfzeile; Spalten Artikelnummer, Lagername, Charge, Lagerbestand; Importoption „Nur vorhandene Artikel aktualisieren“; **„Eigenen Lagerbestand aktualisieren“ = „Neuen und alten Lagerbestand addieren“**. Danach im ERP **„In JTL eingespielt“** klicken.
2. **JTL → ERP:** In JTL den eigenen Export **„Lagerabgleich_ERP“** ausführen (SQL: `docs/jtl/Lagerabgleich_ERP.sql`, alle Artikel auch mit Bestand 0) → hochladen → Vorschau prüfen → „Abgleich buchen“. Abweichungen (= Verkäufe im Laden und auf mealana.at) werden als Lagerbewegung „Korrektur durch JTL-Lagerstandsabgleich“ gebucht.

- **Sperre:** Schritt 2 geht nicht, solange ERP-Änderungen offen sind, die noch nicht exportiert und bestätigt wurden.
- **Nichts geht verloren:** Was zwischen Export und Import im ERP passiert, rechnet das ERP auf den JTL-Stand drauf und schickt es mit dem nächsten Export.
- **Ohne Charge:** SOW-Verkäufe ohne Charge gehen in der Exportdatei zuerst vom chargenlosen Bestand, dann von der ältesten Charge ab (wie LS-POS).
- **Erstabgleich:** Beim ersten Mal entfällt Schritt 1; die JTL-Datei setzt den Startbestand.
- **Nur JTL-Artikel:** Abgeglichen werden nur Artikel, die in der JTL-Datei stehen. Reine ERP-Artikel (z.B. indra-design) bleiben unberührt.
- **Plausibilitätsprüfung:** Würden mehr als 10 % der Artikel mit Bestand auf 0 fallen, muss man ausdrücklich bestätigen, dass die Datei vollständig ist.
- **Inventur im ERP:** direkt vorher abgleichen; die Differenzen gehen mit dem nächsten Export nach JTL.

---

## Wichtige Hinweise

> **Bestände nie direkt in der Datenbank ändern!** Immer über den Wareneingang oder die Storno-Funktion im Auftragsmodul. Direkte DB-Änderungen zerstören das Bewegungsprotokoll.

> **Negativer Bestand:** Bei Artikeln mit "Überverkauf erlaubt" kann der Bestand unter 0 fallen. Das System zeigt eine Warnung — aber es ist gewollt.

---

## Häufige Probleme

| Problem | Lösung |
|---------|--------|
| Bestand stimmt nicht mit der Realität | Bewegungsprotokoll prüfen — wann wurde zuletzt gebucht? |
| Artikel erscheint nicht im Wareneingang | Artikel aktiv? Artikelnummer korrekt? |
| Charge-Nummer fehlt | Im Wareneingang nachträglich nicht mehr änderbar — bei nächster Lieferung eintragen |
