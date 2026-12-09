-- Migration 282: Voraussichtliche Lieferzeit wie in JTL – Jacky 2026-12-09
--
-- Anzeige im Shop (Germanized „Lieferzeit“: Produktseite, Warenkorb, Kasse, Mails) und auf ERP-Belegen:
--   lagernd                         → shops.lieferzeit_lager_text („2–4 Werktage“)
--   nicht lagernd, Überverkauf      → je nach artikel.lieferzeit_modus (am Vater, gilt für alle Kinder):
--       berechnet: Lieferzeit des Standard-Lieferanten (Artikel → Lieferanten, sonst Lieferant) + Bearbeitungszeit
--                  des Kanals; ohne Lieferanten-Lieferzeit → Ersatz-Lieferzeit
--       standard:  Ersatz-Lieferzeit des Kanals (14 Werktage)
--       manuell:   artikel.lieferzeit_text (Zahl = Werktage, sonst Text wie eingegeben)
--   nicht lagernd ohne Überverkauf  → keine Lieferzeit (ausverkauft)
-- Alles in Werktagen. Einstellungen je Kanal (Einstellungen → Kanäle).

ALTER TABLE shops
    ADD COLUMN lieferzeit_lager_text VARCHAR(50) NOT NULL DEFAULT '2–4 Werktage'
        COMMENT 'Lieferzeit bei lagernder Ware',
    ADD COLUMN bearbeitungszeit_tage TINYINT UNSIGNED NOT NULL DEFAULT 4
        COMMENT 'Werktage, die zur Lieferanten-Lieferzeit dazukommen',
    ADD COLUMN ersatz_lieferzeit_tage SMALLINT UNSIGNED NOT NULL DEFAULT 14
        COMMENT 'Werktage, wenn beim Lieferanten nichts eingetragen ist (oder Artikel auf „Standard“)';

ALTER TABLE artikel
    ADD COLUMN lieferzeit_modus VARCHAR(10) NOT NULL DEFAULT 'berechnet'
        COMMENT 'berechnet | standard | manuell (dann lieferzeit_text); bei Kindern zählt der Vater'
        AFTER lieferzeit_text;

-- Bisher von Hand eingetragene Lieferzeit-Texte bleiben gültig → „manuell“
UPDATE artikel SET lieferzeit_modus = 'manuell' WHERE lieferzeit_text IS NOT NULL AND TRIM(lieferzeit_text) <> '';
