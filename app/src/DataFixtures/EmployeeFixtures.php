<?php

namespace App\DataFixtures;

use App\Entity\Employee;
use App\Entity\Qualification;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

class EmployeeFixtures extends Fixture implements DependentFixtureInterface
{
    public const APPRENTICE = 'employee-apprentice';
    public const SENIOR = 'employee-senior';
    public const EXPERT = 'employee-expert';

    public function load(ObjectManager $manager): void
    {
        $employees = [
            [
                self::APPRENTICE,
                'Lucas',
                'Martin',
                UserFixtures::APPRENTICE,
                QualificationFixtures::APPRENTICE,
            ],
            [
                self::SENIOR,
                'Sarah',
                'Bernard',
                UserFixtures::SENIOR,
                QualificationFixtures::SENIOR,
            ],
            [
                self::EXPERT,
                'Thomas',
                'Dubois',
                UserFixtures::EXPERT,
                QualificationFixtures::EXPERT,
            ],
        ];

        foreach ($employees as [$reference, $firstName, $lastName, $account, $qualification]) {
            $employee = new Employee();

            $employee
                ->setFirstName($firstName)
                ->setLastName($lastName)
                ->setAccount(
                    $this->getReference($account, User::class)
                )
                ->setQualification(
                    $this->getReference($qualification, Qualification::class)
                );

            $manager->persist($employee);

            $this->addReference($reference, $employee);
        }

        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [
            UserFixtures::class,
            QualificationFixtures::class,
        ];
    }
}