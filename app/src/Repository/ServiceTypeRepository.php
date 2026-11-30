<?php

namespace App\Repository;

use App\Entity\{ServiceOrder, ServiceType};
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ServiceType>
 */
class ServiceTypeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ServiceType::class);
    }

    /** @return list<ServiceType> */
    public function findForPlanning(ServiceOrder $order): array
    {
        $requested = $order->getRequestedServiceTypes()->getValues();
        if ($requested === [] && $order->isManual()) {
            return $this->findBy(['isActive' => true], ['name' => 'ASC']);
        }

        usort($requested, static fn (ServiceType $a, ServiceType $b) => strnatcasecmp($a->getName(), $b->getName()));

        return $requested;
    }
}
