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

namespace App\Module\Auth\Console;

use App\Module\Auth\Domain\Repository\LoginAttemptRepositoryInterface;
use App\Module\Auth\Domain\Service\LoginRateLimitServiceInterface;
use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function hash;
use function is_string;
use function sprintf;
use function strtolower;
use function trim;

/**
 * Housekeeping rate limiting входа: удаляет попытки старше срока жизни
 * окна (по умолчанию — старше 24 часов, в 96 раз больше окна 15 минут).
 * Опция `--email=` удаляет попытки конкретного e-mail (разблокировка
 * пользователя саппортом).
 */
#[AsCommand(
    name: 'login-attempts:purge',
    description: 'Delete old login attempts (rate limiting housekeeping)',
)]
final class LoginAttemptsPurgeCommand extends Command
{
    /** Хранить попытки дольше окна не нужно — берём сутки. */
    private const RETENTION_SECONDS = 86400;

    public function __construct(
        private readonly LoginRateLimitServiceInterface $rateLimiter,
        private readonly LoginAttemptRepositoryInterface $loginAttempts,
    ) {
        parent::__construct();

        $this->addOption('email', null, InputOption::VALUE_REQUIRED, 'Purge attempts for this e-mail only');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $email = $input->getOption('email');
        if (is_string($email) && $email !== '') {
            $deleted = $this->purgeForEmail($email);
            $output->writeln(sprintf('Login attempts purged for %s: %d', $email, $deleted));

            return Command::SUCCESS;
        }

        $before = (new DateTimeImmutable('now'))
            ->modify('-' . self::RETENTION_SECONDS . ' seconds');
        $deleted = $this->rateLimiter->purgeOlderThan($before);

        $output->writeln(sprintf('Login attempts purged: %d', $deleted));

        return Command::SUCCESS;
    }

    private function purgeForEmail(string $email): int
    {
        return $this->loginAttempts->deleteForEmailHash(hash('sha256', strtolower(trim($email))));
    }
}
