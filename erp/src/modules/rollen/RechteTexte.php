<?php
/**
 * RechteTexte – Anzeigenamen für Rollen und Rechte.
 *
 * In der Datenbank bleiben die technischen Namen (superadmin, artikel.anlegen …),
 * weil der Code sie prüft. Für Menschen zeigen wir hier Klartext.
 * Unbekannte Rechte/Rollen (z. B. neu dazugekommen) fallen auf die
 * Beschreibung bzw. den technischen Namen zurück – es geht also nie etwas verloren.
 */
class RechteTexte
{
    /** Rollen: technischer Name => Anzeigename (wie im Online-Handbuch) */
    private const ROLLEN = [
        'superadmin' => 'Superadmin',
        'admin'      => 'Admin',
        'assistent'  => 'Assistent',
        'manager'    => 'Manager',
        'kassier'    => 'Kassier',
        'lager'      => 'Lager',
        'packplatz'  => 'Packplatz',
        'praktikant' => 'Praktikant',
        'readonly'   => 'Nur lesen',
        'mitarbeiter'=> 'Mitarbeiter',
    ];

    /** Bereiche (Teil vor dem Punkt) => Gruppenüberschrift */
    private const BEREICHE = [
        'api'                => 'Schnittstelle',
        'artikel'            => 'Artikel',
        'auftraege'          => 'Aufträge',
        'benutzer'           => 'Benutzer',
        'berichte'           => 'Berichte',
        'bestand'            => 'Bestand',
        'bestellwesen'       => 'Einkauf / Bestellungen',
        'buchhaltung'        => 'Buchhaltung',
        'dashboard'          => 'Dashboard',
        'einstellungen'      => 'Einstellungen',
        'inventur'           => 'Inventur',
        'inventurpositionen' => 'Inventur – Zählpositionen',
        'kasse'              => 'Kasse',
        'kunden'             => 'Kunden',
        'lager'              => 'Lager (Lagerorte)',
        'lieferanten'        => 'Lieferanten',
        'lizenz'             => 'Lizenz',
        'newsletter'         => 'Newsletter',
        'packplatz'          => 'Packplatz',
        'partner'            => 'Partner',
        'shopabgleich'       => 'Shop-Abgleich',
        'slider'             => 'Shop-Startseite',
        'system'             => 'System',
        'varianten'          => 'Varianten',
        'versand'            => 'Versand',
        'wareneingang'       => 'Wareneingang',
    ];

    /** Einzelne Rechte, deren Klartext nicht aus „Bereich + Tätigkeit“ entsteht */
    private const RECHTE = [
        'api.zugriff'            => 'Zugriff über die Schnittstelle (API)',
        'dashboard.zugriff'      => 'Dashboard sehen',
        'kasse.starten'          => 'An der Kasse verkaufen',
        'kasse.stoppen'          => 'Kasse schließen',
        'kasse.auszahlung'       => 'Geld auszahlen (Retoure bezahlter Aufträge)',
        'kasse.verwaltung'       => 'Kassen verwalten',
        'lizenz.verwalten'       => 'Lizenz verwalten',
        'newsletter.verwalten'   => 'Newsletter: Empfänger, Inhalte und Versand',
        'packplatz.starten'      => 'Am Packplatz arbeiten',
        'packplatz.stoppen'      => 'Packplatz schließen',
        'packplatz.retoure'      => 'Retouren erfassen',
        'packplatz.gutschrift'   => 'Gutschrift für Retouren auslösen',
        'shopabgleich.starten'   => 'Shop-Abgleich starten',
        'shopabgleich.stoppen'   => 'Shop-Abgleich stoppen',
        'slider.verwalten'       => 'Shop-Slider, Kacheln und Shop-Menü pflegen',
        'system.log'             => 'Protokoll (Aktivitäten) einsehen',
        'bestand.korrigieren'    => 'Bestand korrigieren (Inventur-Korrektur)',
        'wareneingang.buchen'    => 'Wareneingang buchen',
        'berichte.drucken'       => 'Berichte drucken',
    ];

    /** Tätigkeit (Teil nach dem Punkt) => Klartext */
    private const TAETIGKEITEN = [
        'anzeigen'   => 'ansehen',
        'anlegen'    => 'anlegen',
        'bearbeiten' => 'bearbeiten',
        'loeschen'   => 'löschen',
        'stornieren' => 'stornieren',
    ];

    public static function rolle(?string $name): string
    {
        if ($name === null || $name === '') return '–';
        return self::ROLLEN[strtolower($name)] ?? ucfirst($name);
    }

    public static function bereich(string $bereich): string
    {
        return self::BEREICHE[$bereich] ?? ucfirst($bereich);
    }

    /** Klartext eines Rechts, z. B. artikel.anlegen → „Artikel anlegen“ */
    public static function recht(string $name, ?string $beschreibung = null): string
    {
        if (isset(self::RECHTE[$name])) return self::RECHTE[$name];
        [$bereich, $taetigkeit] = array_pad(explode('.', $name, 2), 2, '');
        if (isset(self::TAETIGKEITEN[$taetigkeit])) {
            return self::bereich($bereich) . ' ' . self::TAETIGKEITEN[$taetigkeit];
        }
        return $beschreibung !== null && $beschreibung !== '' ? self::ersterGross($beschreibung) : $name;
    }

    private static function ersterGross(string $s): string
    {
        return mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
    }
}
