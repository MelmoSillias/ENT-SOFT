<?php

namespace App\Finance\Application\Command\CreateInvoice;

final readonly class CreateInvoiceCommand
{
    /** @param list<array<string, mixed>> $lines */
    public function __construct(
        public string $date,
        public string $clientId,
        public string $status = 'draft',
        public ?string $projectId = null,
        public ?string $projectLabel = null,
        public array $lines = [],
        public mixed $vatEnabled = false,
        public mixed $vatRate = 18,
        public mixed $paymentTerms = [],
        public mixed $companySeal = false,
    ) {
    }
}
