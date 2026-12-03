# Kunden

In der Kundendatenbank stehen alle Privat- und Firmenkunden – egal ob sie im Laden, am Telefon oder im Online-Shop kaufen. Online-Kunden legt NAHTLOS beim ersten Einkauf selbst an. Persönliche Daten wie Name, Adresse und E-Mail werden verschlüsselt gespeichert.

## Drei Arten von Kunden

- **Privatkunde** – normale Endkundin.
- **Firmenkunde (B2B)** – mit Firmenname und UID-Nummer, z. B. ein anderes Geschäft, das bei Ihnen einkauft.
- **Laufkunde** – steht an der Kasse für alle, die anonym kaufen. Ihn gibt es genau einmal; er wird nie gelöscht.

## Kunden suchen

Klicken Sie im Hauptmenü auf **Kunden**.

![Die Kundenliste](kunden_liste.png)

1. Tippen Sie Name, E-Mail-Adresse oder Kundennummer ins Suchfeld und drücken Sie [[Enter]] (oder [[Suchen]]).
2. Mit **Alle Status** zeigen Sie nur aktive oder nur gesperrte Kunden.
3. Ein Klick auf Nummer oder Name öffnet den Kunden. Der Stift ✏ am Zeilenende öffnet gleich das Bearbeiten-Formular.

Die Spalte **Herkunft** zeigt, wo der Kunde zuerst gekauft hat: Shop, Kasse, Empfehlung oder von Hand angelegt.

## Einen Kunden anlegen

1. Links **Neuer Kunde** (oder oben [[+ Neuer Kunde]]).
2. Bei einer Firma: Häkchen **Firmenkunde (B2B)** setzen. Dann erscheinen Firmenname und UID-Nummer.
3. Name, E-Mail und Telefon eintragen. Pflicht ist nur der Nachname bzw. Firmenname.
4. Die **Hauptadresse** ist optional – Sie können sie später ergänzen.
5. Unter **Einstellungen**: Kundengruppe (Endkunden oder Händler), Zahlungsbedingung, bevorzugte Zahlungsart, Sprache.
6. Oben [[Speichern]].

![Formular für einen neuen Kunden](kunden_neu.png)

!!! tipp "E-Mail-Adresse eintragen"
    Ohne E-Mail bekommt der Kunde keine Auftragsbestätigung, keine Rechnung per Mail und keine Zahlungserinnerung. Fragen Sie danach.

!!! info "Doppelte Kunden"
    Gibt es die E-Mail-Adresse schon, meldet NAHTLOS das beim Speichern. Öffnen Sie dann lieber den vorhandenen Kunden.

## Die Kundenseite

![Ein Firmenkunde mit Übersicht und Stammdaten](kunden_detail.png)

Oben stehen Name, Kundennummer, Debitorennummer (für die Buchhaltung), Kundengruppe und Kontaktdaten. Darunter eine kleine Übersicht: **Anzahl Bestellungen**, **letzte Bestellung**, **durchschnittlicher Warenkorb**, **Umsatz gesamt** und **Retouren**.

| Reiter | Inhalt |
|---|---|
| **Stammdaten** | alle Angaben zum Kunden |
| **Adressen** | Rechnungs- und Lieferadressen; die Standardadresse ist mit ★ markiert |
| **DSGVO / Consent** | welche Einwilligungen der Kunde gegeben hat (z. B. Newsletter), mit Datum und Quelle |
| **Bestellungen** | alle Aufträge und Kassenbons des Kunden |
| **Downloads** | gekaufte Dateien, z. B. Anleitungen als PDF |

Oben in der Aktionsleiste:

- [[Bearbeiten]] – Angaben ändern.
- [[+ Auftrag erstellen]] – einen neuen Auftrag für diesen Kunden anlegen (siehe [Aufträge](auftraege.html)).
- [[Als Händler einrichten]] – macht den Kunden zum Händler, der Ihre Ware auf Kommission verkauft (siehe [Partner & Händler](partner.html#haendler)).

### Adressen

1. Reiter **Adressen** → [[Neue Adresse]].
2. Art wählen (Rechnung oder Lieferung), Adresse eintragen, speichern.
3. Mit dem Stift ✏ ändern Sie eine Adresse, mit ✕ löschen Sie sie. Im Formular legen Sie auch fest, ob sie die Standardadresse ist (★ Standard).

!!! info "Alte Aufträge bleiben, wie sie waren"
    Ändern Sie eine Adresse, gilt das nur für neue Aufträge. Auf schon erstellten Aufträgen und Rechnungen bleibt die damalige Adresse stehen – so verlangt es das Gesetz.

## Kunden an der Kasse

An der Kasse tippen Sie auf [[+ Kunde suchen]] und suchen nach Name, E-Mail oder Telefonnummer. Der Name steht dann auf dem Bon bzw. der Rechnung, und der Kauf erscheint in seiner Bestellübersicht. Neue Kunden legen Sie vorher hier unter **Kunden** an.

## Kunden aus dem Online-Shop

Bestellt jemand im Online-Shop, sucht NAHTLOS zuerst einen vorhandenen Kunden mit derselben E-Mail-Adresse. Gibt es keinen, wird der Kunde neu angelegt (Herkunft „Shop“). Sie müssen nichts tun.

## Datenschutz

- Die persönlichen Daten liegen verschlüsselt in der Datenbank.
- Unter **DSGVO / Consent** steht jede Einwilligung mit Zeitpunkt und Quelle – das ist Ihr Nachweis.
- Möchte ein Kunde, dass seine Daten gelöscht werden, wenden Sie sich an die Person, die NAHTLOS betreut. Rechnungen und Bons müssen aus steuerlichen Gründen 7 Jahre erhalten bleiben; die übrigen Daten werden unkenntlich gemacht.

## Newsletter

Wer den Newsletter bekommt, steht unter **Kunden → Newsletter-Empfänger**. Wie Sie einen Newsletter schreiben und verschicken, steht im Kapitel [Online-Shops](shop.html#newsletter).

## Häufige Fragen

**Ein Online-Kunde fehlt in der Liste.**
Kunden werden mit der ersten Bestellung übernommen. Ist die Bestellung schon in den Aufträgen? Sonst wartet NAHTLOS noch auf den nächsten Abgleich mit dem Shop (alle paar Minuten).

**Wie mache ich aus einem Kunden einen Händler mit eigenen Preisen?**
Kunde bearbeiten → Kundengruppe **Händler**. Dann gelten für ihn die Händlerpreise.

**Kann ich einen Kunden löschen?**
Kunden mit Aufträgen werden nicht gelöscht, nur gesperrt bzw. auf Wunsch anonymisiert.
