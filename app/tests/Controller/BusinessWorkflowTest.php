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
        $secondType = $this->type($em)->setName('Vitrerie');
        $unrequestedType = $this->type($em);
        $em->flush();
        $typeId = $type->getId();
        $workerId = $worker->getId();
        $secondTypeId = $secondType->getId();
        $unrequestedTypeId = $unrequestedType->getId();
        $email = 'client-'.bin2hex(random_bytes(6)).'@example.test';

        $form = $client->request('GET', '/demande-de-prestation');
        self::assertResponseIsSuccessful();
        $token = $form->filter('input[name="service_request[_token]"]')->attr('value');
        $request = [
            '_token' => $token, 'website' => '',
            'customer' => ['firstName' => 'Camille', 'lastName' => 'Martin', 'email' => $email, 'phone' => '06 12 34 56 78', 'companyName' => ''],
            'address' => ['street' => 'Bâtiment non répertorié', 'addressComplement' => '', 'postalCode' => '59000', 'city' => 'Lille', 'country' => 'FR'],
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

        foreach (['city' => 'Dijon', 'postalCode' => '59ABC'] as $field => $value) {
            $invalidAddress = $request;
            $invalidAddress['address'][$field] = $value;
            $client->request('POST', '/demande-de-prestation', ['service_request' => $invalidAddress]);
            self::assertResponseStatusCodeSame(422);
            self::assertNull($this->manager()->getRepository(Customer::class)->findOneBy(['email' => $email]));
        }
        $client->request('GET', '/demande-de-prestation/suggestions-adresse?q=14+rue+de+Lille');
        self::assertResponseIsSuccessful();
        self::assertSame('Lille', json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)[0]['city']);

        $client->request('POST', '/demande-de-prestation', ['service_request' => $request]);
        self::assertResponseRedirects('/demande-de-prestation', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('h1', 'Votre demande a été reçue');
        self::assertStringNotContainsString($email, $client->getResponse()->getContent());
        $customer = $this->manager()->getRepository(Customer::class)->findOneBy(['email' => $email]);
        $order = $this->manager()->getRepository(ServiceOrder::class)->findOneBy(['customer' => $customer]);
        self::assertSame(OrderStatus::PENDING, $order->getStatus());
        self::assertFalse($order->isManual());
        self::assertCount(2, $order->getRequestedServiceTypes());
        self::assertSame('2099-05-05', $order->getRequestedFor()->format('Y-m-d'));
        self::assertSame('Lille', $order->getAddress()->getCity());
        self::assertSame('Bâtiment non répertorié', $order->getAddress()->getStreet());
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
        $client->request('GET', $orderUrl.'/modifier');
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/manager/gestion/adresses/'.$order->getAddress()->getId().'/modifier');
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', $orderUrl);
        $client->submitForm('Valider la commande');
        self::assertResponseRedirects($orderUrl, 303);
        $client->followRedirect();
        self::assertSelectorTextContains('.op-work-badge', 'Validée');
        $client->submitForm('Clôturer la commande');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'au moins une intervention');

        $planning = $client->request('GET', $orderUrl.'/interventions/nouvelle');
        self::assertResponseIsSuccessful();
        self::assertCount(0, $planning->filter('#intervention_serviceType option[value="'.$unrequestedTypeId.'"]'));
        self::assertSelectorTextContains('#intervention_scheduledAt_help', '05/05/2099');
        $client->request('POST', $orderUrl.'/interventions/nouvelle', ['intervention' => [
            '_token' => $planning->filter('input[name="intervention[_token]"]')->attr('value'),
            'serviceType' => (string) $unrequestedTypeId,
            'description' => 'Prestation non demandée',
        ]]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->manager()->getRepository(Intervention::class)->count(['serviceOrder' => $orderId]));
        $client->request('GET', $orderUrl.'/interventions/nouvelle');
        $client->submitForm('Enregistrer', [
            'intervention[serviceType]' => (string) $typeId, 'intervention[description]' => 'Consignes pour le hall',
            'intervention[scheduledAt]' => '2099-05-07T09:00', 'intervention[price]' => '150,50',
        ]);
        self::assertResponseRedirects($orderUrl, 303);
        $intervention = $this->manager()->getRepository(Intervention::class)->findOneBy(['serviceOrder' => $orderId]);
        self::assertNotNull($intervention);
        $interventionId = $intervention->getId();
        self::assertSame('2099-05-07', $intervention->getScheduledAt()->format('Y-m-d'));
        self::assertSame('2099-05-05', $intervention->getServiceOrder()->getRequestedFor()->format('Y-m-d'));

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
        $client->request('GET', '/manager/gestion/employes/'.$workerId);
        $client->submitForm('Désactiver le compte');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'interventions actives');
        self::assertTrue($this->manager()->find(User::class, $worker->getAccount()->getId())->isActive());

        $client->loginUser($admin);
        $client->request('GET', '/admin/gestion/utilisateurs/'.$worker->getAccount()->getId().'/modifier');
        $client->submitForm('Enregistrer', ['user[role]' => 'ROLE_MANAGER']);
        self::assertResponseStatusCodeSame(422);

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
        self::assertSelectorTextContains('.alert-danger', 'Vitrerie');

        $client->request('GET', $orderUrl.'/interventions/nouvelle');
        $client->submitForm('Enregistrer', [
            'intervention[serviceType]' => (string) $secondTypeId, 'intervention[description]' => 'Nouvelle intervention vitrerie',
            'intervention[price]' => '49,50',
        ]);
        self::assertResponseRedirects($orderUrl, 303);
        $replacement = $this->manager()->getRepository(Intervention::class)->findOneBy([
            'serviceOrder' => $orderId, 'description' => 'Nouvelle intervention vitrerie',
        ]);
        $replacementId = $replacement->getId();
        $client->request('GET', '/manager/interventions/'.$replacementId.'/assignment');
        $client->submitForm('Enregistrer', ['intervention[employee]' => (string) $workerId]);
        self::assertResponseRedirects('/manager/interventions/'.$replacementId, 303);

        $client->loginUser($worker->getAccount());
        $client->request('GET', '/employee/interventions/'.$replacementId);
        $client->submitForm('Commencer l’intervention');
        $client->followRedirect();
        $client->submitForm('Terminer l’intervention');
        self::assertResponseRedirects('/employee/interventions/'.$replacementId, 303);

        $client->loginUser($manager);
        $client->request('GET', $orderUrl);
        $client->submitForm('Clôturer la commande');
        $client->followRedirect();
        self::assertSelectorTextContains('.op-work-badge', 'Terminée');
        $button = $client->getCrawler()->selectButton('Générer la facture')->form();
        $client->submit($button);
        $client->followRedirect();
        $invoice = $this->manager()->getRepository(Invoice::class)->findOneBy(['serviceOrder' => $orderId]);
        self::assertSame('200.00', $invoice->getTotalAmount());
        self::assertCount(2, $invoice->getDetails()['lines']);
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

    public function testPlanningShowsExactlyTheThreeServicesSelectedByTheCustomer(): void
    {
        $client = static::createClient([], ['HTTP_SEC_FETCH_SITE' => 'same-origin', 'REMOTE_ADDR' => $this->testAddress('/planning-scope')]);
        $em = $this->manager();
        $manager = $this->user($em, 'ROLE_MANAGER');
        $requested = [$this->type($em), $this->type($em), $this->type($em)];
        $catalogueType = $this->type($em);
        $historical = $this->order($em);
        $manual = $this->order($em)->markAsManual();
        $em->flush();

        $expected = array_map(static fn (ServiceType $type) => (string) $type->getId(), $requested);
        $catalogueId = (string) $catalogueType->getId();
        $historicalUrl = '/manager/commandes/'.$historical->getId();
        $manualUrl = '/manager/commandes/'.$manual->getId();
        $email = 'planning-'.bin2hex(random_bytes(6)).'@example.test';
        $form = $client->request('GET', '/demande-de-prestation');

        $client->request('POST', '/demande-de-prestation', ['service_request' => [
            '_token' => $form->filter('input[name="service_request[_token]"]')->attr('value'),
            'customer' => ['firstName' => 'Camille', 'lastName' => 'Martin', 'email' => $email, 'phone' => '06 12 34 56 78'],
            'address' => ['street' => '14 rue de Lille', 'postalCode' => '59000', 'city' => 'Lille', 'country' => 'FR'],
            'description' => 'Trois prestations à planifier',
            'serviceTypes' => $expected,
        ]]);
        self::assertResponseRedirects('/demande-de-prestation', 303);

        $em = $this->manager();
        $customer = $em->getRepository(Customer::class)->findOneBy(['email' => $email]);
        $order = $em->getRepository(ServiceOrder::class)->findOneBy(['customer' => $customer]);
        $orderUrl = '/manager/commandes/'.$order->getId();
        $catalogueType = $em->find(ServiceType::class, $catalogueId);
        $oldJob = (new Intervention())->setServiceOrder($order)->setServiceType($catalogueType)
            ->setDescription('Intervention historique')->setReference(Reference::generate('INT'));
        $em->persist($oldJob);
        $em->flush();
        $editUrl = '/manager/interventions/'.$oldJob->getId().'/planning';

        $client->loginUser($manager);
        $client->request('GET', $orderUrl);
        $client->submitForm('Valider la commande');
        self::assertResponseRedirects($orderUrl, 303);

        foreach ([$orderUrl.'/interventions/nouvelle', $editUrl] as $planningUrl) {
            $planning = $client->request('GET', $planningUrl);
            self::assertResponseIsSuccessful();
            $actual = $planning->filter('#intervention_serviceType option[value]:not([value=""])')->each(
                static fn (\Symfony\Component\DomCrawler\Crawler $option) => $option->attr('value'),
            );
            self::assertEqualsCanonicalizing($expected, $actual);
        }
        $client->submitForm('Enregistrer', ['intervention[description]' => 'Consigne modifiée']);
        self::assertResponseStatusCodeSame(303);
        self::assertSame($catalogueId, (string) $this->manager()->find(Intervention::class, $oldJob->getId())->getServiceType()->getId());

        $client->request('POST', $historicalUrl.'/interventions/nouvelle', ['intervention' => ['serviceType' => $catalogueId]]);
        self::assertResponseRedirects($historicalUrl, 303);
        $client->followRedirect();
        self::assertSelectorTextContains('main', 'Aucune prestation demandée n’est enregistrée');
        self::assertSelectorNotExists('a[href="'.$historicalUrl.'/interventions/nouvelle"]');

        $client->request('GET', $manualUrl.'/interventions/nouvelle');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#intervention_serviceType option[value="'.$catalogueId.'"]');
    }

    public function testManualOrderOnlyAcceptsActiveAddressesOfItsCustomer(): void
    {
        $client = static::createClient([], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
        $em = $this->manager();
        $manager = $this->user($em, 'ROLE_MANAGER');
        $original = $this->order($em);
        $other = $this->order($em);
        $address = (new Address())->setCustomer($original->getCustomer())
            ->setStreet('Adresse archivée')->setCity('Lille')->setPostalCode('59000');
        $address->archive();
        $em->persist($address);
        $em->flush();
        $customerId = $original->getCustomer()->getId();
        $originalAddressId = $original->getAddress()->getId();
        $otherAddressId = $other->getAddress()->getId();
        $archivedAddressId = $address->getId();
        $uri = '/manager/clients/'.$customerId.'/adresses';

        $client->loginUser($manager);
        $client->request('GET', $uri);
        self::assertResponseIsSuccessful();
        self::assertSame([$originalAddressId], array_column(json_decode($client->getResponse()->getContent(), true), 'id'));

        $client->request('GET', $uri.'/nouvelle');
        self::assertSelectorNotExists('#address_customer');
        $client->submitForm('Enregistrer', [
            'address[street]' => 'Nouveau bâtiment',
            'address[postalCode]' => '59000',
            'address[city]' => 'Lille',
            'address[country]' => 'FR',
        ]);
        self::assertResponseStatusCodeSame(303);
        $client->request('GET', $uri);
        $addresses = json_decode($client->getResponse()->getContent(), true);
        self::assertCount(2, $addresses);
        self::assertSame('Nouveau bâtiment, 59000 Lille', $addresses[1]['label']);
        $newId = $addresses[1]['id'];

        $newOrder = '/manager/commandes/nouvelle';
        $view = $client->request('GET', $newOrder);
        self::assertCount(0, $view->filter('#order_address option[value]:not([value=""])'));
        $form = [
            '_token' => $view->filter('input[name="order[_token]"]')->attr('value'),
            'customer' => $customerId,
            'description' => 'Commande manuelle de test',
            'serviceTypes' => [],
            'requestedFor' => '2099-06-15',
        ];
        foreach ([$otherAddressId, $archivedAddressId] as $badAddressId) {
            $client->request('POST', $newOrder, ['order' => $form + ['address' => $badAddressId]]);
            self::assertResponseStatusCodeSame(422);
        }
        self::assertNull($this->manager()->getRepository(ServiceOrder::class)->findOneBy(['description' => $form['description']]));

        $client->request('POST', $newOrder, ['order' => $form + ['address' => $newId]]);
        self::assertResponseStatusCodeSame(303);
        $saved = $this->manager()->getRepository(ServiceOrder::class)->findOneBy(['description' => $form['description']]);
        self::assertNotNull($saved);
        self::assertTrue($saved->isManual());
        self::assertSame($newId, $saved->getAddress()->getId());
        $client->request('GET', '/manager/commandes/'.$saved->getId().'/modifier');
        self::assertResponseIsSuccessful();
        self::assertFormValue('form.op-work-form', 'order[address]', (string) $newId);
    }

    public function testEmployeeCannotAccessWorkBeforeTheProfileIsLinked(): void
    {
        $client = static::createClient([], ['HTTP_SEC_FETCH_SITE' => 'same-origin', 'REMOTE_ADDR' => $this->testAddress('/profile')]);
        $em = $this->manager();
        $account = $this->user($em, 'ROLE_EMPLOYEE');
        $password = 'Password for the temporary test';
        $hasher = static::getContainer()->get('security.user_password_hasher');
        $account->setPassword($hasher->hashPassword($account, $password));
        $em->flush();

        $client->request('GET', '/login');
        $client->submitForm('Se connecter', ['_username' => $account->getEmail(), '_password' => $password]);
        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'associé à un profil employé');

        $client->loginUser($account);
        $client->request('GET', '/employee');
        self::assertResponseStatusCodeSame(403);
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
