<?php

namespace App\Tests\Unit;

use App\Entity\Account;
use App\Entity\Transfer;
use App\Exception\TransferException;
use App\Service\TransferService;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

class TransferServiceTest extends TestCase
{
    private EntityManagerInterface $entityManager;
    private LoggerInterface $logger;
    private TransferService $transferService;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->transferService = new TransferService($this->entityManager, $this->logger);
    }

    private function mockTransaction(): void
    {
        $this->entityManager->method('wrapInTransaction')
            ->willReturnCallback(fn($callback) => $callback());
    }

    public function testTransferSuccess(): void
    {
        $this->mockTransaction();
        $sourceId = Uuid::v4();
        $destId = Uuid::v4();
        $sourceAccount = new Account($sourceId, '100.00', 'EUR');
        $destAccount = new Account($destId, '50.00', 'EUR');

        $this->entityManager->expects($this->exactly(2))
            ->method('find')
            ->willReturnCallback(function ($class, $id) use ($sourceId, $destId, $sourceAccount, $destAccount) {
                if ($id->equals($sourceId)) return $sourceAccount;
                if ($id->equals($destId)) return $destAccount;
                return null;
            });

        $transfer = $this->transferService->transfer($sourceId, $destId, '30.00', 'EUR');

        $this->assertInstanceOf(Transfer::class, $transfer);
        $this->assertEquals('70.00', $sourceAccount->getBalance());
        $this->assertEquals('80.00', $destAccount->getBalance());
    }

    public function testTransferInsufficientFunds(): void
    {
        $this->mockTransaction();
        $sourceId = Uuid::v4();
        $destId = Uuid::v4();
        $sourceAccount = new Account($sourceId, '10.00', 'EUR');
        $destAccount = new Account($destId, '50.00', 'EUR');

        $this->entityManager->method('find')
            ->willReturnCallback(function ($class, $id) use ($sourceId, $destId, $sourceAccount, $destAccount) {
                if ($id->equals($sourceId)) return $sourceAccount;
                if ($id->equals($destId)) return $destAccount;
                return null;
            });

        $this->expectException(TransferException::class);
        $this->expectExceptionMessage('Insufficient funds');

        $this->transferService->transfer($sourceId, $destId, '30.00', 'EUR');
    }

    public function testTransferSameAccount(): void
    {
        $id = Uuid::v4();
        $this->expectException(TransferException::class);
        $this->expectExceptionMessage('Source and destination accounts must be different');

        $this->transferService->transfer($id, $id, '10.00', 'EUR');
    }

    public function testTransferInvalidAmount(): void
    {
        $this->expectException(TransferException::class);
        $this->expectExceptionMessage('Transfer amount must be greater than zero');

        $this->transferService->transfer(Uuid::v4(), Uuid::v4(), '0.00', 'EUR');
    }

    public function testTransferCurrencyMismatch(): void
    {
        $this->mockTransaction();
        $sourceId = Uuid::v4();
        $destId = Uuid::v4();
        $sourceAccount = new Account($sourceId, '100.00', 'EUR');
        $destAccount = new Account($destId, '50.00', 'USD');

        $this->entityManager->method('find')
            ->willReturnCallback(function ($class, $id) use ($sourceId, $destId, $sourceAccount, $destAccount) {
                if ($id->equals($sourceId)) return $sourceAccount;
                if ($id->equals($destId)) return $destAccount;
                return null;
            });

        $this->expectException(TransferException::class);
        $this->expectExceptionMessage('Currency mismatch');

        $this->transferService->transfer($sourceId, $destId, '10.00', 'EUR');
    }

    public function testAccountNotFound(): void
    {
        $this->mockTransaction();
        $sourceId = Uuid::v4();
        $destId = Uuid::v4();

        $this->entityManager->method('find')->willReturn(null);

        $this->expectException(TransferException::class);
        $this->expectExceptionMessage('Account with ID');

        $this->transferService->transfer($sourceId, $destId, '10.00', 'EUR');
    }
}
