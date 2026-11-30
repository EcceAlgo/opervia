<?php

namespace App\Controller;

use App\Entity\{Invoice, ServiceOrder};
use App\Security\WorkVoter;
use App\Service\InvoiceIssuer;
use Dompdf\{Dompdf, Options};
use Symfony\Component\HttpFoundation\{HeaderUtils, Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/manager', name: 'manager_')]
#[IsGranted('ROLE_MANAGER')]
#[IsGranted(WorkVoter::ACCESS)]
final class InvoiceController extends WorkController
{
    #[Route('/commandes/{id<\d+>}/facturer', name: 'invoice_issue', methods: ['POST'])]
    public function issue(Request $request, ServiceOrder $order, InvoiceIssuer $issuer): Response
    {
        return $this->action($request, 'invoice_issue_'.$order->getId(), static fn () => $issuer->issue($order),
            'manager_order', ['id' => $order->getId()], 'Facture disponible.');
    }

    #[Route('/factures/{id<\d+>}', name: 'invoice', methods: ['GET'])]
    public function show(Invoice $invoice): Response
    {
        return $this->render('work/invoice.html.twig', ['invoice' => $invoice]);
    }

    #[Route('/factures/{id<\d+>}/pdf', name: 'invoice_pdf', methods: ['GET'])]
    public function pdf(Invoice $invoice): Response
    {
        $options = new Options();
        $options->setIsRemoteEnabled(false)->setIsPhpEnabled(false)->setIsJavascriptEnabled(false);
        $pdf = new Dompdf($options);
        $pdf->setPaper('A4');
        $pdf->loadHtml($this->renderView('work/invoice_pdf.html.twig', ['invoice' => $invoice]), 'UTF-8');
        $pdf->render();

        return new Response($pdf->output(), Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', 'facture-'.$invoice->getId().'.pdf'),
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
