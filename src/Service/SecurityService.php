<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

class SecurityService
{
    private const ALGORITHM = 'aes-256-gcm';

    public function __construct(
        #[Autowire('%env(CLIENT_SECRET)%')]
        private string $clientSecret,
        #[Autowire('%env(ENCRYPTION_KEY)%')]
        private string $encryptionKey
    ) {
    }

    public function verifyTimestamp(int $timestamp): bool
    {
        return abs(time() - $timestamp) <= 300;
    }

    public function verifySignature(string $data, int $timestamp, string $receivedSignature): bool
    {
        $expectedSignature = hash_hmac('sha256', $data . $timestamp, $this->clientSecret);
        return hash_equals($expectedSignature, $receivedSignature);
    }

    public function decrypt(string $base64Payload): string
    {
        $decoded = base64_decode($base64Payload);
        if ($decoded === false) {
            throw new \RuntimeException('Invalid base64 payload.');
        }

        $ivLength = openssl_cipher_iv_length(self::ALGORITHM);
        $tagLength = 16;

        $iv = substr($decoded, 0, $ivLength);
        $tag = substr($decoded, $ivLength, $tagLength);
        $ciphertext = substr($decoded, $ivLength + $tagLength);

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::ALGORITHM,
            $this->encryptionKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($plaintext === false) {
            throw new \RuntimeException('Decryption failed.');
        }

        return $plaintext;
    }

    public function encrypt(string $plaintext): string
    {
        $ivLength = openssl_cipher_iv_length(self::ALGORITHM);
        $iv = random_bytes($ivLength);

        $ciphertext = openssl_encrypt(
            $plaintext,
            self::ALGORITHM,
            $this->encryptionKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            16
        );

        return base64_encode($iv . $tag . $ciphertext);
    }
}
