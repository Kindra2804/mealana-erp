<?php
require_once __DIR__ . '/Logger.php';
require_once __DIR__ . '/../modules/update/UpdateService.php';

/**
 * Datenbank-Sicherung vor größeren Importen (JTL-Kunden/-Aufträge, Lang-Import) – automatisch statt
 * „vorher eine Sicherung machen“ (Jacky 2026-12-04). Nutzt denselben mysqldump wie die Update-Seite.
 *
 * Ablage: erp/storage/sicherungen/vor_<anlass>_<JJJJMMTT_HHMMSS>.sql (nie ins Git, nie ins Paket).
 * Es bleiben die letzten BEHALTEN Sicherungen dieser Art liegen, ältere werden gelöscht.
 * Zurückspielen: ··· → Updates → „Sicherungen vor Importen“ (zurueckspielen(); vorher wird der jetzige Stand
 * als rueck_<JJJJMMTT_HHMMSS>.sql gesichert, so lässt sich auch das Zurückspielen wieder rückgängig machen).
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

    /** Anlass im Dateinamen → Anzeige */
    private const ANLAESSE = [
        'jtl_kunden' => 'JTL-Import Kunden', 'jtl_auftraege' => 'JTL-Import Aufträge', 'lang' => 'Lang-Import',
    ];

    /**
     * Vorhandene Sicherungen, neueste zuerst.
     * @return list<array{datei:string, anlass:string, zeit:string, mb:float, bons:int}>  bons = Kassenbons seither
     */
    public static function liste(): array
    {
        $erg = [];
        foreach (glob(self::ordner() . '/*.sql') ?: [] as $f) {
            if (!preg_match('/^(?:vor_([a-z0-9_]+)|(rueck))_(\d{8}_\d{6})\.sql$/', basename($f), $m)) continue;
            $zeit = DateTime::createFromFormat('Ymd_His', $m[3])->format('Y-m-d H:i:s');
            $erg[] = [
                'datei'  => basename($f),
                'anlass' => $m[2] ? 'Stand vor dem Zurückspielen' : (self::ANLAESSE[$m[1]] ?? 'Import ' . $m[1]),
                'zeit'   => $zeit,
                'mb'     => round(filesize($f) / 1048576, 1),
                'bons'   => self::bonsSeit($zeit),
            ];
        }
        usort($erg, fn($a, $b) => strcmp($b['zeit'], $a['zeit']));
        return $erg;
    }

    /** Kassenbons und Nullbelege seit $zeit: sie sind beim Signaturgerät schon gezählt und dürfen nie verloren gehen */
    private static function bonsSeit(string $zeit): int
    {
        $db = Database::getInstance();
        $n = 0;
        foreach (['kassen_bons', 'bfr_nullbelege'] as $tab) {
            $st = $db->prepare("SELECT COUNT(*) FROM `$tab` WHERE erstellt_am >= ?");
            $st->execute([$zeit]);
            $n += (int) $st->fetchColumn();
        }
        return $n;
    }

    /**
     * Datenbank auf den Stand der Sicherung zurücksetzen. Gesperrt, sobald seither ein Kassenbon erstellt wurde
     * (RKSV: Belege dürfen nicht verschwinden, der Umsatzzähler im Signaturgerät läuft weiter).
     * @return array{erfolg:bool, meldung:string}
     */
    public static function zurueckspielen(string $datei, int $benutzerId): array
    {
        $eintrag = null;
        foreach (self::liste() as $s) if ($s['datei'] === $datei) $eintrag = $s;
        if (!$eintrag) return ['erfolg' => false, 'meldung' => 'Sicherung nicht gefunden.'];
        if ($eintrag['bons'] > 0) {
            return ['erfolg' => false, 'meldung' => 'Seit dieser Sicherung wurden ' . $eintrag['bons'] . ' Kassenbeleg(e) erstellt. '
                . 'Die dürfen wegen der Registrierkassenpflicht nicht verloren gehen – Zurückspielen ist deshalb gesperrt.'];
        }
        @set_time_limit(0);
        ignore_user_abort(true);

        // Jetzigen Stand sichern (nur die letzten 2 davon bleiben)
        $rueck = self::ordner() . '/rueck_' . date('Ymd_His') . '.sql';
        $fehler = UpdateService::datenbankSichern($rueck);
        if ($fehler !== null) {
            @unlink($rueck);
            return ['erfolg' => false, 'meldung' => 'Der jetzige Stand konnte nicht gesichert werden (' . $fehler . '). Nichts wurde geändert.'];
        }
        $alle = glob(self::ordner() . '/rueck_*.sql') ?: [];
        usort($alle, fn($a, $b) => filemtime($b) <=> filemtime($a));
        foreach (array_slice($alle, 2) as $alt) if (basename($alt) !== $datei) @unlink($alt);

        UpdateService::wartung(true);
        $fehler = UpdateService::datenbankZurueck(self::ordner() . '/' . $datei);
        UpdateService::wartung(false);
        if ($fehler !== null) {
            return ['erfolg' => false, 'meldung' => 'Zurückspielen fehlgeschlagen: ' . $fehler
                . ' – der Stand davor liegt in ' . basename($rueck) . '.'];
        }
        // Das Protokoll ist jetzt auch auf dem alten Stand – den Vorgang danach eintragen
        Logger::log('system.sicherung_zurueckgespielt', null, null, [
            'datei' => $datei, 'anlass' => $eintrag['anlass'], 'stand' => $eintrag['zeit'], 'vorher_gesichert' => basename($rueck),
        ], $benutzerId, 'warn');
        return ['erfolg' => true, 'meldung' => 'Die Datenbank ist wieder auf dem Stand vom ' . date('d.m.Y H:i', strtotime($eintrag['zeit']))
            . ' (' . $eintrag['anlass'] . '). Der Stand davor ist als „Stand vor dem Zurückspielen“ gesichert.'];
    }
}
