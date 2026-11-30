<?php

namespace App\Service;

use App\Entity\{Intervention, Invoice, ServiceOrder};
use App\Enum\{InterventionStatus, InvoiceStatus, OrderStatus};
use Doctrine\ORM\EntityManagerInterface;

final class InvoiceIssuer
{
    public function __construct(
        private readonly OrderWorkflow $workflow,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function issue(ServiceOrder $order): Invoice
    {
        return $this->workflow->withOrder($order, function (ServiceOrder $order): Invoice {
            WorkflowRules::require($order->getStatus() === OrderStatus::COMPLETED, 'La commande doit être terminée avant de la facturer.');
            $existing = $this->entityManager->getRepository(Invoice::class)->findOneBy(['serviceOrder' => $order]);
            if ($existing) {
                return $existing;
            }

            $lines = [];
            foreach ($this->workflow->interventions($order) as $intervention) {
                if ($intervention->getStatus() === InterventionStatus::COMPLETED) {
                    $lines[] = [
                        'reference' => $intervention->getReference(),
                        'description' => $intervention->getDescription(),
                        'price' => $intervention->getPrice(),
                    ];
                }
            }
            WorkflowRules::require($lines !== [], 'Aucune intervention réalisée à facturer.');
            $customer = $order->getCustomer();
            $address = $order->getAddress();
            $now = new \DateTimeImmutable();
            $invoice = (new Invoice())
                ->setReference(Reference::generate('FAC'))
                ->setServiceOrder($order)
                ->setStatus(InvoiceStatus::ISSUED)
                ->setIssuedAt($now)
                ->setDueAt($now->modify('+30 days'))
                ->setTotalAmount(self::total(array_column($lines, 'price')))
                ->setDetails([
                    'customer' => $customer->getCompanyName() ?: $customer->getFirstName().' '.$customer->getLastName(),
                    'address' => implode(', ', array_filter([$address->getStreet(), $address->getAddressComplement(),
                        $address->getPostalCode().' '.$address->getCity(), $address->getCountry()])),
                    'lines' => $lines,
                ]);
            $this->entityManager->persist($invoice);

            return $invoice;
        });
    }

    /** @param iterable<string|null> $prices */
    public static function total(iterable $prices): string
    {
        $totalCents = 0;
        foreach ($prices as $price) {
            WorkflowRules::require($price !== null && preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $price) === 1,
                'Renseignez le prix de chaque intervention réalisée.');
            [$whole, $fraction] = array_pad(explode('.', $price), 2, '');
            $totalCents += (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
            WorkflowRules::require($totalCents <= 999999999999, 'Le total dépasse la capacité de la colonne de facturation.');
        }

        return sprintf('%d.%02d', intdiv($totalCents, 100), $totalCents % 100);
    }
}
