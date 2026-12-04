# Partner & Händler

Dieses Kapitel behandelt zwei Arten der Zusammenarbeit:

- **Partner** – andere Betriebe oder Personen, deren Ware **Sie** im Geschäft verkaufen, z. B. in einem gemieteten Regalfach.
- **Händler** – Geschäfte, die **Ihre** Ware verkaufen. Die Ware bleibt Ihre, bis der Händler meldet, was verkauft ist.

## Partner: drei Verkaufsarten

Jeder Partner hat genau eine Verkaufsart. Welche passt, klären Sie am besten mit Ihrer Steuerberatung.

| Verkaufsart | Was bedeutet das? |
|---|---|
| **Fremdrechnung** | Sie verkaufen **im Namen und auf Rechnung** des Partners. Das ist nicht Ihr Umsatz. Das Geld geben Sie an den Partner weiter. |
| **Kommission** | Sie verkaufen als eigenen Umsatz. Der Partner stellt Ihnen eine Rechnung zum vereinbarten Einkaufspreis (Verkaufspreis minus Provision). |
| **Spende** | Der Erlös geht als Spende z. B. an einen Verein. Das Bargeld kommt in eine eigene Spendenlade. |

Zusätzlich kann jeder Partner ein **Mietfach** haben. Die Fachmiete ist immer eine eigene Rechnung – sie wird nie mit den Verkäufen verrechnet.

## Einen Partner anlegen

1. **Partner → Partnerliste** → [[+ Neuer Partner]]. Es öffnet sich ein Fenster.
2. **Name** und **Adresse** – die Adresse steht am Kassenbon und auf der Abrechnung.
3. **Verkaufsart** wählen. Darunter steht kurz, was sie bedeutet.
4. Nur bei Kommission: **Provision %** (auf netto) und der Lieferant, der Ihnen die Rechnung stellt.
5. **Kleinunternehmer** anhaken, falls das zutrifft.
6. E-Mail, Bankverbindung, UID-Nummer, Notiz – dann [[Speichern]].

![Einen neuen Partner anlegen](partner_neu.png)

Steht in der Partnerliste „Adresse fehlt“, tragen Sie die Adresse bitte nach. Verkaufen Sie im Namen des Partners (Fremdrechnung), muss sein Name und seine Anschrift auf dem Kassenbon stehen. Auch die Abrechnung und das Zahlungsaviso gehen an diese Adresse.

## Partnerware

Die Ware eines Partners liegt in einem eigenen **Partner-Lager** – nicht im Bestand Ihres Geschäfts. So bleibt immer klar, was wem gehört.

**Einrichten:** Partner öffnen → [[Partner-Lager anlegen]]. Seine gemieteten Fächer werden darin automatisch Lagerplätze.

### Artikel des Partners anlegen

Reiter **Artikel** beim Partner:

- Bezeichnung, Verkaufspreis, Umsatzsteuer, EAN und Fach eintragen.
- Die Artikelnummer beginnt immer mit `XP` und der Partnernummer, z. B. `XP01-0001`. Lassen Sie das Feld leer, zählt NAHTLOS selbst weiter.
- Partnerware legen Sie **nur hier** an, nicht über die normale Artikelanlage.
- Partnerware steht nicht in der normalen Artikelliste und geht nie in den Online-Shop.

!!! tipp "Partner mit eigenem NAHTLOS"
    Arbeitet der Partner selbst mit NAHTLOS, exportiert er seine Artikel (Artikelliste → anhaken → „📦 Für Mietfach exportieren“). Sie übernehmen die Datei beim Partner mit **📥 Aus NAHTLOS-Datei übernehmen**. Zuerst kommt eine Vorschau, dann übernehmen Sie. Bestand kommt dabei nicht mit – den buchen Sie mit „Ware übernehmen“.

### Ware übernehmen und zurückgeben

Reiter **Bestand** beim Partner:

- [[📥 Ware übernehmen]] – Mengen eintragen oder scannen, dann [[Buchen]]. Es entsteht ein **Übernahmeschein** als PDF zum Unterschreiben. Fehlt ein Artikel noch, legen Sie ihn dort mit [[+ Neuer Artikel]] gleich an.
- [[📤 Rückgabe an Partner]] – höchstens den aktuellen Bestand. Es entsteht ein **Rückgabeschein**.

### Partnerware an der Kasse

Die Kundin bekommt immer **einen** Bon und zahlt alles auf einmal. Im Warenkorb steht bei Partnerware klein „im Namen von …“ bzw. „Spende für …“.

| Verkaufsart | Am Bon | Ihr Umsatz? |
|---|---|---|
| **Kommission** | normale Zeile | ja |
| **Fremdrechnung** | eigener Abschnitt „Verkauft im Namen und auf Rechnung von …“ mit den Steuerangaben des Partners | nein – das Geld wird weitergegeben |
| **Spende** | eigener Abschnitt „Spende für …“ | nein – Bargeld kommt in die Spendenlade |

Im Tagesabschluss (Z-Bon) steht der eigene Umsatz getrennt von den **Partnerumsätzen**.

### Abrechnen mit dem Partner

**Fremdrechnung und Spende** – Reiter **Konto & Auszahlung**:

- **Offen** zeigt, was Sie dem Partner schulden.
- Zeitraum wählen → **📄 Verkaufsaufstellung** bzw. **Spendenliste** als PDF.
- [[Auszahlung buchen]]: Betrag, Datum und Art (Überweisung, bar aus der Kasse oder Spendenlade übergeben). Es entsteht ein **Zahlungsaviso** als PDF.

**Kommission** – Reiter **Kontrollliste**: verkaufte Menge × Einkaufspreis je Artikel im Zeitraum. Damit prüfen Sie die Rechnung des Partners. Die Rechnung selbst buchen Sie wie einen normalen Einkauf.

In den Reitern **Bewegungen** und **Belege & Verkaufsliste** steht jede Übernahme, jeder Verkauf und jede Rückgabe.

## Mietfächer

{{modul:partner}}

Ein Mietfach ist ein Regal, eine Vitrine oder ein Tisch in Ihrem Geschäft, den ein Partner mietet.

![Ein neues Mietfach anlegen und die Karte „Fachmiete verrechnen“](partner_fach.png)

**Fach anlegen:** **Partner → Mietfächer** → [[+ Neues Fach anlegen]] mit Bezeichnung, Ort, Maßen und Mietpreis (netto).

**Vermieten:**

1. Beim freien Fach auf [[Vermieten]].
2. Partner und **Miete pro Monat** (netto) wählen.
3. **Mietbeginn** ist immer ein Monatserster. Mietende leer lassen = unbefristet.
4. [[Vertrag starten]].

**Kündigen:** beim belegten Fach [[Kündigen]], dann [[Vertrag beenden]]. Das Mietende ist immer ein Monatsletzter.

!!! info "Fach „nicht aktiv“"
    Nehmen Sie das Häkchen **aktiv** weg, kann das Fach nicht neu vermietet werden. Ein laufender Vertrag läuft trotzdem weiter. Zum Beenden nehmen Sie [[Kündigen]].

### Fachmiete verrechnen

Die Miete wird monatlich **im Voraus** verrechnet: ab 2 Tage vor Monatsende für den Folgemonat. Das passiert jeden Tag automatisch. Sie können auch auf der Mietfächer-Seite in der Karte **Fachmiete verrechnen** auf [[Jetzt verrechnen]] klicken.

- Je Partner und Monat entsteht **eine Rechnung** mit einer Zeile je Fach.
- Beim ersten Mal legt NAHTLOS aus dem Partner einen **Kunden** an (dafür braucht es die Adresse).
- Danach ist es eine ganz normale Rechnung: mailen, Zahlung buchen, Mahnung – wie bei jedem Auftrag (siehe [Aufträge](auftraege.html)).

## Händler

{{modul:haendler}}

Händler sind Geschäfte, die Ihre Ware **auf Kommission** verkaufen. Die Ware liegt beim Händler, gehört aber Ihnen. Abgerechnet wird erst, wenn der Händler meldet, was verkauft ist.

![Die Händler-Übersicht mit dem Standard-Händlerrabatt](partner_haendler.png)

### Einen Händler einrichten

1. Den Händler zuerst als **Kunden** anlegen (siehe [Kunden](kunden.html#einen-kunden-anlegen)).
2. Auf der Kundenseite [[Als Händler einrichten]]. NAHTLOS legt für ihn ein eigenes Lager an und stellt die Kundengruppe auf „Händler“.
3. Unter **Verkauf → Händler** den **Standard-Händlerrabatt %** festlegen. Er gilt auf den Endkunden-Preis (netto).

Für einzelne Artikel können Sie einen eigenen Händlerpreis festlegen (siehe [Händlerpreise](preise.html#haendlerpreise)). Er hat Vorrang vor dem Rabatt.

### Ware liefern, Verkäufe abrechnen

Öffnen Sie den Händler unter **Verkauf → Händler**:

- [[🚚 Ware liefern]] – Artikel scannen oder suchen, Menge, Lager, aus dem die Ware kommt. Es entsteht ein **Lieferschein** mit Händlerpreis und empfohlenem Verkaufspreis.
- [[🧾 Verkauf melden & abrechnen]] – der Händler meldet, was verkauft ist (oder was noch da ist – NAHTLOS rechnet dann den Verkauf aus). Daraus entsteht eine **Rechnung** (netto) zum Preis bei der Lieferung.
- [[↩ Rücknahme]] – Ware kommt zurück in Ihr Lager.
- [[⚠ Schwund]] – Ware ist weg, wird aber nicht verrechnet.

Unter **Bestand**, **Belege & Rechnungen** und **Bewegungen** sehen Sie jederzeit, was beim Händler liegt.

## Häufige Fragen

**Ein Partner-Artikel lässt sich an der Kasse nicht finden.**
Ist er beim Partner angelegt und aktiv? Ist Bestand im Partner-Lager (Ware übernommen)?

**Kann ich die Fachmiete mit den Verkäufen verrechnen?**
Nein. Miete und Verkäufe sind getrennt: Der Partner bezahlt die Mietrechnung, Sie zahlen ihm seine Verkäufe aus.

**Ein schon verrechneter Monat soll gekündigt werden.**
Zuerst die Mietrechnung gutschreiben (Rechnungskorrektur), dann kündigen.
