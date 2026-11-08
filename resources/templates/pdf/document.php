<?php

declare(strict_types=1);

/**
 * @var string $number
 * @var string $issuedAt
 * @var string $kind
 * @var string $status
 * @var string $counterparty
 * @var string $amount
 * @var string|null $title
 * @var string|null $description
 * @var string|false|null $extra
 * @var string|false|null $signatures
 */

require __DIR__ . '/_helpers.php';
?>
<table class="meta">
    <tr><td class="label">Вид</td><td><?= $e($kind) ?></td></tr>
    <tr><td class="label">Номер</td><td><strong><?= $e($number) ?></strong></td></tr>
    <tr><td class="label">Дата</td><td><?= $e($issuedAt) ?></td></tr>
    <tr><td class="label">Статус</td><td><?= $e($status) ?></td></tr>
    <tr><td class="label">Контрагент</td><td><?= $e($counterparty) ?></td></tr>
    <tr><td class="label">Сумма</td><td><strong><?= $e($amount) ?></strong></td></tr>
</table>
<?php if ($title !== null && $title !== ''): ?><h2 style="font-size:13pt;"><?= $e($title) ?></h2><?php endif; ?>
<?php if ($description !== null && $description !== ''): ?><p><?= $e($description) ?></p><?php endif; ?>
<?php if (is_string($extra) && $extra !== ''): ?><h2 style="font-size:13pt;">Дополнительно</h2><pre><?= $e($extra) ?></pre><?php endif; ?>
<?php if (is_string($signatures) && $signatures !== ''): ?><h2 style="font-size:13pt;">Подписи</h2><pre><?= $e($signatures) ?></pre><?php endif; ?>
