<?php

declare(strict_types=1);

namespace App\Module\DocumentNumbering\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\DocumentNumbering\Domain\Entity\DocumentNumberingCounter;
use App\Module\DocumentNumbering\Domain\Entity\DocumentNumberingSetting;
use App\Module\DocumentNumbering\Domain\Enum\DocumentNumberingResetPeriod;
use App\Module\DocumentNumbering\Domain\Exception\DocumentNumberingException;
use App\Module\DocumentNumbering\Domain\Repository\DocumentNumberingCounterRepositoryInterface;
use App\Module\DocumentNumbering\Domain\Repository\DocumentNumberingSettingRepositoryInterface;
use App\Module\DocumentNumbering\Domain\Service\DocumentNumberingServiceInterface;
use App\Module\DocumentNumbering\Domain\Service\DocumentNumberingTemplate;
use App\Module\DocumentTemplate\Domain\Enum\DocumentType;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;

use function is_bool;
use function is_int;

final readonly class DocumentNumberingService implements DocumentNumberingServiceInterface
{
    private const ENTITY_TYPE = 'document_numbering';

    public function __construct(
        private DocumentNumberingSettingRepositoryInterface $settings,
        private DocumentNumberingCounterRepositoryInterface $counters,
        private AuditServiceInterface $audit,
        private DatabaseInterface $database,
        private CurrentUserIdHolder $currentUserId,
    ) {
    }

    public function allSettings(?DateTimeImmutable $date = null): array
    {
        $date ??= new DateTimeImmutable();
        $byType = [];
        foreach ($this->settings->findAll() as $setting) {
            $byType[$setting->getDocumentType()] = $setting;
        }
        $result = [];
        foreach (DocumentType::cases() as $type) {
            $result[] = $this->present($type, $byType[$type->value] ?? null, $date);
        }

        return $result;
    }

    public function getSetting(string $documentType, ?DateTimeImmutable $date = null): array
    {
        $type = $this->type($documentType);

        return $this->present($type, $this->settings->findByType($type->value), $date ?? new DateTimeImmutable());
    }

    public function save(string $documentType, array $data): array
    {
        $type = $this->type($documentType);
        $normalized = DocumentNumberingTemplate::normalize($data);
        DocumentNumberingTemplate::validate($normalized);
        $enabled = $data['enabled'] ?? $type->numberingEnabledByDefault();
        if (!is_bool($enabled)) {
            $enabled = (bool) is_int($enabled) ? $enabled !== 0 : filter_var($enabled, FILTER_VALIDATE_BOOLEAN);
        }
        $existing = $this->settings->findByType($type->value);
        $before = $existing === null ? null : $this->snapshot($existing);
        $actorId = $this->currentUserId->get();
        $updatedBy = $actorId === null ? null : (string) $actorId;
        if ($existing === null) {
            $existing = new DocumentNumberingSetting(
                $type->value,
                (bool) $enabled,
                $normalized['template'],
                $normalized['prefix'],
                $normalized['padding'],
                $normalized['startNumber'],
                $normalized['resetPeriod'],
                $normalized['separator'],
                $updatedBy,
            );
            $this->settings->save($existing);
        } else {
            $existing->update(
                (bool) $enabled,
                $normalized['template'],
                $normalized['prefix'],
                $normalized['padding'],
                $normalized['startNumber'],
                $normalized['resetPeriod'],
                $normalized['separator'],
                $updatedBy,
            );
            $this->settings->save($existing);
        }
        $after = $this->snapshot($existing);
        $this->audit->log(
            self::ENTITY_TYPE,
            $type->value,
            $before === null ? AuditAction::Create : AuditAction::Update,
            $actorId,
            ['before' => $before, 'after' => $after],
        );

        return $this->present($type, $existing, new DateTimeImmutable());
    }

    public function reset(string $documentType): array
    {
        $type = $this->type($documentType);
        $existing = $this->settings->findByType($type->value);
        if ($existing !== null) {
            $before = $this->snapshot($existing);
            $this->settings->delete($existing);
            $this->audit->log(
                self::ENTITY_TYPE,
                $type->value,
                AuditAction::Delete,
                $this->currentUserId->get(),
                ['before' => $before],
            );
        }

        return $this->present($type, null, new DateTimeImmutable());
    }

    public function isEnabled(string $documentType): bool
    {
        $type = DocumentType::tryFrom($documentType);
        if ($type === null) {
            return false;
        }
        $setting = $this->settings->findByType($type->value);

        return $setting?->isEnabled() ?? $type->numberingEnabledByDefault();
    }

    public function generate(string $documentType, DateTimeImmutable $date): string
    {
        $type = $this->type($documentType);
        $setting = $this->settings->findByType($type->value);
        if ($setting === null) {
            if (!$type->numberingEnabledByDefault()) {
                throw DocumentNumberingException::notEnabled($type->value);
            }
            $config = DocumentNumberingTemplate::defaults($type->value);
        } else {
            if (!$setting->isEnabled()) {
                throw DocumentNumberingException::notEnabled($type->value);
            }
            $config = $this->snapshot($setting);
        }
        $period = DocumentNumberingResetPeriod::from($config['resetPeriod']);
        $periodKey = $period->periodKey($date);

        $number = $this->database->transaction(function () use ($type, $periodKey, $config): int {
            $counter = $this->counters->findByTypeAndPeriodForUpdate($type->value, $periodKey);
            if ($counter === null) {
                $next = $config['startNumber'];
                $counter = new DocumentNumberingCounter($type->value, $periodKey, $next);
            } else {
                $next = max($counter->getLastNumber() + 1, $config['startNumber']);
                $counter->setLastNumber($next);
            }
            $this->counters->save($counter);

            return $next;
        });

        return DocumentNumberingTemplate::render($config, $number, $date);
    }

    public function preview(string $documentType, DateTimeImmutable $date, int $offset = 0): string
    {
        $type = $this->type($documentType);
        $setting = $this->settings->findByType($type->value);
        $config = $setting === null
            ? DocumentNumberingTemplate::defaults($type->value)
            : $this->snapshot($setting);
        $period = DocumentNumberingResetPeriod::tryFrom($config['resetPeriod'])
            ?? DocumentNumberingResetPeriod::YEARLY;
        $counter = $this->counters->findByTypeAndPeriod($type->value, $period->periodKey($date));
        $nextNumber = $counter === null
            ? $config['startNumber']
            : max($counter->getLastNumber() + 1, $config['startNumber']);

        return DocumentNumberingTemplate::render($config, $nextNumber + max(0, $offset), $date);
    }

    private function type(string $value): DocumentType
    {
        $type = DocumentType::tryFrom($value);
        if ($type === null) {
            throw DocumentNumberingException::unknownType($value);
        }

        return $type;
    }

    /** @return array{template:string,prefix:string,padding:int,startNumber:int,resetPeriod:string,separator:string} */
    private function snapshot(DocumentNumberingSetting $setting): array
    {
        return [
            'template' => $setting->getTemplate(),
            'prefix' => $setting->getPrefix(),
            'padding' => $setting->getPadding(),
            'startNumber' => $setting->getStartNumber(),
            'resetPeriod' => $setting->getResetPeriod(),
            'separator' => $setting->getSeparator(),
        ];
    }

    /** @return array<string, mixed> */
    private function present(DocumentType $type, ?DocumentNumberingSetting $setting, DateTimeImmutable $date): array
    {
        $defaults = DocumentNumberingTemplate::defaults($type->value);
        $config = $setting === null ? $defaults : $this->snapshot($setting);
        $enabled = $setting?->isEnabled() ?? $type->numberingEnabledByDefault();
        $period = DocumentNumberingResetPeriod::tryFrom($config['resetPeriod']) ?? DocumentNumberingResetPeriod::YEARLY;
        $counter = $this->counters->findByTypeAndPeriod($type->value, $period->periodKey($date));
        $nextNumber = $counter === null ? $config['startNumber'] : max($counter->getLastNumber() + 1, $config['startNumber']);
        $example = DocumentNumberingTemplate::render($config, $nextNumber, $date);

        return [
            'documentType' => $type->value,
            'label' => $type->label(),
            'enabled' => $enabled,
            'template' => $config['template'],
            'prefix' => $config['prefix'],
            'padding' => $config['padding'],
            'startNumber' => $config['startNumber'],
            'resetPeriod' => $config['resetPeriod'],
            'separator' => $config['separator'],
            'customized' => $setting !== null,
            'defaults' => $defaults,
            'example' => $example,
        ];
    }
}
