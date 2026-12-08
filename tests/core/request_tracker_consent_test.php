<?php
/** The real server tracker must not create identifiers or write visits without analytics permission. */
namespace Screenart\Musedock\Services {
    final class WebAnalytics
    {
        public static bool $allowed = false;
        public static function trackingAllowed(): bool { return self::$allowed; }
    }
}
namespace Screenart\Musedock\Security {
    final class IPHelper { public static function getRealIP(): string { return '127.0.0.1'; } }
}
namespace Screenart\Musedock {
    final class Database
    {
        public static int $connections = 0;
        public static array $inserts = [];
        public static function connect(): object
        {
            self::$connections++;
            return new class {
                public function prepare(string $sql): object
                {
                    return new class {
                        public function execute(array $params): void { Database::$inserts[] = $params; }
                    };
                }
            };
        }
    }
    final class Logger { public static function error(string $message): void { throw new \RuntimeException($message); } }
}
namespace {
    require dirname(__DIR__, 2) . '/core/Analytics/RequestTracker.php';
    use Screenart\Musedock\Analytics\RequestTracker;
    use Screenart\Musedock\Database;
    use Screenart\Musedock\Services\WebAnalytics;

    $checks = 0;
    $ok = static function (bool $pass, string $label) use (&$checks): void {
        if (!$pass) { throw new \RuntimeException($label); }
        $checks++;
    };
    $_COOKIE = [];
    $_SERVER = ['REQUEST_URI' => '/fixture-page', 'HTTP_USER_AGENT' => 'Chrome fixture'];
    RequestTracker::track(40, 'fixture.example', 'fixture-session');
    $ok(Database::$connections === 0 && Database::$inserts === [], 'Initial visit cannot write analytics without permission');
    $ok(!isset($_COOKIE['_musedock_vid']), 'Initial visit cannot create a persistent analytics cookie');
    RequestTracker::track(40, 'fixture.example', 'fixture-session', str_repeat('a', 32));
    $ok(Database::$connections === 0, 'An explicitly provided visitor ID cannot bypass consent');
    WebAnalytics::$allowed = true;
    RequestTracker::track(40, 'fixture.example', 'fixture-session');
    $ok(count(Database::$inserts) === 1 && Database::$inserts[0][0] === 40, 'Opted-in visit is recorded for the right tenant');
    $ok(isset($_COOKIE['_musedock_vid']), 'Visitor identifier remains available after opt-in');
    $connections = Database::$connections;
    WebAnalytics::$allowed = false;
    RequestTracker::track(40, 'fixture.example', 'fixture-session');
    $ok(Database::$connections === $connections && count(Database::$inserts) === 1, 'Withdrawal stops recording even with an existing identifier');
    WebAnalytics::$allowed = true;
    RequestTracker::track(40, 'fixture.example', 'fixture-session');
    $ok(count(Database::$inserts) === 2, 'Reacceptance restores permitted analytics');
    echo "OK: {$checks} real tracker checks with isolated fixtures; no production DB or network.\n";
}
