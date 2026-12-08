<?php

namespace App\Finance\Domain\Entity;

use App\Finance\Domain\Enum\InvoiceStatus;
use App\Finance\Domain\Validation\InvoicePaymentTerms;
use App\Finance\Infrastructure\Persistence\Doctrine\DoctrineInvoiceRepository;
use App\SharedKernel\Domain\Trait\SoftDeletableTrait;
use App\SharedKernel\Domain\Trait\TimestampableTrait;
use App\SharedKernel\Domain\Trait\UuidEntityTrait;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: DoctrineInvoiceRepository::class)]
#[ORM\Table(name: 'invoices')]
#[ORM\UniqueConstraint(name: 'uniq_invoice_number', fields: ['number'])]
#[ORM\UniqueConstraint(name: 'uniq_invoice_number_monthly', fields: ['numberMonthly'])]
class Invoice
{
    use UuidEntityTrait;
    use TimestampableTrait;
    use SoftDeletableTrait;

    #[ORM\Column(length: 50)]
    private string $number;

    #[ORM\Column(name: 'number_monthly', length: 50)]
    private string $numberMonthly;

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $date;

    #[ORM\Column(type: 'float')]
    private float $amount;

    #[ORM\Column(type: 'float', nullable: true)]
    private ?float $subtotal = null;

    #[ORM\Column(name: 'vat_enabled', options: ['default' => false])]
    private bool $vatEnabled = false;

    #[ORM\Column(name: 'vat_rate', type: 'float', options: ['default' => 18])]
    private float $vatRate = 18.0;

    #[ORM\Column(enumType: InvoiceStatus::class)]
    private InvoiceStatus $status;

    #[ORM\Column(type: 'uuid')]
    private Uuid $clientId;

    #[ORM\Column(type: 'uuid', nullable: true)]
    private ?Uuid $projectId;

    #[ORM\Column(name: 'project_label', length: 255, nullable: true)]
    private ?string $projectLabel;

    /** @var list<string>|null */
    #[ORM\Column(name: 'payment_terms', type: 'json', nullable: true)]
    private ?array $paymentTerms = [];

    #[ORM\Column(name: 'company_seal', options: ['default' => false])]
    private bool $companySeal = false;

    public function __construct(
        string $number,
        string $numberMonthly,
        \DateTimeImmutable $date,
        float $amount,
        Uuid $clientId,
        InvoiceStatus $status = InvoiceStatus::DRAFT,
        ?Uuid $projectId = null,
        ?string $projectLabel = null,
    ) {
        $this->initializeUuid();
        $this->initializeTimestamps();
        $this->number = $number;
        $this->numberMonthly = $numberMonthly;
        $this->date = $date;
        $this->amount = $amount;
        $this->clientId = $clientId;
        $this->status = $status;
        $this->projectId = $projectId;
        $this->projectLabel = $projectLabel;
    }

    /** @return list<string> */
    public function getPaymentTerms(): array { return $this->paymentTerms ?? []; }

    public function setPaymentTerms(mixed $paymentTerms): void
    {
        $this->paymentTerms = InvoicePaymentTerms::normalize($paymentTerms);
        $this->touch();
    }

    public function hasCompanySeal(): bool
    {
        return $this->companySeal;
    }

    public function setCompanySeal(bool $companySeal): void
    {
        $this->companySeal = $companySeal;
        $this->touch();
    }

    public function getNumber(): string { return $this->number; }
    public function getNumberMonthly(): string { return $this->numberMonthly; }
    public function getDate(): \DateTimeImmutable { return $this->date; }
    public function getAmount(): float { return $this->amount; }
    public function getSubtotal(): float { return $this->subtotal ?? $this->amount; }
    public function isVatEnabled(): bool { return $this->vatEnabled; }
    public function getVatRate(): float { return $this->vatRate; }
    public function getVatAmount(): float
    {
        return $this->vatEnabled ? round($this->getSubtotal() * $this->vatRate / 100, 2) : 0.0;
    }

    public function setSubtotal(float $subtotal): void
    {
        $this->subtotal = $subtotal;
        $this->amount = $subtotal + $this->getVatAmount();
        $this->touch();
    }

    public function setVat(bool $enabled, float $rate): void
    {
        if (!is_finite($rate) || $rate < 0 || $rate > 100) {
            throw new \InvalidArgumentException('vatRate doit être un nombre compris entre 0 et 100.');
        }
        $subtotal = $this->getSubtotal();
        $this->vatEnabled = $enabled;
        $this->vatRate = $rate;
        $this->setSubtotal($subtotal);
    }
    public function getStatus(): InvoiceStatus { return $this->status; }
    public function getClientId(): Uuid { return $this->clientId; }
    public function getProjectId(): ?Uuid { return $this->projectId; }
    public function getProjectLabel(): ?string { return $this->projectLabel; }

    public function setDate(\DateTimeImmutable $date): void { $this->date = $date; $this->touch(); }
    public function setAmount(float $amount): void { $this->amount = $amount; $this->touch(); }
    public function setStatus(InvoiceStatus $status): void { $this->status = $status; $this->touch(); }
    public function setClientId(Uuid $clientId): void { $this->clientId = $clientId; $this->touch(); }
    public function setProjectId(?Uuid $projectId): void { $this->projectId = $projectId; $this->touch(); }
    public function setProjectLabel(?string $projectLabel): void { $this->projectLabel = $projectLabel; $this->touch(); }
}
