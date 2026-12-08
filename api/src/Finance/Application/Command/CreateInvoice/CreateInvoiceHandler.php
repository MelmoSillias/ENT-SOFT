<?php

namespace App\Finance\Application\Command\CreateInvoice;

use App\Finance\Application\Dto\InvoiceResponseDto;
use App\Finance\Application\Service\InvoiceAssembler;
use App\Finance\Application\Service\InvoiceLineWriter;
use App\Finance\Application\Service\InvoiceNumberGenerator;
use App\Finance\Application\Service\InvoiceVatValidator;
use App\Finance\Domain\Entity\Invoice;
use App\Finance\Domain\Enum\InvoiceStatus;
use App\Finance\Domain\Repository\InvoiceRepositoryInterface;
use App\Finance\Domain\Validation\InvoicePaymentTerms;
use Symfony\Component\Uid\Uuid;

final class CreateInvoiceHandler
{
    public function __construct(
        private readonly InvoiceRepositoryInterface $invoiceRepository,
        private readonly InvoiceNumberGenerator $numberGenerator,
        private readonly InvoiceLineWriter $lineWriter,
        private readonly InvoiceAssembler $assembler,
    ) {
    }

    public function handle(CreateInvoiceCommand $command): InvoiceResponseDto
    {
        InvoiceVatValidator::validate($command->vatEnabled, $command->vatRate);
        $paymentTerms = InvoicePaymentTerms::normalize($command->paymentTerms);
        $date = new \DateTimeImmutable($command->date);
        $numbers = $this->numberGenerator->generate($date);
        $projectLabel = $command->projectLabel !== null ? trim($command->projectLabel) : null;
        if ($projectLabel === '') {
            $projectLabel = null;
        }
        $invoice = new Invoice(
            number: $numbers['sequential'],
            numberMonthly: $numbers['monthly'],
            date: $date,
            amount: 0,
            clientId: Uuid::fromString($command->clientId),
            status: InvoiceStatus::from($command->status),
            projectId: $command->projectId ? Uuid::fromString($command->projectId) : null,
            projectLabel: $command->projectId ? null : $projectLabel,
        );
        $invoice->setVat($command->vatEnabled, (float) $command->vatRate);
        $invoice->setPaymentTerms($paymentTerms);
        $invoice->setCompanySeal(self::companySeal($command->companySeal));
        $this->invoiceRepository->save($invoice);
        $this->lineWriter->replaceLines($invoice, $command->lines);

        return $this->assembler->toDto($invoice);
    }

    private static function companySeal(mixed $value): bool
    {
        if (!is_bool($value)) {
            throw new \InvalidArgumentException('La pose de la signature et du cachet doit être un booléen.');
        }

        return $value;
    }
}
