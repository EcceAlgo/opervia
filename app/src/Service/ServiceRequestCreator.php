<?php

namespace App\Service;

use App\Entity\{Address, Customer, ServiceOrder, ServiceType};
use Doctrine\ORM\EntityManagerInterface;

final class ServiceRequestCreator
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /** @param iterable<ServiceType> $serviceTypes */
    public function create(Customer $customer, Address $address, iterable $serviceTypes, string $description, ?\DateTimeImmutable $requestedFor): ServiceOrder
    {
        return $this->entityManager->wrapInTransaction(function () use ($customer, $address, $serviceTypes, $description, $requestedFor): ServiceOrder {
            $address->setCustomer($customer);
            $order = (new ServiceOrder())
                ->setReference(Reference::generate('CMD'))
                ->setCustomer($customer)
                ->setAddress($address)
                ->setDescription($description)
                ->setRequestedFor($requestedFor);
            $order->replaceRequestedServiceTypes($serviceTypes);

            $this->entityManager->persist($customer);
            $this->entityManager->persist($address);
            $this->entityManager->persist($order);

            return $order;
        });
    }
}
