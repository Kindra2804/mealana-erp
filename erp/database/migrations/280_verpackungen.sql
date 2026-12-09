-- Migration 280: Verpackungen (Kartons, Kuverts, Sackerl) – Jacky/Babsi 2026-12-09
--
-- Babsi führt in JTL die lagernden Verpackungen als Artikel und erfasst beim Verpacken, welche
-- verwendet wurde → Übersicht zum Nachbestellen + Mengen für die ARA-Meldung.
--
-- - Verpackungen = Artikel vom Typ VERPACKUNG, immer Systemartikel (nicht in der normalen
--   Artikelliste, nie im Shop). Dadurch gehen Wareneingang, Bestellung beim Lieferanten,
--   Meldebestand/Bestellvorschläge, Inventur und Lagerwert ohne Extra-Code.
-- - ARA: Material je Verpackung (artikel.ara_material) + Gewicht je Stück (artikel.gewicht_artikel, kg).
-- - Verbrauch am Packplatz → verpackung_verbrauch (mit Gewicht/Material zum Zeitpunkt, damit die
--   ARA-Zahlen stimmen, auch wenn das Gewicht später korrigiert wird) + normaler Lagerabgang.
--   Verbrauch an der Kasse (Sackerl auf der Schnellwahl) = normale Bon-Position, die Auswertung
--   liest ihn aus den Bons.
-- - Schalter (Einstellungen → Packplatz), alle aus: verpackung_aktiv, verpackung_pflicht, verpackung_kasse.

INSERT INTO artikel_typen (code, name, teilbar, hat_varianten, hat_lagerstand, ist_download, ist_set, ist_gutschein, sortierung, aktiv)
SELECT 'VERPACKUNG', 'Verpackung', 0, 0, 1, 0, 0, 0, 9, 1
WHERE NOT EXISTS (SELECT 1 FROM artikel_typen WHERE code = 'VERPACKUNG');

ALTER TABLE artikel
    ADD COLUMN ara_material VARCHAR(20) NULL DEFAULT NULL
    COMMENT 'Verpackungen: ARA-Materialgruppe (papier, kunststoff, metall, aluminium, holz, glas, verbund, textil, sonstige)';

CREATE TABLE verpackung_verbrauch (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    artikel_id    INT UNSIGNED NOT NULL,
    menge         INT UNSIGNED NOT NULL,
    lager_id      INT UNSIGNED NOT NULL,
    auftrag_id    INT UNSIGNED NULL,
    lieferung_id  INT UNSIGNED NULL COMMENT 'auftrag_lieferungen.id (Versand/Teillieferung)',
    gewicht_kg    DECIMAL(10,4) NULL COMMENT 'Gewicht je Stück zum Zeitpunkt',
    ara_material  VARCHAR(20) NULL COMMENT 'Material zum Zeitpunkt',
    benutzer_id   INT UNSIGNED NULL,
    erstellt_am   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_vv_artikel (artikel_id),
    KEY idx_vv_datum (erstellt_am),
    KEY idx_vv_auftrag (auftrag_id),
    CONSTRAINT fk_vv_artikel FOREIGN KEY (artikel_id) REFERENCES artikel (id),
    CONSTRAINT fk_vv_auftrag FOREIGN KEY (auftrag_id) REFERENCES auftraege (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO system_einstellungen (schluessel, wert) VALUES
    ('verpackung_aktiv', '0'),
    ('verpackung_pflicht', '0'),
    ('verpackung_kasse', '0');
