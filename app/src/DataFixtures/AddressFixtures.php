<?php

namespace App\DataFixtures;

use App\Entity\Address;
use App\Entity\Customer;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

class AddressFixtures extends Fixture implements DependentFixtureInterface
{
    public const INDIVIDUAL = 'address-individual';
    public const COMPANY_HEADQUARTERS = 'address-company-headquarters';
    public const COMPANY_BRANCH = 'address-company-branch';
    public const INDUSTRIAL = 'address-industrial';

    public function load(ObjectManager $manager): void
    {
        $addresses = [
            [
                self::INDIVIDUAL,
                CustomerFixtures::INDIVIDUAL,
                '12 rue des Lilas',
                '59000',
                'Lille',
            ],
            [
                self::COMPANY_HEADQUARTERS,
                CustomerFixtures::COMPANY,
                '25 avenue des Bureaux',
                '59650',
                'Villeneuve-d’Ascq',
            ],
            [
                self::COMPANY_BRANCH,
                CustomerFixtures::COMPANY,
                '18 rue des Ateliers',
                '59100',
                'Roubaix',
            ],
            [
                self::INDUSTRIAL,
                CustomerFixtures::INDUSTRIAL,
                '40 rue de l’Industrie',
                '59810',
                'Lesquin',
            ],
        ];

        foreach ($addresses as [$reference, $customer, $street, $postalCode, $city]) {
            $address = new Address();

            $address
                ->setStreet($street)
                ->setPostalCode($postalCode)
                ->setCity($city)
                ->setCountry('FR')
                ->setCustomer(
                    $this->getReference($customer, Customer::class)
                );

            $manager->persist($address);

            $this->addReference($reference, $address);
        }

        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [
            CustomerFixtures::class,
        ];
    }
}