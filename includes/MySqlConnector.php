<?php
declare(strict_types=1);

namespace App\Database;

require_once __DIR__ . '/config.php';

/**
 * Connection to the app database (business data). Defaults come from
 * includes/config.php; pass named arguments to reach a second database, e.g.
 * new MySqlConnector(dbname: 'reports').
 *
 * Keep a reference to the connector for as long as you use the connection:
 * a temporary ((new MySqlConnector())->getMysqli()) is garbage-collected and
 * its destructor closes the connection mid-page.
 */
final class MySqlConnector {
    private ?\mysqli $mysqli = null;

    public function __construct(
        private string $host   = DB_HOST,
        private string $user   = DB_USER,
        private string $pass   = DB_PASS,
        private string $dbname = DB_NAME_APP,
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
            throw new \RuntimeException('MySQL Connect Failed: ' . $e->getMessage(), 0, $e);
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
            // Swallow a double-close: a caller that closed the raw mysqli itself leaves this
            // reference dangling, and under MYSQLI_REPORT_STRICT a second ->close() throws.
            try { $this->mysqli->close(); } catch (\Throwable $e) { /* already closed */ }
        }
        $this->mysqli = null;
    }

    public function __destruct() {
        $this->close();
    }
}

if (!function_exists(__NAMESPACE__ . '\hub_db_set_timezone')) {
    /**
     * Set the session time zone by name; fall back to the zone's current UTC offset when the
     * server has no time-zone tables loaded (a fresh MySQL/MariaDB install often does not).
     */
    function hub_db_set_timezone(\mysqli $db, string $timezone): void {
        try {
            $db->query("SET time_zone = '" . $db->real_escape_string($timezone) . "'");
        } catch (\mysqli_sql_exception $e) {
            $offset = (new \DateTimeImmutable('now', new \DateTimeZone($timezone)))->format('P');
            $db->query("SET time_zone = '" . $db->real_escape_string($offset) . "'");
        }
    }
}
