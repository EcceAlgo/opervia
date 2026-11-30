<?php

namespace App\Service;

use App\Entity\{Intervention, ServiceOrder, ServiceType};
use App\Enum\{InterventionStatus, OrderStatus};

final class WorkflowRules
{
    public static function isOpen(ServiceOrder $order): bool
    {
        return in_array($order->getStatus(), [OrderStatus::VALIDATED, OrderStatus::IN_PROGRESS], true);
    }

    public static function canAddIntervention(ServiceOrder $order): bool
    {
        return self::isOpen($order) && ($order->isManual() || !$order->getRequestedServiceTypes()->isEmpty());
    }

    /** @param iterable<Intervention> $interventions */
    public static function canComplete(iterable $interventions): bool
    {
        $hasCompleted = false;
        foreach ($interventions as $intervention) {
            switch ($intervention->getStatus()) {
                case InterventionStatus::COMPLETED:
                    $hasCompleted = true;
                    break;
                case InterventionStatus::CANCELLED:
                    break;
                default:
                    return false;
            }
        }

        return $hasCompleted;
    }

    /**
     * @param iterable<Intervention> $interventions
     *
     * @return list<ServiceType>
     */
    public static function missingRequestedTypes(ServiceOrder $order, iterable $interventions): array
    {
        $completed = [];
        foreach ($interventions as $intervention) {
            if ($intervention->getStatus() === InterventionStatus::COMPLETED) {
                $completed[$intervention->getServiceType()->getId()] = true;
            }
        }

        return $order->getRequestedServiceTypes()
            ->filter(static fn (ServiceType $type) => !isset($completed[$type->getId()]))
            ->getValues();
    }

    public static function require(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \DomainException($message);
        }
    }
}
