<?php
/**
 * Farbfamilie aus einem Farbnamen ableiten (ohne Datenbank) – für das Merkmal „Farbfamilie“ (Migration 269).
 *
 *   Farbfamilie::erkenne('0213 dunkelblau mélange')  -> ['ff_blau']
 *   Farbfamilie::erkenne('grau/hellblau mouliné')    -> ['ff_grau', 'ff_blau']
 *   Farbfamilie::erkenne('Kirschsorbet')             -> ['ff_rot']
 *   Farbfamilie::erkenne('Purple Rain')              -> ['ff_lila']
 *   Farbfamilie::erkenne('Möhrenkuchen')             -> ['ff_orange']
 *   Farbfamilie::erkenne('Zauberwald')               -> []   (nicht erkannt -> Liste zum Nachpflegen)
 *
 * Rückgabe = Symbol-Schlüssel der Merkmalwerte (merkmal_werte.symbol). Ab 3 Familien -> nur „bunt“.
 * Ablauf: Text klein, führende Farbnummern weg; dann die Stichwörter der Reihe nach suchen – ein Treffer wird
 * aus dem Text entfernt, damit Teilwörter nicht doppelt zählen („karotte“ ist orange, nicht rot).
 * Darum stehen zusammengesetzte/spezielle Wörter VOR den allgemeinen („rost“ vor „rot“, „türkis“ vor …).
 */
class Farbfamilie
{
    /** [Stichwort, Familie] – Reihenfolge ist wichtig (spezielle zuerst) */
    private const STICHWORTE = [
        // bunt
        ['regenbogen', 'bunt'], ['rainbow', 'bunt'], ['multicolor', 'bunt'], ['multi', 'bunt'], ['bunt', 'bunt'],
        ['mehrfarbig', 'bunt'], ['konfetti', 'bunt'], ['camouflage', 'bunt'], ['tutti', 'bunt'],
        // spezielle Wörter, die sonst falsch zerfallen
        ['karotte', 'orange'], ['möhre', 'orange'], ['rostrot', 'orange'], ['rost', 'orange'], ['terracotta', 'orange'],
        ['terrakotta', 'orange'], ['ziegel', 'rot'], ['wüstenrose', 'rosa'], ['rosenholz', 'rosa'], ['pfingstrose', 'rosa'],
        ['petrol', 'tuerkis'], ['türkis', 'tuerkis'], ['tuerkis', 'tuerkis'], ['turquoise', 'tuerkis'], ['turchese', 'tuerkis'],
        ['aqua', 'tuerkis'], ['acqua', 'tuerkis'], ['lagune', 'tuerkis'], ['karibik', 'tuerkis'], ['teal', 'tuerkis'],
        ['offwhite', 'weiss'], ['off white', 'weiss'], ['naturweiß', 'weiss'], ['wollweiß', 'weiss'], ['schneeweiß', 'weiss'],
        ['grünblau', 'tuerkis'], ['blaugrün', 'tuerkis'],
        // englisch/italienisch/französisch + Fantasienamen (aus den echten Farbnamen 2026-12-02)
        ['charcoal', 'grau'], ['periwinkle', 'blau'], ['sapphire', 'blau'], ['cobalt', 'blau'], ['azzurro', 'blau'],
        ['plum', 'lila'], ['lilla', 'lila'], ['mustard', 'gelb'], ['senape', 'gelb'], ['lemon', 'gelb'], ['citron', 'gelb'],
        ['limonade', 'gelb'], ['sunflower', 'gelb'], ['stroh', 'gelb'], ['cerise', 'rot'], ['cherry', 'rot'], ['chianti', 'rot'],
        ['geranie', 'rot'], ['mandarin', 'orange'], ['apple', 'gruen'], ['fern', 'gruen'], ['pinie', 'gruen'], ['eukalyptus', 'gruen'],
        ['minz', 'gruen'], ['pistache', 'gruen'], ['matcha', 'gruen'], ['malachit', 'gruen'], ['azalee', 'rosa'], ['cipria', 'rosa'],
        ['kaugummi', 'rosa'], ['candy', 'rosa'], ['kreide', 'weiss'], ['eierschale', 'beige'], ['sahara', 'beige'], ['panna', 'beige'],
        ['hautfarb', 'beige'], ['haut', 'beige'], ['shell', 'beige'], ['espresso', 'braun'], ['zeder', 'braun'], ['liver', 'braun'],
        ['ballerina', 'rosa'], ['azale', 'rosa'], ['seeschaum', 'gruen'], ['glacier', 'blau'],
        ['mahagoni', 'braun'], ['eiche', 'braun'], ['wood', 'braun'], ['terra', 'braun'],
        ['anthrazit', 'grau'], ['anthracite', 'grau'], ['graphit', 'grau'], ['schiefer', 'grau'],
        ['aubergine', 'lila'], ['brombeer', 'lila'], ['pflaume', 'lila'], ['orchidee', 'lila'],
        ['flamingo', 'rosa'], ['fuchsia', 'rosa'], ['fuchsie', 'rosa'], ['magenta', 'rosa'], ['zyklame', 'rosa'], ['cyclam', 'rosa'],
        ['himbeer', 'rot'], ['erdbeer', 'rot'], ['kirsch', 'rot'], ['bordeaux', 'rot'], ['burgund', 'rot'], ['cranberry', 'rot'],
        ['granat', 'rot'], ['rubin', 'rot'], ['tomate', 'rot'], ['karmin', 'rot'], ['scharlach', 'rot'], ['mohn', 'rot'],
        ['paprika', 'rot'], ['chili', 'rot'], ['feuer', 'rot'], ['weinrot', 'rot'], ['wein', 'rot'], ['wine', 'rot'], ['vino', 'rot'],
        ['schokolade', 'braun'], ['schoko', 'braun'], ['chocolate', 'braun'], ['choco', 'braun'], ['kaffee', 'braun'],
        ['mokka', 'braun'], ['cappuccino', 'braun'], ['kakao', 'braun'], ['kastanie', 'braun'], ['haselnuss', 'braun'],
        ['nougat', 'braun'], ['caramel', 'braun'], ['karamell', 'braun'], ['toffee', 'braun'], ['cognac', 'braun'], ['zimt', 'braun'],
        ['marone', 'braun'], ['tabak', 'braun'], ['bronze', 'braun'], ['schlamm', 'braun'], ['erde', 'braun'], ['holz', 'braun'],
        ['nuss', 'braun'],
        ['löwenzahn', 'gelb'], ['zitrone', 'gelb'], ['zitron', 'gelb'], ['limone', 'gelb'], ['senf', 'gelb'], ['curry', 'gelb'],
        ['ocker', 'gelb'], ['safran', 'gelb'], ['sonne', 'gelb'], ['honig', 'gelb'], ['banane', 'gelb'], ['butter', 'gelb'],
        ['mais', 'gelb'], ['messing', 'gelb'], ['gold', 'gelb'], ['yellow', 'gelb'], ['giallo', 'gelb'], ['gelb', 'gelb'],
        ['mandarine', 'orange'], ['tangerine', 'orange'], ['apricot', 'orange'], ['aprikose', 'orange'], ['pfirsich', 'orange'],
        ['peach', 'orange'], ['koralle', 'orange'], ['coral', 'orange'], ['kürbis', 'orange'], ['kupfer', 'orange'],
        ['melone', 'orange'], ['papaya', 'orange'], ['mango', 'orange'], ['lachs', 'orange'], ['orange', 'orange'],
        ['pistazie', 'gruen'], ['smaragd', 'gruen'], ['emerald', 'gruen'], ['salbei', 'gruen'], ['sage', 'gruen'],
        ['oliv', 'gruen'], ['khaki', 'gruen'], ['moos', 'gruen'], ['tanne', 'gruen'], ['flasche', 'gruen'], ['efeu', 'gruen'],
        ['reseda', 'gruen'], ['jade', 'gruen'], ['mint', 'gruen'], ['lime', 'gruen'], ['limette', 'gruen'], ['kiwi', 'gruen'],
        ['apfel', 'gruen'], ['avocado', 'gruen'], ['farn', 'gruen'], ['schilf', 'gruen'], ['army', 'gruen'], ['militär', 'gruen'],
        ['wald', 'gruen'], ['gras', 'gruen'], ['papagei', 'gruen'], ['linde', 'gruen'], ['green', 'gruen'], ['verde', 'gruen'],
        ['grün', 'gruen'], ['gruen', 'gruen'],
        ['navy', 'blau'], ['marine', 'blau'], ['jeans', 'blau'], ['denim', 'blau'], ['royal', 'blau'], ['azur', 'blau'],
        ['kobalt', 'blau'], ['himmel', 'blau'], ['indigo', 'blau'], ['ozean', 'blau'], ['ocean', 'blau'], ['atlantik', 'blau'],
        ['saphir', 'blau'], ['enzian', 'blau'], ['kornblume', 'blau'], ['nordsee', 'blau'], ['ciel', 'blau'], ['sky', 'blau'],
        ['blue', 'blau'], ['blu', 'blau'], ['blau', 'blau'],
        ['violett', 'lila'], ['violet', 'lila'], ['viola', 'lila'], ['purple', 'lila'], ['flieder', 'lila'], ['lavendel', 'lila'],
        ['lavender', 'lila'], ['lilac', 'lila'], ['amethyst', 'lila'], ['traube', 'lila'], ['malve', 'lila'], ['mauve', 'lila'],
        ['heide', 'lila'], ['veilchen', 'lila'], ['beere', 'lila'], ['berry', 'lila'], ['lila', 'lila'],
        ['altrosa', 'rosa'], ['puder', 'rosa'], ['blush', 'rosa'], ['nelke', 'rosa'], ['erika', 'rosa'], ['marshmallow', 'rosa'],
        ['pink', 'rosa'], ['rosé', 'rosa'], ['rosa', 'rosa'], ['rose', 'rosa'], ['rosen', 'rosa'],
        ['silber', 'grau'], ['silver', 'grau'], ['stahl', 'grau'], ['stein', 'grau'], ['nebel', 'grau'], ['asche', 'grau'],
        ['zement', 'grau'], ['beton', 'grau'], ['titan', 'grau'], ['platin', 'grau'], ['zinn', 'grau'], ['grey', 'grau'],
        ['gray', 'grau'], ['grigio', 'grau'], ['grau', 'grau'],
        ['schwarz', 'schwarz'], ['black', 'schwarz'], ['nero', 'schwarz'], ['ebenholz', 'schwarz'],
        ['ungefärbt', 'beige'], ['undyed', 'beige'], ['natur', 'beige'], ['ecru', 'beige'], ['écru', 'beige'], ['creme', 'beige'],
        ['crème', 'beige'], ['cream', 'beige'], ['vanille', 'beige'], ['elfenbein', 'beige'], ['ivory', 'beige'], ['sand', 'beige'],
        ['camel', 'beige'], ['kamel', 'beige'], ['taupe', 'beige'], ['mandel', 'beige'], ['marzipan', 'beige'], ['kitt', 'beige'],
        ['leinen', 'beige'], ['weizen', 'beige'], ['champagner', 'beige'], ['greige', 'beige'], ['beige', 'beige'],
        ['weiß', 'weiss'], ['weiss', 'weiss'], ['white', 'weiss'], ['bianco', 'weiss'],
        ['braun', 'braun'], ['brown', 'braun'],
        ['red', 'rot'], ['rosso', 'rot'], ['rot', 'rot'],
    ];

    /**
     * @return string[] Symbole (ff_blau …), leer = nicht erkannt
     */
    public static function erkenne(string $farbname): array
    {
        $t = mb_strtolower(trim($farbname));
        $t = preg_replace('/^\s*(fb\.?|nr\.?|farbe)?\s*[\d.,\/]+\s*/u', '', $t);   // „0213 …“, „Fb. 12 …“
        if ($t === '') return [];

        $familien = [];
        foreach (self::STICHWORTE as [$wort, $familie]) {
            if (mb_strpos($t, $wort) === false) continue;
            $familien[$familie] = true;
            $t = str_replace($wort, ' ', $t);
        }
        if (isset($familien['bunt']) || count($familien) >= 3) return ['ff_bunt'];
        return array_map(fn($f) => 'ff_' . $f, array_keys($familien));
    }
}
