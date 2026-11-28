<?php

declare(strict_types=1);

namespace MauticPlugin\FeerCampaignBundle\Exception;

/**
 * Błąd odpowiedzi zewnętrznego API (SZO albo bramki SMS).
 *
 * recoverable = true: warto ponowić (timeout, błąd sieci, 429, 5xx);
 * recoverable = false: błąd po naszej stronie lub odrzucenie (4xx, zła odpowiedź).
 */
class ApiException extends \RuntimeException
{
    public function __construct(
        string $message,
        private bool $recoverable,
        private ?int $statusCode = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function isRecoverable(): bool
    {
        return $this->recoverable;
    }

    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }
}
