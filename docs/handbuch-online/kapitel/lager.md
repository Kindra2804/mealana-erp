# Lager

NAHTLOS weiß jederzeit, wie viel von jedem Artikel in welchem Lager liegt – bei Garn sogar je Charge (Färbepartie). Jeder Verkauf, jeder Wareneingang und jede Korrektur wird gebucht und protokolliert. Sie sehen also nicht nur den Bestand, sondern auch, wie er zustande kam.

## Lager, Bestand und Charge – kurz erklärt

- **Lager** sind Orte, an denen Ware liegt, z. B. *Ladengeschäft*, *Zentrallager*, *Messestand*. Die Kasse verkauft aus dem Lager, das ihr zugeordnet ist. Online-Bestellungen werden aus allen eigenen Lagern bedient (außer Messe).
- **Bestand** ist, was physisch da ist. **Reserviert** ist, was schon verkauft, aber noch nicht verschickt ist. **Verfügbar** ist der Rest – das sieht auch der Online-Shop.
- **Charge** ist die Färbepartie eines Garns (steht auf der Banderole, z. B. „C8729“). Knäuel derselben Farbe aus verschiedenen Chargen können sich leicht unterscheiden. Darum führt NAHTLOS den Bestand je Charge, und an Kasse und Packplatz wählen Sie die Charge aus.

## Bestandsübersicht

Klicken Sie im Hauptmenü auf **Lager**. Die Übersicht listet alle Artikel mit Bestand, je Lager und Charge. Die fett gedruckte Zeile ist der Vater-Artikel mit der Summe aller Farben.

![Lagerübersicht: Bestand je Farbe, Lager und Charge](lager_uebersicht.png)

Oben suchen Sie nach Artikelname, Artikelnummer oder Charge und schränken auf ein Lager ein. Passt der Vater-Artikel, sehen Sie alle seine Farben; passt nur eine Farbe oder Charge, nur diese.

!!! tipp "Einen Artikel schnell nachschauen"
    Für einen einzelnen Artikel ist der Reiter **Lager** am Artikel übersichtlicher (siehe unten). Oder Sie nutzen links die **Chargen-Suche**.

## Bestand eines Artikels

Öffnen Sie einen Artikel (bei Garn: die einzelne Farbe) und klicken Sie auf den Reiter **Lager**.

![Reiter Lager: Lagerplatz, Bestand je Lager mit aufgeklappten Chargen](lager_artikel.png)

- **Lagerplatz** – Stammplatz (das Verkaufsfach) und Nachfüllplatz (wo der Vorrat liegt).
- **Lagerbestand** – je Lager die Gesamtmenge. Mit [[▲ Chargen]] klappen Sie die Chargen auf.
- Oben rechts drei Knöpfe:
    - [[Umlagerung →]] – Ware von einem Lager ins andere bringen, z. B. vom Zentrallager in den Laden.
    - [[± Bestand korrigieren]] – den Bestand richtigstellen (siehe nächster Abschnitt).
    - [[+ Wareneingang buchen]] – Ware ohne Bestellung einbuchen.
- Ganz unten: **Letzte Lagerbewegungen** – jede Buchung mit Datum, Art, Menge, vorher → nachher, Charge, Lager, Beleg und Person. Über das Auswahlfeld „Charge“ sehen Sie die ganze Geschichte einer einzelnen Charge.

## Bestand korrigieren

Ein Knäuel ist kaputt, etwas wurde falsch eingebucht oder ist nicht auffindbar? Dann korrigieren Sie den Bestand – ohne eine ganze Inventur.

1. Artikel öffnen → Reiter **Lager** → [[± Bestand korrigieren]].
2. **Lager** und – falls vorhanden – **Charge** wählen. Daneben steht der bisherige Bestand.
3. Den **neuen Bestand** eintragen (also die Menge, die wirklich da ist – nicht die Differenz).
4. Einen **Grund** wählen: Fehlbuchung, Schwund / nicht auffindbar, Bruch / beschädigt, Eigenverbrauch / Muster, Gefunden / Mehrbestand oder Sonstiges.
5. Optional eine Notiz. Dann [[Korrektur buchen]].

![Bestand korrigieren](lager_korrigieren.png)

Die Korrektur steht danach in den Lagerbewegungen, mit Grund und Ihrem Namen. Der Online-Shop bekommt den neuen Bestand automatisch.

!!! info "Wer darf korrigieren?"
    Nur wer das Recht hat, eine Inventur anzulegen. Fehlt Ihnen der Knopf, fragen Sie Ihre Vorgesetzte bzw. Ihren Vorgesetzten.

## Ware einbuchen ohne Bestellung

Für Ware, die ohne Bestellung kommt (Geschenk, Rücksendung vom Lieferanten, Muster): links **Wareneingang ohne Bestellung**.

1. Artikel suchen – Barcode scannen, Nummer oder Name eintippen, [[Suchen]].
2. **Lager** und **Menge** eintragen.
3. Optional: Lieferant, Einkaufspreis, **Charge** (bei Garn mit Chargenpflicht Pflicht), Lieferscheinnummer, Notiz.
4. [[Wareneingang buchen]].

![Wareneingang ohne Bestellung](lager_wareneingang.png)

!!! tipp "Ware zu einer Bestellung?"
    Kommt die Lieferung zu einer Bestellung, buchen Sie sie über **Einkauf → Wareneingang zur Bestellung** ein. Dann wird die Bestellung gleich mit abgehakt (siehe [Einkauf](einkauf.html#ware-einbuchen)).

## Charge nachtragen und suchen

- **Chargen-Nachtrag**: Wurde Ware ohne Charge eingebucht („unbekannt“ oder „nachzutragen“), steht sie hier. Tragen Sie die Charge nach, sobald Sie sie wissen.
- **Chargen-Suche**: Artikel eintippen und aus der Liste wählen. Sie sehen alle Bewegungen dieses Artikels, auf Wunsch nur für eine Charge – z. B. wenn eine Kundin fragt, ob Sie noch Knäuel aus ihrer Partie haben.

![Chargen-Suche: alle Bewegungen eines Artikels](lager_chargen.png)

## Lagerplätze (Regale und Fächer)

{{modul:lagerplaetze}}

Mit Lagerplätzen wissen auch Aushilfen, wo ein Artikel liegt. Der Platz steht auf der Pickliste und am Packplatz, die Liste ist nach Laufweg sortiert.

1. Links **Lagerplätze** → [[+ Regal mit Fächern]].
2. Lager wählen, Regal-Nummer eintragen (optional einen Bereich wie „K“ für Keller) und die Fächer von–bis.
3. [[Anlegen]]. Die Fächer heißen dann z. B. `R3-F12` (Regal 3, Fach 12).

![Ein ganzes Regal auf einmal anlegen](lager_lagerplaetze.png)

Artikel zuordnen:

- einzeln: Artikel → Reiter **Lager** → Stammplatz und Nachfüllplatz wählen → [[Speichern]]. Beim Vater setzen Sie damit den Platz für alle Farben auf einmal. Liegen Farben in verschiedenen Fächern, öffnen Sie die einzelne Farbe und wählen dort ihr eigenes Fach.
- viele: Artikelliste → anhaken → Aktion „Lagerplatz zuweisen“.

Mit [[🏷 Etiketten drucken]] drucken Sie Fach-Etiketten mit QR-Code (A4-Bogen, 3 × 8 Stück). Der QR-Code öffnet die Zählung dieses Fachs bei der Inventur.

!!! info "Bestand je Lager, nicht je Fach"
    Der Lagerplatz zeigt nur, *wo* etwas liegt. Gezählt wird der Bestand weiterhin je Lager. Beim Verkaufen müssen Sie also nie ein Fach angeben.

## Verpackungen (Kartons, Kuverts, Sackerl)

Wer seine Versandkartons und Kuverts mitzählen will, schaltet unter **Einstellungen → System → Verpackungen** [[Verpackungen erfassen]] ein. Dann gibt es den Menüpunkt **Lager → 📦 Verpackungen**, und am Packplatz wird beim Abschließen gefragt, welche Verpackung verwendet wurde.

![Die Schalter für Verpackungen unter Einstellungen → System](lager_verpackungen_einstellungen.png)

**Verpackung anlegen:** [[+ Neue Verpackung]], Name (z. B. „Karton M 30×20×15“), Material und Gewicht je Stück in Gramm – beides braucht die ARA-Meldung. Der **Meldebestand** sagt, ab wann nachbestellt werden soll; dann steht der Bestand rot. Die Artikelnummer vergibt NAHTLOS selbst (VP-0001 …).

![Verpackungen mit Bestand, Meldebestand und darunter Verbrauch und ARA-Mengen](lager_verpackungen.png)

Verpackungen sind ganz normale Artikel, stehen aber nicht in der Artikelliste und nie im Shop. Darum geht alles wie gewohnt:

- **Bestand einbuchen** über den Wareneingang (mit oder ohne Bestellung).
- **Nachbestellen** über eine Bestellung beim Lieferanten – Lieferant, Einkaufspreis und EAN pflegen Sie über [[Artikel öffnen]].
- **Inventur** und **Lagerwert** zählen Verpackungen mit.

**Verbrauch und ARA-Mengen:** Unten auf der Seite Zeitraum wählen – Sie sehen je Verpackung die verwendeten Stück und je Material die Summe in kg. [[⬇ CSV]] lädt die Liste herunter, z. B. für die ARA-Meldung. Verpackungen ohne Gewicht oder Material werden extra genannt, weil sie in der Summe fehlen.

**Weitere Schalter:**

- [[Verpackung ist Pflicht]] – ohne gewählte Verpackung lässt sich am Packplatz kein Paket abschließen.
- [[Verpackungen an der Kasse]] – Verpackungen wie die Tragetasche dürfen auf eine Schnellwahl-Taste der Kasse. Verkauft wird sie wie ein Artikel, mit Preis oder gratis (Preis 0 über [[Artikel öffnen]]). Sie zählt im Verbrauch und bei den ARA-Mengen mit.

## Lagerwert

Unter **Lager → Lagerwert** sehen Sie, was Ihr Lager zu Einkaufspreisen (netto) wert ist – gesamt, je Lager und bei Händlern. Am Monatsende sowie beim Start und Abschluss jeder Inventur wird der Wert festgehalten. Zu jedem Stichtag gibt es eine CSV-Datei für die Steuerberatung.

Artikel ohne Einkaufspreis zählen mit 0 €. Die Kachel „Artikel ohne EK“ führt direkt zur Liste zum Nachpflegen.

Diese Seite sieht nur, wer Buchhaltungsdaten sehen darf.

## Weitere Seiten unter Lager

| Seite | Wofür | Mehr dazu |
|---|---|---|
| Picklisten | Sammelliste zum Zusammensuchen der Online-Bestellungen | [Packplatz](packplatz.html#picklisten-ware-zusammensuchen) |
| Lagerverwaltung | Lager anlegen und benennen (meist nur bei der Einrichtung) | [Einstellungen](einstellungen.html) |
| Inventur | Bestände zählen | [Inventur](inventur.html) |

## Häufige Fragen

**Warum ist der Online-Shop-Bestand kleiner als die Ware im Laden?**
Der Shop zeigt nur, was verfügbar ist: Bestand minus reserviert, ohne Messe-Lager.

**Ich habe Ware im falschen Lager eingebucht.**
Artikel → Reiter Lager → [[Umlagerung →]] ins richtige Lager.

**Ich weiß die Charge nicht.**
Buchen Sie mit „unbekannt“ ein und tragen Sie die Charge später unter **Chargen-Nachtrag** nach.

**Woher weiß ich, warum der Bestand so ist?**
Reiter Lager → **Letzte Lagerbewegungen**. Jede Buchung steht dort mit Beleg und Person.
