-- Migration 276: Modul „Workshops & Kurse“ (Schritt 1: Termine, Plätze, Teilnehmer)
--
-- Aufbau: Workshop = Vater-Artikel vom Typ WORKSHOP, jeder Termin = Kind-Artikel (Achse „Termin“).
-- So laufen Kasse, Auftrag, Rechnung, Statistik und später der Shop (Variante je Termin) ohne Umbau.
-- Die Plätze zählen NICHT über das Lager, sondern über workshop_teilnehmer.
-- Entwürfe: docs/design/workshop_1..3_mockup.svg

-- 1) Artikeltyp WORKSHOP (kein Lagerstand, Varianten = Termine)
ALTER TABLE artikel_typen
    ADD COLUMN ist_workshop TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Workshop/Kurs: Kinder sind Termine mit Plätzen';

INSERT IGNORE INTO artikel_typen (code, name, hat_varianten, hat_lagerstand, ist_workshop, sortierung, aktiv)
VALUES ('WORKSHOP', 'Workshop', 1, 0, 1, 90, 1);

-- 2) Achse „Termin“ (die Kinder eines Workshops; im Shop = Terminauswahl)
INSERT IGNORE INTO varianten_achsen (name, code, darstellungsform, ist_gruppe, im_kindnamen_anzeigen, sort_order)
VALUES ('Termin', 'workshop_termin', 'radiobutton', 0, 1, 0);

-- 3) Kursorte (Laden, Veranstaltungen …). Startwert = Standard-Abholort, falls vorhanden.
CREATE TABLE workshop_orte (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(100) NOT NULL,
    strasse     VARCHAR(150) NULL,
    plz         VARCHAR(10)  NULL,
    ort         VARCHAR(100) NULL,
    hinweis     VARCHAR(500) NULL COMMENT 'z. B. Eingang über den Hof – kommt in Mail + Shop',
    ist_standard TINYINT(1)  NOT NULL DEFAULT 0,
    aktiv       TINYINT(1)   NOT NULL DEFAULT 1,
    erstellt_am TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO workshop_orte (name, strasse, plz, ort, ist_standard)
SELECT name, strasse, plz, ort, 1 FROM abholorte WHERE ist_standard = 1 ORDER BY id LIMIT 1;

-- 4) Vorgaben je Workshop (Vater) – werden beim Anlegen eines Termins vorbelegt
CREATE TABLE workshop_vorgaben (
    artikel_id              INT UNSIGNED NOT NULL COMMENT 'Vater-Artikel (Workshop)',
    plaetze_max             INT UNSIGNED NOT NULL DEFAULT 8,
    plaetze_min             INT UNSIGNED NULL COMMENT 'Mindestteilnehmer, NULL = keine',
    buchungsschluss_stunden INT UNSIGNED NULL COMMENT 'so viele Stunden vor Beginn endet die Buchung, NULL = bis Beginn',
    ort_id                  INT UNSIGNED NULL,
    beginn_zeit             TIME NULL COMMENT 'übliche Startzeit',
    dauer_minuten           INT UNSIGNED NULL COMMENT 'übliche Dauer',
    vor_ort_zahlen          TINYINT(1) NOT NULL DEFAULT 1,
    material_inklusive      TINYINT(1) NOT NULL DEFAULT 0,
    hinweis_mitbringen      VARCHAR(500) NULL,
    aktualisiert_am         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (artikel_id),
    CONSTRAINT fk_wsvorg_artikel FOREIGN KEY (artikel_id) REFERENCES artikel (id) ON DELETE CASCADE,
    CONSTRAINT fk_wsvorg_ort     FOREIGN KEY (ort_id) REFERENCES workshop_orte (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 5) Termine (1:1 zum Kind-Artikel)
CREATE TABLE workshop_termine (
    id                      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    artikel_id              INT UNSIGNED NOT NULL COMMENT 'Kind-Artikel = dieser Termin',
    vater_id                INT UNSIGNED NOT NULL COMMENT 'Workshop (Vater), für schnelle Listen',
    plaetze_max             INT UNSIGNED NOT NULL,
    plaetze_min             INT UNSIGNED NULL,
    buchungsschluss_stunden INT UNSIGNED NULL,
    ort_id                  INT UNSIGNED NULL,
    leitung_art             ENUM('eigen','gast_honorar','gast_partner') NOT NULL DEFAULT 'eigen'
                            COMMENT 'eigen = Mitarbeiterin; gast_honorar = wir verkaufen, Gast bekommt Honorar; gast_partner = Gast auf eigene Rechnung (Partner-Modul)',
    leitung_benutzer_id     INT UNSIGNED NULL,
    leitung_name            VARCHAR(150) NULL COMMENT 'Name der Gast-Kursleitung (Honorar)',
    leitung_partner_id      INT UNSIGNED NULL,
    honorar_betrag          DECIMAL(10,2) NULL,
    honorar_je              ENUM('termin','teilnehmer') NULL,
    hinweis                 VARCHAR(500) NULL COMMENT 'nur für diesen Termin, kommt in Mail + Shop',
    status                  ENUM('geplant','abgesagt') NOT NULL DEFAULT 'geplant',
    abgesagt_am             DATETIME NULL,
    abgesagt_grund          VARCHAR(500) NULL,
    erstellt_am             TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    aktualisiert_am         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_wstermin_artikel (artikel_id),
    KEY idx_wstermin_vater (vater_id),
    CONSTRAINT fk_wstermin_artikel FOREIGN KEY (artikel_id) REFERENCES artikel (id) ON DELETE CASCADE,
    CONSTRAINT fk_wstermin_vater   FOREIGN KEY (vater_id)   REFERENCES artikel (id) ON DELETE CASCADE,
    CONSTRAINT fk_wstermin_ort     FOREIGN KEY (ort_id)     REFERENCES workshop_orte (id) ON DELETE SET NULL,
    CONSTRAINT fk_wstermin_benutzer FOREIGN KEY (leitung_benutzer_id) REFERENCES benutzer (id) ON DELETE SET NULL,
    CONSTRAINT fk_wstermin_partner FOREIGN KEY (leitung_partner_id)  REFERENCES partner (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 6) Einheiten eines Termins (1 = normaler Workshop, mehrere = mehrtägiger Kurs)
CREATE TABLE workshop_einheiten (
    id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    termin_id INT UNSIGNED NOT NULL,
    beginn    DATETIME NOT NULL,
    ende      DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_wseinheit_termin (termin_id, beginn),
    KEY idx_wseinheit_beginn (beginn),
    CONSTRAINT fk_wseinheit_termin FOREIGN KEY (termin_id) REFERENCES workshop_termine (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 7) Teilnehmer: ein Eintrag je gebuchtem Platz, Name verschlüsselt (wie Kundendaten).
--    Namen werden 12 Monate nach dem Termin gelöscht (name = NULL, geloescht_am gesetzt).
CREATE TABLE workshop_teilnehmer (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    termin_id           INT UNSIGNED NOT NULL,
    name                BLOB NULL COMMENT 'verschlüsselt (Encryption::encrypt, binär)',
    kunde_id            INT UNSIGNED NULL,
    auftrag_id          INT UNSIGNED NULL,
    auftrag_position_id INT UNSIGNED NULL,
    bon_id              INT UNSIGNED NULL,
    bon_position_id     INT UNSIGNED NULL,
    quelle              ENUM('auftrag','kasse','shop','manuell') NOT NULL,
    status              ENUM('gebucht','storniert') NOT NULL DEFAULT 'gebucht',
    anwesend            TINYINT(1) NULL COMMENT 'NULL = noch nicht erfasst',
    storniert_am        DATETIME NULL,
    storno_grund        VARCHAR(500) NULL,
    -- abmeldung = abgemeldet, Platz bleibt am Auftrag verrechnet (Stornogebühr/keine Erstattung)
    -- auftrag   = Auftrag storniert bzw. Menge verringert/gutgeschrieben → zählt nicht mehr
    storno_art          ENUM('abmeldung','auftrag') NULL,
    name_geloescht_am   DATETIME NULL,
    erstellt_von        INT UNSIGNED NULL,
    erstellt_am         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_wsteiln_termin (termin_id, status),
    KEY idx_wsteiln_auftrag (auftrag_id),
    KEY idx_wsteiln_bon (bon_id),
    CONSTRAINT fk_wsteiln_termin FOREIGN KEY (termin_id) REFERENCES workshop_termine (id) ON DELETE RESTRICT,
    CONSTRAINT fk_wsteiln_kunde  FOREIGN KEY (kunde_id)  REFERENCES kunden (id) ON DELETE SET NULL,
    CONSTRAINT fk_wsteiln_auftrag FOREIGN KEY (auftrag_id) REFERENCES auftraege (id) ON DELETE SET NULL,
    CONSTRAINT fk_wsteiln_apos   FOREIGN KEY (auftrag_position_id) REFERENCES auftrag_positionen (id) ON DELETE SET NULL,
    CONSTRAINT fk_wsteiln_bon    FOREIGN KEY (bon_id) REFERENCES kassen_bons (id) ON DELETE SET NULL,
    CONSTRAINT fk_wsteiln_bonpos FOREIGN KEY (bon_position_id) REFERENCES kassen_bon_positionen (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 8) Recht für Termine/Planung
INSERT IGNORE INTO berechtigungen (name, beschreibung, aktiv)
VALUES ('workshops.verwalten', 'workshops: termine, teilnehmer und planung', 1);
INSERT IGNORE INTO rollen_berechtigungen (rolle_id, berechtigung_id)
SELECT r.id, b.id FROM rollen r JOIN berechtigungen b ON b.name = 'workshops.verwalten'
WHERE r.name IN ('superadmin', 'admin', 'assistent', 'manager');
