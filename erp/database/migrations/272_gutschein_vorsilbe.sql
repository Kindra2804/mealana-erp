-- Migration 272: Vorsilbe der Gutscheincodes als Einstellung (vorher fest „MEA-“ in GutscheinService)
-- Einstellungen → System → Gutscheine. Neue Codes: <Vorsilbe>-XXXX-XXXX-XXXX; bestehende Codes bleiben gültig
-- (die Kasse erkennt beim Scannen alle Vorsilben, die es in der Tabelle gutscheine gibt).
-- Standard „GS“; Installationen mit vorhandenen MEA-Gutscheinen (MeaLana) behalten „MEA“.

INSERT IGNORE INTO system_einstellungen (schluessel, wert)
SELECT 'gutschein_vorsilbe',
       IF(EXISTS (SELECT 1 FROM gutscheine WHERE code LIKE 'MEA-%')
          OR EXISTS (SELECT 1 FROM system_einstellungen WHERE schluessel = 'firmenname' AND wert LIKE 'MEALANA%'), 'MEA', 'GS');
