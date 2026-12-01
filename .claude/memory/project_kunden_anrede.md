---
name: project_kunden_anrede
description: Kunden werden mit „du“ angesprochen (Babsi 2026-12-01, Handarbeitsbranche) – einstellbar du/Sie seit 1.0.32 (Migr. 268, Anrede::t / Twig a())
metadata:
  type: project
---

Babsi 2026-12-01: In der Handarbeitsbranche ist „du“ üblich → alle Kundentexte auf „du“, aber einstellbar (für Weitergabe an andere Kunden).

Gebaut 2026-12-01 (Commit 24a4abf, Paket 1.0.32): Einstellungen → System → Kundenansprache (`system_einstellungen.kunden_anrede` du|sie, Migr. 268: MEALANA → du, sonst sie). PHP `Anrede::t('du-Text','Sie-Text')` (src/core/Anrede.php), Twig `{{ a('…','…') }}` + `du` in Mailer und PdfGenerator, Mail-Anrede-Baustein `mails/_anrede.html.twig` („Hallo Vorname,“ – Mailer leitet Vorname aus kunde_name/nachname ab). Grußformel du = „Liebe Grüße“.
Umgestellt: alle Kundenmails + Betreffzeilen, PDF AB/Rechnung/Korrektur/Mahnung, Kassenbon, Kundenanzeige, Shop-Statusnotizen. Neutral formuliert: Offline-Kasse-Bon, Belegseite (beleg-portal, muss extra hochgeladen werden).
Bleiben „Sie“: Lieferanten-Bestellung, Partner, Händler, Passwort-Mail an Mitarbeiter, Rechtstexte (Datenschutzerklärungen der Shops).

**How to apply:** Neue Kundentexte IMMER über Anrede::t / a() schreiben, nie festes „Sie“ oder „du“. Shop-Texte im Connector sind fest „du“.
