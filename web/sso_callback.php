<?php
declare(strict_types=1);

// Návrat zo spoločného prihlásenia (SSO).
require __DIR__ . '/includes/bootstrap.php';
start_session();
if (!sso_enabled()) {
    redirect('login.php');
}
SsoClient::handleCallback();
