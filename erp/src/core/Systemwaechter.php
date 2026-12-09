<?php
/**
 * Systemwächter: merkt, wenn Hintergrund-Abläufe am Server nicht mehr laufen.
 *
 * Anlass (2026-12-09): Windows-Update hat den Server nachts neu gestartet, der Komplettabgleich
 * brach ab und die Sperre blieb hängen. Bei JTL fiel so etwas erst auf, wenn Shop-Bestellungen
 * per Mail kamen, aber nicht in der WAWI. Darum zeigt jede Seite einen Hinweis, sobald
 *   - der Shop-Sync-Cron nicht mehr startet (Aufgabenplanung aus, Server-Neustart, PHP-Fehler),
 *   - er zwar startet, aber nie fertig wird (bricht jedes Mal ab oder hängt),
 *   - ein Komplettabgleich die Sperre hält, obwohl kein Prozess mehr läuft.
 *
 * Herzschlag = Zeitstempel in system_einstellungen (herzschlag_<name>_start / _ende), geschrieben
 * vom Cron selbst. Fehlt er ganz (frische Installation, Cron noch nie gelaufen), wird nicht gewarnt.
 */
class Systemwaechter
{
    /** Cron läuft alle 15 Minuten → nach 45 Minuten ohne Start stimmt etwas nicht. */
    private const SHOP_SYNC_START_MAX_MIN = 45;
    /** Ein Lauf darf lange dauern (viele fällige Artikel), aber nicht stundenlang nie fertig werden. */
    private const SHOP_SYNC_ENDE_MAX_MIN  = 180;
    /** Gleiche Regel wie „⏹ Abbrechen“: Protokoll so lange unverändert → kein Prozess mehr. */
    private const KOMPLETTABGLEICH_STILL_SEK = 600;

    /** Vom Cron aufrufen: $phase = 'start' oder 'ende'. Fehler hier dürfen den Cron nie stoppen. */
    public static function herzschlag(string $name, string $phase): void
    {
        try {
            Database::getInstance()->prepare(
                "INSERT INTO system_einstellungen (schluessel, wert) VALUES (:s, :w)
                 ON DUPLICATE KEY UPDATE wert = VALUES(wert)"
            )->execute(['s' => "herzschlag_{$name}_{$phase}", 'w' => date('Y-m-d H:i:s')]);
        } catch (Throwable $e) {
            // bewusst still -- der Wächter soll nichts kaputt machen
        }
    }

    /**
     * Liste der aktuellen Probleme, je ['text' => ..., 'link' => ?string].
     * Leer = alles in Ordnung.
     */
    public static function probleme(): array
    {
        $probleme = [];
        try {
            $db = Database::getInstance();

            // Shop-Sync nur prüfen, wenn es überhaupt aktive Shops gibt
            $shops = $db->query("SELECT id, name, bulk_import_aktiv, aktueller_sync_log FROM shops
                 WHERE ist_aktiv = 1 AND wc_url IS NOT NULL AND wc_key IS NOT NULL AND wc_secret IS NOT NULL")
                ->fetchAll();
            if ($shops) {
                $werte = $db->query(
                    "SELECT schluessel, wert FROM system_einstellungen
                     WHERE schluessel IN ('herzschlag_shop_sync_start', 'herzschlag_shop_sync_ende')"
                )->fetchAll(PDO::FETCH_KEY_PAIR);
                $start = isset($werte['herzschlag_shop_sync_start']) ? strtotime($werte['herzschlag_shop_sync_start']) : null;
                $ende  = isset($werte['herzschlag_shop_sync_ende'])  ? strtotime($werte['herzschlag_shop_sync_ende'])  : null;

                if ($start !== null && time() - $start > self::SHOP_SYNC_START_MAX_MIN * 60) {
                    $probleme[] = [
                        'text' => 'Der Shop-Abgleich läuft seit ' . self::seit($start) . ' nicht mehr – Bestellungen aus den Shops kommen gerade nicht ins ERP. '
                                . 'Bitte am Server die Aufgabenplanung (Ordner „NAHTLOS“) prüfen.',
                        'link' => null,
                    ];
                } elseif ($ende !== null && time() - $ende > self::SHOP_SYNC_ENDE_MAX_MIN * 60) {
                    // Startet (Start ist frisch, sonst greift der Fall oben), wird aber nicht mehr
                    // fertig -- bricht jedes Mal ab oder hängt
                    $probleme[] = [
                        'text' => 'Der Shop-Abgleich startet, wird aber seit ' . self::seit($ende) . ' nicht mehr fertig. '
                                . 'Bitte die Aktivitäten auf Fehler prüfen.',
                        'link' => '/admin/aktivitaeten.php',
                    ];
                }

                $logDir = __DIR__ . '/../../storage/shop_sync_logs';
                foreach ($shops as $s) {
                    if ((int)$s['bulk_import_aktiv'] !== 1) continue;
                    $log = $s['aktueller_sync_log'] ? $logDir . '/' . basename($s['aktueller_sync_log']) : null;
                    $zuletzt = ($log && is_file($log)) ? filemtime($log) : 0;
                    if (time() - $zuletzt > self::KOMPLETTABGLEICH_STILL_SEK) {
                        $probleme[] = [
                            'text' => 'Der Komplettabgleich für „' . $s['name'] . '“ hängt (kein Fortschritt seit über 10 Minuten) – '
                                    . 'Artikel werden dorthin nicht übertragen. Lösen unter Einstellungen → Kanäle → ⏹ Abbrechen.',
                            'link' => '/einstellungen/index.php',
                        ];
                    }
                }
            }
        } catch (Throwable $e) {
            $probleme[] = ['text' => 'Der Systemzustand konnte nicht geprüft werden: ' . $e->getMessage(), 'link' => null];
        }
        return $probleme;
    }

    private static function seit(int $zeit): string
    {
        $min = intdiv(time() - $zeit, 60);
        if ($min < 120) return $min . ' Minuten';
        if ($min < 48 * 60) return intdiv($min, 60) . ' Stunden';
        return intdiv($min, 1440) . ' Tagen (' . date('d.m. H:i', $zeit) . ')';
    }
}
