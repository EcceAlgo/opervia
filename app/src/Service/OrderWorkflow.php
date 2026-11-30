<?php

namespace App\Service;

use App\Entity\{Address, Customer, Intervention, Invoice, ServiceOrder, ServiceType, User};
use App\Enum\{InterventionStatus, OrderStatus};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\{EntityManagerInterface, Query};

final class OrderWorkflow
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /** Serialize changes to an order and its interventions on the same row. */
    public function withOrder(ServiceOrder $order, \Closure $operation): mixed
    {
        return $this->entityManager->wrapInTransaction(function () use ($order, $operation): mixed {
            EntityLock::refresh($this->entityManager, $order, LockMode::PESSIMISTIC_WRITE);

            return $operation($order);
        });
    }

    public function withIntervention(Intervention $intervention, \Closure $operation): mixed
    {
        return $this->withOrder($intervention->getServiceOrder(), function (ServiceOrder $order) use ($intervention, $operation): mixed {
            EntityLock::refresh($this->entityManager, $intervention, LockMode::PESSIMISTIC_WRITE);

            return $operation($order, $intervention);
        });
    }

    /** @return list<Intervention> */
    public function interventions(ServiceOrder $order): array
    {
        return $this->entityManager->createQuery(
            'SELECT i FROM App\Entity\Intervention i WHERE i.serviceOrder = :order ORDER BY i.id'
        )->setParameter('order', $order)->setHint(Query::HINT_REFRESH, true)->getResult();
    }

    public function validate(ServiceOrder $order): void
    {
        $this->withOrder($order, static function (ServiceOrder $order): void {
            WorkflowRules::require($order->getStatus() === OrderStatus::PENDING, 'Seule une commande en attente peut être validée.');
            $order->setStatus(OrderStatus::VALIDATED)->setValidatedAt(new \DateTimeImmutable());
        });
    }

    public function cancel(ServiceOrder $order): void
    {
        $this->withOrder($order, function (ServiceOrder $order): void {
            WorkflowRules::require(
                $order->getStatus() === OrderStatus::PENDING || WorkflowRules::isOpen($order),
                'Cette commande ne peut plus être annulée.'
            );

            foreach ($this->interventions($order) as $intervention) {
                WorkflowRules::require($intervention->getStatus() !== InterventionStatus::COMPLETED, 'Une intervention a déjà été réalisée.');
                $intervention->setStatus(InterventionStatus::CANCELLED);
            }
            $order->setStatus(OrderStatus::CANCELLED);
        });
    }

    public function complete(ServiceOrder $order): void
    {
        $this->withOrder($order, function (ServiceOrder $order): void {
            $interventions = $this->interventions($order);
            WorkflowRules::require(WorkflowRules::isOpen($order) && WorkflowRules::canComplete($interventions),
                'Clôturez les interventions non annulées et assurez-vous qu’au moins une intervention a été réalisée.');
            $missing = WorkflowRules::missingRequestedTypes($order, $interventions);
            WorkflowRules::require($missing === [], 'Prestations demandées restant à réaliser : '.implode(', ',
                array_map(static fn (ServiceType $type) => $type->getName(), $missing)));
            $order->setStatus(OrderStatus::COMPLETED)->setCompletedAt(new \DateTimeImmutable());
        });
    }

    public function saveOrder(
        ?ServiceOrder $order, Customer $customer, Address $address, string $description,
        ?\DateTimeImmutable $requestedFor, iterable $serviceTypes,
    ): ServiceOrder {
        $write = function (ServiceOrder $current) use ($customer, $address, $description, $requestedFor, $serviceTypes): ServiceOrder {
            WorkflowRules::require($current->getStatus() === OrderStatus::PENDING, 'Seule une commande en attente peut être modifiée.');
            WorkflowRules::require($current->isManual(), 'La demande d’origine doit être conservée.');
            EntityLock::refresh($this->entityManager, $customer, LockMode::PESSIMISTIC_READ);
            EntityLock::refresh($this->entityManager, $address, LockMode::PESSIMISTIC_READ);
            WorkflowRules::require($address->getCustomer()?->getId() === $customer->getId(), 'L’adresse doit appartenir au client sélectionné.');
            WorkflowRules::require(!$customer->isArchived() && !$address->isArchived(), 'Ce client ou cette adresse est archivé.');
            $current->setCustomer($customer)->setAddress($address)->setDescription($description)->setRequestedFor($requestedFor);
            $current->replaceRequestedServiceTypes($serviceTypes);
            $this->entityManager->persist($current);

            return $current;
        };

        return $order ? $this->withOrder($order, $write) : $this->entityManager->wrapInTransaction(
            static fn () => $write((new ServiceOrder())->markAsManual()->setReference(Reference::generate('CMD')))
        );
    }

    public function plan(ServiceOrder $order, ?Intervention $intervention, ServiceType $type, string $description, ?\DateTimeImmutable $scheduledAt, ?string $price): void
    {
        $save = function (ServiceOrder $order, ?Intervention $intervention = null) use ($type, $description, $scheduledAt, $price): void {
            WorkflowRules::require(WorkflowRules::isOpen($order), 'La commande doit être validée pour planifier une intervention.');
            if ($intervention) {
                WorkflowRules::require(in_array($intervention->getStatus(), [InterventionStatus::PENDING, InterventionStatus::ASSIGNED], true),
                    'Seule une intervention en attente ou affectée peut être replanifiée.');
            } else {
                WorkflowRules::require(WorkflowRules::canAddIntervention($order), 'Cette commande ne contient aucune prestation demandée.');
                $intervention = (new Intervention())->setReference(Reference::generate('INT'))->setServiceOrder($order);
            }
            EntityLock::refresh($this->entityManager, $type, LockMode::PESSIMISTIC_READ);
            $requested = $order->getRequestedServiceTypes();
            $preservesExistingType = $intervention->getServiceType()?->getId() === $type->getId();
            WorkflowRules::require($preservesExistingType || $requested->contains($type) ||
                ($requested->isEmpty() && $order->isManual() && $type->isActive()),
                'Sélectionnez une prestation demandée pour cette commande.');
            $intervention->setServiceType($type)->setDescription($description)->setScheduledAt($scheduledAt)
                ->setPrice($price === null ? null : str_replace(',', '.', $price));
            $this->entityManager->persist($intervention);
        };

        if ($intervention) {
            $this->withIntervention($intervention, $save);
        } else {
            $this->withOrder($order, $save);
        }
    }

    public function setCompletedPrice(Intervention $intervention, string $price): void
    {
        $this->withIntervention($intervention, function (ServiceOrder $order, Intervention $intervention) use ($price): void {
            WorkflowRules::require($intervention->getStatus() === InterventionStatus::COMPLETED &&
                !$this->entityManager->getRepository(Invoice::class)->findOneBy(['serviceOrder' => $order]),
                'Le prix est modifiable sur une intervention réalisée tant que la commande n’a pas été facturée.');
            $intervention->setPrice(str_replace(',', '.', $price));
        });
    }

    public function cancelIntervention(Intervention $intervention): void
    {
        $this->withIntervention($intervention, static function (ServiceOrder $order, Intervention $intervention): void {
            WorkflowRules::require(WorkflowRules::isOpen($order) && !in_array($intervention->getStatus(),
                [InterventionStatus::COMPLETED, InterventionStatus::CANCELLED], true), 'Cette intervention ne peut plus être annulée.');
            $intervention->setStatus(InterventionStatus::CANCELLED);
        });
    }

    public function advance(Intervention $intervention, User $actor, bool $complete): void
    {
        $this->withIntervention($intervention, function (ServiceOrder $order, Intervention $intervention) use ($actor, $complete): void {
            EntityLock::refresh($this->entityManager, $actor, LockMode::PESSIMISTIC_READ);
            WorkflowRules::require($actor->isActive() && $actor->hasEmployeeRoleOnly() &&
                $intervention->getEmployee()?->getAccount()?->getId() === $actor->getId(),
                'Cette intervention ne vous est plus affectée.');
            WorkflowRules::require(WorkflowRules::isOpen($order), 'La commande est clôturée.');
            $now = new \DateTimeImmutable();

            if ($complete) {
                WorkflowRules::require($intervention->getStatus() === InterventionStatus::IN_PROGRESS, 'Commencez l’intervention avant de la terminer.');
                $intervention->setStatus(InterventionStatus::COMPLETED)->setCompletedAt($now);

                return;
            }

            WorkflowRules::require($intervention->getStatus() === InterventionStatus::ASSIGNED, 'Seule une intervention affectée peut être commencée.');
            $intervention->setStatus(InterventionStatus::IN_PROGRESS)->setStartedAt($now);
            $order->setStatus(OrderStatus::IN_PROGRESS);
        });
    }
}
