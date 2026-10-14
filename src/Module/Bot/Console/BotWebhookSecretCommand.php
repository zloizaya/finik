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

use App\Module\Bot\Domain\Enum\BotProvider;
use App\Module\Bot\Domain\Exception\BotProviderNotSupportedException;
use App\Module\Bot\Domain\Service\BotSettingsServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function in_array;

/**
 * Генерация секрета webhook'а без обращения к API мессенджера.
 *
 * Нужна там, где webhook регистрируется вручную (MAX — в бизнес-кабинете),
 * и в функциональных тестах, где реальный мессенджер недоступен:
 * секрет кладётся в настройки, а в URL подставляется администратором.
 */
#[AsCommand(
    name: 'bot:webhook:secret',
    description: 'Generate or set the webhook secret for Telegram/MAX (stored encrypted)',
)]
final class BotWebhookSecretCommand extends Command
{
    public function __construct(
        private BotSettingsServiceInterface $settings,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('provider', InputArgument::REQUIRED, 'telegram или max')
            ->addArgument('secret', InputArgument::OPTIONAL, 'Свой секрет (по умолчанию — сгенерировать)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $providerCode = (string) $input->getArgument('provider');
        if (!in_array($providerCode, BotProvider::values(), true)) {
            $output->writeln(BotProviderNotSupportedException::forCode($providerCode)->getMessage());

            return Command::FAILURE;
        }

        $provider = BotProvider::from($providerCode);
        $given = $input->getArgument('secret');
        $given = $given === null ? '' : (string) $given;

        $secret = $given !== ''
            ? $given
            : $this->settings->generateWebhookSecret($provider);

        if ($given !== '') {
            $this->settings->setWebhookSecret($provider, $given);
        }

        $output->writeln('Секрет webhook' . "'" . 'а ' . $provider->label() . ': ' . $secret);
        $output->writeln('Адрес webhook: <адрес Finik>/bot/webhook/' . $providerCode . '/' . $secret);

        return Command::SUCCESS;
    }
}