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

namespace App\Module\Settings\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Settings\Domain\Entity\Setting;
use App\Module\Settings\Domain\Enum\SettingKey;
use App\Module\Settings\Domain\Exception\SettingInvalidValueException;
use App\Module\Settings\Domain\Exception\UnknownSettingKeyException;
use App\Module\Settings\Domain\Repository\SettingRepositoryInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Shared\Event\BusinessEvent;
use Psr\EventDispatcher\EventDispatcherInterface;

use function array_map;
use function in_array;
use function is_numeric;
use function preg_match;
use function strtoupper;

final class SettingsService implements SettingsServiceInterface
{
    private const ENTITY_TYPE = 'setting';
    private const FUND_SAFETY_RATIO_KEY = 'fund.safety_ratio';
    private const DEFAULT_FUND_SAFETY_RATIO = 300;

    public function __construct(
        private readonly SettingRepositoryInterface $settingRepository,
        private readonly AuditServiceInterface $auditService,
        private readonly ?EventDispatcherInterface $events = null,
    ) {}

    public function getVatRate(): int
    {
        $rate = $this->get(SettingKey::VatRate->value);

        return (int) $rate;
    }

    public function setVatRate(int $rate): void
    {
        $this->set(SettingKey::VatRate->value, $rate);
    }

    public function getDefaultCurrency(): string
    {
        $currency = $this->get(SettingKey::DefaultCurrency->value);

        return (string) $currency;
    }

    public function setDefaultCurrency(string $currency): void
    {
        $this->set(SettingKey::DefaultCurrency->value, $currency);
    }

    public function getExportFormat(): string
    {
        $format = $this->get(SettingKey::ExportFormat->value);

        return (string) $format;
    }

    public function setExportFormat(string $format): void
    {
        $this->set(SettingKey::ExportFormat->value, $format);
    }

    /**
     * Порог предупреждения бюджета для светофора заявок (процент лимита).
     */
    public function getBudgetWarningThreshold(): int
    {
        $threshold = $this->get(SettingKey::BudgetWarningThreshold->value);

        return (int) $threshold;
    }

    /**
     * Правила ретро-разбора НДС (JSON-объект): приоритет источников и явные правила.
     *
     * @return array<string, mixed>
     */
    public function getVatRetroRules(): array
    {
        $raw = $this->get(SettingKey::VatRetroRules->value);

        $decoded = json_decode((string) $raw, true);

        if (!is_array($decoded)) {
            // Повреждённый оверрайд не должен ронять анализ — откат к дефолту.
            $decoded = json_decode(SettingKey::DEFAULT_VAT_RETRO_RULES, true);
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    public function has(string $key): bool
    {
        return SettingKey::tryFrom($key) !== null;
    }

    public function get(string $key): int|string
    {
        if ($key === self::FUND_SAFETY_RATIO_KEY) {
            $setting = $this->settingRepository->findByKey($key);

            return $setting === null
                ? self::DEFAULT_FUND_SAFETY_RATIO
                : $this->parseInt($setting->getValue());
        }

        $settingKey = $this->resolveKey($key);

        $setting = $this->settingRepository->findByKey($settingKey->value);

        if ($setting === null) {
            return $settingKey->default();
        }

        return $settingKey->isInt()
            ? $this->parseInt($setting->getValue())
            : $setting->getValue();
    }

    public function set(string $key, int|string $value): void
    {
        $settingKey = $this->resolveKey($key);
        $this->validateValue($settingKey, $value);

        $stored = (string) $value;

        $setting = $this->settingRepository->findByKey($settingKey->value);
        $oldValue = $setting?->getValue() ?? (string) $settingKey->default();

        if ($setting === null) {
            $setting = new Setting($settingKey->value, $stored);
        } else {
            $setting->changeValue($stored);
        }

        $this->settingRepository->save($setting);

        $this->auditService->log(
            self::ENTITY_TYPE,
            $settingKey->value,
            AuditAction::Update,
            null,
            ['value' => ['from' => $oldValue, 'to' => $stored]],
        );

        if (
            $settingKey === SettingKey::PayrollDefaultNdflPayer
            && $this->events !== null
        ) {
            $this->events->dispatch(new BusinessEvent(
                'payroll.default_ndfl_payer.changed',
                ['ndflPayer' => $stored, 'oldNdflPayer' => $oldValue],
                'payroll-default-ndfl-payer:' . $oldValue . ':' . $stored,
            ));
        }
    }

    public function reset(string $key): void
    {
        $settingKey = $this->resolveKey($key);

        $setting = $this->settingRepository->findByKey($settingKey->value);

        if ($setting !== null) {
            $oldValue = $setting->getValue();
            $this->settingRepository->delete($setting);

            $default = (string) $settingKey->default();
            $this->auditService->log(
                self::ENTITY_TYPE,
                $settingKey->value,
                AuditAction::Update,
                null,
                [
                    'value' => [
                        'from' => $oldValue,
                        'to' => $default,
                    ],
                ],
            );

            if (
                $settingKey === SettingKey::PayrollDefaultNdflPayer
                && $this->events !== null
            ) {
                $this->events->dispatch(new BusinessEvent(
                    'payroll.default_ndfl_payer.changed',
                    ['ndflPayer' => $default, 'oldNdflPayer' => $oldValue],
                    'payroll-default-ndfl-payer:' . $oldValue . ':' . $default,
                ));
            }
        }
    }

    public function all(): array
    {
        return array_map(
            fn(SettingKey $key): array => [
                'key' => $key->value,
                'label' => $key->label(),
                'type' => $key->type(),
                'default' => $key->default(),
                'value' => $this->resolveValue($key),
            ],
            SettingKey::cases(),
        );
    }

    public function describe(string $key): array
    {
        $settingKey = $this->resolveKey($key);

        return [
            'key' => $settingKey->value,
            'label' => $settingKey->label(),
            'type' => $settingKey->type(),
            'default' => $settingKey->default(),
            'value' => $this->resolveValue($settingKey),
        ];
    }

    private function resolveValue(SettingKey $key): int|string
    {
        $setting = $this->settingRepository->findByKey($key->value);

        if ($setting === null) {
            return $key->default();
        }

        return $key->isInt() ? $this->parseInt($setting->getValue()) : $setting->getValue();
    }

    private function resolveKey(string $key): SettingKey
    {
        $settingKey = SettingKey::tryFrom($key);

        if ($settingKey === null) {
            throw UnknownSettingKeyException::forKey($key);
        }

        return $settingKey;
    }

    private function validateValue(SettingKey $key, int|string $value): void
    {
        if ($key === SettingKey::VatRate) {
            if (!is_numeric($value) || (string) (int) $value !== trim((string) $value) || (int) $value < 0 || (int) $value > 100) {
                throw SettingInvalidValueException::forKey($key->value, 'must be an integer between 0 and 100');
            }

            return;
        }

        if ($key->isInt()) {
            if (!is_numeric($value) || (int) $value <= 0) {
                throw SettingInvalidValueException::forKey($key->value, 'must be a positive integer');
            }

            return;
        }

        if ($key === SettingKey::VatRetroRules) {
            // json_decode без assoc: объект → stdClass, JSON-массив → array.
            if (!is_object(json_decode((string) $value))) {
                throw SettingInvalidValueException::forKey($key->value, 'must be a JSON object');
            }

            return;
        }

        if ($key === SettingKey::DividendSafeRatio) {
            // Доля (0; 1] — сравнение через float допустимо: это валидация
            // конфигурации, а не денежная арифметика (см. SettingKey).
            if (!is_numeric($value) || (float) $value <= 0 || (float) $value > 1) {
                throw SettingInvalidValueException::forKey($key->value, 'must be a number in (0, 1]');
            }

            return;
        }

        if ($key === SettingKey::ExportFormat && !in_array(
            strtoupper((string) $value),
            array_map(
                static fn(string $format): string => strtoupper($format),
                SettingKey::EXPORT_FORMATS,
            ),
            true,
        )) {
            throw SettingInvalidValueException::forKey(
                $key->value,
                'must be one of: ' . implode(', ', SettingKey::EXPORT_FORMATS),
            );
        }

        if ($key === SettingKey::DefaultCurrency && preg_match('/^[A-Z]{3}$/', (string) $value) !== 1) {
            throw SettingInvalidValueException::forKey(
                $key->value,
                'must be a 3-letter ISO currency code (e.g. RUB)',
            );
        }

        if ($key === SettingKey::CrmDefaultCurrency
            && (string) $value !== ''
            && preg_match('/^[A-Z]{3}$/', strtoupper((string) $value)) !== 1
        ) {
            throw SettingInvalidValueException::forKey(
                $key->value,
                'must be empty or a 3-letter ISO currency code (e.g. RUB)',
            );
        }

        if ($key === SettingKey::PaymentExecutionDefaultChannel && !in_array(
            (string) $value,
            SettingKey::PAYMENT_EXECUTION_CHANNELS,
            true,
        )) {
            throw SettingInvalidValueException::forKey(
                $key->value,
                'must be one of: ' . implode(', ', SettingKey::PAYMENT_EXECUTION_CHANNELS),
            );
        }

        if ($key === SettingKey::OneCWebhookUrl && (string) $value !== ''
            && preg_match('#^https?://#i', (string) $value) !== 1) {
            throw SettingInvalidValueException::forKey($key->value, 'must be an empty string or an http(s) URL');
        }

        if (in_array($key, [SettingKey::CrmManagersSeeOnlyOwnDeals, SettingKey::DocumentStampSignature], true) && !in_array((string) $value, ['0', '1'], true)) {
            throw SettingInvalidValueException::forKey($key->value, 'must be "0" or "1"');
        }

        if ($key === SettingKey::PayrollAmountDisplay && !in_array((string) $value, SettingKey::PAYROLL_AMOUNT_DISPLAY_MODES, true)) {
            throw SettingInvalidValueException::forKey($key->value, 'must be one of: ' . implode(', ', SettingKey::PAYROLL_AMOUNT_DISPLAY_MODES));
        }

        if ($key === SettingKey::PayrollDefaultNdflPayer && !in_array((string) $value, SettingKey::PAYROLL_NDFL_PAYERS, true)) {
            throw SettingInvalidValueException::forKey($key->value, 'must be one of: ' . implode(', ', SettingKey::PAYROLL_NDFL_PAYERS));
        }

        if ($key === SettingKey::PayrollDefaultPayoutFrequency && !in_array((string) $value, SettingKey::PAYROLL_PAYOUT_FREQUENCIES, true)) {
            throw SettingInvalidValueException::forKey($key->value, 'must be one of: ' . implode(', ', SettingKey::PAYROLL_PAYOUT_FREQUENCIES));
        }

        if ($key === SettingKey::PayrollDefaultPaymentDay && ($value < 1 || $value > 31)) {
            throw SettingInvalidValueException::forKey($key->value, 'must be between 1 and 31');
        }

        if ($key === SettingKey::PayrollDefaultPaymentDay2 && ($value < 1 || $value > 31)) {
            throw SettingInvalidValueException::forKey($key->value, 'must be between 1 and 31');
        }

        if ($key === SettingKey::PayrollDefaultPaymentWeekday && ($value < 1 || $value > 7)) {
            throw SettingInvalidValueException::forKey($key->value, 'must be between 1 and 7');
        }
    }

    private function parseInt(string $value): int
    {
        return (int) $value;
    }
}
