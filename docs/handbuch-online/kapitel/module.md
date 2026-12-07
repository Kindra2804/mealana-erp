# Module & Rollen

NAHTLOS besteht aus einem **Grundmodul** und **Zusatzmodulen**. Das Grundmodul deckt den Alltag ab. Zusatzmodule schalten Sie dazu, wenn Sie sie brauchen – zum Beispiel die Kasse oder die Anbindung an einen Online-Shop. Welche Module Sie haben, steht in Ihrer Lizenz.

Im Handbuch erkennen Sie das an farbigen Kennzeichen:

| Kennzeichen | Bedeutung |
|---|---|
| {{grundmodul}} | im Grundmodul enthalten – hat jede Installation |
| {{modul:kasse}} | Zusatzmodul – nur da, wenn es freigeschaltet ist |
| {{rolle:Kassier}} | diese Rolle darf hier arbeiten (ab Werk) |
| {{rolle:Manager+}} | die Rolle Manager und alle Rollen darüber |
| {{rolle-sehen:Nur lesen}} | diese Rolle darf nur ansehen, nichts ändern |

Am Anfang jedes Kapitels steht ein kleiner Kasten mit dem Modul und den Rollen für diesen Bereich.

## Das Grundmodul

Das Grundmodul enthält:

- **Aufträge** – Bestellungen, Zahlungen, Rechnungen, Mahnungen ([Aufträge](auftraege.html))
- **Artikel** mit Farben, Bildern, Merkmalen und Kategorien ([Artikel](artikel.html))
- **Preise & Aktionen**, Sale, Mengen-Aktionen, Preisschilder ([Preise & Aktionen](preise.html))
- **Lager & Wareneingang** mit Chargen ([Lager](lager.html))
- **Picklisten und Packplatz** ([Packplatz](packplatz.html))
- **Kunden** ([Kunden](kunden.html))
- **Einkauf** – Lieferanten und Bestellungen ([Einkauf](einkauf.html))
- **Inventur** – ganzes Lager, Kategorie oder einzelner Artikel ([Inventur](inventur.html))
- **Buchhaltung**: Warengruppen, Konten, Lieferantenrechnungen, Zahlungs-Kontrolle, Lagerwert ([Buchhaltung](buchhaltung.html))
- **Benutzer, Rollen und Einstellungen** ([Einstellungen](einstellungen.html))

## Die Zusatzmodule

| Modul | Was es bringt | Im Handbuch |
|---|---|---|
| **Kasse** | Ladenkasse, Tagesabschluss, Bon-Journal, Messe (Papier, Handgerät, Laptop). Die Anbindung für die Signatur nach der Registrierkassenpflicht (RKSV) ist dabei. Die Signatur selbst kommt vom BFR-Paket (Signaturkarte und Software eines Drittanbieters), das Sie zusätzlich dort erwerben – nur nötig, wenn Ihr Betrieb unter die Registrierkassenpflicht fällt. Jede weitere Kasse wird dazugekauft. | [Kasse](kasse.html), [Messe](messe.html) |
| **Shop-Anbindung** | WooCommerce-Shops: Artikel, Bilder, Preise und Bestand hinaus, Bestellungen herein, dazu Startseiten-Bilder und Shop-Menü. Jeder weitere Shop wird dazugekauft. | [Online-Shops](shop.html) |
| **Gutscheine** | Gutscheine verkaufen, einlösen, Restguthaben – im Geschäft und im Shop | [Gutscheine](gutscheine.html) |
| **Versand: PLC** | Versandetiketten der Österreichischen Post direkt am Packplatz. Voraussetzung: ein Versandvertrag mit der Post und die Freischaltung für PLC (Zugangsdaten von der Post). | [Packplatz](packplatz.html) |
| **Lagerplätze & Profi-Inventur** | Regale und Fächer, Pickliste nach Laufweg, Inventur Fach für Fach | [Lager](lager.html#lagerplaetze-regale-und-faecher), [Inventur](inventur.html) |
| **Partner & Mietfächer** | Ware anderer verkaufen: Mietfach, Kommission, Spende, mit Abrechnung | [Partner](partner.html) |
| **Händler-Konsignation** | Ihre Ware liegt bei einem Händler, abgerechnet wird, was verkauft ist | [Händler](partner.html#haendler) |
| **Dropshipping** | Der Lieferant schickt direkt an Ihre Kundin | – |
| **Buchhaltungs-Export** | Exportdatei für die Steuerberatung (DATEV oder CSV) | [Buchhaltung](buchhaltung.html#der-export-fuer-die-steuerberatung) |
| **Konfigurator** | Artikel, die sich die Kundin selbst zusammenstellt (z. B. ein Schild nach Wunsch) | – |
| **Kundenanzeige** | zweiter Bildschirm an der Kasse, auf dem die Kundin mitliest | [Kasse](kasse.html) |
| **Workshops & Kurse** | Kurse mit Terminen und Plätzen verkaufen, Teilnehmer und Kursorte planen, Teilnehmerliste drucken | [Workshops](workshops.html) |
| **Beleg per QR-Code** | Kundinnen holen den Beleg mit dem Handy, statt ihn gedruckt zu bekommen | [Kasse](kasse.html#beleg-per-qr-code) |

Die aktuellen Preise stehen auf der Webseite unter [Module & Preise](https://nahtlos.indranet.at/#preise).

### Welche Module habe ich?

- Ein Bereich, der nicht freigeschaltet ist, steht im Menü **blass mit 🔒**. Zeigen Sie mit der Maus darauf, erscheint „Modul nicht lizenziert“.
- Die genaue Liste sieht der Superadmin unter **··· → 🔑 Lizenzverwaltung** (siehe [Einstellungen](einstellungen.html#lizenz-und-updates)).

### Ein Modul dazunehmen

Sie bekommen eine neue **Lizenzdatei** und spielen sie unter **··· → 🔑 Lizenzverwaltung** ein. Das Modul ist sofort da. Es muss nichts neu installiert werden, und alle Daten bleiben, wie sie sind.

## Wer darf was?

Jeder Benutzer hat eine **Rolle**. Die Tabelle zeigt, wer ab Werk in welchem Bereich arbeiten darf.

✓ = darf arbeiten · 👁 = darf nur ansehen · – = sieht den Bereich nicht

{{rollen-uebersicht}}

!!! info "Das lässt sich ändern"
    Die Tabelle zeigt die Einstellung ab Werk. Unter **··· → 🔐 Rollen & Rechte** kann jede Rolle einzelne Rechte dazubekommen oder verlieren – zum Beispiel, dass die Kasse auch Kunden anlegen darf. Wie das geht, steht im Kapitel [Einstellungen](einstellungen.html#rollen-und-rechte).

Einzelne Dinge innerhalb eines Bereichs brauchen eine höhere Rolle:

- **Geld auszahlen an der Kasse** – {{rolle:Manager+}}, sonst mit [Manager-PIN](einstellungen.html#manager-pin)
- **Einstellungen ändern** – {{rolle:Assistent+}}
- **Lizenz und Updates** – {{rolle:Superadmin}}
