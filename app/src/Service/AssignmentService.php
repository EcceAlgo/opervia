<?php

namespace App\Service;

use App\Entity\{Employee, Intervention, ServiceOrder};
use App\Enum\InterventionStatus;
use App\Repository\InterventionRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class AssignmentService
{
    public function __construct(
        private readonly OrderWorkflow $workflow,
        private readonly InterventionRepository $interventions,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function assign(Intervention $intervention, Employee $employee): void
    {
        $this->workflow->withIntervention($intervention, function (ServiceOrder $order, Intervention $intervention) use ($employee): void {
            WorkflowRules::require(WorkflowRules::isOpen($order) &&
                in_array($intervention->getStatus(), [InterventionStatus::PENDING, InterventionStatus::ASSIGNED], true),
                'Seule une intervention en attente ou affectée peut être attribuée.');

            EntityLock::refresh($this->entityManager, $employee, LockMode::PESSIMISTIC_WRITE);
            EntityLock::refresh($this->entityManager, $employee->getAccount(), LockMode::PESSIMISTIC_READ);
            EntityLock::refresh($this->entityManager, $employee->getQualification(), LockMode::PESSIMISTIC_READ);
            WorkflowRules::require($employee->getAccount()->isActive(), 'Le compte de cet employé est désactivé.');
            WorkflowRules::require($employee->getAccount()->hasEmployeeRoleOnly(), 'Le compte doit avoir le rôle employé pour recevoir une intervention.');

            if ($intervention->getEmployee()?->getId() === $employee->getId() && $intervention->getStatus() === InterventionStatus::ASSIGNED) {
                return;
            }

            $used = $this->interventions->count(['employee' => $employee, 'status' => InterventionRepository::ACTIVE_STATUSES]);
            WorkflowRules::require($used < $employee->getQualification()->getMaxActiveInterventions(), 'Cet employé a atteint sa capacité d’interventions actives.');
            $intervention->setEmployee($employee)->setStatus(InterventionStatus::ASSIGNED)->setAssignedAt(new \DateTimeImmutable());
        });
    }
}
