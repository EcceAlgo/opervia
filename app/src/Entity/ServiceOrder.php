<?php

namespace App\Entity;

use App\Enum\OrderStatus;
use App\Repository\ServiceOrderRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

#[ORM\Entity(repositoryClass: ServiceOrderRepository::class)]
#[UniqueEntity(fields: ['reference'])]
class ServiceOrder
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 50, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 50)]
    private ?string $reference = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank]
    private ?string $description = null;

    #[ORM\Column(enumType: OrderStatus::class)]
    private OrderStatus $status = OrderStatus::PENDING;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $requestedFor = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $manual = false;

    /** @var Collection<int, ServiceType> */
    #[ORM\ManyToMany(targetEntity: ServiceType::class)]
    #[ORM\JoinTable(name: 'service_order_requested_type')]
    private Collection $requestedServiceTypes;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $validatedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    #[ORM\ManyToOne(inversedBy: 'serviceOrders')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Customer $customer = null;

    #[ORM\ManyToOne(inversedBy: 'serviceOrders')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Address $address = null;

    /**
     * @var Collection<int, Intervention>
     */
    #[ORM\OneToMany(targetEntity: Intervention::class, mappedBy: 'serviceOrder')]
    private Collection $interventions;

    #[ORM\OneToOne(mappedBy: 'serviceOrder')]
    private ?Invoice $invoice = null;
    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->interventions = new ArrayCollection();
        $this->requestedServiceTypes = new ArrayCollection();
    }

    public function getRequestedFor(): ?\DateTimeImmutable
    {
        return $this->requestedFor;
    }

    public function isManual(): bool
    {
        return $this->manual;
    }

    public function markAsManual(): static
    {
        $this->manual = true;

        return $this;
    }

    public function setRequestedFor(?\DateTimeImmutable $requestedFor): static
    {
        $this->requestedFor = $requestedFor;

        return $this;
    }

    /** @return Collection<int, ServiceType> */
    public function getRequestedServiceTypes(): Collection
    {
        return $this->requestedServiceTypes;
    }

    /** @param iterable<ServiceType> $serviceTypes */
    public function replaceRequestedServiceTypes(iterable $serviceTypes): void
    {
        foreach ($this->requestedServiceTypes->toArray() as $current) {
            $this->requestedServiceTypes->removeElement($current);
        }

        foreach ($serviceTypes as $serviceType) {
            if (!$this->requestedServiceTypes->contains($serviceType)) {
                $this->requestedServiceTypes->add($serviceType);
            }
        }
    }
    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function setReference(string $reference): static
    {
        $this->reference = strtoupper(trim($reference));

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = trim($description);

        return $this;
    }

    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    public function setStatus(OrderStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getValidatedAt(): ?\DateTimeImmutable
    {
        return $this->validatedAt;
    }

    public function setValidatedAt(?\DateTimeImmutable $validatedAt): static
    {
        $this->validatedAt = $validatedAt;

        return $this;
    }

    public function getCompletedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function setCompletedAt(?\DateTimeImmutable $completedAt): static
    {
        $this->completedAt = $completedAt;

        return $this;
    }

    public function getCustomer(): ?Customer
    {
        return $this->customer;
    }

    public function setCustomer(?Customer $customer): static
    {
        $this->customer = $customer;

        return $this;
    }

    public function getAddress(): ?Address
    {
        return $this->address;
    }

    public function setAddress(?Address $address): static
    {
        $this->address = $address;

        return $this;
    }
    #[Assert\Callback]
    public function validateAddress(
        ExecutionContextInterface $context
    ): void {
        if ($this->customer === null || $this->address === null) {
            return;
        }

        if ($this->address->getCustomer() !== $this->customer) {
            $context
                ->buildViolation(
                    'Cette adresse n’appartient pas au client de la commande.'
                )
                ->atPath('address')
                ->addViolation();
        }
    }

    /**
     * @return Collection<int, Intervention>
     */
    public function getInterventions(): Collection
    {
        return $this->interventions;
    }

    public function addIntervention(Intervention $intervention): static
    {
        if (!$this->interventions->contains($intervention)) {
            $this->interventions->add($intervention);
            $intervention->setServiceOrder($this);
        }

        return $this;
    }

    public function removeIntervention(Intervention $intervention): static
    {
        if ($this->interventions->removeElement($intervention)) {
            // set the owning side to null (unless already changed)
            if ($intervention->getServiceOrder() === $this) {
                $intervention->setServiceOrder(null);
            }
        }

        return $this;
    }

    public function getInvoice(): ?Invoice
    {
        return $this->invoice;
    }

    public function setInvoice(Invoice $invoice): static
    {
        // set the owning side of the relation if necessary
        if ($invoice->getServiceOrder() !== $this) {
            $invoice->setServiceOrder($this);
        }

        $this->invoice = $invoice;

        return $this;
    }
}
