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

use App\Module\Deal\Domain\Repository\DealContactRepositoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function count;
use function implode;
use function max;

/**
 * Диагностика связей `deal_contacts`: какие сделки остались без контактов
 * и какие контакты не привязаны ни к одной сделке.
 */
#[AsCommand(
    name: 'crm:amocrm:verify-links',
    description: 'Показать сделки без контактов и контакты без сделок',
)]
final class AmoVerifyLinksCommand extends Command
{
    public function __construct(private readonly DealContactRepositoryInterface $dealContacts)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Сколько id показать в каждой выборке', '50')
            ->addOption(
                'only',
                null,
                InputOption::VALUE_REQUIRED,
                'Что проверить: deals, contacts или both',
                'both',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $limit = max(1, (int) $input->getOption('limit'));
        $only = (string) $input->getOption('only');
        if ($only !== 'deals' && $only !== 'contacts' && $only !== 'both') {
            $output->writeln('<error>Неизвестное значение --only: ' . $only . '</error>');

            return Command::FAILURE;
        }

        $table = new Table($output);
        $table->setHeaders(['Проверка', 'Количество', 'ID']);

        if ($only === 'deals' || $only === 'both') {
            $ids = $this->dealContacts->findDealIdsWithoutContacts($limit);
            $table->addRow(['Сделки без контактов', (string) count($ids), implode(', ', $ids) ?: '—']);
        }
        if ($only === 'contacts' || $only === 'both') {
            $ids = $this->dealContacts->findContactIdsWithoutDeals($limit);
            $table->addRow(['Контакты без сделок', (string) count($ids), implode(', ', $ids) ?: '—']);
        }

        $table->render();

        return Command::SUCCESS;
    }
}
