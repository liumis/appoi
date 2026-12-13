<?php

declare(strict_types=1);

namespace App\Services\Espbi;

use RuntimeException;

/**
 * ESPBI užklausa negrąžino tinkamo atsakymo.
 * Atsakyme yra HTTP kodas ir serverio paaiškinimas, be pasirašymo raktų.
 */
class EspbiException extends RuntimeException
{
    public function __construct(public readonly EspbiResponse $response, string $message = '')
    {
        parent::__construct($message !== '' ? $message : $response->failureText());
    }
}
