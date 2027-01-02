<?php

declare(strict_types=1);

namespace App\Module\DocumentFlow\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyRequisiteServiceInterface;
use App\Module\DocumentFlow\Domain\Entity\Document;
use App\Module\DocumentFlow\Domain\Enum\DocumentKind;
use App\Module\DocumentFlow\Domain\Enum\DocumentStatus;
use App\Module\DocumentFlow\Domain\Exception\DocumentConflictException;
use App\Module\DocumentFlow\Domain\Exception\DocumentNotFoundException;
use App\Module\DocumentFlow\Domain\Exception\DocumentValidationException;
use App\Module\DocumentFlow\Domain\Repository\DocumentRepositoryInterface;
use App\Module\DocumentFlow\Domain\Service\DocumentAttachmentGuardInterface;
use App\Module\DocumentFlow\Domain\Service\DocumentServiceInterface;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\LegalEntity\Domain\Service\LegalEntityRequisiteServiceInterface;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Event\BusinessEvent;
use App\Shared\Event\DocumentEvent;
use DateTimeImmutable;
use Psr\EventDispatcher\EventDispatcherInterface;

use function array_key_exists;
use function in_array;
use function is_array;
use function is_int;
use function is_string;
use function preg_match;
use function strtoupper;
use function trim;

final readonly class DocumentService implements DocumentServiceInterface
{
    private const EXTRA_FIELDS = [
        'basis',
        'paymentPurpose',
        'transport',
        'cargo',
        'comment',
        'template_id',
        'template_name',
    ];
    private const SIGNATURE_FIELDS = ['name', 'position', 'signedAt'];

    public function __construct(
        private DocumentRepositoryInterface $documents,
        private DocumentNumberGenerator $numbers,
        private DocumentCompletenessChecker $completeness,
        private DocumentAttachmentGuardInterface $attachments,
        private AuditServiceInterface $audit,
        private EventDispatcherInterface $events,
        private InvoiceRepositoryInterface $invoices,
        private TransactionRepositoryInterface $transactions,
        private WalletRepositoryInterface $walletRepository,
        private readonly ?LegalEntityRequisiteServiceInterface $requisites = null,
        private readonly ?CounterpartyRequisiteServiceInterface $counterpartyRequisites = null,
    ) {
    }

    public function create(array $data, ?int $actorId = null): Document
    {
        $kind = $this->kind($data['kind'] ?? null);
        $invoiceId = $this->nullableInt($data['invoice_id'] ?? null);
        $linkedInvoiceId = $invoiceId;
        if ($linkedInvoiceId === null && ($data['source_entity_type'] ?? null) === 'invoice') {
            $linkedInvoiceId = $this->nullableInt($data['source_entity_id'] ?? null);
        }
        $issuedAt = array_key_exists('issued_at', $data) && $data['issued_at'] !== null
            ? $this->date($data['issued_at'])
            : $this->defaultIssuedAt($linkedInvoiceId);
        $number = trim((string) ($data['number'] ?? ''));
        $skipNumbering = ($data['skip_numbering'] ?? false) === true;
        if ($number === '' && !$skipNumbering) {
            $number = $this->numbers->generate($kind, $issuedAt);
        }
        $counterpartyId = $this->nullableInt($data['counterparty_id'] ?? null);
        if ($number !== '' && $this->documents->existsNumber($kind->value, $number, $counterpartyId)) {
            throw DocumentConflictException::duplicateNumber($number);
        }

        $extra = $this->extra($data['extra'] ?? null, $kind);
        $signatures = $this->signatures($data['signatures'] ?? null);
        $legalEntityId = $this->nullableInt($data['legal_entity_id'] ?? $data['legalEntityId'] ?? null);
        $legalEntityRequisiteId = $this->nullableInt($data['legal_entity_requisite_id'] ?? $data['legalEntityRequisiteId'] ?? null);
        $this->assertRequisite($legalEntityId, $legalEntityRequisiteId);
        $counterpartyRequisiteId = $this->nullableInt($data['counterparty_requisite_id'] ?? $data['counterpartyRequisiteId'] ?? null);
        $this->assertCounterpartyRequisite($counterpartyId, $counterpartyRequisiteId);

        $document = new Document(
            $number,
            $kind,
            $issuedAt,
            $counterpartyId,
            $this->nullableInt($data['contract_id'] ?? null),
            $invoiceId,
            $this->nullableInt($data['project_id'] ?? null),
            $legalEntityId,
            $this->nullableInt($data['amount'] ?? null),
            strtoupper((string) ($data['currency'] ?? 'RUB')),
            $this->nullableString($data['title'] ?? null),
            $this->nullableString($data['description'] ?? null),
            $extra,
            $signatures,
            $this->nullableString($data['source_entity_type'] ?? null),
            $this->nullableInt($data['source_entity_id'] ?? null),
            $actorId,
            $this->status($data['status'] ?? DocumentStatus::Draft->value),
            $legalEntityRequisiteId,
            $counterpartyRequisiteId,
        );
        $this->documents->save($document);
        $this->audit(AuditAction::Create, $document, $actorId);
        $this->auditDealSource($document, $actorId);

        return $document;
    }

    public function update(int $id, array $data, ?int $actorId = null): Document
    {
        $document = $this->find($id);

        if (array_key_exists('kind', $data) && $data['kind'] !== null) {
            $document->changeKind($this->kind($data['kind']));
            if ($document->getNumber() !== '') {
                $document->changeNumber($this->numbers->generate($document->getKind(), $document->getIssuedAt()));
            }
        }
        if (array_key_exists('number', $data) && is_string($data['number']) && trim($data['number']) !== '') {
            $number = trim($data['number']);
            $counterpartyId = array_key_exists('counterparty_id', $data)
                ? $this->nullableInt($data['counterparty_id'])
                : $document->getCounterpartyId();
            if ($this->documents->existsNumber($document->getKind()->value, $number, $counterpartyId, $id)) {
                throw DocumentConflictException::duplicateNumber($number);
            }
            $document->changeNumber($number);
        }
        if (array_key_exists('issued_at', $data)) {
            $document->changeIssuedAt($this->date($data['issued_at']));
        }
        if (array_key_exists('counterparty_id', $data) || array_key_exists('counterpartyId', $data)) {
            $newCounterpartyId = $this->nullableInt($data['counterparty_id'] ?? $data['counterpartyId'] ?? null);
            $counterpartyChanged = $newCounterpartyId !== $document->getCounterpartyId();
            $document->changeCounterpartyId($newCounterpartyId);
            if ($counterpartyChanged
                && !array_key_exists('counterparty_requisite_id', $data)
                && !array_key_exists('counterpartyRequisiteId', $data)
            ) {
                $document->changeCounterpartyRequisiteId(null);
            }
        }
        if (array_key_exists('contract_id', $data)) {
            $document->changeContractId($this->nullableInt($data['contract_id']));
        }
        if (array_key_exists('invoice_id', $data)) {
            $document->changeInvoiceId($this->nullableInt($data['invoice_id']));
        }
        if (array_key_exists('project_id', $data)) {
            $document->changeProjectId($this->nullableInt($data['project_id']));
        }
        if (array_key_exists('legal_entity_id', $data) || array_key_exists('legalEntityId', $data)) {
            $document->changeLegalEntityId($this->nullableInt($data['legal_entity_id'] ?? $data['legalEntityId'] ?? null));
            if (!array_key_exists('legal_entity_requisite_id', $data) && !array_key_exists('legalEntityRequisiteId', $data)) {
                $document->changeLegalEntityRequisiteId(null);
            }
        }
        if (array_key_exists('legal_entity_requisite_id', $data) || array_key_exists('legalEntityRequisiteId', $data)) {
            $requisiteId = $this->nullableInt($data['legal_entity_requisite_id'] ?? $data['legalEntityRequisiteId'] ?? null);
            $this->assertRequisite($document->getLegalEntityId(), $requisiteId);
            $document->changeLegalEntityRequisiteId($requisiteId);
        }
        if (array_key_exists('counterparty_requisite_id', $data) || array_key_exists('counterpartyRequisiteId', $data)) {
            $counterpartyRequisiteId = $this->nullableInt($data['counterparty_requisite_id'] ?? $data['counterpartyRequisiteId'] ?? null);
            $this->assertCounterpartyRequisite($document->getCounterpartyId(), $counterpartyRequisiteId);
            $document->changeCounterpartyRequisiteId($counterpartyRequisiteId);
        }
        if (array_key_exists('amount', $data)) {
            $document->changeAmount($this->nullableInt($data['amount']));
        }
        if (array_key_exists('currency', $data)) {
            $document->changeCurrency(strtoupper((string) $data['currency']));
        }
        if (array_key_exists('title', $data)) {
            $document->changeTitle($this->nullableString($data['title']));
        }
        if (array_key_exists('description', $data)) {
            $document->changeDescription($this->nullableString($data['description']));
        }
        if (array_key_exists('extra', $data)) {
            $document->changeExtra($this->extra($data['extra'], $document->getKind()));
        }
        if (array_key_exists('signatures', $data)) {
            $document->changeSignatures($this->signatures($data['signatures']));
        }
        if (array_key_exists('status', $data)) {
            $document->changeStatus($this->status($data['status']));
        }
        if (array_key_exists('archive_reason', $data)) {
            $document->archive((string) $data['archive_reason']);
        }
        $document->touch();
        $this->documents->save($document);
        $this->audit(AuditAction::Update, $document, $actorId);

        return $document;
    }

    public function archive(int $id, string $reason, ?int $actorId = null): Document
    {
        $document = $this->find($id);
        if ($document->getStatus() === DocumentStatus::Archived) {
            throw DocumentConflictException::alreadyArchived($id);
        }
        $document->archive($reason);
        $this->documents->save($document);
        $this->audit(AuditAction::Update, $document, $actorId, 'archive');

        return $document;
    }

    public function unarchive(int $id, ?int $actorId = null): Document
    {
        $document = $this->find($id);
        if ($document->getStatus() !== DocumentStatus::Archived) {
            throw DocumentConflictException::notArchived($id);
        }
        $document->unarchive();
        $this->documents->save($document);
        $this->audit(AuditAction::Update, $document, $actorId, 'unarchive');

        return $document;
    }

    public function restore(int $id, ?int $actorId = null): Document
    {
        $document = $this->documents->findWithDeleted($id) ?? throw DocumentNotFoundException::forId($id);
        $document->restore();
        $document->touch();
        $this->documents->save($document);
        $this->audit(AuditAction::Restore, $document, $actorId);

        return $document;
    }

    public function delete(int $id, ?int $actorId = null): void
    {
        $document = $this->find($id);
        if ($document->isDeleted()) {
            throw DocumentConflictException::alreadyDeleted($id);
        }
        $documentId = $document->getId();
        if ($documentId !== null && $this->attachments->hasAttachments($documentId)) {
            throw DocumentConflictException::hasAttachments($id);
        }
        $this->documents->delete($document);
        $this->audit(AuditAction::Delete, $document, $actorId);
        $this->events->dispatch(new BusinessEvent(DocumentEvent::DELETED, ['documentId' => $id], 'document:' . $id));
    }

    public function checkCompleteness(int $id): array
    {
        return $this->completeness->check($this->find($id));
    }

    public function findBySource(string $sourceEntityType, int $sourceEntityId): array
    {
        return $this->documents->findBySource($sourceEntityType, $sourceEntityId);
    }

    public function bulkCheckCompleteness(array $ids): array
    {
        if (count($ids) > 200) {
            throw DocumentValidationException::tooManyItems(200);
        }
        $result = [];
        foreach ($ids as $id) {
            $document = $this->find($id);
            $result[] = ['id' => $id, 'kind' => $document->getKind()->value] + $this->completeness->check($document);
        }

        return $result;
    }

    public function generateFromSource(string $kind, string $sourceEntityType, int $sourceEntityId, ?int $actorId = null): Document
    {
        $documentKind = $this->kind($kind);
        $data = [
            'kind' => $documentKind->value,
            'source_entity_type' => $sourceEntityType,
            'source_entity_id' => $sourceEntityId,
        ];

        $customNumbering = $this->numbers->isCustomEnabled($documentKind);
        if ($sourceEntityType === 'invoice') {
            $invoice = $this->invoices->findById($sourceEntityId) ?? throw DocumentNotFoundException::forId($sourceEntityId);
            $data += [
                ...($customNumbering || $documentKind === DocumentKind::Invoice ? [] : ['number' => 'DOC-' . $invoice->getNumber()]),
                'issued_at' => $invoice->getIssuedAt()->format('Y-m-d'),
                'counterparty_id' => $invoice->getCounterpartyId(),
                'legal_entity_id' => $invoice->getLegalEntityId(),
                'legal_entity_requisite_id' => $invoice->getLegalEntityRequisiteId(),
                'counterparty_requisite_id' => $invoice->getCounterpartyRequisiteId(),
                'amount' => $invoice->getAmount(),
                'currency' => $invoice->getCurrency(),
                'title' => 'Документ по счёту ' . $invoice->getNumber(),
                'invoice_id' => $invoice->getId(),
            ];
        } elseif ($sourceEntityType === 'transaction') {
            $transaction = $this->transactions->findById($sourceEntityId) ?? throw DocumentNotFoundException::forId($sourceEntityId);
            $data += [
                ...($customNumbering ? [] : ['number' => 'DOC-TX-' . $sourceEntityId]),
                'issued_at' => $transaction->getDate()->format('Y-m-d'),
                'counterparty_id' => $transaction->getCounterpartyId(),
                'amount' => $transaction->getAmount(),
                'currency' => ($this->walletRepository->findById($transaction->getWalletId())?->getCurrency() ?? "RUB"),
                'title' => $transaction->getDescription() ?? 'Документ по операции',
            ];
        } else {
            throw DocumentValidationException::invalidField('source_entity_type');
        }

        $document = $this->create($data, $actorId);
        $this->audit(AuditAction::Create, $document, $actorId, 'generate');

        return $document;
    }

    private function find(int $id): Document
    {
        return $this->documents->findById($id) ?? throw DocumentNotFoundException::forId($id);
    }

    private function kind(mixed $value): DocumentKind
    {
        if (!is_string($value) || DocumentKind::tryFrom($value) === null) {
            throw DocumentValidationException::invalidField('kind');
        }

        return DocumentKind::from($value);
    }

    private function status(mixed $value): DocumentStatus
    {
        if (!is_string($value) || DocumentStatus::tryFrom($value) === null) {
            throw DocumentValidationException::invalidField('status');
        }

        return DocumentStatus::from($value);
    }

    private function defaultIssuedAt(?int $invoiceId): DateTimeImmutable
    {
        if ($invoiceId !== null) {
            $invoice = $this->invoices->findById($invoiceId);
            if ($invoice !== null) {
                return $invoice->getIssuedAt();
            }
        }

        return $this->date('today');
    }

    private function date(mixed $value): DateTimeImmutable
    {
        if ($value instanceof DateTimeImmutable) {
            return $value;
        }
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw DocumentValidationException::invalidField('issued_at');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false) {
            throw DocumentValidationException::invalidField('issued_at');
        }

        return $date;
    }

    private function extra(mixed $value, DocumentKind $kind): ?array
    {
        if ($value === null) {
            return null;
        }
        if (!is_array($value)) {
            throw DocumentValidationException::invalidField('extra');
        }
        if (in_array($kind, [DocumentKind::Upd, DocumentKind::Torg12, DocumentKind::Ttn], true)) {
            foreach (array_keys($value) as $key) {
                if (!in_array($key, self::EXTRA_FIELDS, true)) {
                    throw DocumentValidationException::invalidField('extra.' . $key);
                }
            }
        }

        return $value;
    }

    private function signatures(mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }
        if (!is_array($value)) {
            throw DocumentValidationException::invalidField('signatures');
        }
        foreach ($value as $signature) {
            if (!is_array($signature)) {
                throw DocumentValidationException::invalidField('signatures');
            }
            foreach (array_keys($signature) as $key) {
                if (!in_array($key, self::SIGNATURE_FIELDS, true)) {
                    throw DocumentValidationException::invalidField('signatures.' . $key);
                }
            }
            if (!isset($signature['name'], $signature['position'], $signature['signedAt'])) {
                throw DocumentValidationException::invalidField('signatures');
            }
        }

        return $value;
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        throw DocumentValidationException::invalidField('integer');
    }

    private function nullableString(mixed $value): ?string
    {
        return $value === null || trim((string) $value) === '' ? null : trim((string) $value);
    }

    private function audit(AuditAction $action, Document $document, ?int $actorId, ?string $event = null): void
    {
        $this->audit->log(
            'document',
            (string) $document->getId(),
            $action,
            $actorId,
            $event === null ? [] : ['event' => $event],
        );
    }

    /**
     * Дублирует факт появления документа в историю сделки-источника.
     *
     * Сам документ уже пишет запись в аудит `document`; для ленты сделки
     * нужен её собственный маркер (`deal.document_attached`), иначе история
     * карточки не покажет прикреплённые и сгенерированные файлы.
     */
    private function auditDealSource(Document $document, ?int $actorId): void
    {
        $sourceId = $document->getSourceEntityId();
        if ($document->getSourceEntityType() !== 'deal' || $sourceId === null) {
            return;
        }

        $extra = $document->getExtra();

        $this->audit->log(
            'deal',
            (string) $sourceId,
            AuditAction::Update,
            $actorId,
            [
                'event' => 'deal.document_attached',
                'documentId' => $document->getId(),
                'documentTitle' => $document->getTitle() ?? $document->getNumber(),
                'documentKind' => $document->getKind()->value,
                'documentSource' => isset($extra['template_id']) ? 'generate' : 'upload',
            ],
        );
    }

    private function assertRequisite(?int $legalEntityId, ?int $requisiteId): void
    {
        if ($requisiteId === null) {
            return;
        }
        if ($legalEntityId === null || $this->requisites?->resolve($legalEntityId, $requisiteId) === null) {
            throw DocumentValidationException::invalidField('legal_entity_requisite_id');
        }
    }

    private function assertCounterpartyRequisite(?int $counterpartyId, ?int $requisiteId): void
    {
        if ($requisiteId === null) {
            return;
        }
        if ($counterpartyId === null || $this->counterpartyRequisites?->resolve($counterpartyId, $requisiteId) === null) {
            throw DocumentValidationException::invalidField('counterparty_requisite_id');
        }
    }
}
