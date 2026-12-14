<?php
declare(strict_types=1);

final class Db
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (!self::$pdo) {
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                Config::get('DB_HOST', 'localhost'), (int) Config::get('DB_PORT', '3306'), Config::get('DB_NAME', ''));
            $opts = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
                PDO::ATTR_TIMEOUT => 10,
            ];
            // Shared hosting briefly refuses new connections when it is busy (2002 "Operation not permitted",
            // 1040/1203 too many connections, 2006 gone away): wait a moment and try again before failing.
            for ($try = 1; ; $try++) {
                try {
                    self::$pdo = new PDO($dsn, (string) Config::get('DB_USER', ''), (string) Config::get('DB_PASSWORD', ''), $opts);
                    // Long jobs (sending photos to WordPress, AI calls) leave the connection idle for a while;
                    // shared hosting closes idle connections quickly, so ask for a longer timeout.
                    try { self::$pdo->exec('SET SESSION wait_timeout = 900'); } catch (PDOException $e) { /* not allowed: reconnect below handles it */ }
                    break;
                } catch (PDOException $e) {
                    $transient = preg_match('/\[(2002|2006|2013|1040|1203)\]|Operation not permitted|Too many connections/i', $e->getMessage());
                    if (!$transient || $try >= 4) throw $e;
                    usleep([0, 300000, 800000, 1500000][$try]);
                }
            }
        }
        return self::$pdo;
    }

    /** Runs a statement; returns all rows for SELECT-like queries. */
    public static function q(string $sql, array $args = []): array
    {
        $st = self::run($sql, $args);
        return $st->columnCount() ? $st->fetchAll() : [];
    }

    /** Prepares and runs a statement; if the server dropped an idle connection, reconnects once and retries. */
    private static function run(string $sql, array $args): PDOStatement
    {
        try {
            $st = self::pdo()->prepare($sql);
            $st->execute(array_values($args));
            return $st;
        } catch (PDOException $e) {
            $gone = preg_match('/\b(2006|2013)\b|gone away|Lost connection/i', $e->getMessage());
            if (!$gone || (self::$pdo && self::$pdo->inTransaction())) throw $e;
            self::$pdo = null;
            $st = self::pdo()->prepare($sql);
            $st->execute(array_values($args));
            return $st;
        }
    }

    public static function one(string $sql, array $args = []): ?array
    {
        $rows = self::q($sql, $args);
        return $rows[0] ?? null;
    }

    public static function val(string $sql, array $args = [])
    {
        $row = self::one($sql, $args);
        return $row ? reset($row) : null;
    }

    /** INSERT/UPDATE/DELETE; returns the insert id (inserts) or affected rows. */
    public static function exec(string $sql, array $args = []): int
    {
        $st = self::run($sql, $args);
        $id = (int) self::pdo()->lastInsertId();
        return stripos(ltrim($sql), 'INSERT') === 0 ? $id : $st->rowCount();
    }

    /** UPDATE table SET <fields> WHERE id = ? */
    public static function update(string $table, int $id, array $fields): void
    {
        if (!$fields) return;
        $sets = implode(', ', array_map(fn ($k) => "`$k` = ?", array_keys($fields)));
        self::exec("UPDATE `$table` SET $sets WHERE id = ?", [...array_values($fields), $id]);
    }
}
