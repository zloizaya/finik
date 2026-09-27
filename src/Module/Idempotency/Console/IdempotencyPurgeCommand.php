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

namespace App\Module\Idempotency\Console;

use App\Module\Idempotency\Domain\Service\IdempotencyServiceInterface;
use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

/**
 * Housekeeping идемпотентности: удаляет ключи, у которых истёк срок жизни
 * (по умолчанию TTL записи — 24 часа). Освободившийся ключ можно использовать снова.
 */
#[AsCommand(
    name: 'idempotency:purge',
    description: 'Delete expired idempotency keys',
)]
final class IdempotencyPurgeCommand extends Command
{
    public function __construct(
        private readonly IdempotencyServiceInterface $idempotencyService,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $deleted = $this->idempotencyService->purgeExpired(new DateTimeImmutable());

        $output->writeln(sprintf('Idempotency keys purged: %d', $deleted));

        return Command::SUCCESS;
    }
}
