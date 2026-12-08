-- Migration 279: Workshops Schritt 3c – Warteliste (Babsi/Jacky 2026-12-07/08)
--
-- Eintragen: im Shop bei ausgebuchtem Termin (Formular, Connector 1.13.0, Abholen im Shop-Sync)
-- oder von Hand in der Planung (Telefon, Laden).
-- „Platz anbieten“ (von Hand, immer die Erste in der Reihe): Mail an sie, Platz 24 h reserviert –
-- reservierte Plätze zählen in Kasse, Auftrag und Shop als belegt. Sagt sie zu, trägt Babsi sie ein
-- (Auftrag/Kasse), die Reservierung fällt weg. Ohne Antwort läuft das Angebot ab und die Nächste
-- bekommt es automatisch (Shop-Sync alle 15 min, sonst täglicher Cron / Aufruf der Planung).
-- Datenschutz: Name/Kontakt werden 30 Tage nach dem Termin bzw. nach Erledigung gelöscht.

CREATE TABLE workshop_warteliste (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    termin_id     INT UNSIGNED NOT NULL,
    name          BLOB NULL COMMENT 'verschlüsselt',
    email_enc     BLOB NULL COMMENT 'verschlüsselt',
    email_hash    CHAR(64) NULL COMMENT 'HMAC – doppelte Einträge erkennen',
    telefon_enc   BLOB NULL COMMENT 'verschlüsselt (Einträge von Hand)',
    anzahl        TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'gewünschte Plätze',
    quelle        ENUM('shop','manuell') NOT NULL,
    shop_id       INT UNSIGNED NULL,
    shop_eintrag_id BIGINT UNSIGNED NULL COMMENT 'ID im Shop (gegen Doppelte beim Abholen)',
    zustimmung    VARCHAR(500) NULL COMMENT 'Text des Häkchens im Shop',
    notiz         VARCHAR(500) NULL,
    status        ENUM('wartet','angeboten','zugesagt','abgelaufen','entfernt') NOT NULL DEFAULT 'wartet',
    angeboten_am  DATETIME NULL,
    angebot_bis   DATETIME NULL COMMENT 'bis dahin sind die Plätze reserviert',
    erledigt_am   DATETIME NULL,
    daten_geloescht_am DATETIME NULL,
    erstellt_von  INT UNSIGNED NULL,
    erstellt_am   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_wswl_shop (shop_id, shop_eintrag_id),
    KEY idx_wswl_termin (termin_id, status),
    CONSTRAINT fk_wswl_termin FOREIGN KEY (termin_id) REFERENCES workshop_termine (id) ON DELETE CASCADE,
    CONSTRAINT fk_wswl_shop   FOREIGN KEY (shop_id) REFERENCES shops (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
