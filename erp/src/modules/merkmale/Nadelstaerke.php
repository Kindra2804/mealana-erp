<?php
/**
 * Nadelstärken für die Shop-Filter „Nadelstärke (Garn)“ und „Nadelstärke (Nadel)“ (Migration 271) – ohne Datenbank.
 *
 *   Nadelstaerke::ausGarnWert('2,5-3,5')          -> [2.5, 3.0, 3.5]   (Bereich in 0,5er-Schritten aufgefächert)
 *   Nadelstaerke::ausGarnWert('1,25-1,5')         -> [1.25, 1.5]
 *   Nadelstaerke::ausNadelWert('2.50mm')          -> [2.5]
 *   Nadelstaerke::ausNadelWert('3,00-3,50mm')     -> [3.0, 3.5]
 *   Nadelstaerke::ausNadelWert('36/38')           -> []   (Schuhgröße)
 *   Nadelstaerke::ausNadelWert('80 cm')           -> []
 *   Nadelstaerke::ausNadelName('Rundnadel 80 cm 3,5 mm') -> [3.5]   (bei Namen nur Zahlen mit „mm“)
 *   Nadelstaerke::text(2.25) -> '2,25 mm', Nadelstaerke::symbol(2.25) -> 'ns_0225'
 */
class Nadelstaerke
{
    public const MIN = 0.5;
    public const MAX = 25.0;

    /** Garn-Merkmal „Nadelstärke“ („3“, „3-3,5“, „2,5 - 3,5 mm“) */
    public static function ausGarnWert(string $wert): array
    {
        $z = self::zahlen($wert);
        if (!$z) return [];
        if (count($z) === 1) return self::gueltig([$z[0]]);
        [$von, $bis] = [min($z[0], $z[1]), max($z[0], $z[1])];
        $reihe = [$von];
        for ($x = ceil($von * 2) / 2; $x < $bis; $x += 0.5) if ($x > $von) $reihe[] = $x;
        $reihe[] = $bis;
        return self::gueltig($reihe);
    }

    /** Achswert einer Nadel-Variante („2,50 mm“, „2.50mm“, „10,00 (P)“, „3,00-3,50mm“, „blau - 3,50 mm“) */
    public static function ausNadelWert(string $wert): array
    {
        $t = mb_strtolower(trim($wert));
        if (preg_match('~^\d+\s*/\s*\d+$~', $t)) return [];                         // Schuhgrößen 36/38, 24/25
        // „4,0/15cm“ = Stärke / Länge: Teile mit „cm“ weglassen
        $t = implode(' ', array_filter(explode('/', $t), fn($teil) => !str_contains($teil, 'cm')));
        if (preg_match('~\(\d+\)~', $t)) $t = preg_replace('~\(\d+\)~', '', $t);    // Stückzahl in Klammern
        $z = self::zahlen($t);
        if (!$z) return [];
        // Ganze Zahlen ohne „mm“ über 25 sind keine Nadelstärken (Schuhgrößen 36, 38 …) – fällt über MAX raus
        return self::gueltig(count($z) >= 2 && preg_match('~\d\s*-\s*\d~', $t) ? [$z[0], $z[1]] : [$z[0]]);
    }

    /** Name einer Einzelnadel – nur Zahlen direkt vor „mm“ („Rundnadel 80 cm 3,5 mm“ -> 3,5) */
    public static function ausNadelName(string $name): array
    {
        if (!preg_match_all('~(\d+(?:[.,]\d+)?)\s*mm\b~iu', $name, $t)) return [];
        return self::gueltig(array_map(fn($s) => (float) str_replace(',', '.', $s), $t[1]));
    }

    public static function text(float $mm): string
    {
        return rtrim(rtrim(number_format($mm, 2, ',', ''), '0'), ',') . ' mm';
    }

    public static function symbol(float $mm): string
    {
        return 'ns_' . str_pad((string) (int) round($mm * 100), 4, '0', STR_PAD_LEFT);
    }

    /** @return float[] */
    private static function zahlen(string $t): array
    {
        if (!preg_match_all('~(\d+(?:[.,]\d+)?|[.,]\d+)~', $t, $m)) return [];
        return array_map(fn($s) => (float) str_replace(',', '.', $s), $m[1]);
    }

    /** auf 0,25 runden, Bereich prüfen, doppelte weg, sortiert */
    private static function gueltig(array $werte): array
    {
        $aus = [];
        foreach ($werte as $w) {
            $w = round($w * 4) / 4;
            if ($w >= self::MIN && $w <= self::MAX) $aus[(string) $w] = $w;
        }
        ksort($aus, SORT_NUMERIC);
        return array_values($aus);
    }
}
