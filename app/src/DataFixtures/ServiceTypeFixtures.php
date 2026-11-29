<?php

namespace App\DataFixtures;

use App\Entity\ServiceType;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

class ServiceTypeFixtures extends Fixture
{
    public const OFFICE = 'service-office';
    public const WINDOW = 'service-window';
    public const FLOOR = 'service-floor';
    public const INDUSTRIAL = 'service-industrial';
    public const DISINFECTION = 'service-disinfection';
    public const POST_CONSTRUCTION = 'service-post-construction';

    public function load(ObjectManager $manager): void
    {
        $services = [
            [
                self::OFFICE,
                'office',
                'Nettoyage de bureaux',
                'Entretien des espaces de travail.',
            ],
            [
                self::WINDOW,
                'window',
                'Nettoyage de vitres',
                'Entretien des surfaces vitrées.',
            ],
            [
                self::FLOOR,
                'floor',
                'Entretien des sols',
                'Nettoyage et traitement des revêtements.',
            ],
            [
                self::INDUSTRIAL,
                'industrial',
                'Nettoyage industriel',
                'Entretien des locaux industriels.',
            ],
            [
                self::DISINFECTION,
                'disinfection',
                'Désinfection',
                'Désinfection des locaux et surfaces.',
            ],
            [
                self::POST_CONSTRUCTION,
                'post_construction',
                'Nettoyage après chantier',
                'Remise en état des locaux après travaux.',
            ],
        ];

        foreach ($services as [$reference, $code, $name, $description]) {
            $serviceType = new ServiceType();

            $serviceType
                ->setCode($code)
                ->setName($name)
                ->setDescription($description)
                ->setIsActive(true);

            $manager->persist($serviceType);

            $this->addReference($reference, $serviceType);
        }

        $manager->flush();
    }
}