<?php

namespace App\Controller;

use App\Entity\{Intervention, User};
use App\Enum\InterventionStatus;
use App\Repository\InterventionRepository;
use App\Security\WorkVoter;
use App\Service\{OrderWorkflow, WorkLists};
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\{CurrentUser, IsGranted};

#[Route('/employee', name: 'employee_')]
#[IsGranted('ROLE_EMPLOYEE')]
#[IsGranted(WorkVoter::ACCESS)]
final class EmployeeController extends WorkController
{
    #[Route('', name: 'dashboard', methods: ['GET'])]
    public function dashboard(Request $request, #[CurrentUser] User $user, InterventionRepository $interventions, WorkLists $lists): Response
    {
        $employee = $user->getEmployee();
        $history = $request->query->getBoolean('historique');
        $query = $interventions->createQueryBuilder('i')->join('i.serviceType', 't')->addSelect('t')
            ->andWhere('i.employee = :employee')->setParameter('employee', $employee?->getId() ?? 0)
            ->andWhere('i.status IN (:statuses)')->setParameter('statuses', $history
                ? [InterventionStatus::COMPLETED, InterventionStatus::CANCELLED]
                : InterventionRepository::ACTIVE_STATUSES)
            ->orderBy('i.scheduledAt', 'ASC')->addOrderBy('i.id', 'DESC');

        return $this->render('work/interventions.html.twig', $lists->page($query, $request) + [
            'manager' => false, 'history' => $history, 'hasProfile' => $employee !== null,
        ]);
    }

    #[Route('/interventions/{id<\d+>}', name: 'intervention', methods: ['GET'])]
    #[IsGranted(WorkVoter::OWN_INTERVENTION, subject: 'intervention')]
    public function intervention(Intervention $intervention): Response
    {
        return $this->render('work/intervention.html.twig', ['intervention' => $intervention, 'manager' => false]);
    }

    #[Route('/interventions/{id<\d+>}/{transition<start|complete>}', name: 'intervention_transition', methods: ['POST'])]
    #[IsGranted(WorkVoter::OWN_INTERVENTION, subject: 'intervention')]
    public function transition(Request $request, #[CurrentUser] User $user, Intervention $intervention, string $transition, OrderWorkflow $workflow): Response
    {
        return $this->action($request, 'employee_'.$transition.'_'.$intervention->getId(),
            static fn () => $workflow->advance($intervention, $user, $transition === 'complete'),
            'employee_intervention', ['id' => $intervention->getId()], 'Statut de l’intervention mis à jour.');
    }
}
