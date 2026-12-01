-- Migration 267: „Benachrichtigen, wenn wieder verfügbar“ (Babsi/Jacky 2026-12-01)
--
-- Ablauf: Kunde trägt sich im Shop bei einem ausverkauften Artikel ein (NAHTLOS Connector ≥ 1.10.0,
-- nur Nicht-Auslauf ohne Überverkauf). Das Plugin hält die Anmeldung nur kurz, der Shop-Sync-Cron holt
-- sie ab und löscht sie danach im Shop → die Daten liegen nur im ERP (ERP = einzige Quelle der Wahrheit).
-- Täglich 07:00 (cron/verfuegbar_benachrichtigen.php): alle offenen Wünsche, deren Artikel wieder
-- verfügbaren Bestand hat (gleiche Rechnung wie für den Shop: eigene Lager ohne Messe minus offene
-- Reservierungen), gebündelt EINE Mail je E-Mail-Adresse und Shop. Danach status = 'benachrichtigt'.
-- Bestellvorschläge zeigen die Zahl der offenen Wünsche je Artikel.
-- Datenschutz: E-Mail wird nach dem Versand / beim Entfernen / nach 12 Monaten ohne Wiederkehr geleert (email_enc = '').
--
-- E-Mail verschlüsselt wie bei Kunden/Newsletter (Encryption::encrypt + HMAC-Hash zum Bündeln/Suchen).
-- Ohne Double-Opt-in (Jacky 2026-12-01): einmalige Benachrichtigung, Pflicht-Häkchen im Formular,
-- dessen Text als Nachweis in `zustimmung` gespeichert wird.

CREATE TABLE IF NOT EXISTS verfuegbar_wuensche (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    shop_id            INT UNSIGNED NOT NULL,
    artikel_id         INT UNSIGNED NOT NULL,
    shop_wunsch_id     INT UNSIGNED NOT NULL              COMMENT 'ID der Anmeldung im Shop (Plugin-Tabelle) -- verhindert Doppel-Import',
    email_enc          BLOB         NOT NULL,
    email_hash         CHAR(64)     NOT NULL,
    produkt_url        VARCHAR(500) NULL                  COMMENT 'Link zur Produktseite (bei Farben mit vorausgewählter Variante)',
    zustimmung         VARCHAR(500) NULL                  COMMENT 'Text des Pflicht-Häkchens zum Zeitpunkt der Anmeldung',
    angemeldet_am      DATETIME     NOT NULL,
    status             ENUM('offen','benachrichtigt','entfernt') NOT NULL DEFAULT 'offen',
    benachrichtigt_am  DATETIME     NULL,
    erstellt_am        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_vw_shop_wunsch (shop_id, shop_wunsch_id),
    KEY idx_vw_artikel_status (artikel_id, status),
    KEY idx_vw_status_hash (status, shop_id, email_hash),
    CONSTRAINT fk_vw_shop    FOREIGN KEY (shop_id)    REFERENCES shops (id),
    CONSTRAINT fk_vw_artikel FOREIGN KEY (artikel_id) REFERENCES artikel (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
