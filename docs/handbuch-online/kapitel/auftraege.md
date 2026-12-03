# Aufträge

Ein **Auftrag** ist eine Bestellung eines Kunden – egal ob sie aus dem Online-Shop kommt, telefonisch angenommen wurde oder an der Kasse entstanden ist. Am Auftrag hängt alles, was dazugehört: die Artikel, die Zahlungen, die Lieferung und alle Belege (Auftragsbestätigung, Lieferschein, Rechnung).

Online-Bestellungen kommen automatisch alle 15 Minuten aus Ihren Shops. Sie müssen sie nicht abtippen.

## Zwei Status: Zahlung und Lieferung

Jeder Auftrag hat **zwei getrennte** Status. Das ist Absicht: Ein Auftrag kann bezahlt, aber noch nicht verschickt sein – oder verschickt, aber noch nicht bezahlt (Kauf auf Rechnung).

| Zahlungsstatus | Bedeutung |
|---|---|
| **ausstehend** | Es ist noch kein Geld eingegangen |
| **teilbezahlt** | Ein Teil ist bezahlt, ein Rest ist offen |
| **bezahlt** | Alles bezahlt |
| **erstattet** | Geld wurde zurückgezahlt (z. B. nach einer Rückgabe) |
| **storniert** | Der Auftrag wurde storniert |

| Lieferstatus | Bedeutung |
|---|---|
| **neu** | Gerade eingegangen |
| **in Bearbeitung** | Wird gepackt bzw. steht auf einer Pickliste |
| **versandbereit** | Gepackt, wartet auf die Post – bzw. liegt im Abholfach |
| **teilgeliefert** | Ein Teil ist verschickt, der Rest kommt später |
| **versendet** | Alles ist unterwegs |
| **Retoure offen** | Ware kommt zurück, ist aber noch nicht erledigt |
| **abgeschlossen** | Alles erledigt |

!!! info "„Abgeschlossen“ setzt das Programm selbst"
    Ein Auftrag wird automatisch abgeschlossen, sobald alles geliefert, auf einer Rechnung (oder einem Kassenbon) steht und bezahlt ist. Von Hand lässt sich dieser Status nicht setzen – so bleibt nichts versehentlich offen.

## Die Auftragsliste

Sie finden alle Aufträge unter **Verkauf → Aufträge**.

![Die Auftragsliste mit Filtern und der Spalte „Belege“](auftraege_liste.png)

1. **Suche** – Auftragsnummer, Kundenname oder E-Mail-Adresse.
2. **Zahlung** – z. B. nur „ausstehend“ oder „Offen (ausstehend + teilbezahlt)“.
3. **Lieferung** – z. B. nur „versandbereit“.
4. **Kanal** – woher der Auftrag kommt: ein bestimmter Online-Shop, Kasse, manuell angelegt.
5. **Zeitraum** – Standard ist „Dieser Monat“. Sobald Sie suchen oder einen Status wählen, werden automatisch alle Zeiträume durchsucht.
6. **Belege** – welche Dokumente es zum Auftrag schon gibt (siehe unten).

Ein Klick auf eine Zeile öffnet den Auftrag.

### Die Spalte „Belege“

Jedes Kürzel steht für ein Dokument:

| Kürzel | Dokument |
|---|---|
| **AB** | Auftragsbestätigung |
| **LS** | Lieferschein |
| **AZ** | Abholzettel |
| **RG** | Rechnung |
| **RK** | Rechnungskorrektur bzw. Stornorechnung |
| **Bon** | Kassenbon (gilt als Rechnung) |

- **Farbig** = vorhanden, **grau** = noch keiner. Eine kleine Zahl bedeutet „mehrere“ (z. B. Teilrechnungen).
- Ein Klick öffnet das PDF; bei mehreren klappt eine Liste auf.
- Ein **blaues !** heißt: Ware ist geliefert, steht aber noch auf keiner Rechnung. Öffnen Sie den Auftrag und erstellen Sie die Rechnung.

!!! tipp "Welche Aufträge sind noch nicht bezahlt?"
    Wählen Sie bei **Zahlung** den Eintrag **„Offen (ausstehend + teilbezahlt)“**. Dann sehen Sie alle Aufträge, bei denen noch Geld fehlt – stornierte und bereits ausgeglichene sind nicht dabei.

### Offene Aufträge auf der Startseite

Auf der Startseite (Dashboard) zeigt der Kasten **„Offene Kundenrechnungen“**, wie viele Aufträge noch nicht bezahlt sind, sortiert nach Alter. Ein Klick auf **„14+ Tage“** oder **„30+ Tage“** öffnet die Auftragsliste genau mit diesen Aufträgen. Oben in der Liste steht dann ein blauer Hinweis, welcher Filter aktiv ist – mit [[✕ Filter entfernen]] sehen Sie wieder alle offenen.

![Offene Rechnungen auf der Startseite – ein Klick öffnet die passende Liste](auftraege_dashboard_offen.png)

## Einen Auftrag öffnen

In der Auftragsansicht sehen Sie oben Kunde, Adressen, Zahlungsart und Versandart, darunter die Artikel und rechts die wichtigsten Knöpfe.

![Die Auftragsansicht](auftraege_detail.png)

1. **Zahlung buchen** – eine Überweisung oder PayPal-Zahlung eintragen.
2. **Lieferstatus** – den aktuellen Stand der Lieferung.
3. [[⇄ Versandart ändern]] – von Abholung auf Versand umstellen oder umgekehrt.
4. [[Bearbeiten]] – Artikel, Mengen, Preise oder Adressen ändern.
5. [[Stornieren]] – den ganzen Auftrag zurücknehmen.

Ganz unten steht der **Verlauf**: Wer hat wann was geändert, welche Mails gingen hinaus. Bei Fragen von Kunden ist das die erste Anlaufstelle.

## Zahlung buchen

Eine Überweisung ist auf dem Konto eingegangen, oder PayPal meldet eine Zahlung:

1. Auftrag öffnen.
2. Im Bereich **Zahlung buchen** ist der offene Betrag schon eingetragen. Ändern Sie ihn, wenn weniger gekommen ist.
3. **Datum** des Zahlungseingangs und **Zahlungsweg** (Überweisung, PayPal, Nachnahme, Sonstige) wählen.
4. [[Zahlung buchen]].

Der Zahlungsstatus springt auf **bezahlt** bzw. **teilbezahlt**, und der Kunde bekommt – wenn eingerichtet – eine Bestätigung per Mail. Bei Vorkasse wird die Ware erst jetzt für den Versand freigegeben.

!!! wichtig "Bar oder mit Karte? Dann an der Kasse!"
    Zahlt ein Kunde bar oder mit Karte im Geschäft, buchen Sie das **nicht** hier, sondern an der Kasse über **⚙ Menü → Rechnung bezahlen**. Bargeld muss nach der Registrierkassenpflicht über einen Kassenbeleg laufen. Die Zahlung erscheint dann automatisch auch im Auftrag.

### Viele Zahlungen auf einmal: Zahlungseingänge

Haben Sie den Kontoauszug vor sich und mehrere Zahlungen einzutragen, geht es unter **Verkauf → 💶 Zahlungseingänge** schneller. Dort stehen alle Aufträge, auf deren Geld Sie noch warten – Zeile für Zeile, ohne jeden Auftrag einzeln zu öffnen.

![Zahlungseingänge: Betrag suchen, Enter drücken, fertig](auftraege_zahlungseingaenge.png)

1. Den Kontoauszug daneben öffnen.
2. Ins Suchfeld den **Betrag** (z. B. `47,90`), die Auftragsnummer oder den Namen tippen. [[Enter]] springt in die erste passende Zeile.
3. Betrag, Datum und Zahlungsweg sind schon ausgefüllt. Noch einmal [[Enter]] – gebucht.
4. Acht Sekunden lang können Sie mit [[↩ Rückgängig]] zurücknehmen. Erst danach wird endgültig gebucht.

!!! tipp "Am Ende vergleichen"
    Unten steht **„Heute von dir gebucht“** mit der Summe. Vergleichen Sie diese mit dem Kontoauszug – dann wissen Sie, dass nichts fehlt.

## Dokumente: Rechnung, Lieferschein & Co.

Im Bereich **Dokumente** der Auftragsansicht stehen alle Belege dieses Auftrags. Mit 🖨 drucken Sie einen Beleg erneut – Nummer, Datum und Inhalt bleiben gleich, nur die Zahlungsinfo ist aktuell.

![Der Bereich Dokumente in der Auftragsansicht](auftraege_dokumente.png)

**Wann entsteht welche Rechnung?**

| Fall | Beleg |
|---|---|
| Versand (auch Teillieferung) | Eine **Teilrechnung** über genau das, was im Paket ist – entsteht automatisch beim Packen |
| Im Geschäft abgeholt und an der Kasse bezahlt | Der **Kassenbon** ist die Rechnung |
| Vorab bezahlt und abgeholt | Eine **Rechnung**, sie hängt an der Abhol-Mail |
| Rückgabe oder Erstattung | **Rechnungskorrektur** (ein Teil) bzw. **Stornorechnung** (alles) |

!!! info "Jede Ware steht auf genau einem Beleg"
    Das Programm sorgt dafür, dass nichts doppelt verrechnet wird – nie Rechnung **und** Bon für dieselbe Ware. Darum erscheint der Knopf [[(Teil-)Rechnung erstellen]] nur, wenn wirklich gelieferte, noch nicht verrechnete Ware da ist.

### Rechnungskorrektur und Stornorechnung

Eine Rechnung kann nach dem Gesetz nicht einfach geändert oder gelöscht werden. Stattdessen erstellen Sie eine Korrektur mit Minusbeträgen:

1. Auftrag öffnen → im Bereich Dokumente [[Rechnungskorrektur / Storno]].
2. Wählen Sie, was korrigiert wird: einzelne Artikel (**Rechnungskorrektur**) oder alles (**Stornorechnung**).
3. Tragen Sie einen **Grund** ein, z. B. „Rücksendung 2 Knäuel“. Er steht auf dem Beleg und in der Mail.
4. Versandkosten: Bei der Stornorechnung werden sie automatisch erstattet, bei einer Korrektur per Häkchen „Versandkosten erstatten“.
5. Erstellen – das PDF öffnet sich in einem neuen Fenster.

!!! achtung "Nicht „Gutschrift“ nennen"
    In Österreich stellt eine „Gutschrift“ nur der Käufer aus. Als Verkäufer erstellen Sie eine **Rechnungskorrektur** bzw. **Stornorechnung**. Das Programm verwendet automatisch die richtigen Begriffe.

## Auftrag von Hand anlegen

Für telefonische Bestellungen oder Bestellungen per Mail:

1. **Verkauf → Neuer Auftrag**.
2. **Kunde** suchen (Name oder E-Mail) oder neu anlegen. Das ist Pflicht: Jeder Auftrag braucht ein Kundenkonto, damit die Buchhaltung stimmt.
3. **Zahlungsart** wählen (Vorkasse, Rechnung, Bar, PayPal, Nachnahme).
4. **Versandart** wählen (Versand oder Abholung).
5. **Artikel hinzufügen:** Barcode scannen oder Artikelnummer bzw. Namen tippen, Menge eintragen. Der Preis kommt automatisch, Sie können ihn überschreiben.
6. Optional: eine **interne Notiz** (sieht nur Ihr Team) und eine **Notiz für den Versand** (steht auf dem Lieferschein).
7. [[Auftrag speichern]].

![Einen neuen Auftrag anlegen](auftraege_neu.png)

Die Auftragsnummer vergibt das Programm selbst, z. B. `A-2026-00123`.

!!! info "Laufkunden gibt es nur an der Kasse"
    Wer im Geschäft kauft und anonym bleiben will, braucht keinen Auftrag – das läuft über die [Kasse](kasse.html).

## Auftrag bearbeiten

Solange der Auftrag noch nicht ganz verschickt oder abgeschlossen ist:

1. Auftrag öffnen → [[Bearbeiten]].
2. Artikel hinzufügen oder entfernen, Mengen oder Preise ändern.
3. Speichern. Der Gesamtbetrag wird neu berechnet.

!!! achtung "Schon verrechnet? Dann Korrektur"
    Mengen, die bereits auf einer Rechnung oder einem Kassenbon stehen, lassen sich nicht mehr verringern. Erstellen Sie in diesem Fall eine [Rechnungskorrektur](#rechnungskorrektur-und-stornorechnung).

## Versandart ändern (Abholung ↔ Versand)

Der Kunde hat „Abholung“ gewählt, möchte aber doch ein Paket – oder umgekehrt:

1. Auftrag öffnen → [[⇄ Versandart ändern]].
2. Bei **Versand**: Versandklasse wählen. Die Versandkosten werden vorgeschlagen, Sie können sie ändern. Bei **Abholung** fallen die Versandkosten weg.
3. [[Umstellen]].

| Was passiert … | Abholung → Versand | Versand → Abholung |
|---|---|---|
| Versandkosten | kommen dazu | fallen weg |
| Schon bezahlt | Der Kunde bekommt eine Mail mit dem **Restbetrag**. Der Packplatz warnt vor dem Versenden, solange der Rest offen ist. | Der Kunde hat **Guthaben** – die Kasse fragt bei der Abholung: bar auszahlen oder als Gutschein |
| Schon gepackte Ware | wird ins Lager zurückgebucht und normal über den Packplatz verschickt | gilt als übergeben |

Nicht möglich ist das, wenn der Auftrag schon ganz verschickt bzw. abgeholt ist oder die Versandkosten schon auf einer Rechnung stehen.

## Auftrag stornieren

1. Auftrag öffnen → [[Stornieren]].
2. Bestätigen.

Beide Status stehen dann auf **storniert**, reservierte oder schon abgebuchte Ware kommt automatisch zurück ins Lager, und der Kunde bekommt eine Storno-Mail.

!!! wichtig "Ware schon unterwegs?"
    Ist der Auftrag bereits verschickt, warnt das Programm. Dann ist Stornieren nicht der richtige Weg: Warten Sie die Rücksendung ab und buchen Sie sie am Packplatz als Retoure ein. Danach erstellen Sie die [Stornorechnung](#rechnungskorrektur-und-stornorechnung).

## Rückgabe (Retoure)

Kommt Ware zurück, öffnet sich ein abgeschlossener Auftrag automatisch wieder und steht auf **Retoure offen**. Im Auftrag zeigt ein blauer Kasten **„Retoure offen – noch zu erledigen“**, was genau fehlt:

- die zurückgekommene Ware am Packplatz unter **Rücklagerungen** einbuchen,
- eine **Rechnungskorrektur** für bereits bezahlte Ware erstellen (Knopf direkt im Kasten),
- dem Kunden das Geld zurückzahlen: [[↩ Rückerstattung buchen]] (Überweisung, PayPal) – oder bar an der Kasse.

Sind alle Punkte erledigt, schließt sich der Auftrag von selbst wieder.

## Widerruf aus dem Online-Shop

Kunden können im Online-Shop mit dem **Widerrufsbutton** vom Kauf zurücktreten (gesetzlich vorgeschrieben seit Juni 2026). Der Auftrag bekommt dann einen roten Hinweis **„Widerruf beantragt“** und ist **gesperrt** – er erscheint nicht auf Picklisten und nicht am Packplatz, damit er nicht versehentlich verschickt wird.

Im Auftrag steht, was der Kunde widerruft. Entscheiden Sie:

- [[✓ Widerruf bestätigen]]
    - Noch nicht verschickt und alles widerrufen → der Auftrag wird automatisch storniert.
    - Schon verschickt → die Rücksendung abwarten und am Packplatz einbuchen.
    - Nur einen Teil widerrufen → **zuerst** über [[Bearbeiten]] die widerrufenen Artikel entfernen, **dann** bestätigen.
- [[Ablehnen]] – mit Begründung, die der Kunde per Mail bekommt. Der Auftrag ist danach wieder frei.

Kann der Shop einen Widerruf keiner Bestellung zuordnen (z. B. falsche Bestellnummer), landet er unter **Verkauf → Widerrufe**. Dort schlägt das Programm passende Aufträge vor.

## Zahlungserinnerung und Mahnungen

Das Programm erinnert säumige Kunden automatisch. Es läuft jeden Morgen und prüft alle offenen Aufträge.

**Vorkasse** (gerechnet ab dem Bestelldatum):

| Wann | Was passiert |
|---|---|
| nach 14 Tagen | Zahlungserinnerung per Mail |
| nach 30 Tagen | Der Auftrag wird automatisch storniert, die Ware wird wieder frei |

**Kauf auf Rechnung** (gerechnet ab der Fälligkeit der Rechnung):

| Wann | Stufe | Wie |
|---|---|---|
| 7 Tage nach Fälligkeit | Zahlungserinnerung, ohne Gebühr | automatisch per Mail |
| 14 Tage später | 1. Mahnung (mit Gebühr) | **Vorschlag** – Sie geben frei |
| 14 Tage später | 2. Mahnung (höhere Gebühr) | **Vorschlag** – Sie geben frei |
| danach | – | Liste „Manuell klären“ (anrufen, Inkasso) |

Mahnungen werden **nie** ohne Ihre Freigabe verschickt. Sie finden die Vorschläge unter **Verkauf → Mahnwesen** (die Zahl im Menü zeigt, wie viele warten):

![Mahnwesen: Vorschläge prüfen und freigeben](auftraege_mahnwesen.png)

- [[Freigeben]] erstellt die Mahnung als PDF und schickt sie per Mail. Hat der Kunde keine E-Mail-Adresse, drucken Sie sie aus und schicken sie per Post.
- [[Verwerfen]] – diese Stufe wird für den Auftrag nicht mehr vorgeschlagen (z. B. weil der Kunde angerufen hat).
- [[Gebühr erlassen]] – aus Kulanz, die Mahngebühr fällt weg.

!!! info "Die Mahngebühr gehört zum offenen Betrag"
    Zahlt der Kunde nur den Rechnungsbetrag, bleibt der Auftrag „teilbezahlt“, bis auch die Gebühr bezahlt oder erlassen ist.

Die Fristen und Gebühren stellen Sie unter **Einstellungen → System → Mahnwesen** ein.

!!! tipp "Archivierte Aufträge werden nie gemahnt"
    Aufträge, die aus einem früheren Warenwirtschaftsprogramm übernommen wurden (Kanal „Archiv“), dienen nur zum Nachschlagen. Sie bekommen keine Erinnerungen und keine Mahnungen und zählen nicht zu den offenen Rechnungen.

## Häufige Fragen

**Ich finde einen Auftrag nicht.**
Die Liste zeigt anfangs nur den aktuellen Monat. Suchen Sie nach Nummer oder Namen – dann wird automatisch in allen Zeiträumen gesucht. Oder stellen Sie den Zeitraum auf „Alle Zeiträume“.

**Eine Online-Bestellung ist noch nicht da.**
Die Shops werden alle 15 Minuten abgefragt. Warten Sie kurz. Ist sie nach einer halben Stunde noch nicht da, geben Sie Ihrer NAHTLOS-Betreuung Bescheid.

**Der Preis im Auftrag ist falsch.**
[[Bearbeiten]] → den Preis in der Zeile korrigieren → speichern. Steht der Artikel schon auf einer Rechnung, geht das nur noch über eine Rechnungskorrektur.

**Ein Kunde hat zu viel überwiesen.**
Der Auftrag zeigt dann ein Guthaben. Zahlen Sie den Betrag zurück ([[↩ Rückerstattung buchen]]) oder verrechnen Sie ihn bei der nächsten Bestellung bzw. an der Kasse.

**Der Kunde hat keine Mahnung bekommen.**
Prüfen Sie im Auftrag unten im Verlauf, ob die Mail verschickt wurde. Hat der Kunde keine E-Mail-Adresse, muss die Mahnung per Post gehen.

**Kann ich einen abgeschlossenen Auftrag wieder öffnen?**
Nicht von Hand. Kommt Ware zurück oder wird etwas korrigiert, öffnet er sich automatisch wieder.
