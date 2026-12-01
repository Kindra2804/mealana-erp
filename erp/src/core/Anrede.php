<?php
require_once __DIR__ . '/Database.php';

/**
 * Anrede der Kunden: „du“ oder „Sie“ (Einstellungen → System → Kundenansprache, Migration 268).
 * Gilt für alle Texte an Kunden: Mails, Belege, Kassenbon, Kundenanzeige, Shop-Statusnotizen.
 * Texte an Lieferanten, Partner, Händler und Mitarbeiter bleiben immer „Sie“.
 *
 * PHP:  Anrede::t('Deine Bestellung', 'Ihre Bestellung')
 * Twig: {{ a('Deine Bestellung', 'Ihre Bestellung') }}   (Mailer + PdfGenerator registrieren a())
 */
class Anrede
{
    private static ?bool $du = null;

    public static function du(): bool
    {
        if (self::$du === null) {
            try {
                $st = Database::getInstance()->prepare("SELECT wert FROM system_einstellungen WHERE schluessel = 'kunden_anrede'");
                $st->execute();
                self::$du = $st->fetchColumn() === 'du';
            } catch (Throwable $e) {
                self::$du = false;   // Tabelle/Einstellung fehlt (frische Installation) → „Sie“
            }
        }
        return self::$du;
    }

    /** du-Text oder Sie-Text, je nach Einstellung. */
    public static function t(string $du, string $sie): string
    {
        return self::du() ? $du : $sie;
    }

    /** Twig-Funktion a(du, sie) an einer Umgebung anmelden. Die Texte schreiben wir selbst → darf HTML enthalten. */
    public static function twigAnmelden(\Twig\Environment $twig): void
    {
        $twig->addFunction(new \Twig\TwigFunction('a', fn(string $du, string $sie) => self::t($du, $sie), ['is_safe' => ['html']]));
        $twig->addGlobal('du', self::du());
    }

    /** Nach dem Speichern der Einstellung im selben Aufruf neu lesen. */
    public static function zuruecksetzen(): void
    {
        self::$du = null;
    }
}
