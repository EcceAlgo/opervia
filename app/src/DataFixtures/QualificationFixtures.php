<?php

namespace App\DataFixtures;

use App\Entity\Qualification;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

class QualificationFixtures extends Fixture
{
    public const APPRENTICE = 'qualification-apprentice';
    public const SENIOR = 'qualification-senior';
    public const EXPERT = 'qualification-expert';

    public function load(ObjectManager $manager): void
    {
        $qualifications = [
            [self::APPRENTICE, 'apprentice', 'Apprenti', 1],
            [self::SENIOR, 'senior', 'Senior', 3],
            [self::EXPERT, 'expert', 'Expert', 5],
        ];

        foreach ($qualifications as [$reference, $code, $name, $capacity]) {
            $qualification = new Qualification();

            $qualification
                ->setCode($code)
                ->setName($name)
                ->setMaxActiveInterventions($capacity);

            $manager->persist($qualification);

            $this->addReference($reference, $qualification);
        }

        $manager->flush();
    }
}
