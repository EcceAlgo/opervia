<?php

namespace App\Service;

use App\Entity\{Intervention, ServiceOrder};
use App\Enum\{InterventionStatus, OrderStatus};

final class WorkflowRules
{
    public static function isOpen(ServiceOrder $order): bool
    {
        return in_array($order->getStatus(), [OrderStatus::VALIDATED, OrderStatus::IN_PROGRESS], true);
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

    public static function require(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \DomainException($message);
        }
    }
}
