<?php

namespace App\Kota;

/** Kota refused a request, or could not be reached. The detail is what Kota said, when it said something. */
class KotaApiException extends \RuntimeException
{
    public function __construct(string $message, public readonly int $status = 0)
    {
        parent::__construct($message);
    }
}
