<?php

namespace App\Service;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class EntityLock
{
    public static function refresh(EntityManagerInterface $manager, object $entity, LockMode $mode): void
    {
        // Lock the entity row first. Loading inverse associations can require outer joins.
        $manager->lock($entity, $mode);
        $manager->refresh($entity);
    }
}
