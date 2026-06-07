<?php

namespace App\Tests\Traits;

use App\Service\SecurityService;

trait SecurityTestTrait
{
    protected function getSecurityHeaders(string $content, int $timestamp): array
    {
        /** @var SecurityService $securityService */
        $securityService = self::getContainer()->get(SecurityService::class);
        
        $signature = hash_hmac('sha256', $content . $timestamp, $_ENV['CLIENT_SECRET']);

        return [
            'HTTP_X-Timestamp' => $timestamp,
            'HTTP_X-Signature' => $signature,
        ];
    }

    protected function encryptPayload(string $plaintext): string
    {
        /** @var SecurityService $securityService */
        $securityService = self::getContainer()->get(SecurityService::class);
        return $securityService->encrypt($plaintext);
    }
}
