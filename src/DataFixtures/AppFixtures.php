<?php

namespace App\DataFixtures;

use App\Entity\Account;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\Uid\Uuid;

class AppFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        // Account 1: Source
        $account1 = new Account(
            Uuid::fromString('11111111-1111-1111-1111-111111111111'),
            '1000.00',
            'EUR'
        );
        $manager->persist($account1);

        // Account 2: Destination
        $account2 = new Account(
            Uuid::fromString('22222222-2222-2222-2222-222222222222'),
            '500.00',
            'EUR'
        );
        $manager->persist($account2);

        $manager->flush();
    }
}
