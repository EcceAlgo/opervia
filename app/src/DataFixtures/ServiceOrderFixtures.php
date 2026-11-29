<?php

namespace App\DataFixtures;

use App\Entity\Address;
use App\Entity\Customer;
use App\Entity\ServiceOrder;
use App\Enum\OrderStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

class ServiceOrderFixtures extends Fixture implements DependentFixtureInterface
{
    public const PENDING = 'order-pending';
    public const VALIDATED = 'order-validated';
    public const IN_PROGRESS = 'order-in-progress';
    public const COMPLETED = 'order-completed';
    public const CANCELLED = 'order-cancelled';

    public function load(ObjectManager $manager): void
    {
        $orders = [
            [
                self::PENDING,
                'CMD-2026-001',
                'Nettoyage complet du domicile.',
                OrderStatus::PENDING,
                CustomerFixtures::INDIVIDUAL,
                AddressFixtures::INDIVIDUAL,
            ],
            [
                self::VALIDATED,
                'CMD-2026-002',
                'Entretien des bureaux du siège.',
                OrderStatus::VALIDATED,
                CustomerFixtures::COMPANY,
                AddressFixtures::COMPANY_HEADQUARTERS,
            ],
            [
                self::IN_PROGRESS,
                'CMD-2026-003',
                'Nettoyage des locaux industriels.',
                OrderStatus::IN_PROGRESS,
                CustomerFixtures::INDUSTRIAL,
                AddressFixtures::INDUSTRIAL,
            ],
            [
                self::COMPLETED,
                'CMD-2026-004',
                'Nettoyage des vitres et des sols.',
                OrderStatus::COMPLETED,
                CustomerFixtures::COMPANY,
                AddressFixtures::COMPANY_BRANCH,
            ],
            [
                self::CANCELLED,
                'CMD-2026-005',
                'Nettoyage après travaux annulé.',
                OrderStatus::CANCELLED,
                CustomerFixtures::INDIVIDUAL,
                AddressFixtures::INDIVIDUAL,
            ],
        ];

        foreach ($orders as [
            $reference,
            $number,
            $description,
            $status,
            $customer,
            $address
        ]) {
            $order = new ServiceOrder();

            $order
                ->setReference($number)
                ->setDescription($description)
                ->setStatus($status)
                ->setCustomer(
                    $this->getReference($customer, Customer::class)
                )
                ->setAddress(
                    $this->getReference($address, Address::class)
                )
                ->setCreatedAt(new \DateTimeImmutable('-10 days'));

            if (in_array($status, [
                OrderStatus::VALIDATED,
                OrderStatus::IN_PROGRESS,
                OrderStatus::COMPLETED,
            ], true)) {
                $order->setValidatedAt(
                    new \DateTimeImmutable('-8 days')
                );
            }

            if ($status === OrderStatus::COMPLETED) {
                $order->setCompletedAt(
                    new \DateTimeImmutable('-2 days')
                );
            }

            $manager->persist($order);

            $this->addReference($reference, $order);
        }

        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [
            CustomerFixtures::class,
            AddressFixtures::class,
        ];
    }
}