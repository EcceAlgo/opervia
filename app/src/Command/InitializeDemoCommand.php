<?php

namespace App\Command;

use App\Entity\{Address, Customer, Employee, Qualification, ServiceOrder, ServiceType, User};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand('app:demo:init', 'Initialise les comptes et les données de démonstration')]
final class InitializeDemoCommand extends Command
{
    private const ACCOUNTS = [
        'demo-admin' => 'ROLE_ADMIN',
        'demo-manager' => 'ROLE_MANAGER',
        'demo-apprentice' => 'ROLE_EMPLOYEE',
        'demo-senior' => 'ROLE_EMPLOYEE',
        'demo-expert' => 'ROLE_EMPLOYEE',
    ];

    private const QUALIFICATIONS = [
        'apprentice' => ['Apprenti', 1, 'Camille'],
        'senior' => ['Senior', 3, 'Sam'],
        'expert' => ['Expert', 5, 'Alex'],
    ];

    public function __construct(
        private readonly EntityManagerInterface $manager,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $this->manager->wrapInTransaction(function () use ($input, $io): void {
                $this->manager->getConnection()->fetchOne('SELECT pg_advisory_xact_lock(795431, 1)');
                $accounts = $this->initializeAccounts($input, $io);
                $this->initializeEmployees($accounts);
                $this->initializeRequest($this->initializeCatalogue());
            });
        } catch (\DomainException $error) {
            $io->error($error->getMessage());

            return Command::FAILURE;
        }

        $io->success('Les données de démonstration sont disponibles.');

        return Command::SUCCESS;
    }

    /** @return array<string, User> */
    private function initializeAccounts(InputInterface $input, SymfonyStyle $io): array
    {
        $accounts = [];
        $users = $this->manager->getRepository(User::class);
        $password = null;
        foreach (self::ACCOUNTS as $name => $role) {
            $email = $name.'@opervia.test';
            $account = $users->findOneBy(['email' => $email]);
            if ($account) {
                $roles = array_diff($account->getRoles(), ['ROLE_USER']);
                if (array_values($roles) !== [$role]) {
                    throw new \DomainException('Le rôle du compte de démonstration '.$email.' est incompatible.');
                }
            } else {
                $password ??= $this->readPassword($input, $io);
                $account = (new User())->setEmail($email)->setRoles([$role]);
                $account->setPassword($this->hasher->hashPassword($account, $password));
                $this->manager->persist($account);
            }
            $accounts[$name] = $account;
        }

        return $accounts;
    }

    private function readPassword(InputInterface $input, SymfonyStyle $io): string
    {
        $password = getenv('DEMO_USER_PASSWORD');
        if (($password === false || $password === '') && $input->isInteractive()) {
            $question = new Question('Mot de passe des nouveaux comptes de démonstration');
            $question->setHidden(true)->setHiddenFallback(false);
            $password = $io->askQuestion($question);
        }
        if (!is_string($password) || strlen($password) < 12 || strlen($password) > 72 ||
            trim($password) === '' || str_contains($password, "\0")) {
            throw new \DomainException('Fournissez un mot de passe de démonstration de 12 à 72 octets via la saisie masquée ou DEMO_USER_PASSWORD.');
        }

        return $password;
    }

    /** @param array<string, User> $accounts */
    private function initializeEmployees(array $accounts): void
    {
        $qualifications = $this->manager->getRepository(Qualification::class);
        $employees = $this->manager->getRepository(Employee::class);
        foreach (self::QUALIFICATIONS as $code => [$name, $capacity, $firstName]) {
            $qualification = $qualifications->findOneBy(['code' => $code]);
            if (!$qualification) {
                $qualification = (new Qualification())->setCode($code)->setName($name)->setMaxActiveInterventions($capacity);
                $this->manager->persist($qualification);
            }

            $account = $accounts['demo-'.$code];
            if ($account->getId() === null || !$employees->findOneBy(['account' => $account])) {
                $employee = (new Employee())->setFirstName($firstName)->setLastName('Démo')
                    ->setAccount($account)->setQualification($qualification);
                $this->manager->persist($employee);
            }
        }
    }

    /** @return array<string, ServiceType> */
    private function initializeCatalogue(): array
    {
        $catalogue = $this->manager->getRepository(ServiceType::class);
        $services = [];
        foreach (['office' => 'Nettoyage de bureaux', 'window' => 'Nettoyage de vitres', 'floor' => 'Entretien des sols'] as $code => $name) {
            $service = $catalogue->findOneBy(['code' => $code]);
            if (!$service) {
                $service = (new ServiceType())->setCode($code)->setName($name);
                $this->manager->persist($service);
            }
            $services[$code] = $service;
        }

        return $services;
    }

    /** @param array<string, ServiceType> $services */
    private function initializeRequest(array $services): void
    {
        $orders = $this->manager->getRepository(ServiceOrder::class);
        $reference = 'CMD-DEMO-PORTABLE';
        if ($orders->findOneBy(['reference' => $reference])) {
            return;
        }

        $customer = (new Customer())->setFirstName('Dominique')->setLastName('Démo')
            ->setEmail('client-demo@opervia.test')->setCompanyName('Entreprise de démonstration');
        $address = (new Address())->setCustomer($customer)->setStreet('Place Augustin Laurent')
            ->setPostalCode('59000')->setCity('Lille')->setCountry('FR');
        $order = (new ServiceOrder())->setReference($reference)->setCustomer($customer)->setAddress($address)
            ->setDescription('Demande de démonstration pour tester la validation et la planification.');
        $order->replaceRequestedServiceTypes([$services['office'], $services['window']]);

        $this->manager->persist($customer);
        $this->manager->persist($address);
        $this->manager->persist($order);
    }
}
