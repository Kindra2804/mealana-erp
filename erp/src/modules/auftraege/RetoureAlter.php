<?php

/**
 * Alter einer Bestellung bei einer Retoure (Jacky 2026-12-04): gezählt ab dem Versanddatum
 * (ohne Versanddatum ab der Bestellung), rot ab 20 Tagen (14 Tage Widerrufsfrist + Postweg) –
 * dann ist ein Widerruf vermutlich verspätet.
 */
class RetoureAlter
{
    public const GRENZE_TAGE = 20;

    /** @return array{tage:int, rot:bool, text:string} */
    public static function berechne(string $bestelltAm, ?string $versendetAm = null): array
    {
        $ab   = $versendetAm ?: $bestelltAm;
        $tage = (int) (new DateTime(date('Y-m-d', strtotime($ab))))->diff(new DateTime('today'))->days;
        $was  = $versendetAm ? 'versendet' : 'bestellt';
        $text = $tage === 0 ? "heute $was" : ($tage === 1 ? "vor 1 Tag $was" : "vor $tage Tagen $was");
        return ['tage' => $tage, 'rot' => $tage > self::GRENZE_TAGE, 'text' => $text];
    }

    /** Fertiges Etikett für die dunklen Packplatz-Seiten */
    public static function html(string $bestelltAm, ?string $versendetAm = null): string
    {
        $r = self::berechne($bestelltAm, $versendetAm);
        $stil = $r['rot'] ? 'color:#ff6b6b;font-weight:700' : 'color:#aaa';
        $titel = $r['rot'] ? ' title="Älter als ' . self::GRENZE_TAGE . ' Tage (14 Tage Widerrufsfrist + Postweg) – Widerruf vermutlich verspätet"' : '';
        return '<span style="' . $stil . '"' . $titel . '>' . htmlspecialchars($r['text']) . '</span>';
    }
}
