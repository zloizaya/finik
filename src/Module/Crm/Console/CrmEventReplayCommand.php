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

use App\Module\Crm\Domain\Enum\CrmEventType;
use App\Module\Crm\Domain\Enum\CrmProvider;
use App\Module\Crm\Domain\Repository\CrmEventRepositoryInterface;
use App\Module\Crm\Domain\Service\CrmEventProcessorInterface;
use App\Module\Crm\Domain\ValueObject\CrmWebhookEvent;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function json_encode;

use const JSON_PRETTY_PRINT;
use const JSON_UNESCAPED_UNICODE;

/**
 * Повторная обработка сохранённого CRM-события (например, после `failed`).
 */
#[AsCommand(
    name: 'crm:event:replay',
    description: 'Replay a stored CRM event by id',
)]
final class CrmEventReplayCommand extends Command
{
    public function __construct(
        private readonly CrmEventRepositoryInterface $events,
        private readonly CrmEventProcessorInterface $processor,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('id', InputArgument::REQUIRED, 'Идентификатор события (crm_events.id)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $id = (int) $input->getArgument('id');

        $event = $this->events->findById($id);
        if ($event === null) {
            $output->writeln('<error>Событие #' . $id . ' не найдено.</error>');

            return Command::FAILURE;
        }

        $normalized = new CrmWebhookEvent(
            CrmProvider::from($event->getProvider()),
            CrmEventType::from($event->getEventType()),
            $event->getExternalId(),
            $event->getAmount(),
            $event->getCurrency() ?? 'RUB',
            $event->getCounterpartyName(),
            $event->getCounterpartyEmail(),
            $event->getCounterpartyPhone(),
            $event->getCounterpartyInn(),
            $event->getDealName(),
            $event->getClosesAt(),
        );

        $result = $this->processor->process($normalized, $event);

        $output->writeln((string) json_encode(
            $result->toArray(),
            JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT,
        ));

        return Command::SUCCESS;
    }
}
