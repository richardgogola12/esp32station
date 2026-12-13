<?php
declare(strict_types=1);

/**
 * Napojenie na spoločné prihlásenie (SSO) a updater z GitHubu.
 * Zapína sa vyplnením sekcie 'sso' v config.php – bez nej appka funguje po starom.
 */

function sso_enabled(): bool
{
    return (string)cfg('sso.client_id', '') !== '' && (string)cfg('sso.client_secret', '') !== '' && (string)cfg('sso.auth_url', '') !== '';
}

/** Inicializuje SsoClient nad už spustenou session appky. */
function sso_boot(): void
{
    static $done = false;
    if ($done || !sso_enabled()) {
        return;
    }
    $done = true;
    require_once __DIR__ . '/sso_client.php';
    SsoClient::init([
        'auth_url'      => (string)cfg('sso.auth_url'),
        'client_id'     => (string)cfg('sso.client_id'),
        'client_secret' => (string)cfg('sso.client_secret'),
        'callback_url'  => absolute_url('sso_callback.php'),
        'session_name'  => (string)cfg('session.name', 'ESP32DTH_SID'),
        'cookie_path'   => base_path() . '/',
        'start_session' => false,
        'on_login'      => 'sso_on_login',
    ]);
}

/**
 * Po úspešnom SSO prihlásení: nájde (alebo vytvorí) lokálny účet a prihlási ho.
 * Poradie: už prepojený účet → rovnaký e-mail → rovnaké meno → nový účet.
 */
function sso_on_login(array $s): ?string
{
    $ut = t('users');
    ensure_schema();
    $pdo = db();

    $st = $pdo->prepare("SELECT id FROM $ut WHERE sso_user_id = ? LIMIT 1");
    $st->execute([(int)$s['id']]);
    $id = (int)($st->fetchColumn() ?: 0);

    if (!$id && !empty($s['email'])) {
        $st = $pdo->prepare("SELECT id FROM $ut WHERE email = ? AND sso_user_id IS NULL LIMIT 1");
        $st->execute([mb_strtolower((string)$s['email'])]);
        $id = (int)($st->fetchColumn() ?: 0);
    }
    if (!$id) {
        $st = $pdo->prepare("SELECT id FROM $ut WHERE username = ? AND sso_user_id IS NULL LIMIT 1");
        $st->execute([(string)$s['username']]);
        $id = (int)($st->fetchColumn() ?: 0);
    }
    if ($id) {
        $pdo->prepare("UPDATE $ut SET sso_user_id = ? WHERE id = ?")->execute([(int)$s['id'], $id]);
    } else {
        // nový lokálny účet pre SSO používateľa
        $base = substr(preg_replace('/[^A-Za-z0-9._-]/', '', (string)$s['username']) ?: 'user', 0, 28);
        $name = $base;
        for ($i = 2; ; $i++) {
            $st = $pdo->prepare("SELECT 1 FROM $ut WHERE username = ?");
            $st->execute([$name]);
            if (!$st->fetch()) {
                break;
            }
            $name = $base . $i;
        }
        $email = mb_strtolower((string)($s['email'] ?? ''));
        $st = $pdo->prepare("SELECT 1 FROM $ut WHERE email = ?");
        $st->execute([$email]);
        if ($email === '' || $st->fetch()) {
            $email = $name . '.sso' . (int)$s['id'] . '@sso.invalid';
        }
        $pdo->prepare("INSERT INTO $ut (username, email, password_hash, sso_user_id, created_at) VALUES (?, ?, ?, ?, ?)")
            ->execute([$name, $email, password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), (int)$s['id'], now()]);
        $id = (int)$pdo->lastInsertId();
    }
    login_user($id);
    return null;
}

/** Je prihlásený používateľ administrátor appky? (SSO rola admin, alebo prvý účet pri lokálnom prihlásení) */
function app_is_admin(array $u): bool
{
    if (sso_enabled() && SsoClient::viaSso()) {
        return SsoClient::hasRole('admin');
    }
    return (int)$u['id'] === (int)cfg('admin_user_id', 1);
}

function app_updater(): AppUpdater
{
    require_once __DIR__ . '/updater.php';
    return new AppUpdater([
        'repo'          => (string)cfg('update.repo', 'richardgogola12/esp32station'),
        'github_token'  => (string)cfg('update.github_token', ''),
        'app_dir'       => APP_ROOT,
        'pdo'           => db(),
        'table_prefix'  => t(''),
        'preserve'      => ['config.php', 'storage/'],
        'backup_dir'    => APP_ROOT . '/storage/backups',
        'asset_pattern' => '/^esp32dth-web.*\.zip$/i',
    ]);
}
