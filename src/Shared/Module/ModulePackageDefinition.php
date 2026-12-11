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

namespace App\Shared\Module;

/**
 * Build-time package metadata for a module installed as a Composer package.
 */
final readonly class ModulePackageDefinition
{
    /**
     * @param list<string> $slots
     */
    public function __construct(
        public string $name,
        public string $version = '',
        public string $ref = '',
        public string $frontendPackage = '',
        public string $frontendPath = '',
        public string $migrations = '',
        public array $slots = [],
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: (string) ($data['name'] ?? ''),
            version: (string) ($data['version'] ?? ''),
            ref: (string) ($data['ref'] ?? ''),
            frontendPackage: (string) ($data['frontendPackage'] ?? ''),
            frontendPath: (string) ($data['frontendPath'] ?? ''),
            migrations: (string) ($data['migrations'] ?? ''),
            slots: self::stringList($data['slots'] ?? []),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'version' => $this->version,
            'ref' => $this->ref,
            'frontendPackage' => $this->frontendPackage,
            'frontendPath' => $this->frontendPath,
            'migrations' => $this->migrations,
            'slots' => $this->slots,
        ];
    }

    /**
     * @return list<string>
     */
    private static function stringList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $result = [];
        foreach ($value as $item) {
            if (is_string($item) && $item !== '') {
                $result[] = $item;
            }
        }

        return $result;
    }
}
