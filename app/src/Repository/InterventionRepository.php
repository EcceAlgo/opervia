<?php

namespace App\Repository;

use App\Entity\Intervention;
use App\Enum\InterventionStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Intervention>
 */
class InterventionRepository extends ServiceEntityRepository
{
    public const ACTIVE_STATUSES = [InterventionStatus::ASSIGNED, InterventionStatus::IN_PROGRESS];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Intervention::class);
    }

    /** @return array<int, int> */
    public function activeCounts(): array
    {
        $rows = $this->createQueryBuilder('i')
            ->select('IDENTITY(i.employee) AS employeeId, COUNT(i.id) AS used')
            ->andWhere('i.status IN (:statuses) AND i.employee IS NOT NULL')
            ->setParameter('statuses', self::ACTIVE_STATUSES)
            ->groupBy('i.employee')
            ->getQuery()->getArrayResult();

        return array_map('intval', array_column($rows, 'used', 'employeeId'));
    }

//    /**
//     * @return Intervention[] Returns an array of Intervention objects
//     */
//    public function findByExampleField($value): array
//    {
//        return $this->createQueryBuilder('i')
//            ->andWhere('i.exampleField = :val')
//            ->setParameter('val', $value)
//            ->orderBy('i.id', 'ASC')
//            ->setMaxResults(10)
//            ->getQuery()
//            ->getResult()
//        ;
//    }

//    public function findOneBySomeField($value): ?Intervention
//    {
//        return $this->createQueryBuilder('i')
//            ->andWhere('i.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
