# Artikel

Ein Artikel ist alles, was Sie verkaufen: ein Knäuel Garn, ein Meter Stoff, eine Nadel, ein Buch. Hier pflegen Sie Name, Nummer, Barcode, Preis, Bilder, Farben und Eigenschaften. Kasse, Online-Shop, Packplatz und Einkauf greifen alle auf dieselben Artikeldaten zu – Sie pflegen sie also nur einmal.

## Die Artikelliste

Klicken Sie im Hauptmenü auf **Artikel**. Sie sehen alle aktiven Artikel.

![Die Artikelliste mit aufgeklapptem Garn „Merino Soft“ und seinen Farben](artikel_liste.png)

1. **Suche** – Artikelnummer, Name oder Barcode (EAN) eintippen und [[Enter]] drücken.
2. **Hersteller** – nur Artikel eines Herstellers zeigen.
3. **Status / Qualität** – z. B. nur Auslaufartikel, nur inaktive, oder Prüflisten wie „Keine EAN“, „Keine Bilder“, „Kein Einkaufspreis“. Die Systemartikel „Diverses (Kasse)“ und „Fachmiete“ (Chip **System**) sind ausgeblendet; Sie finden sie hier unter „Systemartikel“ oder über die Suche.
4. **Kanal** – nur Artikel, die in einem bestimmten Online-Shop sind.
5. **Farben aufklappen** – Artikel mit Farben (Varianten) haben vorne ein ▸. Ein Klick zeigt alle Farben mit eigenem Bestand und Preis.
6. **Aktion** – Massenaktionen für alle angehakten Artikel (siehe [Viele Artikel auf einmal ändern](#viele-artikel-auf-einmal-aendern)).
7. **Spalten** – blendet weitere Spalten ein oder aus, z. B. EAN, Einkaufspreis, Lagerplatz.

Links im **Kategoriebaum** zeigt ein Klick nur die Artikel dieser Kategorie. Die Zahl dahinter ist die Anzahl der Artikel.

### Was die Zeichen in der Liste bedeuten

| Zeichen | Bedeutung |
|---|---|
| **S1**, **S2**, **S3** (farbig) | in diesem Online-Shop aktiv (die Legende steht links unten) |
| **Üv** | Überverkauf erlaubt: darf auch ohne Bestand verkauft werden |
| **Auslauf** (orange) | wird nicht mehr nachbestellt |
| **Kein Kat.** | hat noch keine Kategorie |
| Bestand **rot** | kein Bestand mehr |
| „12 Var.“ hinter dem Namen | der Artikel hat 12 Farben/Größen |

!!! tipp "Prüflisten nutzen"
    Unter **Status / Qualität** finden Sie Listen, die beim Aufräumen helfen: Artikel ohne Barcode, mit doppeltem Barcode, ohne Bild, ohne Hersteller, ohne Einkaufspreis oder ohne Kategorie. Arbeiten Sie diese Listen regelmäßig ab.

## Einen neuen Artikel anlegen

1. Klicken Sie links auf **Neu erstellen** (oder oben auf [[+ Neu]]).
2. Füllen Sie die Felder aus. Pflichtfelder haben ein Sternchen (*).
3. Klicken Sie oben auf [[Speichern]].

![Das Formular für einen neuen Artikel](artikel_neu.png)

| Feld | Was hinein gehört |
|---|---|
| **Artikelname** * | So erscheint der Artikel auf Bon, Rechnung und im Shop, z. B. „Merino Soft“. |
| **Artikelnummer** | Leer lassen – dann vergibt NAHTLOS eine Nummer. Oder eine eigene eintragen. Jede Nummer gibt es nur einmal. |
| **EAN / GTIN13** | Die Zahl unter dem Barcode. Unbedingt eintragen, wenn es einen gibt: Damit erkennen Kasse und Packplatz den Artikel beim Scannen. |
| **Hersteller** | Aus der Liste wählen. Fehlt er, legen Sie ihn mit [[+]] daneben an. |
| **Artikeltyp** * | Garn, Meterware, Nadel, Buch, Standard … Davon hängt ab, welche Felder es gibt (z. B. Grundpreis bei Garn). |
| **Steuerklasse** * | Meist 20 %. Bücher haben 10 %. |
| **Artikelgruppe** * | Für die Buchhaltung: auf welches Erlöskonto der Verkauf gebucht wird (z. B. „4010 – Garne“). |
| **Einheit** | Stück, Knäuel, Meter … |
| **Zustand** | Neu, oder z. B. B-Ware. |
| **Kategorie** | Über [[Wählen]] eine oder mehrere Kategorien anhaken. |
| **Brutto-VK** * | Der Verkaufspreis mit Steuer. Der Netto-Preis rechnet sich selbst aus. |

Weiter unten gibt es noch Felder für Inhalt und Gewicht (z. B. 50 g, daraus rechnet NAHTLOS den Grundpreis je kg), Beschreibungen für den Shop und Maße für den Versand.

!!! wichtig "Ohne Barcode kein Scannen"
    Hat ein Artikel keine EAN, findet ihn der Scanner nicht. An der Kasse müssen Sie ihn dann suchen, am Packplatz die Nummer abtippen. Tragen Sie die EAN gleich beim Anlegen ein.

## Einen Artikel öffnen und ändern

Klicken Sie in der Liste auf die unterstrichene Artikelnummer. Die Artikelseite hat oben einen Kopf mit Bild, Nummer, Preis und Bestand, darunter Reiter.

![Die Artikelseite, Reiter Stammdaten](artikel_stammdaten.png)

1. [[Speichern]] – speichert alle Änderungen auf dieser Seite. Daneben [[Abbrechen]], [[Deaktivieren]] und ganz rechts [[Löschen]].
2. [[Im Shop ▼]] – in welchen Online-Shops der Artikel zu sehen ist (siehe [Online-Shops](shop.html#artikel-in-den-shop-bringen)).
3. **Reiter** – Stammdaten, Varianten, Preise, Lager, Bilder, Merkmale, Lieferanten, SEO.
4. **Einstellungen** – kleine Schalter:
    - **Aktiv** – wird verkauft und angezeigt.
    - **Überverkauf erlaubt** – darf auch bei Bestand 0 verkauft werden (z. B. Ware, die Sie jederzeit nachbestellen).
    - **Auslaufartikel** – wird nicht mehr nachbestellt. Ist der Bestand weg, schaltet sich der Artikel von selbst ab.
    - **Hervorheben** – im Shop als „Featured“ markiert.
    - **Chargenpflicht** – beim Wareneingang muss die Charge (Färbepartie) angegeben werden. Bei Garn wichtig, damit Kunden gleichfarbige Knäuel bekommen.
5. **Kategorie** – mit [[Ändern]] zuordnen. Die kleinen Kästchen S1/S2 darunter zeigen die Shops.
6. **Lieferzeit** – was Kunden als voraussichtliche Lieferzeit sehen, im Shop und auf Auftragsbestätigung und Belegen. Lagernde Artikel zeigen die Lieferzeit für Lagerware (z. B. „2–4 Werktage“). Ist ein Artikel nicht lagernd, aber Überverkauf erlaubt, gilt:
    - **berechnet** (Standard) – Lieferzeit beim Standard-Lieferanten (Reiter Lieferanten, sonst beim Lieferanten selbst) plus Bearbeitungszeit des Shops,
    - **Standard** – immer die Standard-Lieferzeit des Shops (z. B. 14 Werktage, etwa für Anfertigung),
    - **manuell** – eine Zahl (Werktage) oder ein Text wie „ab KW 38“.

    Darunter steht, was gerade herauskommt und woher. Die Einstellung gilt beim Vater-Artikel für alle Farben. Die Werte für Lagerware, Bearbeitung und Standard stellen Sie je Shop unter [Einstellungen → Kanäle](einstellungen.html#kanaele-online-shops) ein.

Die anderen Reiter:

| Reiter | Inhalt | Mehr dazu |
|---|---|---|
| **Varianten** | Farben/Größen eines Artikels | [unten](#farben-und-groessen-varianten) |
| **Preise** | Verkaufspreis, Sale-Preis, Aktionen, Händlerpreise | [Preise & Aktionen](preise.html) |
| **Lager** | Bestand je Lager und Charge, Lagerplatz, Bewegungen | [Lager](lager.html#bestand-eines-artikels) |
| **Bilder** | Fotos für Shop und Belege | [unten](#bilder) |
| **Merkmale** | Eigenschaften wie Zusammensetzung, Nadelstärke, Pflege | [unten](#merkmale) |
| **Lieferanten** | wer liefert, zu welchem Einkaufspreis, mit welcher Bestellnummer | [Einkauf](einkauf.html#lieferanten) |
| **SEO** | Titel und Beschreibung für Google | – |

## Farben und Größen (Varianten)

Viele Artikel gibt es in mehreren Farben oder Größen. In NAHTLOS ist das ein **Vater-Artikel** (z. B. „Merino Soft“) mit **Kind-Artikeln** – je einer pro Farbe (z. B. „Merino Soft 04 Rost“). Jedes Kind hat eigene Nummer, eigenen Barcode, eigenen Bestand und eigenen Preis. Gemeinsames wie Hersteller, Beschreibung, Kategorien und Merkmale pflegen Sie einmal beim Vater – es geht automatisch an alle Farben.

![Reiter Varianten: oben die Achse „Farbe“ mit allen Werten, darunter der Generator](artikel_varianten.png)

### Farben anlegen

1. Öffnen Sie den Vater-Artikel und den Reiter **Varianten**.
2. Klicken Sie bei **Achsen** auf [[Achsen bearbeiten]]. Eine Achse ist z. B. „Farbe“ oder „Größe“.
3. Tragen Sie die Werte ein, z. B. „01 Wollweiß“, „02 Sand“. Speichern.
4. Darunter im **VarKombi-Generator** sehen Sie, welche Farben neu angelegt werden. Sie können gleich die Barcodes eintragen.
5. Klicken Sie auf [[▶ Ausgewählte generieren]].

Die neuen Farben bekommen Nummer und Namen automatisch (z. B. GS-1101-04 „Merino Soft 04 Rost“) und übernehmen Preis, Kategorien und Merkmale vom Vater.

Mit [[Kinder-Liste ▶]] sehen Sie alle Farben in einer Tabelle mit Bestand. Ein Klick öffnet die einzelne Farbe. Von dort führt [[← Zum Vater-Artikel]] zurück.

!!! info "Der Vater hatte schon Bestand?"
    Bekommt ein Artikel nachträglich Farben, fragt NAHTLOS, welche Farbe den bisherigen Bestand übernimmt. So geht nichts verloren.

### Weitere Werkzeuge für Varianten

Diese finden Sie in der Artikelliste unter **Aktion**:

- **🧬 Varianten-Muster übernehmen** – überträgt die Farben/Ausführungen eines Musterartikels auf viele gleich aufgebaute Artikel. Es wird nur ergänzt, nie gelöscht.
- **🔗 An Vater hängen** – hängt einen einzeln angelegten Artikel als Farbe an seinen Vater. Bestand, Barcode und Verkäufe bleiben erhalten.
- **Artikel kopieren** (Knopf [[Kopieren]] oben) – kopiert einen Artikel samt Preisen, Kategorien und auf Wunsch allen Farben.

## Bilder

1. Öffnen Sie den Reiter **Bilder**.
2. Ziehen Sie ein oder mehrere Fotos in das blaue Feld – oder klicken Sie hinein und wählen Sie die Dateien aus.
3. Das erste Bild ist das **Hauptbild** (Stern). Ein anderes Bild machen Sie mit ☆ zum Hauptbild.
4. Die Reihenfolge ändern Sie mit den Pfeilen.
5. Das Feld unter dem Bild ist die **Bildbeschreibung** für Google und Menschen mit Sehbehinderung. Leer lassen ist in Ordnung – dann nimmt NAHTLOS den Artikelnamen.

![Reiter Bilder mit Hauptbild](artikel_bilder.png)

Große Fotos verkleinert NAHTLOS selbst. Erlaubt sind JPG, PNG und WEBP bis 10 MB. Eine Farbe ohne eigenes Bild zeigt das Bild des Vaters.

## Merkmale

Merkmale sind Eigenschaften wie Wollqualität, Zusammensetzung, Lauflänge, Nadelstärke, Maschenprobe oder Pflegehinweise. Sie erscheinen auf den Preisschildern und im Online-Shop als Filter („Nadelstärke 3,5 mm“).

1. Öffnen Sie den Reiter **Merkmale** – am besten beim Vater-Artikel, dann gilt es für alle Farben.
2. Klicken Sie beim gewünschten Merkmal auf [[Wählen]].
3. Haken Sie die passenden Werte an. Gibt es den Wert noch nicht, tippen Sie ihn oben ins Suchfeld und legen ihn neu an.
4. [[Übernehmen]], dann [[Speichern]].

![Auswahlfenster für ein Merkmal](artikel_merkmal_waehlen.png)

Einige Merkmale füllt NAHTLOS selbst: „Lauflänge je 100 g“ aus Gewicht und Länge, „Maschenprobe/10 cm“ aus der Maschenprobe und die **Farbfamilie** (blau, grün, bunt …) aus dem Farbnamen jeder Farbe.

!!! tipp "Viele Artikel auf einmal"
    Pflegesymbole oder eine Wollqualität für 30 Garne? Artikel in der Liste anhaken → **Aktion** → „Merkmal setzen“. Sie können Werte hinzufügen, ersetzen oder entfernen.

## Kategorien

Kategorien ordnen Ihr Sortiment – im Programm (Baum links) und im Online-Shop (Menü). Ein Artikel darf in mehreren Kategorien stehen.

- **Zuordnen:** Artikel öffnen → bei Kategorie [[Ändern]] → anhaken → übernehmen.
- **Für viele Artikel:** in der Liste anhaken → Aktion „Kategorie zuweisen“.
- **Kategorien verwalten** (anlegen, umbenennen, verschieben): links unter **Stammdaten → Kategorien**.

## Viele Artikel auf einmal ändern

1. Haken Sie in der Liste die Artikel an. Ein angehakter Vater nimmt seine Farben mit.
2. Wählen Sie oben rechts unter **Aktion**, was passieren soll.
3. Klicken Sie auf [[Ausführen]].

Wollen Sie alles, was der Filter findet (auch auf den weiteren Seiten): oben links „alle“ anhaken, dann erscheint **„→ alle … Treffer auswählen“**.

| Aktion | Wofür |
|---|---|
| Aktivieren / Deaktivieren | ein- oder ausblenden |
| Auslauf ja/nein | als Auslaufartikel markieren |
| Überverkauf erlauben/verbieten | Verkauf ohne Bestand |
| Kategorie zuweisen/entfernen | Sortiment ordnen |
| Kanal zuweisen | in einen Online-Shop bringen |
| Lagerplatz zuweisen | Regalfach eintragen |
| Merkmal setzen | z. B. Pflegesymbole |
| 💶 Preise ändern | Preiserhöhung, Rabatt (siehe [Preise](preise.html#viele-preise-auf-einmal-aendern)) |
| Preisschilder / Kuvert-Etikett / Kassen-Liste | drucken (siehe [Preise](preise.html#preisschilder-drucken)) |

Bei mehr als 100 Artikeln fragt NAHTLOS vor dem Ausführen noch einmal nach.

## Deaktivieren, Auslauf, Löschen

- **Deaktivieren** blendet einen Artikel aus: nicht mehr an der Kasse, nicht mehr im Shop. Alles, was je mit ihm passiert ist, bleibt erhalten. Wieder sichtbar machen: In der Liste „Auch inaktive“ anhaken, Artikel öffnen, [[Aktivieren]].
- **Auslaufartikel** bleibt so lange im Verkauf, bis der Bestand weg ist, und schaltet sich dann selbst ab. Kommt doch wieder Ware, wird er wieder aktiv.
- **Löschen** entfernt einen Artikel endgültig – aber nur, wenn noch nie etwas mit ihm passiert ist (kein Verkauf, keine Bestellung, kein Bestand). Sonst ist der Knopf blass und nennt den Grund. Dann deaktivieren Sie ihn stattdessen.

## Häufige Fragen

**„Artikelnummer bereits vergeben“ – was nun?**
Jede Nummer gibt es nur einmal. Wählen Sie eine andere oder lassen Sie das Feld leer.

**„EAN schon vorhanden“?**
Der Barcode gehört schon zu einem anderen Artikel. Suchen Sie in der Liste nach der EAN und prüfen Sie, welcher Artikel richtig ist.

**Eine Farbe hat einen falschen Preis.**
Jede Farbe hat ihren eigenen Preis. Öffnen Sie die Farbe und ändern Sie ihn im Reiter **Preise**. Für viele Farben auf einmal: [Preise ändern](preise.html#viele-preise-auf-einmal-aendern).

**Der Vater zeigt „Bestand: 0“, obwohl Ware da ist.**
Der Bestand liegt bei den Farben. In der Liste sehen Sie beim Vater die Summe aller Farben.

**Ich habe etwas am Vater geändert – bekommen das alle Farben?**
Ja, gemeinsame Angaben (Hersteller, Beschreibung, Kategorien, Merkmale, Steuer, Artikelgruppe …) gehen beim Speichern an alle Farben. Nummer, Name, Barcode, Preis und Bestand jeder Farbe bleiben, wie sie sind.
