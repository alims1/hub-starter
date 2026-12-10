<?php
/**
 * Outgoing mail settings, read from includes/secrets.php:
 *
 *   'SMTP' => [
 *       'host'      => 'smtp.example.com',
 *       'port'      => 587,
 *       'secure'    => 'tls',          // 'tls' (STARTTLS, port 587), 'ssl' (port 465) or '' (none)
 *       'user'      => 'hub@example.com',
 *       'pass'      => 'app-password',
 *       'from'      => 'hub@example.com',
 *       'from_name' => 'Hub',
 *   ],
 *
 * Defines SMTP_HOST, SMTP_PORT, SMTP_SECURE, SMTP_USER, SMTP_PASS, SMTP_FROM,
 * SMTP_FROM_NAME and SMTP_CONFIGURED. A missing or partial block never fails
 * the page: SMTP_CONFIGURED is false, and a page that would send mail checks it
 * and says mail is not set up instead of sending.
 */
require_once __DIR__ . '/config.php';

if (!defined('SMTP_CONFIGURED')) {
    (static function (): void {
        $smtp = hub_secrets()['SMTP'] ?? [];
        if (!is_array($smtp)) {
            $smtp = [];
        }
        define('SMTP_HOST', trim((string) ($smtp['host'] ?? '')));
        define('SMTP_PORT', (int) ($smtp['port'] ?? 587));
        define('SMTP_SECURE', strtolower(trim((string) ($smtp['secure'] ?? 'tls'))));
        define('SMTP_USER', (string) ($smtp['user'] ?? ''));
        define('SMTP_PASS', (string) ($smtp['pass'] ?? ''));
        define('SMTP_FROM', trim((string) ($smtp['from'] ?? '')));
        define('SMTP_FROM_NAME', (string) ($smtp['from_name'] ?? (defined('APP_NAME') ? APP_NAME : 'Hub')));
        define('SMTP_CONFIGURED', SMTP_HOST !== '' && SMTP_FROM !== '');
    })();
}
