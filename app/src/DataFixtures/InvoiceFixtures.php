<?php

namespace App\DataFixtures;

use App\Entity\Invoice;
use App\Entity\ServiceOrder;
use App\Enum\InvoiceStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

class InvoiceFixtures extends Fixture implements DependentFixtureInterface
{
    public const ISSUED = 'invoice-issued';

    public function load(ObjectManager $manager): void
    {
        $invoice = new Invoice();

        $invoice
            ->setReference('FAC-2026-001')
            ->setTotalAmount('500.00')
            ->setStatus(InvoiceStatus::ISSUED)
            ->setCreatedAt(new \DateTimeImmutable('-1 day'))
            ->setIssuedAt(new \DateTimeImmutable('-1 day'))
            ->setDueAt(new \DateTimeImmutable('+29 days'))
            ->setServiceOrder(
                $this->getReference(
                    ServiceOrderFixtures::COMPLETED,
                    ServiceOrder::class
                )
            );

        $manager->persist($invoice);

        $this->addReference(self::ISSUED, $invoice);

        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [
            ServiceOrderFixtures::class,
            InterventionFixtures::class,
        ];
    }
}