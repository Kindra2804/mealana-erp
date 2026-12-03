# Einkauf

Im Einkauf bestellen Sie Ware bei Ihren Lieferanten und buchen sie ein, wenn sie ankommt. NAHTLOS merkt sich, was bestellt ist, was schon geliefert wurde und was noch fehlt. Beim Einbuchen steigt der Bestand, und der Online-Shop zeigt die Ware wieder als lieferbar.

Der Ablauf in Kürze: **Bestellung anlegen** → **an den Lieferanten schicken** (PDF oder Mail) → **Ware einbuchen**, wenn sie da ist.

## Lieferanten

Klicken Sie im Hauptmenü auf **Einkauf**, dann links auf **Lieferanten**. Die Liste zeigt alle Lieferanten mit Land, Kontakt und Status.

![Die Lieferantenliste](einkauf_lieferanten.png)

### Einen Lieferanten anlegen

1. Links **Neu**.
2. Firmenname, Adresse, Land und Kontaktdaten eintragen. Die E-Mail-Adresse brauchen Sie, um Bestellungen per Mail zu schicken.
3. Optional: Ihre **Kundennummer beim Lieferanten**, UID-Nummer, Währung, Lieferbedingung.
4. Unter **Konditionen**: Zahlungsziel, Skonto, Mindestbestellwert, übliche Lieferzeit und Lieferkosten.
5. [[Speichern]].

### Die Lieferantenseite

![Ein Lieferant mit Stammdaten und Konditionen](einkauf_lieferant.png)

| Reiter | Inhalt |
|---|---|
| **Stammdaten** | Adresse, Kontakt, Steuer und Konditionen |
| **Vertreter** | Ansprechpersonen beim Lieferanten, z. B. die Außendienstmitarbeiterin |
| **Artikel** | alle Artikel, die Sie bei diesem Lieferanten kaufen, mit Einkaufspreis und Lieferanten-Artikelnummer |
| **Bestellungen** | alle Bestellungen bei diesem Lieferanten |
| **Zugänge** | Benutzername und Passwort für das Händler-Portal des Lieferanten |

Oben: [[Bearbeiten]] ändert die Angaben, [[Deaktivieren]] blendet einen Lieferanten aus, bei dem Sie nicht mehr bestellen. Alte Bestellungen bleiben erhalten.

!!! achtung "Zugänge sind nicht verschlüsselt"
    Passwörter im Reiter **Zugänge** sieht jeder, der die Lieferanten öffnen darf. Tragen Sie dort nur Zugänge ein, die das ganze Team nutzen soll.

!!! tipp "Welcher Lieferant gehört zum Artikel?"
    Am Artikel legen Sie den **Standard-Lieferanten** samt Einkaufspreis fest. Dann schlägt NAHTLOS bei einer neuen Bestellung den richtigen Preis vor, und die Marge im Reiter Preise stimmt (siehe [Artikel](artikel.html)).

## Bestellungen im Überblick

Unter **Einkauf → Bestellungen** stehen alle Bestellungen, die neueste oben.

![Die Bestellliste mit Status](einkauf_bestellungen.png)

| Status | Bedeutung |
|---|---|
| **Entwurf** | noch nicht abgeschickt, Sie können alles ändern |
| **Offen** | beim Lieferanten bestellt, Ware noch nicht da |
| **Teilgeliefert** | ein Teil ist angekommen, der Rest fehlt noch |
| **Erledigt** | alles geliefert und eingebucht |
| **Storniert** | abgesagt |

Je Zeile öffnet [[Detail]] die Bestellung, [[Wareneingang]] führt direkt zum Einbuchen.

## Eine Bestellung anlegen

1. Links **Neue Bestellung** (oder oben [[+ Neue Bestellung]]).
2. **Lieferant** wählen. Das **Bestelldatum** ist heute.
3. Optional: **Erwartet am**, Lieferzeit als Text (z. B. „ab KW38“), Zahlungsart, die Auftragsnummer des Lieferanten (AB-Nummer) und eine Notiz.
4. Unter **Positionen** auf [[+ Position]]. Artikel suchen, **Menge** und **Einkaufspreis** (netto) eintragen. Der Preis ist aus dem Artikel vorausgefüllt.
5. Für jeden weiteren Artikel wieder [[+ Position]]. Unten steht die Summe **Gesamt EK (netto)**.
6. Oben [[Speichern]].

![Eine neue Bestellung](einkauf_neu.png)

Die Bestellung bekommt eine Nummer wie `BE-2026-0253` (Jahr und laufende Nummer).

!!! info "Bestellt ist nicht gleich im Lager"
    Eine Bestellung ändert den Bestand noch nicht. Erst beim Wareneingang kommt die Ware ins Lager.

## Die Bestellung an den Lieferanten schicken

Öffnen Sie die Bestellung.

![Eine geöffnete Bestellung mit Positionen und PDF](einkauf_bestellung.png)

1. Klicken Sie auf **Bestellung an Lieferant – PDF erstellen**. NAHTLOS erzeugt ein Bestellformular mit Ihrem Briefkopf.
2. Mit **Per Mail senden** sehen Sie zuerst eine Vorschau der Mail. Prüfen Sie Empfänger und Text, dann absenden. Die Mail geht an die E-Mail-Adresse des Lieferanten, das PDF hängt dran.
3. Bestellen Sie lieber per Telefon oder im Portal des Lieferanten, laden Sie das PDF nur herunter und heben Sie es auf.

Weitere Knöpfe oben:

- [[Bearbeiten]] – Positionen, Mengen oder Preise ändern, solange noch nichts geliefert ist.
- [[Wareneingang →]] – die Lieferung einbuchen (siehe unten).
- [[Stornieren]] – die Bestellung absagen.

Unten im Bereich **Rechnung / Lieferschein** können Sie die Rechnung und den Lieferschein des Lieferanten als Datei ablegen. So finden Sie sie später wieder.

## Ware einbuchen

Kommt eine Lieferung, buchen Sie sie unter **Einkauf → Wareneingang zur Bestellung** ein.

![Wareneingang: Scanfeld und alle offenen Bestellungen](einkauf_wareneingang.png)

Jede Karte zeigt Bestellnummer, Lieferant, wann und von wem bestellt wurde und das erwartete Lieferdatum (rot, wenn es schon vorbei ist).

1. Wählen Sie die Bestellung: Klicken Sie auf ihre Karte – oder scannen Sie einen Barcode aus der Lieferung ins Feld **EAN scannen oder eingeben**. NAHTLOS sucht dann die offene Bestellung mit diesem Artikel.
2. Prüfen Sie oben das **Ziellager** – dorthin kommt die Ware.
3. Scannen Sie jeden Artikel oder tragen Sie die gelieferte **Menge** je Position ein.
4. Bei Garn mit Chargenpflicht: die **Charge** von der Banderole eintragen. Kommen von einer Farbe zwei Chargen, teilen Sie die Menge auf.
5. Speichern bzw. einbuchen.

![Eine Bestellung einbuchen: Ziellager, Scanfeld und Positionen](einkauf_we_detail.png)

Danach ist der Bestand erhöht, die Lagerbewegung steht am Artikel, und der Online-Shop bekommt den neuen Bestand.

### Teillieferung

Fehlt noch etwas, buchen Sie nur ein, was da ist. Die Bestellung steht dann auf **Teilgeliefert** und erscheint beim nächsten Wareneingang wieder mit den fehlenden Mengen.

Kommt der Rest nicht mehr (z. B. Farbe ausverkauft), klicken Sie auf **Bestellung abschliessen**. Dann ist sie erledigt, obwohl nicht alles geliefert wurde.

!!! tipp "Ware ohne Bestellung"
    Für Ware, zu der es keine Bestellung gibt (Muster, Geschenk), nehmen Sie oben [[Freier Wareneingang →]] oder **Lager → Wareneingang ohne Bestellung** (siehe [Lager](lager.html#ware-einbuchen-ohne-bestellung)).

!!! info "Wareneingang am Packplatz"
    Dasselbe geht am Packplatz mit der Kachel **Wareneingang** – praktisch, wenn dort der Scanner steht.

## Häufige Fragen

**Ich habe zu viel eingebucht.**
Artikel öffnen → Reiter **Lager** → [[± Bestand korrigieren]], Grund „Fehlbuchung“ (siehe [Lager](lager.html#bestand-korrigieren)).

**Der Lieferant hat den Preis geändert.**
Tragen Sie den neuen Einkaufspreis in der Bestellung ein. Für künftige Bestellungen ändern Sie ihn auch am Artikel beim Lieferanten.

**Ein Artikel fehlt in der Positionssuche.**
Gibt es den Artikel schon? Neue Ware legen Sie zuerst unter **Artikel** an (siehe [Artikel](artikel.html#einen-neuen-artikel-anlegen)).

**Die Bestellung lässt sich nicht mehr bearbeiten.**
Ist schon Ware eingebucht, sind die gelieferten Positionen fest. Für eine Nachbestellung legen Sie besser eine neue Bestellung an.
