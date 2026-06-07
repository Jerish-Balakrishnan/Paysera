<?php

namespace App\Tests\Integration;

use App\Entity\Account;
use App\Tests\Traits\SecurityTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

class TransferControllerTest extends WebTestCase
{
    use SecurityTestTrait;

    private EntityManagerInterface $entityManager;
    private $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = self::getContainer()->get('doctrine')->getManager();
        
        $cache = self::getContainer()->get('idempotency.cache');
        $cache->clear();

        // Setup schema
        $schemaTool = new \Doctrine\ORM\Tools\SchemaTool($this->entityManager);
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);
    }

    public function testTransferApiSuccess(): void
    {
        $sourceId = Uuid::v4();
        $destId = Uuid::v4();
        $this->createAccounts($sourceId, $destId);

        $payload = json_encode([
            'fromAccountId' => $sourceId->toRfc4122(),
            'toAccountId' => $destId->toRfc4122(),
            'amount' => '30.00',
            'currency' => 'EUR',
        ]);

        $encryptedBody = $this->encryptPayload($payload);
        $timestamp = time();
        $headers = array_merge(
            ['CONTENT_TYPE' => 'application/json'],
            $this->getSecurityHeaders($encryptedBody, $timestamp)
        );

        $this->client->request('POST', '/api/v1/transfers', [], [], $headers, $encryptedBody);

        $response = $this->client->getResponse();
        $this->assertEquals(201, $response->getStatusCode());
        
        $data = json_decode($response->getContent(), true);
        $this->assertEquals('success', $data['status']);
    }

    public function testInvalidSignature(): void
    {
        $payload = $this->encryptPayload(json_encode(['foo' => 'bar']));
        $headers = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X-Timestamp' => time(),
            'HTTP_X-Signature' => 'invalid-signature',
        ];

        $this->client->request('POST', '/api/v1/transfers', [], [], $headers, $payload);

        $this->assertEquals(403, $this->client->getResponse()->getStatusCode());
        $this->assertEquals('Invalid signature.', json_decode($this->client->getResponse()->getContent(), true)['error']);
    }

    public function testExpiredTimestamp(): void
    {
        $payload = $this->encryptPayload(json_encode(['foo' => 'bar']));
        $timestamp = time() - 600;
        $headers = array_merge(
            ['CONTENT_TYPE' => 'application/json'],
            $this->getSecurityHeaders($payload, $timestamp)
        );

        $this->client->request('POST', '/api/v1/transfers', [], [], $headers, $payload);

        $this->assertEquals(403, $this->client->getResponse()->getStatusCode());
        $this->assertEquals('Request expired.', json_decode($this->client->getResponse()->getContent(), true)['error']);
    }

    public function testMissingHeaders(): void
    {
        $this->client->request('POST', '/api/v1/transfers', [], [], ['CONTENT_TYPE' => 'application/json'], 'raw-data');
        $this->assertEquals(403, $this->client->getResponse()->getStatusCode());
    }

    public function testInvalidPayloadEncryption(): void
    {
        $timestamp = time();
        $badPayload = 'not-base64-and-not-encrypted';
        $headers = array_merge(
            ['CONTENT_TYPE' => 'application/json'],
            $this->getSecurityHeaders($badPayload, $timestamp)
        );

        $this->client->request('POST', '/api/v1/transfers', [], [], $headers, $badPayload);

        $this->assertEquals(400, $this->client->getResponse()->getStatusCode());
        $this->assertEquals('Invalid payload.', json_decode($this->client->getResponse()->getContent(), true)['error']);
    }

    public function testValidationError(): void
    {
        $payload = json_encode([
            'fromAccountId' => 'invalid-uuid',
            'toAccountId' => Uuid::v4()->toRfc4122(),
            'amount' => '-10.00',
            'currency' => 'invalid',
        ]);

        $encryptedBody = $this->encryptPayload($payload);
        $timestamp = time();
        $headers = array_merge(
            ['CONTENT_TYPE' => 'application/json'],
            $this->getSecurityHeaders($encryptedBody, $timestamp)
        );

        $this->client->request('POST', '/api/v1/transfers', [], [], $headers, $encryptedBody);

        $this->assertEquals(400, $this->client->getResponse()->getStatusCode());
        $this->assertArrayHasKey('errors', json_decode($this->client->getResponse()->getContent(), true));
    }

    public function testBusinessLogicError(): void
    {
        $sourceId = Uuid::v4();
        $destId = Uuid::v4();
        $this->createAccounts($sourceId, $destId, '5.00'); // Low balance

        $payload = json_encode([
            'fromAccountId' => $sourceId->toRfc4122(),
            'toAccountId' => $destId->toRfc4122(),
            'amount' => '30.00',
            'currency' => 'EUR',
        ]);

        $encryptedBody = $this->encryptPayload($payload);
        $timestamp = time();
        $headers = $this->getSecurityHeaders($encryptedBody, $timestamp);

        $this->client->request('POST', '/api/v1/transfers', [], [], $headers, $encryptedBody);

        $this->assertEquals(422, $this->client->getResponse()->getStatusCode());
        $this->assertEquals('Insufficient funds in source account.', json_decode($this->client->getResponse()->getContent(), true)['error']);
    }

    public function testIdempotencySuccess(): void
    {
        $sourceId = Uuid::v4();
        $destId = Uuid::v4();
        $this->createAccounts($sourceId, $destId);

        $payload = json_encode([
            'fromAccountId' => $sourceId->toRfc4122(),
            'toAccountId' => $destId->toRfc4122(),
            'amount' => '10.00',
            'currency' => 'EUR',
        ]);

        $encryptedBody = $this->encryptPayload($payload);
        $timestamp = time();
        $headers = array_merge(
            ['HTTP_Idempotency-Key' => 'unique-key-1'],
            $this->getSecurityHeaders($encryptedBody, $timestamp)
        );

        // First request
        $this->client->request('POST', '/api/v1/transfers', [], [], $headers, $encryptedBody);
        $this->assertEquals(201, $this->client->getResponse()->getStatusCode());
        $firstResponse = $this->client->getResponse()->getContent();

        // Second request
        $this->client->request('POST', '/api/v1/transfers', [], [], $headers, $encryptedBody);
        $this->assertEquals(200, $this->client->getResponse()->getStatusCode());
        $this->assertEquals($firstResponse, $this->client->getResponse()->getContent());
    }

    public function testCurrencyMismatch(): void
    {
        $sourceId = Uuid::v4();
        $destId = Uuid::v4();
        $this->createAccounts($sourceId, $destId);

        $payload = json_encode([
            'fromAccountId' => $sourceId->toRfc4122(),
            'toAccountId' => $destId->toRfc4122(),
            'amount' => '10.00',
            'currency' => 'USD', // Request USD but accounts are EUR
        ]);

        $encryptedBody = $this->encryptPayload($payload);
        $timestamp = time();
        $headers = $this->getSecurityHeaders($encryptedBody, $timestamp);

        $this->client->request('POST', '/api/v1/transfers', [], [], $headers, $encryptedBody);

        $this->assertEquals(422, $this->client->getResponse()->getStatusCode());
        $this->assertEquals('Currency mismatch between accounts or transfer amount.', json_decode($this->client->getResponse()->getContent(), true)['error']);
    }

    private function createAccounts(Uuid $sourceId, Uuid $destId, string $sourceBalance = '100.00'): void
    {
        $sourceAccount = new Account($sourceId, $sourceBalance, 'EUR');
        $destAccount = new Account($destId, '50.00', 'EUR');

        $this->entityManager->persist($sourceAccount);
        $this->entityManager->persist($destAccount);
        $this->entityManager->flush();
    }
}
