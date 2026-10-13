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

use App\Module\Bot\Application\Service\BotProviderRegistry;
use App\Module\Bot\Domain\Enum\BotProvider;
use App\Module\Bot\Domain\Exception\BotProviderNotSupportedException;
use App\Module\Bot\Domain\Service\BotSettingsServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

/**
 * Регистрация webhook'а мессенджера: генерирует секрет и вызывает setWebhook.
 *
 * Адрес webhook'а берётся из `--url` либо `APP_URL` (переменная окружения).
 * URL доступен мессенджеру только снаружи, поэтому в docker-compose это
 * публичный адрес сервиса, а не `http://app/...`.
 */
#[AsCommand(
    name: 'bot:webhook:setup',
    description: 'Register bot webhook for Telegram/MAX (generates a secret)',
)]
final class BotWebhookSetupCommand extends Command
{
    public function __construct(
        private BotProviderRegistry $providers,
        private BotSettingsServiceInterface $settings,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('provider', InputArgument::REQUIRED, 'telegram или max')
            ->addOption('url', null, InputOption::VALUE_REQUIRED, 'Публичный адрес Finik (по умолчанию — APP_URL)')
            ->addOption('secret', null, InputOption::VALUE_REQUIRED, 'Секрет webhook\'а (по умолчанию — сгенерировать)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $providerCode = (string) $input->getArgument('provider');
        if (!$this->providers->has($providerCode)) {
            $output->writeln(BotProviderNotSupportedException::forCode($providerCode)->getMessage());

            return Command::FAILURE;
        }

        $baseUrl = (string) ($input->getOption('url') ?: $this->envUrl());
        if ($baseUrl === '') {
            $output->writeln('<error>Не задан адрес: передайте --url или APP_URL.</error>');

            return Command::FAILURE;
        }

        $provider = $this->providers->get($providerCode);
        $botProvider = BotProvider::from($providerCode);

        $secret = (string) ($input->getOption('secret') ?: $this->settings->generateWebhookSecret($botProvider));

        $webhookUrl = sprintf('%s/bot/webhook/%s/%s', rtrim($baseUrl, '/'), $providerCode, $secret);

        try {
            $provider->setWebhook($webhookUrl, $secret);
        } catch (\Throwable $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }

        $this->settings->setEnabled($botProvider, true);

        $output->writeln('Webhook зарегистрирован: ' . $webhookUrl);
        $output->writeln('Бот включён. Секрет сохранён в настройках (в открытом виде не показываем).');

        return Command::SUCCESS;
    }

    private function envUrl(): string
    {
        $url = getenv('APP_URL');

        return $url === false ? '' : trim($url);
    }
}