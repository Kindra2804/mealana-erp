# 09 — Einstellungen

## Einrichtungs-Assistent (erster Start)

Bei einer neuen Installation führt der Assistent (`/einrichtung/`) durch die Einrichtung. Nur der **Superadmin** kann ihn bearbeiten.

| Schritt | Pflicht? | Was |
|---------|----------|-----|
| 1 Firma | ✓ | Name, Adresse, UID **oder** Steuernummer, Hauptlogo |
| 2 Superadmin | ✓ | eigener Name, Benutzername, E-Mail, **eigenes Passwort** (das Startpasswort aus der Installation gilt danach nicht mehr) |
| 3 Lizenz | ✓ | .lic einspielen **oder** „Ohne Lizenz weiter (nur Grundmodul)“ |
| 4 Steuer | ✓ | bestätigen: regelbesteuert · Bilanz · Soll (Kleinunternehmer/E-A-Rechnung folgen mit 1.1) |
| 5 Lager | ✓ | „Standardlager“ wird automatisch angelegt, umbenennen über „ändern“ |
| 6 Benutzer | empfohlen | Mitarbeiter mit eigenen Rollen — oder „Ich arbeite allein“ |
| 7 Mail | empfohlen | SMTP, Test-Mail, Mailversand aktiv |
| 8 Kasse | nur mit Kassen-Lizenz | Kasse anlegen (RKSV später) |
| 9 Shop + Abholorte | nur mit Shop-Lizenz | Kanal mit Adresse; Abholort — oder „Keine Selbstabholung“ |

- **Solange ein Pflicht-Schritt fehlt**, führt jede Seite zum Assistenten. Mitarbeiter sehen nur „Einrichtung läuft noch“.
- **Nach jeder Anmeldung** des Superadmins öffnet sich der Assistent, solange noch etwas offen ist („Später — weiter zum ERP“). Im ERP zeigt ein Hinweis oben und ··· → **🛠 Einrichtung (x offen)** den Weg zurück.
- **Lizenz-Upgrade** (z.B. Kasse dazu): die neuen Schritte sind automatisch offen, der Assistent kommt wieder.
- „Erledigt“ wird an den echten Daten erkannt (z.B. mindestens eine aktive Kasse) — sind alle Schritte erledigt, verschwindet der Assistent.

## Navigation

Oben rechts: ⚙ Einstellungen

Es gibt vier Bereiche:

| Tab | Inhalt |
|-----|--------|
| **Firma** | Firmenname, Adresse, Logo — erscheinen auf PDFs |
| **Kanäle** | WooCommerce-Shops verwalten |
| **Mail/SMTP** | E-Mail-Versand konfigurieren |
| **System** | Preisanzeige, **Kundenansprache (du/Sie)**, Kleinunternehmer-Modus, PLC-Ordner |

---

## Firmendaten (Tab: Firma)

Diese Daten erscheinen auf allen Dokumenten (Rechnung, Lieferschein, Auftragsbestätigung):

- Firmenname
- Adresse (Straße, PLZ, Ort, Land)
- Telefon, Fax, E-Mail, Website
- UID-Nummer, Steuernummer
- Bankverbindung (Name, IBAN, BIC)
- **Hauptlogo:** Bild hochladen — erscheint auf Kassenbons, Kundenanzeige, Paperless-Beleg, Partner-/Händler-Belegen, Lieferanten-Bestellungen und bei allen Kanälen ohne eigenes Logo. Braucht keinen Kanal.

> **Wichtig:** Diese Felder müssen ausgefüllt sein bevor die ersten Rechnungen erstellt werden!

---

## Abholorte (Tab: Abholorte)

Wo Kunden ihre Bestellung bei **Selbstabholung** abholen. Die Firmenadresse ist der Firmensitz und bleibt in der Fußzeile der Dokumente. Der Abholort erscheint zusätzlich:
- auf dem **Abholzettel** (Kasten „Abholung bei“ mit Öffnungszeiten)
- in der Mail **„liegt zur Abholung bereit“** (Abholadresse, Telefon, Öffnungszeiten, Hinweis)
- in der **Auftragsbestätigung** bei Abholung
- im Hinweis „Bei Selbstabholung …“ auf der **Rechnung**

**Felder:** Name, Straße, PLZ/Ort, Telefon (leer = Firmentelefon), Öffnungszeiten (eine Zeile je Tag), Hinweis für die Mail, zugeordnete **Lager**, Haken **Standard**.

**Welcher Abholort gilt?**
1. Beim Packen am Packplatz: der Abholort des Lagers, aus dem die Ware kommt. Kommt sie aus mehreren Lagern, zählt das Lager mit den meisten Artikeln.
2. Lager ohne eigenen Abholort (z.B. Privathaus-Keller) → der **Standard-Abholort**.
3. Im Auftrag (nur bei Selbstabholung) gibt es das Feld **Abholort** zum Ändern von Hand. Eine Handwahl wird beim Packen nicht überschrieben.
4. Gibt es gar keinen Abholort, steht wie früher die Firmenadresse.

Ein Lager gehört zu höchstens einem Abholort. Anhaken im Fenster verschiebt es zu diesem Abholort. Partner- und Händlerlager stehen nicht zur Auswahl. Löschen geht nur, wenn der Abholort nicht der Standard ist und kein Auftrag ihn verwendet.

---

## Kanäle / Shops (Tab: Kanäle)

Hier werden WooCommerce-Shops verwaltet:

- **Shop hinzufügen:** Name, URL, API-Schlüssel
- **Logo je Shop** hochladen (für Aufträge, Rechnungen und Mails dieses Shops; leer = Hauptlogo)
- Shops können aktiv/inaktiv geschaltet werden
- **Nummernkreis-Kürzel:** Jeder Shop außer dem Hauptshop bekommt ein eigenes Kürzel (z.B. `SOW`, `BIO`) und damit **eigene, fortlaufende Nummern** für Aufträge, Rechnungen und Rechnungskorrekturen: `A-SOW-2026-00001`, `R-SOW-2026-00001`, `GS-SOW-2026-00001`.
  - **Leer = Hauptshop** (MeaLana): Nummern ohne Kürzel (`R-2026-00001`). Telefon-, Händler- und Kassen-Aufträge laufen ebenfalls im Hauptshop-Kreis.
  - Laden-Belege bekommen nie ein Kürzel: Kassenbon, Z-Bon, Mietrechnung (MR), Partner- und Händler-Belege.
  - Erlaubt sind nur Buchstaben und Ziffern, höchstens 5 Zeichen. Zwei Shops können nicht dasselbe Kürzel haben.
  - **Gesperrt, sobald der Shop den ersten Auftrag hat**, damit die Nummernfolge durchgehend bleibt.
- **Kategorien im Shop ab:** Für Sub-Marken-Shops (z.B. indra-design.at = Kategorie „IndraDesign“). Die gewählte Kategorie erscheint in diesem Shop nicht, ihre Unterkategorien werden dort zu Hauptkategorien — eine Ebene weniger in Menü und Brotkrümeln (Start › Shop › Schilder statt Start › Shop › IndraDesign › Schilder). Im Hauptshop leer lassen (= ganzer Kategoriebaum). Wirkt beim nächsten Sync-Lauf; Links, die im Shop von Hand auf die alten Kategorie-Adressen gesetzt wurden (z.B. Kacheln auf der Startseite), müssen angepasst werden.
  - Nicht verwechseln mit der **Shop-Sichtbarkeit** an der Kategorie: die blendet die Kategorie samt allen Unterkategorien in einem Shop ganz aus.

---

**Komplettabgleich abbrechen:** Während ein Vorgang läuft, steht neben „Komplettabgleich starten“ der Knopf
**⏹ Abbrechen**. Der Vorgang endet nach dem aktuellen Paket (auch aus einer Wartepause heraus), Bestellungen und
Gutscheine holt danach wieder der automatische Sync. Hängt die Anzeige „Vorgang läuft…“, obwohl nichts mehr läuft
(z.B. nach einem Server-Neustart — Protokoll seit 10 Minuten unverändert), löst derselbe Knopf die Sperre sofort.

## Mail / SMTP (Tab: Mail/SMTP)

Damit das System E-Mails senden kann (Auftragsbestätigungen, Mahnungen, Versandbenachrichtigungen):

| Feld | Beispiel |
|------|---------|
| SMTP-Host | `mail.gmx.net` oder `smtp.gmail.com` |
| SMTP-Port | `587` (Standard für TLS) |
| Benutzer | E-Mail-Adresse |
| Passwort | E-Mail-Passwort |
| Verschlüsselung | `tls` (empfohlen) |
| Absender-Name | `MEALANA KG` |
| Absender-Adresse | `shop@mealana.at` |
| **Mail aktiv** | Muss auf "Ja" stehen damit wirklich gesendet wird! |

### Test-Mail senden:

1. Alle Felder ausfüllen und **speichern**
2. E-Mail-Adresse für den Test eingeben
3. → **Test-Mail senden**
4. Postfach prüfen — kam die Mail an?

> Wenn keine Mail ankommt: SMTP-Daten mit dem E-Mail-Anbieter prüfen. Bei Gmail: App-Passwort verwenden (kein normales Passwort).

> **Mail aktiv = Nein:** Das System protokolliert intern dass eine Mail gesendet worden wäre, sendet aber nichts. Nützlich zum Testen ohne echte Mails zu senden.

### Absender je Kanal

Jeder Shop kann seine Kundenmails unter der eigenen Adresse verschicken, z. B. `bestellung@sockenwolle-online.at` statt der Hauptadresse.

1. Unten im Tab Mail/SMTP bei **Absender je Kanal** den Shop aufklappen
2. Absender-Name (z. B. `Sockenwolle-Online`) und Absender-Adresse eintragen
3. SMTP-Host, Port, Benutzer, Passwort und Verschlüsselung **dieses Postfachs** eintragen (die meisten Mailserver erlauben nur die eigene Adresse als Absender)
4. **Speichern**, dann oben die Test-Adresse eintragen und beim Kanal **Test** drücken

- Leere Felder = Standard von oben. SMTP-Host leer = Standard-Server (Benutzer und Passwort des Kanals werden dabei gelöscht).
- Gilt für alle Mails zu einem Auftrag dieses Shops: Auftragsbestätigung, Rechnung, Rechnungskorrektur, Versand, Zahlung, Erinnerung/Mahnung, Retoure, Abholung, Gutschein. In der Mail stehen dann auch Kontakt-Adresse, Website, Logo und „Ihr …-Team“ des Shops. Kontoinhaber und Fußzeile bleiben die Firma.
- Kasse, Lieferanten-Bestellungen und Passwort-Mails bleiben beim Standard-Absender.
- Je Domain SPF/DKIM/DMARC prüfen (z. B. mail-tester.com), sonst landen die Mails im Spam.

---

## System-Einstellungen (Tab: System)

| Einstellung | Bedeutung |
|-------------|-----------|
| **Preisanzeige in Aufträgen** | Brutto oder Netto als Hauptanzeige |
| **Kleinunternehmer-Modus** | Kein Steuerausweis auf Rechnungen (§ 6 Abs. 1 Z 27 UStG) |
| **Kundenansprache** | „du“ oder „Sie“ in allen Texten an Kunden (Mails, Belege, Kassenbon, Kundenanzeige, Shop-Notizen); Lieferanten/Partner/Händler/Mitarbeiter immer „Sie“ |
| **PLC-Polling-Ordner** | Pfad zum Ordner den der Paketdrucker (PLC) überwacht |
| **Artikelbilder auf Belegen** | Je Beleg/Mail einschaltbar: Rechnung (A4), Rechnungskorrektur, Auftragsbestätigung (PDF), Lieferschein, Pickliste, Abholzettel, Kassenbon A4 · Mails Auftragsbestätigung, Abholung, Versand. Kleines Vorschaubild des Hauptbilds (feste Größe), Kind-Artikel ohne eigenes Bild zeigen das Vaterbild. Gilt für neu erstellte Belege. Standard: Rechnung, Lieferschein, Pickliste, AB-Mail. Kleine 80-mm-Bons nie. |
| **Kundenanzeige** | Willkommenstext; **Beleg-QR auf der Kundenanzeige zeigen** (Paperless: QR links neben dem Betrag, nach dem Abruf ein ✓; aus = QR nur am Kassenbildschirm) |
| **Paperless — Beleg per QR-Code** | Adresse der Belegseite (z.B. `https://beleg.mealana.at`) + API-Schlüssel (gleicher Wert wie in `config.php` der Belegseite; 🎲 Erzeugen, gespeicherter Schlüssel wird nur bei Neueingabe überschrieben) + **Verbindung testen**. Ablauf an der Kasse: [11 Kasse](11_kasse.md) |

### PLC-Ordner konfigurieren:

1. Auf dem Computer nachschauen wo der PLC seinen Einlese-Ordner hat (z.B. `C:\PLC\polling\`)
2. Diesen Pfad hier eintragen
3. Speichern
4. Test: Einen Auftrag am Packplatz versenden — es sollte eine XML-Datei im Ordner erscheinen

---

## Lizenz (··· → 🔑 Lizenzverwaltung, nur Superadmin)

- Zeigt, welche Module lizenziert sind, wie viele Kassen/Shops erlaubt und in Verwendung sind und bis wann die **Wartung** läuft
- **Lizenzdatei einspielen:** `.lic`-Datei von NAHTLOS hochladen (oder Inhalt einfügen). Sie gilt nur für Firmenname + UID (ersatzweise Steuernummer) aus dem Tab **Firma**. Groß-/Kleinschreibung und Leerzeichen sind egal
- **Ohne Lizenz** läuft nur das Grundmodul (Artikel, Kunden, Verkauf, Lager, Picklisten, Packplatz, Einkauf, Buchhaltungs-Grundlagen)
- **Nicht lizenzierte Module** stehen im Menü ausgegraut mit 🔒. Was schon da ist, bleibt lesbar: Bon-Journal, Z-Bons, Kassenbuch, Partner- und Händler-Belege. Verkaufte Gutscheine lassen sich immer einlösen
- **Wartung abgelaufen:** das Programm läuft unverändert weiter, nur neue Updates gehen nicht mehr
- Mehr Kassen/Shops als lizenziert: neue lassen sich nicht aktivieren, bestehende laufen weiter (RKSV-Kassen darf man nicht einfach abschalten)

### Superadmin-Übergabe

Ein neuer Superadmin lässt sich **nur mit einem Übergabe-Schlüssel von NAHTLOS** festlegen. Das ist z.B. nötig, wenn der bisherige nicht mehr verfügbar ist und niemand mehr in die Lizenzverwaltung kommt.

1. Schriftliche Anfrage vom Inhaber bzw. der Geschäftsführung an NAHTLOS, die den Schlüssel ausstellt. Er gilt nur für diese Firma, ca. 7 Tage und nur einmal
2. Login-Seite → **Superadmin-Übergabe** (funktioniert ohne Anmeldung) → Schlüssel hochladen oder einfügen
3. Neuen Superadmin wählen (bestehender Benutzer) oder neu anlegen
4. Jeden bisherigen Superadmin **herabstufen** (Rolle wählen) oder **deaktivieren**. Gelöscht wird nie (Protokolle, Belege)
5. Ihre laufenden Anmeldungen enden beim nächsten Klick, die Übergabe steht im Aktivitäten-Log

---

## Updates (··· → 🔄 Updates, nur Superadmin)

Updates kommen als Paket `nahtlos-x.y.z.zip` von NAHTLOS (Download-Link). Einspielen kann der Superadmin selbst — oder NAHTLOS als gebuchte Dienstleistung.

1. **Paket hochladen** → wird nur geprüft: Signatur von NAHTLOS, neuer als die installierte Version, innerhalb der Wartung. Angezeigt wird „Was ist neu“.
2. **Bestätigen**, dass die Kassen abgeschlossen sind und gerade niemand arbeitet → **Update jetzt einspielen**. Dauert etwa eine Minute; Seite nicht schließen.
3. Das ERP **sichert vorher die Datenbank** (ohne erfolgreiche Sicherung kein Update) und die bisherigen Programmdateien, setzt den **Wartungsmodus** (Mitarbeiter sehen „Update läuft“), kopiert die neuen Dateien und spielt die Datenbank-Änderungen ein.
4. Danach: „✓ Version x eingespielt“ + **Was ist neu**.

| Situation | Was tun |
|-----------|---------|
| Update fehlgeschlagen | **↩ Sicherung zurückspielen** — Dateien und Datenbank stehen wieder wie vorher, Wartungsmodus aus |
| Nach dem Update stimmt etwas nicht | Im Verlauf beim letzten Update **↩ Zurückspielen** — **alles, was seit dem Update erfasst wurde, geht verloren** (Belege, Aufträge …). Im Zweifel zuerst NAHTLOS fragen |
| „Wartung abgelaufen“ | Pakete, die nach dem Wartungsende erschienen sind, werden abgelehnt — Wartung verlängern |
| Testversion (ohne Lizenz) | keine Updates |

**Was ist neu:** Springt das Update über mehrere Versionen (z.B. 1.0.16 → 1.0.20), zeigt die Seite alle Zwischenversionen, die neueste oben.

**Veraltete Dateien:** Programmdateien, die NAHTLOS früher ausgeliefert hat und die in der neuen Version weggefallen sind, entfernt das Update selbst (vorher gesichert, „Zurückspielen“ holt sie wieder). Vor dem Einspielen steht unter „Was ist neu“, wie viele es sind. Eigene Dateien der Installation werden nie angefasst. Findet die Seite außerhalb eines Updates noch veraltete Dateien (einmalig nach dem Update auf 1.0.17), erscheint die Karte **🧹 Veraltete Dateien entfernen**.

Nie überschrieben werden Datenbank-Zugang, Schlüssel, Belege/Storage, Uploads und Logos. Sicherungen liegen unter `erp/storage/updates/` (alte bei Bedarf löschen).

---

## Häufige Probleme

| Problem | Lösung |
|---------|--------|
| Firmendaten erscheinen nicht auf PDF | Gespeichert? Tab "Firma" → alle Felder ausfüllen → Speichern |
| Test-Mail kommt nicht an | SMTP-Einstellungen prüfen · "Mail aktiv" auf Ja? · Spam-Ordner prüfen |
| PLC druckt kein Etikett | PLC-Ordner-Pfad korrekt? Ordner existiert? PLC-Software läuft? |
