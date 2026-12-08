# Workshops & Kurse

Mit dem Zusatzmodul Workshops verkaufen Sie Kurse wie jeden anderen Artikel: an der Kasse, per Auftrag oder im Online-Shop. Jeder Termin hat eine feste Zahl an Plätzen. NAHTLOS zählt mit, wer angemeldet ist. Ist ein Termin voll, kann er nicht mehr verkauft werden.

## So ist ein Workshop aufgebaut

- Der **Workshop** ist ein Artikel vom Typ **Workshop**, zum Beispiel „Socken stricken für Anfänger“. Hier stehen Beschreibung, Bilder, Preis und die **Vorgaben** (Plätze, Mindestzahl, Buchungsschluss, Kursort, Beginn und Dauer).
- Jeder **Termin** ist eine eigene Variante dieses Artikels, zum Beispiel „Socken stricken für Anfänger – Sa 09.01.2027, 10:00–13:00“. So steht der Termin auf Bon und Rechnung.
- Ein Termin kann aus **mehreren Teilen** bestehen (zum Beispiel zwei Freitagabende). Er wird trotzdem nur einmal verkauft.
- Die Plätze laufen **nicht über das Lager**: frei ist, was nach den Anmeldungen übrig bleibt.

## Einen Workshop anlegen

1. **Artikel → Neuer Artikel**, als Artikeltyp **Workshop** wählen, Name, Preis und Beschreibung wie gewohnt.
2. Speichern. Im Artikel erscheint der Reiter **🎓 Termine**.
3. Oben die **Vorgaben für neue Termine** ausfüllen: höchste Teilnehmerzahl, Mindestzahl (leer = keine), Buchungsschluss (zum Beispiel 2 Tage vorher), Kursort, übliche Beginnzeit und Dauer, „vor Ort zahlen möglich“, „Material inklusive“, was mitzubringen ist, die **Stornoregel** und wie viele Tage vorher die **Erinnerungsmail** kommt (Standard 2 Tage, leer = keine).
4. [[Speichern]]. Neue Termine übernehmen diese Werte, Sie können sie je Termin ändern.

## Termine eintragen

1. Im Reiter **🎓 Termine** [[+ Termin]] oder einfach im Kalender auf einen Tag klicken.
2. Datum und Uhrzeit prüfen. Für mehrteilige Kurse [[+ weiteren Teil hinzufügen]].
3. Für regelmäßige Kurse stattdessen [[+ Serie …]]: Anzahl und Abstand (zum Beispiel 4 Termine, alle 7 Tage).
4. Plätze, Buchungsschluss, Ort und **Kursleitung** prüfen und [[Speichern]].

Der Kalender zeigt alle Termine farbig: grün = Plätze frei, orange = Mindestzahl noch nicht erreicht, rot = voll, grau = abgesagt oder vorbei.

!!! info "Kursleitung"
    - **eigene Leitung**: eine Person aus Ihrem Team.
    - **Gast mit Honorar**: Sie verkaufen den Kurs und zahlen der Kursleitung ein Honorar (je Termin oder je Teilnehmer). Die Planung rechnet die Summe aus.
    - **Gast auf eigene Rechnung**: Die Kursleitung ist als **Partner** angelegt und verkauft auf eigene Rechnung. Der Termin gehört dann dem Partner und wird wie Partnerware abgerechnet ({{modul:partner}}).

### Termin ändern, absagen, löschen

- **Ändern** geht jederzeit. Die Plätze lassen sich aber nicht unter die Zahl der Anmeldungen senken.
- **Absagen** (mit Grund): Der Termin bleibt sichtbar, ist aber nicht mehr buchbar. Sind schon Leute angemeldet, fragt NAHTLOS, ob sie eine Mail „Termin abgesagt“ mit dem Grund bekommen. Die Angemeldeten bleiben in der Liste, damit Sie sie umbuchen oder das Geld zurückgeben können. Ein abgesagter Termin lässt sich wieder aktivieren.
- **Löschen** geht nur, solange niemand angemeldet ist.

## Verkaufen

### Per Auftrag (Telefon, Mail)

1. **Verkauf → Neuer Auftrag**, Kunde wählen.
2. Bei der Position den Workshop suchen. Die Liste zeigt jeden kommenden Termin mit den **freien Plätzen**. Vergangene und abgesagte Termine erscheinen nicht.
3. Menge = Anzahl der Plätze, Auftrag anlegen.
4. In der Auftragsansicht erscheint die Karte **🎓 Workshop-Teilnehmer**. Der erste Platz trägt den Namen der Kundin, die weiteren „Name folgt“: einfach die Namen eintragen, sie werden sofort gespeichert.

Ändern Sie später die Menge, kommen Plätze dazu oder fallen weg. Wird der Auftrag storniert, werden alle Plätze frei. Reichen die Plätze nicht, kann der Auftrag nicht gespeichert werden.

!!! tipp "Zahlt vor Ort"
    Wählen Sie im Auftrag die Zahlungsart **Bar**. Am Kurstag laden Sie den Auftrag an der Kasse und kassieren dort. Die Planung zeigt bis dahin „zahlt vor Ort“.

### An der Kasse

Den Termin wie jeden Artikel suchen oder scannen und bezahlen. Statt des Lagerbestands zeigt die Kasse die freien Plätze. Ist ein Termin voll, lässt er sich nicht in den Warenkorb legen. Vor dem Bezahlen prüft die Kasse, ob genug Plätze frei sind. Danach sind die Plätze gebucht. Ist eine Kundin auf dem Bon, steht ihr Name beim ersten Platz. Die weiteren Namen tragen Sie in der Planung nach (die Kasse erinnert daran).

### Im Online-Shop

{{modul:shop}} Ist der Workshop einem Shop zugeordnet (wie jeder Artikel über die Shop-Kanäle), erscheint er dort als Produkt mit Terminauswahl. Neue Termine kommen automatisch mit.

- Je Termin steht „noch 3 Plätze frei“ oder „ausgebucht“, dazu Ort und Anmeldeschluss.
- Die Kundin wählt Termin und Anzahl der Plätze und trägt **je Platz einen Namen** ein. Im Warenkorb lässt sich die Menge danach nicht mehr ändern, weil die Namen dazugehören.
- Vor dem Bestellen bestätigt sie per Häkchen, dass bei festem Termin **kein Rücktrittsrecht** besteht. Der Hinweis steht auch auf der Produktseite.
- Die Bestellung kommt wie jede Shop-Bestellung ins ERP. Die Plätze sind gebucht, die Namen stehen schon dabei.
- Der Shop kennt die freien Plätze aus dem letzten Abgleich (alle 15 Minuten). Zwei gleichzeitige Bestellungen zählt der Shop selbst richtig. Ab dem Anmeldeschluss ist der Termin im Shop nicht mehr buchbar („Anmeldung geschlossen“), nach dem Ende verschwindet er.
- **Bezahlung vor Ort:** Liegen nur Workshops im Warenkorb, kann die Kundin „Bezahlung vor Ort beim Workshop“ wählen. Die Bestellung bleibt im Shop „In Wartestellung“, die Plätze sind trotzdem gebucht. Im ERP kommt sie als offener Auftrag mit Zahlungsart „bar“ an, die Planung zeigt „zahlt vor Ort“, gemahnt wird nicht. Am Kurstag laden Sie den Auftrag an der Kasse und kassieren. Ein- und ausschalten oder den Text ändern: in WooCommerce unter Einstellungen → Zahlungen → „Bezahlung vor Ort (Workshops)“.
- Ist ein Termin **ausgebucht**, kann sich die Kundin darunter auf die **Warteliste** setzen (Name, E-Mail, Anzahl Plätze, Häkchen). Der Eintrag kommt mit dem nächsten Abgleich ins ERP (siehe [Warteliste](#warteliste)).

!!! achtung "Text zum Rücktrittsrecht"
    Den Hinweistext bitte vom Anbieter Ihrer Rechtstexte prüfen lassen.

### Workshop-Kalender im Shop

{{modul:shop}} Eine eigene Seite zeigt alle Workshops auf einen Blick. Legen Sie in WordPress eine Seite an (z. B. „Workshops & Kurse“) und setzen Sie den Shortcode `[nahtlos_workshop_kalender]` hinein. Der Kalender kommt mit dem NAHTLOS Connector (ab 1.14.0) und übernimmt die Farben Ihres Shops.

- **Am Computer** sieht die Kundin eine Monatsansicht. Jeder Termin zeigt Uhrzeit, freie Plätze und Titel. Mit ‹ › blättert sie durch die Monate, mit „Liste“ schaltet sie auf die Liste um.
- Ein Klick auf einen Termin öffnet eine Karte mit Termin, Ort, Preis und dem Knopf **Zur Anmeldung**. Er führt zur Produktseite, der Termin ist dort schon ausgewählt.
- **Am Handy** erscheinen die nächsten Termine als Liste, nach Monaten gruppiert.
- Wenige freie Plätze (2 oder weniger) sind orange markiert. Ausgebuchte Termine sind grau und führen zur Warteliste. Bei mehrteiligen Workshops steht jeder Teil im Kalender („Teil 1/2“), in der Liste steht der Workshop einmal mit allen Terminen.
- Über dem Kalender steht ein **Suchfeld**. Es verzeiht Tippfehler („hekeln“ findet „Häkeln“, „sokcen“ findet „Socken“) und findet auch angefangene Wörter. Durchsucht werden Titel, Kurzbeschreibung, Kategorien und Schlagwörter des Workshops. Zusätzliche Suchbegriffe tragen Sie im Shop als **Schlagwörter** beim Produkt ein. Die Treffer erscheinen als Liste, „Alle Termine anzeigen“ führt zurück.
- Die freien Plätze holt sich der Kalender beim Öffnen der Seite frisch aus dem Shop. Er zeigt also auch Buchungen, die gerade erst gemacht wurden.

![Workshop-Kalender am Computer: Monatsansicht mit geöffneter Karte](workshops-kalender-monat.png)

![Workshop-Kalender am Handy: Liste der nächsten Termine](workshops-kalender-handy.png)

Zusätze im Shortcode, z. B. `[nahtlos_workshop_kalender filter="1" monate="12"]`:

| Zusatz | Wirkung |
|---|---|
| `filter="1"` | Knöpfe zum Filtern nach Art (Stricken, Häkeln …). Grundlage sind die Kategorien der Workshops. Die Knöpfe erscheinen erst, wenn die Workshops in mindestens zwei Kategorien liegen. |
| `suche="0"` | Suchfeld ausblenden (Standard: eingeblendet) |
| `monate="12"` | so viele Monate im Voraus zeigen (Standard 6) |
| `ansicht="liste"` | immer als Liste, auch am Computer |

Im Kalender erscheinen alle Workshops, deren Sichtbarkeit im Shop nicht auf „versteckt“ steht.

### Ohne Beleg

Für Gäste, Freikarten oder Reservierungen: in der Planung beim Termin [[+ Platz ohne Beleg]] und die Namen mit Komma getrennt eintragen.

## Die Planung

**Verkauf → 🎓 Workshops** zeigt alle Termine in einer Liste: Datum, Ort, Kursleitung, Belegung, Mindestzahl und Zahlungsstand. Filtern können Sie nach Workshop und Zeitraum (nächste 8 Wochen, 6 Monate, alle kommenden, vergangene).

Ein Klick auf einen Termin klappt die Teilnehmer auf:

- **Name** direkt ändern.
- **Da**-Häkchen am Kurstag setzen.
- [[umbuchen]] auf einen anderen Termin desselben Workshops (der Beleg bleibt gleich). Auf Wunsch bekommt die Kundin den neuen Termin per Mail mit Kalendereintrag.
- [[abmelden]]: Der Platz wird frei. NAHTLOS schlägt zuerst die **Stornogebühr** nach der Stornoregel vor (Preis des Platzes × Prozent der Stufe). Sie können sie ändern, zum Beispiel auf 0, wenn eine Ersatzperson kommt oder der Platz nachbesetzt ist. Weicht die Gebühr vom Vorschlag ab, geben Sie einen Grund ein; er steht danach beim Teilnehmer und im Protokoll. Gehört die Anmeldung zu einem Auftrag, fragt NAHTLOS dann, ob die Kundin Geld zurückbekommt (die Meldung zeigt Gebühr und Erstattung): **OK** führt zur Rechnungskorrektur (wenn schon eine Rechnung oder ein Bon da ist) bzw. zum Bearbeiten des Auftrags (Menge verringern). **Abbrechen** heißt: Der Platz bleibt verrechnet, zum Beispiel als Stornogebühr. Im Auftrag steht dann „Platz noch verrechnet“. Bei Anmeldungen über die Kasse buchen Sie das Geld als Retoure zum Bon.
- [[Teilnehmerliste]]: Liste zum Ausdrucken mit Kästchen zum Abhaken je Kursteil.

## Warteliste

Ist ein Termin voll, kommen Interessierte auf die Warteliste: über das Formular im Online-Shop oder von Ihnen in der Planung mit [[+ auf die Warteliste setzen]] (Name, E-Mail und/oder Telefon, Anzahl Plätze, Notiz). Eine E-Mail-Adresse steht nur einmal je Termin auf der Liste. In der Terminzeile zeigt **⏳ 2 wartend**, dass jemand wartet; die Kachel oben zählt alle Wartenden.

Wird ein Platz frei (Abmeldung, mehr Plätze), gehen Sie so vor:

1. Beim ersten Eintrag erscheint [[✉ Platz anbieten]], sobald genug Plätze frei sind. Die Reihenfolge ist fest: wer sich zuerst eingetragen hat, kommt zuerst dran.
2. NAHTLOS **reserviert die Plätze 24 Stunden** und schickt eine Mail „Ein Platz ist frei“ mit Termin, Ort und Frist. Ohne E-Mail-Adresse zeigt die Meldung die Telefonnummer zum Anrufen. Reservierte Plätze zählen überall als belegt: an der Kasse, im Auftrag und im Shop. In der Spalte Belegt steht „+ 1 reserviert“.
3. Sagt die Person zu: [[✓ sagt zu]]. Die Reservierung fällt weg, dann buchen Sie wie gewohnt per Auftrag mit dem Termin oder an der Kasse.
4. Kommt keine Antwort, läuft das Angebot nach 24 Stunden ab. Ist dann noch Platz frei, bekommt automatisch die Nächste mit E-Mail-Adresse das Angebot (geprüft beim Shop-Abgleich alle 15 Minuten, im täglichen Cronjob und beim Öffnen der Planung). Wer nur eine Telefonnummer hat, bleibt für Sie zum Anrufen stehen.

Mit [[✗ entfernen]] nehmen Sie jemanden von der Liste.

## Stornoregeln

Unter [[↩ Stornoregeln]] (in der Planung oder bei den Vorgaben eines Workshops) legen Sie Regeln mit Stufen an, zum Beispiel:

- weniger als **60** Tage vor Beginn → **50 %**
- weniger als **30** Tage vor Beginn → **100 %**

Davor ist die Abmeldung kostenlos. Näher am Termin darf die Gebühr nicht kleiner werden. Mit dem **Zusatz** ergänzen Sie einen Satz wie „Statt der angemeldeten Person darf gerne jemand anderer kommen.“

Die Regel wählen Sie bei den **Vorgaben** des Workshops; ein einzelner Termin kann eine andere Regel bekommen. Der Text steht im Online-Shop unter dem Knopf „In den Warenkorb“ und in der Anmeldebestätigung. Gebucht wird beim Abmelden nichts automatisch: Das Geld geben Sie wie gewohnt über Rechnungskorrektur, Auftrag oder Kasse zurück.

## Mails an die Kundinnen

NAHTLOS schickt die Mails an die E-Mail-Adresse der Buchung (Auftrag bzw. Kunde am Bon), eine Mail je Buchung mit allen Plätzen und Namen:

| Mail | Wann |
|---|---|
| **Anmeldung bestätigt** mit Kalenderdatei (workshop.ics) | gleich nach der Buchung: Auftrag, Online-Shop (zusätzlich zur Bestellmail des Shops) und Kasse, wenn ein Kunde mit E-Mail am Bon steht |
| **Umgebucht** mit neuer Kalenderdatei | beim Umbuchen, wenn Sie „Mail schicken“ wählen |
| **Erinnerung** | so viele Tage vor dem Termin, wie am Workshop eingestellt (Standard 2). Wer erst in dieser Zeit gebucht hat, bekommt keine extra Erinnerung. |
| **Termin abgesagt** mit Grund | beim Absagen, wenn Sie „Mail schicken“ wählen |

Fehlen noch Namen („Name folgt“), bittet die Mail darum, sie nachzureichen. Laufkunden an der Kasse bekommen keine Mail. Die Erinnerungen verschickt der tägliche Cronjob `cron/workshops.php`; er holt auch Bestätigungen nach, die wegen einer Mail-Störung nicht rausgingen.

## Kursorte

Über [[Kursorte]] in der Planung legen Sie die Orte an, an denen Kurse stattfinden: Ihr Geschäft, Veranstaltungen, ein Seminarraum. Der **Standard-Ort** wird bei neuen Workshops vorgeschlagen. Orte, die schon verwendet werden, können Sie nicht löschen, nur auf „inaktiv“ setzen.

## Datenschutz

Teilnehmernamen werden verschlüsselt gespeichert und **12 Monate nach dem Termin automatisch gelöscht**. Anmeldung, Beleg und Zählung bleiben erhalten. Die ausgedruckte Teilnehmerliste enthält Namen: nach dem Kurs vernichten.

Name, E-Mail und Telefon auf der **Warteliste** löscht der tägliche Cronjob **30 Tage nach dem Termin** bzw. 30 Tage nachdem der Eintrag erledigt ist (zugesagt, entfernt, abgelaufen). Im Shop liegen die Einträge nur bis zum nächsten Abgleich.

!!! achtung "Datenschutzerklärung im Shop"
    Ergänzen Sie in der Datenschutzerklärung jedes Shops mit Workshops einen Absatz zur Warteliste: Zweck (Benachrichtigung bei freiem Platz), Daten (Name, E-Mail, Anzahl), Rechtsgrundlage Einwilligung, Löschung spätestens 30 Tage nach dem Termin.
