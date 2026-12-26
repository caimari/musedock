<?php
namespace Screenart\Musedock\Services\Mcp\Direct;

use RuntimeException;

/** Error del punto de token con su código de RFC 6749 §5.2 y su estado HTTP (solo lo usa client_credentials). */
final class OAuthError extends RuntimeException
{
    public function __construct(public readonly string $oauthCode, string $description, public readonly int $status = 400)
    {
        parent::__construct($description);
    }
}
