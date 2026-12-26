<?php

namespace App\Services\Flow;

/** Regula de flux incalcata; mesajul e afisat ca atare personalului. */
class FlowException extends \RuntimeException
{
    /** @param list<string> $details */
    public function __construct(string $message, public readonly array $details = [])
    {
        parent::__construct($message);
    }
}
