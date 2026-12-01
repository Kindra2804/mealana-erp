<?php
/**
 * Verkauf → Wartelisten (Migration 267): „Benachrichtigen, wenn wieder verfügbar“ aus den Shops.
 * Je Artikel: wie viele warten, seit wann, aus welchen Shops, was jetzt verfügbar ist.
 * Die Mails verschickt cron/verfuegbar_benachrichtigen.php täglich 07:00 (gebündelt je Adresse + Shop).
 */
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../src/modules/shop/VerfuegbarWunschService.php';

$svc    = new VerfuegbarWunschService();
$status = ($_GET['status'] ?? 'offen') === 'benachrichtigt' ? 'benachrichtigt' : 'offen';
$liste  = $svc->uebersicht($status);
$offenArtikel = $status === 'offen' ? count($liste) : count($svc->uebersicht('offen'));
$summe  = array_sum(array_column($liste, 'anzahl'));

$erfolg = $_SESSION['erfolg'] ?? null; unset($_SESSION['erfolg']);
$fehler = $_SESSION['fehler'] ?? null; unset($_SESSION['fehler']);

$pageTitle    = 'Wartelisten';
$activeModule = 'verkauf';
require_once __DIR__ . '/../includes/shell_top.php';
?>
<style>
.wl-tabs { display:flex; gap:8px; margin-bottom:12px; }
.wl-tab { padding:6px 14px; border-radius:16px; border:1px solid var(--color-border, #e2e8f0); text-decoration:none; color:inherit; font-size:13px; }
.wl-tab.aktiv { background:#2563eb; border-color:#2563eb; color:#fff; }
.wl-verf-ja { color:#16a34a; font-weight:700; }
.wl-verf-nein { color:#94a3b8; }
.wl-mails { margin:6px 0 2px; font-size:12px; }
.wl-mails td { padding:3px 8px; border:none; }
details.wl summary { cursor:pointer; color:#2563eb; font-size:12px; }
</style>

<?php if ($erfolg): ?><div class="alert alert-success"><?= htmlspecialchars($erfolg) ?></div><?php endif; ?>
<?php if ($fehler): ?><div class="alert alert-danger"><?= htmlspecialchars(is_array($fehler) ? implode(' ', $fehler) : $fehler) ?></div><?php endif; ?>

<div class="card">
  <p style="margin:0 0 10px;color:var(--color-text-muted);font-size:13px">
    Kundinnen und Kunden, die sich im Shop bei einem ausverkauften Artikel für „Benachrichtigen, wenn wieder verfügbar“ eingetragen haben.
    Ist wieder Bestand da (ohne Reservierungen), geht <strong>täglich um 07:00</strong> eine Mail raus — gebündelt, eine je Adresse und Shop.
  </p>
  <div class="wl-tabs">
    <a class="wl-tab <?= $status === 'offen' ? 'aktiv' : '' ?>" href="?status=offen">Wartend (<?= $offenArtikel ?> Artikel)</a>
    <a class="wl-tab <?= $status === 'benachrichtigt' ? 'aktiv' : '' ?>" href="?status=benachrichtigt">Bereits benachrichtigt</a>
  </div>

  <?php if (!$liste): ?>
    <p style="color:#94a3b8;text-align:center;padding:20px">
      <?= $status === 'offen' ? 'Niemand wartet gerade auf einen Artikel.' : 'Noch keine Benachrichtigungen verschickt.' ?>
    </p>
  <?php else: ?>
  <table class="erp-table">
    <thead>
      <tr>
        <th>Artikel</th>
        <th style="text-align:right"><?= $status === 'offen' ? 'Wartend' : 'Benachrichtigt' ?></th>
        <th>Shops</th>
        <th><?= $status === 'offen' ? 'Erste Anmeldung' : 'Letzte Mail' ?></th>
        <th style="text-align:right">Jetzt verfügbar</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($liste as $z): ?>
      <tr>
        <td>
          <a href="<?= BASE_PATH ?>/artikel/detail.php?id=<?= (int)$z['artikel_id'] ?>"><?= htmlspecialchars($z['name']) ?></a>
          <div style="font-size:11px;color:#94a3b8"><?= htmlspecialchars($z['artikelnummer']) ?>
            <?php if (!$z['aktiv']): ?> · <span class="chip chip-inaktiv">inaktiv – keine Mail</span><?php endif; ?>
            <?php if ($z['ist_auslaufartikel']): ?> · <span class="chip chip-auslauf">Auslauf</span><?php endif; ?>
            <?php if ($z['ueberverkauf_erlaubt']): ?> · Überverkauf erlaubt<?php endif; ?>
          </div>
          <details class="wl">
            <summary>Anmeldungen zeigen</summary>
            <table class="wl-mails">
              <?php foreach ($svc->wuenscheZuArtikel((int)$z['artikel_id'], $status) as $w): ?>
              <tr>
                <td><?= htmlspecialchars((string)$w['email']) ?></td>
                <td style="color:#94a3b8"><?= htmlspecialchars($w['shop']) ?></td>
                <td style="color:#94a3b8"><?= date('d.m.Y', strtotime($w['angemeldet_am'])) ?></td>
                <?php if ($status === 'offen'): ?>
                <td>
                  <form method="post" action="warteliste_aktion.php" onsubmit="return confirm('Diese Anmeldung entfernen? Die Person bekommt dann keine Mail.')" style="margin:0">
                    <input type="hidden" name="aktion" value="entfernen">
                    <input type="hidden" name="id" value="<?= (int)$w['id'] ?>">
                    <button type="submit" class="btn btn-secondary btn-sm" style="padding:1px 8px">✕</button>
                  </form>
                </td>
                <?php else: ?>
                <td style="color:#94a3b8">Mail <?= $w['benachrichtigt_am'] ? date('d.m.Y', strtotime($w['benachrichtigt_am'])) : '' ?></td>
                <?php endif; ?>
              </tr>
              <?php endforeach; ?>
            </table>
          </details>
        </td>
        <td style="text-align:right;font-weight:700"><?= (int)$z['anzahl'] ?></td>
        <td style="font-size:12px"><?= htmlspecialchars($z['shops']) ?></td>
        <td style="font-size:12px"><?= ($d = $status === 'offen' ? $z['erste_anmeldung'] : $z['letzte_mail']) ? date('d.m.Y', strtotime($d)) : '–' ?></td>
        <td style="text-align:right">
          <?php if ($z['verfuegbar'] > 0): ?>
            <span class="wl-verf-ja"><?= (int)$z['verfuegbar'] ?></span>
            <?php if ($status === 'offen' && $z['aktiv']): ?><div style="font-size:11px;color:#16a34a">Mail um 07:00</div><?php endif; ?>
          <?php else: ?>
            <span class="wl-verf-nein">0</span>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <p style="font-size:12px;color:#94a3b8;margin:10px 0 0"><?= $summe ?> Anmeldung(en) gesamt.</p>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/shell_bottom.php'; ?>
