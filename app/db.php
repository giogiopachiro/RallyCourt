<?php
declare(strict_types=1);

final class Database
{
    private ?PDO $sqlite = null;
    private $sqlServer = null;

    public function __construct()
    {
        $configPath = __DIR__ . '/config.local.php';
        if (is_file($configPath)) {
            $config = require $configPath;
            if (!function_exists('sqlsrv_connect')) {
                throw new RuntimeException('The SQLSRV PHP extension is missing.');
            }
            // Local SQL Server setup with Windows Authentication.
            $this->sqlServer = sqlsrv_connect($config['server'], [
                'Database' => $config['database'],
                'CharacterSet' => 'UTF-8',
                'Encrypt' => true,
                'TrustServerCertificate' => true,
            ]);
            if ($this->sqlServer === false) {
                throw new RuntimeException(print_r(sqlsrv_errors(), true));
            }
            return;
        }

        $this->sqlite = new PDO('sqlite:' . __DIR__ . '/../database/rallycourt.sqlite');
        $this->sqlite->exec('PRAGMA foreign_keys = ON');
        $this->sqlite->exec('PRAGMA busy_timeout = 5000');
        $this->seedSqlite();
    }

    public function updateDemoNames(): void
    {
        // Keep older classroom databases compatible without touching their bookings.
        $oldNames = "id IN (1, 2) AND name IN ('Alex Reyes', 'Sam Cruz')";
        if ($this->query("SELECT id FROM Users WHERE {$oldNames}")) {
            $this->query("UPDATE Users SET name = ? WHERE {$oldNames}", ['Gio Villadarez']);
        }
    }

    public function engine(): string
    {
        return $this->sqlite ? 'SQLite' : 'SQL Server';
    }

    public function query(string $sql, array $params = []): array
    {
        if ($this->sqlite) {
            $statement = $this->sqlite->prepare($sql);
            $statement->execute($params);
            return $statement->columnCount() ? $statement->fetchAll(PDO::FETCH_ASSOC) : [];
        }

        $statement = sqlsrv_query($this->sqlServer, $sql, $params);
        if ($statement === false) {
            throw new RuntimeException(print_r(sqlsrv_errors(), true));
        }
        $rows = [];
        try {
            if (sqlsrv_num_fields($statement) > 0) {
                while (($row = sqlsrv_fetch_array($statement, SQLSRV_FETCH_ASSOC)) !== null) {
                    if ($row === false) {
                        throw new RuntimeException(print_r(sqlsrv_errors(), true));
                    }
                    $rows[] = $row;
                }
            }
        } finally {
            sqlsrv_free_stmt($statement);
        }
        return $rows;
    }

    public function transaction(callable $work): void
    {
        if ($this->sqlite) {
            $this->sqlite->exec('BEGIN IMMEDIATE');
        } elseif (!sqlsrv_begin_transaction($this->sqlServer)) {
            throw new RuntimeException('Could not start a SQL Server transaction.');
        }

        try {
            $work();
            if ($this->sqlite) {
                $this->sqlite->exec('COMMIT');
            } elseif (!sqlsrv_commit($this->sqlServer)) {
                throw new RuntimeException('Could not commit the SQL Server transaction.');
            }
        } catch (Throwable $error) {
            if ($this->sqlite) {
                $this->sqlite->exec('ROLLBACK');
            } else {
                sqlsrv_rollback($this->sqlServer);
            }
            throw $error;
        }
    }

    private function seedSqlite(): void
    {
        $exists = "SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'Users'";
        if ($this->query($exists)) {
            return;
        }
        $this->transaction(function () use ($exists): void {
            if ($this->query($exists)) {
                return;
            }
            foreach (['schema.sql', 'sample-data.sql'] as $file) {
                $this->sqlite->exec(file_get_contents(__DIR__ . '/../database/' . $file));
            }

            $slot = 0;
            $date = new DateTimeImmutable('tomorrow');
            for ($day = 0; $day < 60; $day++) {
                for ($court = 1; $court <= 3; $court++) {
                    foreach (['09:00', '13:00', '17:00'] as $time) {
                        $this->query('INSERT INTO CourtSlots VALUES (?, ?, ?, ?)', [
                            ++$slot, $court, $date->format('Y-m-d'), $time,
                        ]);
                    }
                }
                $date = $date->modify('+1 day');
            }
            $this->query('INSERT INTO OpenPlaySessions VALUES (?, ?, ?, ?)', [3, 'Social doubles', 8, 2]);
        });
    }
}
