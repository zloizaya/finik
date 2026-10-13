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

namespace App\Console;

use App\Environment;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Auth\Domain\Service\AuthServiceInterface;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function in_array;

#[AsCommand(
    name: 'user:seed',
    description: 'Seed demo users (admin, manager, accountant)',
)]
final class UserSeedCommand extends Command
{
    /**
     * Демо-пользователи. Порядок ФИО выбран так, чтобы список сортировался как admin, manager, accountant.
     */
    private const USERS = [
        [
            'email' => 'admin@finik.local',
            'password' => 'secret123',
            'role' => 'admin',
            'lastName' => 'Абрамов',
            'firstName' => 'Алексей',
            'middleName' => 'Викторович',
            'phone' => '+7 900 100-10-01',
        ],
        [
            'email' => 'manager@finik.local',
            'password' => 'mng123',
            'role' => 'manager',
            'lastName' => 'Борисов',
            'firstName' => 'Борис',
            'middleName' => 'Борисович',
            'phone' => '+7 900 100-10-02',
        ],
        [
            'email' => 'accountant@finik.local',
            'password' => 'acc123',
            'role' => 'accountant',
            'lastName' => 'Волков',
            'firstName' => 'Виктор',
            'middleName' => 'Владимирович',
            'phone' => '+7 900 100-10-03',
        ],
    ];

    public function __construct(
        private readonly AuthServiceInterface $authService,
        private readonly RbacServiceInterface $rbacService,
        private readonly UserRepositoryInterface $userRepository,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // REPORT #16: демо-учётки только для dev/test — в prod команда отказывает.
        if (Environment::isProd()) {
            $output->writeln('<error>user:seed is dev/test only. In production create users via "yii user:create".</error>');

            return Command::FAILURE;
        }

        $created = 0;

        foreach (self::USERS as $seed) {
            $user = $this->userRepository->findByEmail($seed['email']);

            if ($user === null) {
                $user = $this->authService->createUser($seed['email'], $seed['password']);
                $created++;
            }

            $user->changeProfile($seed['firstName'], $seed['lastName'], $seed['middleName'], $seed['phone']);
            $this->userRepository->save($user);

            $roles = $this->rbacService->getRolesByUser((string) $user->getId());
            if (!in_array($seed['role'], $roles, true)) {
                $this->rbacService->assignRole($seed['role'], (string) $user->getId());
            }
        }

        $output->writeln(\sprintf('Seed users: %d created', $created));

        return Command::SUCCESS;
    }
}
