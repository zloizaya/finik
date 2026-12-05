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

namespace App\Module\CrmAutomation\Infrastructure\Service;

use App\Module\Attachment\Domain\Service\AttachmentServiceInterface;
use App\Module\Attachment\Domain\Entity\Attachment;
use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Contract\Domain\Entity\Contract;
use App\Module\Contract\Domain\Enum\ContractStatus;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Contract\Domain\Service\ContractServiceInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyServiceInterface;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Module\CrmAutomation\Domain\Service\CrmAutomationEntityGatewayInterface;
use App\Module\Deal\Application\Service\DealActivityServiceInterface;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\Service\DealCustomFieldServiceInterface;
use App\Module\Deal\Domain\Service\DealServiceInterface;
use App\Module\DocumentFlow\Domain\Entity\Document;
use App\Module\DocumentFlow\Domain\Service\DocumentServiceInterface;
use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Invoice\Domain\Service\InvoiceServiceInterface;
use App\Module\Notification\Domain\Entity\Notification;
use App\Module\Notification\Domain\Service\NotificationServiceInterface;
use App\Module\PaymentRequest\Domain\Entity\PaymentRequest;
use App\Module\PaymentRequest\Domain\Service\PaymentRequestServiceInterface;
use App\Module\PaymentSchedule\Domain\Entity\ScheduledPayment;
use App\Module\PaymentSchedule\Domain\Repository\ScheduledPaymentRepositoryInterface;
use App\Module\PaymentSchedule\Domain\Service\ScheduledPaymentServiceInterface;
use App\Module\Pdf\Application\Service\PdfGeneratorInterface;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use App\Module\Bizon365\Domain\Service\Bizon365CounterpartyMetricsInterface;
use App\Module\Bizon365\Domain\Service\Bizon365DealMetricsInterface;
use App\Module\Uis\Domain\Service\UisCallMetricsInterface;
use App\Module\Salebot\Domain\Service\SalebotCounterpartyMetricsInterface;
use App\Module\Task\Domain\Entity\Task;
use App\Module\Task\Domain\Entity\TaskType;
use App\Module\Task\Domain\Repository\TaskTypeRepositoryInterface;
use App\Module\Task\Domain\Service\TaskServiceInterface;
use App\Shared\CustomField\Domain\Enum\CustomFieldEntityType;
use App\Shared\CustomField\Domain\Service\CustomFieldServiceInterface;
use DateTimeImmutable;
use GuzzleHttp\Psr7\Utils;
use HttpSoft\Message\UploadedFile;
use InvalidArgumentException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

use const UPLOAD_ERR_OK;

/**
 * Реализация порта к сущностям на существующих сервисах модулей.
 *
 * Здесь сосредоточены все импорты чужих Domain-сущностей и Application-
 * сервисов; Domain/Application модуля CrmAutomation видят только массивы
 * снимков и контракт `CrmAutomationEntityGatewayInterface`.
 */
final readonly class CrmAutomationEntityGateway implements CrmAutomationEntityGatewayInterface
{
    public function __construct(
        private DealServiceInterface $deals,
        private DealCustomFieldServiceInterface $dealCustomFields,
        private CustomFieldServiceInterface $customFields,
        private DealRepositoryInterface $dealRepository,
        private InvoiceServiceInterface $invoices,
        private InvoiceRepositoryInterface $invoiceRepository,
        private ContractServiceInterface $contracts,
        private ContractRepositoryInterface $contractRepository,
        private CounterpartyServiceInterface $counterparties,
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private ScheduledPaymentServiceInterface $scheduledPayments,
        private ScheduledPaymentRepositoryInterface $scheduledPaymentRepository,
        private DealActivityServiceInterface $dealActivity,
        private TaskServiceInterface $tasks,
        private TaskTypeRepositoryInterface $taskTypes,
        private PaymentRequestServiceInterface $paymentRequests,
        private DocumentServiceInterface $documents,
        private NotificationServiceInterface $notifications,
        private AttachmentServiceInterface $attachments,
        private PdfGeneratorInterface $pdf,
        private MailerInterface $mailer,
        private UserRepositoryInterface $users,
        private RbacServiceInterface $rbac,
        private SalebotCounterpartyMetricsInterface $salebotMetrics,
        private Bizon365CounterpartyMetricsInterface $bizon365CounterpartyMetrics,
        private Bizon365DealMetricsInterface $bizon365DealMetrics,
        private UisCallMetricsInterface $uisMetrics,
    ) {}

    public function snapshot(CrmAutomationEntity $entity, int $id): ?array
    {
        return match ($entity) {
            CrmAutomationEntity::Deal => ($deal = $this->dealRepository->findById($id)) === null
                ? null
                : $this->dealSnapshot($deal),
            CrmAutomationEntity::Invoice => ($invoice = $this->invoiceRepository->findById($id)) === null
                ? null
                : $this->invoiceSnapshot($invoice),
            CrmAutomationEntity::Contract => ($contract = $this->contractRepository->findById($id)) === null
                ? null
                : $this->contractSnapshot($contract),
            CrmAutomationEntity::Counterparty => ($counterparty = $this->counterpartyRepository->findById($id)) === null
                ? null
                : $this->counterpartySnapshot($counterparty),
            CrmAutomationEntity::ScheduledPayment => ($payment = $this->scheduledPaymentRepository->findById($id)) === null
                ? null
                : $this->scheduledPaymentSnapshot($payment),
        };
    }

    public function all(CrmAutomationEntity $entity, ?int $legalEntityId = null): array
    {
        $items = [];

        switch ($entity) {
            case CrmAutomationEntity::Deal:
                $filter = $legalEntityId === null ? [] : ['legalEntityId' => $legalEntityId];
                /** @var list<Deal> $deals */
                $deals = [];
                /** @var list<int> $dealIds */
                $dealIds = [];
                foreach ($this->dealRepository->findAll($filter) as $deal) {
                    $id = $deal->getId();
                    if ($id !== null) {
                        $deals[] = $deal;
                        $dealIds[] = $id;
                    }
                }

                $customValues = $this->dealCustomFields->valuesForDeals($dealIds);
                foreach ($deals as $deal) {
                    $id = (int) $deal->getId();
                    $items[] = [
                        'id' => $id,
                        'legalEntityId' => $deal->getLegalEntityId(),
                        'snapshot' => $this->dealSnapshot($deal, $customValues[$id] ?? []),
                    ];
                }

                break;

            case CrmAutomationEntity::Invoice:
                foreach ($this->invoiceRepository->findAll() as $invoice) {
                    if ($legalEntityId !== null && $invoice->getLegalEntityId() !== $legalEntityId) {
                        continue;
                    }
                    $id = $invoice->getId();
                    if ($id !== null) {
                        $items[] = [
                            'id' => $id,
                            'legalEntityId' => $invoice->getLegalEntityId(),
                            'snapshot' => $this->invoiceSnapshot($invoice),
                        ];
                    }
                }

                break;

            case CrmAutomationEntity::Contract:
                foreach ($this->contractRepository->findAll() as $contract) {
                    if ($legalEntityId !== null && $contract->getLegalEntityId() !== $legalEntityId) {
                        continue;
                    }
                    $id = $contract->getId();
                    if ($id !== null) {
                        $items[] = [
                            'id' => $id,
                            'legalEntityId' => $contract->getLegalEntityId(),
                            'snapshot' => $this->contractSnapshot($contract),
                        ];
                    }
                }

                break;

            case CrmAutomationEntity::Counterparty:
                /** @var list<Counterparty> $counterparties */
                $counterparties = [];
                /** @var list<int> $counterpartyIds */
                $counterpartyIds = [];
                foreach ($this->counterpartyRepository->findAllActive() as $counterparty) {
                    if ($legalEntityId !== null && $counterparty->getLegalEntityId() !== $legalEntityId) {
                        continue;
                    }
                    $id = $counterparty->getId();
                    if ($id !== null) {
                        $counterparties[] = $counterparty;
                        $counterpartyIds[] = $id;
                    }
                }

                $customValues = $this->customFields->valuesForEntities(
                    CustomFieldEntityType::Counterparty,
                    $counterpartyIds,
                );
                foreach ($counterparties as $counterparty) {
                    $id = (int) $counterparty->getId();
                    $items[] = [
                        'id' => $id,
                        'legalEntityId' => $counterparty->getLegalEntityId(),
                        'snapshot' => $this->counterpartySnapshot($counterparty, $customValues[$id] ?? []),
                    ];
                }

                break;

            case CrmAutomationEntity::ScheduledPayment:
                foreach ($this->scheduledPaymentRepository->findAll() as $payment) {
                    if ($legalEntityId !== null) {
                        $counterpartyId = $payment->getCounterpartyId();
                        $counterparty = $counterpartyId === null
                            ? null
                            : $this->counterpartyRepository->findById($counterpartyId);
                        if ($counterparty === null || $counterparty->getLegalEntityId() !== $legalEntityId) {
                            continue;
                        }
                    }
                    $id = $payment->getId();
                    if ($id !== null) {
                        $items[] = [
                            'id' => $id,
                            'legalEntityId' => null,
                            'snapshot' => $this->scheduledPaymentSnapshot($payment),
                        ];
                    }
                }

                break;
        }

        return $items;
    }

    public function updateField(
        CrmAutomationEntity $entity,
        int $id,
        string $field,
        mixed $value,
        ?int $actorId = null,
    ): array {
        if (str_starts_with($field, 'custom.')) {
            $code = substr($field, strlen('custom.'));

            if ($entity === CrmAutomationEntity::Deal) {
                return $this->dealSnapshot($this->deals->setCustomField($id, $code, $value, $actorId));
            }
            if ($entity === CrmAutomationEntity::Counterparty) {
                return $this->counterpartySnapshot(
                    $this->counterparties->setCustomField($id, $code, $value, $actorId),
                );
            }

            throw new InvalidArgumentException('Custom fields are writable only for deals and counterparties.');
        }

        return match ($entity) {
            CrmAutomationEntity::Deal => $this->updateDeal($id, $field, $value, $actorId),
            CrmAutomationEntity::Invoice => $this->updateInvoice($id, $field, $value, $actorId),
            CrmAutomationEntity::Contract => $this->updateContract($id, $field, $value, $actorId),
            CrmAutomationEntity::Counterparty => $this->updateCounterparty($id, [$field => $value]),
            CrmAutomationEntity::ScheduledPayment => $this->updateScheduledPayment($id, $field, $value),
        };
    }

    public function changeDealStage(int $dealId, int $stageId, ?int $pipelineId, ?int $actorId = null): array
    {
        $deal = $pipelineId === null
            ? $this->deals->moveToStage($dealId, $stageId, 'crm_automation', $actorId)
            : $this->deals->moveToPipeline($dealId, $pipelineId, $stageId, $actorId);

        return $this->dealSnapshot($deal);
    }

    public function assignResponsible(
        CrmAutomationEntity $entity,
        int $id,
        ?int $userId,
        ?int $actorId = null,
    ): array {
        return match ($entity) {
            CrmAutomationEntity::Deal => $this->dealSnapshot(
                $this->deals->update($id, ['responsibleId' => $userId], $actorId),
            ),
            CrmAutomationEntity::Counterparty => $this->counterpartySnapshot(
                $this->counterparties->update($id, ['responsibleUserId' => $userId]),
            ),
            default => throw new InvalidArgumentException('Responsible assignment is not supported for this entity.'),
        };
    }

    public function addComment(
        CrmAutomationEntity $entity,
        int $id,
        string $text,
        ?int $actorId = null,
    ): array {
        if ($entity !== CrmAutomationEntity::Deal) {
            throw new InvalidArgumentException('Comments are supported only for deals.');
        }

        $comment = $this->dealActivity->addComment($id, $text, $actorId);

        return ['id' => $comment->getId(), 'dealId' => $comment->getDealId()];
    }

    public function updateCounterparty(int $id, array $fields, ?int $actorId = null): array
    {
        $normalized = [];
        foreach ($fields as $field => $value) {
            if (is_string($field)) {
                $normalized[$field] = $value;
            }
        }

        return $this->counterpartySnapshot($this->counterparties->update($id, $normalized));
    }

    public function createTask(array $data, ?int $actorId = null): array
    {
        $typeId = $data['type_id'] ?? $data['typeId'] ?? null;
        if ($typeId !== null) {
            $type = $this->taskTypes->findById((int) $typeId);
            if (!$type instanceof TaskType || !$type->isActive()) {
                throw new InvalidArgumentException('Task type must exist and be active.');
            }
        }

        $task = $this->tasks->create($data, $actorId);

        return $this->taskSnapshot($task);
    }

    public function createInvoice(array $data, ?int $actorId = null): array
    {
        $invoice = $this->invoices->create(
            number: (string) $data['number'],
            counterpartyId: isset($data['counterpartyId']) ? (int) $data['counterpartyId'] : null,
            kind: (string) $data['kind'],
            issuedAt: $data['issuedAt'] instanceof DateTimeImmutable
                ? $data['issuedAt']
                : new DateTimeImmutable((string) ($data['issuedAt'] ?? 'today')),
            amount: (int) $data['amount'],
            dueAt: isset($data['dueAt'])
                ? ($data['dueAt'] instanceof DateTimeImmutable ? $data['dueAt'] : new DateTimeImmutable((string) $data['dueAt']))
                : null,
            contractId: isset($data['contractId']) ? (int) $data['contractId'] : null,
            currency: (string) ($data['currency'] ?? 'RUB'),
            description: isset($data['description']) ? (string) $data['description'] : null,
            projectId: isset($data['projectId']) ? (int) $data['projectId'] : null,
            legalEntityId: isset($data['legalEntityId']) ? (int) $data['legalEntityId'] : null,
            departmentId: isset($data['departmentId']) ? (int) $data['departmentId'] : null,
            dealId: isset($data['dealId']) ? (int) $data['dealId'] : null,
            contactId: isset($data['contactId']) ? (int) $data['contactId'] : null,
        );

        return $this->invoiceSnapshot($invoice);
    }

    public function createPaymentRequest(array $data, ?int $actorId = null): array
    {
        $request = $this->paymentRequests->create(
            amount: (int) $data['amount'],
            currency: (string) ($data['currency'] ?? 'RUB'),
            dueDate: $data['dueDate'] instanceof DateTimeImmutable
                ? $data['dueDate']
                : new DateTimeImmutable((string) ($data['dueDate'] ?? 'today')),
            createdBy: $actorId ?? 1,
            projectId: isset($data['projectId']) ? (int) $data['projectId'] : null,
            budgetId: isset($data['budgetId']) ? (int) $data['budgetId'] : null,
            counterpartyId: isset($data['counterpartyId']) ? (int) $data['counterpartyId'] : null,
            walletId: isset($data['walletId']) ? (int) $data['walletId'] : null,
            categoryId: isset($data['categoryId']) ? (int) $data['categoryId'] : null,
            description: isset($data['description']) ? (string) $data['description'] : null,
        );

        return $this->paymentRequestSnapshot($request);
    }

    public function createScheduledPayment(array $data): array
    {
        $payment = $this->scheduledPayments->create(
            dueDate: $data['dueDate'] instanceof DateTimeImmutable
                ? $data['dueDate']
                : new DateTimeImmutable((string) ($data['dueDate'] ?? 'today')),
            amount: (int) $data['amount'],
            direction: (string) ($data['direction'] ?? 'out'),
            currency: (string) ($data['currency'] ?? 'RUB'),
            counterpartyId: isset($data['counterpartyId']) ? (int) $data['counterpartyId'] : null,
            contractId: isset($data['contractId']) ? (int) $data['contractId'] : null,
            invoiceId: isset($data['invoiceId']) ? (int) $data['invoiceId'] : null,
            walletId: isset($data['walletId']) ? (int) $data['walletId'] : null,
            categoryId: isset($data['categoryId']) ? (int) $data['categoryId'] : null,
            description: isset($data['description']) ? (string) $data['description'] : null,
            projectId: isset($data['projectId']) ? (int) $data['projectId'] : null,
            departmentId: isset($data['departmentId']) ? (int) $data['departmentId'] : null,
        );

        return $this->scheduledPaymentSnapshot($payment);
    }

    public function createDocument(array $data, ?int $actorId = null): array
    {
        $document = $this->documents->create($data, $actorId);

        return [
            'id' => $document->getId(),
            'number' => $document->getNumber(),
            'kind' => $document->getKind()->value,
            'status' => $document->getStatus()->value,
        ];
    }

    public function attachFile(
        CrmAutomationEntity $entity,
        int $entityId,
        array $source,
        ?int $actorId = null,
    ): array {
        $entityType = $this->attachmentEntityType($entity);
        $attachmentId = isset($source['attachmentId']) ? (int) $source['attachmentId'] : 0;
        if ($attachmentId < 1) {
            throw new InvalidArgumentException('attachmentId is required.');
        }

        $attachment = $this->attachments->get($attachmentId);
        $contents = $this->attachments->readContents($attachment);

        return $this->createAttachmentFromContents(
            $entity,
            $entityId,
            $attachment->getFileName(),
            $attachment->getMimeType(),
            $contents,
            $actorId,
        );
    }

    public function sendNotification(array $data, ?int $actorId = null): array
    {
        $notification = $this->notifications->create(
            subject: (string) $data['subject'],
            body: (string) $data['body'],
            userId: isset($data['userId']) ? (int) $data['userId'] : null,
            channel: isset($data['channel']) ? (string) $data['channel'] : 'in_app',
            event: isset($data['event']) ? (string) $data['event'] : null,
            recipient: isset($data['recipient']) ? (string) $data['recipient'] : null,
            dedupeKey: isset($data['dedupeKey']) ? (string) $data['dedupeKey'] : null,
            payload: isset($data['payload']) && is_array($data['payload']) ? $data['payload'] : null,
        );

        return $this->notificationSnapshot($notification);
    }

    public function sendEmail(array $data, ?int $actorId = null): array
    {
        $from = getenv('MAILER_FROM_ADDRESS');
        $email = (new Email())
            ->from($from === false || trim($from) === '' ? 'finik@localhost' : $from)
            ->to((string) $data['to'])
            ->subject((string) $data['subject'])
            ->text((string) ($data['body'] ?? ''));

        $attachments = $data['attachments'] ?? [];
        if (is_array($attachments)) {
            foreach ($attachments as $attachment) {
                if (!is_array($attachment) || !isset($attachment['contents'])) {
                    continue;
                }
                $email->attach(
                    (string) $attachment['contents'],
                    (string) ($attachment['fileName'] ?? 'attachment.bin'),
                    (string) ($attachment['mimeType'] ?? 'application/octet-stream'),
                );
            }
        }

        $this->mailer->send($email);

        return ['to' => (string) $data['to'], 'attachments' => is_array($attachments) ? count($attachments) : 0];
    }

    public function findUser(int $id): ?array
    {
        $user = $this->users->findById($id);

        return $user === null ? null : $this->userSnapshot($user);
    }

    public function findUsersByRole(string $role): array
    {
        $result = [];
        foreach ($this->users->findAll() as $user) {
            $id = $user->getId();
            if ($id === null) {
                continue;
            }
            if ($this->rbac->userHasAnyRole((string) $id, [$role])) {
                $result[] = $this->userSnapshot($user);
            }
        }

        return $result;
    }

    public function findCounterparty(int $id): ?array
    {
        $counterparty = $this->counterpartyRepository->findById($id);

        return $counterparty === null ? null : $this->counterpartySnapshot($counterparty);
    }

    public function renderInvoicePdf(int $invoiceId): ?array
    {
        $invoice = $this->invoiceRepository->findById($invoiceId);
        if ($invoice === null) {
            return null;
        }

        $counterpartyId = $invoice->getCounterpartyId();
        $counterparty = $counterpartyId === null
            ? null
            : $this->counterpartyRepository->findById($counterpartyId);

        return [
            'contents' => $this->pdf->invoice($invoice, $counterparty?->getName()),
            'fileName' => 'invoice_' . $invoice->getNumber() . '.pdf',
        ];
    }

    public function createAttachmentFromContents(
        CrmAutomationEntity $entity,
        int $entityId,
        string $fileName,
        string $mimeType,
        string $contents,
        ?int $actorId = null,
    ): array {
        $targetType = $this->attachmentEntityType($entity);
        $file = new UploadedFile(
            Utils::streamFor($contents),
            strlen($contents),
            UPLOAD_ERR_OK,
            $fileName,
            $mimeType,
        );

        $attachment = $this->attachments->upload(
            $file,
            $targetType,
            (string) $entityId,
            (string) ($actorId ?? 0),
        );

        return [
            'id' => $attachment->getId(),
            'attachmentId' => $attachment->getId(),
            'fileName' => $attachment->getFileName(),
            'entityType' => $targetType,
        ];
    }

    private function updateDeal(int $id, string $field, mixed $value, ?int $actorId): array
    {
        $allowed = [
            'title', 'description', 'amount', 'currency', 'pipelineId', 'stageId',
            'typeId', 'counterpartyId', 'responsibleId', 'projectId', 'contractId',
            'contactId', 'legalEntityId', 'dueDate', 'externalId', 'automationPaused',
        ];
        if (!in_array($field, $allowed, true)) {
            throw new InvalidArgumentException(sprintf('Field "%s" is not writable for deal.', $field));
        }

        return $this->dealSnapshot($this->deals->update($id, [$field => $value], $actorId));
    }

    private function updateInvoice(int $id, string $field, mixed $value, ?int $actorId): array
    {
        if ($field === 'status') {
            $status = (string) $value;
            $invoice = match ($status) {
                'sent' => $this->invoices->send($id),
                'cancelled' => $this->invoices->cancel($id),
                default => throw new InvalidArgumentException('Invoice status can be changed only to sent or cancelled.'),
            };

            return $this->invoiceSnapshot($invoice);
        }

        $allowed = [
            'number', 'issuedAt', 'dueAt', 'amount', 'currency', 'counterpartyId',
            'contactId', 'contractId', 'description', 'projectId', 'legalEntityId', 'dealId',
            'departmentId',
        ];
        if (!in_array($field, $allowed, true)) {
            throw new InvalidArgumentException(sprintf('Field "%s" is not writable for invoice.', $field));
        }

        return $this->invoiceSnapshot($this->invoices->update($id, [$field => $value]));
    }

    private function updateContract(int $id, string $field, mixed $value, ?int $actorId): array
    {
        if ($field === 'status') {
            return $this->contractSnapshot($this->contracts->changeStatus($id, ContractStatus::from((string) $value)));
        }

        $allowed = [
            'number', 'counterpartyId', 'contactId', 'signedAt', 'validFrom', 'validTo',
            'amount', 'currency', 'subject', 'description', 'projectId', 'legalEntityId',
            'departmentId',
        ];
        if (!in_array($field, $allowed, true)) {
            throw new InvalidArgumentException(sprintf('Field "%s" is not writable for contract.', $field));
        }

        return $this->contractSnapshot($this->contracts->update($id, [$field => $value]));
    }

    private function updateScheduledPayment(int $id, string $field, mixed $value): array
    {
        if ($field === 'status' && (string) $value === 'cancelled') {
            return $this->scheduledPaymentSnapshot($this->scheduledPayments->update($id, ['cancel' => true]));
        }

        $allowed = [
            'dueDate', 'amount', 'direction', 'currency', 'counterpartyId', 'contractId',
            'invoiceId', 'walletId', 'categoryId', 'description', 'projectId', 'departmentId',
        ];
        if (!in_array($field, $allowed, true)) {
            throw new InvalidArgumentException(sprintf('Field "%s" is not writable for scheduled payment.', $field));
        }

        return $this->scheduledPaymentSnapshot($this->scheduledPayments->update($id, [$field => $value]));
    }

    private function attachmentEntityType(CrmAutomationEntity $entity): string
    {
        return match ($entity) {
            CrmAutomationEntity::Invoice => Attachment::ENTITY_TYPE_INVOICE,
            CrmAutomationEntity::Contract => Attachment::ENTITY_TYPE_CONTRACT,
            CrmAutomationEntity::Counterparty => Attachment::ENTITY_TYPE_COUNTERPARTY,
            default => throw new InvalidArgumentException('Attachments are not supported for this entity.'),
        };
    }

    /**
     * @param array<string, mixed>|null $customValues
     * @return array<array-key, mixed>
     */
    private function dealSnapshot(Deal $deal, ?array $customValues = null): array
    {
        $snapshot = [
            'id' => $deal->getId(),
            'title' => $deal->getTitle(),
            'description' => $deal->getDescription(),
            'amount' => $deal->getAmount(),
            'currency' => $deal->getCurrency(),
            'pipelineId' => $deal->getPipelineId(),
            'stageId' => $deal->getStageId(),
            'status' => $deal->getStatus()->value,
            'closedAt' => $deal->getClosedAt()?->format('Y-m-d H:i:s'),
            'typeId' => $deal->getTypeId(),
            'counterpartyId' => $deal->getCounterpartyId(),
            'responsibleId' => $deal->getResponsibleId(),
            'projectId' => $deal->getProjectId(),
            'contractId' => $deal->getContractId(),
            'contactId' => $deal->getContactId(),
            'legalEntityId' => $deal->getLegalEntityId(),
            'externalId' => $deal->getExternalId(),
            'automationPaused' => $deal->isAutomationPaused(),
            'dueDate' => $deal->getDueDate()?->format('Y-m-d'),
            'createdAt' => $deal->getCreatedAt()->format('Y-m-d H:i:s'),
            'updatedAt' => $deal->getUpdatedAt()?->format('Y-m-d H:i:s'),
        ];

        $id = $deal->getId();
        if ($id === null) {
            return $snapshot;
        }

        $bizon365 = $this->bizon365DealMetrics->forDeal($id);
        $snapshot['bizon365.related_orders_total'] = $bizon365['relatedOrdersTotal'];

        $uis = $this->uisMetrics->forDeal($id);
        $snapshot['uis.last_call_at'] = $uis['lastCallAt'];
        $snapshot['uis.last_call_duration'] = $uis['lastCallDuration'];

        $values = $customValues ?? $this->dealCustomFields->valuesForDeal($id);
        foreach ($values as $code => $value) {
            $snapshot['custom.' . $code] = $value;
        }

        return $snapshot;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function invoiceSnapshot(Invoice $invoice): array
    {
        $today = new DateTimeImmutable('today');
        $overdue = $invoice->getDueAt() !== null
            && $invoice->getDueAt() < $today
            && !in_array($invoice->getStatus(), ['paid', 'cancelled'], true);

        return [
            'id' => $invoice->getId(),
            'number' => $invoice->getNumber(),
            'issuedAt' => $invoice->getIssuedAt()->format('Y-m-d'),
            'dueAt' => $invoice->getDueAt()?->format('Y-m-d'),
            'amount' => $invoice->getAmount(),
            'paidAmount' => $invoice->getPaidAmount(),
            'outstanding' => $invoice->getOutstanding(),
            'currency' => $invoice->getCurrency(),
            'status' => $invoice->getStatus(),
            'kind' => $invoice->getKind(),
            'counterpartyId' => $invoice->getCounterpartyId(),
            'contactId' => $invoice->getContactId(),
            'contractId' => $invoice->getContractId(),
            'projectId' => $invoice->getProjectId(),
            'legalEntityId' => $invoice->getLegalEntityId(),
            'dealId' => $invoice->getDealId(),
            'departmentId' => $invoice->getDepartmentId(),
            'description' => $invoice->getDescription(),
            'overdue' => $overdue,
            'createdAt' => $invoice->getCreatedAt()->format('Y-m-d H:i:s'),
            'updatedAt' => $invoice->getUpdatedAt()?->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * @return array<array-key, mixed>
     */
    private function contractSnapshot(Contract $contract): array
    {
        $today = new DateTimeImmutable('today');
        $validTo = $contract->getValidTo();
        $daysLeft = $validTo === null
            ? null
            : (int) $today->diff($validTo)->format('%r%a');
        $expiring = $daysLeft !== null && $daysLeft >= 0 && $daysLeft <= 30;

        return [
            'id' => $contract->getId(),
            'number' => $contract->getNumber(),
            'counterpartyId' => $contract->getCounterpartyId(),
            'contactId' => $contract->getContactId(),
            'signedAt' => $contract->getSignedAt()->format('Y-m-d'),
            'validFrom' => $contract->getValidFrom()->format('Y-m-d'),
            'validTo' => $validTo?->format('Y-m-d'),
            'amount' => $contract->getAmount(),
            'currency' => $contract->getCurrency(),
            'subject' => $contract->getSubject(),
            'status' => $contract->getStatus(),
            'description' => $contract->getDescription(),
            'projectId' => $contract->getProjectId(),
            'legalEntityId' => $contract->getLegalEntityId(),
            'departmentId' => $contract->getDepartmentId(),
            'expiring' => $expiring,
            'daysLeft' => $daysLeft,
            'createdAt' => $contract->getCreatedAt()->format('Y-m-d H:i:s'),
            'updatedAt' => $contract->getUpdatedAt()?->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * @param array<string, mixed>|null $customValues
     * @return array<array-key, mixed>
     */
    private function counterpartySnapshot(Counterparty $counterparty, ?array $customValues = null): array
    {
        $snapshot = [
            'id' => $counterparty->getId(),
            'name' => $counterparty->getName(),
            'inn' => $counterparty->getInn(),
            'kpp' => $counterparty->getKpp(),
            'ogrn' => $counterparty->getOgrn(),
            'accountNumber' => $counterparty->getAccountNumber(),
            'bankName' => $counterparty->getBankName(),
            'bik' => $counterparty->getBik(),
            'correspondentAccount' => $counterparty->getCorrespondentAccount(),
            'okved' => $counterparty->getOkved(),
            'legalAddress' => $counterparty->getLegalAddress(),
            'actualAddress' => $counterparty->getActualAddress(),
            'directorName' => $counterparty->getDirectorName(),
            'status' => $counterparty->getStatusValue(),
            'isCustomer' => $counterparty->isCustomer(),
            'isSupplier' => $counterparty->isSupplier(),
            'creditLimit' => $counterparty->getCreditLimit(),
            'paymentTermDays' => $counterparty->getPaymentTermDays(),
            'notes' => $counterparty->getNotes(),
            'email' => $counterparty->getEmail(),
            'phone' => $counterparty->getPhone(),
            'legalEntityId' => $counterparty->getLegalEntityId(),
            'responsibleUserId' => $counterparty->getResponsibleUserId(),
            'createdAt' => $counterparty->getCreatedAt()->format('Y-m-d H:i:s'),
            'updatedAt' => $counterparty->getUpdatedAt()?->format('Y-m-d H:i:s'),
        ];

        $id = $counterparty->getId();
        if ($id === null) {
            return $snapshot;
        }

        $salebot = $this->salebotMetrics->forCounterparty($id);
        $snapshot['salebot.last_message_at'] = $salebot['lastMessageAt'];
        $snapshot['salebot.messages_count'] = $salebot['messagesCount'];
        $snapshot['salebot.current_funnel_stage'] = $salebot['currentFunnelStage'];

        $bizon365 = $this->bizon365CounterpartyMetrics->forCounterparty($id);
        $snapshot['bizon365.last_webinar_at'] = $bizon365['lastWebinarAt'];
        $snapshot['bizon365.webinars_attended_count'] = $bizon365['webinarsAttendedCount'];

        $uis = $this->uisMetrics->forCounterparty($id);
        $snapshot['uis.last_call_at'] = $uis['lastCallAt'];
        $snapshot['uis.last_call_duration'] = $uis['lastCallDuration'];

        $values = $customValues ?? $this->customFields->valuesForEntity(
            CustomFieldEntityType::Counterparty,
            $id,
        );
        foreach ($values as $code => $value) {
            $snapshot['custom.' . $code] = $value;
        }

        return $snapshot;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function scheduledPaymentSnapshot(ScheduledPayment $payment): array
    {
        return [
            'id' => $payment->getId(),
            'dueDate' => $payment->getDueDate()->format('Y-m-d'),
            'amount' => $payment->getAmount(),
            'paidAmount' => $payment->getPaidAmount(),
            'outstanding' => $payment->getOutstanding(),
            'currency' => $payment->getCurrency(),
            'direction' => $payment->getDirection(),
            'counterpartyId' => $payment->getCounterpartyId(),
            'contractId' => $payment->getContractId(),
            'invoiceId' => $payment->getInvoiceId(),
            'walletId' => $payment->getWalletId(),
            'categoryId' => $payment->getCategoryId(),
            'description' => $payment->getDescription(),
            'status' => $payment->getStatus(),
            'projectId' => $payment->getProjectId(),
            'departmentId' => $payment->getDepartmentId(),
            'recurringRuleId' => $payment->getRecurringRuleId(),
            'createdAt' => $payment->getCreatedAt()->format('Y-m-d H:i:s'),
            'updatedAt' => $payment->getUpdatedAt()?->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * @return array<array-key, mixed>
     */
    private function taskSnapshot(Task $task): array
    {
        return [
            'id' => $task->getId(),
            'title' => $task->getTitle(),
            'status' => $task->getStatus()->value,
            'priority' => $task->getPriority()->value,
            'assigneeId' => $task->getAssigneeId(),
            'dueDate' => $task->getDueDate()?->format('Y-m-d'),
            'taskTypeId' => $task->getTypeId(),
            'taskType' => $this->taskTypeSnapshot($task->getTypeId()),
        ];
    }

    /**
     * @return array{id: int|null, name: string, color: string|null, isActive: bool}|null
     */
    private function taskTypeSnapshot(?int $typeId): ?array
    {
        if ($typeId === null) {
            return null;
        }

        $type = $this->taskTypes->findById($typeId);
        if (!$type instanceof TaskType) {
            return null;
        }

        return [
            'id' => $type->getId(),
            'name' => $type->getName(),
            'color' => $type->getColor(),
            'isActive' => $type->isActive(),
        ];
    }

    /**
     * @return array<array-key, mixed>
     */
    private function paymentRequestSnapshot(PaymentRequest $request): array
    {
        return [
            'id' => $request->getId(),
            'number' => $request->getNumber(),
            'amount' => $request->getAmount(),
            'currency' => $request->getCurrency(),
            'status' => $request->getStatus()->value,
            'dueDate' => $request->getDueDate()->format('Y-m-d'),
        ];
    }

    /**
     * @return array<array-key, mixed>
     */
    private function notificationSnapshot(Notification $notification): array
    {
        return [
            'id' => $notification->getId(),
            'channel' => $notification->getChannel()->value,
            'status' => $notification->getStatus()->value,
        ];
    }

    /**
     * @return array{id: int, fullName: string, email: string}
     */
    private function userSnapshot(User $user): array
    {
        $parts = array_filter([
            $user->getLastName(),
            $user->getFirstName(),
            $user->getMiddleName(),
        ], static fn(?string $part): bool => $part !== null && $part !== '');

        return [
            'id' => (int) $user->getId(),
            'fullName' => $parts === [] ? $user->getEmail() : implode(' ', $parts),
            'email' => $user->getEmail(),
        ];
    }
}
