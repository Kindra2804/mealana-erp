<?php
/**
 * Datensatzbeschreibung zum Kassen-Datenexport für die Betriebsprüfung (§ 131 BAO).
 *
 * Eine Quelle für drei Ausgaben:
 *  - Datensatzbeschreibung.txt im Export-ZIP (PruefExportService)
 *  - die Tabellen im Online-Handbuch, Kapitel „Finanzprüfung“ (tools/handbuch/pruefung_abschnitte.php)
 *  - die Prüfung erp/tests/pruef_export_beschreibung_test.php: jede exportierte Spalte braucht hier
 *    einen Text. Neue Spalte in einer Kassentabelle → Test schlägt an → hier beschreiben.
 *
 * Datentypen werden nicht hier gepflegt, sondern beim Export aus der Datenbank gelesen (typText()).
 */
class PruefExportBeschreibung
{
    /**
     * Datei (ohne .csv) => ['titel', 'tabelle' (Quelle der Datentypen), 'inhalt', 'spalten' => [Name => Bedeutung]]
     * Reihenfolge = Reihenfolge im Export.
     */
    public const DATEIEN = [
        'kassen' => [
            'titel'   => 'Kassen',
            'tabelle' => 'kassen',
            'inhalt'  => 'Stammdaten der Kassen. Eine Zeile je Kasse, auch inaktive Kassen.',
            'spalten' => [
                'id'                 => 'Interner Schlüssel der Kasse (Verweis kasse_id in allen anderen Dateien)',
                'name'               => 'Bezeichnung der Kasse',
                'kasse_nr'           => 'Kassennummer, Vorsilbe der Belegnummern (z. B. K1)',
                'lager_id'           => 'Lager, aus dem die Kasse verkauft (interner Schlüssel)',
                'modus'              => 'online = Kasse am Server, offline = Messe-/Offline-Kasse',
                'ausgabe_format'     => 'Belegausgabe: 80mm-Bondrucker, A4 oder Auswahl nach der Zahlung',
                'rksv_kassen_id'     => 'Kassenidentifikationsnummer nach RKSV (bei FinanzOnline gemeldet)',
                'bfr_url'            => 'Netzwerkadresse der Signatureinrichtung (BFR) dieser Kasse',
                'bfr_umsatzzaehler'  => 'Stand des Umsatzzählers laut Kasse in EUR (zur Kontrolle, maßgeblich ist der Zähler im BFR)',
                'bfr_aktiv_seit'     => 'Beginn der Signierung (Inbetriebnahme der Signatureinrichtung)',
                'aktiv'              => '1 = Kasse in Verwendung, 0 = stillgelegt',
                'bon_logo'           => '1 = Logo auf dem Bon drucken',
                'erstellt_am'        => 'Anlagezeitpunkt der Kasse',
            ],
        ],
        'rksv_registrierungen' => [
            'titel'   => 'RKSV-Registrierungen',
            'tabelle' => 'bfr_kassen_registrierungen',
            'inhalt'  => 'Protokoll der Inbetriebnahme je Kasse (Meldung Signaturerstellungseinheit und Kasse bei FinanzOnline, Prüfung des Startbelegs). Die Meldung selbst erfolgt im Programm der Signatureinrichtung.',
            'spalten' => [
                'id'                         => 'Laufende Nummer',
                'kasse_id'                   => 'Kasse → kassen.csv',
                'rksv_kassen_id'             => 'Gemeldete Kassenidentifikationsnummer',
                'bfr_url'                    => 'Netzwerkadresse der Signatureinrichtung bei der Registrierung',
                'uid_nummer'                 => 'UID-Nummer, auf die das Signaturzertifikat lautet',
                'vertrauensdiensteanbieter'  => 'Kennung des Vertrauensdiensteanbieters (z. B. AT1 = A-Trust)',
                'zertifikat_seriennr_dez'    => 'Seriennummer des Signaturzertifikats, dezimal',
                'zertifikat_seriennr_hex'    => 'Seriennummer des Signaturzertifikats, hexadezimal',
                'zertifikat_gemeldet_am'     => 'Zeitpunkt der Meldung der Signaturerstellungseinheit',
                'zertifikat_gueltig_bis'     => 'Ablaufdatum des Zertifikats',
                'kasse_gemeldet_am'          => 'Zeitpunkt der Meldung der Kasse',
                'startbeleg_geprueft_am'     => 'Zeitpunkt der Prüfung des Startbelegs',
                'startbeleg_inhalt'          => 'Inhalt (QR-Code-Daten) des Startbelegs',
                'abgeschlossen_am'           => 'Registrierung abgeschlossen am',
                'benutzer_id'                => 'Durchgeführt von → benutzer.csv',
                'erstellt_am'                => 'Anlagezeitpunkt des Eintrags',
            ],
        ],
        'bons' => [
            'titel'   => 'Belege',
            'tabelle' => 'kassen_bons',
            'inhalt'  => 'Alle Belege der Kasse im Zeitraum: Verkauf, Storno, Zahlbelege für offene Rechnungen und die Belege der Tagesabschlüsse (Z-Bon) und Zwischenberichte (X-Bon). Ein Storno ist ein eigener Beleg mit negativen Beträgen; der stornierte Beleg bleibt unverändert erhalten.',
            'spalten' => [
                'id'                       => 'Interner Schlüssel des Belegs (Verweis bon_id)',
                'bon_nr'                   => 'Belegnummer. Verkauf: <Kasse>-<Jahr>-<laufende Nr.>, Storno: <Kasse>-S-<Jahr>-<laufende Nr.> (gleicher Zähler wie Verkauf, je Kasse und Jahr fortlaufend), Z-Bon: <Kasse>-Z-<Nr.> (eigener Zähler), X-Bon: <Kasse>-X-<Datum>-<Uhrzeit>',
                'typ'                      => 'verkauf, storno, x_bon (Zwischenbericht), z_bon (Tagesabschluss)',
                'kasse_id'                 => 'Kasse → kassen.csv',
                'auftrag_id'               => 'Zugehöriger Auftrag im Warenwirtschaftssystem (interner Spiegel-Auftrag, kein eigener Beleg)',
                'kunden_id'                => 'Kunde (interner Schlüssel, leer = Laufkunde). Kundendaten sind aus Datenschutzgründen nicht im Export.',
                'zahlungsart'              => 'bar, karte_extern (Bankomat/Kreditkarte über externes Terminal), gutschein, gutschein_ausgabe (Erstattung als Gutschein), kombi (Aufteilung, siehe bar_betrag/karten_betrag/gutschein_betrag)',
                'bruttobetrag'             => 'Belegsumme brutto in EUR (inkl. Fremd- und Spendenanteil)',
                'fremd_betrag'             => 'Darin enthaltener Verkauf im Namen und auf Rechnung eines Partners (Fremdrechnung, nicht eigener Umsatz)',
                'spende_betrag'            => 'Darin enthaltene Spende (durchlaufend, nicht eigener Umsatz)',
                'spende_bar'               => 'Bar erhaltener Spendenanteil (kommt nicht in den Kassenstand, sondern in die Spendenlade)',
                'gegeben'                  => 'Vom Kunden gegebener Betrag (Barzahlung)',
                'rueckgeld'                => 'Ausbezahltes Rückgeld',
                'bar_betrag'               => 'Baranteil bei Kombi- oder Gutscheinzahlung',
                'karten_betrag'            => 'Kartenanteil bei Kombizahlung',
                'gutschein_code'           => 'Code des eingelösten Gutscheins',
                'gutschein_id'             => 'Eingelöster bzw. ausgegebener Gutschein → gutscheine.csv',
                'gutschein_betrag'         => 'Mit Gutschein bezahlter Betrag',
                'rksv_signatur'            => 'Ergebnis der Signatureinrichtung je Beleg (signierter Beleg bzw. Kennzeichnung „Sicherheitseinrichtung ausgefallen“). Leer bei X-/Z-Bon (nicht signaturpflichtig) und bei Belegen vor bfr_aktiv_seit.',
                'rksv_qr'                  => 'Inhalt des maschinenlesbaren Codes (QR-Code) laut RKSV, wie auf dem Beleg gedruckt',
                'steuer_a'                 => 'RKSV-Steuergruppe A: Bruttobetrag mit Normalsteuersatz 20 %',
                'steuer_b'                 => 'RKSV-Steuergruppe B: Bruttobetrag mit ermäßigtem Satz 10 %',
                'steuer_c'                 => 'RKSV-Steuergruppe C: Bruttobetrag mit ermäßigtem Satz 13 %',
                'steuer_d'                 => 'RKSV-Steuergruppe D: Bruttobetrag mit 0 % (steuerfrei, z. B. Zahlbelege, Gutscheinverkauf)',
                'steuer_e'                 => 'RKSV-Steuergruppe E: Bruttobetrag mit besonderem Steuersatz',
                'signiert_am'              => 'Zeitpunkt der Signatur',
                'benutzer_id'              => 'Kassier → benutzer.csv',
                'erstellt_am'              => 'Belegdatum und -uhrzeit',
                'storniert'                => '1 = dieser Beleg wurde durch einen Storno-Beleg aufgehoben',
                'storno_von_id'            => 'Nur bei Storno-Belegen: der stornierte Beleg → bons.csv id',
                'gedruckt'                 => '1 = Beleg wurde gedruckt',
                'notiz'                    => 'Vermerk auf dem Beleg (z. B. „Nacherfassung Messe-Beleg Nr. …“)',
                'web_auftrag_id'           => 'An der Kasse abgeholter bzw. bezahlter Online-Auftrag (interner Schlüssel)',
                'messe_sync_id'            => 'Nacherfassung einer Messe → messen.csv',
                'handbeleg_nr'             => 'Nummer des nacherfassten Handbelegs bzw. Handgeräte-Belegs',
                'handbeleg_datum'          => 'Datum des nacherfassten Handbelegs',
                'paperless_hochgeladen_am' => 'Beleg wurde elektronisch (QR-Code zum Abholen) bereitgestellt am',
                'paperless_abgerufen_am'   => 'Erster Abruf des elektronischen Belegs durch den Kunden',
            ],
        ],
        'bon_positionen' => [
            'titel'   => 'Belegpositionen',
            'tabelle' => 'kassen_bon_positionen',
            'inhalt'  => 'Einzelne Zeilen jedes Belegs aus bons.csv (handelsübliche Bezeichnung, Menge, Preis). Zeilensumme = menge × einzelpreis_brutto × (1 − rabatt_prozent/100).',
            'spalten' => [
                'id'                  => 'Laufende Nummer',
                'bon_id'              => 'Beleg → bons.csv',
                'block'               => 'Art der Zeile: auftrag (Ware eines abgeholten Auftrags), addon (zusätzlich verkauft), storno, retour (Rückgabe, negative Menge), gutschein_kauf (Gutschein verkauft), gutschein_verkauf, zahlung (Zahlung auf offene Rechnung, 0 %)',
                'web_auftrag_id'      => 'Zugehöriger Online-Auftrag (interner Schlüssel)',
                'fremd_beleg_nr'      => 'Bezahlte Fremdrechnung (z. B. Rechnungsnummer aus dem Vorgängersystem)',
                'artikel_id'          => 'Artikel (interner Schlüssel; leer bei freier Eingabe)',
                'artikel_gruppe_id'   => 'Warengruppe mit Erlöskonto → artikelgruppen.csv',
                'partner_id'          => 'Partner bei Partnerware → partner.csv',
                'partner_modus'       => 'kommission, fremdrechnung (im Namen des Partners) oder spende',
                'bezeichnung'         => 'Handelsübliche Bezeichnung wie auf dem Beleg',
                'ean'                 => 'EAN/GTIN des Artikels',
                'menge'               => 'Menge (negativ bei Rückgabe/Storno)',
                'einzelpreis_brutto'  => 'Einzelpreis brutto in EUR',
                'preis_vorher_brutto' => 'Ursprünglicher Einzelpreis vor Aktion oder Preisänderung an der Kasse',
                'mengen_aktion_id'    => 'Angewendete Mengen-Aktion (z. B. „3 für 2“)',
                'aktion_hinweis'      => 'Text der Aktion wie auf dem Beleg',
                'rabatt_prozent'      => 'Rabatt in Prozent auf diese Zeile (Zeilen- oder Bonrabatt)',
                'steuer_prozent'      => 'Umsatzsteuersatz in Prozent',
                'charge'              => 'Charge (Färbepartie) des verkauften Garns',
                'sort_order'          => 'Reihenfolge der Zeile auf dem Beleg',
                'artikelnummer'       => 'Artikelnummer (aus dem Artikelstamm dazugelesen)',
            ],
        ],
        'bon_auftraege' => [
            'titel'   => 'Beleg ↔ Auftrag',
            'tabelle' => 'kassen_bon_auftraege',
            'inhalt'  => 'Welche Aufträge mit einem Beleg abgeholt oder bezahlt wurden (Sammelabholung: mehrere Aufträge auf einem Beleg).',
            'spalten' => [
                'id'             => 'Laufende Nummer',
                'bon_id'         => 'Beleg → bons.csv',
                'auftrag_id'     => 'Auftrag (interner Schlüssel)',
                'vorher_bezahlt' => '1 = Auftrag war schon bezahlt (z. B. online), an der Kasse nur übergeben',
            ],
        ],
        'kassenbuch' => [
            'titel'   => 'Kassenbuch',
            'tabelle' => 'kassenbuch',
            'inhalt'  => 'Bargeldbewegungen ohne Verkauf: Anfangsbestand, Einlagen, Entnahmen (Kassensturzfähigkeit).',
            'spalten' => [
                'id'          => 'Laufende Nummer',
                'typ'         => 'anfangsbestand, einlage, entnahme',
                'betrag'      => 'Betrag in EUR',
                'notiz'       => 'Grund / Vermerk',
                'kasse_id'    => 'Kasse → kassen.csv',
                'bon_id'      => 'Zugehöriger Beleg, falls vorhanden → bons.csv',
                'benutzer_id' => 'Erfasst von → benutzer.csv',
                'erstellt_am' => 'Zeitpunkt',
            ],
        ],
        'abschluesse' => [
            'titel'   => 'Tagesabschlüsse',
            'tabelle' => 'kassen_abschluesse',
            'inhalt'  => 'Tagesabschlüsse (Z) und Zwischenberichte (X). Ein Z-Abschluss umfasst lückenlos die Zeit seit dem vorigen Z-Abschluss; für denselben Zeitraum ist kein zweiter möglich. Die Spalte daten enthält alle Abschlusswerte als JSON (Kennzahlen, Zahlungsarten, Steuer je Satz, Umsatz je Warengruppe, erste/letzte Belegnummer, Nacherfassungen, Partnerumsätze).',
            'spalten' => [
                'id'            => 'Laufende Nummer',
                'bon_id'        => 'Beleg des Abschlusses (Z-/X-Bon) → bons.csv',
                'kasse_id'      => 'Kasse → kassen.csv',
                'kassierer_id'  => 'Erstellt von → benutzer.csv',
                'typ'           => 'z = Tagesabschluss, x = Zwischenbericht',
                'datum'         => 'Abschlusstag',
                'bis_zeitpunkt' => 'Ende des abgeschlossenen Zeitraums',
                'kassenstand'   => 'Gezählter bzw. errechneter Kassenstand in EUR',
                'daten'         => 'Vollständige Abschlusswerte als JSON (siehe Inhalt)',
                'erstellt_am'   => 'Zeitpunkt der Erstellung',
            ],
        ],
        'nullbelege' => [
            'titel'   => 'Nullbelege',
            'tabelle' => 'bfr_nullbelege',
            'inhalt'  => 'Signierte Nullbelege (Monatsbeleg und manuell ausgelöste Kontroll-Nullbelege). Start-, Jahres- und Sammelbelege erstellt die Signatureinrichtung selbst; sie stehen im DEP.',
            'spalten' => [
                'id'               => 'Laufende Nummer',
                'kasse_id'         => 'Kasse → kassen.csv',
                'monat'            => 'Monat, für den der Nullbeleg gilt (JJJJ-MM)',
                'beleg_nr'         => 'Belegnummer (eigener Nummernkreis)',
                'ausgeloest_durch' => 'automatisch (Monatsbeleg) oder manuell',
                'rksv_signatur'    => 'Ergebnis der Signatureinrichtung',
                'rksv_qr'          => 'Inhalt des QR-Codes laut RKSV',
                'benutzer_id'      => 'Ausgelöst von → benutzer.csv (leer = automatisch)',
                'erstellt_am'      => 'Zeitpunkt',
                'signiert_am'      => 'Zeitpunkt der Signatur',
            ],
        ],
        'rksv_ausfaelle' => [
            'titel'   => 'Ausfälle der Signatureinrichtung',
            'tabelle' => 'bfr_ausfaelle',
            'inhalt'  => 'Zeiträume, in denen die Signatureinrichtung nicht erreichbar oder ausgefallen war (Ausfall-Episoden).',
            'spalten' => [
                'id'                  => 'Laufende Nummer (Verweis ausfall_id)',
                'kasse_id'            => 'Kasse → kassen.csv',
                'erste_erkennung_am'  => 'Beginn des Ausfalls (erste Erkennung)',
                'letzte_erkennung_am' => 'Letzte Erkennung während des Ausfalls',
                'geloest_am'          => 'Ende des Ausfalls (leer = noch offen)',
                'anzahl_ereignisse'   => 'Anzahl der Ereignisse → rksv_ausfall_ereignisse.csv',
            ],
        ],
        'rksv_ausfall_ereignisse' => [
            'titel'   => 'Ausfall-Ereignisse',
            'tabelle' => 'bfr_ausfall_ereignisse',
            'inhalt'  => 'Einzelereignisse je Ausfall mit den betroffenen Belegnummern.',
            'spalten' => [
                'id'              => 'Laufende Nummer',
                'ausfall_id'      => 'Ausfall → rksv_ausfaelle.csv',
                'typ'             => 'dienst_nicht_erreichbar oder sicherheitseinrichtung_ausgefallen',
                'bon_nr'          => 'Betroffene Belegnummer',
                'anzahl_versuche' => 'Anzahl der Signaturversuche',
                'aufgetreten_am'  => 'Zeitpunkt',
            ],
        ],
        'messen' => [
            'titel'   => 'Messe-Einsätze',
            'tabelle' => 'kassen_messe_sync',
            'inhalt'  => 'Einsätze außerhalb des Geschäfts: elektronisch (Offline-Kasse mit eigener Signatureinrichtung), papier (Handbelege, danach einzeln nacherfasst) und mobil (Handgerät ohne Signatureinrichtung, Belege danach nacherfasst, siehe messe_mobilbelege.csv).',
            'spalten' => [
                'id'                    => 'Laufende Nummer (Verweis messe_sync_id)',
                'kasse_id'              => 'Kasse → kassen.csv',
                'lager_id'              => 'Messelager (interner Schlüssel)',
                'typ'                   => 'pre = Vorbereitung, post = Rückkehr',
                'variante'              => 'elektronisch, papier oder mobil',
                'status'                => 'vorbereitet, abgeschlossen, fehler',
                'artikel_count'         => 'Anzahl mitgenommener Artikel',
                'bon_count'             => 'Anzahl Belege',
                'umsatz'                => 'Umsatz in EUR',
                'notiz'                 => 'Vermerk',
                'differenz_begruendung' => 'Begründung einer Differenz beim Messe-Abschluss',
                'benutzer_id'           => 'Durchgeführt von → benutzer.csv',
                'erstellt_am'           => 'Angelegt am',
                'abgeschlossen_am'      => 'Abgeschlossen am',
                'rueckkehr_am'          => 'Rückkehr gebucht am',
            ],
        ],
        'messe_mobilbelege' => [
            'titel'   => 'Handgeräte-Belege (Messe)',
            'tabelle' => 'kassen_messe_mobilbelege',
            'inhalt'  => 'Belege, die auf einer Messe am Handgerät ohne Signatureinrichtung erteilt wurden, fortlaufend nummeriert je Messe und Gerät. Jeder Beleg wird danach in der Kasse als signierter Beleg nacherfasst (Verweis bon_id, dort handbeleg_nr).',
            'spalten' => [
                'id'              => 'Laufende Nummer',
                'sync_id'         => 'Messe → messen.csv',
                'beleg_nr'        => 'Belegnummer am Handgerät',
                'geraet'          => 'Gerätekennung',
                'beleg_zeit'      => 'Zeitpunkt des Verkaufs am Handgerät',
                'zahlungsart'     => 'bar oder karte_extern',
                'bruttobetrag'    => 'Belegsumme brutto in EUR',
                'daten'           => 'Vollständiger Beleg vom Handgerät als JSON (Positionen, Preise, Steuer)',
                'hochgeladen_am'  => 'Vom Handgerät übertragen am',
                'hochgeladen_von' => 'Übertragen von → benutzer.csv',
                'bon_id'          => 'Nacherfasster, signierter Beleg → bons.csv',
                'nacherfasst_am'  => 'Nacherfasst am',
            ],
        ],
        'gutschein_buchungen' => [
            'titel'   => 'Gutschein-Buchungen',
            'tabelle' => 'gutschein_transaktionen',
            'inhalt'  => 'Bewegungen auf Gutscheinen, die von einem Beleg dieses Exports ausgelöst wurden (Verkauf, Einlösung, Erstattung).',
            'spalten' => [
                'id'            => 'Laufende Nummer',
                'gutschein_id'  => 'Gutschein → gutscheine.csv',
                'auftrag_id'    => 'Zugehöriger Auftrag (interner Schlüssel)',
                'kassen_bon_id' => 'Beleg → bons.csv',
                'betrag'        => 'Betrag in EUR: negativ = Einlösung, positiv = Aufladung/Erstattung',
                'kanal'         => 'kasse, erp oder woocommerce (Online-Shop)',
                'notiz'         => 'Vermerk',
                'benutzer_id'   => 'Gebucht von → benutzer.csv',
                'erstellt_am'   => 'Zeitpunkt',
            ],
        ],
        'gutscheine' => [
            'titel'   => 'Gutscheine',
            'tabelle' => 'gutscheine',
            'inhalt'  => 'Gutscheine, die in den Belegen oder Gutschein-Buchungen dieses Exports vorkommen (ohne Empfängerdaten).',
            'spalten' => [
                'id'                  => 'Interner Schlüssel (Verweis gutschein_id)',
                'code'                => 'Gutschein-Code',
                'betrag'              => 'Ausgestellter Betrag in EUR',
                'restguthaben'        => 'Aktuelles Restguthaben in EUR (Stand beim Export)',
                'gueltig_bis'         => 'Gültig bis',
                'status'              => 'aktiv, teilweise, eingeloest, abgelaufen, storniert',
                'kanal_erstellt'      => 'Wo ausgestellt: kasse, erp, woocommerce, manuell',
                'auftrag_id_ursprung' => 'Auftrag/Beleg, aus dem der Gutschein entstand (Kauf oder Erstattung)',
                'erstellt_am'         => 'Ausgestellt am',
            ],
        ],
        'protokoll' => [
            'titel'   => 'Protokoll (Journal der Kasse)',
            'tabelle' => 'aktivitaeten',
            'inhalt'  => 'Fortlaufendes, im Programm nicht änderbares Protokoll aller Kassenvorgänge, auch derjenigen, die zu keinem Beleg geführt haben: abgebrochene Bons (mit Positionen und Betrag), gelöschte geparkte Bons, Öffnen der Kassenlade ohne Verkauf, Stornos, Kassenbuch, Tagesabschlüsse, Freigaben per Manager-PIN, Ausfälle der Signatureinrichtung, Registrierung, Exporte.',
            'spalten' => [
                'id'               => 'Laufende Nummer (fortlaufend über das ganze System)',
                'erstellt_am'      => 'Zeitpunkt',
                'benutzer_id'      => 'Benutzer → benutzer.csv',
                'aktion'           => 'Vorgang, z. B. kasse.bon.erstellt, kasse.bon.storniert, kasse.bon_abbrechen, kasse.bon_geparkt, kasse.bon_geparkt_geholt, kasse.kassenlade, kasse.kassenbuch.einlage/entnahme, kasse.z_bon, kasse.bfr.ausfall_begonnen/geloest, manager_override, kasse.rksv.dep_export, kasse.rksv.pruefexport',
                'referenz_tabelle' => 'Bezugstabelle: kassen → kassen.csv, kassen_bons → bons.csv, kassen_abschluesse → abschluesse.csv, bfr_ausfaelle → rksv_ausfaelle.csv',
                'referenz_id'      => 'Schlüssel in der Bezugstabelle',
                'details'          => 'Einzelheiten als JSON (bei kasse.bon_abbrechen: quelle, summe, positionen mit Artikelnummer, Bezeichnung, Menge, Summe)',
                'stufe'            => 'info, warn, error',
            ],
        ],
        'artikelgruppen' => [
            'titel'   => 'Warengruppen',
            'tabelle' => 'artikel_gruppen',
            'inhalt'  => 'Warengruppen mit Erlöskonto (Schlüssel artikel_gruppe_id in bon_positionen.csv).',
            'spalten' => [
                'id'                      => 'Interner Schlüssel',
                'konto_nr'                => 'Erlöskonto in der Buchhaltung',
                'name'                    => 'Bezeichnung',
                'standard_steuer_prozent' => 'Üblicher Steuersatz der Gruppe',
                'aktiv'                   => '1 = in Verwendung',
            ],
        ],
        'benutzer' => [
            'titel'   => 'Benutzer',
            'tabelle' => 'benutzer',
            'inhalt'  => 'Benutzer und Kassiere (ohne Passwörter).',
            'spalten' => [
                'id'           => 'Interner Schlüssel (Verweis benutzer_id, kassierer_id)',
                'username'     => 'Anmeldename',
                'formularname' => 'Angezeigter Name',
                'aktiv'        => '1 = aktiv, 0 = gesperrt (Benutzer werden nie gelöscht)',
            ],
        ],
        'partner' => [
            'titel'   => 'Partner',
            'tabelle' => 'partner',
            'inhalt'  => 'Partner, deren Ware an der Kasse verkauft wird (Kommission, Verkauf im fremden Namen, Spende).',
            'spalten' => [
                'id'               => 'Interner Schlüssel (Verweis partner_id)',
                'name'             => 'Name',
                'typ'              => 'fremdrechnung, kommission oder spende',
                'uid_nummer'       => 'UID-Nummer des Partners',
                'kleinunternehmer' => '1 = Partner ist Kleinunternehmer',
            ],
        ],
    ];

    /** Lesbarer Datentyp aus der Spaltendefinition (information_schema.COLUMN_TYPE). */
    public static function typText(?string $t): string
    {
        if ($t === null || $t === '') return 'Text';
        $t = strtolower($t);
        if (preg_match('/^tinyint\(1\)/', $t))                 return '0/1';
        if (preg_match('/^(tiny|small|medium|big)?int/', $t))   return 'Ganzzahl';
        if (preg_match('/^decimal\(\d+,(\d+)\)/', $t, $m))      return 'Zahl, ' . $m[1] . ' Nachkommastellen, Dezimalpunkt';
        if (str_starts_with($t, 'datetime') || str_starts_with($t, 'timestamp')) return 'Datum/Zeit JJJJ-MM-TT hh:mm:ss';
        if ($t === 'date')                                      return 'Datum JJJJ-MM-TT';
        if (preg_match('/^char\((\d+)\)/', $t, $m))             return 'Text (' . $m[1] . ')';
        if (preg_match('/^varchar\((\d+)\)/', $t, $m))          return 'Text (bis ' . $m[1] . ')';
        if (str_starts_with($t, 'enum'))                        return 'Auswahlwert';
        if (str_contains($t, 'text'))                           return 'Text (lang)';
        return $t;
    }

    /**
     * Spaltentypen je Quelltabelle aus der Datenbank: [tabelle => [spalte => COLUMN_TYPE]].
     */
    public static function spaltenTypen(PDO $db): array
    {
        $tabellen = array_unique(array_column(self::DATEIEN, 'tabelle'));
        $platz    = implode(',', array_fill(0, count($tabellen), '?'));
        $st = $db->prepare("SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS
                            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ($platz)");
        $st->execute(array_values($tabellen));
        $typen = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $typen[$r['TABLE_NAME']][$r['COLUMN_NAME']] = $r['COLUMN_TYPE'];
        }
        return $typen;
    }

    /** Typ einer Export-Spalte; berechnete Spalten (artikelnummer) kommen aus dem Artikelstamm. */
    public static function typFuer(array $typen, string $datei, string $spalte): string
    {
        $tab = self::DATEIEN[$datei]['tabelle'] ?? '';
        if (isset($typen[$tab][$spalte])) return self::typText($typen[$tab][$spalte]);
        return 'Text';
    }

    /**
     * Datensatzbeschreibung als Text für das ZIP. $spaltenJeDatei = tatsächlich exportierte Spalten.
     */
    public static function alsText(array $spaltenJeDatei, array $typen): string
    {
        $t  = "DATENSATZBESCHREIBUNG\r\n";
        $t .= "Kassen-Datenexport für die Betriebsprüfung (§ 131 BAO)\r\n";
        $t .= str_repeat('=', 54) . "\r\n\r\n";
        $t .= "Allgemein\r\n---------\r\n";
        $t .= "- Je Datei eine Tabelle, Zeichensatz UTF-8 mit BOM, Trennzeichen TAB, Textbegrenzer \" (nur wenn nötig),\r\n";
        $t .= "  Zeilenende LF, erste Zeile = Spaltennamen. Öffnen z. B. mit Excel (Daten → Aus Text/CSV) oder IDEA.\r\n";
        $t .= "- Werte unverändert aus der Datenbank: Dezimalpunkt, Beträge in EUR brutto, Datum JJJJ-MM-TT,\r\n";
        $t .= "  Datum/Zeit JJJJ-MM-TT hh:mm:ss (österreichische Ortszeit), leeres Feld = kein Wert.\r\n";
        $t .= "- „→ datei.csv“ bedeutet: Schlüssel auf die Spalte id dieser Datei.\r\n\r\n";
        foreach ($spaltenJeDatei as $datei => $spalten) {
            $d = self::DATEIEN[$datei] ?? null;
            if (!$d) continue;
            $t .= str_repeat('-', 54) . "\r\n";
            $t .= $datei . '.csv – ' . $d['titel'] . "\r\n";
            $t .= self::umbrechen($d['inhalt'], 100, '') . "\r\n\r\n";
            $breite = max(array_map('mb_strlen', $spalten ?: ['x']));
            foreach ($spalten as $sp) {
                $text = ($d['spalten'][$sp] ?? '(ohne Beschreibung)') . ' [' . self::typFuer($typen, $datei, $sp) . ']';
                $t .= '  ' . str_pad($sp, $breite + 2) . self::umbrechen($text, 100 - $breite - 4, str_repeat(' ', $breite + 4)) . "\r\n";
            }
            $t .= "\r\n";
        }
        return $t;
    }

    private static function umbrechen(string $text, int $breite, string $einzug): string
    {
        $zeilen = [];
        $zeile  = '';
        foreach (preg_split('/\s+/u', trim($text)) as $wort) {
            if ($zeile !== '' && mb_strlen($zeile) + 1 + mb_strlen($wort) > $breite) {
                $zeilen[] = $zeile;
                $zeile = $wort;
            } else {
                $zeile = $zeile === '' ? $wort : $zeile . ' ' . $wort;
            }
        }
        if ($zeile !== '') $zeilen[] = $zeile;
        return implode("\r\n" . $einzug, $zeilen);
    }
}
