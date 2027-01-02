<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Module\Job\Application\Handler;

use App\Module\Attachment\Domain\Entity\Attachment;
use App\Module\Attachment\Domain\Service\AttachmentServiceInterface;
use App\Module\Contract\Domain\Service\ContractServiceInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Invoice\Domain\Service\InvoiceServiceInterface;
use App\Module\Job\Domain\Enum\JobType;
use App\Module\Job\Domain\Service\JobHandlerInterface;
use App\Module\Pdf\Application\Service\PdfGeneratorInterface;
use App\Module\Vat\Domain\Service\VatInvoiceServiceInterface;
use App\Shared\Domain\Document\PdfFilename;
use GuzzleHttp\Psr7\UploadedFile;
use GuzzleHttp\Psr7\Utils;
use InvalidArgumentException;

use function implode;
use function in_array;
use function strlen;
use function sprintf;

/**
 * Генерация печатной формы и сохранение её вложением к документу.
 *
 * Payload: `{kind: 'invoice'|'act'|'contract'|'vat-invoice', id: int}`.
 * Результат: `{attachmentId, entityType, entityId, fileName}` — файл доступен
 * через обычное вложение (`GET /attachments/{id}`), в отличие от синхронных
 * PDF-эндпоинтов модулей, которые отдают документ только в ответе.
 */
#[\App\Shared\Module\RequiresModule('pdf')]
final readonly class PdfGenerateJobHandler implements JobHandlerInterface
{
    private const KINDS = ['invoice', 'act', 'contract', 'vat-invoice'];

    /** Вложение создаётся воркером, а не пользователем. */
    private const SYSTEM_USER = 'system';

    public function __construct(
        private InvoiceServiceInterface $invoiceService,
        private ContractServiceInterface $contractService,
        private VatInvoiceServiceInterface $vatInvoiceService,
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private PdfGeneratorInterface $pdfGenerator,
        private AttachmentServiceInterface $attachmentService,
    ) {
    }

    public function getType(): JobType
    {
        return JobType::PdfGenerate;
    }

    public function handle(array $payload): array
    {
        $kind = (string) ($payload['kind'] ?? '');
        $id = (int) ($payload['id'] ?? 0);

        if (!in_array($kind, self::KINDS, true)) {
            throw new InvalidArgumentException('Payload key "kind" must be one of: ' . implode(', ', self::KINDS) . '.');
        }

        if ($id < 1) {
            throw new InvalidArgumentException('Payload key "id" is required.');
        }

        [$contents, $fileName, $entityType] = match ($kind) {
            'invoice' => $this->renderInvoice($id, false),
            'act' => $this->renderInvoice($id, true),
            'contract' => $this->renderContract($id),
            default => $this->renderVatInvoice($id),
        };

        $attachment = $this->attachmentService->upload(
            new UploadedFile(
                Utils::streamFor($contents),
                strlen($contents),
                UPLOAD_ERR_OK,
                $fileName,
                'application/pdf',
            ),
            $entityType,
            (string) $id,
            self::SYSTEM_USER,
        );

        return [
            'kind' => $kind,
            'entityType' => $entityType,
            'entityId' => (string) $id,
            'attachmentId' => $attachment->getId(),
            'fileName' => $fileName,
        ];
    }

    /**
     * @return array{0: string, 1: string, 2: string} contents, fileName, entityType
     */
    private function renderInvoice(int $id, bool $act): array
    {
        $invoice = $this->invoiceService->findById($id);

        if ($invoice === null) {
            throw new InvalidArgumentException(sprintf('Invoice with id %d not found.', $id));
        }

        $counterpartyName = $this->counterpartyRepository->findById($invoice->getCounterpartyId())?->getName();

        return [
            $act
                ? $this->pdfGenerator->act($invoice, $counterpartyName)
                : $this->pdfGenerator->invoice($invoice, $counterpartyName),
            PdfFilename::pdf(
                $act ? 'Акт' : 'Счет',
                $invoice->getNumber(),
                $invoice->getIssuedAt(),
                $act ? 'act' : 'invoice',
            )->displayName,
            Attachment::ENTITY_TYPE_INVOICE,
        ];
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function renderContract(int $id): array
    {
        $contract = $this->contractService->findById($id);

        if ($contract === null) {
            throw new InvalidArgumentException(sprintf('Contract with id %d not found.', $id));
        }

        $counterpartyName = $this->counterpartyRepository->findById($contract->getCounterpartyId())?->getName();

        return [
            $this->pdfGenerator->contract($contract, $counterpartyName),
            PdfFilename::pdf('Договор', $contract->getNumber(), $contract->getSignedAt(), 'contract')->displayName,
            Attachment::ENTITY_TYPE_CONTRACT,
        ];
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function renderVatInvoice(int $id): array
    {
        $vatInvoice = $this->vatInvoiceService->findById($id);

        if ($vatInvoice === null) {
            throw new InvalidArgumentException(sprintf('VAT invoice with id %d not found.', $id));
        }

        $counterpartyName = $this->counterpartyRepository->findById($vatInvoice->getCounterpartyId())?->getName();

        return [
            $this->pdfGenerator->vatInvoice($vatInvoice, $counterpartyName),
            PdfFilename::pdf('Счет-фактура', $vatInvoice->getNumber(), $vatInvoice->getIssuedAt(), 'vat_invoice')->displayName,
            Attachment::ENTITY_TYPE_VAT_INVOICE,
        ];
    }
}
