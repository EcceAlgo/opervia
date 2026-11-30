<?php

namespace App\Controller;

use App\Security\WorkVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class DashboardController extends AbstractController
{
    #[Route('/dashboard', name: 'app_dashboard', methods: ['GET'])]
    #[IsGranted(WorkVoter::ACCESS)]
    public function index(): Response
    {
        return $this->redirectToRoute(match (true) {
            $this->isGranted('ROLE_ADMIN') => 'admin_dashboard',
            $this->isGranted('ROLE_MANAGER') => 'manager_dashboard',
            $this->isGranted('ROLE_EMPLOYEE') => 'employee_dashboard',
            default => 'app_home',
        });
    }
}
