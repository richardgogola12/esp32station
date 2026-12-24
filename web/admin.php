<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
start_session();
$me = require_admin();
$meId = (int)$me['id'];
$ut = t('users');

// Panel aktualizácií spracuje svoje POST akcie (updater_action) sám a overí CSRF token.
$updaterHtml = null;
try {
    $updaterHtml = app_updater()->adminPanel(csrf_token());
} catch (Throwable $ex) {
    $updaterHtml = '<div class="alert alert-danger">Aktualizácie: ' . e($ex->getMessage()) . '</div>';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['updater_action'])) {
    csrf_verify();
    $act = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $target = null;
    if ($id) {
        $st = db()->prepare("SELECT * FROM `$ut` WHERE id = ?");
        $st->execute([$id]);
        $target = $st->fetch() ?: null;
    }
    if ($target && $id === $meId && in_array($act, ['toggle_admin', 'toggle_block', 'delete'], true)) {
        flash('danger', 'Sám sebe toto zmeniť nemôžeš.');
    } elseif ($target && $act === 'toggle_admin') {
        db()->prepare("UPDATE `$ut` SET is_admin = 1 - is_admin WHERE id = ?")->execute([$id]);
        flash('success', $target['username'] . ((int)$target['is_admin'] ? ' už nie je admin.' : ' je teraz admin.'));
    } elseif ($target && $act === 'toggle_block') {
        db()->prepare("UPDATE `$ut` SET is_blocked = 1 - is_blocked WHERE id = ?")->execute([$id]);
        flash('success', $target['username'] . ((int)$target['is_blocked'] ? ' je odblokovaný.' : ' je zablokovaný – nemôže sa prihlásiť a widgety prestanú fungovať.'));
    } elseif ($target && $act === 'reset_password') {
        $pw = substr(strtr(base64_encode(random_bytes(12)), '+/=', 'xyz'), 0, 12) . random_int(10, 99);
        db()->prepare("UPDATE `$ut` SET password_hash = ? WHERE id = ?")->execute([password_hash($pw, PASSWORD_DEFAULT), $id]);
        sess_set('admin_pw', ['user' => $target['username'], 'pw' => $pw]);
        flash('success', 'Heslo používateľa ' . $target['username'] . ' bolo zmenené.');
    } elseif ($target && $act === 'delete') {
        db()->prepare("DELETE FROM `$ut` WHERE id = ?")->execute([$id]);
        flash('success', 'Používateľ ' . $target['username'] . ' a všetky jeho zariadenia a merania boli zmazané.');
    } elseif ($act === 'toggle_register') {
        $f = APP_ROOT . '/storage/register.off';
        if (is_file($f)) {
            @unlink($f);
            flash('success', 'Registrácia nových používateľov je zapnutá.');
        } else {
            @file_put_contents($f, '1');
            flash('success', 'Registrácia nových používateľov je vypnutá.');
        }
    } elseif ($act === 'prune') {
        $days = max(30, (int)($_POST['days'] ?? 365));
        $st = db()->prepare('DELETE FROM ' . t('readings') . ' WHERE created_at < ?');
        $st->execute([date('Y-m-d H:i:s', time() - $days * 86400)]);
        flash('success', 'Zmazaných meraní starších ako ' . $days . ' dní: ' . number_format($st->rowCount(), 0, ',', ' ') . '.');
    } elseif ($act === 'clear_attempts') {
        db()->exec('DELETE FROM ' . t('login_attempts'));
        flash('success', 'Zoznam neúspešných prihlásení bol vymazaný (odblokované IP adresy).');
    } elseif ($act === 'schema') {
        @unlink(APP_ROOT . '/storage/schema.ver');
        ensure_schema(true);
        flash('success', 'Databáza bola skontrolovaná a doplnená.');
    }
    redirect('admin.php');
}

$users = db()->query("SELECT u.*, (SELECT COUNT(*) FROM " . t('devices') . " d WHERE d.user_id = u.id) devices,
    (SELECT MAX(d.last_seen_at) FROM " . t('devices') . " d WHERE d.user_id = u.id) last_data
    FROM `$ut` u ORDER BY u.id")->fetchAll();
$stats = [
    'devices' => (int)db()->query('SELECT COUNT(*) FROM ' . t('devices'))->fetchColumn(),
    'online' => 0,
    'readings' => (int)db()->query('SELECT COUNT(*) FROM ' . t('readings'))->fetchColumn(),
    'alerts' => (int)db()->query('SELECT COUNT(*) FROM ' . t('alerts') . ' WHERE raised_at IS NOT NULL AND resolved_at IS NULL')->fetchColumn(),
    'shares' => (int)db()->query('SELECT COUNT(*) FROM ' . t('shares'))->fetchColumn(),
    'oldest' => db()->query('SELECT MIN(created_at) FROM ' . t('readings'))->fetchColumn(),
];
foreach (db()->query('SELECT * FROM ' . t('devices'))->fetchAll() as $d) {
    if (device_online($d)) $stats['online']++;
}
$dbSize = null;
try {
    $st = db()->prepare('SELECT SUM(data_length + index_length) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE ?');
    $st->execute([str_replace('_', '\\_', t('')) . '%']);
    $dbSize = (int)$st->fetchColumn();
} catch (Throwable $e) {
}
$checks = [
    'PHP ' . PHP_VERSION => PHP_VERSION_ID >= 80000,
    'curl (aktualizácie)' => function_exists('curl_init'),
    'zip (aktualizácie)' => class_exists('ZipArchive'),
    'openssl' => function_exists('openssl_encrypt'),
    'HTTPS (odtlačok, PWA)' => is_https(),
    'storage/ zapisovateľný' => is_writable(APP_ROOT . '/storage'),
    'priečinok webu zapisovateľný (aktualizácie)' => is_writable(APP_ROOT) && is_writable(APP_ROOT . '/index.php'),
    'install.php zmazaný' => !is_file(APP_ROOT . '/install.php'),
];
$regOn = registration_open();
$newPw = sess('admin_pw');
sess_unset('admin_pw');

$pageTitle = 'Administrácia';
$activeNav = 'admin';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <p class="text-secondary">Používatelia, systém a aktualizácie z GitHubu</p>
    <h1 class="page-title">Administrácia</h1>
  </div>
  <span class="chip">verzia <?= e(APP_VERSION) ?></span>
</div>

<?php if ($newPw): ?>
  <div class="alert alert-warning">
    Nové heslo pre <b><?= e($newPw['user']) ?></b>: <code id="newPw"><?= e($newPw['pw']) ?></code>
    <button class="btn btn-sm btn-ghost ms-2" type="button" data-copy="#newPw"><i class="bi bi-clipboard"></i></button>
    <div class="small mt-1">Zobrazí sa iba teraz. Pošli ho používateľovi a nech si ho zmení v Nastaveniach.</div>
  </div>
<?php endif; ?>

<div class="summary">
  <div><span class="s-icon ic-accent"><i class="bi bi-people"></i></span><div><div class="s-label">Používatelia</div><div class="s-value"><?= count($users) ?></div></div></div>
  <div><span class="s-icon ic-ok"><i class="bi bi-cpu"></i></span><div><div class="s-label">Zariadenia online</div><div class="s-value"><?= $stats['online'] ?><small>z <?= $stats['devices'] ?></small></div></div></div>
  <div><span class="s-icon ic-hum"><i class="bi bi-database"></i></span><div><div class="s-label">Merania</div><div class="s-value"><?= number_format($stats['readings'], 0, ',', ' ') ?><small><?= $dbSize !== null ? round($dbSize / 1048576, 1) . ' MB' : '' ?></small></div></div></div>
  <div><span class="s-icon <?= $stats['alerts'] ? 'ic-bad' : 'ic-temp' ?>"><i class="bi bi-bell"></i></span><div><div class="s-label">Aktívne hlásenia</div><div class="s-value"><?= $stats['alerts'] ?></div></div></div>
</div>

<div class="row g-3">
  <div class="col-12" id="updates">
    <section class="glass panel">
      <div class="panel-head">
        <h2 class="panel-title"><i class="bi bi-cloud-arrow-down"></i> Aktualizácia webu z GitHubu</h2>
        <a class="small" href="https://github.com/<?= e((string)cfg('update.repo', 'richardgogola12/esp32station')) ?>/releases" target="_blank" rel="noopener">richardgogola12/esp32station <i class="bi bi-box-arrow-up-right"></i></a>
      </div>
      <p class="small text-secondary">Pred aktualizáciou sa automaticky zálohujú súbory aj nastavenia v databáze (merania sa nemenia). <code>config.php</code> a priečinok <code>storage/</code> sa nikdy neprepíšu. Ak niečo zlyhá, záloha sa vráti sama; staršiu verziu vieš vrátiť aj ručne.</p>
      <div class="updater-panel"><?= $updaterHtml ?></div>
    </section>
  </div>

  <div class="col-12">
    <section class="glass panel">
      <div class="panel-head"><h2 class="panel-title"><i class="bi bi-people"></i> Používatelia</h2>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_register">
          <button class="btn btn-sm btn-ghost" type="submit"><i class="bi bi-person-plus me-1"></i> Registrácia: <b><?= $regOn ? 'zapnutá' : 'vypnutá' ?></b></button></form>
      </div>
      <div class="table-responsive">
        <table class="table table-modern align-middle mb-0">
          <thead><tr><th>Používateľ</th><th>Zariadenia</th><th>Posledné prihlásenie</th><th>Posledné dáta</th><th class="text-end">Akcie</th></tr></thead>
          <tbody>
          <?php foreach ($users as $x): $self = (int)$x['id'] === $meId; ?>
            <tr class="<?= (int)$x['is_blocked'] ? 'opacity-50' : '' ?>">
              <td>
                <div class="fw-semibold"><?= e($x['username']) ?>
                  <?php if ((int)$x['is_admin']): ?><span class="place-badge g-indoor">admin</span><?php endif; ?>
                  <?php if ((int)$x['is_blocked']): ?><span class="place-badge g-bad">zablokovaný</span><?php endif; ?>
                  <?php if ($self): ?><span class="small text-secondary">(ty)</span><?php endif; ?>
                </div>
                <div class="small text-secondary"><?= e($x['email']) ?> · od <?= e(date('j. n. Y', strtotime($x['created_at']))) ?></div>
              </td>
              <td><?= (int)$x['devices'] ?></td>
              <td class="text-nowrap"><?= e(time_ago($x['last_login_at'])) ?></td>
              <td class="text-nowrap"><?= e(time_ago($x['last_data'])) ?></td>
              <td class="text-end text-nowrap">
                <?php if (!$self): ?>
                  <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_admin"><input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
                    <button class="btn btn-sm btn-ghost" type="submit" title="<?= (int)$x['is_admin'] ? 'Odobrať admina' : 'Urobiť adminom' ?>"><i class="bi bi-shield<?= (int)$x['is_admin'] ? '-fill-x' : '-plus' ?>"></i></button></form>
                  <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_block"><input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
                    <button class="btn btn-sm btn-ghost" type="submit" title="<?= (int)$x['is_blocked'] ? 'Odblokovať' : 'Zablokovať' ?>"><i class="bi bi-<?= (int)$x['is_blocked'] ? 'unlock' : 'lock' ?>"></i></button></form>
                <?php endif; ?>
                <form method="post" class="d-inline" onsubmit="return confirm('Vygenerovať nové heslo pre <?= e($x['username']) ?>?')"><?= csrf_field() ?><input type="hidden" name="action" value="reset_password"><input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
                  <button class="btn btn-sm btn-ghost" type="submit" title="Nové heslo"><i class="bi bi-key"></i></button></form>
                <?php if (!$self): ?>
                  <form method="post" class="d-inline" onsubmit="return confirm('Natrvalo zmazať <?= e($x['username']) ?> aj so všetkými zariadeniami a meraniami?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
                    <button class="btn btn-sm btn-ghost text-danger" type="submit" title="Zmazať"><i class="bi bi-trash"></i></button></form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>

  <div class="col-12 col-xl-6">
    <section class="glass panel h-100">
      <div class="panel-head"><h2 class="panel-title"><i class="bi bi-heart-pulse"></i> Stav servera</h2></div>
      <ul class="list-unstyled mb-0 check-list">
        <?php foreach ($checks as $label => $ok): ?>
          <li><i class="bi <?= $ok ? 'bi-check-circle-fill text-success' : 'bi-exclamation-triangle-fill text-warning' ?>"></i> <?= e($label) ?></li>
        <?php endforeach; ?>
      </ul>
      <div class="small text-secondary mt-2">Najstaršie meranie: <?= $stats['oldest'] ? e(date('j. n. Y', strtotime($stats['oldest']))) : '–' ?> · uchováva sa <?= (int)cfg('retention_days', 365) ?: '∞' ?> dní · zdieľaných odkazov <?= $stats['shares'] ?></div>
    </section>
  </div>

  <div class="col-12 col-xl-6">
    <section class="glass panel h-100">
      <div class="panel-head"><h2 class="panel-title"><i class="bi bi-wrench-adjustable"></i> Údržba</h2></div>
      <form method="post" class="d-flex gap-2 mb-2 align-items-center flex-wrap"><?= csrf_field() ?><input type="hidden" name="action" value="prune">
        <span class="small">Zmazať merania staršie ako</span>
        <select class="form-select form-select-sm" name="days" style="width:auto"><option value="90">90 dní</option><option value="180">180 dní</option><option value="365" selected>1 rok</option><option value="730">2 roky</option></select>
        <button class="btn btn-sm btn-ghost" type="submit" onclick="return confirm('Naozaj zmazať staré merania?')">Zmazať</button></form>
      <form method="post" class="mb-2"><?= csrf_field() ?><input type="hidden" name="action" value="clear_attempts">
        <button class="btn btn-sm btn-ghost" type="submit"><i class="bi bi-unlock me-1"></i> Odblokovať všetky IP (neúspešné prihlásenia)</button></form>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="schema">
        <button class="btn btn-sm btn-ghost" type="submit"><i class="bi bi-database-check me-1"></i> Skontrolovať a doplniť databázu</button></form>
    </section>
  </div>
</div>
<?php
require __DIR__ . '/includes/footer.php';
