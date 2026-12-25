<?php

declare(strict_types=1);

namespace App\Module\Deal\Application\Service;

use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Entity\DealItem;
use App\Module\Deal\Domain\Entity\DealTag;
use App\Module\Deal\Domain\Exception\DealNotFoundException;
use App\Module\Deal\Domain\Exception\DealValidationException;
use App\Module\Deal\Domain\Repository\DealItemRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealPipelineRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealStageRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTagRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTypeRepositoryInterface;
use App\Module\Deal\Application\Service\DealDocumentServiceInterface;
use App\Module\Deal\Domain\ValueObject\DealDocumentValues;
use App\Module\Deal\Domain\ValueObject\RenderedDealDocument;
use App\Module\DocumentFlow\Domain\Entity\Document;
use App\Module\DocumentFlow\Domain\Enum\DocumentKind;
use App\Module\DocumentFlow\Domain\Service\DocumentServiceInterface;
use App\Module\DocumentTemplate\Application\Service\DocumentTemplateServiceInterface;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateUnknownPlaceholderException;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateUnsupportedTypeException;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Shared\Domain\Money\MoneyFormatter;
use DateTimeImmutable;

use function array_filter;
use function array_key_exists;
use function count;
use function array_map;
use function ctype_digit;
use function implode;
use function is_array;
use function is_int;
use function is_string;
use function mb_substr;
use function preg_replace;
use function sprintf;
use function strtoupper;
use function trim;

/**
 * Документы сделки: создание карточки из шаблона и DOCX-рендер по требованию.
 *
 * Бинарь DOCX не хранится: в `documents.extra` лежат только `template_id` и
 * `template_name`, а сам файл собирается из актуальных данных сделки при
 * скачивании. Поэтому изменение суммы/контрагента сразу видно в документе,
 * а шаблон остаётся единственным источником вёрстки.
 */
final class DealDocumentService implements DealDocumentServiceInterface
{
    private const SOURCE_TYPE = 'deal';

    public function __construct(
        private readonly DealRepositoryInterface $deals,
        private readonly DocumentServiceInterface $documents,
        private readonly DocumentTemplateServiceInterface $templates,
        private readonly DealStageRepositoryInterface $stages,
        private readonly DealPipelineRepositoryInterface $pipelines,
        private readonly DealTypeRepositoryInterface $types,
        private readonly DealTagRepositoryInterface $tags,
        private readonly CounterpartyRepositoryInterface $counterparties,
        private readonly ContractRepositoryInterface $contracts,
        private readonly ProjectRepositoryInterface $projects,
        private readonly UserRepositoryInterface $users,
        private readonly LegalEntityRepositoryInterface $legalEntities,
        private readonly CurrencyServiceInterface $currencies,
        private readonly ?DealItemRepositoryInterface $dealItems = null,
    ) {
    }

    public function generate(
        int $dealId,
        string $documentType,
        int $templateId,
        ?int $actorId = null,
    ): Document {
        $deal = $this->requireDeal($dealId);

        $kind = DocumentKind::tryFrom($documentType);

        if ($kind === null) {
            throw DealValidationException::invalid("Unknown document kind '{$documentType}'.");
        }

        $template = $this->templates->getTemplate($templateId);

        if ($template->getMimeType() !== DocumentTemplateServiceInterface::DOCX_MIME_TYPE) {
            throw DealValidationException::documentTemplateMustBeDocx($templateId);
        }

        return $this->documents->create([
            'kind' => $kind->value,
            'issued_at' => (new DateTimeImmutable('today'))->format('Y-m-d'),
            'counterparty_id' => $deal->getCounterpartyId(),
            'contract_id' => $deal->getContractId(),
            'project_id' => $deal->getProjectId(),
            'legal_entity_id' => $this->resolveLegalEntityId($deal),
            'amount' => $deal->getAmount(),
            'currency' => $deal->getCurrency(),
            'title' => mb_substr('Документ по сделке: ' . $deal->getTitle(), 0, 255),
            'source_entity_type' => self::SOURCE_TYPE,
            'source_entity_id' => $dealId,
            'extra' => [
                'template_id' => $templateId,
                'template_name' => $template->getName(),
            ],
        ], $actorId);
    }

    public function downloadDocx(int $dealId, int $documentId): RenderedDealDocument
    {
        $deal = $this->requireDeal($dealId);
        $document = $this->findDealDocument($dealId, $documentId);
        $templateId = $this->templateId($document);

        try {
            $rendered = $this->templates->renderDocx(
                $templateId,
                $this->values($deal)->toArray(),
                $this->fileName($document),
            );
        } catch (DocumentTemplateUnknownPlaceholderException $exception) {
            throw DealValidationException::unknownDocumentPlaceholders($exception->getKeys());
        } catch (DocumentTemplateUnsupportedTypeException) {
            throw DealValidationException::documentTemplateMustBeDocx($templateId);
        }

        return new RenderedDealDocument(
            $rendered->contents,
            $rendered->mimeType,
            $rendered->fileName,
        );
    }

    private function requireDeal(int $dealId): Deal
    {
        return $this->deals->findById($dealId) ?? throw DealNotFoundException::forId($dealId);
    }

    private function findDealDocument(int $dealId, int $documentId): Document
    {
        foreach ($this->documents->findBySource(self::SOURCE_TYPE, $dealId) as $document) {
            if (
                $document->getId() === $documentId
                && $document->getSourceEntityType() === self::SOURCE_TYPE
                && $document->getSourceEntityId() === $dealId
            ) {
                return $document;
            }
        }

        throw DealValidationException::documentNotBelongsToDeal($documentId, $dealId);
    }

    private function templateId(Document $document): int
    {
        $extra = $document->getExtra();
        $value = is_array($extra) && array_key_exists('template_id', $extra) ? $extra['template_id'] : null;

        if (is_int($value) && $value > 0) {
            return $value;
        }

        if (is_string($value) && ctype_digit($value) && (int) $value > 0) {
            return (int) $value;
        }

        throw DealValidationException::invalid(
            sprintf('Document %d has no template id.', (int) $document->getId()),
        );
    }

    private function values(Deal $deal): DealDocumentValues
    {
        $dealId = (int) $deal->getId();
        $currency = $deal->getCurrency();
        $stage = $this->stages->findById($deal->getStageId());
        $pipeline = $this->pipelines->findById($deal->getPipelineId());
        $typeId = $deal->getTypeId();
        $counterpartyId = $deal->getCounterpartyId();
        $contractId = $deal->getContractId();
        $projectId = $deal->getProjectId();
        $responsibleId = $deal->getResponsibleId();
        $type = $typeId === null ? null : $this->types->findById($typeId);
        $counterparty = $counterpartyId === null ? null : $this->counterparties->findById($counterpartyId);
        $contract = $contractId === null ? null : $this->contracts->findById($contractId);
        $project = $projectId === null ? null : $this->projects->findById($projectId);
        $responsible = $responsibleId === null ? null : $this->users->findById($responsibleId);
        $legalEntityId = $contract?->getLegalEntityId() ?? $counterparty?->getLegalEntityId();
        $legalEntity = $legalEntityId === null ? null : $this->legalEntities->findById($legalEntityId);
        $tagNames = array_map(
            static fn (DealTag $tag): string => $tag->getName(),
            $this->tags->findTagsByDeal($dealId),
        );

        $contractAmount = $contract?->getAmount();
        $contractCurrency = $contract?->getCurrency() ?? $currency;

        $items = $this->dealItems?->findByDeal($dealId) ?? [];
        $itemRows = [];
        $itemLines = [];
        $itemsTotal = 0;
        $itemsVatTotal = 0;
        foreach ($items as $index => $item) {
            $itemsTotal += $item->getAmount();
            $itemsVatTotal += $item->getVatAmount();
            $itemRows[] = $this->itemRow($item, $index + 1, $currency);
            $line = sprintf(
                '%d. %s — %s %s × %s = %s',
                $index + 1,
                $item->getName(),
                $item->getQuantity(),
                $item->getUnit(),
                $this->money($item->getPrice(), $currency),
                $this->money($item->getAmount(), $currency),
            );
            $vatRate = $item->getVatRate();
            if ($vatRate !== null) {
                $line .= sprintf(
                    ' (НДС %d%%: %s)',
                    $vatRate,
                    $this->money($item->getVatAmount(), $currency),
                );
            }
            $itemLines[] = $line;
        }
        $itemsList = implode("\n", $itemLines);

        return new DealDocumentValues([
            'generated_at' => (new DateTimeImmutable())->format('d.m.Y H:i'),

            'deal.id' => (string) $dealId,
            'deal.title' => $deal->getTitle(),
            'deal.description' => (string) $deal->getDescription(),
            'deal.amount' => $this->money($deal->getAmount(), $currency),
            'deal.amount_raw' => $this->money($deal->getAmount(), $currency, false),
            'deal.amount_minor' => (string) $deal->getAmount(),
            'deal.currency' => $currency,
            'deal.stage' => $stage?->getName() ?? '',
            'deal.stage_id' => (string) $deal->getStageId(),
            'deal.pipeline' => $pipeline?->getName() ?? '',
            'deal.pipeline_id' => (string) $deal->getPipelineId(),
            'deal.type' => $type?->getName() ?? '',
            'deal.status' => $deal->getStatus()->value,
            'deal.status_label' => $this->statusLabel($deal),
            'deal.due_date' => $this->date($deal->getDueDate()),
            'deal.created_at' => $this->dateTime($deal->getCreatedAt()),
            'deal.closed_at' => $this->dateTime($deal->getClosedAt()),
            'deal.tags' => implode(', ', $tagNames),

            'counterparty.id' => $deal->getCounterpartyId() === null ? '' : (string) $deal->getCounterpartyId(),
            'counterparty.name' => $counterparty?->getName() ?? '',
            'counterparty.inn' => $counterparty?->getInn() ?? '',
            'counterparty.kpp' => $counterparty?->getKpp() ?? '',
            'counterparty.ogrn' => $counterparty?->getOgrn() ?? '',
            'counterparty.email' => $counterparty?->getEmail() ?? '',
            'counterparty.phone' => $counterparty?->getPhone() ?? '',
            'counterparty.address' => $this->counterpartyAddress($counterparty),

            'contract.id' => $deal->getContractId() === null ? '' : (string) $deal->getContractId(),
            'contract.number' => $contract?->getNumber() ?? '',
            'contract.signed_at' => $contract === null ? '' : $this->date($contract->getSignedAt()),
            'contract.valid_from' => $contract === null ? '' : $this->date($contract->getValidFrom()),
            'contract.valid_to' => $contract === null ? '' : $this->date($contract->getValidTo()),
            'contract.subject' => $contract?->getSubject() ?? '',
            'contract.amount' => $contractAmount === null ? '' : $this->money($contractAmount, $contractCurrency),
            'contract.amount_raw' => $contractAmount === null ? '' : $this->money($contractAmount, $contractCurrency, false),
            'contract.currency' => $contractCurrency,

            'project.id' => $deal->getProjectId() === null ? '' : (string) $deal->getProjectId(),
            'project.name' => $project?->getName() ?? '',
            'project.code' => $project?->getCode() ?? '',

            'responsible.id' => $deal->getResponsibleId() === null ? '' : (string) $deal->getResponsibleId(),
            'responsible.name' => $this->userName($responsible),
            'responsible.email' => $responsible?->getEmail() ?? '',
            'responsible.phone' => $responsible?->getPhone() ?? '',

            'company.id' => $legalEntityId === null ? '' : (string) $legalEntityId,
            'company.name' => $legalEntity?->getName() ?? '',
            'company.inn' => $legalEntity?->getInn() ?? '',
            'company.kpp' => $legalEntity?->getKpp() ?? '',
            'company.ogrn' => $legalEntity?->getOgrn() ?? '',
            'company.bank_account' => $legalEntity?->getBankAccount() ?? '',
            'company.bank_name' => $legalEntity?->getBankName() ?? '',
            'company.bank_bik' => $legalEntity?->getBankBik() ?? '',
            'company.currency' => $legalEntity?->getCurrency() ?? $currency,

            'items_count' => (string) count($items),
            'items.count' => (string) count($items),
            'items_total' => $this->money($itemsTotal, $currency),
            'items_total_raw' => $this->money($itemsTotal, $currency, false),
            'items.total' => $this->money($itemsTotal, $currency),
            'items.total_raw' => $this->money($itemsTotal, $currency, false),
            'items_vat_total' => $this->money($itemsVatTotal, $currency),
            'items_vat_total_raw' => $this->money($itemsVatTotal, $currency, false),
            'items.vat_total' => $this->money($itemsVatTotal, $currency),
            'items.vat_total_raw' => $this->money($itemsVatTotal, $currency, false),
            'items_list' => $itemsList,
            'items.list' => $itemsList,
            'items_table' => $itemsList,
            'items' => $itemRows,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function itemRow(DealItem $item, int $index, string $currency): array
    {
        $vatRate = $item->getVatRate();

        return [
            'index' => (string) $index,
            'number' => (string) $index,
            'name' => $item->getName(),
            'productName' => $item->getName(),
            'productId' => $item->getProductId() === null ? '' : (string) $item->getProductId(),
            'unit' => $item->getUnit(),
            'uom' => $item->getUnit(),
            'quantity' => $item->getQuantity(),
            'price' => $this->money($item->getPrice(), $currency),
            'price_raw' => $this->money($item->getPrice(), $currency, false),
            'priceMinor' => (string) $item->getPrice(),
            'amount' => $this->money($item->getAmount(), $currency),
            'amount_raw' => $this->money($item->getAmount(), $currency, false),
            'amountMinor' => (string) $item->getAmount(),
            'vatRate' => $vatRate === null ? '' : (string) $vatRate,
            'vat_rate' => $vatRate === null ? '' : (string) $vatRate,
            'vatAmount' => $this->money($item->getVatAmount(), $currency),
            'vat_amount' => $this->money($item->getVatAmount(), $currency),
            'vatAmount_raw' => $this->money($item->getVatAmount(), $currency, false),
            'vat_amount_raw' => $this->money($item->getVatAmount(), $currency, false),
        ];
    }

    private function resolveLegalEntityId(Deal $deal): ?int
    {
        $contractId = $deal->getContractId();

        if ($contractId !== null) {
            $contract = $this->contracts->findById($contractId);
            $legalEntityId = $contract?->getLegalEntityId();

            if ($legalEntityId !== null) {
                return $legalEntityId;
            }
        }

        $counterpartyId = $deal->getCounterpartyId();

        if ($counterpartyId !== null) {
            return $this->counterparties->findById($counterpartyId)?->getLegalEntityId();
        }

        return null;
    }

    private function counterpartyAddress(?Counterparty $counterparty): string
    {
        if ($counterparty === null) {
            return '';
        }

        return $counterparty->getLegalAddress() ?? $counterparty->getActualAddress() ?? '';
    }

    private function userName(?User $user): string
    {
        if ($user === null) {
            return '';
        }

        $parts = array_filter([
            $user->getLastName(),
            $user->getFirstName(),
            $user->getMiddleName(),
        ], static fn (?string $part): bool => $part !== null && trim($part) !== '');

        return implode(' ', $parts);
    }

    private function statusLabel(Deal $deal): string
    {
        return match ($deal->getStatus()->value) {
            'won' => 'Успех',
            'lost' => 'Провал',
            default => 'В работе',
        };
    }

    private function money(int $amount, string $currency, bool $withSymbol = true): string
    {
        return MoneyFormatter::format(
            $amount,
            strtoupper($currency),
            $withSymbol,
            $this->currencies->getMinorUnits($currency),
        );
    }

    private function date(?DateTimeImmutable $date): string
    {
        return $date?->format('d.m.Y') ?? '';
    }

    private function dateTime(?DateTimeImmutable $date): string
    {
        return $date?->format('d.m.Y H:i') ?? '';
    }

    private function fileName(Document $document): string
    {
        $number = (string) preg_replace('/[^\p{L}\p{N}._-]+/u', '-', $document->getNumber());
        $number = trim($number, '-');

        return ($number === '' ? 'document' : $number) . '.docx';
    }
}
