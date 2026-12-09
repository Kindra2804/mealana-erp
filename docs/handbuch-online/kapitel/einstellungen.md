# Einstellungen

Hier richten Sie NAHTLOS für Ihren Betrieb ein: Firmendaten, Abholorte, Shops, E-Mail, Kassen, Nummern der Belege, Benutzer und ihre Rechte. Das meiste stellen Sie einmal ein und ändern es dann selten.

Öffnen: oben rechts auf **⚙**. Die Bereiche stehen als Reiter nebeneinander. Benutzer, Rollen, Lizenz und Updates finden Sie oben rechts unter **···**.

!!! info "Wer darf das?"
    Die Einstellungen sieht nur, wer das Recht dazu hat – meist die Geschäftsleitung. Fehlt Ihnen ein Reiter, ist das kein Fehler.

## Beim allerersten Start: der Einrichtungs-Assistent

Bei einer neuen Installation führt ein Assistent Schritt für Schritt durch die Einrichtung: Firma, eigenes Passwort, Lizenz, Steuer, Lager – danach empfohlen Benutzer, E-Mail, Kasse und Shop. Solange ein Pflichtschritt fehlt, kommt man nicht ins Programm. Offene Schritte finden Sie später unter **··· → 🛠 Einrichtung**.

## Firma

![Die Firmendaten](einst_firma.png)

Name, Adresse, Telefon, E-Mail, Website, UID-Nummer, Steuernummer, Bankverbindung und das **Logo**. Diese Angaben stehen auf allen Rechnungen, Lieferscheinen, Bons und Mails.

!!! wichtig "Vor der ersten Rechnung ausfüllen"
    Eine Rechnung zeigt die Firmendaten, die beim Erstellen eingetragen waren. Füllen Sie diesen Reiter vollständig aus, bevor Sie die erste Rechnung schreiben.

**Umstieg von einem anderen Programm:** Das Häkchen **Daten aus JTL-Wawi übernehmen** blendet die JTL-Importe (Artikel, Bilder, Kunden und Aufträge), den Abgleich unter Lager und an der Kasse „JTL-Rechnung bezahlen“ ein. Wer nicht von JTL kommt, lässt es aus.

## Abholorte

Wo Kundinnen bei **Selbstabholung** ihre Bestellung abholen – mit Adresse, Telefon, Öffnungszeiten und einem Hinweis für die Mail.

![Die Abholorte](einst_abholorte.png)

- Der Abholort steht auf dem Abholzettel, in der Mail „liegt zur Abholung bereit“ und auf der Rechnung.
- Jedem Abholort ordnen Sie die **Lager** zu, aus denen er beliefert wird. Welcher Abholort gilt, ergibt sich beim Packen aus dem Lager der Ware.
- Ein Abholort ist der **Standard** – er gilt für Lager ohne eigenen Abholort.
- Im Auftrag können Sie den Abholort von Hand ändern.

## Kanäle (Online-Shops)

{{modul:shop}}

Jeder Shop ist ein Kanal: Adresse, Zugangsschlüssel, Logo, Hausfarbe und Website.

- **Nummernkreis-Kürzel:** Jeder weitere Shop bekommt ein eigenes Kürzel (z. B. `SOW`) und damit eigene Nummern: `A-SOW-2026-00001` für Aufträge, `R-SOW-…` für Rechnungen. Der Hauptshop hat kein Kürzel. Nach dem ersten Auftrag lässt sich das Kürzel nicht mehr ändern.
- **Kategorien im Shop ab:** für Shops, die nur einen Teil Ihres Sortiments zeigen. Die gewählte Kategorie wird im Shop zur obersten Ebene.
- **Farbfelder pro Reihe:** wie viele Farben auf der Produktseite nebeneinander stehen – am Computer (Standard 6) und am Handy (Standard 4). Das Farbfenster bleibt immer gleich hoch; mehr pro Reihe heißt kleinere Bilder und mehr Farben auf einen Blick. Wird beim Speichern sofort an den Shop geschickt.
- **Lieferzeit:** **Lieferzeit lagernd** (z. B. „2–4 Werktage“) gilt für alles, was am Lager ist. Für nicht lagernde Artikel mit Überverkauf rechnet NAHTLOS die Lieferzeit des Lieferanten plus die **Bearbeitung** (z. B. 4 Werktage). Ist beim Lieferanten nichts eingetragen, gilt die **Standard**-Lieferzeit (z. B. 14 Werktage). Alles in Werktagen. Wie das bei einem einzelnen Artikel aussieht, steht im Kapitel [Artikel](artikel.html#einen-artikel-oeffnen-und-aendern).
- [[Verbindung testen]] prüft, ob NAHTLOS den Shop erreicht – auch mit Werten, die Sie gerade eingetragen, aber noch nicht gespeichert haben. Der Test zeigt Schritt für Schritt, was passt (✓) und was fehlt (✗): **Adresse** (mit der IP des Servers – praktisch nach einem Umzug), **WooCommerce** (Consumer Key und Secret), **WordPress** (Benutzer und Anwendungspasswort, darf Bilder hochladen) und den **NAHTLOS Connector** samt Version. Im Shop wird dabei nichts verändert.
- Unter **Shop-Synchronisierung** starten Sie bei Bedarf einen **Komplettabgleich** – etwa nach dem Einrichten eines neuen Shops. Mit [[⏹ Abbrechen]] beenden Sie ihn.

Mehr zur Arbeit mit den Shops steht im Kapitel [Online-Shops](shop.html).

## Mail / SMTP

Damit NAHTLOS E-Mails verschicken kann (Auftragsbestätigung, Rechnung, Versand, Mahnung …), tragen Sie hier das Postfach ein.

![Die Mail-Einstellungen](einst_mail.png)

| Feld | Beispiel |
|---|---|
| SMTP-Host | `mail.ihr-anbieter.at` |
| Port und Verschlüsselung | 587 mit TLS (üblich) oder 465 mit SSL |
| Benutzer und Passwort | Zugang zum Postfach |
| Absender-Name und -Adresse | z. B. „Garnstube“ und `shop@…` |
| **Mail aktiv** | erst wenn hier „Ja“ steht, wird wirklich verschickt |

1. Ausfüllen und [[Speichern]].
2. Eine eigene Adresse als Test-Empfänger eintragen und [[Test-Mail senden]].
3. Im Postfach nachsehen – auch im Spam-Ordner.

**Absender je Kanal:** Jeder Shop kann seine Kundenmails unter seiner eigenen Adresse verschicken. Unten beim Shop aufklappen und Name, Adresse und das Postfach dieses Shops eintragen. Leere Felder nehmen die Werte von oben.

!!! tipp "Mails landen im Spam?"
    Dann fehlen meist Einträge beim Anbieter Ihrer Internet-Adresse (SPF, DKIM). Das richtet die Person ein, die Ihre Webseite betreut.

## System

![Die System-Einstellungen](einst_system.png)

| Einstellung | Bedeutung |
|---|---|
| **Preisanzeige** | ob Aufträge zuerst brutto oder netto zeigen |
| **Kundenansprache** | „du“ oder „Sie“ in allen Texten an Kundinnen: Mails, Belege, Bon, Kundenanzeige |
| **Gutscheine** | Vorsilbe der Gutscheincodes, z. B. `GS` → `GS-XXXX-XXXX-XXXX`. Schon ausgegebene Codes bleiben gültig. |
| **Kleinunternehmer** | Rechnungen ohne Umsatzsteuer, mit dem gesetzlichen Hinweis |
| **Artikelbilder auf Belegen** | kleines Bild bei jeder Zeile – je Beleg und Mail einschaltbar |
| **Mahnwesen** | Erinnerungen und Mahnungen, Fristen und Gebühren |
| **Downloads** | Einstellungen für Dateien, die Kundinnen kaufen (z. B. Anleitungen) |
| **Beleg per QR-Code** | Kundinnen holen ihren Beleg mit dem Handy, statt ihn gedruckt zu bekommen |

## Kassen

{{modul:kasse}}

Hier stehen Ihre Registrierkassen: Nummer, Name, aus welchem Lager sie verkauft, ob sie online läuft und ob sie für die Registrierkassenpflicht (RKSV) angemeldet ist.

![Die Kassen](einst_kassen.png)

- [[+ Neue Kasse]] legt eine weitere Kasse an.
- [[Bearbeiten]] ändert Name, Lager oder Bon-Logo.
- **Nur bei Registrierkassenpflicht (RKSV):** Die Kasse wird einmalig beim Finanzamt angemeldet (Signaturkarte, Startbeleg) – zusammen mit der Person, die NAHTLOS betreut. Erst danach werden Bons signiert. Ohne Registrierkassenpflicht entfällt dieser Schritt.

!!! achtung "Kassen nicht einfach löschen"
    Eine angemeldete Kasse muss beim Finanzamt abgemeldet werden. Fragen Sie vorher nach.

## Nummernkreise

Wie die Belege nummeriert werden: Aufträge, Rechnungen, Lieferscheine, Rechnungskorrekturen, Mietrechnungen und mehr – je Jahr und je Shop.

![Die Nummernkreise](einst_nummernkreise.png)

Sie können die **Vorsilbe** ändern. Die Zähler laufen von selbst weiter. Kassenbons haben eigene Nummern je Kasse – die sehen Sie hier nur, ändern können Sie sie nicht.

!!! achtung "Nicht zurückdrehen"
    Rechnungsnummern müssen lückenlos und eindeutig sein. Setzen Sie einen Zähler nie zurück.

## Einheiten und Mindestabnahme

- **Einheiten** – Stück, Meter, Gramm usw. für Artikel und Grundpreis.
- **Mindestabnahme** – für Meterware: die kleinste Menge, die verkauft wird.

## Benutzer und Rollen

### Benutzer anlegen

**··· → 👤 Benutzerverwaltung** – {{rolle:Manager+}}.

![Die Benutzerliste](einst_benutzer.png)

1. [[+ Neuer Benutzer]].
2. Name, Benutzername, E-Mail und **Rolle** eintragen.
3. Beim Passwort am besten **Link per E-Mail senden** wählen: Die neue Person setzt ihr Passwort selbst.
4. [[Anlegen]].

In der Liste: ✎ bearbeiten, ✉️ Passwort-Link erneut senden, 🗑️ deaktivieren. Benutzer werden nie gelöscht, nur deaktiviert – ihre Spuren in Belegen und Protokoll bleiben erhalten.

### Rollen und Rechte

Jeder Benutzer hat genau **eine Rolle**. Die Rolle bestimmt, was er sehen und tun darf. Welche Rolle ab Werk welchen Bereich nutzen darf, zeigt die Tabelle [Wer darf was?](module.html#wer-darf-was)

| Rolle | typisch für |
|---|---|
| {{rolle:Superadmin}} | Inhaberin bzw. Inhaber – darf alles, auch Lizenz und Updates |
| {{rolle:Admin}} | Geschäftsleitung |
| {{rolle:Manager}} | Filialleitung; darf mit seiner PIN Ausnahmen freigeben |
| {{rolle:Assistent}} | Büro |
| {{rolle:Kassier}} | Verkauf an der Kasse (inkl. Abholung und Retoure von Aufträgen), Aufträge im ERP ansehen |
| {{rolle:Lager}} {{rolle:Packplatz}} | Lager und Versand |
| {{rolle:Praktikant}} {{rolle-sehen:Nur lesen}} | eingeschränkter Zugriff |

**··· → 🔐 Rollen & Rechte** zeigt eine Tabelle: Zeilen sind die Rechte, Spalten die Rollen. Ein Häkchen setzt ein Recht.

![Die Rechte-Tabelle](einst_rollen.png)

- Sie können nur Rollen ändern, die **unter** Ihrer eigenen stehen.
- Mit 🔒 markierte Rechte sind fest und lassen sich nicht ändern.
- Fehlt jemandem ein Recht, sieht er die Seite nicht oder bekommt „Zugriff verweigert“.

### Manager-PIN

Manche Dinge braucht eine Freigabe – zum Beispiel Geld an der Kasse auszuzahlen. Hat die Person an der Kasse das Recht nicht, tippt jemand ab der Rolle {{rolle:Manager+}} seine **PIN** ein. Die PIN legt jeder Manager selbst in seinem Profil fest (siehe [Erste Schritte](erste-schritte.html)). Jede Freigabe wird protokolliert.

## Lizenz und Updates

Diese beiden Seiten sieht nur der {{rolle:Superadmin}} (unter **···**). Welche Module es gibt, steht im Kapitel [Module & Rollen](module.html).

- **🔑 Lizenzverwaltung** – welche Module freigeschaltet sind, wie viele Kassen und Shops erlaubt sind und bis wann die Wartung läuft. Eine neue Lizenzdatei spielen Sie hier ein. Nicht freigeschaltete Bereiche stehen im Menü grau mit 🔒.
- **🔄 Updates** – neue Versionen einspielen. NAHTLOS sichert vorher die Datenbank. Spielen Sie Updates ein, wenn niemand arbeitet und die Kassen abgeschlossen sind. Ging etwas schief, holen Sie mit [[↩ Sicherung zurückspielen]] den alten Stand zurück.
  Auf derselben Seite stehen die **Sicherungen vor Importen**: Vor jedem JTL- und Lang-Import sichert NAHTLOS die Datenbank selbst (die letzten 5 bleiben). Ist ein Import schiefgegangen, setzt [[↩ Zurückspielen]] die Datenbank auf den Stand davor zurück. Alles, was seither erfasst wurde, geht dabei verloren. Der jetzige Stand wird vorher noch einmal gesichert. Wurde seither an der Kasse ein Beleg erstellt, ist Zurückspielen gesperrt (Registrierkassenpflicht).

## Häufige Fragen

**Die Firmendaten fehlen auf der Rechnung.**
Gespeichert? Neue Rechnungen zeigen die neuen Daten, schon erstellte bleiben, wie sie waren.

**Die Test-Mail kommt nicht an.**
Zugangsdaten prüfen, „Mail aktiv“ auf Ja, Spam-Ordner ansehen.

**Ein Mitarbeiter hat sein Passwort vergessen.**
Auf der Anmeldeseite „Passwort vergessen“ – oder in der Benutzerverwaltung ✉️ den Link neu schicken.

**Jemand ist ausgeschieden.**
In der Benutzerverwaltung auf 🗑️ (Deaktivieren). Er kann sich dann nicht mehr anmelden.
