<?php

namespace App\Controller;

use App\Entity\{Address, Customer, Employee, Qualification, ServiceOrder, ServiceType, User};
use App\Form\{AddressType, CustomerType, EmployeeType, QualificationType, ServiceTypeType, UserType};
use App\Repository\InterventionRepository;
use App\Security\WorkVoter;
use App\Service\{EntityLock, WorkflowRules, WorkLists};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/{section<manager|admin>}/gestion/{resource<clients|adresses|employes|utilisateurs|qualifications|prestations>}', name: 'catalog_')]
#[IsGranted(WorkVoter::ACCESS)]
final class CatalogController extends WorkController
{
    private const RESOURCES = [
        'clients' => [Customer::class, CustomerType::class, 'Clients', ['r.firstName', 'r.lastName', 'r.email', 'r.companyName']],
        'adresses' => [Address::class, AddressType::class, 'Adresses', ['r.street', 'r.city', 'r.postalCode', 'c.lastName']],
        'employes' => [Employee::class, EmployeeType::class, 'Employés', ['r.firstName', 'r.lastName', 'q.name', 'u.email']],
        'utilisateurs' => [User::class, UserType::class, 'Utilisateurs', ['r.email']],
        'qualifications' => [Qualification::class, QualificationType::class, 'Qualifications', ['r.code', 'r.name']],
        'prestations' => [ServiceType::class, ServiceTypeType::class, 'Types de prestations', ['r.code', 'r.name']],
    ];

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request, string $section, string $resource, EntityManagerInterface $em, WorkLists $lists, InterventionRepository $interventions): Response
    {
        [$class, , $title, $fields] = $this->resource($section, $resource);
        $query = $em->getRepository($class)->createQueryBuilder('r')->orderBy('r.id', 'DESC');
        if ($class === Address::class) {
            $query->join('r.customer', 'c')->addSelect('c');
        }
        if ($class === Employee::class) {
            $query->join('r.qualification', 'q')->join('r.account', 'u')->addSelect('q', 'u');
        }
        $term = trim($request->query->getString('q'));
        $state = $request->query->getString('state');
        $stateField = match ($class) {
            Customer::class, Address::class => 'r.archived',
            Employee::class => 'u.isActive',
            ServiceType::class, User::class => 'r.isActive',
            default => null,
        };
        $lists->search($query, $term, $fields);
        if ($stateField && in_array($state, ['active', 'inactive'], true)) {
            $query->andWhere($stateField.' = :state')->setParameter('state', $state === ($class === Customer::class || $class === Address::class ? 'inactive' : 'active'));
        }

        return $this->render('work/catalog.html.twig', $lists->page($query, $request) + [
            'title' => $title, 'section' => $section, 'resource' => $resource, 'q' => $term, 'state' => $state,
            'filterState' => $stateField !== null, 'counts' => $class === Employee::class ? $interventions->activeCounts() : [],
        ]);
    }

    #[Route('/{id<\d+>}', name: 'show', methods: ['GET'])]
    public function show(string $section, string $resource, int $id, EntityManagerInterface $em, InterventionRepository $interventions): Response
    {
        [$class, , $title] = $this->resource($section, $resource);
        $record = $em->find($class, $id) ?? throw $this->createNotFoundException();

        return $this->render('work/catalog_record.html.twig', [
            'section' => $section, 'resource' => $resource, 'title' => $title, 'record' => $record,
            'counts' => $class === Employee::class ? $interventions->activeCounts() : [],
        ]);
    }

    #[Route('/nouveau', name: 'new', methods: ['GET', 'POST'])]
    #[Route('/{id<\d+>}/modifier', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request, string $section, string $resource, EntityManagerInterface $em, UserPasswordHasherInterface $hasher,
        InterventionRepository $interventions, ?int $id = null,
    ): Response {
        [$class, $type, $title] = $this->resource($section, $resource);
        $record = $id === null ? new $class() : ($em->find($class, $id) ?? throw $this->createNotFoundException());
        if ($id !== null && $record instanceof Address && $em->getRepository(ServiceOrder::class)->count(['address' => $record])) {
            throw $this->createAccessDeniedException('Cette adresse figure dans une commande. Créez une nouvelle adresse pour conserver l’historique.');
        }
        $parameters = ['section' => $section, 'resource' => $resource];
        $options = match ($class) {
            Address::class => ['choose_customer' => $id === null],
            Employee::class => ['new_record' => $id === null, 'accounts' => $id === null ? $em->getRepository(User::class)
                ->createQueryBuilder('u')->leftJoin('u.employee', 'e')->andWhere('e.id IS NULL AND u.isActive = true')->orderBy('u.email')->getQuery()->getResult() : []],
            User::class => ['new_record' => $id === null, 'role' => $id === null ? 'ROLE_EMPLOYEE' : current(array_intersect(UserType::ROLES, $record->getRoles()))],
            default => [],
        };
        $form = $this->createForm($type, $record, $options);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ($record instanceof User) {
                $role = $form->get('role')->getData();
                if (!in_array($role, UserType::ROLES, true) || ($record->getId() === $this->getUser()->getId() && $role !== 'ROLE_ADMIN')) {
                    $form->addError(new FormError('Votre propre compte doit conserver le rôle administrateur.'));
                } elseif ($record->getEmployee() && $role !== 'ROLE_EMPLOYEE') {
                    $form->addError(new FormError('Ce compte est lié à un profil employé et doit conserver le rôle employé.'));
                } else {
                    $record->setRoles([$role]);
                    $password = $form->get('plainPassword')->getData();
                    if ($password !== null && $password !== '') {
                        $record->setPassword($hasher->hashPassword($record, $password));
                    }
                }
            }

            if ($form->isValid()) {
                try {
                    $em->wrapInTransaction(function () use ($em, $record, $id, $interventions): void {
                        if ($record instanceof Employee && $id === null) {
                            $account = $record->getAccount();
                            EntityLock::refresh($em, $account, LockMode::PESSIMISTIC_WRITE);
                            WorkflowRules::require($account->isActive() && $account->hasEmployeeRoleOnly() &&
                                !$em->getRepository(Employee::class)->findOneBy(['account' => $account]), 'Ce compte n’est plus disponible.');
                        }
                        if ($record instanceof Address && $id === null) {
                            EntityLock::refresh($em, $record->getCustomer(), LockMode::PESSIMISTIC_READ);
                            WorkflowRules::require(!$record->getCustomer()->isArchived(), 'Le client est archivé.');
                        }
                        if ($record instanceof Address && $id !== null) {
                            $em->lock($record, LockMode::PESSIMISTIC_WRITE);
                            WorkflowRules::require(!$em->getRepository(ServiceOrder::class)->count(['address' => $record]),
                                'Cette adresse figure dans une commande. Créez une nouvelle adresse pour conserver l’historique.');
                        }
                        if ($record instanceof User && $id !== null) {
                            $em->lock($record, LockMode::PESSIMISTIC_WRITE);
                            WorkflowRules::require($record->hasEmployeeRoleOnly() || !$em->getRepository(Employee::class)->findOneBy(['account' => $record]),
                                'Ce compte est lié à un profil employé et doit conserver le rôle employé.');
                        }
                        if ($id !== null && $record instanceof Employee) {
                            $em->lock($record, LockMode::PESSIMISTIC_WRITE);
                            $qualification = $record->getQualification();
                            EntityLock::refresh($em, $qualification, LockMode::PESSIMISTIC_READ);
                            $used = $interventions->count(['employee' => $record, 'status' => InterventionRepository::ACTIVE_STATUSES]);
                            WorkflowRules::require($used <= $qualification->getMaxActiveInterventions(),
                                'La nouvelle qualification ne couvre pas les interventions actives de cet employé.');
                        }
                        if ($id !== null && $record instanceof Qualification) {
                            $em->lock($record, LockMode::PESSIMISTIC_WRITE);
                            $counts = $interventions->activeCounts();
                            foreach ($em->getRepository(Employee::class)->findBy(['qualification' => $record]) as $employee) {
                                WorkflowRules::require(($counts[$employee->getId()] ?? 0) <= $record->getMaxActiveInterventions(),
                                    'Des employés de cette qualification ont déjà plus d’interventions actives.');
                            }
                        }
                        $em->persist($record);
                    });
                } catch (\DomainException $error) {
                    return $this->refused($error, 'catalog_index', $parameters);
                }

                return $this->saved('catalog_show', $parameters + ['id' => $record->getId()], 'Fiche enregistrée.');
            }
        }

        return $this->render('work/form.html.twig', [
            'form' => $form, 'title' => ($id ? 'Modifier · ' : 'Créer · ').$title,
            'back' => $this->generateUrl($id ? 'catalog_show' : 'catalog_index', $parameters + ($id ? ['id' => $id] : [])),
        ]);
    }

    #[Route('/{id<\d+>}/etat/{operation<activate|deactivate|archive>}', name: 'state', methods: ['POST'])]
    public function state(
        Request $request, string $section, string $resource, int $id, string $operation,
        EntityManagerInterface $em, InterventionRepository $interventions,
    ): Response
    {
        [$class] = $this->resource($section, $resource);
        $record = $em->find($class, $id) ?? throw $this->createNotFoundException();

        return $this->action($request, 'catalog_'.$resource.'_'.$id.'_'.$operation, function () use ($record, $section, $operation, $em, $interventions): void {
            $em->wrapInTransaction(function () use ($record, $section, $operation, $em, $interventions): void {
                EntityLock::refresh($em, $record, LockMode::PESSIMISTIC_WRITE);
                if ($record instanceof Customer || $record instanceof Address) {
                    WorkflowRules::require($operation === 'archive', 'Cette fiche peut uniquement être archivée.');
                    $record->archive();

                    return;
                }
                WorkflowRules::require($operation !== 'archive', 'Ce type de fiche peut uniquement être activé ou désactivé.');
                $active = $operation === 'activate';
                $account = $record instanceof Employee ? $record->getAccount() : $record;
                if ($account instanceof User) {
                    if ($record instanceof Employee) {
                        EntityLock::refresh($em, $account, LockMode::PESSIMISTIC_WRITE);
                    }
                    WorkflowRules::require($active || $account->getId() !== $this->getUser()->getId(), 'Vous ne pouvez pas désactiver votre propre compte.');
                    WorkflowRules::require($section === 'admin' || $account->hasEmployeeRoleOnly(),
                        'Seul un administrateur peut modifier l’état de ce compte.');
                    if (!$active) {
                        // Assignment acquires a read lock on this account before changing the intervention.
                        $employee = $record instanceof Employee ? $record : $em->getRepository(Employee::class)->findOneBy(['account' => $account]);
                        WorkflowRules::require(!$employee || !$interventions->count(['employee' => $employee, 'status' => InterventionRepository::ACTIVE_STATUSES]),
                            'Ce compte ne peut pas être désactivé tant que des interventions actives lui sont affectées.');
                    }
                    $account->setIsActive($active);

                    return;
                }
                WorkflowRules::require($record instanceof ServiceType, 'Cette fiche ne peut pas être désactivée.');
                $record->setIsActive($active);
            });
        }, 'catalog_show', compact('section', 'resource', 'id'), 'État de la fiche mis à jour.');
    }

    private function resource(string $section, string $resource): array
    {
        $allowed = $section === 'admin'
            ? ['employes', 'utilisateurs', 'qualifications', 'prestations']
            : ['clients', 'adresses', 'employes'];
        if (!in_array($resource, $allowed, true)) {
            throw $this->createNotFoundException();
        }
        $this->denyAccessUnlessGranted($section === 'admin' ? 'ROLE_ADMIN' : 'ROLE_MANAGER');

        return self::RESOURCES[$resource];
    }
}
