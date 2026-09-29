<?php

declare(strict_types=1);

/**
 * @var string $number
 * @var DateTimeImmutable $signedAt
 * @var DateTimeImmutable $validFrom
 * @var DateTimeImmutable|null $validTo
 * @var string $counterparty
 * @var string $subject
 * @var string $amount
 * @var string $status
 * @var string|null $description
 */

require __DIR__ . '/_helpers.php';
?>
<table class="meta">
    <tr>
        <td class="label">Номер договора</td>
        <td><strong><?= $e($number) ?></strong></td>
    </tr>
    <tr>
        <td class="label">Дата заключения</td>
        <td><?= $e($date($signedAt)) ?></td>
    </tr>
    <tr>
        <td class="label">Действует с</td>
        <td><?= $e($date($validFrom)) ?></td>
    </tr>
    <tr>
        <td class="label">Действует по</td>
        <td><?= $e($date($validTo)) ?></td>
    </tr>
    <tr>
        <td class="label">Контрагент</td>
        <td><?= $e($counterparty) ?></td>
    </tr>
    <tr>
        <td class="label">Сумма договора</td>
        <td><?= $e($amount) ?></td>
    </tr>
    <tr>
        <td class="label">Статус</td>
        <td><?= $e($status) ?></td>
    </tr>
</table>
<h2 style="font-size: 13pt;">Предмет договора</h2>
<p><?= $e($subject) ?></p>
<?php if ($description !== null && $description !== '') { ?>
<p class="note"><?= $e($description) ?></p>
<?php } ?>
