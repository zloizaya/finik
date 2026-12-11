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

namespace App\Module\Module\Infrastructure\Process;

use App\Module\Module\Application\Service\ModulePackageCommandRunnerInterface;
use RuntimeException;
use Symfony\Component\Process\Process;

final readonly class SymfonyProcessCommandRunner implements ModulePackageCommandRunnerInterface
{
    public function run(array $command, ?string $cwd = null): string
    {
        $process = new Process($command, $cwd);
        $process->setTimeout(null);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new RuntimeException(sprintf(
                "Команда завершилась с кодом %d:\n%s\n%s",
                (int) $process->getExitCode(),
                implode(' ', $command),
                trim($process->getErrorOutput() . "\n" . $process->getOutput()),
            ));
        }

        return $process->getOutput();
    }
}
