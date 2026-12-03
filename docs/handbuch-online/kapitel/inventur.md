# Inventur

Bei einer Inventur zählen Sie, was wirklich da ist, und NAHTLOS gleicht den Bestand an. Sie können das ganze Lager zählen – etwa zum Jahresende – oder nur einen Teil: ein Regalfach, eine Kategorie oder einen einzelnen Artikel.

!!! tipp "Nur ein Artikel stimmt nicht?"
    Für einen einzelnen falschen Bestand ist [[± Bestand korrigieren]] am Artikel schneller als eine Inventur (siehe [Lager](lager.html#bestand-korrigieren)).

## Was soll gezählt werden?

| Auswahl | Wofür | Kasse und Wareneingang |
|---|---|---|
| **Ganzes Lager** | Jahresinventur | für dieses Lager **gesperrt**, bis die Inventur fertig ist |
| **Ein Lagerplatz** {{modul:lagerplaetze}} | ein Regalfach nach dem anderen | laufen normal weiter |
| **Eine Kategorie** | z. B. alle Sockengarne | laufen normal weiter |
| **Ein einzelner Artikel** | schnelle Nachzählung | laufen normal weiter |
| **Ein Mietfach** {{modul:partner}} | Ware eines Partners | laufen normal weiter |

!!! achtung "Ganzes Lager sperrt die Kasse"
    Solange eine Inventur über das ganze Ladengeschäft läuft, kann die Kasse dieses Lagers nichts verkaufen. Planen Sie die große Inventur außerhalb der Öffnungszeiten – und schließen oder brechen Sie sie danach ab.

## Eine Inventur starten

1. **Lager → Inventur** → [[+ Neue Inventur starten]].
2. Bei **Was soll gezählt werden?** die Art wählen und darunter das Ziel – z. B. den Artikel suchen und den Treffer anklicken.
3. Bei einem Artikel oder einer Kategorie zusätzlich das **Lager** wählen (oder „Alle Lager“).
4. **Blind zählen** ist angehakt: Die Zählenden sehen den bisherigen Bestand nicht. So wird wirklich gezählt und nicht nur bestätigt.
5. Optional eine Notiz. Dann [[Inventur starten]].

![Eine neue Inventur für einen einzelnen Artikel](inventur_neu.png)

## Die Inventur-Liste

![Laufende und abgebrochene Inventuren](inventur_liste.png)

| Status | Bedeutung |
|---|---|
| **Läuft** | es wird gezählt |
| **Pausiert** | Zwischenstand gespeichert, später fortsetzen |
| **Abgeschlossen** | gebucht |
| **Abgebrochen** | ohne Buchung beendet |

Bei einer laufenden Inventur sehen Sie, wie viel schon gezählt ist (Balken und Prozent). Die Knöpfe: [[Zählen]], [[Prüfen …]] (zum Abschließen) und bei pausierten [[Fortsetzen]].

## Zählen

Klicken Sie bei der Inventur auf [[Zählen]].

![Die Zählliste im Blind-Modus](inventur_zaehlen.png)

1. Je Zeile die gezählte **Ist**-Menge eintragen und 💾 speichern. Die Seite lädt dabei nicht neu.
2. Liegt etwas da, was nicht auf der Liste steht (neue Charge, unerwarteter Fund): oben bei **Artikel erfassen** suchen, Menge eintragen, speichern.
3. Haben Sie sich verzählt, tragen Sie einfach die neue Zahl ein und speichern erneut. Die alte Zahl wird ersetzt, nicht dazugezählt.

!!! wichtig "Weniger gezählt? Notiz schreiben"
    Ist die gezählte Menge kleiner als der Bestand, braucht es eine kurze **Notiz** („Knäuel beschädigt“, „nicht gefunden“). Ohne Notiz lässt sich die Inventur nicht buchen.

**Mehrere Personen zählen gleichzeitig?** Wählen Sie oben bei „Ich zähle gerade an“ Ihr Regal. Zählt jemand anderer schon dort, erscheint ein Hinweis.

**Lagerplatz-Etiketten mit QR-Code:** Scannen Sie den QR-Code am Fach, springt NAHTLOS gleich zur Zählung dieses Fachs.

**Auf Papier zählen:** [[🖨 Druckversion]] druckt die Zählliste – ganz, gefiltert nach Artikel oder als leere Vorlage für ein Fach.

## Prüfen und buchen

Klicken Sie bei der Inventur auf [[Prüfen …]]. Diese Seite bucht noch nichts – sie zeigt nur, was sich ändern würde.

- Die Tabelle **Abweichungen** listet jeden gezählten Artikel, bei dem der Bestand nicht stimmt.
- Artikel, die nicht gezählt wurden, bleiben unverändert.
- Bei Garn zählt die Summe aller Chargen. Haben Sie Chargen anders aufgeteilt, wird nur umverteilt.

Drei Möglichkeiten:

- [[✅ Jetzt buchen & abschließen]] – der Bestand wird korrigiert, die Inventur ist fertig.
- [[⏸ Ohne Buchung pausieren]] – später weiterzählen.
- [[✕ Verwerfen ohne Buchung]] – die Inventur wird abgebrochen, nichts wird gebucht.

Nach dem Buchen steht jede Änderung in den Lagerbewegungen des Artikels (Mehrbestand als „Inventur“, Fehlbestand als „Schwund“). Am Artikel steht das Datum der **letzten Inventur**. Der Lagerwert wird am Anfang und am Ende festgehalten (siehe [Lager](lager.html#lagerwert)).

## Häufige Fragen

**Die Kasse sagt „gesperrt bis zum Abschluss“.**
Es läuft eine Inventur über das ganze Lager. Abschließen, pausieren oder abbrechen – dann geht die Kasse wieder.

**Ich habe ein Fach zum ersten Mal und die Liste ist leer.**
Das ist richtig: Dem Fach ist noch nichts zugeordnet. Erfassen Sie alles oben über **Artikel erfassen**.

**Was mache ich mit einem Artikel, den wir nicht mehr nachbestellen?**
Wer Manager-Rechte hat ({{rolle:Manager+}}), sieht beim Zählen 🏁 neben jeder Zeile. Damit wird der Artikel zum Auslaufartikel.

**Kann ich eine abgebrochene Inventur wieder öffnen?**
Nein, aber Sie starten jederzeit eine neue mit derselben Auswahl.
