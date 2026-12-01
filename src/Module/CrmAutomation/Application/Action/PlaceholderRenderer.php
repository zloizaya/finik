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

namespace App\Module\CrmAutomation\Application\Action;

use App\Module\CrmAutomation\Domain\Action\ActionContext;
use App\Module\CrmAutomation\Domain\Condition\EntityFieldCatalog;

use function array_key_exists;
use function explode;
use function is_scalar;
use function number_format;
use function preg_replace_callback;
use function str_replace;
use function trim;

/**
 * Подстановка плейсхолдеров `{entity.number}`, `{entity.amount}`,
 * `{counterparty.name}`, `{user.fullName}` в тексты комментариев/писем.
 *
 * Неизвестные плейсхолдеры остаются как есть: это лучше, чем потерять текст.
 * Денежные поля (тип money) форматируются в рубли с копейками.
 */
final readonly class PlaceholderRenderer
{
    public function render(string $template, ActionContext $context): string
    {
        return (string) preg_replace_callback(
            '/\{([a-zA-Z0-9_.]+)\}/',
            function (array $matches) use ($context): string {
                $value = $this->resolve($matches[1], $context);

                return $value === null ? $matches[0] : $value;
            },
            $template,
        );
    }

    /**
     * @return array<array-key, mixed>
     */
    public function renderArray(array $values, ActionContext $context): array
    {
        $result = [];
        foreach ($values as $key => $value) {
            $result[$key] = is_string($value)
                ? $this->render($value, $context)
                : (is_array($value) ? $this->renderArray($value, $context) : $value);
        }

        return $result;
    }

    private function resolve(string $path, ActionContext $context): ?string
    {
        [$scope, $rest] = array_pad(explode('.', $path, 2), 2, '');

        return match ($scope) {
            'entity' => $this->entityValue($rest, $context),
            'counterparty' => $this->mapValue('counterparty', $rest, $context),
            'user' => $this->mapValue('user', $rest, $context),
            'rule' => $this->mapValue('rule', $rest, $context),
            'output', 'outputs', 'previous', 'action' => $this->outputValue($rest, $context),
            default => null,
        };
    }

    private function entityValue(string $path, ActionContext $context): ?string
    {
        $value = $this->lookup($context->after, $path);
        if ($value === null && $context->entityId > 0 && $path === 'id') {
            $value = $context->entityId;
        }

        if (!is_scalar($value)) {
            return null;
        }

        $definition = EntityFieldCatalog::field($context->entity, $path);
        if ($definition !== null && $definition->type === EntityFieldCatalog::TYPE_MONEY) {
            return $this->formatMoney((int) $value);
        }

        return (string) $value;
    }

    private function mapValue(string $scope, string $path, ActionContext $context): ?string
    {
        $map = $context->related[$scope] ?? [];
        if (!is_array($map)) {
            return null;
        }

        if ($path === '' && isset($map['name'])) {
            return (string) $map['name'];
        }

        $value = $this->lookup($map, $path);

        return $value === null || !is_scalar($value) ? null : (string) $value;
    }

    private function outputValue(string $path, ActionContext $context): ?string
    {
        $value = $this->lookup($context->outputs, $path);

        return $value === null || !is_scalar($value) ? null : (string) $value;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function lookup(array $data, string $path): mixed
    {
        if ($path === '') {
            return null;
        }

        if (array_key_exists($path, $data)) {
            return $data[$path];
        }

        $cursor = $data;
        foreach (explode('.', $path) as $segment) {
            if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
                return null;
            }
            $cursor = $cursor[$segment];
        }

        return $cursor;
    }

    private function formatMoney(int $kopecks): string
    {
        return str_replace(
            [',', '.'],
            [' ', ','],
            number_format($kopecks / 100, 2, '.', ','),
        );
    }
}
