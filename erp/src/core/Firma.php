<?php
/**
 * Firma – Firmenname aus den Grundeinstellungen (Einstellungen → Firma).
 * Statt fest eingebauter Namen überall diesen verwenden (Auffälligkeit #48).
 */
class Firma
{
    private static ?string $name = null;

    public static function name(): string
    {
        if (self::$name === null) {
            try {
                $st = Database::getInstance()->prepare("SELECT wert FROM system_einstellungen WHERE schluessel = 'firmenname'");
                $st->execute();
                self::$name = trim((string)($st->fetchColumn() ?: ''));
            } catch (Throwable $e) {
                self::$name = '';
            }
        }
        return self::$name !== '' ? self::$name : 'Eigene Firma';
    }
}
