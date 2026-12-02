-- Migration 271: Shop-Filter „Nadelstärke (Garn)“ und „Nadelstärke (Nadel)“ (Jacky 2026-12-02)
-- Garn: aus dem Merkmal „Nadelstärke“ abgeleitet, Bereiche aufgefächert („2,5-3,5“ -> 2,5 / 3 / 3,5 mm), damit
--       „3 mm“ im Shop alle Garne findet, die damit gestrickt werden. Pflege: MerkmalService::bereicheAbleiten().
-- Nadel: aus den Stärken der Nadel-Varianten (Achsen Stärke/Größe/Nadelstärke …, 258 Schreibweisen wie „2.50mm“,
--       „2,0“, „10,00 (P)“) bzw. aus dem Namen einer Einzelnadel – am Vater/Einzelartikel. NadelstaerkeService.
-- Eigene Merkmale statt der Achse „Nadelstärke“: im Shop würden sich sonst Garn-, Nadel- und Variantenwerte mischen.
-- Werte („3 mm“, Symbol ns_0300, Sortierung = mm × 100) legt das ERP bei Bedarf selbst an.

INSERT INTO merkmale (name, slug, einheit, datentyp, filterbar, mehrfach_auswahl, sort_order, aktiv)
SELECT t.name, t.slug, '', 'text', 1, 1, t.so, 1
FROM (
          SELECT 'Nadelstärke (Garn)' AS name, 'nadel_garn' AS slug, 42 AS so
    UNION SELECT 'Nadelstärke (Nadel)', 'nadel_nadel', 43
) t
WHERE NOT EXISTS (SELECT 1 FROM merkmale m WHERE m.slug = t.slug);

-- Nur für den passenden Artikeltyp sichtbar (Merkmal-Auswahl im Artikel)
INSERT IGNORE INTO merkmal_artikeltypen (merkmal_id, artikeltyp_id)
SELECT m.id, t.id FROM merkmale m JOIN artikel_typen t
  ON (m.slug = 'nadel_garn' AND t.code = 'GARN') OR (m.slug = 'nadel_nadel' AND t.code = 'NADEL')
WHERE m.slug IN ('nadel_garn', 'nadel_nadel')
  AND NOT EXISTS (SELECT 1 FROM merkmal_artikeltypen x WHERE x.merkmal_id = m.id AND x.artikeltyp_id = t.id);
