<?php

namespace App\Service;

use App\Entity\Account;
use App\Entity\Transfer;
use App\Exception\TransferException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

class TransferService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger
    ) {
    }

    public function transfer(Uuid $sourceId, Uuid $destinationId, string $amount, string $currency): Transfer
    {
        $this->logger->info('Initiating transfer', [
            'source' => $sourceId->toRfc4122(),
            'destination' => $destinationId->toRfc4122(),
            'amount' => $amount,
            'currency' => $currency,
        ]);

        if ($sourceId->equals($destinationId)) {
            throw TransferException::sameAccount();
        }

        if (bccomp($amount, '0', 2) <= 0) {
            throw TransferException::invalidAmount();
        }

        return $this->entityManager->wrapInTransaction(function () use ($sourceId, $destinationId, $amount, $currency) {
            // Consistent locking order to prevent deadlocks
            $ids = [$sourceId->toBinary(), $destinationId->toBinary()];
            sort($ids);

            $accounts = [];
            foreach ($ids as $binaryId) {
                $id = Uuid::fromBinary($binaryId);
                $account = $this->entityManager->find(Account::class, $id, LockMode::PESSIMISTIC_WRITE);
                if (!$account) {
                    throw TransferException::accountNotFound($id);
                }
                $accounts[$id->toRfc4122()] = $account;
            }

            $sourceAccount = $accounts[$sourceId->toRfc4122()];
            $destinationAccount = $accounts[$destinationId->toRfc4122()];

            if ($sourceAccount->getCurrency() !== $currency || $destinationAccount->getCurrency() !== $currency) {
                throw TransferException::currencyMismatch();
            }

            if (bccomp($sourceAccount->getBalance(), $amount, 2) < 0) {
                throw TransferException::insufficientFunds();
            }

            $sourceAccount->setBalance(bcsub($sourceAccount->getBalance(), $amount, 2));
            $destinationAccount->setBalance(bcadd($destinationAccount->getBalance(), $amount, 2));

            $transfer = new Transfer(
                Uuid::v4(),
                $sourceAccount,
                $destinationAccount,
                $amount,
                $currency
            );

            $this->entityManager->persist($transfer);

            $this->logger->info('Transfer successful', [
                'transfer_id' => $transfer->getId()->toRfc4122(),
            ]);

            return $transfer;
        });
    }
}
