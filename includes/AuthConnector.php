<?php
declare(strict_types=1);

namespace App\Database;

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/MySqlConnector.php';

/**
 * AuthConnector - Dedicated connection for the authentication/authorization tables:
 * users, roles, user_roles, menus, role_permissions, user_menu_favorites, pwdReset.
 *
 * By default it points at the same database as MySqlConnector (DB_NAME in
 * includes/secrets.php); the two classes stay separate so the auth tables can be
 * moved to their own database later without touching the pages.
 */
final class AuthConnector {
    private ?\mysqli $mysqli = null;

    public function __construct(
        private string $host   = DB_HOST,
        private string $user   = DB_USER,
        private string $pass   = DB_PASS,
        private string $dbname = DB_NAME_AUTH,
        private int    $port   = DB_PORT,
        private ?string $timezone = APP_TZ,
        private string $charset = 'utf8mb4'
    ) {}

    public function connect(): void {
        if ($this->mysqli instanceof \mysqli) { return; }
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        try {
            $this->mysqli = new \mysqli($this->host, $this->user, $this->pass, $this->dbname, $this->port);
            $this->mysqli->set_charset($this->charset);
            if ($this->timezone) {
                hub_db_set_timezone($this->mysqli, $this->timezone);
            }
        } catch (\mysqli_sql_exception $e) {
            $this->mysqli = null;
            throw new \RuntimeException('Auth MySQL Connect Failed: ' . $e->getMessage(), 0, $e);
        }
    }

    public function getMysqli(): \mysqli {
        if (!($this->mysqli instanceof \mysqli)) {
            $this->connect();
        }
        return $this->mysqli;
    }

    public function close(): void {
        if ($this->mysqli instanceof \mysqli) {
            try { $this->mysqli->close(); } catch (\Throwable $e) { /* already closed */ }
        }
        $this->mysqli = null;
    }

    public function __destruct() {
        $this->close();
    }
}
