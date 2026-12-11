<?php

namespace App\Finance\Application\Command\UpdateInvoice;

use App\Finance\Application\Dto\InvoiceResponseDto;
use App\Finance\Application\Service\InvoiceAssembler;
use App\Finance\Application\Service\InvoiceLineWriter;
use App\Finance\Application\Service\InvoiceVatValidator;
use App\Finance\Domain\Enum\InvoiceStatus;
use App\Finance\Domain\Exception\InvoiceCannotBeModifiedException;
use App\Finance\Domain\Exception\InvoiceNotFoundException;
use App\Finance\Domain\Repository\FinancialTransactionRepositoryInterface;
use App\Finance\Domain\Repository\InvoiceRepositoryInterface;
use App\Finance\Domain\Validation\InvoicePaymentTerms;
use Symfony\Component\Uid\Uuid;

final class UpdateInvoiceHandler
{
    public function __construct(
        private readonly InvoiceRepositoryInterface $invoiceRepository,
        private readonly FinancialTransactionRepositoryInterface $transactionRepository,
        private readonly InvoiceLineWriter $lineWriter,
        private readonly InvoiceAssembler $assembler,
    ) {
    }

    public function handle(UpdateInvoiceCommand $command): InvoiceResponseDto
    {
        $invoice = $this->invoiceRepository->findById(Uuid::fromString($command->id));
        if (null === $invoice || !$invoice->isEnabled()) {
            throw InvoiceNotFoundException::withId($command->id);
        }

        $changesContent = $command->date !== null
            || $command->clientId !== null
            || $command->updateProject
            || $command->lines !== null
            || $command->vatEnabled !== null
            || $command->vatRate !== null
            || $command->paymentTerms !== null
            || $command->companySeal !== null;
        $payments = $this->transactionRepository->findEnabledPaymentsByInvoiceId($invoice->getId());
        if ($changesContent && \count($payments) > 0) {
            throw InvoiceCannotBeModifiedException::hasPayments();
        }

        $paymentTerms = $command->paymentTerms !== null
            ? InvoicePaymentTerms::normalize($command->paymentTerms)
            : null;
        if ($command->vatEnabled !== null || $command->vatRate !== null) {
            $vatEnabled = $command->vatEnabled ?? $invoice->isVatEnabled();
            $vatRate = $command->vatRate ?? $invoice->getVatRate();
            InvoiceVatValidator::validate($vatEnabled, $vatRate);
            $invoice->setVat($vatEnabled, (float) $vatRate);
        }
        if ($paymentTerms !== null) {
            $invoice->setPaymentTerms($paymentTerms);
        }
        if ($command->companySeal !== null) {
            if (!is_bool($command->companySeal)) {
                throw new \InvalidArgumentException('La pose de la signature et du cachet doit être un booléen.');
            }
            $invoice->setCompanySeal($command->companySeal);
        }

        if ($command->date !== null) {
            $invoice->setDate(new \DateTimeImmutable($command->date));
        }
        if ($command->status !== null) {
            $invoice->setStatus(InvoiceStatus::from($command->status));
        }
        if ($command->clientId !== null) {
            $invoice->setClientId(Uuid::fromString($command->clientId));
        }
        if ($command->updateProject) {
            $projectId = $command->projectId !== null && $command->projectId !== ''
                ? Uuid::fromString($command->projectId)
                : null;
            $projectLabel = $command->projectLabel !== null ? trim($command->projectLabel) : null;
            if ($projectLabel === '') {
                $projectLabel = null;
            }
            $invoice->setProjectId($projectId);
            $invoice->setProjectLabel($projectId ? null : $projectLabel);
        }

        $this->invoiceRepository->save($invoice);

        if ($command->lines !== null) {
            $this->lineWriter->replaceLines($invoice, $command->lines);
        }

        return $this->assembler->toDto($invoice);
    }
}
