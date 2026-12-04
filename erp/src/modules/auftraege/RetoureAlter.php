<?php

/**
 * Alter der Bestellung bei einer Retoure (Jacky 2026-12-04): rot ab 20 Tagen
 * (14 Tage Widerrufsfrist + Postweg) – dann ist ein Widerruf vermutlich verspätet.
 */
class RetoureAlter
{
    public const GRENZE_TAGE = 20;

    /** @return array{tage:int, rot:bool, text:string} */
    public static function berechne(string $bestelltAm, ?string $versendetAm = null): array
    {
        $tage = (int) (new DateTime(date('Y-m-d', strtotime($bestelltAm))))->diff(new DateTime('today'))->days;
        $text = $tage === 0 ? 'heute bestellt' : ($tage === 1 ? 'vor 1 Tag bestellt' : "vor $tage Tagen bestellt");
        if ($versendetAm) $text .= ', versendet ' . date('d.m.Y', strtotime($versendetAm));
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
