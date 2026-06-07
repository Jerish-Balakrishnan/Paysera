<?php

namespace App\Exception;

class TransferException extends \RuntimeException
{
    public static function insufficientFunds(): self
    {
        return new self('Insufficient funds in source account.');
    }

    public static function accountNotFound(string $id): self
    {
        return new self(sprintf('Account with ID %s not found.', $id));
    }

    public static function currencyMismatch(): self
    {
        return new self('Currency mismatch between accounts or transfer amount.');
    }

    public static function sameAccount(): self
    {
        return new self('Source and destination accounts must be different.');
    }

    public static function invalidAmount(): self
    {
        return new self('Transfer amount must be greater than zero.');
    }
}
