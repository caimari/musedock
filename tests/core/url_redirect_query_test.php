<?php
/** Isolated redirect checks: no database, production maps, network or filesystem writes. */
namespace Screenart\Musedock\Services {
    // Non-GET/HEAD requests must return before looking for a redirect map.
    function is_file(string $path): bool
    {
        throw new \RuntimeException('Unexpected redirect map lookup for a non-GET/HEAD request');
    }
}

namespace {
    require __DIR__ . '/../../core/Services/UrlRedirects.php';

    use Screenart\Musedock\Services\UrlRedirects;

    $checks = 0;
    $same = static function (string $expected, string $actual, string $label) use (&$checks): void {
        if ($actual !== $expected) {
            throw new \RuntimeException($label . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
        $checks++;
    };

    $same('/', UrlRedirects::resolveTarget('/?{query}'), 'Empty query leaves no trailing question mark');
    $same('/?lang=en', UrlRedirects::resolveTarget('/?{query}', 'lang=en'), 'Language survives an opted-in redirect');
    $same('/?lang=es&utm_source=awards&utm_campaign=launch', UrlRedirects::resolveTarget('/?{query}', 'lang=es&utm_source=awards&utm_campaign=launch'), 'Language and tracking parameters survive together');
    $same('/new?return=%2Fparticipate%2Fmy-area&label=a+b%2Bc', UrlRedirects::resolveTarget('/new?{query}', 'return=%2Fparticipate%2Fmy-area&label=a+b%2Bc'), 'Encoded values and plus signs remain byte-for-byte unchanged');
    $same('/?x=%0d%0a', UrlRedirects::resolveTarget('/?{query}', 'x=%0d%0a'), 'Percent-encoded CR/LF remain URL data rather than header line breaks');
    $same('/?0', UrlRedirects::resolveTarget('/?{query}', '0'), 'A nonempty zero query is preserved');
    $same('https://example.test/new?lang=en', UrlRedirects::resolveTarget('https://example.test/new?{query}', 'lang=en'), 'Absolute opted-in targets retain their own origin');

    $same('/new', UrlRedirects::resolveTarget('/new', 'lang=en'), 'Legacy path target does not inherit the query');
    $same('/new?lang=es', UrlRedirects::resolveTarget('/new?lang=es', 'lang=en&utm_source=awards'), 'Legacy target with its own query remains unchanged');
    $same('/new?lang=es', UrlRedirects::resolveTarget('/new?lang=es'), 'Legacy target query is retained when the request query is empty');
    $same('/new?value={query}', UrlRedirects::resolveTarget('/new?value={query}', 'lang=en'), 'Placeholder inside a query value is not an opt-in suffix');
    $same('/new?{query}#details', UrlRedirects::resolveTarget('/new?{query}#details', 'lang=en'), 'Placeholder before a fragment is not a terminal suffix');
    $same('/new?{QUERY}', UrlRedirects::resolveTarget('/new?{QUERY}', 'lang=en'), 'Opt-in suffix is case-sensitive');

    foreach (["lang=en\r\nX-Test: injected", "lang=en\rX-Test: injected", "lang=en\nX-Test: injected"] as $query) {
        $same('/new', UrlRedirects::resolveTarget('/new?{query}', $query), 'Raw header line breaks cause the query to be omitted');
    }

    $originalServer = $_SERVER;
    try {
        $_SERVER['HTTP_HOST'] = 'example.test';
        $_SERVER['REQUEST_URI'] = '/participate?lang=en';
        $_SERVER['QUERY_STRING'] = 'lang=en';
        foreach (['POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'] as $method) {
            $_SERVER['REQUEST_METHOD'] = $method;
            $headers = headers_list();
            UrlRedirects::handle();
            $same(serialize($headers), serialize(headers_list()), $method . ' neither reads a redirect map nor changes headers');
        }
    } finally {
        $_SERVER = $originalServer;
    }

    echo "OK: $checks redirect query checks; no database, production maps or network.\n";
}
