<?php
// Signierte Nullbelege mit QR-Code anzeigen und drucken – vor allem für den Jahresbeleg:
// Nullbeleg am letzten Verkaufstag des Jahres erstellen, hier drucken, bis 15. Februar mit der
// BMF-App „Belegcheck“ scannen (RKSV § 8). Aufruf aus Kasse → RKSV.
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/core/QrCode.php';

$db      = Database::getInstance();
$kasseId = isset($_GET['kasse_id']) && $_GET['kasse_id'] !== '' ? (int)$_GET['kasse_id'] : null;
$druckId = (int)($_GET['druck'] ?? 0);

if ($druckId) {
    // Druckansicht eines einzelnen Nullbelegs (80 mm, wie ein Bon)
    $st = $db->prepare("SELECT n.*, k.kasse_nr, k.name AS kasse_name, k.rksv_kassen_id
                        FROM bfr_nullbelege n JOIN kassen k ON k.id = n.kasse_id WHERE n.id = ?");
    $st->execute([$druckId]);
    $n = $st->fetch(PDO::FETCH_ASSOC);
    if (!$n) { http_response_code(404); exit('Nullbeleg nicht gefunden.'); }
    $firma = (string)$db->query("SELECT wert FROM system_einstellungen WHERE schluessel = 'firmenname'")->fetchColumn();
    ?><!DOCTYPE html>
<html lang="de"><head><meta charset="utf-8"><title>Nullbeleg <?= htmlspecialchars($n['beleg_nr']) ?></title>
<style>
  @page { size: 80mm auto; margin: 0; }
  body { font-family: monospace; width: 72mm; margin: 4mm auto; font-size: 12px; color: #000; }
  .z { text-align: center; } h1 { font-size: 15px; margin: 4px 0; }
  .knopf { margin: 10px 0; text-align: center; } @media print { .knopf { display: none; } }
</style></head><body>
<div class="z"><strong><?= htmlspecialchars($firma) ?></strong></div>
<h1 class="z">NULLBELEG</h1>
<div>Kasse: <?= htmlspecialchars($n['kasse_nr'] . ' ' . $n['kasse_name']) ?></div>
<div>Kassen-ID: <?= htmlspecialchars((string)$n['rksv_kassen_id']) ?></div>
<div>Beleg-Nr.: <?= htmlspecialchars($n['beleg_nr']) ?></div>
<div>Datum: <?= date('d.m.Y H:i:s', strtotime($n['signiert_am'] ?: $n['erstellt_am'])) ?></div>
<div>Monat: <?= htmlspecialchars($n['monat']) ?> (<?= $n['ausgeloest_durch'] === 'manuell' ? 'manuell' : 'automatisch' ?>)</div>
<div>Betrag: 0,00 EUR</div>
<?php if ($n['rksv_qr']): ?>
  <div class="z" style="margin:8px 0"><img src="<?= QrCode::dataUri($n['rksv_qr'], 300) ?>" style="width:46mm;height:46mm"></div>
<?php else: ?>
  <div class="z" style="margin:8px 0">Kein QR-Code (nicht signiert)</div>
<?php endif; ?>
<div class="knopf"><button onclick="window.print()">Drucken</button></div>
</body></html>
<?php
    exit;
}

$kassen = $db->query("SELECT id, kasse_nr, name FROM kassen WHERE bfr_url IS NOT NULL AND bfr_url <> '' ORDER BY kasse_nr")->fetchAll(PDO::FETCH_ASSOC);
$sql = "SELECT n.*, k.kasse_nr, b.formularname
        FROM bfr_nullbelege n
        JOIN kassen k ON k.id = n.kasse_id
        LEFT JOIN benutzer b ON b.id = n.benutzer_id"
     . ($kasseId ? " WHERE n.kasse_id = :k" : '') . "
        ORDER BY n.id DESC LIMIT 100";
$st = $db->prepare($sql);
$st->execute($kasseId ? ['k' => $kasseId] : []);
$liste = $st->fetchAll(PDO::FETCH_ASSOC);

$pageTitle      = 'Nullbelege';
$activeKasseNav = 'nacherfassung';
require_once __DIR__ . '/shell_top.php';
?>
<div style="max-width:1000px;margin:0 auto">
  <div style="margin-bottom:10px"><a href="<?= BASE_PATH ?>/kasse/nacherfassung.php" style="font-size:12px;color:#60a5fa">← zurück zu RKSV</a></div>

  <div class="ks-card" style="border-left:3px solid #60a5fa">
    <div class="ks-card-title">Jahresbeleg prüfen (bis 15. Februar)</div>
    <div style="color:#334155;font-size:13px;line-height:1.6">
      Am letzten Verkaufstag des Jahres nach dem letzten Verkauf: in der Kasse oben auf <strong>„RKSV aktiv“</strong> tippen →
      <strong>Nullbon erstellen</strong>. Den Nullbeleg hier drucken, sieben Jahre aufbewahren und spätestens am 15. Februar
      mit der App <strong>„BMF Belegcheck“</strong> scannen (grünes Häkchen = in Ordnung). Die Signatureinrichtung erstellt den
      Jahresbeleg zusätzlich selbst; er steht im DEP.
    </div>
  </div>

  <div class="ks-card">
    <form method="get" style="margin-bottom:10px">
      <select name="kasse_id" class="ks-select" style="width:240px" onchange="this.form.submit()">
        <option value="">Alle Kassen</option>
        <?php foreach ($kassen as $k): ?>
          <option value="<?= (int)$k['id'] ?>" <?= $kasseId === (int)$k['id'] ? 'selected' : '' ?>><?= htmlspecialchars($k['kasse_nr'] . ' · ' . $k['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </form>
    <?php if (!$liste): ?>
      <p style="color:#888;margin:0">Noch keine Nullbelege.</p>
    <?php else: ?>
      <table class="ks-table">
        <thead><tr><th>Datum</th><th>Kasse</th><th>Monat</th><th>Beleg-Nr.</th><th>Ausgelöst</th><th>Signiert</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($liste as $n):
            $ausgefallen = $n['rksv_signatur'] && stripos($n['rksv_signatur'], 'ausgefallen') !== false; ?>
          <tr>
            <td style="color:#888"><?= date('d.m.Y H:i', strtotime($n['erstellt_am'])) ?></td>
            <td><?= htmlspecialchars($n['kasse_nr']) ?></td>
            <td><?= htmlspecialchars($n['monat']) ?></td>
            <td style="font-family:monospace;font-size:12px"><?= htmlspecialchars($n['beleg_nr']) ?></td>
            <td style="color:#888"><?= $n['ausgeloest_durch'] === 'manuell' ? htmlspecialchars('manuell' . ($n['formularname'] ? ' (' . $n['formularname'] . ')' : '')) : 'automatisch' ?></td>
            <td><?= !$n['rksv_qr'] ? '<span style="color:#f87171">nein</span>' : ($ausgefallen ? '<span style="color:#fbbf24">ausgefallen</span>' : '<span style="color:#4ade80">ja</span>') ?></td>
            <td style="text-align:right">
              <?php if ($n['rksv_qr']): ?>
                <a href="?druck=<?= (int)$n['id'] ?>" target="_blank" data-no-loader style="color:#60a5fa;font-size:12px">🖨 QR anzeigen / drucken</a>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
<?php require_once __DIR__ . '/shell_bottom.php'; ?>
