<?php

namespace Modules\InstagramGallery\Services;

/** Error de la API de Meta. $uncertain: no se sabe si la operación llegó a hacerse (no se debe repetir sin comprobar). */
class MetaApiException extends \Exception
{
    public function __construct(string $message, public readonly bool $uncertain = false, public readonly int $http = 0, public readonly int $apiCode = 0)
    {
        parent::__construct($message, $apiCode);
    }
}
