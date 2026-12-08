<?php

namespace App\Finance\Application\Command\UpdateInvoice;

final readonly class UpdateInvoiceCommand
{
    /** @param list<array<string, mixed>>|null $lines */
    public function __construct(
        public string $id,
        public ?string $date = null,
        public ?string $status = null,
        public ?string $clientId = null,
        public ?string $projectId = null,
        public ?string $projectLabel = null,
        public ?array $lines = null,
        public bool $updateProject = false,
        public mixed $vatEnabled = null,
        public mixed $vatRate = null,
        public mixed $paymentTerms = null,
        public mixed $companySeal = null,
    ) {
    }
}
