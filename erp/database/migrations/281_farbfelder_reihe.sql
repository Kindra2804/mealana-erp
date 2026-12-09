-- Migration 281: Farbfelder pro Reihe je Shop (Connector 1.15.0) – Jacky 2026-12-09
--
-- Auf der Produktseite zeigen die Farbfelder das Bild der Variante, als Gitter mit fester Anzahl pro Reihe.
-- Die Fensterhöhe ist im Shop fest (Scrollbalken); mehr pro Reihe = kleinere Felder, mehr Farben im Fenster.
-- Einstellungen → Kanäle; beim Speichern schickt das ERP die Werte an den Connector (POST nahtlos/v1/darstellung).

ALTER TABLE shops
    ADD COLUMN farbfelder_reihe TINYINT UNSIGNED NOT NULL DEFAULT 6
        COMMENT 'Farbfelder pro Reihe am Computer (4–12)',
    ADD COLUMN farbfelder_reihe_handy TINYINT UNSIGNED NOT NULL DEFAULT 4
        COMMENT 'Farbfelder pro Reihe am Handy (3–8)';
