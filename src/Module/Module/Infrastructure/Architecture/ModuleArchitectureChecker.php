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

namespace App\Module\Module\Infrastructure\Architecture;

use App\Module\Module\Domain\ValueObject\ModuleArchitectureViolation;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function file_get_contents;
use function explode;
use function preg_match;
use function preg_match_all;
use function preg_replace;
use function sort;
use function sprintf;
use function strlen;
use function str_starts_with;
use function substr;
use function substr_count;
use function usort;

use const PREG_OFFSET_CAPTURE;
use const PREG_SET_ORDER;

/**
 * Проверяет compile-time-границы модулей по use-импортам.
 *
 * Правила:
 * - Domain может импортировать только свой модуль и Shared.
 * - Application не может импортировать чужой Infrastructure.
 * - Infrastructure и Api не могут импортировать чужой Infrastructure.
 */
final readonly class ModuleArchitectureChecker
{
    /**
     * @return list<ModuleArchitectureViolation>
     */
    public function check(string $sourceRoot): array
    {
        $sourceRoot = rtrim($sourceRoot, '/');
        if (!is_dir($sourceRoot)) {
            return [];
        }

        $violations = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceRoot, FilesystemIterator::SKIP_DOTS),
        );

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $path = $file->getPathname();
            $relativeFile = str_starts_with($path, $sourceRoot . '/')
                ? substr($path, strlen($sourceRoot) + 1)
                : $path;

            if (preg_match('#^([^/]+)/(Domain|Application|Infrastructure|Api)/#', $relativeFile, $pathMatch) !== 1) {
                continue;
            }

            $module = $pathMatch[1];
            $layer = $pathMatch[2];

            $contents = file_get_contents($path);
            if ($contents === false) {
                continue;
            }

            $matched = preg_match_all(
                '/^use\s+App\\\\Module\\\\([^\\\\]+)\\\\([^;]+);/m',
                $contents,
                $matches,
                PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
            );
            if ($matched === false || $matched === 0) {
                continue;
            }

            foreach ($matches as $match) {
                $importedModule = $match[1][0];
                $importedClass = preg_replace('/\s+as\s+\w+$/i', '', $match[2][0]);
                if ($importedClass === null) {
                    continue;
                }

                $importedLayer = explode('\\', $importedClass)[0];
                if (!$this->isViolation($layer, $module, $importedModule, $importedLayer)) {
                    continue;
                }

                $offset = $match[0][1];
                $violations[] = new ModuleArchitectureViolation(
                    $layer,
                    $module,
                    $importedModule,
                    'App\\Module\\' . $importedModule . '\\' . $importedClass,
                    $relativeFile,
                    substr_count(substr($contents, 0, $offset), "\n") + 1,
                );
            }
        }

        usort(
            $violations,
            static fn (ModuleArchitectureViolation $a, ModuleArchitectureViolation $b): int => [
                $a->layer,
                $a->module,
                $a->file,
                $a->line,
            ] <=> [
                $b->layer,
                $b->module,
                $b->file,
                $b->line,
            ],
        );

        /** @var list<ModuleArchitectureViolation> $violations */
        return $violations;
    }

    private function isViolation(
        string $layer,
        string $module,
        string $importedModule,
        string $importedLayer,
    ): bool {
        $foreign = $importedModule !== $module;

        return match ($layer) {
            'Domain' => $foreign || $importedLayer !== 'Domain',
            'Application', 'Infrastructure', 'Api' => $foreign && $importedLayer === 'Infrastructure',
            default => false,
        };
    }
}
