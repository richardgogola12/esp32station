<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
start_session();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $viaSso = sso_enabled() && SsoClient::viaSso();
    logout_user();
    if ($viaSso) {
        SsoClient::logout(absolute_url('index.php'));
    }
    flash('success', 'Bol si odhlásený.');
    redirect('login.php');
}
redirect('index.php');
