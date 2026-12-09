<?php
/**
 * Verständliche Fehlermeldungen statt „HTTP 500“ oder SQL-Text.
 *
 * Anlass (2026-12-09): Server-Neustart durch Windows-Updates → „MySQL server has gone away“.
 * Kasse/Packplatz merken so etwas sofort – aber die Leute dort sollen lesen, WAS los ist und
 * WAS sie tun können, nicht SQLSTATE[HY000].
 *
 * - register() (aus config/bootstrap.php): fängt alles Ungefangene ab. Browser-Seite → kleine
 *   Fehlerseite, AJAX-Aufruf → JSON {erfolg:false, fehler, meldung} (das zeigt das vorhandene JS
 *   schon an, statt am HTML-Fehlertext zu scheitern).
 * - meldung($e): für eigene catch-Blöcke, die die Meldung an den Benutzer weitergeben.
 *   Datenbankfehler werden übersetzt, alle anderen Meldungen (z.B. „Bestand zu gering“) bleiben.
 *
 * Die echte Fehlermeldung landet immer im PHP-Fehlerprotokoll (Apache error.log) – mit derselben
 * Fehler-Nummer, die der Benutzer sieht, damit man sie dort wiederfindet.
 */
class Fehlerseite
{
    /** MySQL/MariaDB-Fehlercodes: Server weg, Verbindung verloren, Anmeldung/DB nicht möglich. */
    private const DB_WEG = [1040, 1045, 1049, 1053, 2002, 2003, 2005, 2006, 2013];

    public static function register(): void
    {
        set_exception_handler([self::class, 'behandle']);
        // Fatale PHP-Fehler (Speicher, Zeitlimit …) sind keine Exceptions
        register_shutdown_function(function () {
            $f = error_get_last();
            if ($f && in_array($f['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                self::antworte(self::nummer(), 'Beim Ausführen ist ein Fehler aufgetreten.', 500);
            }
        });
    }

    public static function istDatenbankWeg(Throwable $e): bool
    {
        for ($x = $e; $x; $x = $x->getPrevious()) {
            if ($x instanceof PDOException) {
                $code = (int)($x->errorInfo[1] ?? 0);
                if (!$code && preg_match('/\[(\d{4})\]/', $x->getMessage(), $m)) $code = (int)$m[1];
                if (in_array($code, self::DB_WEG, true)
                    || stripos($x->getMessage(), 'gone away') !== false
                    || stripos($x->getMessage(), 'Lost connection') !== false) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Benutzertauglicher Text für eine Exception (für eigene catch-Blöcke). */
    public static function meldung(Throwable $e): string
    {
        if (self::istDatenbankWeg($e)) {
            error_log('[NAHTLOS] ' . $e->getMessage());
            return self::DB_TEXT;
        }
        if ($e instanceof PDOException) {
            $nr = self::nummer();
            error_log("[NAHTLOS {$nr}] " . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            return "Interner Fehler beim Speichern/Lesen (Fehler-Nr. {$nr}). Bitte die Fehler-Nr. an den Support weitergeben.";
        }
        return $e->getMessage();
    }

    private const DB_TEXT = 'Die Datenbank am Server antwortet gerade nicht – z.B. weil der Server neu startet. '
        . 'Bitte 1–2 Minuten warten und nochmal versuchen. Hält es länger an: Server prüfen bzw. Support anrufen.';

    /** @internal set_exception_handler */
    public static function behandle(Throwable $e): void
    {
        $nr = self::nummer();
        error_log("[NAHTLOS {$nr}] " . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        if (self::istDatenbankWeg($e)) {
            self::antworte($nr, self::DB_TEXT, 503);
        } else {
            self::antworte($nr, 'Beim Ausführen ist ein unerwarteter Fehler aufgetreten. Bitte die Fehler-Nr. an den Support weitergeben.', 500);
        }
    }

    private static function antworte(string $nr, string $text, int $status): void
    {
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "{$text} (Fehler-Nr. {$nr})\n");
            exit(1);
        }
        // Schon halb ausgegebene Seite verwerfen, soweit noch möglich
        while (ob_get_level() > 0) ob_end_clean();
        $voll = $text . " (Fehler-Nr. {$nr})";

        if (!headers_sent()) {
            http_response_code($status);
            if (self::istAjax()) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['erfolg' => false, 'fehler' => $voll, 'meldung' => $voll]);
                return;
            }
            header('Content-Type: text/html; charset=utf-8');
        } elseif (self::istAjax()) {
            return;   // nichts mehr zu retten, JS meldet selbst einen Fehler
        }
        $t = htmlspecialchars($text);
        echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><title>Fehler</title>'
           . '<meta name="viewport" content="width=device-width,initial-scale=1"></head>'
           . '<body style="font-family:system-ui,sans-serif;background:#f3f4f6;margin:0;padding:40px 16px">'
           . '<div style="max-width:520px;margin:0 auto;background:#fff;border-left:4px solid #2563eb;padding:20px 24px;border-radius:6px">'
           . '<div style="font-size:18px;font-weight:700;margin-bottom:10px;color:#1e3a8a">Das hat gerade nicht geklappt</div>'
           . "<p style=\"font-size:15px;line-height:1.5\">{$t}</p>"
           . '<p><button onclick="location.reload()" style="font-size:15px;padding:8px 18px;cursor:pointer">Nochmal versuchen</button></p>'
           . "<p style=\"font-size:12px;color:#6b7280\">Fehler-Nr. {$nr} · " . date('d.m.Y H:i') . '</p>'
           . '</div></body></html>';
    }

    /** Browser-Navigation schickt „Accept: text/html“, fetch() ohne Angabe „*\/*“. */
    private static function istAjax(): bool
    {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        return stripos($accept, 'text/html') === false
            || stripos($accept, 'application/json') !== false
            || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
    }

    private static function nummer(): string
    {
        static $nr = null;
        return $nr ??= date('His') . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 3));
    }
}
