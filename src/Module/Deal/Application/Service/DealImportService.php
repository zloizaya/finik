<?php

declare(strict_types=1);

namespace App\Module\Deal\Application\Service;

use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Currency\Domain\Repository\CurrencyRepositoryInterface;
use App\Module\Deal\Domain\Entity\DealPipeline;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Exception\DealValidationException;
use App\Module\Deal\Domain\Repository\DealPipelineRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealStageRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTagRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTypeRepositoryInterface;
use App\Module\Deal\Domain\Service\DealImportServiceInterface;
use App\Module\Deal\Domain\Service\DealServiceInterface;
use App\Module\Deal\Domain\ValueObject\DealImportResult;
use App\Module\Import\Domain\Exception\ImportUnsupportedFileException;
use App\Module\Import\Domain\ValueObject\ParsedDocument;
use App\Module\Import\Domain\ValueObject\ParsedRow;
use App\Module\Import\Domain\Service\ImportParserInterface;
use DateTimeImmutable;
use Throwable;

use function array_key_exists;
use function mb_strtolower;
use function preg_match;
use function preg_split;
use function sprintf;
use function strtolower;
use function strtoupper;
use function trim;

/**
 * Импорт сделок из CSV.
 *
 * Колонки: обязательные `title`, `pipeline`, `stage`; опциональные
 * `amountKopecks`, `currency`, `type`, `responsibleEmail`, `counterpartyName`,
 * `tags`, `dueDate`. Справочники ищутся по имени/коду; неизвестное значение —
 * ошибка строки, а не всего файла. `dryRun` проверяет всё, но не пишет.
 */
final readonly class DealImportService implements DealImportServiceInterface
{
    private const REQUIRED_COLUMNS = ['title', 'pipeline', 'stage'];

    private const KNOWN_COLUMNS = [
        'id',
        'title',
        'counterparty',
        'counterpartyName',
        'amountKopecks',
        'currency',
        'stage',
        'pipeline',
        'type',
        'status',
        'responsible',
        'responsibleEmail',
        'tags',
        'dueDate',
        'createdAt',
    ];

    public function __construct(
        private ImportParserInterface $csvParser,
        private DealServiceInterface $dealService,
        private DealPipelineRepositoryInterface $pipelines,
        private DealStageRepositoryInterface $stages,
        private DealTypeRepositoryInterface $types,
        private DealTagRepositoryInterface $tags,
        private CurrencyRepositoryInterface $currencies,
        private CounterpartyRepositoryInterface $counterparties,
        private UserRepositoryInterface $users,
    ) {}

    public function import(string $contents, bool $dryRun = false, ?int $actorId = null): DealImportResult
    {
        $document = $this->parse($contents);
        if ($document->rowCount() > self::MAX_ROWS) {
            throw DealValidationException::invalid(sprintf(
                'Deal import file contains %d rows; maximum is %d.',
                $document->rowCount(),
                self::MAX_ROWS,
            ));
        }

        $columns = $this->columnMap($document->columns);
        foreach (self::REQUIRED_COLUMNS as $required) {
            if (!array_key_exists($required, $columns)) {
                throw DealValidationException::invalid(sprintf(
                    'Deal import file is missing required column "%s".',
                    $required,
                ));
            }
        }

        $result = new DealImportResult();
        foreach ($document->rows as $row) {
            $values = $this->rowValues($row, $columns);

            try {
                $data = $this->buildDealData($values);

                if (!$dryRun) {
                    /** @var array{
                     *     title: string,
                     *     pipelineId: int,
                     *     stageId: int,
                     *     amount?: int,
                     *     currency?: string,
                     *     typeId?: int,
                     *     responsibleId?: int,
                     *     counterpartyId?: int,
                     *     tags?: list<int>,
                     *     dueDate?: DateTimeImmutable
                     * } $dealData
                     */
                    $dealData = $data;
                    $this->dealService->create($dealData, $actorId);
                }

                $result = $result->addImported();
            } catch (Throwable $e) {
                $result = $result->addError(sprintf('Row %d: %s', $row->rowNumber, $e->getMessage()));
            }
        }

        return $result;
    }

    private function parse(string $contents): ParsedDocument
    {
        try {
            return $this->csvParser->parse($contents, 'deals.csv');
        } catch (ImportUnsupportedFileException $e) {
            throw DealValidationException::invalid('Deal import file cannot be parsed: ' . $e->getMessage());
        }
    }

    /**
     * @param list<string> $columns
     *
     * @return array<string, int> нормализованное имя колонки → индекс ячейки
     */
    private function columnMap(array $columns): array
    {
        $canonical = [];
        foreach (self::KNOWN_COLUMNS as $known) {
            $canonical[strtolower($known)] = $known;
        }

        $map = [];
        foreach ($columns as $index => $column) {
            $normalized = strtolower(trim($column));
            if ($normalized === '' || !isset($canonical[$normalized])) {
                continue;
            }

            $name = $canonical[$normalized];

            // Первая колонка с таким именем выигрывает: дубликаты не должны
            // перетирать уже разобранную схему.
            if (!array_key_exists($name, $map)) {
                $map[$name] = $index;
            }
        }

        return $map;
    }

    /**
     * @param array<string, int> $columns
     *
     * @return array<string, string>
     */
    private function rowValues(ParsedRow $row, array $columns): array
    {
        $values = [];
        foreach ($columns as $name => $index) {
            $value = $row->valueAt($index);
            $values[$name] = $value === null ? '' : trim($value);
        }

        return $values;
    }

    /**
     * @param array<string, string> $values
     *
     * @return array<string, mixed>
     */
    private function buildDealData(array $values): array
    {
        $title = $values['title'] ?? '';
        if ($title === '') {
            throw DealValidationException::invalid('Deal title must not be empty.');
        }

        $pipelineName = $values['pipeline'] ?? '';
        if ($pipelineName === '') {
            throw DealValidationException::invalid('Deal pipeline must not be empty.');
        }

        $pipeline = $this->findPipeline($pipelineName);
        if ($pipeline === null) {
            throw DealValidationException::invalid("Deal pipeline \"{$pipelineName}\" not found.");
        }

        $stageName = $values['stage'] ?? '';
        if ($stageName === '') {
            throw DealValidationException::invalid('Deal stage must not be empty.');
        }

        $stage = $this->findStage((int) $pipeline->getId(), $stageName);
        if ($stage === null) {
            throw DealValidationException::invalid(
                "Deal stage \"{$stageName}\" not found in pipeline \"{$pipelineName}\".",
            );
        }

        /** @var array{
         *     title: string,
         *     pipelineId: int,
         *     stageId: int,
         *     amount?: int,
         *     currency?: string,
         *     typeId?: int,
         *     responsibleId?: int,
         *     counterpartyId?: int,
         *     tags?: list<int>,
         *     dueDate?: DateTimeImmutable
         * } $data
         */
        $data = [
            'title' => $title,
            'pipelineId' => (int) $pipeline->getId(),
            'stageId' => (int) $stage->getId(),
        ];

        $amount = $values['amountKopecks'] ?? '';
        if ($amount !== '') {
            if (preg_match('/^-?\d+$/', $amount) !== 1) {
                throw DealValidationException::invalid("Deal amount \"{$amount}\" is not an integer.");
            }

            $amountValue = (int) $amount;
            if ($amountValue < 0) {
                throw DealValidationException::negativeAmount($amountValue);
            }

            $data['amount'] = $amountValue;
        }

        $currency = $values['currency'] ?? '';
        if ($currency !== '') {
            $currency = strtoupper($currency);
            $found = $this->currencies->findByCode($currency);
            if ($found === null || !$found->isActive()) {
                throw DealValidationException::unknownCurrency($currency);
            }

            $data['currency'] = $currency;
        }

        $typeName = $values['type'] ?? '';
        if ($typeName !== '') {
            $type = $this->types->findByName($typeName);
            if ($type === null) {
                throw DealValidationException::invalid("Deal type \"{$typeName}\" not found.");
            }
            if (!$type->isActive()) {
                throw DealValidationException::inactiveType((int) $type->getId());
            }

            $data['typeId'] = (int) $type->getId();
        }

        $email = $values['responsibleEmail'] ?? '';
        if ($email !== '') {
            $user = $this->users->findByEmail($email);
            if ($user === null) {
                throw DealValidationException::invalid("Responsible user \"{$email}\" not found.");
            }

            $data['responsibleId'] = (int) $user->getId();
        } elseif (($values['responsible'] ?? '') !== '') {
            // Колонка `responsible` из экспорта: ищем по ФИО, как в 1С-выгрузке.
            $responsible = $values['responsible'];
            $user = $this->findUserByName($responsible);
            if ($user === null) {
                throw DealValidationException::invalid("Responsible user \"{$responsible}\" not found.");
            }

            $data['responsibleId'] = (int) $user->getId();
        }

        $counterpartyName = $values['counterpartyName'] ?? '';
        if ($counterpartyName === '') {
            $counterpartyName = $values['counterparty'] ?? '';
        }
        if ($counterpartyName !== '') {
            $counterparty = $this->counterparties->findByName($counterpartyName);
            if ($counterparty === null) {
                throw DealValidationException::invalid("Counterparty \"{$counterpartyName}\" not found.");
            }

            $data['counterpartyId'] = (int) $counterparty->getId();
        }

        $tags = $values['tags'] ?? '';
        if ($tags !== '') {
            $tagIds = [];
            foreach ($this->splitTags($tags) as $tagName) {
                $tag = $this->tags->findByName($tagName);
                if ($tag === null) {
                    throw DealValidationException::invalid("Deal tag \"{$tagName}\" not found.");
                }

                $tagIds[] = (int) $tag->getId();
            }

            $data['tags'] = $tagIds;
        }

        $dueDate = $values['dueDate'] ?? '';
        if ($dueDate !== '') {
            $data['dueDate'] = $this->parseDate($dueDate);
        }

        return $data;
    }

    private function findPipeline(string $name): ?DealPipeline
    {
        $fallback = null;
        foreach ($this->pipelines->findAll() as $pipeline) {
            if ($pipeline->getName() === $name) {
                return $pipeline;
            }
            if ($fallback === null && mb_strtolower($pipeline->getName()) === mb_strtolower($name)) {
                $fallback = $pipeline;
            }
        }

        return $fallback;
    }

    private function findStage(int $pipelineId, string $name): ?DealStage
    {
        $fallback = null;
        foreach ($this->stages->findByPipeline($pipelineId) as $stage) {
            if ($stage->getName() === $name) {
                return $stage;
            }
            if ($fallback === null && mb_strtolower($stage->getName()) === mb_strtolower($name)) {
                $fallback = $stage;
            }
        }

        return $fallback;
    }

    private function findUserByName(string $needle): ?User
    {
        $needle = trim($needle);
        foreach ($this->users->findAll() as $user) {
            $name = trim(sprintf(
                '%s %s',
                (string) $user->getFirstName(),
                (string) $user->getLastName(),
            ));

            if ($name === $needle || $user->getEmail() === $needle) {
                return $user;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function splitTags(string $value): array
    {
        $parts = preg_split('/\s*[;,|]\s*/u', $value);
        if ($parts === false) {
            return [];
        }

        $tags = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part !== '') {
                $tags[] = $part;
            }
        }

        return $tags;
    }

    private function parseDate(string $value): DateTimeImmutable
    {
        foreach (['!Y-m-d', '!d.m.Y'] as $format) {
            $parsed = DateTimeImmutable::createFromFormat($format, $value);
            if ($parsed === false) {
                continue;
            }

            $expected = $format === '!Y-m-d' ? 'Y-m-d' : 'd.m.Y';
            if ($parsed->format($expected) === $value) {
                return $parsed;
            }
        }

        throw DealValidationException::invalid(
            "Deal due date \"{$value}\" is invalid; expected Y-m-d or d.m.Y.",
        );
    }
}
