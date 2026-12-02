-- Migration 270: Hersteller-Beschreibung in den Shops leeren (Jacky 2026-12-02)
-- Der GPSR-Text stand bisher zusätzlich in der Beschreibung des Hersteller-Attributs und des Woo-Herstellers
-- und füllte auf der Hersteller-Archivseite den halben Bildschirm. Die GPSR-Angaben bleiben in den Adressfeldern
-- des Woo-Herstellers (Produktsicherheit). ShopSyncService sendet die Beschreibung jetzt leer –
-- hier werden alle Hersteller einmal zum Neu-Abgleich markiert, damit die alten Texte verschwinden.

UPDATE hersteller_shops SET synced_at = NULL;
