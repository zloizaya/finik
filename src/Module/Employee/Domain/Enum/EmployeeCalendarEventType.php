<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Enum;

/**
 * Типы событий календаря кадровых событий.
 */
enum EmployeeCalendarEventType: string
{
    case BIRTHDAY = 'birthday';
    case WORK_ANNIVERSARY = 'work_anniversary';
    case PROBATION_END = 'probation_end';
    case CONTRACT_END = 'contract_end';
    case DOCUMENT_EXPIRING = 'document_expiring';
    case CERTIFICATION_EXPIRING = 'certification_expiring';
    case CONSENT_EXPIRING = 'consent_expiring';
    case ABSENCE = 'absence';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $case): string => $case->value,
            self::cases(),
        );
    }

    public function label(): string
    {
        return match ($this) {
            self::BIRTHDAY => 'День рождения',
            self::WORK_ANNIVERSARY => 'Годовщина работы',
            self::PROBATION_END => 'Конец испытательного срока',
            self::CONTRACT_END => 'Окончание договора',
            self::DOCUMENT_EXPIRING => 'Истекает документ',
            self::CERTIFICATION_EXPIRING => 'Истекает сертификация',
            self::CONSENT_EXPIRING => 'Истекает согласие',
            self::ABSENCE => 'Отсутствие',
        };
    }
}
