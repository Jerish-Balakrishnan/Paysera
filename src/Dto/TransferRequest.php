<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

class TransferRequest
{
    #[Assert\NotBlank]
    public string $fromAccountId;

    #[Assert\NotBlank]
    public string $toAccountId;

    #[Assert\NotBlank]
    #[Assert\Positive]
    #[Assert\Type('string')]
    #[Assert\Regex('/^\d+(\.\d{1,2})?$/')]
    public string $amount;

    #[Assert\NotBlank]
    #[Assert\Length(exactly: 3)]
    #[Assert\Regex('/^[A-Z]{3}$/')]
    public string $currency;
}
