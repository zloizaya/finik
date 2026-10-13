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

namespace App\Module\Bot\Console;

use App\Module\Bot\Domain\Repository\BotProcessedUpdateRepositoryInterface;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function is_numeric;
use function max;
use function sprintf;

/**
 * Housekeeping идемпотентности webhook'ов: удаляет записи журнала обработанных
 * обновлений старше срока хранения.
 *
 * Повтор от мессенджера приходит в течение секунд/минут после первого вызова,
 * поэтому хранить журнал вечно не нужно. По умолчанию — 30 суток (в сотни раз
 * больше реального окна ретраев).
 */
#[AsCommand(
    name: 'bot:updates:purge',
    description: 'Delete old processed bot webhook updates (dedup housekeeping)',
)]
final class BotUpdatesPurgeCommand extends Command
{
    /** Хранить журнал дольше месяца не нужно. */
    private const DEFAULT_RETENTION_DAYS = 30;

    /** Защита от `--days=0` и отрицательных значений. */
    private const MIN_RETENTION_DAYS = 1;

    public function __construct(
        private readonly BotProcessedUpdateRepositoryInterface $processedUpdates,
    ) {
        parent::__construct();

        $this->addOption(
            'days',
            null,
            InputOption::VALUE_REQUIRED,
            'Retention period in days (default: ' . self::DEFAULT_RETENTION_DAYS . ')',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $days = self::DEFAULT_RETENTION_DAYS;

        $rawDays = $input->getOption('days');
        if (is_numeric($rawDays)) {
            $days = max(self::MIN_RETENTION_DAYS, (int) $rawDays);
        }

        $before = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->modify('-' . $days . ' days');

        $deleted = $this->processedUpdates->deleteOlderThan($before);

        $output->writeln(sprintf('Bot processed updates purged (older than %d days): %d', $days, $deleted));

        return Command::SUCCESS;
    }
}
