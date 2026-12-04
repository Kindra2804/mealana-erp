---
name: feedback-beide-handbuecher
description: Seit 2026-12-03 nur noch EIN Handbuch (Online-Handbuch docs/handbuch-online) – bei neuen Funktionen dort nachziehen
metadata:
  type: feedback
---

Seit 2026-12-03 (Jacky, AUFFAELLIGKEITEN #50, Variante b) gibt es nur noch **ein** Handbuch: das Online-Handbuch `docs/handbuch-online/kapitel/*.md` (bauen: `python docs/handbuch-online/bauen.py`, hochladen: `python tools/handbuch/hochladen.py`; Vorschau jeweils mit `--entwurf`). Seit 2026-12-04 online unter /handbuch/, das 📖 im ERP öffnet es (`HANDBUCH_URL` in `erp/config/bootstrap.php`). `docs/handbuch/` und die alte `bedienungsanleitung.php` sind entfernt (Datei ist nur noch eine 301-Weiterleitung).

**Why:** Zwei Handbücher parallel zu pflegen war Doppelarbeit und das alte war veraltet / nannte MeaLana. „vereinfacht die Wartung“ (Jacky).

**How to apply:** Neue Funktion oder geänderter Ablauf → passendes Kapitel im Online-Handbuch ergänzen (Sie-Form, kein MeaLana/Babsi/MEA-), neu bauen und hochladen. Rollen-Kästen je Kapitel stehen in `bauen.py`. Verwandt: [[project-handbuch-webseite]], [[feedback-demo-nachziehen]].
