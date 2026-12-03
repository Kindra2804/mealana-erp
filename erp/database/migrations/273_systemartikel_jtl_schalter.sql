-- Migration 273: Systemartikel kennzeichnen + Schalter „JTL-Übernahme“ (Handbuch-Durchsicht #9 und #31)
--
-- 1) artikel.ist_systemartikel: Hilfsartikel, die das Programm selbst braucht (Diverses an der Kasse,
--    Fachmiete). Sie stehen nicht mehr in der normalen Artikelliste (dort sahen sie mit rotem
--    „Kein Kat.“ wie ein Fehler aus), sondern unter Status → „Systemartikel“ bzw. bei einer Suche.
ALTER TABLE artikel
    ADD COLUMN ist_systemartikel TINYINT(1) NOT NULL DEFAULT 0
    COMMENT '1 = vom Programm benötigter Hilfsartikel (Diverses Kasse, Fachmiete), nicht in der normalen Liste';

UPDATE artikel SET ist_systemartikel = 1 WHERE artikelnummer IN ('99-9999', 'FACHMIETE');

-- 2) Schalter „JTL-Übernahme“ (Einstellungen → Firma): blendet JTL-Abgleich, JTL-Importe usw. ein.
--    An, wenn die Installation schon JTL-Daten hat (MeaLana), sonst aus.
INSERT IGNORE INTO system_einstellungen (schluessel, wert)
SELECT 'jtl_uebernahme_aktiv',
       IF(EXISTS (SELECT 1 FROM artikel_externe_referenzen WHERE datenquelle IN ('jtl', 'jtl_nr'))
          OR EXISTS (SELECT 1 FROM kunden_jtl_referenzen)
          OR EXISTS (SELECT 1 FROM system_einstellungen WHERE schluessel = 'firmenname' AND wert LIKE 'MEALANA%'), '1', '0');
