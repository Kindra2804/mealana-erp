# Online-Handbuch (nahtlos.indranet.at/handbuch/)

Ausführliches Handbuch für Anwender, in Sie-Form und mit Screenshots. Seit 1.0.39 das **einzige** Handbuch: Das 📖 im ERP öffnet es (Adresse in `erp/config/bootstrap.php`, `HANDBUCH_URL`), die frühere Bedienungsanleitung (`docs/handbuch/` + `bedienungsanleitung.php`) ist entfernt.

## Aufbau

| Pfad | Inhalt |
|---|---|
| `kapitel/<slug>.md` | Ein Kapitel je Datei (Markdown) |
| `bauen.py` | Baut alles nach `website/handbuch/`. Die Kapitel-Liste `KAPITEL` steht oben in der Datei. |
| `vorlage/` | `seite.html`, `handbuch.css`, `handbuch.js` (Suche ohne Server) |
| `screenshots.js` | Nimmt die Bilder **nur aus der Demo** auf (Garnstube Muster GmbH) |
| `website/handbuch/bilder/` | Die fertigen Screenshots |

## Eigene Schreibweisen im Markdown

- `[[Knopf]]` wird als Knopf dargestellt.
- `![Bildunterschrift](datei.png)` allein in einer Zeile wird zum Screenshot mit Rahmen und Vergrößern. Die Datei muss in `website/handbuch/bilder/` liegen.
- `!!! tipp "Titel"` (auch `info`, `achtung`, `wichtig`) erzeugt einen Hinweiskasten. Der Inhalt wird mit 4 Leerzeichen eingerückt.
- Nummerierte Listen werden als Schritte dargestellt.
- `## Überschriften` landen in der Suche und in „Auf dieser Seite“. Sprungmarke: Kleinbuchstaben, Umlaute als ae/oe/ue, Leerzeichen als `-`, z. B. `#rueckgabe-retoure`.

## Bauen

```powershell
python docs/handbuch-online/bauen.py --entwurf   # mit noindex (Vorschau)
python docs/handbuch-online/bauen.py             # endgültig
```

Fehlt ein Bild, meldet das Skript es. Ein neues Kapitel bekommt einen Eintrag in `KAPITEL` und eine Datei in `kapitel/`. Ohne Datei erscheint es als „in Arbeit“.

## Screenshots neu aufnehmen

1. Demo lokal aktualisieren: `tools/demo/lokal_aktualisieren.ps1 -NurCode`
2. `node docs/handbuch-online/screenshots.js [präfix]`, z. B. `kasse_`, um nur die Kasse aufzunehmen. Mit der Umgebungsvariable `DEMO_URL` geht auch eine andere Demo-Adresse.

**Niemals Screenshots aus der Dev- oder Live-Datenbank:** Dort liegen echte Kunden. Das Skript bricht ab, wenn die Adresse keine Demo ist.

## Hochladen

Inhalt von `website/handbuch/` per SFTP nach `web/nahtlos/handbuch/` (Vorschau: `web/nahtlos/entwurf/handbuch/`). Den Zugang liefert `tools/demo/webspace_aktualisieren.zugang()`.

## Regeln

- Sie-Form, Schritt für Schritt, kurze Sätze.
- MeaLana wird nicht genannt. Beispiele stammen aus der Demo-Firma.
- Neue Funktionen im ERP: das passende Kapitel hier nachziehen, wenn die Funktion für Anwender sichtbar ist.
