<?php

namespace App\Controller;

use App\Entity\{Address, Customer};
use App\Form\ServiceRequestType;
use App\Service\ServiceRequestCreator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

final class ServiceRequestController extends AbstractController
{
    #[Route('/demande-de-prestation', name: 'app_service_request', methods: ['GET', 'POST'])]
    public function request(
        Request $request,
        ServiceRequestCreator $creator,
        #[Autowire(service: 'limiter.service_request')] RateLimiterFactory $limiter,
    ): Response {
        $customer = new Customer();
        $address = (new Address())->setCustomer($customer);
        $form = $this->createForm(ServiceRequestType::class, ['customer' => $customer, 'address' => $address]);

        if ($request->isMethod('POST')) {
            $limit = $limiter->create(hash('sha256', $request->getClientIp() ?? 'unknown'))->consume();
            if (!$limit->isAccepted()) {
                $form->addError(new FormError('Trop de demandes ont été envoyées. Réessayez dans quelques minutes.'));

                return $this->render('request/form.html.twig', ['form' => $form], new Response('', 429, [
                    'Retry-After' => max(1, $limit->getRetryAfter()->getTimestamp() - time()),
                ]));
            }
        }

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if (trim((string) $form->get('website')->getData()) !== '') {
                $form->addError(new FormError('La demande n’a pas pu être envoyée.'));
            } else {
                $data = $form->getData();
                $order = $creator->create($data['customer'], $data['address'], $data['serviceTypes'], $data['description'], $data['requestedFor']);
                $this->addFlash('request_reference', $order->getReference());

                return $this->redirectToRoute('app_service_request', status: Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('request/form.html.twig', ['form' => $form]);
    }
}
