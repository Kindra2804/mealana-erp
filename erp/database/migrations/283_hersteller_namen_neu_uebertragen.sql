-- Migration 283: Hersteller einmal neu an alle Shops übertragen – Jacky 2026-12-11
--
-- Bis 1.0.47 hat der Shop-Abgleich bei einem schon vorhandenen Hersteller-Filter-Term (pa_hersteller) nur die
-- Beschreibung aktualisiert, nicht den Namen. Umbenennungen im ERP (z. B. „SCHEEPJES“ → „Scheepjes“) kamen darum
-- nicht im Shop-Filter und im Menü „Marken“ an, wurden aber trotzdem als übertragen markiert.
-- synced_at = NULL macht jeden Hersteller beim nächsten Abgleich fällig (findFaelligeHersteller); ab 1.0.48 geht
-- der Name mit. Wiederholbar und harmlos: schlimmstenfalls wird ein Hersteller einmal mehr übertragen.

UPDATE hersteller_shops
   SET synced_at = NULL
 WHERE externe_term_id IS NOT NULL;
