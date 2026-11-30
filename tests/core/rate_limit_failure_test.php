<?php
/** Exercise the real limiter against an isolated SQLite store, including outages. */
namespace Screenart\Musedock {
    class Database {
        public static \PDO $db;
        public static function connect(): \PDO { return self::$db; }
        public static function getDriver(): object { return new class { public function dateDiff(...$args): string { return '0'; } }; }
    }
    class Logger { public static function log(...$args): void {} public static function exception(...$args): void {} }
}
namespace {
    require dirname(__DIR__,2).'/core/Env.php';
    \Screenart\Musedock\Env::load('/nonexistent-rate-limit-test-env');
    require dirname(__DIR__,2).'/core/Security/RateLimiter.php';
    $db=new PDO('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $db->sqliteCreateFunction('NOW',fn()=>gmdate('Y-m-d H:i:s'));
    \Screenart\Musedock\Database::$db=$db;
    $db->exec('CREATE TABLE rate_limits(identifier TEXT,attempts INTEGER,expires_at TEXT,created_at TEXT)');
    if (!\Screenart\Musedock\Security\RateLimiter::check('account|127.0.0.1')) throw new RuntimeException('new account was blocked');
    $db->exec("INSERT INTO rate_limits VALUES('account|127.0.0.1',5,'2099-01-01',NULL)");
    if (\Screenart\Musedock\Security\RateLimiter::check('account|127.0.0.1')) throw new RuntimeException('exhausted account was allowed');
    $db->exec('DROP TABLE rate_limits');
    if (\Screenart\Musedock\Security\RateLimiter::check('account|127.0.0.1')) throw new RuntimeException('storage failure bypassed brute-force protection');
    echo "PASS: rate limiter allows new accounts, blocks exhausted counters and fails closed on storage failure\n";
}
