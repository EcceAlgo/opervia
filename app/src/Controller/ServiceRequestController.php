<?php

namespace App\Controller;

use App\Entity\{Address, Customer};
use App\Form\ServiceRequestType;
use App\Service\{FrenchAddressLookup, ServiceRequestCreator};
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\{JsonResponse, Request, Response};
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;

final class ServiceRequestController extends AbstractController
{
    #[Route('/demande-de-prestation', name: 'app_service_request', methods: ['GET', 'POST'])]
    public function request(
        Request $request,
        ServiceRequestCreator $creator,
        FrenchAddressLookup $lookup,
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
                if ($address->getCountry() === 'FR') {
                    $this->checkFrenchAddress($address, $form->get('address'), $lookup);
                }
            }
            if ($form->isValid()) {
                $data = $form->getData();
                $order = $creator->create($data['customer'], $data['address'], $data['serviceTypes'], $data['description'], $data['requestedFor']);
                $this->addFlash('request_reference', $order->getReference());

                return $this->redirectToRoute('app_service_request', status: Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('request/form.html.twig', ['form' => $form]);
    }

    #[Route('/demande-de-prestation/suggestions-adresse', name: 'app_address_suggestions', methods: ['GET'])]
    public function addressSuggestions(
        Request $request,
        FrenchAddressLookup $lookup,
        #[Autowire(service: 'limiter.address_lookup')] RateLimiterFactory $limiter,
    ): JsonResponse {
        $query = trim($request->query->getString('q'));
        $headers = ['Cache-Control' => 'private, no-store'];
        if (mb_strlen($query) < 4 || mb_strlen($query) > 160) {
            return $this->json([], headers: $headers);
        }
        if (!$limiter->create(hash('sha256', $request->getClientIp() ?? 'unknown'))->consume()->isAccepted()) {
            return $this->json([], Response::HTTP_TOO_MANY_REQUESTS, $headers);
        }

        try {
            return $this->json($lookup->suggestions($query), headers: $headers);
        } catch (HttpException|\UnexpectedValueException) {
            return $this->json([], Response::HTTP_SERVICE_UNAVAILABLE, $headers);
        }
    }

    private function checkFrenchAddress(Address $address, \Symfony\Component\Form\FormInterface $form, FrenchAddressLookup $lookup): void
    {
        if (!preg_match(FrenchAddressLookup::POSTAL_CODE, $address->getPostalCode())) {
            $form->get('postalCode')->addError(new FormError('Saisissez un code postal français à cinq chiffres.'));

            return;
        }

        try {
            if (!$lookup->matchesMunicipality($address->getPostalCode(), $address->getCity())) {
                $form->get('city')->addError(new FormError('Cette commune ne correspond pas au code postal renseigné.'));
            }
        } catch (HttpException|\UnexpectedValueException) {
            $form->get('city')->addError(new FormError('La vérification de la commune est momentanément indisponible. Réessayez dans quelques instants.'));
        }
    }
}
