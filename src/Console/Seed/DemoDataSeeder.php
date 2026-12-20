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

namespace App\Console\Seed;

use App\Module\Absence\Domain\Entity\Absence;
use App\Module\Absence\Domain\Entity\AbsenceType;
use App\Module\Accounting\Domain\Entity\AccountingEntry;
use App\Module\Accounting\Domain\Entity\AccountingEntryLine;
use App\Module\Accounting\Domain\Entity\AccountingPeriod;
use App\Module\Accounting\Domain\Entity\Account;
use App\Module\Accounting\Domain\Enum\AccountingEventType;
use App\Module\Accounting\Domain\Enum\EntryStatus;
use App\Module\Approval\Domain\Entity\ApprovalRequest;
use App\Module\Approval\Domain\Entity\ApprovalRule;
use App\Module\Approval\Domain\Enum\ApprovalStatus;
use App\Module\Article\Domain\Entity\Article;
use App\Module\Attachment\Domain\Entity\Attachment;
use App\Module\Audit\Domain\Entity\AuditLog;
use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Auth\Domain\Entity\ApiToken;
use App\Module\Auth\Domain\Entity\LoginAttempt;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Auth\Domain\Service\AuthServiceInterface;
use App\Module\Bank\Domain\Entity\BankConnection;
use App\Module\Bank\Domain\Entity\BankStatementImport;
use App\Module\Bank\Domain\Entity\BankSyncLog;
use App\Module\Bank\Domain\Enum\BankProviderCode;
use App\Module\Bank\Domain\Enum\BankSyncStatus;
use App\Module\Bot\Domain\Entity\BotLinkCode;
use App\Module\Bot\Domain\Entity\BotProcessedUpdate;
use App\Module\Bot\Domain\Entity\BotUserLink;
use App\Module\Bot\Domain\Enum\BotProvider;
use App\Module\Budget\Domain\Entity\Budget;
use App\Module\Budget\Domain\Entity\BudgetPlan;
use App\Module\Categorization\Domain\Entity\CategorizationRule;
use App\Module\Categorization\Domain\Enum\CategorizationField;
use App\Module\Categorization\Domain\Enum\CategorizationOperator;
use App\Module\Categorization\Domain\ValueObject\CategorizationCondition;
use App\Module\Category\Domain\Entity\Category;
use App\Module\Contact\Domain\Entity\Contact;
use App\Module\Contact\Domain\Entity\ContactComment;
use App\Module\Contract\Domain\Entity\Contract;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Entity\CounterpartyMergeLog;
use App\Module\Crm\Domain\Entity\CrmEvent;
use App\Module\Crm\Domain\Enum\CrmEventType;
use App\Module\Crm\Domain\Enum\CrmProvider;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Department\Domain\Entity\Department;
use App\Module\Employee\Domain\Entity\EmployeeDocument;
use App\Module\Employee\Domain\Entity\EmployeeDocumentKind;
use App\Module\Employee\Domain\Entity\EmployeeCertification;
use App\Module\Employee\Domain\Entity\EmployeeConsent;
use App\Module\Employee\Domain\Entity\EmployeeContact;
use App\Module\Employee\Domain\Entity\EmployeeEducation;
use App\Module\Employee\Domain\Entity\EmployeeHistory;
use App\Module\Employee\Domain\Entity\EmployeeMilitary;
use App\Module\Employee\Domain\Entity\EmploymentContract;
use App\Module\Employee\Domain\Entity\HrOrder;
use App\Module\Employee\Domain\ValueObject\EmployeeDocumentKindDefaults;
use App\Module\DocumentFlow\Domain\Entity\Document;
use App\Module\DocumentFlow\Domain\Enum\DocumentKind;
use App\Module\DocumentFlow\Domain\Enum\DocumentStatus;
use App\Module\DocumentTemplate\Domain\Entity\DocumentTemplate;
use App\Module\DocumentTemplate\Domain\Enum\DocumentType;
use App\Module\DocumentTemplate\Domain\Service\TemplateStorageInterface;
use App\Module\FixedAsset\Domain\Entity\DepreciationEntry;
use App\Module\FixedAsset\Domain\Entity\FixedAsset;
use App\Module\FixedAsset\Domain\Enum\DepreciationMethod;
use App\Module\Idempotency\Domain\Entity\IdempotencyKey;
use App\Module\Import\Domain\Entity\ImportRowFingerprint;
use App\Module\Import\Domain\Entity\ImportSession;
use App\Module\Inventory\Domain\Entity\Product;
use App\Module\Inventory\Domain\Entity\StockMovement;
use App\Module\Inventory\Domain\Entity\Warehouse;
use App\Module\Inventory\Domain\Enum\StockMovementType;
use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Invoice\Domain\Entity\InvoicePayment;
use App\Module\Job\Domain\Entity\Job;
use App\Module\Job\Domain\Enum\JobType;
use App\Module\LegalEntity\Domain\Entity\LegalEntity;
use App\Module\LegalEntity\Domain\Entity\UserLegalEntityAccess;
use App\Module\Notification\Domain\Entity\Notification;
use App\Module\Notification\Domain\Entity\NotificationRead;
use App\Module\Notification\Domain\Entity\NotificationRule;
use App\Module\Notification\Domain\Enum\NotificationChannel;
use App\Module\Notification\Domain\Enum\NotificationEvent;
use App\Module\PaymentExecution\Domain\Entity\PaymentExport;
use App\Module\PaymentExecution\Domain\Entity\PaymentSubmission;
use App\Module\PaymentExecution\Domain\Enum\PaymentStatus;
use App\Module\PaymentRequest\Domain\Entity\ApprovalRoute;
use App\Module\PaymentRequest\Domain\Entity\ApprovalToken;
use App\Module\PaymentRequest\Domain\Entity\PaymentRequest;
use App\Module\PaymentRequest\Domain\Entity\PaymentRequestApproval;
use App\Module\PaymentRequest\Domain\Enum\DecidedVia;
use App\Module\PaymentRequest\Domain\Enum\PaymentRequestStatus;
use App\Module\PaymentRequest\Domain\Enum\StepMode;
use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Entity\EmployeeBenefit;
use App\Module\Payroll\Domain\Entity\EmployeePayrollProfile;
use App\Module\Payroll\Domain\Entity\EnforcementDocument;
use App\Module\Payroll\Domain\Entity\PayrollAdjustment;
use App\Module\Payroll\Domain\Entity\PayrollPayment;
use App\Module\Payroll\Domain\Entity\PayrollPolicy;
use App\Module\Payroll\Domain\Entity\ProductionCalendarBaseDay;
use App\Module\Payroll\Domain\Entity\ProductionCalendarDay;
use App\Module\Payroll\Domain\Entity\SeveranceCalculation;
use App\Module\Payroll\Domain\Entity\SickLeave;
use App\Module\Payroll\Domain\Entity\VacationCalculation;
use App\Module\Payroll\Domain\Enum\EmployeeStatus;
use App\Module\Payroll\Domain\Enum\ProductionCalendarDayType;
use App\Module\Payroll\Domain\Service\BenefitServiceInterface;
use App\Module\Payroll\Domain\Service\EnforcementServiceInterface;
use App\Module\Payroll\Domain\Service\NdflReportServiceInterface;
use App\Module\Payroll\Domain\Service\PayrollServiceInterface;
use App\Module\Payroll\Domain\Service\SeveranceServiceInterface;
use App\Module\Payroll\Domain\Service\SickLeaveServiceInterface;
use App\Module\Payroll\Domain\Service\VacationServiceInterface;
use App\Module\Payroll\Domain\ValueObject\PayrollAmount;
use App\Module\Project\Domain\Entity\Project;
use App\Module\Project\Domain\Entity\ProjectMember;
use App\Module\Project\Domain\Enum\ProjectMemberRole;
use App\Module\Project\Domain\Enum\ProjectStatus;
use App\Module\Rbac\Domain\Entity\RoleObjectScope;
use App\Module\Recurring\Domain\Entity\RecurringRule;
use App\Module\Recurring\Domain\Enum\RecurrenceFrequency;
use App\Module\Recurring\Domain\ValueObject\TransactionTemplate as RecurringTransactionTemplate;
use App\Module\Settings\Domain\Entity\Setting;
use App\Module\Settings\Domain\Enum\SettingKey;
use App\Module\Task\Domain\Entity\Task;
use App\Module\Task\Domain\Enum\TaskPriority;
use App\Module\Task\Domain\Enum\TaskStatus;
use App\Module\Task\Domain\Repository\TaskStageRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskTypeRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskWorkspaceRepositoryInterface;
use App\Module\Task\Domain\ValueObject\TaskStageDefaults;
use App\Module\Tax\Domain\Entity\TaxObligation;
use App\Module\Tax\Domain\Entity\TaxProfile;
use App\Module\Tax\Domain\Enum\TaxObligationKind;
use App\Module\Tax\Domain\Enum\TaxObligationStatus;
use App\Shared\CustomField\Domain\Enum\CustomFieldEntityType;
use App\Shared\CustomField\Domain\Exception\CustomFieldConflictException;
use App\Shared\CustomField\Domain\Service\CustomFieldServiceInterface;
use App\Shared\Domain\Tax\TaxRegime;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\TransactionTemplate\Domain\Entity\TransactionTemplate;
use App\Module\Vat\Domain\Entity\VatInvoice;
use App\Module\Vat\Domain\Enum\VatInvoiceKind;
use App\Module\Wallet\Domain\Entity\Wallet;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use DateTimeImmutable;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;

/**
 * Демо-данные для всех сущностей, которые не покрывает основной SeedCommand.
 *
 * Идемпотентность строится на естественных ключах (номер, код, название,
 * уникальный индекс). Повторный `db:seed` не создаёт ни одной новой строки.
 */
final class DemoDataSeeder
{
    private const ADMIN_EMAIL = 'admin@finik.local';
    private const ADMIN_PASSWORD = 'secret123';
    private const LEGAL_ENTITY_NAME = 'ООО Финик';

    private int $created = 0;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ORMInterface $orm,
        private readonly AuthServiceInterface $authService,
        private readonly UserRepositoryInterface $userRepository,
        private readonly TemplateStorageInterface $templateStorage,
        private readonly DealRepositoryInterface $dealRepository,
        private readonly TaskTypeRepositoryInterface $taskTypeRepository,
        private readonly TaskWorkspaceRepositoryInterface $taskWorkspaceRepository,
        private readonly TaskStageRepositoryInterface $taskStageRepository,
        private readonly CustomFieldServiceInterface $customFields,
        private readonly SickLeaveServiceInterface $sickLeaves,
        private readonly VacationServiceInterface $vacations,
        private readonly BenefitServiceInterface $benefits,
        private readonly SeveranceServiceInterface $severances,
        private readonly EnforcementServiceInterface $enforcement,
        private readonly NdflReportServiceInterface $ndflReports,
        private readonly PayrollServiceInterface $payrolls,
    ) {}

    public function seed(): int
    {
        $this->created = 0;

        $adminId = $this->adminUserId();
        if ($adminId === null) {
            return 0;
        }

        $legalEntityId = $this->legalEntityId();

        $this->seedSettings();
        $this->seedDepartments($legalEntityId, $adminId);
        $this->seedProjects($adminId);
        $this->seedContacts($adminId);
        $this->seedArticles();
        $this->seedInventory();
        $this->seedEmployeeDocumentKinds();
        $this->seedEmployees($legalEntityId);
        $this->seedPayrollStatutory();
        $this->seedEmployeeHrDemo();
        $this->seedEmployeeDocumentDemo();
        $this->seedEmployeeProfileDemo();
        $this->seedStaffingDemo();
        $this->seedEmployeeAbsenceDemo();
        $this->seedEnforcementDemo($adminId);
        $this->seedPayrollAccrualDemo($adminId);
        $this->seedNdflDemo();
        $this->seedFixedAssets($legalEntityId);
        $this->seedDocuments($legalEntityId, $adminId);
        $this->seedAccounting($adminId);
        $this->seedBudgetPlans();
        $this->seedCategorizationRules();
        $this->seedRecurringRules();
        $this->seedTransactionTemplates($adminId, $legalEntityId);
        $this->seedTaxes($legalEntityId);
        $this->seedTasks($legalEntityId, $adminId);
        $this->seedNotifications($adminId);
        $this->seedBank();
        $this->seedBot($adminId);
        $this->seedCrmEvents();
        $this->seedImports($adminId);
        $this->seedJobs();
        $this->seedAuditLogs($adminId);
        $this->seedAttachments($adminId);
        $this->seedIdempotencyKeys($adminId);
        $this->seedApiTokens($adminId);
        $this->seedLoginAttempts();
        $this->seedUserAccess($adminId, $legalEntityId);
        $this->seedRoleScopes();
        $this->seedApprovalRules();
        $this->seedPaymentRequests($adminId);
        $this->seedApprovalRequests($adminId);
        $this->seedApprovalRouteAndToken($adminId);
        $this->seedPaymentExecution($adminId);
        $this->seedInvoicePayments();
        $this->seedVatInvoices();
        $this->seedCounterpartyMergeLog($adminId);

        return $this->created;
    }

    /**
     * Демо-поля контактов и контрагентов и их значения.
     *
     * Идемпотентность — по паре `(entityType, code)`; существующие значения
     * не перезаписываются, чтобы не затирать ручные изменения. Повторный
     * запуск возвращает `[0, 0]`.
     *
     * @return array{0: int, 1: int}
     */
    public function seedCustomFields(): array
    {
        $definitions = [
            CustomFieldEntityType::Contact->value => [
                [
                    'code' => 'preferred_channel',
                    'name' => 'Предпочтительный канал связи',
                    'type' => 'select',
                    'description' => 'Как удобнее связываться с контактом.',
                    'options' => [
                        ['value' => 'phone', 'label' => 'Телефон'],
                        ['value' => 'email', 'label' => 'E-mail'],
                        ['value' => 'messenger', 'label' => 'Мессенджер'],
                    ],
                    'sortOrder' => 10,
                ],
                [
                    'code' => 'birthday',
                    'name' => 'День рождения',
                    'type' => 'date',
                    'description' => 'Дата рождения контакта.',
                    'sortOrder' => 20,
                ],
                [
                    'code' => 'influence_level',
                    'name' => 'Уровень влияния',
                    'type' => 'select',
                    'description' => 'Роль контакта в принятии решений.',
                    'options' => [
                        ['value' => 'decision_maker', 'label' => 'ЛПР'],
                        ['value' => 'influencer', 'label' => 'Влияет на решение'],
                        ['value' => 'executor', 'label' => 'Исполнитель'],
                    ],
                    'sortOrder' => 30,
                ],
            ],
            CustomFieldEntityType::Counterparty->value => [
                [
                    'code' => 'industry',
                    'name' => 'Отрасль',
                    'type' => 'select',
                    'description' => 'Основная отрасль контрагента.',
                    'options' => [
                        ['value' => 'it', 'label' => 'IT и телеком'],
                        ['value' => 'manufacturing', 'label' => 'Производство'],
                        ['value' => 'retail', 'label' => 'Розничная торговля'],
                        ['value' => 'services', 'label' => 'Услуги'],
                        ['value' => 'construction', 'label' => 'Строительство'],
                        ['value' => 'energy', 'label' => 'Энергетика'],
                        ['value' => 'other', 'label' => 'Другое'],
                    ],
                    'sortOrder' => 10,
                ],
                [
                    'code' => 'company_size',
                    'name' => 'Размер компании',
                    'type' => 'select',
                    'description' => 'Размер бизнеса контрагента.',
                    'options' => [
                        ['value' => 'small', 'label' => 'Малый'],
                        ['value' => 'medium', 'label' => 'Средний'],
                        ['value' => 'large', 'label' => 'Крупный'],
                        ['value' => 'enterprise', 'label' => 'Корпорация'],
                    ],
                    'sortOrder' => 20,
                ],
                [
                    'code' => 'key_client',
                    'name' => 'Ключевой клиент',
                    'type' => 'boolean',
                    'description' => 'Стратегически важный клиент.',
                    'sortOrder' => 30,
                ],
                [
                    'code' => 'contract_status',
                    'name' => 'Статус договора',
                    'type' => 'select',
                    'description' => 'Текущее состояние договорных отношений.',
                    'options' => [
                        ['value' => 'negotiation', 'label' => 'Согласование'],
                        ['value' => 'active', 'label' => 'Действует'],
                        ['value' => 'paused', 'label' => 'Приостановлен'],
                        ['value' => 'terminated', 'label' => 'Расторгнут'],
                    ],
                    'sortOrder' => 40,
                ],
            ],
        ];

        $existingCodes = [];
        foreach ($definitions as $entityType => $items) {
            $type = CustomFieldEntityType::from($entityType);
            $existingCodes[$entityType] = [];
            foreach ($this->customFields->definitions($type, true) as $field) {
                $existingCodes[$entityType][$field->getCode()] = true;
            }
        }

        $fieldsCreated = 0;
        foreach ($definitions as $entityType => $items) {
            $type = CustomFieldEntityType::from($entityType);
            foreach ($items as $definition) {
                if (isset($existingCodes[$entityType][$definition['code']])) {
                    continue;
                }

                try {
                    $this->customFields->create($type, $definition);
                } catch (CustomFieldConflictException) {
                    // Пользователь уже занял имя/код другим определением — не ломаем seed.
                    continue;
                }
                $fieldsCreated++;
            }
        }

        $values = [
            CustomFieldEntityType::Contact->value => [
                'petrov@romashka.ru' => [
                    'preferred_channel' => 'phone',
                    'birthday' => '1980-05-12',
                    'influence_level' => 'decision_maker',
                ],
                'ivanova@gazprom.ru' => [
                    'preferred_channel' => 'email',
                    'birthday' => '1988-11-03',
                    'influence_level' => 'influencer',
                ],
            ],
            CustomFieldEntityType::Counterparty->value => [
                '7701234567' => [
                    'industry' => 'retail',
                    'company_size' => 'medium',
                    'key_client' => true,
                    'contract_status' => 'active',
                ],
                '775123456789' => [
                    'industry' => 'services',
                    'company_size' => 'small',
                    'key_client' => false,
                    'contract_status' => 'active',
                ],
                '7736050003' => [
                    'industry' => 'energy',
                    'company_size' => 'enterprise',
                    'key_client' => true,
                    'contract_status' => 'active',
                ],
                '5003123456' => [
                    'industry' => 'manufacturing',
                    'company_size' => 'medium',
                    'key_client' => false,
                    'contract_status' => 'active',
                ],
                '5006123456' => [
                    'industry' => 'construction',
                    'company_size' => 'medium',
                    'key_client' => false,
                    'contract_status' => 'negotiation',
                ],
            ],
        ];

        $valuesCreated = 0;
        foreach ($values as $entityType => $items) {
            $type = CustomFieldEntityType::from($entityType);
            foreach ($items as $key => $customValues) {
                $entityId = $entityType === CustomFieldEntityType::Contact->value
                    ? $this->findOne(Contact::class, ['email' => (string) $key])?->getId()
                    : $this->counterparty((string) $key)?->getId();
                if ($entityId === null) {
                    continue;
                }

                $existingValues = $this->customFields->valuesForEntity($type, $entityId);
                $toSet = [];
                foreach ($customValues as $code => $value) {
                    if (!\array_key_exists($code, $existingValues)) {
                        $toSet[$code] = $value;
                    }
                }
                if ($toSet === []) {
                    continue;
                }

                try {
                    $normalized = $this->customFields->validateForUpdate($type, $toSet);
                } catch (\Throwable) {
                    // Пользователь мог изменить тип/опции демо-поля — не ломаем seed.
                    continue;
                }

                $this->customFields->saveValues($type, $entityId, $normalized);
                $valuesCreated += \count($normalized);
            }
        }

        return [$fieldsCreated, $valuesCreated];
    }

    private function seedSettings(): void
    {
        $settings = [
            SettingKey::VatRate->value => '22',
            SettingKey::DefaultCurrency->value => 'RUB',
            SettingKey::BudgetWarningThreshold->value => '30',
        ];

        foreach ($settings as $key => $value) {
            $this->ensure(Setting::class, ['key' => $key], static fn(): Setting => new Setting($key, $value));
        }
    }

    private function seedDepartments(?int $legalEntityId, int $adminId): void
    {
        $parentScope = $legalEntityId === null
            ? ['name' => 'Администрация']
            : ['name' => 'Администрация', 'legalEntityId' => $legalEntityId];

        $parent = $this->ensure(
            Department::class,
            $parentScope,
            static fn(): Department => new Department(
                'Администрация',
                'ADM',
                $legalEntityId,
                null,
                $adminId,
                true,
                'Управляющее подразделение компании.',
            ),
        );

        if (!$parent instanceof Department || $parent->getId() === null) {
            return;
        }

        $parentId = $parent->getId();
        $scope = $legalEntityId === null
            ? ['name' => 'Финансовый отдел']
            : ['name' => 'Финансовый отдел', 'legalEntityId' => $legalEntityId];

        $this->ensure(
            Department::class,
            $scope,
            static fn(): Department => new Department(
                'Финансовый отдел',
                'FIN',
                $legalEntityId,
                $parentId,
                $adminId,
                true,
                'Бюджетирование, казначейство и управленческая отчётность.',
            ),
        );
    }

    private function seedProjects(int $adminId): void
    {
        $today = new DateTimeImmutable('today');
        $romashka = $this->counterparty('7701234567');
        $techno = $this->counterparty('5003123456');

        $project = $this->ensure(
            Project::class,
            ['code' => 'PRJ-2026-001'],
            static fn(): Project => new Project(
                name: 'Внедрение управленческого учёта',
                code: 'PRJ-2026-001',
                status: ProjectStatus::ACTIVE->value,
                startsAt: $today->modify('-2 months'),
                endsAt: $today->modify('+4 months'),
                budgetAmount: 500_000_000,
                currency: 'RUB',
                customerId: $romashka?->getId(),
                responsibleUserId: $adminId,
                description: 'Постановка управленческого учёта и автоматизация отчётности.',
            ),
        );

        $projectId = $project instanceof Project ? $project->getId() : null;
        if ($projectId !== null) {
            $this->ensure(
                ProjectMember::class,
                ['projectId' => $projectId, 'userId' => $adminId],
                static fn(): ProjectMember => new ProjectMember(
                    $projectId,
                    $adminId,
                    ProjectMemberRole::MANAGER->value,
                ),
            );
        }

        $warehouseProject = $this->ensure(
            Project::class,
            ['code' => 'PRJ-2026-002'],
            static fn(): Project => new Project(
                name: 'Автоматизация складского учёта',
                code: 'PRJ-2026-002',
                status: ProjectStatus::ACTIVE->value,
                startsAt: $today->modify('-1 month'),
                endsAt: $today->modify('+3 months'),
                budgetAmount: 300_000_000,
                currency: 'RUB',
                customerId: $techno?->getId(),
                responsibleUserId: $adminId,
                description: 'Учёт остатков, движений и себестоимости товаров.',
            ),
        );

        $warehouseProjectId = $warehouseProject instanceof Project ? $warehouseProject->getId() : null;
        if ($warehouseProjectId !== null) {
            $this->ensure(
                ProjectMember::class,
                ['projectId' => $warehouseProjectId, 'userId' => $adminId],
                static fn(): ProjectMember => new ProjectMember(
                    $warehouseProjectId,
                    $adminId,
                    ProjectMemberRole::MEMBER->value,
                ),
            );
        }
    }

    private function seedContacts(int $adminId): void
    {
        $romashka = $this->counterparty('7701234567');
        $romashkaId = $romashka?->getId();
        if ($romashkaId !== null) {
            $contact = $this->ensure(
                Contact::class,
                ['email' => 'petrov@romashka.ru'],
                static fn(): Contact => new Contact(
                    fullName: 'Петров Пётр Петрович',
                    position: 'Генеральный директор',
                    phone: '+7 900 200-20-01',
                    email: 'petrov@romashka.ru',
                    counterpartyId: $romashkaId,
                    responsibleId: $adminId,
                    isAvailableForAll: true,
                    tags: ['decision-maker', 'vip'],
                    notes: 'Основной контакт по договору Д-2026-001.',
                ),
            );

            $contactId = $contact instanceof Contact ? $contact->getId() : null;
            if ($contactId !== null) {
                $this->ensure(
                    ContactComment::class,
                    ['contactId' => $contactId, 'content' => 'Обсудили сроки поставки мебели.'],
                    static fn(): ContactComment => new ContactComment(
                        $contactId,
                        'Обсудили сроки поставки мебели.',
                        $adminId,
                    ),
                );
                $this->ensure(
                    ContactComment::class,
                    ['contactId' => $contactId, 'content' => 'Клиент запросил счёт на предоплату.'],
                    static fn(): ContactComment => new ContactComment(
                        $contactId,
                        'Клиент запросил счёт на предоплату.',
                        $adminId,
                    ),
                );
            }
        }

        $gazprom = $this->counterparty('7736050003');
        $gazpromId = $gazprom?->getId();
        if ($gazpromId !== null) {
            $contact = $this->ensure(
                Contact::class,
                ['email' => 'ivanova@gazprom.ru'],
                static fn(): Contact => new Contact(
                    fullName: 'Иванова Ольга Викторовна',
                    position: 'Руководитель отдела закупок',
                    phone: '+7 900 300-30-02',
                    email: 'ivanova@gazprom.ru',
                    counterpartyId: $gazpromId,
                    responsibleId: $adminId,
                    isAvailableForAll: false,
                    tags: ['key-account'],
                    notes: 'Согласует договоры аренды складов.',
                ),
            );

            $contactId = $contact instanceof Contact ? $contact->getId() : null;
            if ($contactId !== null) {
                $this->ensure(
                    ContactComment::class,
                    ['contactId' => $contactId, 'content' => 'Согласовали условия аренды на квартал.'],
                    static fn(): ContactComment => new ContactComment(
                        $contactId,
                        'Согласовали условия аренды на квартал.',
                        $adminId,
                    ),
                );
            }
        }
    }

    private function seedArticles(): void
    {
        $rent = $this->category('Аренда', 'expense');
        $revenue = $this->category('Выручка от реализации', 'income');
        $misc = $this->category('Прочие расходы', 'expense');

        $this->ensure(
            Article::class,
            ['name' => 'Аренда офиса', 'type' => Article::TYPE_EXPENSE],
            static fn(): Article => new Article(
                'Аренда офиса',
                Article::TYPE_EXPENSE,
                $rent?->getId(),
                true,
                'Арендные платежи по договору Д-2026-002.',
            ),
        );
        $this->ensure(
            Article::class,
            ['name' => 'Выручка по договорам', 'type' => Article::TYPE_INCOME],
            static fn(): Article => new Article(
                'Выручка по договорам',
                Article::TYPE_INCOME,
                $revenue?->getId(),
                true,
                'Поступления от реализации товаров и услуг.',
            ),
        );
        $this->ensure(
            Article::class,
            ['name' => 'Хозяйственные расходы', 'type' => Article::TYPE_EXPENSE],
            static fn(): Article => new Article(
                'Хозяйственные расходы',
                Article::TYPE_EXPENSE,
                $misc?->getId(),
                true,
                'Канцелярия, мелкий инвентарь и прочие расходы.',
            ),
        );
    }

    private function seedInventory(): void
    {
        $today = new DateTimeImmutable('today');

        $mainWarehouse = $this->ensure(
            Warehouse::class,
            ['name' => 'Основной склад'],
            static fn(): Warehouse => new Warehouse('Основной склад', 'Москва, ул. Складская, 1'),
        );
        $reserveWarehouse = $this->ensure(
            Warehouse::class,
            ['name' => 'Резервный склад'],
            static fn(): Warehouse => new Warehouse('Резервный склад', 'Московская обл., г. Химки, ул. Промышленная, 5'),
        );

        $chair = $this->ensure(
            Product::class,
            ['sku' => 'SKU-001'],
            static fn(): Product => new Product('SKU-001', 'Офисный стул', 'шт', 450_000, 750_000, 20),
        );
        $desk = $this->ensure(
            Product::class,
            ['sku' => 'SKU-002'],
            static fn(): Product => new Product('SKU-002', 'Письменный стол', 'шт', 1_200_000, 1_900_000, 20),
        );
        $paper = $this->ensure(
            Product::class,
            ['sku' => 'SKU-003'],
            static fn(): Product => new Product('SKU-003', 'Бумага А4, 500 листов', 'упак', 25_000, 39_000, 20),
        );

        if (
            $chair instanceof Product
            && $chair->getId() !== null
            && $mainWarehouse instanceof Warehouse
            && $mainWarehouse->getId() !== null
        ) {
            $chairId = $chair->getId();
            $warehouseId = $mainWarehouse->getId();
            $inDate = $today->modify('-20 days');
            $outDate = $today->modify('-15 days');
            $adjustmentDate = $today->modify('-10 days');

            $this->ensure(
                StockMovement::class,
                [
                    'product_id' => $chairId,
                    'warehouse_id' => $warehouseId,
                    'type' => StockMovementType::IN->value,
                    'date' => $inDate,
                ],
                static fn(): StockMovement => new StockMovement(
                    $chair,
                    $mainWarehouse,
                    StockMovementType::IN,
                    100,
                    $inDate,
                    450_000,
                ),
            );
            $this->ensure(
                StockMovement::class,
                [
                    'product_id' => $chairId,
                    'warehouse_id' => $warehouseId,
                    'type' => StockMovementType::OUT->value,
                    'date' => $outDate,
                ],
                static fn(): StockMovement => new StockMovement(
                    $chair,
                    $mainWarehouse,
                    StockMovementType::OUT,
                    10,
                    $outDate,
                    450_000,
                ),
            );
            $this->ensure(
                StockMovement::class,
                [
                    'product_id' => $chairId,
                    'warehouse_id' => $warehouseId,
                    'type' => StockMovementType::ADJUSTMENT->value,
                    'date' => $adjustmentDate,
                ],
                static fn(): StockMovement => new StockMovement(
                    $chair,
                    $mainWarehouse,
                    StockMovementType::ADJUSTMENT,
                    -2,
                    $adjustmentDate,
                    450_000,
                ),
            );
        }

        if (
            $desk instanceof Product
            && $desk->getId() !== null
            && $reserveWarehouse instanceof Warehouse
            && $reserveWarehouse->getId() !== null
        ) {
            $deskId = $desk->getId();
            $warehouseId = $reserveWarehouse->getId();
            $date = $today->modify('-12 days');

            $this->ensure(
                StockMovement::class,
                [
                    'product_id' => $deskId,
                    'warehouse_id' => $warehouseId,
                    'type' => StockMovementType::IN->value,
                    'date' => $date,
                ],
                static fn(): StockMovement => new StockMovement(
                    $desk,
                    $reserveWarehouse,
                    StockMovementType::IN,
                    25,
                    $date,
                    1_200_000,
                ),
            );
        }

        if (
            $paper instanceof Product
            && $paper->getId() !== null
            && $mainWarehouse instanceof Warehouse
            && $mainWarehouse->getId() !== null
        ) {
            $paperId = $paper->getId();
            $warehouseId = $mainWarehouse->getId();
            $date = $today->modify('-8 days');

            $this->ensure(
                StockMovement::class,
                [
                    'product_id' => $paperId,
                    'warehouse_id' => $warehouseId,
                    'type' => StockMovementType::IN->value,
                    'date' => $date,
                ],
                static fn(): StockMovement => new StockMovement(
                    $paper,
                    $mainWarehouse,
                    StockMovementType::IN,
                    500,
                    $date,
                    25_000,
                ),
            );
        }
    }

    private function seedEmployeeDocumentKinds(): void
    {
        foreach (EmployeeDocumentKindDefaults::definitions() as $definition) {
            $this->ensure(
                EmployeeDocumentKind::class,
                ['code' => $definition['code']],
                static fn(): EmployeeDocumentKind => new EmployeeDocumentKind(
                    $definition['code'],
                    $definition['name'],
                    $definition['requiresExpiry'],
                    $definition['sortOrder'],
                ),
            );
        }
    }



    private function seedStaffingDemo(): void
    {
        $accountant = $this->findOne(\App\Module\Payroll\Domain\Entity\Employee::class, ['fullName' => 'Смирнова Анна Сергеевна']);
        $manager = $this->findOne(\App\Module\Payroll\Domain\Entity\Employee::class, ['fullName' => 'Кузнецов Дмитрий Игоревич']);
        $analyst = $this->findOne(\App\Module\Payroll\Domain\Entity\Employee::class, ['fullName' => 'Волкова Мария Павловна']);

        $accountantPos = $this->ensure(
            \App\Module\Employee\Domain\Entity\StaffPosition::class,
            ['code' => 'FIN-ACC'],
            static fn(): \App\Module\Employee\Domain\Entity\StaffPosition => new \App\Module\Employee\Domain\Entity\StaffPosition(
                'Главный бухгалтер', 'FIN-ACC', null, 17000000, 20000000, '1.00', 'active', 10,
            ),
        );
        $managerPos = $this->ensure(
            \App\Module\Employee\Domain\Entity\StaffPosition::class,
            ['code' => 'SALES-MGR'],
            static fn(): \App\Module\Employee\Domain\Entity\StaffPosition => new \App\Module\Employee\Domain\Entity\StaffPosition(
                'Менеджер по продажам', 'SALES-MGR', null, 10000000, 14000000, '1.00', 'active', 20,
            ),
        );
        $analystPos = $this->ensure(
            \App\Module\Employee\Domain\Entity\StaffPosition::class,
            ['code' => 'FIN-ANL'],
            static fn(): \App\Module\Employee\Domain\Entity\StaffPosition => new \App\Module\Employee\Domain\Entity\StaffPosition(
                'Финансовый аналитик', 'FIN-ANL', null, 12000000, 16000000, '1.00', 'active', 30,
            ),
        );

        $start = new \DateTimeImmutable('2026-01-01');
        if ($accountantPos instanceof \App\Module\Employee\Domain\Entity\StaffPosition && $accountant instanceof \App\Module\Payroll\Domain\Entity\Employee) {
            $this->ensure(
                \App\Module\Employee\Domain\Entity\StaffUnit::class,
                ['position_id' => $accountantPos->getId(), 'employee_id' => $accountant->getId()],
                static fn(): \App\Module\Employee\Domain\Entity\StaffUnit => new \App\Module\Employee\Domain\Entity\StaffUnit(
                    (int) $accountantPos->getId(), '1.00', 18000000, $start, $accountant->getId(),
                ),
            );
        }
        if ($managerPos instanceof \App\Module\Employee\Domain\Entity\StaffPosition && $manager instanceof \App\Module\Payroll\Domain\Entity\Employee) {
            $this->ensure(
                \App\Module\Employee\Domain\Entity\StaffUnit::class,
                ['position_id' => $managerPos->getId(), 'employee_id' => $manager->getId()],
                static fn(): \App\Module\Employee\Domain\Entity\StaffUnit => new \App\Module\Employee\Domain\Entity\StaffUnit(
                    (int) $managerPos->getId(), '1.00', 12000000, $start, $manager->getId(),
                ),
            );
        }
        if ($analystPos instanceof \App\Module\Employee\Domain\Entity\StaffPosition && $analyst instanceof \App\Module\Payroll\Domain\Entity\Employee) {
            $this->ensure(
                \App\Module\Employee\Domain\Entity\StaffUnit::class,
                ['position_id' => $analystPos->getId(), 'employee_id' => $analyst->getId()],
                static fn(): \App\Module\Employee\Domain\Entity\StaffUnit => new \App\Module\Employee\Domain\Entity\StaffUnit(
                    (int) $analystPos->getId(), '1.00', 15000000, $start, $analyst->getId(),
                ),
            );
            $this->ensure(
                \App\Module\Employee\Domain\Entity\StaffUnit::class,
                ['position_id' => $analystPos->getId(), 'employee_id' => null, 'start_date' => $start],
                static fn(): \App\Module\Employee\Domain\Entity\StaffUnit => new \App\Module\Employee\Domain\Entity\StaffUnit(
                    (int) $analystPos->getId(), '1.00', 13000000, $start, null,
                ),
            );
        }
    }

    private function seedEmployeeHrDemo(): void
    {
        $today = new DateTimeImmutable('today');
        $accountant = $this->findOne(Employee::class, ['fullName' => 'Смирнова Анна Сергеевна']);
        $manager = $this->findOne(Employee::class, ['fullName' => 'Кузнецов Дмитрий Игоревич']);
        $analyst = $this->findOne(Employee::class, ['fullName' => 'Волкова Мария Павловна']);
        $terminated = $this->findOne(Employee::class, ['fullName' => 'Соколов Илья Андреевич']);

        if ($accountant instanceof Employee && $accountant->getId() !== null) {
            $accountantId = (int) $accountant->getId();
            $passport = $this->findOne(EmployeeDocumentKind::class, ['code' => 'passport']);
            if ($passport instanceof EmployeeDocumentKind && $passport->getId() !== null) {
                $passportId = (int) $passport->getId();
                $this->ensure(EmployeeDocument::class, ['employee_id' => $accountantId, 'kind_id' => $passportId, 'number' => '123456'], fn(): EmployeeDocument => new EmployeeDocument(
                    $accountantId,
                    $passportId,
                    '123456',
                    '4510',
                    new DateTimeImmutable('2016-04-15'),
                    'ГУ МВД России по г. Москве',
                    new DateTimeImmutable('2030-04-15'),
                    status: 'active',
                ));
            }

            $hireOrder = $this->ensure(HrOrder::class, ['number' => 'ПР-0001'], fn(): HrOrder => new HrOrder(
                'hire',
                'ПР-0001',
                new DateTimeImmutable('first day of -24 months'),
                $accountantId,
                ['newPosition' => 'Главный бухгалтер', 'newSalary' => 18_000_000],
                'signed',
            ));
            if ($hireOrder instanceof HrOrder) {
                $this->ensure(EmploymentContract::class, ['number' => 'ТД-0001'], fn(): EmploymentContract => new EmploymentContract(
                    $accountantId,
                    'ТД-0001',
                    'main',
                    new DateTimeImmutable('first day of -24 months'),
                    'Главный бухгалтер',
                    18_000_000,
                    new DateTimeImmutable('first day of -24 months'),
                    null,
                    3,
                    'active',
                    $hireOrder->getId(),
                ));
            }
        }

        if ($manager instanceof Employee && $manager->getId() !== null) {
            $managerId = (int) $manager->getId();
            $this->ensure(EmploymentContract::class, ['number' => 'ТД-0002'], fn(): EmploymentContract => new EmploymentContract(
                $managerId,
                'ТД-0002',
                'main',
                new DateTimeImmutable('first day of -12 months'),
                'Менеджер по продажам',
                12_000_000,
                new DateTimeImmutable('first day of -12 months'),
                null,
                3,
                'active',
            ));
        }

        if ($analyst instanceof Employee && $analyst->getId() !== null) {
            $analystId = (int) $analyst->getId();
            $analystStart = $analyst->getHireDate();
            $this->ensure(EmploymentContract::class, ['number' => 'ТД-0003'], fn(): EmploymentContract => new EmploymentContract(
                $analystId,
                'ТД-0003',
                'main',
                $analystStart,
                'Финансовый аналитик',
                15_000_000,
                $analystStart,
                $today->modify('+20 days'),
                3,
                'active',
            ));
        }

        if ($terminated instanceof Employee && $terminated->getId() !== null) {
            $terminatedId = (int) $terminated->getId();
            $terminationDate = $terminated->getTerminationDate() ?? $today->modify('-1 month');
            $terminationOrder = $this->ensure(HrOrder::class, ['number' => 'ПР-0002'], fn(): HrOrder => new HrOrder(
                'termination',
                'ПР-0002',
                $terminationDate,
                $terminatedId,
                ['terminationDate' => $terminationDate->format('Y-m-d'), 'reason' => 'Соглашение сторон'],
                'signed',
            ));
            $orderId = $terminationOrder instanceof HrOrder ? $terminationOrder->getId() : null;
            $this->ensure(EmploymentContract::class, ['number' => 'ТД-0004'], function () use ($terminatedId, $terminated, $terminationDate, $orderId): EmploymentContract {
                $contract = new EmploymentContract(
                    $terminatedId,
                    'ТД-0004',
                    'main',
                    $terminated->getHireDate(),
                    'Специалист по документообороту',
                    10_000_000,
                    $terminated->getHireDate(),
                    null,
                    3,
                    'active',
                );
                $contract->terminate($terminationDate, 'Соглашение сторон', $orderId);

                return $contract;
            });
            $this->ensure(EmployeeHistory::class, [
                'employee_id' => $terminatedId,
                'event_type' => 'order_signed',
                'event_date' => $terminationDate,
            ], static fn(): EmployeeHistory => new EmployeeHistory(
                $terminatedId,
                'order_signed',
                $terminationDate,
                ['status' => 'draft'],
                ['status' => 'signed', 'orderId' => $orderId, 'type' => 'termination', 'number' => 'ПР-0002'],
                $orderId,
            ));
            $this->ensure(EmployeeHistory::class, [
                'employee_id' => $terminatedId,
                'event_type' => 'contract_terminated',
                'event_date' => $terminationDate,
            ], static fn(): EmployeeHistory => new EmployeeHistory(
                $terminatedId,
                'contract_terminated',
                $terminationDate,
                ['status' => 'active'],
                ['status' => 'terminated', 'terminationDate' => $terminationDate->format('Y-m-d'), 'terminationReason' => 'Соглашение сторон'],
                $orderId,
            ));
            $this->ensure(EmployeeHistory::class, [
                'employee_id' => $terminatedId,
                'event_type' => 'status_change',
                'event_date' => $terminationDate,
            ], static fn(): EmployeeHistory => new EmployeeHistory(
                $terminatedId,
                'status_change',
                $terminationDate,
                ['status' => 'active'],
                ['status' => 'terminated', 'terminationDate' => $terminationDate->format('Y-m-d')],
                $orderId,
            ));
        }
    }

    private function seedEmployeeDocumentDemo(): void
    {
        $today = new DateTimeImmutable('today');
        $documents = [
            ['fullName' => 'Смирнова Анна Сергеевна', 'snils' => '112-233-445 01', 'inn' => '770512345650'],
            ['fullName' => 'Кузнецов Дмитрий Игоревич', 'snils' => '112-233-446 02', 'inn' => '500712345680'],
            ['fullName' => 'Волкова Мария Павловна', 'snils' => '112-233-447 03', 'inn' => null],
            ['fullName' => 'Соколов Илья Андреевич', 'snils' => '112-233-448 04', 'inn' => null],
        ];

        foreach ($documents as $document) {
            $employee = $this->findOne(Employee::class, ['fullName' => $document['fullName']]);
            if (!$employee instanceof Employee || $employee->getId() === null) {
                continue;
            }
            $employeeId = (int) $employee->getId();
            $this->ensureEmployeeDocument(
                $employeeId,
                'snils',
                $document['snils'],
                $today->modify('-5 years'),
                'СФР (демо)',
            );
            if ($document['inn'] !== null) {
                $this->ensureEmployeeDocument(
                    $employeeId,
                    'inn',
                    $document['inn'],
                    $today->modify('-6 years'),
                    'ФНС России',
                );
            }
        }

        $manager = $this->findOne(Employee::class, ['fullName' => 'Кузнецов Дмитрий Игоревич']);
        if ($manager instanceof Employee && $manager->getId() !== null) {
            $this->ensureEmployeeDocument(
                (int) $manager->getId(),
                'medical_book',
                'МК-0001',
                $today->modify('-1 year'),
                'Городская поликлиника №1',
                $today->modify('+10 days'),
            );
        }
    }

    private function ensureEmployeeDocument(
        int $employeeId,
        string $kindCode,
        string $number,
        ?DateTimeImmutable $issuedAt = null,
        ?string $issuedBy = null,
        ?DateTimeImmutable $expiresAt = null,
    ): void {
        $kind = $this->findOne(EmployeeDocumentKind::class, ['code' => $kindCode]);
        if (!$kind instanceof EmployeeDocumentKind || $kind->getId() === null) {
            return;
        }
        $kindId = (int) $kind->getId();
        $this->ensure(
            EmployeeDocument::class,
            ['employee_id' => $employeeId, 'kind_id' => $kindId, 'number' => $number],
            static fn(): EmployeeDocument => new EmployeeDocument(
                $employeeId,
                $kindId,
                $number,
                null,
                $issuedAt,
                $issuedBy,
                $expiresAt,
                status: 'active',
            ),
        );
    }

    private function seedEmployees(?int $legalEntityId): void
    {
        $today = new DateTimeImmutable('today');

        $accountant = $this->ensure(
            Employee::class,
            ['fullName' => 'Смирнова Анна Сергеевна'],
            static fn(): Employee => new Employee(
                'Смирнова Анна Сергеевна',
                'Главный бухгалтер',
                $today->modify('-24 months'),
                18_000_000,
                'RUB',
                10,
                EmployeeStatus::ACTIVE,
                $legalEntityId,
            ),
        );
        $this->ensure(
            Employee::class,
            ['fullName' => 'Кузнецов Дмитрий Игоревич'],
            static fn(): Employee => new Employee(
                'Кузнецов Дмитрий Игоревич',
                'Менеджер по продажам',
                $today->modify('-12 months'),
                12_000_000,
                'RUB',
                10,
                EmployeeStatus::ACTIVE,
                $legalEntityId,
            ),
        );
        $this->ensure(
            Employee::class,
            ['fullName' => 'Волкова Мария Павловна'],
            static fn(): Employee => new Employee(
                'Волкова Мария Павловна',
                'Финансовый аналитик',
                $today->modify('-6 months'),
                15_000_000,
                'RUB',
                10,
                EmployeeStatus::ACTIVE,
                $legalEntityId,
            ),
        );
        $this->ensure(
            Employee::class,
            ['fullName' => 'Соколов Илья Андреевич'],
            static function () use ($today, $legalEntityId): Employee {
                $employee = new Employee(
                    'Соколов Илья Андреевич',
                    'Специалист по документообороту',
                    $today->modify('-14 months'),
                    10_000_000,
                    'RUB',
                    10,
                    EmployeeStatus::ACTIVE,
                    $legalEntityId,
                );
                $employee->terminate($today->modify('-1 month'));

                return $employee;
            },
        );

        if (!$accountant instanceof Employee || $accountant->getId() === null) {
            return;
        }

        $employeeId = $accountant->getId();
        $periodStart = $today->modify('first day of last month');
        $periodEnd = $periodStart->modify('last day of this month');
        $gross = 18_000_000;
        $ndfl = 2_340_000;
        $amount = new PayrollAmount($gross, $ndfl, 5_400_000, $gross - $ndfl, 'RUB', 1);

        $this->ensure(
            PayrollPayment::class,
            [
                'employee_id' => $employeeId,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
            ],
            static fn(): PayrollPayment => new PayrollPayment($accountant, $periodStart, $periodEnd, $amount),
        );
    }

    private function seedPayrollStatutory(): void
    {
        $today = new DateTimeImmutable('today');
        $year = (int) $today->format('Y');

        $effectiveFrom = new DateTimeImmutable(sprintf('%04d-01-01', $year));
        $this->ensure(
            PayrollPolicy::class,
            ['effectiveFrom' => $effectiveFrom],
            static fn(): PayrollPolicy => new PayrollPolicy(
                sprintf('Политика ФОТ РФ на %d год', $year),
                $effectiveFrom,
                [
                    'ndflBrackets' => [
                        ['upToKopecks' => 240_000_000, 'rateBps' => 1300],
                        ['upToKopecks' => 500_000_000, 'rateBps' => 1500],
                        ['upToKopecks' => 2_000_000_000, 'rateBps' => 1800],
                        ['upToKopecks' => 5_000_000_000, 'rateBps' => 2000],
                        ['upToKopecks' => null, 'rateBps' => 2200],
                    ],
                    'contributionBaseLimitKopecks' => 222_500_000,
                    'contributionTariffs' => [
                        [
                            'code' => 'default',
                            'withinLimitBps' => 3000,
                            'aboveLimitBps' => 1510,
                        ],
                    ],
                    'mrotKopecks' => 2_709_300,
                    'districtCoefficientBps' => 10000,
                    'nonResidentNdflBps' => 3000,
                    'sickLeaveEmployerPaidDays' => 3,
                    'sickLeaveMonthlyReferenceLimitKopecks' => null,
                    'sickLeaveBaseLimits' => [
                        ['year' => $year - 2, 'limitKopecks' => 222500000],
                        ['year' => $year - 1, 'limitKopecks' => 266700000],
                    ],
                    'sickLeaveExperienceRules' => [
                        ['maxExperienceMonths' => 59, 'rateBps' => 6000],
                        ['maxExperienceMonths' => 95, 'rateBps' => 8000],
                        ['maxExperienceMonths' => null, 'rateBps' => 10000],
                    ],
                    'sickLeaveCauseRatesBps' => [
                        'work_injury' => 10000,
                        'childcare' => 10000,
                    ],
                    'vacationAverageMonths' => 12,
                    'vacationAverageDaysTenths' => 293,
                    'vacationExcludedLineCodes' => ['sick_leave_employer', 'vacation'],
                    'vacationExcludedPaymentIds' => [],
                    'vacationExcludedPeriods' => [],
                    'maternityDaysDefault' => 140,
                    'maternityDaysComplicated' => 156,
                    'maternityDaysMultiple' => 194,
                    'benefitBaseLimits' => [
                        ['year' => $year - 2, 'limitKopecks' => 222500000],
                        ['year' => $year - 1, 'limitKopecks' => 266700000],
                    ],
                    'benefitDenominatorDays' => 730,
                    'childcareRateBps' => 4000,
                    'childcareMinFirstKopecks' => 0,
                    'childcareMinSecondKopecks' => 0,
                    'childcareMaxKopecks' => 0,
                    'severanceAverageMonths' => 12,
                    'severanceDefaultDays' => 30,
                    'severanceDefaultMultiplierBps' => 10000,
                    'severanceExemptMonths' => 3,
                    'severanceExemptLimitKopecks' => null,
                    'annualVacationDays' => 28,
                    'enforcementMaxWithholdingBps' => 5000,
                    'enforcementMaxWithholdingArrearsBps' => 7000,
                    'benefitEmployerNdflTaxable' => true,
                    'benefitEmployerContributionBase' => true,
                    'ndflIncomeCodes' => [
                        'salary' => '2000',
                        'vacation' => '2012',
                        'vacation_compensation' => '2012',
                        'severance' => '2000',
                        'benefit_maternity' => '2300',
                        'benefit_childcare' => '2300',
                        'benefit_other' => '2300',
                    ],
                ],
            ),
        );

        foreach ([$year - 1, $year, $year + 1] as $calendarYear) {
            $this->seedCalendarBaseYear($calendarYear);
            if ($this->calendarYearExists($calendarYear)) {
                continue;
            }

            $cursor = new DateTimeImmutable(sprintf('%04d-01-01', $calendarYear));
            $end = new DateTimeImmutable(sprintf('%04d-12-31', $calendarYear));
            while ($cursor <= $end) {
                $dayOfWeek = (int) $cursor->format('N');
                $isWorking = $dayOfWeek <= 5;
                $dayType = $isWorking
                    ? ProductionCalendarDayType::WORKING
                    : ProductionCalendarDayType::WEEKEND;
                $this->entityManager->persist(
                    new ProductionCalendarDay($cursor, $isWorking, null, $dayType),
                );
                $this->created++;
                $cursor = $cursor->modify('+1 day');
            }
            $this->entityManager->run();
        }

        $profiles = [
            ['Смирнова Анна Сергеевна', 24, 'default', 0],
            ['Кузнецов Дмитрий Игоревич', 12, 'default', 0],
            ['Волкова Мария Павловна', 6, 'default', 0],
        ];
        foreach ($profiles as [$fullName, $experienceMonths, $tariffCode, $deduction]) {
            $employee = $this->findOne(Employee::class, ['fullName' => $fullName]);
            if (!$employee instanceof Employee) {
                continue;
            }
            $employeeId = $employee->getId();
            if ($employeeId === null) {
                continue;
            }
            $this->ensure(
                EmployeePayrollProfile::class,
                ['employeeId' => $employeeId],
                static fn(): EmployeePayrollProfile => new EmployeePayrollProfile(
                    $employeeId,
                    'resident',
                    $experienceMonths,
                    null,
                    $tariffCode,
                    $deduction,
                    null,
                ),
            );
        }

        $manager = $this->findOne(Employee::class, ['fullName' => 'Кузнецов Дмитрий Игоревич']);
        if ($manager instanceof Employee && $manager->getId() !== null) {
            $adjustmentPeriod = new DateTimeImmutable($today->format('Y-m-01'));
            $this->ensure(
                PayrollAdjustment::class,
                [
                    'employeeId' => $manager->getId(),
                    'period' => $adjustmentPeriod,
                    'kind' => 'bonus',
                    'comment' => 'Демо-премия',
                ],
                static fn(): PayrollAdjustment => new PayrollAdjustment(
                    (int) $manager->getId(),
                    $adjustmentPeriod,
                    'bonus',
                    500_000,
                    true,
                    true,
                    'Демо-премия',
                ),
            );
        }
    }

    private function calendarYearExists(int $year): bool
    {
        $repository = $this->orm->getRepository(ProductionCalendarDay::class);
        if (!$repository instanceof \Cycle\ORM\Select\Repository) {
            throw new \RuntimeException('Unexpected calendar repository type.');
        }

        return $repository
            ->select()
            ->where('date', '>=', sprintf('%04d-01-01', $year))
            ->andWhere('date', '<=', sprintf('%04d-12-31', $year))
            ->count() > 0;
    }

    private function calendarBaseYearExists(int $year): bool
    {
        $repository = $this->orm->getRepository(ProductionCalendarBaseDay::class);
        if (!$repository instanceof \Cycle\ORM\Select\Repository) {
            throw new \RuntimeException('Unexpected calendar base repository type.');
        }

        return $repository
            ->select()
            ->where('date', '>=', sprintf('%04d-01-01', $year))
            ->andWhere('date', '<=', sprintf('%04d-12-31', $year))
            ->count() > 0;
    }

    private function seedCalendarBaseYear(int $year): void
    {
        if ($this->calendarBaseYearExists($year)) {
            return;
        }

        $cursor = new DateTimeImmutable(sprintf('%04d-01-01', $year));
        $end = new DateTimeImmutable(sprintf('%04d-12-31', $year));
        while ($cursor <= $end) {
            $dayOfWeek = (int) $cursor->format('N');
            $dayType = $dayOfWeek <= 5
                ? ProductionCalendarDayType::WORKING
                : ProductionCalendarDayType::WEEKEND;
            $this->entityManager->persist(new ProductionCalendarBaseDay($cursor, $dayType));
            $this->created++;
            $cursor = $cursor->modify('+1 day');
        }
        $this->entityManager->run();
    }

    private function seedFixedAssets(?int $legalEntityId): void
    {
        $today = new DateTimeImmutable('today');
        $wallet = $this->wallet('Основной счёт');
        $category = $this->category('Прочие расходы', 'expense');
        $project = $this->findOne(Project::class, ['code' => 'PRJ-2026-001']);

        $laptop = $this->ensure(
            FixedAsset::class,
            ['inventoryNumber' => 'ОС-2026-001'],
            static fn(): FixedAsset => new FixedAsset(
                'Ноутбук Dell Latitude',
                'ОС-2026-001',
                $today->modify('-10 months'),
                9_000_000,
                6_000_000,
                36,
                DepreciationMethod::LINEAR,
                $wallet?->getId(),
                $category?->getId(),
                $project?->getId(),
                $legalEntityId,
            ),
        );

        if ($laptop instanceof FixedAsset && $laptop->getId() !== null) {
            $periodStart = $today->modify('first day of last month');
            $periodEnd = $periodStart->modify('last day of this month');

            $this->ensure(
                DepreciationEntry::class,
                ['asset_id' => $laptop->getId(), 'period_start' => $periodStart],
                static fn(): DepreciationEntry => new DepreciationEntry(
                    $laptop,
                    $periodStart,
                    $periodEnd,
                    250_000,
                ),
            );
        }

        $server = $this->ensure(
            FixedAsset::class,
            ['inventoryNumber' => 'ОС-2026-002'],
            static fn(): FixedAsset => new FixedAsset(
                'Сервер 1С',
                'ОС-2026-002',
                $today->modify('-6 months'),
                25_000_000,
                20_000_000,
                60,
                DepreciationMethod::LINEAR,
                $wallet?->getId(),
                $category?->getId(),
                $project?->getId(),
                $legalEntityId,
            ),
        );

        if ($server instanceof FixedAsset && $server->getId() !== null) {
            $periodStart = $today->modify('first day of last month');
            $periodEnd = $periodStart->modify('last day of this month');

            $this->ensure(
                DepreciationEntry::class,
                ['asset_id' => $server->getId(), 'period_start' => $periodStart],
                static fn(): DepreciationEntry => new DepreciationEntry(
                    $server,
                    $periodStart,
                    $periodEnd,
                    416_667,
                ),
            );
        }
    }

    private function seedDocuments(?int $legalEntityId, int $adminId): void
    {
        $today = new DateTimeImmutable('today');
        $romashka = $this->counterparty('7701234567');
        $gazprom = $this->counterparty('7736050003');
        $contract = $this->contract('Д-2026-001');
        $invoice = $this->invoice('С-2026-001');
        $project = $this->findOne(Project::class, ['code' => 'PRJ-2026-001']);
        $romashkaId = $romashka?->getId();
        $gazpromId = $gazprom?->getId();
        $contractId = $contract?->getId();
        $invoiceId = $invoice?->getId();
        $projectId = $project?->getId();

        $updScope = ['number' => 'УПД-2026-001', 'kind' => DocumentKind::Upd->value];
        if ($romashkaId !== null) {
            $updScope['counterpartyId'] = $romashkaId;
        }

        $this->ensure(
            Document::class,
            $updScope,
            static fn(): Document => new Document(
                number: 'УПД-2026-001',
                kind: DocumentKind::Upd,
                issuedAt: $today->modify('-30 days'),
                counterpartyId: $romashkaId,
                contractId: $contractId,
                invoiceId: $invoiceId,
                projectId: $projectId,
                legalEntityId: $legalEntityId,
                amount: 25_000_000,
                currency: 'RUB',
                title: 'УПД по счёту С-2026-001',
                description: 'Универсальный передаточный документ по поставке офисной мебели.',
                extra: ['source' => 'seed', 'paymentPurpose' => 'Оплата по счёту С-2026-001'],
                signatures: ['director' => 'Петров П.П.', 'accountant' => 'Смирнова А.С.'],
                sourceEntityType: 'invoice',
                sourceEntityId: $invoiceId,
                createdBy: $adminId,
                status: DocumentStatus::Signed,
            ),
        );

        $actScope = ['number' => 'АКТ-2026-001', 'kind' => DocumentKind::Act->value];
        if ($gazpromId !== null) {
            $actScope['counterpartyId'] = $gazpromId;
        }

        $actContract = $this->contract('Д-2026-002');
        $actInvoice = $this->invoice('С-2026-002');
        $actContractId = $actContract?->getId();
        $actInvoiceId = $actInvoice?->getId();

        $this->ensure(
            Document::class,
            $actScope,
            static fn(): Document => new Document(
                number: 'АКТ-2026-001',
                kind: DocumentKind::Act,
                issuedAt: $today->modify('-12 days'),
                counterpartyId: $gazpromId,
                contractId: $actContractId,
                invoiceId: $actInvoiceId,
                projectId: $projectId,
                legalEntityId: $legalEntityId,
                amount: 120_000_000,
                currency: 'RUB',
                title: 'Акт выполненных работ по аренде склада',
                description: 'Аренда складских помещений за квартал.',
                extra: ['source' => 'seed'],
                signatures: ['customer' => 'Иванова О.В.', 'contractor' => 'Смирнова А.С.'],
                createdBy: $adminId,
                status: DocumentStatus::Ready,
            ),
        );

        $contractScope = ['number' => 'ДГ-2026-001', 'kind' => DocumentKind::Contract->value];
        if ($romashkaId !== null) {
            $contractScope['counterpartyId'] = $romashkaId;
        }

        $this->ensure(
            Document::class,
            $contractScope,
            static fn(): Document => new Document(
                number: 'ДГ-2026-001',
                kind: DocumentKind::Contract,
                issuedAt: $today->modify('-8 months'),
                counterpartyId: $romashka?->getId(),
                contractId: $contract?->getId(),
                projectId: $project?->getId(),
                legalEntityId: $legalEntityId,
                amount: 120_000_000,
                currency: 'RUB',
                title: 'Договор поставки офисной мебели',
                description: 'Скан-копия подписанного договора Д-2026-001.',
                extra: ['source' => 'seed'],
                signatures: ['director' => 'Петров П.П.'],
                createdBy: $adminId,
                status: DocumentStatus::Signed,
            ),
        );

        $invoiceTemplatePath = 'seed/templates/invoice-template.docx';
        if (!$this->templateStorage->exists($invoiceTemplatePath)) {
            $this->templateStorage->write($invoiceTemplatePath, $this->demoTemplateDocx([
                'Счёт на оплату № {{document.number}}',
                'Дата: {{document.issued_at}}',
                'Контрагент: {{counterparty.name}}',
                'Сумма: {{amount.total}}',
            ]));
        }

        $actTemplatePath = 'seed/templates/act-template.docx';
        if (!$this->templateStorage->exists($actTemplatePath)) {
            $this->templateStorage->write($actTemplatePath, $this->demoTemplateDocx([
                'Акт выполненных работ № {{document.number}}',
                'Дата: {{document.issued_at}}',
                'Контрагент: {{counterparty.name}}',
                'Сумма: {{amount.total}}',
            ]));
        }

        $this->ensure(
            DocumentTemplate::class,
            ['name' => 'Шаблон счёта на оплату'],
            fn(): DocumentTemplate => new DocumentTemplate(
                'Шаблон счёта на оплату',
                DocumentType::INVOICE,
                'invoice-template.docx',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                $this->templateStorage->exists($invoiceTemplatePath)
                    ? \strlen($this->templateStorage->read($invoiceTemplatePath))
                    : 0,
                $invoiceTemplatePath,
                (string) $adminId,
                true,
            ),
        );
        $this->ensure(
            DocumentTemplate::class,
            ['name' => 'Шаблон акта выполненных работ'],
            fn(): DocumentTemplate => new DocumentTemplate(
                'Шаблон акта выполненных работ',
                DocumentType::ACT,
                'act-template.docx',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                $this->templateStorage->exists($actTemplatePath)
                    ? \strlen($this->templateStorage->read($actTemplatePath))
                    : 0,
                $actTemplatePath,
                (string) $adminId,
                true,
            ),
        );
    }

    /**
     * @param list<string> $lines
     */
    private function demoTemplateDocx(array $lines): string
    {
        $phpWord = new PhpWord();
        $section = $phpWord->addSection();
        foreach ($lines as $line) {
            $section->addText($line);
        }

        $path = \tempnam(\sys_get_temp_dir(), 'finik-template-');
        if ($path === false) {
            throw new \RuntimeException('Cannot create temporary DOCX template file.');
        }

        try {
            IOFactory::createWriter($phpWord, 'Word2007')->save($path);
            $contents = \file_get_contents($path);
            if ($contents === false) {
                throw new \RuntimeException('Cannot read generated DOCX template.');
            }

            return $contents;
        } finally {
            if (\is_file($path)) {
                \unlink($path);
            }
        }
    }

    private function seedAccounting(int $adminId): void
    {
        $today = new DateTimeImmutable('today');
        $this->ensure(
            AccountingPeriod::class,
            ['period' => $today->format('Y-m')],
            static fn(): AccountingPeriod => new AccountingPeriod($today->format('Y-m')),
        );

        $debitAccountId = $this->requireOne(Account::class, ['code' => '51'])->getId();
        $creditAccountId = $this->requireOne(Account::class, ['code' => '62.01'])->getId();
        if ($debitAccountId === null || $creditAccountId === null) {
            return;
        }

        $dealId = $this->requireOne(Deal::class, ['externalId' => 'seed-deal-1'])->getId();
        $counterpartyId = $this->counterparty('7701234567')?->getId();

        $entry = $this->ensure(
            AccountingEntry::class,
            ['description' => 'Демо-проводка: оплата по счёту С-2026-001'],
            static fn(): AccountingEntry => new AccountingEntry(
                $today,
                'Демо-проводка: оплата по счёту С-2026-001',
                AccountingEventType::Manual,
                null,
                null,
                $dealId,
                $adminId,
                EntryStatus::Draft,
            ),
        );

        $entryId = $entry instanceof AccountingEntry ? $entry->getId() : null;
        if ($entryId === null) {
            return;
        }

        if ($entry instanceof AccountingEntry && $entry->getStatus() === EntryStatus::Draft) {
            $entry->markPosted($today);
            $this->entityManager->persist($entry)->run();
        }

        $amount = 25_000_000;

        $this->ensure(
            AccountingEntryLine::class,
            [
                'entryId' => $entryId,
                'accountId' => $debitAccountId,
                'debit' => $amount,
                'credit' => 0,
            ],
            static fn(): AccountingEntryLine => new AccountingEntryLine(
                $entryId,
                $debitAccountId,
                $amount,
                0,
                'RUB',
                'Поступление оплаты по счёту С-2026-001',
                $counterpartyId,
                $dealId,
            ),
        );
        $this->ensure(
            AccountingEntryLine::class,
            [
                'entryId' => $entryId,
                'accountId' => $creditAccountId,
                'debit' => 0,
                'credit' => $amount,
            ],
            static fn(): AccountingEntryLine => new AccountingEntryLine(
                $entryId,
                $creditAccountId,
                0,
                $amount,
                'RUB',
                'Погашение дебиторской задолженности',
                $counterpartyId,
                $dealId,
            ),
        );
    }

    private function seedBudgetPlans(): void
    {
        $budget = $this->budget();
        if (!$budget instanceof Budget) {
            return;
        }

        $budgetId = $budget->getId();
        if ($budgetId === null) {
            return;
        }

        $periodStart = $budget->getPeriodStart();
        $periodEnd = $budget->getPeriodEnd();
        $amount = max(1, $budget->getLimit());

        $this->ensure(
            BudgetPlan::class,
            ['budgetId' => $budgetId, 'periodStart' => $periodStart],
            static fn(): BudgetPlan => new BudgetPlan($budgetId, $periodStart, $periodEnd, $amount),
        );
    }

    private function seedCategorizationRules(): void
    {
        $rent = $this->category('Аренда', 'expense');
        if ($rent !== null) {
            $this->ensure(
                CategorizationRule::class,
                ['priority' => 10],
                static fn(): CategorizationRule => new CategorizationRule(
                    10,
                    new CategorizationCondition(
                        CategorizationField::DESCRIPTION,
                        CategorizationOperator::CONTAINS,
                        'демо: аренда',
                    ),
                    $rent->getId() ?? 0,
                ),
            );
        }

        $connection = $this->category('Связь и интернет', 'expense');
        if ($connection !== null) {
            $this->ensure(
                CategorizationRule::class,
                ['priority' => 20],
                static fn(): CategorizationRule => new CategorizationRule(
                    20,
                    new CategorizationCondition(
                        CategorizationField::DESCRIPTION,
                        CategorizationOperator::CONTAINS,
                        'демо: интернет',
                    ),
                    $connection->getId() ?? 0,
                ),
            );
        }
    }

    private function seedRecurringRules(): void
    {
        $wallet = $this->wallet('Основной счёт');
        if (!$wallet instanceof Wallet) {
            return;
        }

        $walletId = $wallet->getId();
        if ($walletId === null) {
            return;
        }

        $today = new DateTimeImmutable('today');
        $rent = $this->category('Аренда', 'expense');
        $revenue = $this->category('Выручка от реализации', 'income');

        $rentTemplate = new RecurringTransactionTemplate(
            Transaction::TYPE_EXPENSE,
            5_000_000,
            $walletId,
            $rent?->getId(),
            null,
            'Аренда офиса (по правилу)',
            null,
        );

        $this->ensure(
            RecurringRule::class,
            ['name' => 'Аренда офиса ежемесячно'],
            static fn(): RecurringRule => new RecurringRule(
                'Аренда офиса ежемесячно',
                RecurrenceFrequency::MONTHLY->value,
                $today,
                $today->modify('+1 month'),
                $rentTemplate,
                1,
                null,
                1,
                null,
                false,
                true,
            ),
        );

        $revenueTemplate = new RecurringTransactionTemplate(
            Transaction::TYPE_INCOME,
            10_000_000,
            $walletId,
            $revenue?->getId(),
            null,
            'Поступление выручки (по правилу)',
            null,
        );

        $this->ensure(
            RecurringRule::class,
            ['name' => 'Поступление выручки еженедельно'],
            static fn(): RecurringRule => new RecurringRule(
                'Поступление выручки еженедельно',
                RecurrenceFrequency::WEEKLY->value,
                $today,
                $today->modify('+7 days'),
                $revenueTemplate,
                1,
                1,
                null,
                null,
                false,
                true,
            ),
        );
    }

    private function seedTransactionTemplates(int $adminId, ?int $legalEntityId): void
    {
        $wallet = $this->wallet('Основной счёт');
        $rent = $this->category('Аренда', 'expense');
        $purchase = $this->category('Закупка товаров', 'expense');
        $revenue = $this->category('Выручка от реализации', 'income');
        $techno = $this->counterparty('5003123456');
        $romashka = $this->counterparty('7701234567');
        $project = $this->findOne(Project::class, ['code' => 'PRJ-2026-001']);

        $this->ensure(
            TransactionTemplate::class,
            ['name' => 'Аренда офиса', 'createdBy' => $adminId],
            static fn(): TransactionTemplate => new TransactionTemplate(
                'Аренда офиса',
                TransactionTemplate::TYPE_EXPENSE,
                $adminId,
                $wallet?->getId(),
                null,
                $rent?->getId(),
                null,
                $project?->getId(),
                5_000_000,
                'Ежемесячная аренда офиса',
                20,
                true,
                $legalEntityId,
                true,
            ),
        );
        $this->ensure(
            TransactionTemplate::class,
            ['name' => 'Оплата поставщику', 'createdBy' => $adminId],
            static fn(): TransactionTemplate => new TransactionTemplate(
                'Оплата поставщику',
                TransactionTemplate::TYPE_EXPENSE,
                $adminId,
                $wallet?->getId(),
                null,
                $purchase?->getId(),
                $techno?->getId(),
                $project?->getId(),
                1_000_000,
                'Типовая оплата поставщику',
                20,
                true,
                $legalEntityId,
                false,
            ),
        );
        $this->ensure(
            TransactionTemplate::class,
            ['name' => 'Поступление оплаты', 'createdBy' => $adminId],
            static fn(): TransactionTemplate => new TransactionTemplate(
                'Поступление оплаты',
                TransactionTemplate::TYPE_INCOME,
                $adminId,
                $wallet?->getId(),
                null,
                $revenue?->getId(),
                $romashka?->getId(),
                $project?->getId(),
                2_500_000,
                'Типовое поступление от клиента',
                20,
                true,
                $legalEntityId,
                true,
            ),
        );
    }

    private function seedTaxes(?int $legalEntityId): void
    {
        if ($legalEntityId === null) {
            return;
        }

        $profile = $this->ensure(
            TaxProfile::class,
            ['regime' => TaxRegime::USN_INCOME->value, 'legalEntityId' => $legalEntityId],
            static fn(): TaxProfile => new TaxProfile(
                TaxRegime::USN_INCOME,
                6,
                'Москва',
                true,
                $legalEntityId,
            ),
        );

        if (!$profile instanceof TaxProfile || $profile->getId() === null) {
            return;
        }

        $today = new DateTimeImmutable('today');
        $month = (int) $today->format('n');
        $quarterStartMonth = intdiv($month - 1, 3) * 3 + 1;
        $periodStart = $today->setDate((int) $today->format('Y'), $quarterStartMonth, 1);
        $periodEnd = $periodStart->modify('+2 months')->modify('last day of this month');
        $nextMonth = $periodEnd->modify('first day of next month');
        $dueDate = $nextMonth->setDate(
            (int) $nextMonth->format('Y'),
            (int) $nextMonth->format('n'),
            28,
        );

        $profileId = $profile->getId();

        $this->ensure(
            TaxObligation::class,
            [
                'taxProfileId' => $profileId,
                'kind' => TaxObligationKind::UsnAdvance->value,
                'periodStart' => $periodStart,
                'periodEnd' => $periodEnd,
                'dueDate' => $dueDate,
            ],
            static fn(): TaxObligation => new TaxObligation(
                TaxObligationKind::UsnAdvance,
                $periodStart,
                $periodEnd,
                $dueDate,
                4_500_000,
                $profileId,
                'Авансовый платёж по УСН за текущий квартал (демо).',
                TaxObligationStatus::Planned,
            ),
        );
    }

    private function seedTasks(?int $legalEntityId, int $adminId): void
    {
        $today = new DateTimeImmutable('today');
        $project = $this->findOne(Project::class, ['code' => 'PRJ-2026-001']);
        $counterparty = $this->counterparty('7701234567');
        $document = $this->findOne(Document::class, ['number' => 'УПД-2026-001']);
        $documentId = $document?->getId();
        $entityType = $documentId === null ? null : 'document';

        $taskTypes = [];
        foreach ($this->taskTypeRepository->findAll() as $type) {
            $taskTypes[$type->getName()] = (int) $type->getId();
        }
        $workspaceId = $this->taskWorkspaceRepository->findDefault()?->getId();

        $reportTypeId = $taskTypes['Другое'] ?? null;
        $reportStageId = $this->stageIdForStatus($workspaceId, TaskStatus::InProgress);
        $reportTask = $this->ensure(
            Task::class,
            ['title' => 'Подготовить отчёт по бюджету за месяц'],
            static fn(): Task => new Task(
                'Подготовить отчёт по бюджету за месяц',
                $adminId,
                TaskStatus::InProgress,
                TaskPriority::High,
                $today->modify('+3 days'),
                $adminId,
                $project?->getId(),
                null,
                null,
                $legalEntityId,
                'Свести план/факт по бюджетам и подготовить комментарии.',
                0,
                typeId: $reportTypeId,
                workspaceId: $workspaceId,
                stageId: $reportStageId,
            ),
        );
        $this->assignTaskType($reportTask, $reportTypeId);

        $documentTypeId = $taskTypes['Встреча'] ?? null;
        $documentStageId = $this->stageIdForStatus($workspaceId, TaskStatus::Todo);
        $documentTask = $this->ensure(
            Task::class,
            ['title' => 'Сверить акт с ООО Ромашка'],
            static fn(): Task => new Task(
                'Сверить акт с ООО Ромашка',
                $adminId,
                TaskStatus::Todo,
                TaskPriority::Normal,
                $today->modify('+5 days'),
                $adminId,
                $project?->getId(),
                $counterparty?->getId(),
                $documentId,
                $legalEntityId,
                'Проверить суммы и подписи в акте выполненных работ.',
                1,
                $entityType,
                $documentId,
                $documentTypeId,
                $workspaceId,
                $documentStageId,
            ),
        );
        $this->assignTaskType($documentTask, $documentTypeId);

        $stockTypeId = $taskTypes['Другое'] ?? null;
        $stockStageId = $this->stageIdForStatus($workspaceId, TaskStatus::Review);
        $stockTask = $this->ensure(
            Task::class,
            ['title' => 'Проверить остатки на складе'],
            static fn(): Task => new Task(
                'Проверить остатки на складе',
                $adminId,
                TaskStatus::Review,
                TaskPriority::Low,
                $today->modify('+7 days'),
                $adminId,
                $project?->getId(),
                null,
                null,
                $legalEntityId,
                'Сверить данные складского учёта с фактическим наличием.',
                2,
                typeId: $stockTypeId,
                workspaceId: $workspaceId,
                stageId: $stockStageId,
            ),
        );
        $this->assignTaskType($stockTask, $stockTypeId);

        $monthTypeId = $taskTypes['Другое'] ?? null;
        $monthStageId = $this->stageIdForStatus($workspaceId, TaskStatus::Done);
        $monthTask = $this->ensure(
            Task::class,
            ['title' => 'Закрыть месяц в учёте'],
            static fn(): Task => new Task(
                'Закрыть месяц в учёте',
                $adminId,
                TaskStatus::Done,
                TaskPriority::Urgent,
                $today->modify('-2 days'),
                $adminId,
                $project?->getId(),
                null,
                null,
                $legalEntityId,
                'Проверить проводки и закрыть учётный период.',
                3,
                typeId: $monthTypeId,
                workspaceId: $workspaceId,
                stageId: $monthStageId,
            ),
        );
        $this->assignTaskType($monthTask, $monthTypeId);

        $dealTaskDefinitions = [
            [
                'deal' => 'seed-deal-1',
                'title' => 'Позвонить клиенту по поставке мебели',
                'type' => 'Звонок',
                'status' => TaskStatus::Todo,
                'priority' => TaskPriority::High,
                'due' => '+2 days',
                'description' => 'Уточнить состав заказа и сроки поставки.',
            ],
            [
                'deal' => 'seed-deal-2',
                'title' => 'Отправить КП по аренде склада',
                'type' => 'Письмо',
                'status' => TaskStatus::InProgress,
                'priority' => TaskPriority::High,
                'due' => '+4 days',
                'description' => 'Подготовить коммерческое предложение с тарифами на квартал.',
            ],
            [
                'deal' => 'seed-deal-3',
                'title' => 'Встреча по сервисному контракту',
                'type' => 'Встреча',
                'status' => TaskStatus::Todo,
                'priority' => TaskPriority::Normal,
                'due' => '+6 days',
                'description' => 'Обсудить расширенный SLA и условия продления.',
            ],
        ];

        foreach ($dealTaskDefinitions as $index => $definition) {
            $deal = $this->dealRepository->findByExternalId($definition['deal']);
            if ($deal === null) {
                continue;
            }

            $typeId = $taskTypes[$definition['type']] ?? null;
            $definitionStageId = $this->stageIdForStatus($workspaceId, $definition['status']);
            $task = $this->ensure(
                Task::class,
                ['title' => $definition['title']],
                static fn(): Task => new Task(
                    $definition['title'],
                    $adminId,
                    $definition['status'],
                    $definition['priority'],
                    $today->modify($definition['due']),
                    $adminId,
                    null,
                    null,
                    null,
                    $legalEntityId,
                    $definition['description'],
                    $index + 4,
                    'deal',
                    $deal->getId(),
                    $typeId,
                    $workspaceId,
                    $definitionStageId,
                ),
            );
            $this->assignTaskType($task, $typeId);
        }
    }

    private function stageIdForStatus(?int $workspaceId, TaskStatus $status): ?int
    {
        if ($workspaceId === null) {
            return null;
        }
        $name = mb_strtolower(TaskStageDefaults::nameForLegacyStatus($status->value));
        $stages = $this->taskStageRepository->findByWorkspace($workspaceId);
        foreach ($stages as $stage) {
            if (mb_strtolower($stage->getName()) === $name) {
                return $stage->getId();
            }
        }

        return $stages === [] ? null : $stages[0]->getId();
    }

    private function assignTaskType(?object $task, ?int $typeId): void
    {
        if (!$task instanceof Task || $typeId === null || $task->getTypeId() !== null) {
            return;
        }

        $task->changeType($typeId);
        $this->entityManager->persist($task)->run();
    }

    private function seedNotifications(int $adminId): void
    {
        $budgetNotification = $this->ensure(
            Notification::class,
            ['dedupeKey' => 'seed-notification-budget-1'],
            static fn(): Notification => new Notification(
                'Бюджет «Аренда» близок к лимиту',
                'Израсходовано 85% лимита бюджета на аренду. Проверьте план/факт.',
                $adminId,
                NotificationChannel::IN_APP,
                NotificationEvent::BUDGET_THRESHOLD->value,
                null,
                'seed-notification-budget-1',
                ['category' => 'Аренда', 'usagePercent' => 85],
            ),
        );

        $this->ensure(
            Notification::class,
            ['dedupeKey' => 'seed-notification-invoice-1'],
            static fn(): Notification => new Notification(
                'Счёт С-2026-001 просрочен',
                'Срок оплаты счёта С-2026-001 истёк. Свяжитесь с контрагентом.',
                $adminId,
                NotificationChannel::EMAIL,
                NotificationEvent::INVOICE_OVERDUE->value,
                'admin@finik.local',
                'seed-notification-invoice-1',
                ['invoice' => 'С-2026-001'],
            ),
        );

        $this->ensure(
            Notification::class,
            ['dedupeKey' => 'seed-notification-broadcast-1'],
            static fn(): Notification => new Notification(
                'Напоминание: сдача отчётности',
                'До конца месяца осталось две недели. Подготовьте отчётность.',
                null,
                NotificationChannel::IN_APP,
                null,
                null,
                'seed-notification-broadcast-1',
                ['period' => 'month'],
            ),
        );

        $notificationId = $budgetNotification instanceof Notification ? $budgetNotification->getId() : null;
        if ($notificationId !== null) {
            $this->ensure(
                NotificationRead::class,
                ['notificationId' => $notificationId, 'userId' => $adminId],
                static fn(): NotificationRead => new NotificationRead(
                    $notificationId,
                    $adminId,
                    new DateTimeImmutable('-1 hour'),
                ),
            );
        }

        $budget = $this->budget();
        $budgetId = $budget?->getId();
        if ($budgetId !== null) {
            $this->ensure(
                NotificationRule::class,
                ['name' => 'Порог бюджета'],
                static fn(): NotificationRule => new NotificationRule(
                    'Порог бюджета',
                    NotificationEvent::BUDGET_THRESHOLD,
                    NotificationChannel::IN_APP,
                    ['budgetId' => $budgetId, 'percentAtLeast' => 80],
                    [(string) $adminId],
                    'Бюджет: превышен порог',
                    true,
                ),
            );
        }

        $invoice = $this->invoice('С-2026-001');
        $invoiceId = $invoice?->getId();
        if ($invoiceId !== null) {
            $this->ensure(
                NotificationRule::class,
                ['name' => 'Просроченный счёт'],
                static fn(): NotificationRule => new NotificationRule(
                    'Просроченный счёт',
                    NotificationEvent::INVOICE_OVERDUE,
                    NotificationChannel::EMAIL,
                    ['invoiceId' => $invoiceId],
                    ['admin@finik.local'],
                    'Счёт просрочен',
                    true,
                ),
            );
        }
    }

    private function seedBank(): void
    {
        $wallet = $this->wallet('Основной счёт');
        if (!$wallet instanceof Wallet || $wallet->getId() === null) {
            return;
        }

        $connection = $this->ensure(
            BankConnection::class,
            [
                'externalAccountNumber' => '40702810100000000001',
            ],
            static fn(): BankConnection => new BankConnection(
                BankProviderCode::MODULBANK->value,
                (int) $wallet->getId(),
                '40702810100000000001',
                'Демо-подключение банка',
                true,
            ),
        );

        if (!$connection instanceof BankConnection || $connection->getId() === null) {
            return;
        }

        $connectionId = $connection->getId();
        $today = new DateTimeImmutable('today');

        $this->ensure(
            BankSyncLog::class,
            [
                'bank_connection_id' => $connectionId,
                'syncType' => 'statement',
                'status' => BankSyncStatus::SUCCESS->value,
            ],
            static fn(): BankSyncLog => new BankSyncLog(
                $connection,
                'statement',
                BankSyncStatus::SUCCESS->value,
                $today->modify('-1 day'),
                $today,
                12,
            ),
        );
        $this->ensure(
            BankSyncLog::class,
            [
                'bank_connection_id' => $connectionId,
                'syncType' => 'statement',
                'status' => BankSyncStatus::FAILED->value,
            ],
            static fn(): BankSyncLog => new BankSyncLog(
                $connection,
                'statement',
                BankSyncStatus::FAILED->value,
                $today->modify('-2 days'),
                $today->modify('-1 day'),
                0,
                'Таймаут банковского API (демо).',
            ),
        );

        $transaction = $this->firstTransaction();
        $transactionId = $transaction?->getId();
        if ($transactionId !== null) {
            $this->ensure(
                BankStatementImport::class,
                [
                    'bank_connection_id' => $connectionId,
                    'external_operation_id' => 'seed-bank-op-1',
                ],
                static fn(): BankStatementImport => new BankStatementImport(
                    $connection,
                    'seed-bank-op-1',
                    $transactionId,
                ),
            );
        }
    }

    private function seedBot(int $adminId): void
    {
        $this->ensure(
            BotLinkCode::class,
            ['code' => '123456'],
            static fn(): BotLinkCode => new BotLinkCode(
                '123456',
                $adminId,
                (new DateTimeImmutable())->modify('+10 minutes'),
            ),
        );
        $this->ensure(
            BotProcessedUpdate::class,
            ['provider' => BotProvider::TELEGRAM->value, 'updateId' => 'seed-update-1'],
            static fn(): BotProcessedUpdate => new BotProcessedUpdate(
                BotProvider::TELEGRAM->value,
                'seed-update-1',
                new DateTimeImmutable('-1 day'),
            ),
        );
        $this->ensure(
            BotUserLink::class,
            ['provider' => BotProvider::TELEGRAM->value, 'externalUserId' => 'seed-telegram-1'],
            static fn(): BotUserLink => new BotUserLink(
                BotProvider::TELEGRAM->value,
                'seed-telegram-1',
                $adminId,
                'Администратор',
            ),
        );
    }

    private function seedCrmEvents(): void
    {
        $today = new DateTimeImmutable('today');

        $this->ensure(
            CrmEvent::class,
            [
                'provider' => CrmProvider::AMO_CRM->value,
                'externalId' => 'seed-crm-1',
                'eventType' => CrmEventType::DEAL_WON->value,
            ],
            static fn(): CrmEvent => new CrmEvent(
                CrmProvider::AMO_CRM->value,
                'seed-crm-1',
                CrmEventType::DEAL_WON->value,
                25_000_000,
                'RUB',
                'ООО Ромашка',
                'petrov@romashka.ru',
                '+7 900 200-20-01',
                '7701234567',
                'Поставка офисной мебели',
                $today->modify('-2 days'),
                '{"source":"seed"}',
            ),
        );
        $this->ensure(
            CrmEvent::class,
            [
                'provider' => CrmProvider::BITRIX24->value,
                'externalId' => 'seed-crm-2',
                'eventType' => CrmEventType::DEAL_LOST->value,
            ],
            static fn(): CrmEvent => new CrmEvent(
                CrmProvider::BITRIX24->value,
                'seed-crm-2',
                CrmEventType::DEAL_LOST->value,
                50_000_000,
                'RUB',
                'ПАО Газпром',
                null,
                null,
                '7736050003',
                'Модернизация склада',
                $today->modify('-12 days'),
                '{"source":"seed"}',
            ),
        );
        $this->ensure(
            CrmEvent::class,
            [
                'provider' => CrmProvider::AMO_CRM->value,
                'externalId' => 'seed-crm-3',
                'eventType' => CrmEventType::DEAL_STAGE_CHANGED->value,
            ],
            static fn(): CrmEvent => new CrmEvent(
                CrmProvider::AMO_CRM->value,
                'seed-crm-3',
                CrmEventType::DEAL_STAGE_CHANGED->value,
                120_000_000,
                'RUB',
                'ПАО Газпром',
                'ivanova@gazprom.ru',
                null,
                '7736050003',
                'Аренда склада',
                $today->modify('+30 days'),
                '{"source":"seed"}',
            ),
        );
    }

    private function seedImports(int $adminId): void
    {
        $session = $this->ensure(
            ImportSession::class,
            ['fileName' => 'seed-import-2026-11.csv'],
            static fn(): ImportSession => new ImportSession(
                'seed-import-2026-11.csv',
                2_048,
                'seed/imports/seed-import-2026-11.csv',
                ['date', 'amount', 'description'],
                ['date' => 0, 'amount' => 1, 'description' => 2],
                (string) $adminId,
            ),
        );

        if (!$session instanceof ImportSession || $session->getId() === null) {
            return;
        }

        $sessionId = $session->getId();
        $fingerprint = hash('sha256', 'seed-import-row-1');
        $transaction = $this->firstTransaction();

        $this->ensure(
            ImportRowFingerprint::class,
            ['fingerprint' => $fingerprint],
            static fn(): ImportRowFingerprint => new ImportRowFingerprint(
                $fingerprint,
                $sessionId,
                $transaction?->getId(),
            ),
        );
    }

    private function seedJobs(): void
    {
        /** @var list<array{0: JobType, 1: array<string, int>}> $jobs */
        $jobs = [
            [JobType::BankStatementSync, ['connectionId' => 1]],
            [JobType::RecurringRun, []],
            [JobType::NotificationProcess, ['limit' => 50]],
        ];

        foreach ($jobs as [$type, $payload]) {
            $this->ensure(
                Job::class,
                ['type' => $type->value],
                static fn(): Job => new Job($type, $payload),
            );
        }
    }

    private function seedAuditLogs(int $adminId): void
    {
        $invoice = $this->invoice('С-2026-001');
        $invoiceEntityId = $invoice?->getId();
        if ($invoiceEntityId !== null) {
            $invoiceId = (string) $invoiceEntityId;
            $this->ensure(
                AuditLog::class,
                [
                    'entityType' => 'invoice',
                    'entityId' => $invoiceId,
                    'action' => AuditAction::Create->value,
                    'userId' => (string) $adminId,
                ],
                static fn(): AuditLog => new AuditLog(
                    'invoice',
                    $invoiceId,
                    AuditAction::Create->value,
                    (string) $adminId,
                    ['number' => ['old' => null, 'new' => 'С-2026-001']],
                ),
            );
        }

        $deal = $this->findOne(Deal::class, ['externalId' => 'seed-deal-1']);
        $dealEntityId = $deal?->getId();
        if ($dealEntityId !== null) {
            $dealId = (string) $dealEntityId;
            $this->ensure(
                AuditLog::class,
                [
                    'entityType' => 'deal',
                    'entityId' => $dealId,
                    'action' => AuditAction::Update->value,
                    'userId' => (string) $adminId,
                ],
                static fn(): AuditLog => new AuditLog(
                    'deal',
                    $dealId,
                    AuditAction::Update->value,
                    (string) $adminId,
                    ['stage' => ['old' => 'Новый лид', 'new' => 'Квалификация']],
                ),
            );
        }

        $contact = $this->findOne(Contact::class, ['email' => 'petrov@romashka.ru']);
        $contactEntityId = $contact?->getId();
        if ($contactEntityId !== null) {
            $contactId = (string) $contactEntityId;
            $this->ensure(
                AuditLog::class,
                [
                    'entityType' => 'contact',
                    'entityId' => $contactId,
                    'action' => AuditAction::Create->value,
                    'userId' => (string) $adminId,
                ],
                static fn(): AuditLog => new AuditLog(
                    'contact',
                    $contactId,
                    AuditAction::Create->value,
                    (string) $adminId,
                    ['fullName' => ['old' => null, 'new' => 'Петров Пётр Петрович']],
                ),
            );
        }
    }

    private function seedAttachments(int $adminId): void
    {
        $invoice = $this->invoice('С-2026-001');
        $invoiceEntityId = $invoice?->getId();
        if ($invoiceEntityId !== null) {
            $invoiceId = (string) $invoiceEntityId;
            $this->ensure(
                Attachment::class,
                [
                    'entityType' => Attachment::ENTITY_TYPE_INVOICE,
                    'entityId' => $invoiceId,
                    'fileName' => 'schet-S-2026-001.pdf',
                ],
                static fn(): Attachment => new Attachment(
                    Attachment::ENTITY_TYPE_INVOICE,
                    $invoiceId,
                    'schet-S-2026-001.pdf',
                    'application/pdf',
                    245_760,
                    'seed/attachments/schet-S-2026-001.pdf',
                    (string) $adminId,
                ),
            );
        }

        $contract = $this->contract('Д-2026-001');
        $contractEntityId = $contract?->getId();
        if ($contractEntityId !== null) {
            $contractId = (string) $contractEntityId;
            $this->ensure(
                Attachment::class,
                [
                    'entityType' => Attachment::ENTITY_TYPE_CONTRACT,
                    'entityId' => $contractId,
                    'fileName' => 'dogovor-D-2026-001.pdf',
                ],
                static fn(): Attachment => new Attachment(
                    Attachment::ENTITY_TYPE_CONTRACT,
                    $contractId,
                    'dogovor-D-2026-001.pdf',
                    'application/pdf',
                    512_000,
                    'seed/attachments/dogovor-D-2026-001.pdf',
                    (string) $adminId,
                ),
            );
        }
    }

    private function seedIdempotencyKeys(int $adminId): void
    {
        $now = new DateTimeImmutable();
        $userId = (string) $adminId;

        $this->ensure(
            IdempotencyKey::class,
            ['idempotency_key' => 'seed-idempotency-1', 'user_id' => $userId],
            static fn(): IdempotencyKey => new IdempotencyKey(
                'seed-idempotency-1',
                'POST /api/v1/invoices',
                hash('sha256', 'seed-request-1'),
                $now,
                $now->modify('+1 day'),
                $userId,
                201,
                '{"id":1}',
                'application/json',
            ),
        );
        $this->ensure(
            IdempotencyKey::class,
            ['idempotency_key' => 'seed-idempotency-2', 'user_id' => $userId],
            static fn(): IdempotencyKey => new IdempotencyKey(
                'seed-idempotency-2',
                'POST /api/v1/transactions',
                hash('sha256', 'seed-request-2'),
                $now,
                $now->modify('+1 day'),
                $userId,
                201,
                '{"id":2}',
                'application/json',
            ),
        );
    }

    private function seedApiTokens(int $adminId): void
    {
        $tokenHash = hash('sha256', 'seed-demo-api-token');

        $this->ensure(
            ApiToken::class,
            ['tokenHash' => $tokenHash],
            static fn(): ApiToken => new ApiToken(
                $tokenHash,
                $adminId,
                (new DateTimeImmutable())->modify('+30 days'),
            ),
        );
    }

    private function seedLoginAttempts(): void
    {
        $emailHash = hash('sha256', 'demo.user@finik.local');
        $attemptedAt = new DateTimeImmutable('2026-01-15 09:00:00');

        $this->ensure(
            LoginAttempt::class,
            [
                'emailHash' => $emailHash,
                'ip' => '127.0.0.1',
                'attemptedAt' => $attemptedAt,
                'success' => true,
            ],
            static fn(): LoginAttempt => new LoginAttempt(
                $emailHash,
                '127.0.0.1',
                $attemptedAt,
                true,
            ),
        );

        $failedAt = new DateTimeImmutable('2026-01-15 09:05:00');
        $this->ensure(
            LoginAttempt::class,
            [
                'emailHash' => $emailHash,
                'ip' => '127.0.0.1',
                'attemptedAt' => $failedAt,
                'success' => false,
            ],
            static fn(): LoginAttempt => new LoginAttempt(
                $emailHash,
                '127.0.0.1',
                $failedAt,
                false,
            ),
        );
    }

    private function seedUserAccess(int $adminId, ?int $legalEntityId): void
    {
        if ($legalEntityId === null) {
            return;
        }

        $this->ensure(
            UserLegalEntityAccess::class,
            ['userId' => $adminId, 'legalEntityId' => $legalEntityId],
            static fn(): UserLegalEntityAccess => new UserLegalEntityAccess($adminId, $legalEntityId),
        );
    }

    private function seedRoleScopes(): void
    {
        $wallet = $this->wallet('Основной счёт');
        $walletId = $wallet?->getId();
        if ($walletId !== null) {
            $this->ensure(
                RoleObjectScope::class,
                [
                    'role' => 'admin',
                    'resourceType' => RoleObjectScope::RESOURCE_TYPE_WALLET,
                    'resourceId' => $walletId,
                ],
                static fn(): RoleObjectScope => new RoleObjectScope(
                    'admin',
                    RoleObjectScope::RESOURCE_TYPE_WALLET,
                    $walletId,
                ),
            );
        }

        $budget = $this->budget();
        $budgetId = $budget?->getId();
        if ($budgetId !== null) {
            $this->ensure(
                RoleObjectScope::class,
                [
                    'role' => 'admin',
                    'resourceType' => RoleObjectScope::RESOURCE_TYPE_BUDGET,
                    'resourceId' => $budgetId,
                ],
                static fn(): RoleObjectScope => new RoleObjectScope(
                    'admin',
                    RoleObjectScope::RESOURCE_TYPE_BUDGET,
                    $budgetId,
                ),
            );
        }
    }

    private function seedApprovalRules(): void
    {
        $this->ensure(
            ApprovalRule::class,
            [
                'entityType' => 'payment_request',
                'thresholdAmount' => 1_000_000,
                'role' => 'manager',
            ],
            static fn(): ApprovalRule => new ApprovalRule('payment_request', 1_000_000, 'manager'),
        );
        $this->ensure(
            ApprovalRule::class,
            [
                'entityType' => 'invoice',
                'thresholdAmount' => 50_000_000,
                'role' => 'accountant',
            ],
            static fn(): ApprovalRule => new ApprovalRule('invoice', 50_000_000, 'accountant'),
        );
    }

    private function seedPaymentRequests(int $adminId): void
    {
        $today = new DateTimeImmutable('today');
        $project = $this->findOne(Project::class, ['code' => 'PRJ-2026-001']);
        $warehouseProject = $this->findOne(Project::class, ['code' => 'PRJ-2026-002']);
        $budget = $this->budget();
        $wallet = $this->wallet('Основной счёт');
        $gazprom = $this->counterparty('7736050003');
        $techno = $this->counterparty('5003123456');
        $rent = $this->category('Аренда', 'expense');
        $purchase = $this->category('Закупка товаров', 'expense');

        $request = $this->ensure(
            PaymentRequest::class,
            ['number' => 'ЗП-2026-001'],
            static fn(): PaymentRequest => new PaymentRequest(
                'ЗП-2026-001',
                4_500_000,
                'RUB',
                $today->modify('+10 days'),
                $adminId,
                $project?->getId(),
                $budget?->getId(),
                $gazprom?->getId(),
                $wallet?->getId(),
                $rent?->getId(),
                'Оплата аренды склада за ноябрь.',
            ),
        );

        if ($request instanceof PaymentRequest) {
            $requestId = $request->getId();
            if ($requestId !== null) {
                if ($request->getStatus() === PaymentRequestStatus::DRAFT) {
                    $request->submit();
                    $this->entityManager->persist($request)->run();
                }

                $this->ensure(
                    PaymentRequestApproval::class,
                    ['requestId' => $requestId, 'approverId' => $adminId],
                    static fn(): PaymentRequestApproval => new PaymentRequestApproval(
                        $requestId,
                        $adminId,
                    ),
                );
            }
        }

        $approved = $this->ensure(
            PaymentRequest::class,
            ['number' => 'ЗП-2026-002'],
            static fn(): PaymentRequest => new PaymentRequest(
                'ЗП-2026-002',
                12_000_000,
                'RUB',
                $today->modify('+15 days'),
                $adminId,
                $warehouseProject?->getId(),
                $budget?->getId(),
                $techno?->getId(),
                $wallet?->getId(),
                $purchase?->getId(),
                'Оплата сервисного обслуживания оборудования.',
            ),
        );

        if ($approved instanceof PaymentRequest) {
            $requestId = $approved->getId();
            if ($requestId !== null) {
                if ($approved->getStatus() === PaymentRequestStatus::DRAFT) {
                    $approved->submit();
                }
                if ($approved->getStatus() === PaymentRequestStatus::PENDING) {
                    $approved->markApproved($today);
                }
                $this->entityManager->persist($approved)->run();

                $approval = $this->ensure(
                    PaymentRequestApproval::class,
                    ['requestId' => $requestId, 'approverId' => $adminId],
                    static fn(): PaymentRequestApproval => new PaymentRequestApproval(
                        $requestId,
                        $adminId,
                    ),
                );

                if ($approval instanceof PaymentRequestApproval && !$approval->isDecided()) {
                    $approval->approve('Согласовано (демо).', DecidedVia::WEB, $today);
                    $this->entityManager->persist($approval)->run();
                }
            }
        }
    }

    private function seedApprovalRequests(int $adminId): void
    {
        $rule = $this->findOne(
            ApprovalRule::class,
            [
                'entityType' => 'payment_request',
                'thresholdAmount' => 1_000_000,
                'role' => 'manager',
            ],
        );
        $ruleId = $rule?->getId();

        $paymentRequest = $this->requireOne(PaymentRequest::class, ['number' => 'ЗП-2026-001']);
        $paymentRequestId = $paymentRequest->getId();
        if ($paymentRequestId !== null) {
            $this->ensure(
                ApprovalRequest::class,
                ['entityType' => 'payment_request', 'entityId' => $paymentRequestId],
                static function () use ($paymentRequestId, $adminId, $ruleId): ApprovalRequest {
                    $request = new ApprovalRequest('payment_request', $paymentRequestId, $adminId);
                    if ($ruleId !== null) {
                        $request->setRuleId($ruleId);
                    }

                    return $request;
                },
            );
        }

        $invoice = $this->requireOne(Invoice::class, ['number' => 'С-2026-001']);
        $invoiceId = $invoice->getId();
        if ($invoiceId !== null) {
            $approval = $this->ensure(
                ApprovalRequest::class,
                ['entityType' => 'invoice', 'entityId' => $invoiceId],
                static fn(): ApprovalRequest => new ApprovalRequest('invoice', $invoiceId, $adminId),
            );

            if ($approval instanceof ApprovalRequest && $approval->getStatus() === ApprovalStatus::PENDING) {
                $approval->approve($adminId, 'Согласовано (демо).');
                $this->entityManager->persist($approval)->run();
            }
        }
    }

    private function seedApprovalRouteAndToken(int $adminId): void
    {
        $this->ensure(
            ApprovalRoute::class,
            ['name' => 'Маршрут согласования платежей'],
            static fn(): ApprovalRoute => new ApprovalRoute(
                'Маршрут согласования платежей',
                ['amount' => ['from' => 1_000_000]],
                [
                    ['order' => 1, 'role' => 'manager', 'mode' => StepMode::ALL->value],
                    ['order' => 2, 'role' => 'accountant', 'mode' => StepMode::ANY->value],
                ],
            ),
        );

        $paymentRequest = $this->requireOne(PaymentRequest::class, ['number' => 'ЗП-2026-001']);
        $requestId = $paymentRequest->getId();
        if ($requestId === null) {
            return;
        }

        $token = hash('sha256', 'seed-approval-token-1');

        $this->ensure(
            ApprovalToken::class,
            ['token' => $token],
            static fn(): ApprovalToken => new ApprovalToken(
                $token,
                $requestId,
                $adminId,
                new DateTimeImmutable(),
            ),
        );
    }

    private function seedPaymentExecution(int $adminId): void
    {
        $request = $this->requireOne(PaymentRequest::class, ['number' => 'ЗП-2026-002']);
        $requestId = $request->getId();
        if ($requestId === null) {
            return;
        }

        $submission = $this->ensure(
            PaymentSubmission::class,
            ['paymentRequestId' => $requestId, 'channel' => 'file_1c'],
            static fn(): PaymentSubmission => new PaymentSubmission(
                $requestId,
                'file_1c',
                PaymentStatus::SIGNED,
                $adminId,
                'seed-bank-payment-1',
                null,
                'Файл для банка сформирован (демо).',
                '{"source":"seed"}',
            ),
        );

        $submissionId = $submission instanceof PaymentSubmission ? $submission->getId() : null;
        if ($submissionId === null) {
            return;
        }

        $export = $this->ensure(
            PaymentExport::class,
            ['paymentSubmissionId' => $submissionId, 'fileName' => 'payment-2026-002.txt'],
            static fn(): PaymentExport => new PaymentExport(
                $submissionId,
                'payment-2026-002.txt',
                "1CClientBankExchange\nВерсияФормата=1.03\nОтправитель=ООО Финик\nПолучатель=ПАО Сбербанк\nСумма=120000.00\n",
                $adminId,
            ),
        );

        $exportId = $export instanceof PaymentExport ? $export->getId() : null;
        if (
            $exportId !== null
            && $submission instanceof PaymentSubmission
            && $submission->getExportId() === null
        ) {
            $submission->changeExportId($exportId);
            $this->entityManager->persist($submission)->run();
        }
    }

    private function seedInvoicePayments(): void
    {
        $invoice = $this->requireOne(Invoice::class, ['number' => 'С-2026-001']);
        $transaction = $this->firstTransaction();
        if ($transaction === null) {
            return;
        }

        $invoiceId = $invoice->getId();
        $transactionId = $transaction->getId();
        if ($invoiceId === null || $transactionId === null) {
            return;
        }

        $amount = $invoice->getAmount();
        $paidAt = $transaction->getDate();

        $this->ensure(
            InvoicePayment::class,
            ['invoiceId' => $invoiceId, 'transactionId' => $transactionId],
            static fn(): InvoicePayment => new InvoicePayment(
                $invoiceId,
                $transactionId,
                $amount,
                $paidAt,
            ),
        );
    }

    private function seedVatInvoices(): void
    {
        $today = new DateTimeImmutable('today');
        $invoice = $this->requireOne(Invoice::class, ['number' => 'С-2026-001']);
        $contract = $this->contract('Д-2026-001');
        $romashka = $this->requireOne(Counterparty::class, ['inn' => '7701234567']);

        $invoiceId = $invoice->getId();
        $counterpartyId = $romashka->getId();
        if ($invoiceId === null || $counterpartyId === null) {
            return;
        }

        $contractId = $contract?->getId();

        $sale = $this->ensure(
            VatInvoice::class,
            ['number' => 'НДС-2026-001'],
            static fn(): VatInvoice => new VatInvoice(
                'НДС-2026-001',
                $today->modify('-10 days'),
                VatInvoiceKind::SALE,
                $counterpartyId,
                20_833_333,
                4_166_667,
                25_000_000,
                20,
                $contractId,
                $invoiceId,
            ),
        );

        if ($sale instanceof VatInvoice && $sale->isDraft()) {
            $sale->issue();
            $this->entityManager->persist($sale)->run();
        }

        $purchaseInvoice = $this->requireOne(Invoice::class, ['number' => 'С-2026-003']);
        $techno = $this->requireOne(Counterparty::class, ['inn' => '5003123456']);
        $purchaseInvoiceId = $purchaseInvoice->getId();
        $technoId = $techno->getId();
        if ($purchaseInvoiceId === null || $technoId === null) {
            return;
        }

        $purchaseContract = $this->contract('Д-2026-003');

        $purchase = $this->ensure(
            VatInvoice::class,
            ['number' => 'НДС-2026-002'],
            static fn(): VatInvoice => new VatInvoice(
                'НДС-2026-002',
                $today->modify('-8 days'),
                VatInvoiceKind::PURCHASE,
                $technoId,
                3_750_000,
                750_000,
                4_500_000,
                20,
                $purchaseContract?->getId(),
                $purchaseInvoiceId,
            ),
        );

        if ($purchase instanceof VatInvoice && $purchase->isDraft()) {
            $purchase->issue();
            $this->entityManager->persist($purchase)->run();
        }
    }

    private function seedCounterpartyMergeLog(int $adminId): void
    {
        $canonical = $this->counterparty('7701234567');
        $merged = $this->counterparty('5006123456');
        $canonicalId = $canonical?->getId();
        $mergedId = $merged?->getId();
        if ($canonicalId === null || $mergedId === null) {
            return;
        }

        $this->ensure(
            CounterpartyMergeLog::class,
            ['canonicalId' => $canonicalId, 'mergedId' => $mergedId],
            static fn(): CounterpartyMergeLog => new CounterpartyMergeLog(
                $canonicalId,
                $mergedId,
                ['reason' => 'seed-demo', 'mergedInn' => '5006123456'],
                $adminId,
            ),
        );
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @param array<string, mixed> $scope
     * @param callable(): (T|null) $create
     * @return T|null
     */
    private function ensure(string $class, array $scope, callable $create): ?object
    {
        /** @var T|null $existing */
        $existing = $this->orm->getRepository($class)->findOne($scope);
        if ($existing !== null) {
            return $existing;
        }

        $entity = $create();
        if ($entity === null) {
            return null;
        }

        $this->entityManager->persist($entity)->run();
        $this->created++;

        return $entity;
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @param array<string, mixed> $scope
     * @return T|null
     */
    private function findOne(string $class, array $scope): ?object
    {
        /** @var T|null $entity */
        $entity = $this->orm->getRepository($class)->findOne($scope);

        return $entity;
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @param array<string, mixed> $scope
     * @return T
     */
    private function requireOne(string $class, array $scope): object
    {
        $entity = $this->findOne($class, $scope);
        if ($entity === null) {
            throw new \RuntimeException(sprintf('Seed base entity %s not found', $class));
        }

        return $entity;
    }

    private function adminUserId(): ?int
    {
        $user = $this->userRepository->findByEmail(self::ADMIN_EMAIL);
        if ($user === null) {
            $user = $this->authService->createUser(self::ADMIN_EMAIL, self::ADMIN_PASSWORD);
        }

        return $user->getId();
    }

    private function legalEntityId(): ?int
    {
        return $this->findOne(LegalEntity::class, ['name' => self::LEGAL_ENTITY_NAME])?->getId();
    }

    private function wallet(string $name): ?Wallet
    {
        return $this->findOne(Wallet::class, ['name' => $name]);
    }

    private function category(string $name, string $type): ?Category
    {
        return $this->findOne(Category::class, ['name' => $name, 'type' => $type]);
    }

    private function counterparty(string $inn): ?Counterparty
    {
        return $this->findOne(Counterparty::class, ['inn' => $inn]);
    }

    private function contract(string $number): ?Contract
    {
        return $this->findOne(Contract::class, ['number' => $number]);
    }

    private function invoice(string $number): ?Invoice
    {
        return $this->findOne(Invoice::class, ['number' => $number]);
    }

    private function budget(): ?Budget
    {
        $rent = $this->category('Аренда', 'expense');
        $rentId = $rent?->getId();
        if ($rentId === null) {
            return null;
        }

        return $this->findOne(Budget::class, ['category_id' => $rentId]);
    }

    private function firstTransaction(): ?Transaction
    {
        return $this->findOne(Transaction::class, ['type' => Transaction::TYPE_INCOME]);
    }

    private function seedEmployeeProfileDemo(): void
    {
        $today = new DateTimeImmutable('today');
        $profiles = [
            'Смирнова Анна Сергеевна' => [
                'phone' => '+79990000011',
                'email' => 'smirnova@finik.local',
                'birthDate' => $this->birthdayWithinDays($today, 7, 1985),
                'address' => 'г. Москва, ул. Тверская, д. 12, кв. 5',
            ],
            'Кузнецов Дмитрий Игоревич' => [
                'phone' => '+79990000022',
                'email' => 'kuznetsov@finik.local',
                'birthDate' => $this->birthdayWithinDays($today, 18, 1988),
                'address' => 'г. Москва, ул. Арбат, д. 7, кв. 14',
            ],
            'Волкова Мария Павловна' => [
                'phone' => '+79990000033',
                'email' => 'volkova@finik.local',
                'birthDate' => $this->birthdayWithinDays($today, 26, 1992),
                'probationEndDate' => $today->modify('+14 days'),
            ],
            'Соколов Илья Андреевич' => [
                'phone' => '+79990000044',
                'email' => 'sokolov@finik.local',
                'birthDate' => new DateTimeImmutable('1987-05-15'),
                'address' => 'г. Москва, ул. Лесная, д. 3, кв. 9',
            ],
        ];

        foreach ($profiles as $fullName => $fields) {
            $profileEmployee = $this->findOne(Employee::class, ['fullName' => $fullName]);
            if ($profileEmployee instanceof Employee) {
                $this->fillEmployeeProfileFields($profileEmployee, $fields);
            }
        }

        $employee = $this->findOne(Employee::class, ['fullName' => 'Смирнова Анна Сергеевна']);
        if (!$employee instanceof Employee || $employee->getId() === null) {
            return;
        }
        $id = (int) $employee->getId();

        $this->ensure(EmployeeEducation::class, ['employee_id' => $id, 'institution' => 'МГУ им. М. В. Ломоносова'], static fn(): EmployeeEducation => new EmployeeEducation($id, 'higher', 'МГУ им. М. В. Ломоносова', 'Экономический', 'Бухгалтерский учёт', 2012, 'ВК-001'));
        $this->ensure(EmployeeCertification::class, ['employee_id' => $id, 'number' => 'CERT-001'], static fn(): EmployeeCertification => new EmployeeCertification($id, 'Главный бухгалтер', 'ИПБ России', $today->modify('-1 year'), $today->modify('+1 year'), 'CERT-001'));
        $this->ensure(EmployeeCertification::class, ['employee_id' => $id, 'number' => 'CERT-002'], static fn(): EmployeeCertification => new EmployeeCertification($id, 'Охрана труда', 'Учебный центр «Профи»', $today->modify('-1 year'), $today->modify('+12 days'), 'CERT-002'));
        $this->ensure(EmployeeMilitary::class, ['employee_id' => $id], static fn(): EmployeeMilitary => new EmployeeMilitary($id, 'рядовой', 'годен', 'ВУС-1', 'general'));
        $this->ensure(EmployeeConsent::class, ['employee_id' => $id, 'type' => 'personal_data'], static fn(): EmployeeConsent => new EmployeeConsent($id, 'personal_data', $today->modify('-30 days'), $today->modify('+1 year')));
        $this->ensure(EmployeeConsent::class, ['employee_id' => $id, 'type' => 'medical'], static fn(): EmployeeConsent => new EmployeeConsent($id, 'medical', $today->modify('-1 year'), $today->modify('+15 days')));
        $this->ensure(EmployeeContact::class, ['employee_id' => $id, 'phone' => '+79990000001'], static fn(): EmployeeContact => new EmployeeContact($id, 'emergency', 'Петрова Мария', 'супруга', '+79990000001', 'petrova@example.com'));
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function fillEmployeeProfileFields(Employee $employee, array $fields): void
    {
        $changed = false;

        if (array_key_exists('phone', $fields) && $employee->getPhone() === null && is_string($fields['phone'])) {
            $employee->changePhone($fields['phone']);
            $changed = true;
        }
        if (array_key_exists('email', $fields) && $employee->getEmail() === null && is_string($fields['email'])) {
            $employee->changeEmail($fields['email']);
            $changed = true;
        }
        if (array_key_exists('birthDate', $fields) && $employee->getBirthDate() === null && $fields['birthDate'] instanceof DateTimeImmutable) {
            $employee->changeBirthDate($fields['birthDate']);
            $changed = true;
        }
        if (array_key_exists('address', $fields) && $employee->getAddress() === null && is_string($fields['address'])) {
            $employee->changeAddress($fields['address']);
            $changed = true;
        }
        if (array_key_exists('probationEndDate', $fields) && $employee->getProbationEndDate() === null && $fields['probationEndDate'] instanceof DateTimeImmutable) {
            $employee->changeProbationEndDate($fields['probationEndDate']);
            $changed = true;
        }

        if ($changed) {
            $this->entityManager->persist($employee)->run();
        }
    }

    private function birthdayWithinDays(DateTimeImmutable $today, int $offsetDays, int $birthYear): DateTimeImmutable
    {
        $upcoming = $today->modify(sprintf('+%d days', $offsetDays));
        $month = (int) $upcoming->format('n');
        $day = (int) $upcoming->format('j');
        $year = $birthYear;
        while (!checkdate($month, $day, $year)) {
            $year--;
        }

        return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day));
    }

    private function seedEmployeeAbsenceDemo(): void
    {
        $today = new DateTimeImmutable('today');
        $manager = $this->findOne(Employee::class, ['fullName' => 'Кузнецов Дмитрий Игоревич']);
        if (!$manager instanceof Employee || $manager->getId() === null) {
            return;
        }
        $managerId = (int) $manager->getId();

        $sickLeaveType = $this->findOne(AbsenceType::class, ['code' => 'sick_leave']);
        if ($sickLeaveType instanceof AbsenceType && $sickLeaveType->getId() !== null) {
            $typeId = (int) $sickLeaveType->getId();
            [$sickStart, $sickEnd] = $this->demoSickLeavePeriod($today);
            $this->ensure(Absence::class, [
                'employee_id' => $managerId,
                'type_id' => $typeId,
                'start_date' => $sickStart,
                'end_date' => $sickEnd,
                'deleted_at' => null,
            ], static fn(): Absence => new Absence(
                $managerId,
                $typeId,
                $sickStart,
                $sickEnd,
                'Больничный (демо)',
            ));
        }

        $vacationType = $this->findOne(AbsenceType::class, ['code' => 'vacation']);
        if ($vacationType instanceof AbsenceType && $vacationType->getId() !== null) {
            $typeId = (int) $vacationType->getId();
            [$vacationStart, $vacationEnd] = $this->demoUpcomingVacationPeriod($today);
            $this->ensure(Absence::class, [
                'employee_id' => $managerId,
                'type_id' => $typeId,
                'start_date' => $vacationStart,
                'end_date' => $vacationEnd,
                'deleted_at' => null,
            ], static fn(): Absence => new Absence(
                $managerId,
                $typeId,
                $vacationStart,
                $vacationEnd,
                'Ежегодный оплачиваемый отпуск (демо)',
            ));
        }
    }

    /**
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}
     */
    private function demoSickLeavePeriod(DateTimeImmutable $today): array
    {
        $start = new DateTimeImmutable($today->modify('-3 months')->format('Y-m-d'));

        return [$start, $start->modify('+4 days')];
    }

    /**
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}
     */
    private function demoUpcomingVacationPeriod(DateTimeImmutable $today): array
    {
        $start = new DateTimeImmutable($today->modify('+5 days')->format('Y-m-d'));
        $end = $start->modify('+6 days');
        $yearEnd = new DateTimeImmutable($start->format('Y') . '-12-31');
        if ($end > $yearEnd) {
            $end = $yearEnd;
        }

        return [$start, $end];
    }

    private function seedEnforcementDemo(int $adminId): void
    {
        $today = new DateTimeImmutable('today');
        $periodStart = $today->format('Y') . '-01-01';

        $manager = $this->findOne(Employee::class, ['fullName' => 'Кузнецов Дмитрий Игоревич']);
        if ($manager instanceof Employee && $manager->getId() !== null) {
            $managerId = (int) $manager->getId();
            $basisDocument = 'Исполнительный лист №123-2026';
            $existing = $this->findOne(EnforcementDocument::class, [
                'employee_id' => $managerId,
                'basis_document' => $basisDocument,
            ]);
            if (!$existing instanceof EnforcementDocument) {
                $this->enforcement->createDocument([
                    'employeeId' => $managerId,
                    'kind' => 'alimony',
                    'recipient' => 'Кузнецова Ольга Сергеевна',
                    'basisDocument' => $basisDocument,
                    'percentBps' => 2500,
                    'periodStart' => $periodStart,
                    'priority' => 1,
                ], $adminId);
                $this->created++;
            }
        }

        $analyst = $this->findOne(Employee::class, ['fullName' => 'Волкова Мария Павловна']);
        if ($analyst instanceof Employee && $analyst->getId() !== null) {
            $analystId = (int) $analyst->getId();
            $basisDocument = 'Исполнительный лист №456-2026';
            $existing = $this->findOne(EnforcementDocument::class, [
                'employee_id' => $analystId,
                'basis_document' => $basisDocument,
            ]);
            if (!$existing instanceof EnforcementDocument) {
                $this->enforcement->createDocument([
                    'employeeId' => $analystId,
                    'kind' => 'writ',
                    'recipient' => 'Волков Сергей Петрович',
                    'basisDocument' => $basisDocument,
                    'fixedAmountKopecks' => 500_000,
                    'periodStart' => $periodStart,
                    'priority' => 2,
                ], $adminId);
                $this->created++;
            }
        }
    }

    private function seedPayrollAccrualDemo(int $adminId): void
    {
        $today = new DateTimeImmutable('today');
        $manager = $this->findOne(Employee::class, ['fullName' => 'Кузнецов Дмитрий Игоревич']);
        $analyst = $this->findOne(Employee::class, ['fullName' => 'Волкова Мария Павловна']);
        $terminated = $this->findOne(Employee::class, ['fullName' => 'Соколов Илья Андреевич']);

        if ($manager instanceof Employee && $manager->getId() !== null) {
            $managerId = (int) $manager->getId();
            $existingSickLeave = $this->findOne(SickLeave::class, [
                'employee_id' => $managerId,
                'certificate_number' => 'ЭЛН-0001',
            ]);
            if (!$existingSickLeave instanceof SickLeave) {
                [$sickStart, $sickEnd] = $this->demoSickLeavePeriod($today);
                $sickLeave = $this->sickLeaves->create([
                    'employeeId' => $managerId,
                    'certificateNumber' => 'ЭЛН-0001',
                    'issueDate' => $sickStart->format('Y-m-d'),
                    'startDate' => $sickStart->format('Y-m-d'),
                    'endDate' => $sickEnd->format('Y-m-d'),
                    'cause' => 'general_illness',
                ], $adminId);
                $sickLeaveId = $sickLeave->getId();
                if ($sickLeaveId !== null && $sickLeave->isDraft()) {
                    $this->sickLeaves->approve($sickLeaveId, $adminId);
                }
                $this->created++;
            }
        }

        if ($analyst instanceof Employee && $analyst->getId() !== null) {
            $analystId = (int) $analyst->getId();
            $existingSickLeave = $this->findOne(SickLeave::class, [
                'employee_id' => $analystId,
                'certificate_number' => 'ЭЛН-0002',
            ]);
            if (!$existingSickLeave instanceof SickLeave) {
                $sickStart = new DateTimeImmutable($today->modify('-10 days')->format('Y-m-d'));
                $sickEnd = $sickStart->modify('+4 days');
                $this->sickLeaves->create([
                    'employeeId' => $analystId,
                    'certificateNumber' => 'ЭЛН-0002',
                    'issueDate' => $sickStart->format('Y-m-d'),
                    'startDate' => $sickStart->format('Y-m-d'),
                    'endDate' => $sickEnd->format('Y-m-d'),
                    'cause' => 'general_illness',
                    'manualEarningsYear1Kopecks' => 36_500_000,
                    'manualEarningsYear2Kopecks' => 39_000_000,
                    'insuranceExperienceMonthsOverride' => 120,
                ], $adminId);
                $this->created++;
            }
        }

        if ($manager instanceof Employee && $manager->getId() !== null) {
            $managerId = (int) $manager->getId();
            [$vacationStart, $vacationEnd] = $this->demoUpcomingVacationPeriod($today);
            $vacationOrder = $this->ensure(HrOrder::class, ['number' => 'ПР-0003'], static fn(): HrOrder => new HrOrder(
                'vacation',
                'ПР-0003',
                $today,
                $managerId,
                ['startDate' => $vacationStart->format('Y-m-d'), 'endDate' => $vacationEnd->format('Y-m-d')],
                'signed',
            ));
            $vacationOrderId = $vacationOrder instanceof HrOrder ? $vacationOrder->getId() : null;
            $absence = $this->findOne(Absence::class, [
                'employee_id' => $managerId,
                'start_date' => $vacationStart,
                'end_date' => $vacationEnd,
                'deleted_at' => null,
            ]);
            $absenceId = $absence instanceof Absence ? $absence->getId() : null;
            $existingVacation = $this->findOne(VacationCalculation::class, [
                'employee_id' => $managerId,
                'start_date' => $vacationStart,
                'end_date' => $vacationEnd,
            ]);
            if (!$existingVacation instanceof VacationCalculation) {
                $vacation = $this->vacations->create([
                    'employeeId' => $managerId,
                    'startDate' => $vacationStart->format('Y-m-d'),
                    'endDate' => $vacationEnd->format('Y-m-d'),
                    'hrOrderId' => $vacationOrderId,
                    'absenceId' => $absenceId,
                    'manualEarningsKopecks' => 12_000_000,
                ], $adminId);
                $vacationId = $vacation->getId();
                if ($vacationId !== null && $vacation->isDraft()) {
                    $this->vacations->approve($vacationId, $adminId);
                }
                $this->created++;
            }
        }

        if ($analyst instanceof Employee && $analyst->getId() !== null) {
            $analystId = (int) $analyst->getId();
            $vacationStart = new DateTimeImmutable($today->modify('-5 months')->format('Y-m-d'));
            $vacationEnd = $vacationStart->modify('+4 days');
            $existingVacation = $this->findOne(VacationCalculation::class, [
                'employee_id' => $analystId,
                'start_date' => $vacationStart,
                'end_date' => $vacationEnd,
            ]);
            if (!$existingVacation instanceof VacationCalculation) {
                $this->vacations->create([
                    'employeeId' => $analystId,
                    'startDate' => $vacationStart->format('Y-m-d'),
                    'endDate' => $vacationEnd->format('Y-m-d'),
                    'manualEarningsKopecks' => 15_000_000,
                ], $adminId);
                $this->created++;
            }
        }

        if ($analyst instanceof Employee && $analyst->getId() !== null) {
            $analystId = (int) $analyst->getId();
            $maternityStart = new DateTimeImmutable($today->modify('-140 days')->format('Y-m-d'));
            $existingBenefit = $this->findOne(EmployeeBenefit::class, [
                'employee_id' => $analystId,
                'kind' => 'maternity',
                'start_date' => $maternityStart,
            ]);
            if (!$existingBenefit instanceof EmployeeBenefit) {
                $benefit = $this->benefits->create([
                    'employeeId' => $analystId,
                    'kind' => 'maternity',
                    'mode' => 'informational',
                    'startDate' => $maternityStart->format('Y-m-d'),
                    'maternityCase' => 'normal',
                ], $adminId);
                $benefitId = $benefit->getId();
                if ($benefitId !== null && $benefit->isDraft()) {
                    $this->benefits->approve($benefitId, $adminId);
                }
                $this->created++;
            }
        }

        if ($manager instanceof Employee && $manager->getId() !== null) {
            $managerId = (int) $manager->getId();
            $childcareStart = new DateTimeImmutable($today->modify('first day of next month')->format('Y-m-d'));
            $existingBenefit = $this->findOne(EmployeeBenefit::class, [
                'employee_id' => $managerId,
                'kind' => 'childcare',
                'start_date' => $childcareStart,
            ]);
            if (!$existingBenefit instanceof EmployeeBenefit) {
                $this->benefits->create([
                    'employeeId' => $managerId,
                    'kind' => 'childcare',
                    'mode' => 'employer_paid',
                    'startDate' => $childcareStart->format('Y-m-d'),
                    'childOrder' => 1,
                    'manualEarningsYear1Kopecks' => 120_000_000,
                    'manualEarningsYear2Kopecks' => 120_000_000,
                ], $adminId);
                $this->created++;
            }
        }

        if ($terminated instanceof Employee && $terminated->getId() !== null) {
            $terminatedId = (int) $terminated->getId();
            $terminationDate = $terminated->getTerminationDate() ?? $today->modify('-1 month');
            for ($offset = 1; $offset <= 3; $offset++) {
                $periodStart = (new DateTimeImmutable($terminationDate->format('Y-m-01')))->modify(sprintf('-%d months', $offset));
                $periodEnd = $periodStart->modify('last day of this month');
                $existingPayment = $this->findOne(PayrollPayment::class, [
                    'employee_id' => $terminatedId,
                    'period_start' => $periodStart,
                    'period_end' => $periodEnd,
                ]);
                if (!$existingPayment instanceof PayrollPayment) {
                    $this->payrolls->create($terminatedId, $periodStart, $periodEnd);
                    $this->created++;
                }
            }
            $existingSeverance = $this->findOne(SeveranceCalculation::class, [
                'employee_id' => $terminatedId,
                'termination_date' => $terminationDate,
            ]);
            if (!$existingSeverance instanceof SeveranceCalculation) {
                $payload = [
                    'employeeId' => $terminatedId,
                    'terminationDate' => $terminationDate->format('Y-m-d'),
                ];
                $terminationOrder = $this->findOne(HrOrder::class, ['number' => 'ПР-0002']);
                if ($terminationOrder instanceof HrOrder && $terminationOrder->getId() !== null) {
                    $payload['terminationHrOrderId'] = $terminationOrder->getId();
                }
                $contract = $this->findOne(EmploymentContract::class, ['number' => 'ТД-0004']);
                if ($contract instanceof EmploymentContract && $contract->getId() !== null) {
                    $payload['contractId'] = $contract->getId();
                }
                $severance = $this->severances->create($payload, $adminId);
                $severanceId = $severance->getId();
                if ($severanceId !== null && $severance->isDraft()) {
                    $this->severances->approve($severanceId, $adminId);
                }
                $this->created++;
            }
        }
    }

    private function seedNdflDemo(): void
    {
        $this->ndflReports->syncAll();
    }
}
