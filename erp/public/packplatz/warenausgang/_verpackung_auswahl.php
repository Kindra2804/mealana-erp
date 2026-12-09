<?php
/**
 * Baustein „Welche Verpackung?“ für die Fenster „Paket fertig“ und „Teillieferung“ (scan.php).
 * Erwartet: $vpListe (aktive Verpackungen, häufigste zuerst), $vpPraefix ('vp' | 'vptl'), $vpPflicht.
 * Klick auf eine Kachel = +1, „−“ = eins weniger. Auswahl liest packplatz_scan.js (vpAuswahl()).
 */
?>
<div class="vp-auswahl" id="<?= $vpPraefix ?>-auswahl" style="margin-bottom:18px">
    <label style="display:block;font-size:13px;color:#aaa;margin-bottom:6px">
        Verpackung<?= $vpPflicht ? ' <span style="color:#00b4d8">(Pflicht)</span>' : ' (antippen, mehrfach = mehrere Stück)' ?>:
    </label>
    <div style="display:flex;flex-wrap:wrap;gap:8px">
        <?php foreach ($vpListe as $vp):
            $bestand = (float)$vp['bestand']; ?>
            <div class="vp-kachel" data-id="<?= (int)$vp['id'] ?>" data-menge="0" onclick="vpKachelPlus(this)">
                <div class="vp-kachel-name"><?= htmlspecialchars($vp['name']) ?></div>
                <div class="vp-kachel-bestand" style="<?= $bestand <= 0 ? 'color:#ef5350' : '' ?>">Bestand <?= Menge::text($bestand) ?></div>
                <div class="vp-kachel-menge"></div>
                <button type="button" class="vp-kachel-minus" onclick="event.stopPropagation();vpKachelMinus(this.parentElement)" title="eins weniger">−</button>
            </div>
        <?php endforeach; ?>
    </div>
</div>
