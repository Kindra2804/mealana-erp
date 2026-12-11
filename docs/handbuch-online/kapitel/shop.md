# Online-Shops

NAHTLOS ist mit Ihren WooCommerce-Shops verbunden. Sie pflegen Artikel, Preise und Bestand **nur in NAHTLOS** – der Shop bekommt alles von selbst. Bestellungen aus dem Shop kommen als Aufträge zurück. Auch Startseiten-Bilder, Kacheln, das Hauptmenü und den Newsletter machen Sie hier.

!!! info "Wie oft wird abgeglichen?"
    NAHTLOS gleicht etwa **alle 15 Minuten** mit jedem Shop ab: Neue und geänderte Artikel, Preise und Bestände gehen hinaus, neue Bestellungen kommen herein. Eine Änderung ist also nicht sofort im Shop, aber bald.

## Artikel in den Shop bringen

Jeder Shop ist in NAHTLOS ein **Kanal** mit eigener Farbe und Kurzzeichen (z. B. S1, S2, S3).

### Einen Artikel

1. Artikel öffnen.
2. Oben auf **Im Shop ▾**.
3. Beim gewünschten Shop auf **AN** stellen.

![Das Menü „Im Shop“ mit AN/AUS je Kanal](shop_kanaele_artikel.png)

Bei Garn mit Farben gilt: Eine Farbe ist nur dann im Shop, wenn auch der Vater-Artikel dort ist. Schalten Sie den Vater an, kommen die Farben mit.

### Viele Artikel

In der **Artikelliste** anhaken → **Aktion** → „Kanal zuweisen“ → Shop wählen → [[Ausführen]]. In der Spalte **Kanäle** sehen Sie danach die Kürzel der Shops.

### Was geht in den Shop?

| Aus NAHTLOS | Im Shop |
|---|---|
| Name, Beschreibung, Bilder (mit Alt-Text) | Produktseite |
| Kategorien | Shop-Kategorien – werden bei Bedarf angelegt |
| Farben und Größen | Auswahl auf der Produktseite |
| Preis, Sale-Preis, Mengen-Aktionen | Preis, durchgestrichener alter Preis, Hinweis „3 für 2“ |
| Bestand | lieferbar bzw. ausverkauft; bei den Farben: ausverkauft = blass und durchgestrichen (mit „Benachrichtigen, wenn wieder verfügbar“), nicht lagernd mit Überverkauf = gestrichelter Rahmen und Hinweis „wird nachbestellt“ |
| Lieferzeit | „Lieferzeit: 2–4 Werktage“ bzw. die berechnete Lieferzeit – auf der Produktseite, im Warenkorb und in den Bestellmails |
| Variantenbilder | Bilder statt Farbnamen in der Farbauswahl |
| Merkmale (Zusammensetzung, Nadelstärke, Pflege …) | Filter und Angaben auf der Produktseite |
| Hersteller | Herstellerfilter und Herstellerangaben |
| EAN | für Google Shopping |

Der Shop zeigt als Bestand nur, was **verfügbar** ist: alles in den eigenen Lagern, ohne Messe-Lager und ohne Ware, die schon verkauft, aber noch nicht verschickt ist.

!!! achtung "Nicht im Shop ändern"
    Ändern Sie Artikel, Preise oder Bestände nicht in der Shop-Verwaltung. NAHTLOS überschreibt das beim nächsten Abgleich.

### Bestellungen aus dem Shop

Neue Bestellungen holt NAHTLOS beim Abgleich ab. Sie stehen unter **Verkauf → Aufträge** mit dem Namen des Shops als Kanal. Gibt es die Kundin schon (gleiche E-Mail-Adresse), wird die Bestellung ihr zugeordnet, sonst wird sie neu angelegt. Wie es dann weitergeht, steht im Kapitel [Aufträge](auftraege.html). Wird ein Auftrag bezahlt oder versendet, bekommt auch der Shop den neuen Status.

## Startseite: Bildwechsler und Kacheln

Der große Bildwechsler oben auf der Startseite, die Kacheln darunter und die Banner auf Kategorieseiten werden in NAHTLOS gepflegt – je Shop eigene.

Öffnen: **Artikel → 🖼 Shop-Slider**, oben den Shop wählen.

### Eine Slide anlegen

[[+ Neue Slide]]. Das Fenster zeigt eine Vorschau, die beim Tippen mitläuft.

![Eine neue Slide mit Vorschau](shop_slide.png)

| Feld | Bedeutung |
|---|---|
| **Wo** | Startseite, Kachel (Startseite) oder Kategorieseite |
| **Art** | *Bild + Text*: der Shop legt Text und Knöpfe übers Bild. *Fertiges Bild*: der Text ist schon im Bild |
| **Bild Desktop** | Querformat, ideal 1920 × 700 Pixel. Wichtiges nicht ganz an den Rand |
| **Bild Handy** | optional, quadratisch ca. 1080 × 1080 Pixel |
| **Kleiner Titel / Titel / Text** | der Text auf dem Bild |
| **Knopf 1 / 2** | Beschriftung und Ziel: Kategorie, Artikel, Hersteller oder Adresse |
| **Text-Position, Schrift** | wo der Text steht; dunkle Schrift für helle Bilder, helle für dunkle |
| **Sichtbar** | immer, in einem Zeitraum oder solange eine Preis-Aktion läuft |

**Kacheln** sind die quadratischen Bild-Karten auf der Startseite. Bei *Wo* „Kachel“ wählen. Ohne eigenes Bild nimmt NAHTLOS das Bild der Kategorie.

!!! tipp "Weihnachten schon im November vorbereiten"
    Slides mit Zeitraum erscheinen pünktlich von selbst und verschwinden wieder. Sie können sie also früh anlegen und übertragen.

### In der Liste

- ● sichtbar · ◷ geplant · abgelaufen · ○ aus
- Reihenfolge: am Griff ≡ ziehen.
- **Kopieren** – auch in einen anderen Shop. Die Kopie ist zuerst ausgeschaltet.

### An den Shop übertragen

Änderungen gehen erst mit [[An Shop übertragen]] online. Bis dahin steht oben „Änderungen noch nicht übertragen“. Fehlt etwas im Shop (z. B. eine Kategorie), steht danach ein Hinweis, und diese Slide bzw. dieser Knopf wird weggelassen.

## Das Hauptmenü des Shops

**Artikel → 🧭 Shop-Menü**. Hier bauen Sie das Menü oben im Shop (und am Handy). Fußzeilen-Menüs wie „Rechtliches“ bleiben in der Shop-Verwaltung.

![Das Shop-Menü, noch leer](shop_menue.png)

1. Bei einem leeren Menü: [[Aus Kategoriebaum vorschlagen]]. Das legt die Hauptkategorien an.
2. Mit [[+ Menüpunkt]] ergänzen. Ein Menüpunkt zeigt auf:
    - eine **Kategorie** – auf Wunsch kommen ihre Unterkategorien automatisch dazu,
    - **alle Hersteller** – der Shop listet sie selbst auf,
    - einen **Hersteller** oder **Artikel**,
    - eine **Adresse**, z. B. „Über uns“.
3. Höchstens drei Ebenen. Reihenfolge am Griff ≡ ziehen.
4. [[An Shop übertragen]].

**Nur zeigen, wenn Artikel drin sind:** z. B. „Sale“ erscheint nur, solange es Sale-Artikel gibt. Artikel in Unterkategorien zählen mit (ab Connector 1.15.2).

**Großes Aufklappfeld (Mega-Menü):** Bei einem Hauptpunkt anhaken. Er klappt dann über die ganze Menüzeile auf: Seine Unterpunkte werden zu Spalten-Überschriften, deren Unterpunkte stehen als Liste darunter. Lange Listen zeigen die ersten 10 Einträge und [[Alle anzeigen →]]. Gut für Hauptpunkte mit Gruppen wie „Wolle & Garne“ → „nach Stärke“, „nach Material“. Braucht im Shop den NAHTLOS Connector ab Version 1.15.2.

## Newsletter

### Empfänger

**Kunden → 📧 Newsletter**, oben den Shop wählen.

![Die Empfängerliste mit Status](shop_empfaenger.png)

| Status | Bedeutung |
|---|---|
| **bestätigt** | bekommt den Newsletter |
| **wartet auf Bestätigung** | hat sich angemeldet, aber den Link in der Bestätigungs-Mail noch nicht geklickt |
| **abgemeldet** | bekommt nie wieder einen Newsletter |

- Anmeldungen kommen aus dem Formular im Shop. Danach geht eine **Bestätigungs-Mail** hinaus. Erst wer darin klickt, ist bestätigt (Double-Opt-in).
- **Von Hand eintragen** (z. B. Kundin im Geschäft): **➕ Empfänger eintragen** aufklappen, E-Mail, Vorname und wie zugestimmt wurde. Die Bestätigungs-Mail geht sofort hinaus.
- **Abmelden von Hand**, wenn jemand anruft: beim Empfänger [[Abmelden]].
- Bei jedem Empfänger steht der **Nachweis**: wann angemeldet, bestätigt oder abgemeldet.

### Einen Newsletter schreiben

**Kunden → ✉️ Newsletter verfassen**.

![Einen neuen Newsletter anlegen](shop_newsletter.png)

1. Shop wählen (dahinter steht die Zahl der bestätigten Empfänger), einen internen Namen eingeben → [[➕ Neuer Newsletter]].
2. **Betreff** und **Vorschautext** eintragen. Der Vorschautext steht im Postfach neben dem Betreff.
3. Bausteine hinzufügen: 🖼 Kopfbild, 📝 Text, 🏞 Bild, 🧶 Artikel, 🔘 Knopf, 🎁 Aktion/Gutschein, ➖ Trenner. Mit ↑ ↓ verschieben.
4. Bei **Artikel**: suchen und anklicken. Bild, aktueller Preis und Link kommen von selbst.
5. Im Text wird `{vorname}` zum Vornamen der Empfängerin. `**fett**` schreibt fett.
6. [[💾 Speichern + Vorschau]] zeigt rechts die fertige Mail.
7. [[✉ Testmail]] an sich selbst schicken und im Postfach ansehen.

### Verschicken

[[🚀 Versand starten]] geht erst nach einer Testmail. Danach lässt sich der Newsletter nicht mehr ändern, nur noch kopieren.

- Die Mails gehen **nach und nach** hinaus – höchstens 100 pro Stunde je Postfach. Bei 1.000 Empfängern dauert es also etwa 10 Stunden.
- Oben sehen Sie den Fortschritt, Fehler und die Klicks je Link (nur die Summe, nicht wer geklickt hat).
- [[⏸ Anhalten]] und [[▶ Fortsetzen]] jederzeit.
- Jede Mail hat einen Abmeldelink.

!!! tipp "Vorlage für den nächsten Monat"
    In der Liste der Newsletter mit **Kopieren** einen alten Newsletter als Vorlage nehmen.

## Shops einrichten

Die Verbindung zu den Shops steht unter **Einstellungen → Kanäle**: Adresse des Shops, Zugangsschlüssel, Kürzel für die Belegnummern, Hausfarbe und Website. Das richtet meist die Person ein, die NAHTLOS betreut. Ob alles stimmt, zeigt der Knopf [[Verbindung testen]] beim jeweiligen Shop.

![Einstellungen der Kanäle](shop_einstellungen.png)

## Häufige Fragen

**Ein Artikel ist nicht im Shop.**
Ist der Kanal beim Artikel AN? Ist der Artikel aktiv? Bei einer Farbe: Ist auch der Vater im Shop? Dann bis zu 15 Minuten warten.

**Im Shop steht „ausverkauft“, aber im Geschäft liegt Ware.**
Liegt sie im Messe-Lager oder ist sie für einen Auftrag reserviert? Siehe [Lager](lager.html).

**Eine Slide erscheint nicht.**
Wurde übertragen? Ist sie eingeschaltet und im Zeitraum? Gibt es das Ziel (Kategorie) im Shop schon?

**Eine Bestellung aus dem Shop fehlt in den Aufträgen.**
Bis zu 15 Minuten warten. Fehlt sie dann noch, wenden Sie sich an die Person, die NAHTLOS betreut.
