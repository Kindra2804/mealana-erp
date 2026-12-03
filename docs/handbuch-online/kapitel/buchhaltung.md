# Buchhaltung

NAHTLOS ist keine Buchhaltung: Journal, Bilanz und Umsatzsteuer-Voranmeldung macht weiterhin Ihre Steuerberatung in ihrem Programm. NAHTLOS liefert ihr dafür eine **Exportdatei** – im DATEV-Format oder als CSV, die jedes Buchhaltungsprogramm lesen kann. Dazu kommen Übersichten über Lieferantenrechnungen, Zahlungen und den Lagerwert.

!!! wichtig "Kontonummern mit der Steuerberatung abstimmen"
    Alle Kontonummern in diesem Kapitel sind **Beispiele**. Welche Konten Sie verwenden, legt Ihre Steuerberatung fest. Schicken Sie vor dem ersten echten Export eine Testdatei und lassen Sie sie prüfen.

## Warengruppen

**Buchhaltung → Artikelgruppen**. Jede Warengruppe (Wolle, Nadeln, Stoffe, Versandkosten …) hat ein eigenes **Erlöskonto**. Jeder Artikel gehört zu einer Warengruppe – daraus weiß der Export, wohin der Umsatz gebucht wird.

![Die Warengruppen mit ihren Erlöskonten](buchhaltung_gruppen.png)

- Ändern Sie hier eine Kontonummer, gilt sie ab dem nächsten Export.
- Artikel ohne Warengruppe erscheinen im Export als Hinweis zum Nachbuchen. In der Artikelliste finden Sie sie über den Filter „Keine Artikelgruppe“.

## Weitere Konten

Im Menü **Buchhaltung** finden Sie außerdem:

| Seite | Wofür |
|---|---|
| **Kontenplan** | alle Konten an einem Ort. Konten werden nie gelöscht, nur deaktiviert. |
| **Zahlungsart-Konten** | welches Konto für bar, Karte, Überweisung, PayPal … |
| **Steuer-Konten** | welches Konto für 20 %, 10 % usw. |
| **Kreditoren** | Kontonummer je Lieferant (meist von der Steuerberatung vorgegeben) |

Kunden bekommen ihre **Debitorennummer** automatisch. Sie steht auf der Kundenseite und lässt sich dort ändern – etwa, wenn ein Kunde in der bisherigen Buchhaltung schon eine andere Nummer hatte.

## Lieferantenrechnungen

**Buchhaltung → Lieferantenrechnungen** zeigt alle Rechnungen Ihrer Lieferanten auf einen Blick. Eingetragen werden sie bei der jeweiligen Bestellung (siehe [Einkauf](einkauf.html)).

- **Fällig am** rechnet sich aus Rechnungsdatum und Zahlungsziel des Lieferanten. Überfällige sind rot.
- Hat der Lieferant **Skonto**, sehen Sie, wie lange es noch gilt.
- [[Zahlung buchen]] führt zur Bestellung. Dort buchen Sie die Zahlung – als Überweisung oder als Verrechnung mit einem Guthaben beim Lieferanten.

!!! info "Guthaben beim Lieferanten"
    Manche Lieferanten verlangen Vorkasse und schreiben nicht Geliefertes gut, statt es zurückzuzahlen. Schließen Sie eine Bestellung mit „Rest streichen“ ab und tragen Sie die Gutschrift ein, steht sie als **Guthaben** beim Lieferanten. Bei der nächsten Rechnung verrechnen Sie es.

## Der Export für die Steuerberatung

{{modul:buchhaltung}}

**Buchhaltung → DATEV/CSV-Export**.

![Die Export-Seite mit Einstellungen, Zeitraum und Prüfliste](buchhaltung_export.png)

1. **Einmalig:** Bei den **DATEV-Einstellungen** Berater-Nr., Mandanten-Nr. und Beginn des Wirtschaftsjahres eintragen. Diese Angaben bekommen Sie von der Steuerberatung.
2. **Zeitraum** wählen – meist den letzten Monat.
3. Die **Hinweise** im gelben Kasten lesen. Dort stehen Buchungen, die NAHTLOS nicht selbst zuordnen konnte (z. B. Artikel ohne Warengruppe). Diese müssen von Hand nachgebucht oder vorher richtiggestellt werden.
4. [[CSV herunterladen]] oder [[DATEV herunterladen]] und die Datei an die Steuerberatung schicken.

### Was gebucht wird – kurz erklärt

- **Umsatz entsteht nur aus Belegen:** Kassenbon, Rechnung, Rechnungskorrektur. Ein Auftrag ohne Rechnung ist noch kein Umsatz.
- **Kasse:** eine Zeile je Tag, Kasse, Warengruppe, Steuersatz und Zahlungsart – passend zum Tagesabschluss (Z-Bon). Die Belegnummer ist die Spanne der Bons.
- **Rechnungen:** zum Rechnungsdatum gegen das Konto des Kunden.
- **Zahlungseingänge** (Überweisung, PayPal …): zum Zahlungsdatum gegen das Konto des Kunden.
- **Gutscheine:** Der Verkauf ist eine Anzahlung ohne Umsatzsteuer, erst die Einlösung ist Umsatz.
- **Partnerware:** Fremdrechnung und Spende sind nicht Ihr Umsatz und laufen über eigene Verrechnungskonten, Kommission ist normaler Umsatz. Die Konten stellen Sie unter **Partner-Konten** auf der Export-Seite ein (siehe [Partner](partner.html)).

## Zahlungs-Kontrolle

**Buchhaltung → Zahlungs-Kontrolle**. Hier prüfen Sie vor dem Export, ob alles zusammenpasst.

![Die Zahlungs-Kontrolle](buchhaltung_kontrolle.png)

- Standardmäßig sehen Sie nur Belege mit gemischter Zahlung, Gutschein oder einer Differenz. Mit „alle Belege zeigen“ sehen Sie alles.
- **Orange** heißt: Hier stimmt etwas nicht. Zum Beispiel ist ein Auftrag geliefert, aber noch nicht verrechnet, oder einem Kunden ist noch Geld zurückzuzahlen.
- Unten steht die **Summe je Konto**.

## Lagerwert

**Lager → Lagerwert** zeigt den Wert Ihres Lagers zu Einkaufspreisen. Am Monatsende und bei jeder Inventur wird er festgehalten. Zu jedem Stichtag gibt es eine CSV-Datei – praktisch für den Jahresabschluss.

![Der Lagerwert mit Stichtagen](buchhaltung_lagerwert.png)

Artikel ohne Einkaufspreis zählen mit 0 €. Die Kachel „Artikel ohne EK“ führt zur Liste zum Nachtragen (siehe auch [Lager](lager.html#lagerwert)).

## Häufige Fragen

**Im Export steht „manuell buchen“.**
NAHTLOS fehlt ein Konto: Warengruppe am Artikel, Konto für die Zahlungsart oder Partner-Konto. Ergänzen Sie es und erstellen Sie den Export neu.

**Warum sind die Kassenumsätze nicht einzeln je Bon?**
Die Kasse wird als Tageslosung exportiert, wie im Z-Bon. Die einzelnen Bons stehen im Bon-Journal der Kasse.

**Wer darf die Buchhaltung sehen?**
Nur wer das Recht dazu hat (siehe [Einstellungen](einstellungen.html#benutzer-und-rollen)).
