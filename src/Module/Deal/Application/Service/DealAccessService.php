<?php

declare(strict_types=1);

namespace App\Module\Deal\Application\Service;

use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Service\DealAccessServiceInterface;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use App\Module\Settings\Domain\Enum\SettingKey;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;

use function in_array;

/**
 * Ограничение видимости сделок для менеджеров.
 *
 * Проверка дешёвая: роли пользователя читаются один раз, настройка — из
 * таблицы `settings`. При выключенной настройке (дефолт) ограничения нет.
 */
final readonly class DealAccessService implements DealAccessServiceInterface
{
    public function __construct(
        private SettingsServiceInterface $settings,
        private RbacServiceInterface $rbacService,
        private CurrentUserIdHolder $currentUser,
    ) {}

    public function restrictedResponsibleId(): ?int
    {
        $userId = $this->currentUser->get();
        if ($userId === null) {
            return null;
        }

        $roles = $this->rbacService->getRolesByUser((string) $userId);
        if (in_array('admin', $roles, true)) {
            return null;
        }
        if (!in_array('manager', $roles, true)) {
            return null;
        }

        $value = $this->settings->get(SettingKey::CrmManagersSeeOnlyOwnDeals->value);

        return (string) $value === '1' ? $userId : null;
    }

    public function canAccess(Deal $deal): bool
    {
        $responsibleId = $this->restrictedResponsibleId();

        return $responsibleId === null || $deal->getResponsibleId() === $responsibleId;
    }
}
