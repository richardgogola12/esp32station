<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
start_session();
$u = require_login();
$uid = (int)$u['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = (string)($_POST['action'] ?? '');
    $al = t('alerts');
    if ($act === 'dismiss') {
        db()->prepare("UPDATE `$al` SET resolved_at = ? WHERE id = ? AND user_id = ? AND resolved_at IS NULL")->execute([now(), (int)$_POST['id'], $uid]);
        flash('success', 'Hlásenie bolo zavreté. Ak stav pretrvá, po čase sa objaví znova.');
    } elseif ($act === 'clear_history') {
        db()->prepare("DELETE FROM `$al` WHERE user_id = ? AND resolved_at IS NOT NULL")->execute([$uid]);
        flash('success', 'História hlásení bola vymazaná.');
    }
    redirect('alerts.php');
}

$devices = user_devices($uid);
alerts_check_offline($devices);
$active = alerts_active($uid);
$history = array_values(array_filter(alerts_history($uid, 30), fn($a) => $a['resolved_at'] !== null));
$levelName = ['danger' => 'Vážne', 'warning' => 'Upozornenie', 'info' => 'Info'];

function duration_text(string $from, ?string $to): string
{
    $s = max(0, strtotime($to ?? now()) - strtotime($from));
    if ($s < 3600) return max(1, (int)round($s / 60)) . ' min';
    if ($s < 86400) return floor($s / 3600) . ' h ' . floor(($s % 3600) / 60) . ' min';
    return floor($s / 86400) . ' d ' . floor(($s % 86400) / 3600) . ' h';
}

$pageTitle = 'Hlásenia';
$activeNav = 'alerts';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <p class="text-secondary">Upozornenia podľa umiestnenia každého zariadenia</p>
    <h1 class="page-title">Hlásenia</h1>
  </div>
</div>

<h2 class="section-title">Aktívne (<?= count($active) ?>)</h2>
<?php if (!$active): ?>
  <div class="glass panel d-flex align-items-center gap-3 mb-3">
    <div class="icon-bubble"><i class="bi bi-check2-circle"></i></div>
    <div><div class="fw-semibold">Všetko je v poriadku</div><div class="small text-secondary">Žiadne zariadenie teraz nehlási problém.</div></div>
  </div>
<?php else: ?>
  <div class="alert-list mb-3">
    <?php foreach ($active as $a): $p = placement($a['placement']); ?>
      <div class="alert-item lvl-<?= e($a['level']) ?>">
        <i class="bi <?= alert_icon($a['code']) ?>"></i>
        <div class="min-w-0 flex-grow-1">
          <div class="fw-semibold"><?= e($a['title']) ?> <span class="lvl-tag"><?= e($levelName[$a['level']] ?? '') ?></span></div>
          <div class="small"><?= $p['emoji'] ?> <?= e($a['device_name']) ?> · <?= e($p['name']) ?></div>
          <div class="small"><?= e($a['message']) ?></div>
          <div class="small opacity-75">trvá <?= e(duration_text($a['started_at'], null)) ?> (od <?= e(date('j. n. H:i', strtotime($a['started_at']))) ?>)</div>
        </div>
        <?php if ($a['code'] !== 'offline'): ?>
        <form method="post" class="ms-2">
          <?= csrf_field() ?><input type="hidden" name="action" value="dismiss"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
          <button class="btn btn-sm btn-ghost" type="submit" title="Zavrieť"><i class="bi bi-x-lg"></i></button>
        </form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<div class="d-flex justify-content-between align-items-center">
  <h2 class="section-title">História – 30 dní</h2>
  <?php if ($history): ?>
  <form method="post" onsubmit="return confirm('Vymazať históriu hlásení?')">
    <?= csrf_field() ?><input type="hidden" name="action" value="clear_history">
    <button class="btn btn-sm btn-ghost" type="submit"><i class="bi bi-trash me-1"></i> Vymazať históriu</button>
  </form>
  <?php endif; ?>
</div>
<section class="glass panel">
  <?php if (!$history): ?>
    <p class="text-secondary mb-0">Zatiaľ žiadne ukončené hlásenia.</p>
  <?php else: ?>
  <div class="table-responsive">
    <table class="table table-modern align-middle mb-0">
      <thead><tr><th>Hlásenie</th><th>Zariadenie</th><th>Začiatok</th><th>Trvanie</th></tr></thead>
      <tbody>
      <?php foreach ($history as $a): $p = placement($a['placement']); ?>
        <tr>
          <td><span class="lvl-dot lvl-<?= e($a['level']) ?>"></span><i class="bi <?= alert_icon($a['code']) ?> me-1"></i><?= e($a['title']) ?><div class="small text-secondary"><?= e($a['message']) ?></div></td>
          <td class="text-nowrap"><?= $p['emoji'] ?> <?= e($a['device_name']) ?></td>
          <td class="text-nowrap"><?= e(date('j. n. H:i', strtotime($a['started_at']))) ?></td>
          <td class="text-nowrap"><?= e(duration_text($a['started_at'], $a['resolved_at'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>

<section class="glass panel mt-3">
  <h2 class="panel-title mb-2"><i class="bi bi-info-circle"></i> Ako hlásenia fungujú</h2>
  <p class="small text-secondary mb-0">
    Každé zariadenie má nastavené <b>umiestnenie</b> (napr. Spálňa, Pivnica, Skleník, Vonku v tieni). Podľa neho systém vie, čo je normálne:
    v spálni je 17–21 °C ideálnych, v pivnici sleduje pleseň a mráz, v skleníku prehriatie, vonku námrazu a horúčavu.
    Hlásenie vznikne až keď stav trvá dlhšie (napr. v kúpeľni hodinu, aby nehlásilo každú sprchu). Limity a vypnutie hlásení
    nastavíš pri zariadení v sekcii <a href="<?= e(url('devices.php')) ?>">Zariadenia</a>.
  </p>
</section>
<?php
require __DIR__ . '/includes/footer.php';
