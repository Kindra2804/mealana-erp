-- Migration 268: Kundenansprache „du“ / „Sie“ (Jacky/Babsi 2026-12-01: in der Handarbeitsbranche ist „du“ üblich)
-- Einstellungen → System → Kundenansprache. Wirkt auf alle Texte an Kunden (Mails, Belege, Bon, Kundenanzeige,
-- Shop-Notizen). Lieferanten/Partner/Händler/Mitarbeiter bleiben immer „Sie“. Siehe src/core/Anrede.php.
-- Standard für neue Installationen: „Sie“; die MeaLana-Installation (Firmenname MEALANA…) bekommt „du“.

INSERT IGNORE INTO system_einstellungen (schluessel, wert)
SELECT 'kunden_anrede',
       IF(EXISTS (SELECT 1 FROM system_einstellungen WHERE schluessel = 'firmenname' AND wert LIKE 'MEALANA%'), 'du', 'sie');
