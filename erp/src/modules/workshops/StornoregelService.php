<?php
require_once __DIR__ . '/StornoregelRepository.php';
require_once __DIR__ . '/../../core/Logger.php';

/**
 * Stornoregeln (Migration 278): „weniger als X Tage vor Beginn → Y % des Preises“.
 * Die engste passende Stufe gilt (bei 25 Tagen vor Beginn und Stufen 60/50 % + 30/100 % → 100 %),
 * außerhalb aller Stufen ist die Abmeldung kostenlos.
 * Rechnen + Text sind reine Funktionen (ohne DB) – Prüffälle in erp/tests/stornoregel_test.php.
 */
class StornoregelService
{
    private StornoregelRepository $repo;

    public function __construct()
    {
        $this->repo = new StornoregelRepository();
    }

    public function repo(): StornoregelRepository
    {
        return $this->repo;
    }

    // ── Rechnen (rein) ───────────────────────────────────────────────────────

    /** Ganze Tage bis zum Beginn (angefangene Tage zählen nicht: 29,5 Tage → 29) */
    public static function tageBis(string $beginn, ?int $jetzt = null): int
    {
        return (int) floor((strtotime($beginn) - ($jetzt ?? time())) / 86400);
    }

    /** Gebühr in % für so viele Tage vor Beginn */
    public static function prozent(array $stufen, int $tageVorher): float
    {
        $treffer = null;
        foreach ($stufen as $s) {
            if ($tageVorher < (int) $s['weniger_als_tage'] && ($treffer === null || (int) $s['weniger_als_tage'] < (int) $treffer['weniger_als_tage'])) {
                $treffer = $s;
            }
        }
        return $treffer ? (float) $treffer['prozent'] : 0.0;
    }

    /** Gebühr in € (auf Cent gerundet, nie über dem Preis) */
    public static function gebuehr(array $stufen, int $tageVorher, float $preis): float
    {
        return min($preis, round($preis * self::prozent($stufen, $tageVorher) / 100, 2));
    }

    /**
     * Für Kundinnen: „Stornobedingungen: Abmeldung kostenlos bis 60 Tage vor Beginn; bei weniger als 60 Tagen 50 %,
     * bei weniger als 30 Tagen 100 % des Preises.“
     * Leere Regel → kostenlos.
     */
    public static function text(array $regel): string
    {
        $stufen = $regel['stufen'] ?? [];
        usort($stufen, fn($a, $b) => (int) $b['weniger_als_tage'] <=> (int) $a['weniger_als_tage']);
        $pz = fn($p) => rtrim(rtrim(number_format((float) $p, 2, ',', ''), '0'), ',') . ' %';
        $tg = fn($t) => (int) $t === 1 ? '1 Tag' : (int) $t . ' Tage';
        if (!$stufen) {
            $txt = 'Eine Abmeldung ist bis zum Beginn kostenlos.';
        } else {
            $tgn = fn($t) => (int) $t === 1 ? '1 Tag' : (int) $t . ' Tagen';
            $teile = array_map(fn($s) => 'bei weniger als ' . $tgn($s['weniger_als_tage']) . ' ' . $pz($s['prozent']), $stufen);
            $txt = 'Stornobedingungen: Abmeldung kostenlos bis ' . $tg($stufen[0]['weniger_als_tage']) . ' vor Beginn; '
                 . implode(', ', $teile) . ' des Preises.';
        }
        $hinweis = trim((string) ($regel['hinweis'] ?? ''));
        return $hinweis !== '' ? $txt . ' ' . $hinweis : $txt;
    }

    // ── Verwalten ────────────────────────────────────────────────────────────

    /**
     * @param array $in name, hinweis, aktiv, stufe_tage[], stufe_prozent[]
     */
    public function speichern(?int $id, array $in): array
    {
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 100);
        if ($name === '') return ['erfolg' => false, 'fehler' => 'Bitte einen Namen angeben.'];
        $hinweis = trim((string) ($in['hinweis'] ?? ''));
        $stufen = [];
        $tage = (array) ($in['stufe_tage'] ?? []);
        $proz = (array) ($in['stufe_prozent'] ?? []);
        foreach ($tage as $i => $t) {
            $t = trim((string) $t);
            $p = trim(str_replace(',', '.', (string) ($proz[$i] ?? '')));
            if ($t === '' && $p === '') continue;
            if (!ctype_digit($t) || (int) $t < 1 || (int) $t > 999 || !is_numeric($p) || (float) $p < 0 || (float) $p > 100) {
                return ['erfolg' => false, 'fehler' => 'Jede Stufe braucht Tage (1–999) und Prozent (0–100).'];
            }
            if (isset($stufen[(int) $t])) return ['erfolg' => false, 'fehler' => "Die Stufe „weniger als $t Tage“ steht doppelt da."];
            $stufen[(int) $t] = ['weniger_als_tage' => (int) $t, 'prozent' => round((float) $p, 2)];
        }
        krsort($stufen);
        // näher am Termin darf es nicht billiger werden
        $vorher = -1.0;
        foreach ($stufen as $s) {
            if ($s['prozent'] < $vorher) return ['erfolg' => false, 'fehler' => 'Näher am Termin darf die Gebühr nicht kleiner werden.'];
            $vorher = $s['prozent'];
        }
        $neueId = $this->repo->speichern($id ?: null, $name, $hinweis === '' ? null : mb_substr($hinweis, 0, 500), !empty($in['aktiv']), array_values($stufen));
        Logger::log('workshop.stornoregel_speichern', 'stornoregeln', $neueId, ['name' => $name, 'stufen' => array_values($stufen)]);
        // Text steht im Shop → betroffene Workshops neu übertragen
        require_once __DIR__ . '/WorkshopService.php';
        foreach ($this->repo->vaeterMitRegel($neueId) as $vaterId) WorkshopService::shopWorkshopMarkieren($vaterId);
        return ['erfolg' => true, 'id' => $neueId];
    }

    public function loeschen(int $id): array
    {
        $n = $this->repo->inVerwendung($id);
        if ($n > 0) return ['erfolg' => false, 'fehler' => "Die Regel wird bei $n Workshop(s)/Termin(en) verwendet – bitte stattdessen auf „inaktiv“ setzen."];
        $this->repo->loeschen($id);
        Logger::log('workshop.stornoregel_loeschen', 'stornoregeln', $id);
        return ['erfolg' => true];
    }
}
