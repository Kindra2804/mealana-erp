-- Migration 274: Rolle „Kassier“ darf Aufträge ansehen
-- Die Kasse lädt und ändert Aufträge (Abholung, Retoure) schon über „kasse.starten“.
-- Damit der Kassier im ERP nachschauen kann, bekommt er ab Werk zusätzlich „auftraege.anzeigen“
-- (nicht bearbeiten). INSERT IGNORE: schon vorhandene Zuordnung bleibt, sonst nichts geändert.
INSERT IGNORE INTO rollen_berechtigungen (rolle_id, berechtigung_id)
SELECT r.id, b.id
FROM rollen r
JOIN berechtigungen b ON b.name = 'auftraege.anzeigen'
WHERE r.name = 'kassier';
