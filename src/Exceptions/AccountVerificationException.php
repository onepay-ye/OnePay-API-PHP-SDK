<?php

namespace OnePay\Exceptions;

use Throwable;

/**
 * Raised when the mandatory account verification fails.
 *
 * The OnePay API requires a successful `GET /{gateway}/accountinfo` call before
 * any order is created: it proves the merchant credentials are valid and returns
 * the payment methods enabled in the merchant control panel.
 */
class AccountVerificationException extends OnePayException
{
    private string $errorCode;

    public function __construct(string $errorCode, string $message, int $code = 0, ?Throwable $previous = null)
    {
        $this->errorCode = $errorCode;

        parent::__construct($message, $code, $previous);
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }
}
