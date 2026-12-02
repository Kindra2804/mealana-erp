-- Migration 269: Merkmal „Farbfamilie“ (Jacky 2026-12-02) – Filter „nach Farbe“ im Shop über alle Garne/Stoffe.
-- Die einzelnen Farbtöne (über 1.000 Namen) sind als Filter unbrauchbar, darum wenige feste Familien.
-- Gesetzt wird sie je Farbe (Kind-Artikel) automatisch aus dem Farbnamen (src/modules/merkmale/Farbfamilie.php):
-- Lang-Import (Farbe_DE), neue Varianten, Skript scripts/farbfamilien_setzen.php für den Bestand.
-- Mehrfachauswahl: „blau/grau“ = blau + grau. Wird NICHT vom Vater an die Kinder vererbt (MerkmalService).
-- Name bewusst nicht „Farbe“: im Shop würde es sich das Attribut mit der Varianten-Achse „Farbe“ teilen.

INSERT INTO merkmale (name, slug, einheit, datentyp, filterbar, mehrfach_auswahl, sort_order, aktiv)
SELECT 'Farbfamilie', 'farbfamilie', '', 'text', 1, 1, 65, 1
WHERE NOT EXISTS (SELECT 1 FROM merkmale WHERE slug = 'farbfamilie');

INSERT INTO merkmal_werte (merkmal_id, wert, symbol, sort_order)
SELECT m.id, t.wert, t.symbol, t.so
FROM merkmale m JOIN (
          SELECT 'weiß' AS wert, 'ff_weiss' AS symbol, 10 AS so
    UNION SELECT 'beige/natur',  'ff_beige',   20
    UNION SELECT 'braun',        'ff_braun',   30
    UNION SELECT 'grau',         'ff_grau',    40
    UNION SELECT 'schwarz',      'ff_schwarz', 50
    UNION SELECT 'rot',          'ff_rot',     60
    UNION SELECT 'rosa/pink',    'ff_rosa',    70
    UNION SELECT 'lila',         'ff_lila',    80
    UNION SELECT 'blau',         'ff_blau',    90
    UNION SELECT 'türkis',       'ff_tuerkis', 100
    UNION SELECT 'grün',         'ff_gruen',   110
    UNION SELECT 'gelb',         'ff_gelb',    120
    UNION SELECT 'orange',       'ff_orange',  130
    UNION SELECT 'bunt',         'ff_bunt',    140
) t
WHERE m.slug = 'farbfamilie'
  AND NOT EXISTS (SELECT 1 FROM merkmal_werte w WHERE w.merkmal_id = m.id AND w.symbol = t.symbol);
