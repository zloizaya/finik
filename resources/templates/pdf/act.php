<?php

declare(strict_types=1);

/**
 * @var string $number
 * @var DateTimeImmutable $issuedAt
 * @var string $counterparty
 * @var string $amount
 * @var string $status
 * @var string|null $description
 */

require __DIR__ . '/_helpers.php';
?>
<table class="meta">
    <tr>
        <td class="label">Номер акта</td>
        <td><strong><?= $e($number) ?></strong></td>
    </tr>
    <tr>
        <td class="label">Дата</td>
        <td><?= $e($date($issuedAt)) ?></td>
    </tr>
    <tr>
        <td class="label">Исполнитель</td>
        <td>Finik</td>
    </tr>
    <tr>
        <td class="label">Заказчик</td>
        <td><?= $e($counterparty) ?></td>
    </tr>
    <tr>
        <td class="label">Статус</td>
        <td><?= $e($status) ?></td>
    </tr>
</table>
<p>Настоящим удостоверяется, что Исполнитель оказал, а Заказчик принял следующие услуги:</p>
<table class="sums">
    <tr>
        <th>Наименование работ (услуг)</th>
        <th>Стоимость</th>
    </tr>
    <tr>
        <td><?= $description !== null && $description !== '' ? $e($description) : 'Комплекс услуг согласно договору' ?></td>
        <td><?= $e($amount) ?></td>
    </tr>
    <tr class="total">
        <td>Итого по акту</td>
        <td><?= $e($amount) ?></td>
    </tr>
</table>
<p class="note">Акт составлен в двух экземплярах, по одному для каждой стороны.</p>
