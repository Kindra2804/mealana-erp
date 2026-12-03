<?php

/**
 * Mengen und Bestände für die Anzeige.
 * Bestände stehen in der DB als DECIMAL(…,3) („7.000“) – angezeigt wird „7“.
 * Nachkommastellen nur, wenn es wirklich welche gibt (z. B. 1,5), deutsch formatiert, Tausenderpunkt.
 */
class Menge
{
    public static function text(int|float|string|null $wert): string
    {
        $v = (float)($wert ?? 0);
        if ($v == round($v)) {
            return number_format($v, 0, ',', '.');
        }
        return rtrim(rtrim(number_format($v, 3, ',', '.'), '0'), ',');
    }
}
