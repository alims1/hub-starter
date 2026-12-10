<?php
// Copy this file to includes/secrets.php (which is gitignored) and edit.
// HUB_BASE, APP_NAME, APP_TZ, APP_URL and the DB_* keys can also be set as an environment
// variable of the same name; CSRF_MODE and SMTP are read from this file only.
return [
    // Sub-folder the app is served from, e.g. '/hub'. '' when served at the web root.
    'HUB_BASE' => '',
    // Name shown in page titles and the header.
    'APP_NAME' => 'Acme Hub',
    // Set this when the hub is behind a proxy (it also stops a forged Host header from poisoning reset links) or when password-reset / welcome e-mails must carry a fixed address; empty = use the request's host.
    // 'APP_URL' => 'https://hub.example.com',
    // Time zone for dates and the database session, e.g. 'America/New_York' (default 'UTC').
    'APP_TZ' => 'UTC',
    // MySQL/MariaDB server host.
    'DB_HOST' => '127.0.0.1',
    // MySQL/MariaDB server port (default 3306).
    // 'DB_PORT' => 3306,
    // Database user.
    'DB_USER' => 'hub',
    // Database password.
    'DB_PASS' => 'change-me',
    // Database name (used for both the app and the auth tables).
    'DB_NAME' => 'hub',
    // CSRF protection: 'enforce' (default) refuses a signed-in write without a valid token;
    // 'report' only logs it - use it briefly while bringing over old pages, then switch back.
    // 'CSRF_MODE' => 'enforce',
    // Outgoing mail (password reset, welcome e-mails). Mail stays switched off until host and from are set.
    // 'SMTP' => [
    //     'host'      => 'smtp.example.com',
    //     'port'      => 587,
    //     'secure'    => 'tls',               // 'tls' (port 587), 'ssl' (port 465) or '' (none)
    //     'user'      => 'hub@example.com',
    //     'pass'      => 'app-password',
    //     'from'      => 'hub@example.com',
    //     'from_name' => 'Acme Hub',
    // ],
];
