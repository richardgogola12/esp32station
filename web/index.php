<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
start_session();
$u = require_login();
$uid = (int)$u['id'];

$devices = user_devices($uid);
try {
    alerts_check_offline($devices);
} catch (PDOException $e) {
    error_log('[esp32dth] offline: ' . $e->getMessage());
}
$sum = devices_summary($devices);
$alerts = alerts_active($uid);
$vent = ventilation_advice($sum);
$ref = pick_outdoor($sum);

$online = count(array_filter($sum, fn($s) => $s['online']));
$living = array_values(array_filter($sum, fn($s) => $s['temperature'] !== null && $s['online'] && is_living($s['placement'])));
$inT = $living ? array_sum(array_column($living, 'temperature')) / count($living) : null;
$inH = $living ? array_sum(array_column($living, 'humidity')) / count($living) : null;

$groups = ['outdoor' => [], 'semi' => [], 'indoor' => []];
foreach ($sum as $s) {
    $groups[$s['placement']['group']][] = $s;
}
$groupIcons = ['outdoor' => 'bi-cloud-sun', 'semi' => 'bi-flower1', 'indoor' => 'bi-house'];

$pk = db()->prepare('SELECT COUNT(*) FROM ' . t('webauthn') . ' WHERE user_id = ?');
$pk->execute([$uid]);
$passkeys = (int)$pk->fetchColumn();

$colors = array_column($devices, 'color', 'id');
$hour = (int)date('G');
$greet = $hour < 10 ? 'Dobré ráno' : ($hour < 18 ? 'Dobrý deň' : 'Dobrý večer');

function device_card(array $s, string $color): void
{
    $p = $s['placement'];
    $state = $s['comfort_state'] ?? 'ok';
    ?>
  <div class="col-12 col-md-6 col-xxl-4">
    <article class="device-card glass" data-device="<?= $s['id'] ?>" style="--dev-color: <?= e($color) ?>">
      <header class="d-flex justify-content-between align-items-start gap-2">
        <div class="min-w-0">
          <h2 class="device-name text-truncate"><span class="me-1"><?= $p['emoji'] ?></span><?= e($s['name']) ?></h2>
          <div class="dev-sub text-truncate"><?= e($p['name']) ?><?= $s['location'] ? ' · ' . e($s['location']) : '' ?></div>
        </div>
        <span class="status-badge <?= $s['online'] ? 'online' : 'offline' ?>" data-f="status"><?= $s['online'] ? 'Online' : 'Offline' ?></span>
      </header>
      <?php if ($s['sun_warning']): ?>
        <div class="sun-note"><i class="bi bi-sun"></i> Senzor je na slnku – cez deň ukazuje viac ako skutočná teplota vzduchu</div>
      <?php endif; ?>
      <div class="readings">
        <div class="reading temp">
          <div class="reading-label"><i class="bi bi-thermometer-half"></i> Teplota</div>
          <div class="reading-value"><span data-f="t"><?= fmt_num($s['temperature']) ?></span><small>°C</small></div>
          <div class="reading-trend" data-f="tt"></div>
        </div>
        <div class="reading hum">
          <div class="reading-label"><i class="bi bi-droplet-half"></i> Vlhkosť</div>
          <div class="reading-value"><span data-f="h"><?= fmt_num($s['humidity'], 0) ?></span><small>%</small></div>
          <div class="reading-trend" data-f="ht"></div>
        </div>
      </div>
      <canvas class="spark" height="48" data-f="spark"></canvas>
      <div class="dev-facts">
        <div><span>Dnes</span><b data-f="range"><?= $s['today'] ? fmt_num($s['today']['tmin']) . '–' . fmt_num($s['today']['tmax']) . ' °C' : '–' ?></b></div>
        <div><span>Oproti včera</span><b data-f="vsy"><?= $s['vs_yesterday_t'] !== null ? ($s['vs_yesterday_t'] > 0 ? '+' : '') . fmt_num($s['vs_yesterday_t']) . ' °C' : '–' ?></b></div>
        <?php if ($p['feels']): ?>
          <div><span>Pocitovo</span><b><span data-f="feels"><?= fmt_num($s['feels_like']) ?></span> °C</b></div>
        <?php else: ?>
          <div><span>Norma</span><b><?= e(range_text($p)) ?></b></div>
        <?php endif; ?>
        <div><span>Rosný bod</span><b><span data-f="dew"><?= fmt_num($s['dew_point']) ?></span> °C</b></div>
      </div>
      <div class="dev-tip" data-f="tip"><?= $s['tip'] ? e($s['tip']['icon'] . ' ' . $s['tip']['text']) : '' ?></div>
      <div class="device-foot">
        <span class="chip state-<?= e($state) ?>" data-f="comfort"><?= e($s['comfort'] ?? '–') ?></span>
        <span><i class="bi bi-clock"></i> <span data-f="seen"><?= e($s['last_seen_h']) ?></span></span>
        <span><i class="bi bi-moisture"></i> <span data-f="abs"><?= fmt_num($s['abs_humidity']) ?></span> g/m³</span>
        <a href="<?= e(url('history.php?d[]=' . $s['id'])) ?>" class="link-arrow">História <i class="bi bi-arrow-right"></i></a>
      </div>
    </article>
  </div>
    <?php
}

$pageTitle = 'Prehľad';
$activeNav = 'dashboard';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <p class="text-secondary"><?= e($greet) ?>, <?= e($u['username']) ?></p>
    <h1 class="page-title">Prehľad</h1>
  </div>
  <div class="d-flex align-items-center gap-2 small text-secondary">
    <span class="live-dot" id="liveDot" title="Automatická obnova každých 30 s"></span>
    <span id="lastRefresh">aktualizované teraz</span>
  </div>
</div>

<div class="passkey-banner glass d-none" id="passkeyBanner" data-count="<?= $passkeys ?>">
  <div class="d-flex align-items-center gap-3">
    <div class="icon-bubble"><i class="bi bi-fingerprint"></i></div>
    <div class="flex-grow-1">
      <div class="fw-semibold">Zapni si prihlásenie odtlačkom prsta</div>
      <div class="small text-secondary">Nabudúce sa prihlásiš jedným dotykom.</div>
    </div>
    <a class="btn btn-primary btn-sm" href="<?= e(url('settings.php#passkeys')) ?>">Zapnúť</a>
    <button class="btn-close" type="button" id="passkeyBannerClose" aria-label="Zavrieť"></button>
  </div>
</div>

<?php if (!$devices): ?>
  <div class="empty-state glass">
    <div class="empty-icon"><i class="bi bi-cpu"></i></div>
    <h2 class="h5 fw-bold">Zatiaľ tu nie sú žiadne zariadenia</h2>
    <p class="text-secondary">Pridaj svoje prvé ESP32 – dostaneš API kľúč a hotový kód na nahratie.</p>
    <a class="btn btn-primary" href="<?= e(url('devices.php?new=1')) ?>"><i class="bi bi-plus-lg me-1"></i> Pridať zariadenie</a>
  </div>
<?php else: ?>

<div class="summary">
  <div>
    <span class="s-icon ic-hum"><i class="bi bi-cloud-sun"></i></span>
    <div class="min-w-0"><div class="s-label">Vonku<?= $ref ? ' · ' . e($ref['name']) : '' ?></div>
      <div class="s-value"><?php if ($ref): ?><?= fmt_num($ref['temperature']) ?><small>°C · <?= fmt_num($ref['humidity'], 0) ?> %</small><?php else: ?><small>bez vonkajšieho senzora</small><?php endif; ?></div></div>
  </div>
  <div>
    <span class="s-icon ic-temp"><i class="bi bi-house"></i></span>
    <div class="min-w-0"><div class="s-label">Vnútri (obytné)</div>
      <div class="s-value"><?php if ($inT !== null): ?><?= fmt_num($inT) ?><small>°C · <?= fmt_num($inH, 0) ?> %</small><?php else: ?><small>–</small><?php endif; ?></div></div>
  </div>
  <div><span class="s-icon ic-ok"><i class="bi bi-wifi"></i></span><div class="min-w-0"><div class="s-label">Online</div><div class="s-value"><span id="onlineCount"><?= $online ?></span><small>z <?= count($sum) ?></small></div></div></div>
  <a class="text-reset" href="<?= e(url('alerts.php')) ?>">
    <span class="s-icon <?= $alerts ? 'ic-bad' : 'ic-accent' ?>"><i class="bi bi-bell<?= $alerts ? '-fill' : '' ?>"></i></span>
    <div class="min-w-0"><div class="s-label">Hlásenia</div><div class="s-value"><?= count($alerts) ?><small><?= $alerts ? 'aktívne' : 'všetko OK' ?></small></div></div>
  </a>
</div>

<?php if ($alerts): ?>
<section class="alert-list mb-3">
  <?php foreach (array_slice($alerts, 0, 4) as $a): ?>
    <a class="alert-item lvl-<?= e($a['level']) ?>" href="<?= e(url('alerts.php')) ?>">
      <i class="bi <?= alert_icon($a['code']) ?>"></i>
      <div class="min-w-0 flex-grow-1">
        <div class="fw-semibold text-truncate"><?= e(placement($a['placement'])['emoji'] . ' ' . $a['device_name'] . ' – ' . $a['title']) ?></div>
        <div class="small text-truncate"><?= e($a['message']) ?> · od <?= e(time_ago($a['started_at'])) ?></div>
      </div>
    </a>
  <?php endforeach; ?>
  <?php if (count($alerts) > 4): ?><a class="small" href="<?= e(url('alerts.php')) ?>">a ďalšie (<?= count($alerts) - 4 ?>) →</a><?php endif; ?>
</section>
<?php endif; ?>

<?php if ($vent): ?>
<section class="vent-card glass mb-3 v-<?= e($vent['state']) ?>">
  <div class="vent-icon"><i class="bi bi-<?= $vent['state'] === 'yes' ? 'wind' : ($vent['state'] === 'no' ? 'x-octagon' : 'check2-circle') ?>"></i></div>
  <div class="min-w-0 flex-grow-1">
    <div class="fw-bold">Poradca vetrania</div>
    <div><?= e($vent['text']) ?></div>
    <div class="small text-secondary mt-1">
      Vonku <?= fmt_num($vent['outdoor']['temperature']) ?> °C · <?= fmt_num($vent['outdoor']['abs']) ?> g/m³ vody vo vzduchu
      <?php foreach ($vent['rooms'] as $r): ?> · <?= $r['emoji'] ?> <?= e($r['name']) ?> <?= fmt_num($r['abs']) ?> g/m³<?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<div id="deviceGrid">
<?php foreach ($groups as $g => $list): if (!$list) continue; ?>
  <h2 class="section-title"><i class="bi <?= $groupIcons[$g] ?> me-1"></i> <?= e(placement_groups()[$g]) ?></h2>
  <div class="row g-3">
    <?php foreach ($list as $s) device_card($s, $colors[$s['id']] ?? '#6366f1'); ?>
  </div>
<?php endforeach; ?>
</div>

<section class="glass panel mt-4">
  <div class="panel-head">
    <h2 class="panel-title"><i class="bi bi-graph-up-arrow"></i> Posledných 24 hodín</h2>
    <div class="seg" id="metricSeg">
      <button class="active" data-metric="t" type="button"><i class="bi bi-thermometer-half"></i> Teplota</button>
      <button data-metric="h" type="button"><i class="bi bi-droplet-half"></i> Vlhkosť</button>
    </div>
  </div>
  <div class="chart-box"><canvas id="chart24"></canvas></div>
</section>
<?php endif; ?>

<?php
$useCharts = true;
$pageScripts = ['charts.js', 'dashboard.js'];
require __DIR__ . '/includes/footer.php';
