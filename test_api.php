<?php

/**
 * PRODUCTION-READY MANUAL TEST SCRIPT
 * 
 * This script handles the complex security handshake required by the API:
 * 1. AES-256-GCM Encryption
 * 2. HMAC-SHA256 Signature
 * 3. Timestamp & Idempotency management
 */

// 1. Load keys from .env or use defaults from implementation
$clientSecret = '0eff8cb58787701be160b1bbb7d1061bee8a55294bd0524c67fc5a98c574f5a5';
$encryptionKey = '39ee33c3feeff72275cedf3152f058d4';
$apiUrl = 'http://localhost:8080/api/v1/transfers';

// 2. Prepare the real payload
// Note: In a real scenario, you'd use UUIDs existing in your DB.
$payload = json_encode([
    'fromAccountId' => '11111111-1111-1111-1111-111111111111', 
    'toAccountId'   => '22222222-2222-2222-2222-222222222222',
    'amount'        => '15.75',
    'currency'      => 'EUR'
]);

echo "--- 1. Original Payload ---\n$payload\n\n";

// 3. Encrypt (AES-256-GCM) - This makes it not human-readable
$ivLength = openssl_cipher_iv_length('aes-256-gcm');
$iv = random_bytes($ivLength);
$ciphertext = openssl_encrypt($payload, 'aes-256-gcm', $encryptionKey, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
$encryptedPayload = base64_encode($iv . $tag . $ciphertext);

echo "--- 2. Encrypted Body (Not human readable) ---\n$encryptedPayload\n\n";

// 4. Sign the request (HMAC-SHA256)
$timestamp = time();
$signature = hash_hmac('sha256', $encryptedPayload . $timestamp, $clientSecret);

// 5. Build Headers
$headers = [
    'Content-Type: application/json',
    "X-Timestamp: $timestamp",
    "X-Signature: $signature",
    "Idempotency-Key: " . bin2hex(random_bytes(16))
];

echo "--- 3. Headers ---\n";
foreach($headers as $h) echo "$h\n";
echo "\n";

// 6. Execute via cURL
$ch = curl_init($apiUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $encryptedPayload);
curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "--- 4. Final API Response (HTTP $httpCode) ---\n";
$decodedResponse = json_decode($response, true);
echo json_encode($decodedResponse, JSON_PRETTY_PRINT) . "\n";

if ($httpCode === 422 || $httpCode === 400) {
    echo "\nTIP: If you see 'Account not found', you need to seed your database first!\n";
}
