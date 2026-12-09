# Packplatz & Versand

Der Packplatz ist der Arbeitsplatz zum Verpacken der Online-Bestellungen. Er hat eine eigene, dunkle Oberfläche mit großen Knöpfen – gemacht für Touch-Bildschirm und Barcode-Scanner. Durch das Scannen jedes Artikels kann nichts Falsches ins Paket: NAHTLOS prüft jeden Artikel gegen die Bestellung.

Der Ablauf in Kürze: **Pickliste erstellen** (Ware zusammensuchen) → **am Packplatz scannen** → **verpacken** → Rechnung und Versandmail gehen automatisch an den Kunden.

## Picklisten: Ware zusammensuchen

Eine Pickliste ist eine Sammelliste für mehrere Bestellungen: Sie gehen einmal durchs Lager und holen alles. Die Artikel stehen nach Lagerplatz sortiert.

1. Im Hauptmenü **Lager → Picklisten**.
2. Links stehen alle Aufträge, die auf Versand warten – der älteste zuerst. Vollständig lieferbare Aufträge sind schon angehakt.
3. Prüfen Sie die Häkchen. Aufträge, die Sie heute nicht packen wollen, haken Sie ab.
4. Unten auf [[Pickliste erstellen und drucken]].

![Picklisten-Manager: links die wartenden Aufträge, rechts die offenen Picklisten](packplatz_picklisten.png)

| Abzeichen | Bedeutung |
|---|---|
| ✓ Vollständig | alle Artikel sind da |
| ⚠ Teillieferung | einige Artikel fehlen |
| ✗ Nicht lieferbar | kein einziger Artikel da |

Den Ausdruck nehmen Sie mit ins Lager, legen die Ware je Auftrag zusammen und gehen damit zum Packplatz.

## Den Packplatz öffnen

Öffnen Sie die Packplatz-Adresse (meist als Lesezeichen gespeichert) oder in NAHTLOS **Versand → Packplatz** bzw. ··· → Packplatz. Der Packplatz öffnet sich in einem eigenen Tab – NAHTLOS bleibt daneben offen. **Versand → Retouren** führt direkt zur Retouren-Seite des Packplatzes.

![Die Startseite des Packplatzes](packplatz_start.png)

| Kachel | Wofür |
|---|---|
| **Warenausgang** | Bestellungen verpacken und versenden |
| **Wareneingang** | Lieferungen einbuchen (wie [Einkauf → Wareneingang zur Bestellung](einkauf.html#ware-einbuchen)) |
| **Intern** | Ware umlagern, Zustand ändern |
| **Retoure** | Rücksendungen per Post bearbeiten |
| **Rücklagerungen** | Ware aus Kassen-Retouren wieder einlagern |

## Ein Paket packen

### Schritt 1: Auftrag wählen

Tippen Sie auf **Warenausgang**.

![Warenausgang: links Picklisten, rechts einzelne Aufträge](packplatz_auswahl.png)

- **Mit Pickliste:** links die Nummer der Pickliste scannen oder antippen. NAHTLOS führt Sie dann Auftrag für Auftrag durch.
- **Ohne Pickliste:** rechts die Auftragsnummer scannen oder eintippen – oder unten aus der Liste der offenen Aufträge wählen.

### Schritt 2: Artikel scannen

Sie sehen die Artikel des Auftrags und rechts Kunde, Lieferadresse und Zahlungsstand.

![Scannen: Bei jedem Artikel steht, wie viele schon gescannt sind](packplatz_scan.png)

1. Scannen Sie jeden Artikel, bevor er ins Paket kommt. Der Zähler „0 / 8“ geht hoch, die Zeile wird grün, wenn alles da ist.
2. Bei vielen gleichen Stücken: Tippen Sie bei **Vorwahl** die Menge ein (z. B. 8) und scannen Sie dann einmal.
3. Hat ein Artikel keinen Barcode, tippen Sie auf [[+]] in der Zeile – oder tippen Sie die Artikelnummer ins Scan-Feld.

| Zeile | Bedeutung |
|---|---|
| grau | noch nicht gescannt |
| blau | angefangen, es fehlen noch Stücke |
| grün ✓ | vollständig |
| rot ✗ | zu viele gescannt – ein Stück zurücklegen |

!!! tipp "Barcode gleich nachtragen"
    Steht bei einem Artikel „⚠ Kein EAN — nachtragen“, tippen Sie darauf, scannen den Barcode von der Ware und speichern. Ab dann erkennt der Scanner den Artikel überall.

!!! achtung "Restbetrag offen"
    Steht rechts „Restbetrag offen“, ist die Bestellung noch nicht ganz bezahlt (z. B. Vorkasse). NAHTLOS fragt vor dem Versenden noch einmal nach. Im Zweifel: Paket liegen lassen, bis bezahlt ist.

### Schritt 3: Verpacken

1. Sind alle Zeilen grün, wird [[✓ Verpacken]] aktiv. Tippen Sie darauf.
2. Prüfen Sie das **Gewicht**. Es ist aus den Artikelgewichten vorausgefüllt – rechnen Sie den Karton dazu.
3. Sind Verpackungen eingeschaltet (siehe Kapitel Lager → Verpackungen), tippen Sie die verwendete **Verpackung** an. Zweimal antippen = 2 Stück, [[−]] nimmt eins weg. Ist die Verpackung Pflicht, wird [[✓ Abschließen]] erst danach aktiv.
4. Scannen Sie die **Sendungsnummer** vom Paketaufkleber.
5. [[✓ Abschließen]].

![Paket fertig: Verpackung antippen, dann Sendungsnummer scannen](packplatz_verpackung.png)

Damit passiert automatisch:

- Der Auftrag steht auf **versendet**, der Bestand ist abgebucht – auch der der gewählten Verpackung.
- Für genau die verschickten Artikel entsteht eine **Rechnung**. Sie geht per Mail an den Kunden, zusammen mit der Versandbestätigung und der Sendungsnummer.
- Hat der Kunde keine E-Mail-Adresse, erscheint [[🖨 Rechnung drucken]] – legen Sie die Rechnung ins Paket.

Bei einer Pickliste springt NAHTLOS gleich zum nächsten Auftrag.

## Teillieferung

Fehlt ein Artikel, aber der Rest soll schon raus:

1. Scannen Sie, was da ist.
2. Tippen Sie auf [[Teillieferung]] statt auf Verpacken.
3. Gewicht, Verpackung und Sendungsnummer wie gewohnt.

Die Rechnung umfasst nur die verschickte Ware, darunter steht „Noch ausständig“. Der Auftrag bleibt auf **teilgeliefert** und taucht wieder auf, wenn der Rest da ist.

## Rücksendungen per Post (Retoure)

Schickt ein Kunde Ware zurück:

1. Packplatz → **Retoure**.
2. Auftragsnummer scannen oder eintippen – oder aus der Liste der zuletzt versendeten Aufträge wählen. Neben dem Datum steht, vor wie vielen Tagen die Ware versendet wurde (ohne Versanddatum: bestellt). **Rot** heißt: mehr als 20 Tage (14 Tage Widerrufsfrist plus Postweg hin und zurück) – ein Widerruf ist dann vermutlich verspätet.
3. Die zurückgekommenen Artikel anhaken. Je Artikel: **Menge**, **Charge** (ist mit der verkauften vorbelegt) und **Zustand**.
4. Rechts das **Lager** wählen, in das die Ware kommt.
5. Das **Ergebnis** wählen:
    - **Rechnungskorrektur erstellen** – der Kunde bekommt Geld zurück. Die Korrektur bezieht sich auf die ursprüngliche Rechnung.
    - **Ersatzlieferung** – nur einbuchen, der Kunde bekommt neue Ware.
    - **Nur einbuchen** – ohne Beleg und ohne Mail.
6. Optional: Mail an den Kunden mit einer Notiz.
7. [[✓ Retoure verarbeiten]].

![Retoure: Artikel wählen, Zustand angeben, Ergebnis festlegen](packplatz_retoure_detail.png)

| Zustand | Was passiert |
|---|---|
| **Neu** | zurück zum normalen Artikel, wieder ganz normal verkaufbar |
| **Retour / Gebraucht / Beschädigt** | auf einen eigenen „B-Ware“-Artikel (Nummer mit `-RET`, `-GEB` oder `-BSC`), der nicht im Online-Shop erscheint |
| **Defekt** | nicht in den Bestand, wird als Schwund gebucht |

!!! info "Kein doppeltes Geld zurück"
    NAHTLOS lässt nur die Menge zu, die noch nicht zurückgekommen ist. Wurde schon an der Kasse zurückgenommen oder eine Korrektur gemacht, steht das an der Position.

!!! info "Rücksendung ohne Widerruf"
    Kommt Ware zurück, ohne dass der Kunde im Shop widerrufen hat, bearbeiten Sie sie hier ganz normal als Retoure. NAHTLOS legt dafür keinen Widerruf an. Ob Sie Geld zurückgeben (Rechnungskorrektur), Ersatz schicken oder nur einbuchen, entscheiden Sie mit dem Ergebnis. Den Grund schreiben Sie in die Notiz.

Die Rückzahlung selbst buchen Sie danach im Auftrag mit „Rückerstattung buchen“ (siehe [Aufträge](auftraege.html)). Reine Kassenverkäufe (Bon-Nummern K1-…) nehmen Sie an der Kasse zurück, nicht hier.

## Rücklagerungen

Nimmt die Kasse Ware zurück, ist nur das Geld erledigt – die Ware liegt noch an der Kasse. Unter **Rücklagerungen** steht jede solche Rückgabe:

1. Zeile suchen, [[Einbuchen]] antippen.
2. Lager wählen und den **Zustand** prüfen (wie oben).
3. Bei Garn mit Chargenpflicht die Charge eintragen.
4. [[✓ Einbuchen]]. Der Eintrag verschwindet.

Die Zahl auf der Kachel zeigt, wie viele Rücklagerungen offen sind.

## Häufige Fragen

**Der Scanner erkennt einen Artikel nicht.**
Ist im Artikel eine EAN eingetragen? Ist der Barcode lesbar? Sonst Artikelnummer eintippen.

**[[Verpacken]] bleibt grau.**
Nicht alle Zeilen sind grün. Ist eine rot, wurde zu viel gescannt.

**Ein Auftrag fehlt in der Liste.**
Er steht vielleicht schon auf einer Pickliste – dann öffnen Sie die Pickliste. Oder er ist schon versendet.

**Ich habe aus Versehen „Abschließen“ gedrückt.**
Der Versand ist gebucht. Wenden Sie sich an jemanden mit Zugriff auf die Aufträge – mit einer Retoure bzw. Rechnungskorrektur lässt sich das richtigstellen.
