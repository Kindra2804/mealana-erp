<?php
require_once __DIR__ . '/Logger.php';
require_once __DIR__ . '/../modules/update/UpdateService.php';

/**
 * Datenbank-Sicherung vor größeren Importen (JTL-Kunden/-Aufträge, Lang-Import) – automatisch statt
 * „vorher eine Sicherung machen“ (Jacky 2026-12-04). Nutzt denselben mysqldump wie die Update-Seite.
 *
 * Ablage: erp/storage/sicherungen/vor_<anlass>_<JJJJMMTT_HHMMSS>.sql (nie ins Git, nie ins Paket).
 * Es bleiben die letzten BEHALTEN Sicherungen dieser Art liegen, ältere werden gelöscht.
 * Zurückspielen: wie jede Sicherung, z. B. mysql <db> < datei.sql (siehe docs/installation.md).
 */
class DatenbankSicherung
{
    private const BEHALTEN = 5;

    public static function ordner(): string
    {
        $o = UpdateService::wurzel() . '/erp/storage/sicherungen';
        if (!is_dir($o)) mkdir($o, 0755, true);
        return $o;
    }

    /**
     * Sicherung anlegen. Wirft RuntimeException, wenn es nicht klappt – der Import startet dann nicht.
     * @return array{datei:string, mb:float}
     */
    public static function vorImport(string $anlass, ?int $benutzerId = null): array
    {
        $anlass = preg_replace('/[^a-z0-9_]/', '', strtolower($anlass)) ?: 'import';
        @set_time_limit(600);
        $datei  = self::ordner() . '/vor_' . $anlass . '_' . date('Ymd_His') . '.sql';
        $fehler = UpdateService::datenbankSichern($datei);
        if ($fehler !== null) {
            @unlink($datei);
            throw new RuntimeException('Die Datenbank-Sicherung vor dem Import hat nicht geklappt (' . $fehler
                . '). Der Import wurde nicht gestartet.');
        }
        $alle = glob(self::ordner() . '/vor_*.sql') ?: [];
        usort($alle, fn($a, $b) => filemtime($b) <=> filemtime($a));   // neueste zuerst
        foreach (array_slice($alle, self::BEHALTEN) as $alt) @unlink($alt);

        $mb = round(filesize($datei) / 1048576, 1);
        $benutzerId ??= isset($_SESSION['benutzer']['id']) ? (int) $_SESSION['benutzer']['id']
            : ((int) Database::getInstance()->query("SELECT id FROM benutzer WHERE username = 'system'")->fetchColumn() ?: null);
        Logger::log('system.sicherung_vor_import', null, null, ['anlass' => $anlass, 'datei' => basename($datei), 'mb' => $mb], $benutzerId);
        return ['datei' => basename($datei), 'mb' => $mb];
    }
}
