-- Migration 277: Workshops Schritt 3a – Terminzusage, Erinnerung, Absage per Mail
--
-- Mails gehen je „Buchung“ (Auftrag oder Bon) an die Kundenadresse, nie an einzelne Teilnehmer
-- (von denen kennen wir nur den Namen). Die Zeitstempel verhindern doppelte Mails, falls der
-- Cron oder ein zweiter Aufruf dieselbe Buchung noch einmal anfasst.

-- 1) Erinnerung je Workshop: so viele Tage vor Beginn (NULL = keine Erinnerung). Standard 2 Tage (Jacky 2026-12-08).
ALTER TABLE workshop_vorgaben
    ADD COLUMN erinnerung_tage TINYINT UNSIGNED NULL DEFAULT 2
        COMMENT 'Erinnerungsmail so viele Tage vor Beginn, NULL = keine' AFTER hinweis_mitbringen;

-- 2) Versand je Platz merken
ALTER TABLE workshop_teilnehmer
    ADD COLUMN zusage_gesendet_am     DATETIME NULL COMMENT 'Terminzusage (mit .ics) verschickt' AFTER anwesend,
    ADD COLUMN erinnerung_gesendet_am DATETIME NULL COMMENT 'Erinnerung vor dem Termin verschickt' AFTER zusage_gesendet_am,
    ADD COLUMN absage_gesendet_am     DATETIME NULL COMMENT 'Mail „Termin abgesagt“ verschickt' AFTER erinnerung_gesendet_am;

-- 3) Bestehende Anmeldungen gelten als bestätigt – sonst bekämen alte Buchungen beim ersten Cron-Lauf eine Zusage
UPDATE workshop_teilnehmer SET zusage_gesendet_am = erstellt_am WHERE zusage_gesendet_am IS NULL;
