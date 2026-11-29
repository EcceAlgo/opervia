<?php

namespace App\DataFixtures;

use App\Entity\Customer;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

class CustomerFixtures extends Fixture
{
    public const INDIVIDUAL = 'customer-individual';
    public const COMPANY = 'customer-company';
    public const INDUSTRIAL = 'customer-industrial';

    public function load(ObjectManager $manager): void
    {
        $customers = [
            [
                self::INDIVIDUAL,
                'Marie',
                'Dupont',
                'marie.dupont@example.test',
                null,
            ],
            [
                self::COMPANY,
                'Paul',
                'Moreau',
                'contact@novabureau.test',
                'Nova Bureau',
            ],
            [
                self::INDUSTRIAL,
                'Sophie',
                'Laurent',
                'contact@atlasindustrie.test',
                'Atlas Industrie',
            ],
        ];

        foreach ($customers as [$reference, $firstName, $lastName, $email, $companyName]) {
            $customer = new Customer();

            $customer
                ->setFirstName($firstName)
                ->setLastName($lastName)
                ->setEmail($email)
                ->setCompanyName($companyName);

            $manager->persist($customer);

            $this->addReference($reference, $customer);
        }

        $manager->flush();
    }
}