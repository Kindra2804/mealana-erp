-- Migration 285: Kundenanzeige-Zustand „abfrage“ – Jacky 2026-12-17
--
-- Artikelabfrage an der Kasse: Während die Kassierin einen Artikel abfragt (ohne ihn auf den Bon
-- zu legen), zeigt die Kundenanzeige Bild Kind + Vater, Merkmale, Preis und verkaufbare Menge.
-- Den Inhalt baut der Server beim Schreiben (ArtikelAbfrageService::fuerKundenanzeige), die Kasse
-- schickt nur die Artikel-ID.

ALTER TABLE kassen_live_state
    MODIFY COLUMN zustand ENUM('idle','warenkorb','abrechnen','abfrage') NOT NULL DEFAULT 'idle';
