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

use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Auth\Domain\Service\AuthServiceInterface;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function is_string;

#[AsCommand(
    name: 'user:create',
    description: 'Create a user (email, password, optional role and profile)',
)]
final class UserCreateCommand extends Command
{
    public function __construct(
        private readonly AuthServiceInterface $authService,
        private readonly RbacServiceInterface $rbacService,
        private readonly UserRepositoryInterface $userRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'User email (identifier)')
            ->addArgument('password', InputArgument::REQUIRED, 'User password')
            ->addArgument('role', InputArgument::OPTIONAL, 'Role to assign')
            ->addOption('firstName', null, InputOption::VALUE_REQUIRED, 'First name')
            ->addOption('lastName', null, InputOption::VALUE_REQUIRED, 'Last name')
            ->addOption('middleName', null, InputOption::VALUE_REQUIRED, 'Middle name')
            ->addOption('phone', null, InputOption::VALUE_REQUIRED, 'Phone');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $email = (string) $input->getArgument('email');
        $password = (string) $input->getArgument('password');
        $role = $input->getArgument('role');

        $existing = $this->userRepository->findByEmail($email);
        if ($existing !== null) {
            $user = $existing;
            $output->writeln('User already exists: id=' . (string) $user->getId() . ', email=' . $user->getEmail());
        } else {
            $user = $this->authService->createUser($email, $password);
            $output->writeln('User created: id=' . (string) $user->getId() . ', email=' . $user->getEmail());
        }

        $firstName = $this->stringOption($input, 'firstName');
        $lastName = $this->stringOption($input, 'lastName');
        $middleName = $this->stringOption($input, 'middleName');
        $phone = $this->stringOption($input, 'phone');

        if ($firstName !== null || $lastName !== null || $middleName !== null || $phone !== null) {
            $user->changeProfile($firstName, $lastName, $middleName, $phone);
            $this->userRepository->save($user);
            $output->writeln('Profile updated.');
        }

        if (is_string($role) && $role !== '') {
            $this->rbacService->assignRole($role, (string) $user->getId());
            $output->writeln('Role assigned: ' . $role);
        }

        return Command::SUCCESS;
    }

    private function stringOption(InputInterface $input, string $name): ?string
    {
        $value = $input->getOption($name);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
