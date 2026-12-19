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

namespace App\Module\Notification\Application\Service;

use App\Module\Notification\Domain\Enum\NotificationEvent;
use App\Shared\Domain\Money\MoneyFormatter;
use App\Shared\Event\BusinessEvent;
use DateTimeImmutable;

use function strtr;

/**
 * Формирование текста уведомления по бизнес-событию.
 *
 * Тема правила может переопределить заголовок шаблоном с плейсхолдерами
 * (`{budgetName}`, `{percent}` …) — неизвестные плейсхолдеры заменяются
 * на пустую строку, чтобы письмо не содержало сырых фигурных скобок.
 */
final class NotificationMessageFactory
{
    /**
     * @return array{subject: string, body: string}
     */
    public function build(BusinessEvent $event, ?string $subjectTemplate = null): array
    {
        $name = $event->getName();
        $default = match (NotificationEvent::tryFrom($name)) {
            NotificationEvent::BUDGET_THRESHOLD => $this->budgetThreshold($event),
            NotificationEvent::INVOICE_OVERDUE => $this->invoiceOverdue($event),
            NotificationEvent::BALANCE_LOW => $this->balanceLow($event),
            NotificationEvent::SCHEDULED_DUE => $this->scheduledDue($event),
            NotificationEvent::CONTRACT_EXPIRING => $this->contractExpiring($event),
            NotificationEvent::PAYMENT_REQUEST_PENDING => $this->paymentRequestPending($event),
            NotificationEvent::BALANCE_FORECAST_RISK => $this->balanceForecastRisk($event),
            NotificationEvent::ANOMALY_DETECTED => $this->anomalyDetected($event),
            NotificationEvent::TAX_OBLIGATION_OVERDUE => $this->taxObligationOverdue($event),
            NotificationEvent::TASK_OVERDUE => ['subject' => 'Задача просрочена', 'body' => sprintf('Задача «%s» просрочена (срок %s).', $event->getString('title') ?? '—', $event->getString('dueDate') ?? '—')],
            NotificationEvent::TASK_DUE_SOON => ['subject' => 'Скоро срок задачи', 'body' => sprintf('Задача «%s» — срок %s.', $event->getString('title') ?? '—', $event->getString('dueDate') ?? '—')],
            NotificationEvent::EMPLOYEE_DOCUMENT_EXPIRING => $this->employeeDocumentExpiring($event),
            NotificationEvent::EMPLOYEE_CONTRACT_EXPIRING => $this->employeeContractExpiring($event),
            NotificationEvent::EMPLOYEE_PROBATION_ENDING => $this->employeeProbationEnding($event),
            NotificationEvent::EMPLOYEE_BIRTHDAY => $this->employeeBirthday($event),
            default => ['subject' => $name, 'body' => $this->render($event, $this->fallbackBody($event))],
        };

        $subject = $subjectTemplate === null
            ? $default['subject']
            : $this->render($event, $subjectTemplate);

        return ['subject' => $subject, 'body' => $default['body']];
    }

    /**
     * Подстановка `{key}` → значение из контекста события.
     */
    public function render(BusinessEvent $event, string $template): string
    {
        $replacements = [];
        foreach ($event->getContext() as $key => $value) {
            $replacements['{' . $key . '}'] = $value === null ? '' : (string) $value;
        }

        return strtr($template, $replacements);
    }

    /**
     * @return array{subject: string, body: string}
     */
    private function budgetThreshold(BusinessEvent $event): array
    {
        $name = $event->getString('budgetName') ?? (string) ($event->getInt('budgetId') ?? '');
        $percent = $event->getString('percent') ?? '—';
        $threshold = $event->getString('thresholdPercent') ?? '—';
        $spent = MoneyFormatter::format(
            $event->getInt('spent') ?? 0,
            $event->getString('currency') ?? 'RUB',
        );

        return [
            'subject' => "Бюджет «{$name}»: превышен порог расхода",
            'body' => "Бюджет «{$name}»: израсходовано {$spent} ({$percent}% от лимита).\n"
                . "Порог оповещения — {$threshold}%.\n"
                . 'Бюджет: #' . (string) ($event->getInt('budgetId') ?? '?') . '.',
        ];
    }

    /**
     * @return array{subject: string, body: string}
     */
    private function invoiceOverdue(BusinessEvent $event): array
    {
        $number = $event->getString('invoiceNumber') ?? (string) ($event->getInt('invoiceId') ?? '');
        $counterparty = $event->getString('counterpartyName');
        $kind = $event->getString('kind') === 'payable' ? 'к оплате' : 'к получению';
        $amount = MoneyFormatter::format(
            $event->getInt('outstanding') ?? 0,
            $event->getString('currency') ?? 'RUB',
        );
        $dueAt = $event->getString('dueAt');

        return [
            'subject' => "Счёт №{$number} просрочен",
            'body' => "Счёт №{$number} ({$kind}) просрочен."
                . ($counterparty === null ? '' : " Контрагент: {$counterparty}.")
                . ($dueAt === null ? '' : " Срок оплаты: {$dueAt}.")
                . " Остаток: {$amount}.",
        ];
    }

    /**
     * @return array{subject: string, body: string}
     */
    private function balanceLow(BusinessEvent $event): array
    {
        $wallet = $event->getString('walletName') ?? (string) ($event->getInt('walletId') ?? '');
        $balance = MoneyFormatter::format(
            $event->getInt('balance') ?? 0,
            $event->getString('currency') ?? 'RUB',
        );
        // Порог приходит из условий правила (`balanceBelow`) — в контексте
        // события его нет: событие «низкий остаток» само порог не знает.
        $threshold = MoneyFormatter::format(
            $event->getInt('balanceBelow') ?? $event->getInt('threshold') ?? 0,
            $event->getString('currency') ?? 'RUB',
        );

        return [
            'subject' => "Низкий остаток по кошельку «{$wallet}»",
            'body' => "Остаток кошелька «{$wallet}»: {$balance} — ниже порога {$threshold}.",
        ];
    }

    /**
     * @return array{subject: string, body: string}
     */
    private function scheduledDue(BusinessEvent $event): array
    {
        $description = $event->getString('description') ?? (string) ($event->getInt('paymentId') ?? '');
        $amount = MoneyFormatter::format(
            $event->getInt('amount') ?? 0,
            $event->getString('currency') ?? 'RUB',
        );
        $dueAt = $event->getString('dueAt');
        $direction = $event->getString('direction') === 'out' ? 'расход' : 'доход';

        return [
            'subject' => 'Наступил срок планового платежа',
            'body' => "Плановый платёж «{$description}» на {$amount} ({$direction})"
                . ($dueAt === null ? '' : " должен быть проведён {$dueAt}.")
                . ($event->getString('overdue') === '1' ? ' Срок прошёл — платёж просрочен.' : ''),
        ];
    }

    /**
     * @return array{subject: string, body: string}
     */
    private function contractExpiring(BusinessEvent $event): array
    {
        $number = $event->getString('contractNumber') ?? (string) ($event->getInt('contractId') ?? '');
        $counterparty = $event->getString('counterpartyName');
        $validTo = $event->getString('validTo');
        $days = $event->getString('daysLeft') ?? '—';

        return [
            'subject' => "Договор №{$number} истекает",
            'body' => "Договор №{$number}"
                . ($counterparty === null ? '' : " ({$counterparty})")
                . ($validTo === null ? '' : " действует до {$validTo}")
                . ", осталось дней: {$days}.",
        ];
    }

    /**
     * @return array{subject: string, body: string}
     */
    private function paymentRequestPending(BusinessEvent $event): array
    {
        $number = $event->getString('number') ?? (string) ($event->getInt('requestId') ?? '');
        $amount = MoneyFormatter::format(
            $event->getInt('amount') ?? 0,
            $event->getString('currency') ?? 'RUB',
        );
        $link = $event->getString('approvalLink') ?? '';

        return [
            'subject' => "Заявка {$number} ожидает вашего решения",
            'body' => "Заявка {$number} на {$amount} ожидает согласования."
                . ($link === '' ? '' : "\nСсылка для решения: {$link}")
                . "\nСсылка действует 24 часа.",
        ];
    }

    /**
     * @return array{subject: string, body: string}
     */
    private function balanceForecastRisk(BusinessEvent $event): array
    {
        $wallet = $event->getString('walletName') ?? (string) ($event->getInt('walletId') ?? '');
        $firstNegativeDate = $event->getString('firstNegativeDate') ?? '—';
        $minBalance = MoneyFormatter::format(
            $event->getInt('minBalance') ?? 0,
            $event->getString('currency') ?? 'RUB',
        );

        return [
            'subject' => "Прогноз кассового разрыва: кошелёк «{$wallet}»",
            'body' => "По кошельку «{$wallet}» прогнозируется дефицит с {$firstNegativeDate},"
                . " минимальный остаток на горизонте: {$minBalance}.",
        ];
    }

    /**
     * Детектор аномалий расходов (событие эмитит `anomaly:scan`; `reason`
     * в контексте — часть контракта `anomaly.detected`, значения совпадают
     * с `AnomalyDetector::REASON_*`, но модуль Notification не зависит от
     * Report и сравнивает строки напрямую).
     *
     * @return array{subject: string, body: string}
     */
    private function anomalyDetected(BusinessEvent $event): array
    {
        $scopeName = $event->getString('scopeName') ?? '—';
        $date = $event->getString('date') ?? '—';

        if ($event->getString('reason') === 'frequency_burst') {
            $count = $event->getInt('count') ?? 0;
            $meanCount = $event->get('meanCount');
            $stddevCount = $event->get('stddevCount');

            return [
                'subject' => "Всплеск операций: {$scopeName}",
                'body' => "Группа «{$scopeName}»: {$count} операций за {$date} при среднем "
                    . "{$meanCount} ± {$stddevCount} в день.",
            ];
        }

        $amount = MoneyFormatter::format($event->getInt('amount') ?? 0, $event->getString('currency') ?? 'RUB');
        $mean = MoneyFormatter::format($event->getInt('mean') ?? 0, $event->getString('currency') ?? 'RUB');
        $deviation = $event->get('deviation');
        $sampleSize = $event->getInt('sampleSize') ?? 0;

        return [
            'subject' => "Аномалия расходов: {$scopeName}",
            'body' => "Операция от {$date} на сумму {$amount} в «{$scopeName}» сильно отличается"
                . ' от среднего ' . $mean
                . ($deviation === null ? '' : " (отклонение {$deviation}σ)")
                . ", наблюдений: {$sampleSize}.",
        ];
    }

    private function fallbackBody(BusinessEvent $event): string
    {
        $context = [];
        foreach ($event->getContext() as $key => $value) {
            $context[] = $key . ': ' . ($value === null ? '—' : (string) $value);
        }

        return $context === []
            ? 'Событие: ' . $event->getName() . '.'
            : "Событие: {$event->getName()}\n" . implode("\n", $context);
    }

    /**
     * Дата события для текста (Y-m-d) — используется в уведомлениях о сроках.
     */
    public static function formatDate(?DateTimeImmutable $date): ?string
    {
        return $date?->format('Y-m-d');
    }

    /** @return array{subject: string, body: string} */
    private function taxObligationOverdue(BusinessEvent $event): array
    {
        $kind = (string) $event->get('kind', 'налог');
        $dueDate = (string) $event->get('dueDate', '—');

        return [
            'subject' => 'Налоговый платёж просрочен',
            'body' => sprintf('Срок уплаты (%s) по обязательству «%s» прошёл.', $dueDate, $kind),
        ];
    }

    /** @return array{subject: string, body: string} */
    private function employeeDocumentExpiring(BusinessEvent $event): array
    {
        $employeeName = $event->getString('employeeName') ?? '—';
        $title = $event->getString('title') ?? '—';
        $date = $event->getString('date') ?? '—';

        return [
            'subject' => 'Истекает срок документа сотрудника',
            'body' => sprintf('Сотрудник %s: %s — %s.', $employeeName, $title, $date),
        ];
    }

    /** @return array{subject: string, body: string} */
    private function employeeContractExpiring(BusinessEvent $event): array
    {
        $employeeName = $event->getString('employeeName') ?? '—';
        $title = $event->getString('title') ?? '—';
        $date = $event->getString('date') ?? '—';

        return [
            'subject' => 'Истекает трудовой договор сотрудника',
            'body' => sprintf('Сотрудник %s: %s — %s.', $employeeName, $title, $date),
        ];
    }

    /** @return array{subject: string, body: string} */
    private function employeeProbationEnding(BusinessEvent $event): array
    {
        $employeeName = $event->getString('employeeName') ?? '—';
        $date = $event->getString('date') ?? '—';

        return [
            'subject' => 'Завершается испытательный срок сотрудника',
            'body' => sprintf('Сотрудник %s: конец испытательного срока — %s.', $employeeName, $date),
        ];
    }

    /** @return array{subject: string, body: string} */
    private function employeeBirthday(BusinessEvent $event): array
    {
        $employeeName = $event->getString('employeeName') ?? '—';
        $title = $event->getString('title') ?? '—';
        $date = $event->getString('date') ?? '—';
        $age = $event->getInt('age');

        return [
            'subject' => 'День рождения: ' . $employeeName,
            'body' => sprintf(
                '%s — %s%s.',
                $title,
                $date,
                $age === null ? '' : sprintf(' (исполняется %d)', $age),
            ),
        ];
    }
}
