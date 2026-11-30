<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};

abstract class WorkController extends AbstractController
{
    protected function action(Request $request, string $token, callable $operation, string $route, array $parameters, string $message): Response
    {
        if (!$this->isCsrfTokenValid($token, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        try {
            $operation();
            $this->addFlash('success', $message);
        } catch (\DomainException $error) {
            $this->addFlash('danger', $error->getMessage());
        }

        return $this->redirectToRoute($route, $parameters, Response::HTTP_SEE_OTHER);
    }

    protected function saved(string $route, array $parameters, string $message): Response
    {
        $this->addFlash('success', $message);

        return $this->redirectToRoute($route, $parameters, Response::HTTP_SEE_OTHER);
    }

    protected function refused(\DomainException $error, string $route, array $parameters): Response
    {
        $this->addFlash('danger', $error->getMessage());

        return $this->redirectToRoute($route, $parameters, Response::HTTP_SEE_OTHER);
    }
}
