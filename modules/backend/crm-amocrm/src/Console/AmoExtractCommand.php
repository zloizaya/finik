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

namespace App\Module\Crm\Console;

use App\Module\Crm\Application\Service\AmoImportRunner;
use App\Shared\Amo\Domain\Enum\AmoImportEntityType;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

use function array_map;
use function explode;
use function implode;
use function sprintf;
use function trim;

/**
 * Read-only выгрузка amoCRM в сырые gzip-файлы. Запускается вручную и
 * безопасна для повторного запуска: уже выгруженные сущности перезаписываются.
 */
#[AsCommand(
    name: 'crm:amocrm:extract',
    description: 'Extract amoCRM entities to raw storage (read-only)',
)]
final class AmoExtractCommand extends Command
{
    public function __construct(private readonly AmoImportRunner $runner)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'entity',
                null,
                InputOption::VALUE_REQUIRED,
                'Тип сущности или список через запятую: ' . implode(', ', array_map(
                    static fn(AmoImportEntityType $type): string => $type->value,
                    AmoImportEntityType::cases(),
                )),
            )
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Максимум записей на тип (для пилота)', '0')
            ->addOption('sleep-ms', null, InputOption::VALUE_REQUIRED, 'Пауза между запросами, мс', '200')
            ->addOption(
                'refresh-links',
                null,
                InputOption::VALUE_NONE,
                'Только дозагрузить связи сделок с контактами (Entity Links API), без повторной выгрузки сделок',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $entityOption = (string) ($input->getOption('entity') ?? '');
        $types = $this->resolveTypes($entityOption);
        $limit = max(0, (int) $input->getOption('limit'));
        $sleepMs = max(0, (int) $input->getOption('sleep-ms'));

        try {
            if ((bool) $input->getOption('refresh-links')) {
                if (trim($entityOption) === '') {
                    $types = [AmoImportEntityType::LEADS];
                }
                if ($types !== [AmoImportEntityType::LEADS]) {
                    throw new \InvalidArgumentException('--refresh-links поддерживает только --entity=leads.');
                }

                $output->writeln('Дозагрузка связей сделок с контактами (Entity Links API)...');
                $run = $this->runner->refreshLeadContacts($limit, $sleepMs);
                $output->writeln(sprintf(
                    '  готово: %d сделок, ошибок: %d, run #%s',
                    $run->getExtractedCount(),
                    $run->getFailedCount(),
                    $run->getId() === null ? '?' : (string) $run->getId(),
                ));

                return Command::SUCCESS;
            }

            foreach ($this->runner->extractEach(
                $types,
                $limit,
                $sleepMs,
                static function (AmoImportEntityType $type) use ($output): void {
                    $output->writeln(sprintf('Выгрузка %s (%s)...', $type->label(), $type->value));
                },
            ) as $run) {
                $output->writeln(sprintf(
                    '  готово: %d записей, run #%s',
                    $run->getExtractedCount(),
                    $run->getId() === null ? '?' : (string) $run->getId(),
                ));
            }
        } catch (Throwable $exception) {
            $output->writeln('<error>' . $exception->getMessage() . '</error>');

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    /**
     * @return list<AmoImportEntityType>
     */
    private function resolveTypes(string $value): array
    {
        $value = trim($value);
        if ($value === '') {
            return AmoImportEntityType::cases();
        }

        $types = [];
        foreach (explode(',', $value) as $code) {
            $code = trim($code);
            if ($code === '') {
                continue;
            }

            $types[] = AmoImportEntityType::from($code);
        }

        return $types;
    }
}
