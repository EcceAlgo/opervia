<?php

namespace App\Tests\Controller;

use App\Entity\{Address, Customer, Employee, Intervention, Invoice, Qualification, ServiceOrder, ServiceType, User};
use App\Enum\{InterventionStatus, OrderStatus};
use App\Service\{AssignmentService, OrderWorkflow, Reference};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Process\Process;

final class BusinessWorkflowTest extends WebTestCase
{
    public function testAnonymousRequestThroughToInvoice(): void
    {
        $client = static::createClient([], ['HTTP_SEC_FETCH_SITE' => 'same-origin', 'REMOTE_ADDR' => $this->testAddress()]);
        $em = $this->manager();
        $manager = $this->user($em, 'ROLE_MANAGER');
        $admin = $this->user($em, 'ROLE_ADMIN');
        $worker = $this->employee($em, 1);
        $other = $this->employee($em, 3);
        $type = $this->type($em);
        $secondType = $this->type($em);
        $em->flush();
        $typeId = $type->getId();
        $workerId = $worker->getId();
        $secondTypeId = $secondType->getId();
        $email = 'client-'.bin2hex(random_bytes(6)).'@example.test';

        $form = $client->request('GET', '/demande-de-prestation');
        self::assertResponseIsSuccessful();
        $token = $form->filter('input[name="service_request[_token]"]')->attr('value');
        $request = [
            '_token' => $token, 'website' => '',
            'customer' => ['firstName' => 'Camille', 'lastName' => 'Martin', 'email' => $email, 'phone' => '06 12 34 56 78', 'companyName' => ''],
            'address' => ['street' => '14 rue de Lille', 'addressComplement' => '', 'postalCode' => '59000', 'city' => 'Lille', 'country' => 'FR'],
            'serviceTypes' => [$typeId, $secondTypeId], 'description' => 'Nettoyage du hall', 'requestedFor' => '2099-05-05',
        ];

        $invalid = $request;
        $invalid['serviceTypes'] = [];
        $client->request('POST', '/demande-de-prestation', ['service_request' => $invalid]);
        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->manager()->getRepository(Customer::class)->findOneBy(['email' => $email]));

        $client->request('POST', '/demande-de-prestation', ['service_request' => array_replace($request, ['_token' => 'invalid'])]);
        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->manager()->getRepository(Customer::class)->findOneBy(['email' => $email]));

        $spammed = array_replace($request, ['website' => 'https://example.test/']);
        $client->request('POST', '/demande-de-prestation', ['service_request' => $spammed]);
        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->manager()->getRepository(Customer::class)->findOneBy(['email' => $email]));

        $client->request('POST', '/demande-de-prestation', ['service_request' => $request]);
        self::assertResponseRedirects('/demande-de-prestation', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('h1', 'Votre demande a été reçue');
        self::assertStringNotContainsString($email, $client->getResponse()->getContent());
        $customer = $this->manager()->getRepository(Customer::class)->findOneBy(['email' => $email]);
        $order = $this->manager()->getRepository(ServiceOrder::class)->findOneBy(['customer' => $customer]);
        self::assertSame(OrderStatus::PENDING, $order->getStatus());
        self::assertCount(2, $order->getRequestedServiceTypes());
        self::assertSame('2099-05-05', $order->getRequestedFor()->format('Y-m-d'));
        self::assertSame('Lille', $order->getAddress()->getCity());
        self::assertSelectorTextContains('[role=status]', $order->getReference());
        $orderId = $order->getId();
        $orderUrl = '/manager/commandes/'.$orderId;

        $client->request('GET', $orderUrl);
        self::assertResponseRedirects('http://localhost/login');

        $client->loginUser($manager);
        $client->request('GET', '/dashboard');
        self::assertResponseRedirects('/manager');
        $client->followRedirect();
        self::assertSelectorTextContains('h1', 'Tableau de bord manager');
        $client->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/manager/commandes?status=pending&q=Lille');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('tbody', $order->getReference());
        $client->request('GET', $orderUrl);
        $client->submitForm('Valider la commande');
        self::assertResponseRedirects($orderUrl, 303);
        $client->followRedirect();
        self::assertSelectorTextContains('.op-work-badge', 'Validée');
        $client->submitForm('Clôturer la commande');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'au moins une intervention');

        $client->request('GET', $orderUrl.'/interventions/nouvelle');
        self::assertResponseIsSuccessful();
        $client->submitForm('Enregistrer', [
            'intervention[serviceType]' => (string) $typeId, 'intervention[description]' => 'Consignes pour le hall',
            'intervention[scheduledAt]' => '2099-05-05T09:00', 'intervention[price]' => '150,50',
        ]);
        self::assertResponseRedirects($orderUrl, 303);
        $intervention = $this->manager()->getRepository(Intervention::class)->findOneBy(['serviceOrder' => $orderId]);
        self::assertNotNull($intervention);
        $interventionId = $intervention->getId();

        $client->request('GET', $orderUrl.'/interventions/nouvelle');
        $client->submitForm('Enregistrer', [
            'intervention[serviceType]' => (string) $secondTypeId, 'intervention[description]' => 'Prestation annulée',
            'intervention[price]' => '700',
        ]);
        self::assertResponseRedirects($orderUrl, 303);
        $cancelled = $this->manager()->getRepository(Intervention::class)->findOneBy(['serviceOrder' => $orderId, 'description' => 'Prestation annulée']);
        self::assertNotNull($cancelled);
        $client->request('GET', '/manager/interventions/'.$cancelled->getId());
        $client->submitForm('Annuler l’intervention');
        $client->followRedirect();
        self::assertSelectorTextContains('.op-work-badge', 'Annulée');

        $client->request('GET', '/manager/interventions/'.$interventionId.'/assignment');
        $client->submitForm('Enregistrer', ['intervention[employee]' => (string) $workerId]);
        self::assertResponseRedirects('/manager/interventions/'.$interventionId, 303);
        $client->followRedirect();
        self::assertSelectorTextContains('.op-work-badge', 'Affectée');
        self::assertStringContainsString('1/1', $client->getResponse()->getContent());

        $employeeUrl = '/employee/interventions/'.$interventionId;
        $client->loginUser($other->getAccount());
        $client->request('GET', $employeeUrl);
        self::assertResponseStatusCodeSame(403);
        $client->request('POST', $employeeUrl.'/start', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);

        $client->loginUser($worker->getAccount());
        $client->request('GET', '/dashboard');
        self::assertResponseRedirects('/employee');
        $client->followRedirect();
        self::assertStringContainsString($intervention->getReference(), $client->getResponse()->getContent());
        $client->request('GET', $orderUrl);
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', $employeeUrl);
        $client->submitForm('Commencer l’intervention');
        self::assertResponseRedirects($employeeUrl, 303);
        $client->followRedirect();
        self::assertSelectorTextContains('.op-work-badge', 'En cours');
        $client->submitForm('Terminer l’intervention');
        self::assertResponseRedirects($employeeUrl, 303);
        $client->followRedirect();
        self::assertSelectorTextContains('.op-work-badge', 'Terminée');
        $client->request('GET', '/employee?historique=1');
        self::assertStringContainsString($intervention->getReference(), $client->getResponse()->getContent());

        $client->loginUser($manager);
        $client->request('GET', $orderUrl);
        $client->submitForm('Clôturer la commande');
        $client->followRedirect();
        self::assertSelectorTextContains('.op-work-badge', 'Terminée');
        $button = $client->getCrawler()->selectButton('Générer la facture')->form();
        $client->submit($button);
        $client->followRedirect();
        $invoice = $this->manager()->getRepository(Invoice::class)->findOneBy(['serviceOrder' => $orderId]);
        self::assertSame('150.50', $invoice->getTotalAmount());
        self::assertCount(1, $invoice->getDetails()['lines']);
        $client->submit($button);
        self::assertSame(1, $this->manager()->getRepository(Invoice::class)->count(['serviceOrder' => $orderId]));
        $client->request('GET', '/manager/factures/'.$invoice->getId());
        self::assertSelectorTextContains('.notice', 'Document de démonstration');
        $client->request('GET', '/manager/factures/'.$invoice->getId().'/pdf');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('content-type', 'application/pdf');
        self::assertStringStartsWith('%PDF-', $client->getResponse()->getContent());

        $client->loginUser($admin);
        $client->request('GET', '/dashboard');
        self::assertResponseRedirects('/admin');
        $client->followRedirect();
        self::assertSelectorTextContains('h1', 'Administration');
        $this->checkCatalog($client);
    }

    public function testAssignmentHonoursEachCapacityAndInactiveAccounts(): void
    {
        static::createClient();
        $registry = static::getContainer()->get('doctrine');
        foreach ([1, 3, 5] as $capacity) {
            $em = $registry->getManager();
            $employee = $this->employee($em, $capacity);
            $type = $this->type($em);
            $orders = [$this->order($em), $this->order($em)];
            $jobs = [];
            for ($index = 0; $index <= $capacity; ++$index) {
                $job = (new Intervention())->setReference(Reference::generate('INT'))->setDescription('Intervention de capacité')
                    ->setServiceOrder($orders[$index % 2])->setServiceType($type);
                $em->persist($job);
                $jobs[] = $job;
            }
            $em->flush();

            $assignment = new AssignmentService(new OrderWorkflow($em), $em->getRepository(Intervention::class), $em);
            foreach (array_slice($jobs, 0, $capacity) as $job) {
                $assignment->assign($job, $employee);
                self::assertSame(InterventionStatus::ASSIGNED, $job->getStatus());
            }
            (new OrderWorkflow($em))->advance($jobs[0], $employee->getAccount(), false);
            self::assertSame(InterventionStatus::IN_PROGRESS, $jobs[0]->getStatus());
            $this->assertAssignmentRejected($assignment, $jobs[$capacity], $employee, 'a atteint sa capacité');
            $registry->resetManager();
        }
        $em = $registry->getManager();
        $disabled = $this->employee($em, 5);
        $disabled->getAccount()->setIsActive(false);
        $job = (new Intervention())->setReference(Reference::generate('INT'))->setDescription('Intervention non affectée')
            ->setServiceOrder($this->order($em))->setServiceType($this->type($em));
        $em->persist($job);
        $em->flush();
        $assignment = new AssignmentService(new OrderWorkflow($em), $em->getRepository(Intervention::class), $em);
        $this->assertAssignmentRejected($assignment, $job, $disabled, 'est désactivé');
    }

    public function testPublicSubmissionsAreRateLimited(): void
    {
        $client = static::createClient([], ['HTTP_SEC_FETCH_SITE' => 'same-origin', 'REMOTE_ADDR' => $this->testAddress('/rate')]);
        for ($index = 0; $index < 8; ++$index) {
            $client->request('POST', '/demande-de-prestation', ['service_request' => ['description' => '']]);
            self::assertResponseStatusCodeSame(422);
        }
        $client->request('POST', '/demande-de-prestation', ['service_request' => ['description' => '']]);
        self::assertResponseStatusCodeSame(429);
        self::assertGreaterThan(0, (int) $client->getResponse()->headers->get('Retry-After'));
    }

    public function testConcurrentAssignmentsCannotOverbookAnEmployee(): void
    {
        static::createClient();
        $em = $this->manager();
        $employee = $this->employee($em, 1);
        $type = $this->type($em);
        $jobs = [];
        for ($index = 0; $index < 2; ++$index) {
            $job = (new Intervention())->setReference(Reference::generate('INT'))->setDescription('Affectation concurrente')
                ->setServiceOrder($this->order($em))->setServiceType($type);
            $em->persist($job);
            $jobs[] = $job;
        }
        $em->flush();

        $worker = <<<'PHP'
require 'vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');
$kernel = new App\Kernel('test', true);
$kernel->boot();
$em = $kernel->getContainer()->get('doctrine')->getManager();
$employee = $em->find(App\Entity\Employee::class, $argv[1]);
$job = $em->find(App\Entity\Intervention::class, $argv[2]);
$assignment = new App\Service\AssignmentService(new App\Service\OrderWorkflow($em), $em->getRepository(App\Entity\Intervention::class), $em);
echo "ready\n";
try {
    $assignment->assign($job, $employee);
    echo "assigned\n";
} catch (DomainException $error) {
    if (!str_contains($error->getMessage(), 'a atteint sa capacité')) {
        throw $error;
    }
    echo "capacity\n";
}
PHP;
        $processes = [];
        $connection = $em->getConnection();
        $connection->beginTransaction();
        try {
            $em->lock($employee, LockMode::PESSIMISTIC_WRITE);
            foreach ($jobs as $job) {
                $process = new Process([PHP_BINARY, '-r', $worker, (string) $employee->getId(), (string) $job->getId()], dirname(__DIR__, 2),
                    ['APP_ENV' => 'test', 'TEST_TOKEN' => getenv('TEST_TOKEN') ?: false], timeout: 15);
                $processes[] = $process;
                $process->start();
                self::assertTrue($process->waitUntil(static fn (string $type, string $data) => str_contains($data, 'ready')));
            }
            $connection->commit();
            $results = [];
            foreach ($processes as $process) {
                self::assertSame(0, $process->wait(), $process->getErrorOutput());
                $results[] = trim(str_replace('ready', '', $process->getOutput()));
            }
            sort($results);
            self::assertSame(['assigned', 'capacity'], $results);
            self::assertSame(1, $em->getRepository(Intervention::class)->count([
                'employee' => $employee, 'status' => InterventionStatus::ASSIGNED,
            ]));
        } finally {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            foreach ($processes as $process) {
                $process->stop();
            }
        }
    }

    private function assertAssignmentRejected(AssignmentService $assignment, Intervention $job, Employee $employee, string $message): void
    {
        try {
            $assignment->assign($job, $employee);
            self::fail('An invalid assignment was accepted.');
        } catch (\DomainException $error) {
            self::assertStringContainsString($message, $error->getMessage());
            self::assertSame(InterventionStatus::PENDING, $job->getStatus());
        }
    }

    private function checkCatalog(KernelBrowser $client): void
    {
        foreach (['utilisateurs', 'employes', 'qualifications', 'prestations'] as $resource) {
            $client->request('GET', '/admin/gestion/'.$resource);
            self::assertResponseIsSuccessful();
        }
        $client->request('GET', '/admin/gestion/utilisateurs/nouveau');
        $email = 'new-'.bin2hex(random_bytes(6)).'@example.test';
        $password = 'une Phrase de test 947';
        $client->submitForm('Enregistrer', ['user[email]' => $email, 'user[role]' => 'ROLE_EMPLOYEE', 'user[plainPassword]' => $password]);
        self::assertResponseStatusCodeSame(303);
        $client->followRedirect();
        self::assertSelectorTextContains('h1', $email);
        $user = $this->manager()->getRepository(User::class)->findOneBy(['email' => $email]);
        self::assertTrue(password_verify($password, $user->getPassword()));
        $client->submitForm('Désactiver');
        $client->followRedirect();
        self::assertStringContainsString('Désactivé', $client->getResponse()->getContent());
    }

    private function manager(): EntityManagerInterface
    {
        return static::getContainer()->get(ManagerRegistry::class)->getManager();
    }

    private function user(EntityManagerInterface $em, string $role): User
    {
        $user = (new User())->setEmail('work-'.bin2hex(random_bytes(8)).'@example.test')->setRoles([$role])->setPassword('only-used-by-test-token');
        $em->persist($user);

        return $user;
    }

    private function employee(EntityManagerInterface $em, int $capacity): Employee
    {
        $qualification = (new Qualification())->setCode(bin2hex(random_bytes(6)))->setName('Qualification')->setMaxActiveInterventions($capacity);
        $employee = (new Employee())->setFirstName('Alex')->setLastName('Test')->setAccount($this->user($em, 'ROLE_EMPLOYEE'))->setQualification($qualification);
        $em->persist($qualification);
        $em->persist($employee);

        return $employee;
    }

    private function type(EntityManagerInterface $em): ServiceType
    {
        $type = (new ServiceType())->setCode(bin2hex(random_bytes(8)))->setName('Entretien');
        $em->persist($type);

        return $type;
    }

    private function order(EntityManagerInterface $em): ServiceOrder
    {
        $customer = (new Customer())->setFirstName('Sam')->setLastName('Test')->setEmail('work@example.test');
        $address = (new Address())->setStreet('24 rue de Lille')->setPostalCode('59000')->setCity('Lille')->setCustomer($customer);
        $order = (new ServiceOrder())->setReference(Reference::generate('CMD'))->setDescription('Commande de test')
            ->setCustomer($customer)->setAddress($address)->setStatus(OrderStatus::VALIDATED);
        $em->persist($customer);
        $em->persist($address);
        $em->persist($order);

        return $order;
    }

    private function testAddress(string $scope = ''): string
    {
        $key = crc32(getenv('TEST_TOKEN').$scope);
        return sprintf('10.%d.%d.%d', ($key >> 16) & 255, ($key >> 8) & 255, $key & 255);
    }
}
