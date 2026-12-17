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

namespace App\Module\Imbox\Console;

use App\Module\Imbox\Application\Dto\ImboxChatCsvImportOptions;
use App\Module\Imbox\Application\Service\ImboxChatCsvImportService;
use JsonException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

use function file_get_contents;
use function is_array;
use function is_file;
use function is_string;
use function json_decode;
use function sprintf;

#[AsCommand(
    name: 'imbox:import-chats',
    description: 'Импорт исторических чатов из CSV-выгрузки amoCRM в Imbox',
)]
final class ImboxImportChatsCommand extends Command
{
    public function __construct(private readonly ImboxChatCsvImportService $importer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('file', null, InputOption::VALUE_REQUIRED, 'Путь к CSV-файлу')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Только проверить и показать итоги, без записи')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Максимум бесед для пилота (0 — все)', '0')
            ->addOption('status', null, InputOption::VALUE_REQUIRED, 'Статус новых бесед: closed, auto, open, needs_reply, no_reply_needed', 'closed')
            ->addOption('force-status', null, InputOption::VALUE_NONE, 'Перезаписать статус существующих бесед')
            ->addOption('include-empty', null, InputOption::VALUE_NONE, 'Импортировать сообщения без текста и медиа')
            ->addOption('account-id', null, InputOption::VALUE_REQUIRED, 'account_id amoCRM (по умолчанию из подключения)')
            ->addOption('responsible-map', null, InputOption::VALUE_REQUIRED, 'JSON-файл вида {"Имя": finikUserId}')
            ->addOption('backfill-responsible', null, InputOption::VALUE_NONE, 'Только обновить ответственных у уже импортированных бесед')
            ->addOption('skip-downloads', null, InputOption::VALUE_NONE, 'Не скачивать вложения из amoCRM, сохранить только ссылки')
            ->addOption('stop-on-error', null, InputOption::VALUE_NONE, 'Остановиться на первой ошибке беседы');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $file = $input->getOption('file');
        if (!is_string($file) || trim($file) === '') {
            $output->writeln('<error>Укажите --file=путь/к/файлу.csv</error>');

            return Command::FAILURE;
        }

        try {
            $options = new ImboxChatCsvImportOptions(
                dryRun: (bool) $input->getOption('dry-run'),
                limit: max(0, (int) $input->getOption('limit')),
                status: (string) $input->getOption('status'),
                forceStatus: (bool) $input->getOption('force-status'),
                includeEmpty: (bool) $input->getOption('include-empty'),
                accountId: $this->stringOption($input, 'account-id'),
                responsibleMap: $this->responsibleMap($this->stringOption($input, 'responsible-map')),
                backfillResponsible: (bool) $input->getOption('backfill-responsible'),
                stopOnError: (bool) $input->getOption('stop-on-error'),
                downloadAttachments: !(bool) $input->getOption('skip-downloads'),
            );

            $result = $this->importer->import($file, $options);
        } catch (Throwable $exception) {
            $output->writeln('<error>' . $exception->getMessage() . '</error>');

            return Command::FAILURE;
        }

        if ($options->dryRun) {
            $output->writeln('<comment>DRY RUN: изменения не записаны.</comment>');
        }

        $output->writeln(sprintf('Строк в CSV: %d', $result->rows));
        $output->writeln(sprintf('Бесед: %d', $result->talks));
        $output->writeln(sprintf(
            'Беседы: создано=%d обновлено=%d',
            $result->conversationsCreated,
            $result->conversationsUpdated,
        ));
        $output->writeln(sprintf(
            'Сообщения: создано=%d обновлено=%d',
            $result->messagesCreated,
            $result->messagesUpdated,
        ));
        $output->writeln(sprintf(
            'Участники: создано=%d обновлено=%d',
            $result->participantsCreated,
            $result->participantsUpdated,
        ));
        $output->writeln(sprintf(
            'Сделки: найдено=%d не найдено=%d; контакты найдено=%d',
            $result->dealsResolved,
            $result->dealsUnresolved,
            $result->contactsResolved,
        ));
        $output->writeln(sprintf(
            'Ответственные: найдено=%d не найдено=%d',
            $result->responsibleResolved,
            $result->responsibleUnresolved,
        ));
        $output->writeln(sprintf('Пропущено пустых сообщений: %d', $result->skippedEmpty));
        $output->writeln(sprintf(
            'Вложения: найдено=%d скачано=%d пропущено=%d ошибок=%d',
            $result->attachmentsFound,
            $result->attachmentsDownloaded,
            $result->attachmentsSkipped,
            $result->attachmentsFailed,
        ));

        if ($result->channels !== []) {
            $output->writeln('Каналы: ' . $this->pairs($result->channels));
        }
        if ($result->unmatchedResponsible !== []) {
            $output->writeln('<comment>Не сопоставлены ответственные:</comment> ' . $this->pairs($result->unmatchedResponsible));
        }
        if ($result->unresolvedDeals !== []) {
            $output->writeln('<comment>Не сопоставлены сделки:</comment> ' . $this->pairs($result->unresolvedDeals));
        }
        foreach ($result->errors as $error) {
            $output->writeln('<error>' . $error . '</error>');
        }
        foreach ($result->attachmentErrors as $error) {
            $output->writeln('<comment>' . $error . '</comment>');
        }

        if ($result->errors !== [] && $options->stopOnError) {
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    private function stringOption(InputInterface $input, string $name): ?string
    {
        $value = $input->getOption($name);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * @return array<string, int>
     */
    private function responsibleMap(?string $file): array
    {
        if ($file === null) {
            return [];
        }
        if (!is_file($file)) {
            throw new \RuntimeException('Файл ответственных не найден: ' . $file);
        }

        try {
            $decoded = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new \RuntimeException('Не удалось разобрать JSON ответственных: ' . $exception->getMessage());
        }

        if (!is_array($decoded)) {
            throw new \RuntimeException('JSON ответственных должен быть объектом {"Имя": id}.');
        }

        $map = [];
        foreach ($decoded as $name => $userId) {
            if (is_string($name) && is_int($userId) && $userId > 0) {
                $map[$name] = $userId;
            }
        }

        return $map;
    }

    /**
     * @param array<string, int> $values
     */
    private function pairs(array $values): string
    {
        $parts = [];
        foreach ($values as $key => $value) {
            $parts[] = $key . '=' . $value;
        }

        return implode(', ', $parts);
    }
}
