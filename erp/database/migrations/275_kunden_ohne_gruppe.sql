-- Kunden ohne Kundengruppe (z. B. aus dem JTL-Import, Shop-Bestellungen, Fachmiete) in die
-- Standard-Kundengruppe (Endkunde) legen. Neue Kunden bekommt KundenService::anlegen() ab jetzt automatisch.
UPDATE kunden k
JOIN (SELECT id FROM kundengruppen WHERE ist_standard = 1 ORDER BY id LIMIT 1) kg
SET k.kundengruppe_id = kg.id
WHERE k.kundengruppe_id IS NULL;
