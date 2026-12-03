<?php
/**
 * Deutsche Monatsnamen – PHPs date('F') liefert nur Englisch („December“).
 */
class Datum
{
    public const MONATE = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni',
                           'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

    /** Monatsname zu einer Monatszahl 1–12 */
    public static function monat(int $monat): string
    {
        return self::MONATE[max(1, min(12, $monat)) - 1];
    }

    /** „Dezember 2026“ zu einem Zeitstempel (Standard: jetzt) */
    public static function monatJahr(?int $zeit = null): string
    {
        $zeit ??= time();
        return self::monat((int)date('n', $zeit)) . ' ' . date('Y', $zeit);
    }
}
