<?php

namespace App\DataFixtures;

use App\Entity\Employee;
use App\Entity\Intervention;
use App\Entity\ServiceOrder;
use App\Entity\ServiceType;
use App\Enum\InterventionStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

class InterventionFixtures extends Fixture implements DependentFixtureInterface
{
    public const PENDING = 'intervention-pending';
    public const ASSIGNED = 'intervention-assigned';
    public const IN_PROGRESS = 'intervention-in-progress';
    public const COMPLETED_WINDOW = 'intervention-completed-window';
    public const COMPLETED_FLOOR = 'intervention-completed-floor';
    public const CANCELLED = 'intervention-cancelled';

    public function load(ObjectManager $manager): void
    {
        $interventions = [
            [
                self::PENDING,
                'INT-2026-001',
                'Entretien des sols du siège.',
                InterventionStatus::PENDING,
                ServiceOrderFixtures::VALIDATED,
                ServiceTypeFixtures::FLOOR,
                null,
                '120.00',
            ],
            [
                self::ASSIGNED,
                'INT-2026-002',
                'Nettoyage des bureaux du siège.',
                InterventionStatus::ASSIGNED,
                ServiceOrderFixtures::VALIDATED,
                ServiceTypeFixtures::OFFICE,
                EmployeeFixtures::APPRENTICE,
                '250.00',
            ],
            [
                self::IN_PROGRESS,
                'INT-2026-003',
                'Nettoyage des équipements industriels.',
                InterventionStatus::IN_PROGRESS,
                ServiceOrderFixtures::IN_PROGRESS,
                ServiceTypeFixtures::INDUSTRIAL,
                EmployeeFixtures::EXPERT,
                '850.00',
            ],
            [
                self::COMPLETED_WINDOW,
                'INT-2026-004',
                'Nettoyage des surfaces vitrées.',
                InterventionStatus::COMPLETED,
                ServiceOrderFixtures::COMPLETED,
                ServiceTypeFixtures::WINDOW,
                EmployeeFixtures::SENIOR,
                '180.00',
            ],
            [
                self::COMPLETED_FLOOR,
                'INT-2026-005',
                'Nettoyage et traitement des sols.',
                InterventionStatus::COMPLETED,
                ServiceOrderFixtures::COMPLETED,
                ServiceTypeFixtures::FLOOR,
                EmployeeFixtures::EXPERT,
                '320.00',
            ],
            [
                self::CANCELLED,
                'INT-2026-006',
                'Remise en état après travaux.',
                InterventionStatus::CANCELLED,
                ServiceOrderFixtures::CANCELLED,
                ServiceTypeFixtures::POST_CONSTRUCTION,
                null,
                null,
            ],
        ];

        foreach ($interventions as [
            $reference,
            $number,
            $description,
            $status,
            $order,
            $serviceType,
            $employee,
            $price
        ]) {
            $intervention = new Intervention();

            $intervention
                ->setReference($number)
                ->setDescription($description)
                ->setStatus($status)
                ->setPrice($price)
                ->setCreatedAt(new \DateTimeImmutable('-7 days'))
                ->setServiceOrder(
                    $this->getReference($order, ServiceOrder::class)
                )
                ->setServiceType(
                    $this->getReference($serviceType, ServiceType::class)
                );

            if ($employee !== null) {
                $intervention
                    ->setEmployee(
                        $this->getReference($employee, Employee::class)
                    )
                    ->setAssignedAt(new \DateTimeImmutable('-6 days'));
            }

            if ($status === InterventionStatus::ASSIGNED) {
                $intervention->setScheduledAt(
                    new \DateTimeImmutable('+2 days')
                );
            }

            if (in_array($status, [
                InterventionStatus::IN_PROGRESS,
                InterventionStatus::COMPLETED,
            ], true)) {
                $intervention
                    ->setScheduledAt(new \DateTimeImmutable('-4 days'))
                    ->setStartedAt(new \DateTimeImmutable('-4 days'));
            }

            if ($status === InterventionStatus::COMPLETED) {
                $intervention->setCompletedAt(
                    new \DateTimeImmutable('-3 days')
                );
            }

            $manager->persist($intervention);

            $this->addReference($reference, $intervention);
        }

        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [
            ServiceOrderFixtures::class,
            ServiceTypeFixtures::class,
            EmployeeFixtures::class,
        ];
    }
}