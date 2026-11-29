<?php

namespace App\DataFixtures;

use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class UserFixtures extends Fixture
{
    public const ADMIN = 'user-admin';
    public const MANAGER = 'user-manager';
    public const APPRENTICE = 'user-apprentice';
    public const SENIOR = 'user-senior';
    public const EXPERT = 'user-expert';

    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        #[Autowire('%env(DEMO_USER_PASSWORD)%')]
        private readonly string $demoPassword
    ) {}

    public function load(ObjectManager $manager): void
    {
        if (trim($this->demoPassword) === '') {
            throw new \RuntimeException(
                'DEMO_USER_PASSWORD doit être renseigné.'
            );
        }
        $users = [
            [self::ADMIN, 'admin@opervia.test', 'ROLE_ADMIN'],
            [self::MANAGER, 'manager@opervia.test', 'ROLE_MANAGER'],
            [self::APPRENTICE, 'apprentice@opervia.test', 'ROLE_EMPLOYEE'],
            [self::SENIOR, 'senior@opervia.test', 'ROLE_EMPLOYEE'],
            [self::EXPERT, 'expert@opervia.test', 'ROLE_EMPLOYEE'],
        ];

        foreach ($users as [$reference, $email, $role]) {
            $user = new User();

            $user
                ->setEmail($email)
                ->setRoles([$role])
                ->setIsActive(true);

            $user->setPassword(
                $this->passwordHasher->hashPassword(
                    $user,
                    $this->demoPassword
                )
            );

            $manager->persist($user);

            $this->addReference($reference, $user);
        }

        $manager->flush();
    }
}
