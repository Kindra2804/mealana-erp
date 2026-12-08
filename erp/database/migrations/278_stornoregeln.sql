-- Migration 278: Stornoregeln (Workshops Schritt 3b, Babsi 2026-12-07)
--
-- Benannte, wiederverwendbare Regeln (auch für spätere Veranstaltungen, darum ohne „workshop_“-Präfix):
-- je Stufe „weniger als X Tage vor Beginn → Y % des Preises“. Die engste passende Stufe gilt,
-- außerhalb aller Stufen ist die Abmeldung kostenlos.
-- Am Workshop als Vorgabe, je Termin änderbar. Beim Abmelden schlägt NAHTLOS die Gebühr vor,
-- Babsi kann sie ändern (Kulanz) – Vorschlag, Gebühr und Grund werden am Platz gespeichert.
-- Gebucht wird nichts automatisch (USt-Frage Stornogebühr klärt die Steuerberatung).

CREATE TABLE stornoregeln (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(100) NOT NULL,
    hinweis     VARCHAR(500) NULL COMMENT 'Zusatz für Mail + Shop, z. B. „Eine Ersatzperson darf gerne kommen.“',
    aktiv       TINYINT(1)   NOT NULL DEFAULT 1,
    erstellt_am TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE stornoregel_stufen (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    regel_id         INT UNSIGNED NOT NULL,
    weniger_als_tage SMALLINT UNSIGNED NOT NULL COMMENT 'gilt, wenn weniger als so viele Tage bis Beginn sind',
    prozent          DECIMAL(5,2) NOT NULL COMMENT 'Gebühr in % des Preises',
    PRIMARY KEY (id),
    UNIQUE KEY uq_stornostufe (regel_id, weniger_als_tage),
    CONSTRAINT fk_stornostufe_regel FOREIGN KEY (regel_id) REFERENCES stornoregeln (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE workshop_vorgaben
    ADD COLUMN stornoregel_id INT UNSIGNED NULL COMMENT 'Vorgabe für neue Termine, NULL = keine Regel' AFTER erinnerung_tage,
    ADD CONSTRAINT fk_wsvorg_storno FOREIGN KEY (stornoregel_id) REFERENCES stornoregeln (id) ON DELETE SET NULL;

ALTER TABLE workshop_termine
    ADD COLUMN stornoregel_id INT UNSIGNED NULL COMMENT 'NULL = wie am Workshop' AFTER hinweis,
    ADD CONSTRAINT fk_wstermin_storno FOREIGN KEY (stornoregel_id) REFERENCES stornoregeln (id) ON DELETE SET NULL;

ALTER TABLE workshop_teilnehmer
    ADD COLUMN storno_gebuehr_vorschlag DECIMAL(10,2) NULL COMMENT 'laut Stornoregel beim Abmelden' AFTER storno_art,
    ADD COLUMN storno_gebuehr           DECIMAL(10,2) NULL COMMENT 'tatsächlich verlangt (brutto)' AFTER storno_gebuehr_vorschlag,
    ADD COLUMN storno_kulanz_grund      VARCHAR(500)  NULL COMMENT 'Grund, wenn vom Vorschlag abgewichen' AFTER storno_gebuehr;

-- Startwert nach Babsis Beispiel; am Workshop wird sie erst gewählt, wenn man sie einstellt
INSERT INTO stornoregeln (name, hinweis) VALUES ('Workshops Standard', 'Statt der angemeldeten Person darf gerne jemand anderer kommen.');
INSERT INTO stornoregel_stufen (regel_id, weniger_als_tage, prozent)
SELECT id, 60, 50 FROM stornoregeln WHERE name = 'Workshops Standard'
UNION ALL
SELECT id, 30, 100 FROM stornoregeln WHERE name = 'Workshops Standard';

