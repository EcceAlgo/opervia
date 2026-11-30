<?php

namespace App\Controller;

use App\Entity\{Address, Customer, Employee, Intervention, ServiceOrder};
use App\Enum\{InterventionStatus, OrderStatus};
use App\Form\{AddressType, InterventionType, OrderType};
use App\Repository\{AddressRepository, EmployeeRepository, InterventionRepository, ServiceOrderRepository, ServiceTypeRepository};
use App\Security\WorkVoter;
use App\Service\{AssignmentService, EntityLock, OrderWorkflow, WorkflowRules, WorkLists};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\{JsonResponse, Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/manager', name: 'manager_')]
#[IsGranted('ROLE_MANAGER')]
#[IsGranted(WorkVoter::ACCESS)]
final class ManagerController extends WorkController
{
    #[Route('', name: 'dashboard', methods: ['GET'])]
    public function dashboard(ServiceOrderRepository $orders, InterventionRepository $interventions, EmployeeRepository $employees): Response
    {
        $counts = $interventions->activeCounts();
        $available = 0;
        foreach ($employees->findAssignable() as $employee) {
            if (($counts[$employee->getId()] ?? 0) < $employee->getQualification()->getMaxActiveInterventions()) {
                ++$available;
            }
        }

        return $this->render('work/manager_dashboard.html.twig', [
            'metrics' => [
                'Commandes en attente' => $orders->count(['status' => OrderStatus::PENDING]),
                'Commandes validées' => $orders->count(['status' => OrderStatus::VALIDATED]),
                'Interventions en cours' => $interventions->count(['status' => InterventionStatus::IN_PROGRESS]),
                'Commandes terminées' => $orders->count(['status' => OrderStatus::COMPLETED]),
                'Employés disponibles' => $available,
            ],
            'recent' => $orders->findBy(['status' => OrderStatus::PENDING], ['id' => 'DESC'], 8),
        ]);
    }

    #[Route('/commandes', name: 'orders', methods: ['GET'])]
    public function orders(Request $request, ServiceOrderRepository $orders, WorkLists $lists): Response
    {
        $query = $orders->createQueryBuilder('o')->join('o.customer', 'c')->join('o.address', 'a')
            ->addSelect('c', 'a')->orderBy('o.id', 'DESC');
        $term = trim($request->query->getString('q'));
        $status = OrderStatus::tryFrom($request->query->getString('status'));
        $lists->search($query, $term, ['o.reference', 'o.description', 'c.firstName', 'c.lastName', 'c.companyName', 'c.email', 'a.city', 'a.street']);
        if ($status) {
            $query->andWhere('o.status = :status')->setParameter('status', $status);
        }

        return $this->render('work/orders.html.twig', $lists->page($query, $request) + [
            'q' => $term, 'status' => $status?->value, 'statuses' => OrderStatus::cases(),
        ]);
    }

    #[Route('/commandes/{id<\d+>}', name: 'order', methods: ['GET'])]
    public function order(ServiceOrder $order): Response
    {
        return $this->render('work/order.html.twig', [
            'order' => $order,
            'open' => WorkflowRules::isOpen($order),
            'can_add_intervention' => WorkflowRules::canAddIntervention($order),
            'missing_types' => WorkflowRules::missingRequestedTypes($order, $order->getInterventions()),
        ]);
    }

    #[Route('/commandes/nouvelle', name: 'order_new', methods: ['GET', 'POST'])]
    #[Route('/commandes/{id<\d+>}/modifier', name: 'order_edit', methods: ['GET', 'POST'])]
    public function editOrder(Request $request, OrderWorkflow $workflow, ?ServiceOrder $order = null): Response
    {
        if ($order && (!$order->isManual() || $order->getStatus() !== OrderStatus::PENDING)) {
            throw $this->createAccessDeniedException('Cette commande ne peut plus être modifiée.');
        }
        $form = $this->createForm(OrderType::class, $order ? [
            'customer' => $order->getCustomer(), 'address' => $order->getAddress(), 'description' => $order->getDescription(),
            'requestedFor' => $order->getRequestedFor(), 'serviceTypes' => $order->getRequestedServiceTypes()->toArray(),
        ] : []);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            try {
                $saved = $workflow->saveOrder($order, $data['customer'], $data['address'], $data['description'], $data['requestedFor'], $data['serviceTypes']);

                return $this->saved('manager_order', ['id' => $saved->getId()], 'Commande enregistrée.');
            } catch (\DomainException $error) {
                return $order
                    ? $this->refused($error, 'manager_order_edit', ['id' => $order->getId()])
                    : $this->refused($error, 'manager_order_new', []);
            }
        }

        return $this->render('work/order_form.html.twig', [
            'title' => $order ? 'Modifier la commande' : 'Nouvelle commande manuelle', 'form' => $form,
            'back' => $order ? $this->generateUrl('manager_order', ['id' => $order->getId()]) : $this->generateUrl('manager_orders'),
        ]);
    }

    #[Route('/clients/{id<\d+>}/adresses', name: 'customer_addresses', methods: ['GET'])]
    public function customerAddresses(Customer $customer, AddressRepository $addresses): JsonResponse
    {
        return $this->json(array_map(static fn (Address $address) => [
            'id' => $address->getId(), 'label' => $address->getLabel(),
        ], $addresses->activeForCustomer($customer)->getQuery()->getResult()), headers: ['Cache-Control' => 'private, no-store']);
    }

    #[Route('/clients/{id<\d+>}/adresses/nouvelle', name: 'customer_address_new', methods: ['GET', 'POST'])]
    public function newCustomerAddress(Request $request, Customer $customer, EntityManagerInterface $manager): Response
    {
        if ($customer->isArchived()) {
            throw $this->createAccessDeniedException('Le client est archivé.');
        }

        $address = (new Address())->setCustomer($customer);
        $form = $this->createForm(AddressType::class, $address);
        $form->handleRequest($request);
        $back = ['section' => 'manager', 'resource' => 'clients', 'id' => $customer->getId()];
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $manager->wrapInTransaction(function () use ($manager, $customer, $address): void {
                    EntityLock::refresh($manager, $customer, LockMode::PESSIMISTIC_READ);
                    WorkflowRules::require(!$customer->isArchived(), 'Le client est archivé.');
                    $manager->persist($address);
                });
            } catch (\DomainException $error) {
                return $this->refused($error, 'catalog_show', $back);
            }

            return $this->saved('catalog_show', ['section' => 'manager', 'resource' => 'adresses', 'id' => $address->getId()],
                'Adresse enregistrée. Vous pouvez revenir à votre commande et sélectionner cette adresse.');
        }

        return $this->render('work/form.html.twig', [
            'title' => 'Nouvelle adresse · '.$customer->getFirstName().' '.$customer->getLastName(),
            'form' => $form, 'back' => $this->generateUrl('catalog_show', $back),
        ]);
    }

    #[Route('/commandes/{id<\d+>}/{transition<validate|cancel|complete>}', name: 'order_transition', methods: ['POST'])]
    public function transition(Request $request, ServiceOrder $order, string $transition, OrderWorkflow $workflow): Response
    {
        $operation = match ($transition) {
            'validate' => $workflow->validate(...),
            'cancel' => $workflow->cancel(...),
            'complete' => $workflow->complete(...),
        };

        return $this->action($request, 'order_'.$transition.'_'.$order->getId(), static fn () => $operation($order),
            'manager_order', ['id' => $order->getId()], 'Statut de la commande mis à jour.');
    }

    #[Route('/interventions', name: 'interventions', methods: ['GET'])]
    public function interventions(Request $request, InterventionRepository $interventions, WorkLists $lists): Response
    {
        $query = $interventions->createQueryBuilder('i')->join('i.serviceOrder', 'o')->join('i.serviceType', 't')->leftJoin('i.employee', 'e')
            ->addSelect('o', 't', 'e')->orderBy('i.id', 'DESC');
        $term = trim($request->query->getString('q'));
        $status = InterventionStatus::tryFrom($request->query->getString('status'));
        $lists->search($query, $term, ['i.reference', 'i.description', 'o.reference', 't.name', 'e.lastName']);
        if ($status) {
            $query->andWhere('i.status = :status')->setParameter('status', $status);
        }

        return $this->render('work/interventions.html.twig', $lists->page($query, $request) + [
            'q' => $term, 'status' => $status?->value, 'statuses' => InterventionStatus::cases(), 'manager' => true,
        ]);
    }

    #[Route('/interventions/{id<\d+>}', name: 'intervention', methods: ['GET'])]
    public function intervention(Intervention $intervention, InterventionRepository $interventions, EmployeeRepository $employees): Response
    {
        return $this->render('work/intervention.html.twig', [
            'intervention' => $intervention, 'manager' => true, 'open' => WorkflowRules::isOpen($intervention->getServiceOrder()),
            'counts' => $interventions->activeCounts(),
            'employees' => $employees->findAssignable(),
        ]);
    }

    #[Route('/commandes/{orderId<\d+>}/interventions/nouvelle', name: 'intervention_new', methods: ['GET', 'POST'])]
    #[Route('/interventions/{id<\d+>}/{operation<planning|assignment|price>}', name: 'intervention_edit', methods: ['GET', 'POST'])]
    public function editIntervention(
        Request $request, OrderWorkflow $workflow, AssignmentService $assignment, ServiceOrderRepository $orders, ServiceTypeRepository $catalog,
        ?Intervention $intervention = null, ?int $orderId = null, string $operation = 'planning',
    ): Response {
        $order = $intervention?->getServiceOrder() ?? $orders->find($orderId);
        if (!$order) {
            throw $this->createNotFoundException();
        }

        $backRoute = $intervention ? 'manager_intervention' : 'manager_order';
        $backData = ['id' => $intervention?->getId() ?? $order->getId()];
        if (!$intervention && !WorkflowRules::canAddIntervention($order)) {
            $message = WorkflowRules::isOpen($order)
                ? 'Cette commande ne contient aucune prestation demandée.'
                : 'La commande doit être validée pour planifier une intervention.';

            return $this->refused(new \DomainException($message), $backRoute, $backData);
        }

        $serviceTypes = $operation === 'planning' ? $catalog->findForPlanning($order) : [];
        $currentType = $operation === 'planning' ? $intervention?->getServiceType() : null;
        $retainedType = $currentType && !in_array($currentType, $serviceTypes, true) ? $currentType : null;
        $data = match ($operation) {
            'assignment' => ['employee' => $intervention->getEmployee()],
            'price' => ['price' => $intervention->getPrice()],
            default => $intervention ? [
                'serviceType' => $retainedType ? null : $currentType, 'description' => $intervention->getDescription(),
                'scheduledAt' => $intervention->getScheduledAt(), 'price' => $intervention->getPrice(),
            ] : ['serviceType' => $order->getRequestedServiceTypes()->count() === 1 ? $order->getRequestedServiceTypes()->first() : null],
        };
        $form = $this->createForm(InterventionType::class, $data, [
            'operation' => $operation, 'service_types' => $serviceTypes, 'retained_type' => $retainedType,
            'requested_for' => $order->getRequestedFor(),
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            try {
                match ($operation) {
                    'assignment' => $assignment->assign($intervention, $data['employee']),
                    'price' => $workflow->setCompletedPrice($intervention, $data['price']),
                    default => $workflow->plan($order, $intervention, $data['serviceType'] ?? $retainedType, $data['description'], $data['scheduledAt'], $data['price']),
                };

                return $this->saved($backRoute, $backData, 'Intervention enregistrée.');
            } catch (\DomainException $error) {
                return $this->refused($error, $backRoute, $backData);
            }
        }

        return $this->render('work/form.html.twig', [
            'title' => match ($operation) {
                'assignment' => 'Affecter l’intervention', 'price' => 'Modifier le tarif',
                default => $intervention ? 'Modifier la planification' : 'Nouvelle intervention',
            },
            'form' => $form, 'back' => $this->generateUrl($backRoute, $backData),
        ]);
    }

    #[Route('/interventions/{id<\d+>}/annuler', name: 'intervention_cancel', methods: ['POST'])]
    public function cancelIntervention(Request $request, Intervention $intervention, OrderWorkflow $workflow): Response
    {
        return $this->action($request, 'intervention_cancel_'.$intervention->getId(), static fn () => $workflow->cancelIntervention($intervention),
            'manager_intervention', ['id' => $intervention->getId()], 'Intervention annulée.');
    }
}
