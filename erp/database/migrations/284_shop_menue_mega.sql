-- Migration 284: Mega-Menü je Hauptpunkt – Jacky 2026-12-11
--
-- „Großes Aufklappfeld“: Der Hauptpunkt klappt über die ganze Menüzeile auf, seine Unterpunkte werden zu
-- Spaltenüberschriften, deren Unterpunkte zu Listen darunter (max. 10, dann „Alle anzeigen →“). Braucht NAHTLOS
-- Connector ab 1.15.2. Eigenes Feld, weil `spalten` bei allen Punkten außer „Alle Hersteller“ immer 1 ist.
-- Standard aus: bestehende Menüs bleiben unverändert.

ALTER TABLE shop_menue_punkte
    ADD COLUMN IF NOT EXISTS mega TINYINT(1) NOT NULL DEFAULT 0 AFTER spalten;
