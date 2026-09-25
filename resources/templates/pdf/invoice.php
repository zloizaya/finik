<?php

declare(strict_types=1);

/**
 * @var string $number
 * @var DateTimeImmutable $issuedAt
 * @var DateTimeImmutable|null $dueAt
 * @var string $counterparty
 * @var string $amount
 * @var string $paid
 * @var string $outstanding
 * @var string $status
 * @var string|null $description
 */

require __DIR__ . '/_helpers.php';
?>
<table class="meta">
    <tr>
        <td class="label">Номер документа</td>
        <td><strong><?= $e($number) ?></strong></td>
    </tr>
    <tr>
        <td class="label">Дата выставления</td>
        <td><?= $e($date($issuedAt)) ?></td>
    </tr>
    <?php if ($dueAt !== null) { ?>
    <tr>
        <td class="label">Срок оплаты</td>
        <td><?= $e($date($dueAt)) ?></td>
    </tr>
    <?php } ?>
    <tr>
        <td class="label">Контрагент</td>
        <td><?= $e($counterparty) ?></td>
    </tr>
    <tr>
        <td class="label">Статус</td>
        <td><?= $e($status) ?></td>
    </tr>
</table>
<table class="sums">
    <tr>
        <th>Наименование</th>
        <th>Сумма</th>
    </tr>
    <tr>
        <td>Услуги/товары по настоящему счёту</td>
        <td><?= $e($amount) ?></td>
    </tr>
    <tr>
        <td>Оплачено</td>
        <td><?= $e($paid) ?></td>
    </tr>
    <tr class="total">
        <td>К оплате</td>
        <td><?= $e($outstanding) ?></td>
    </tr>
</table>
<?php if ($description !== null && $description !== '') { ?>
<p class="note"><?= $e($description) ?></p>
<?php } ?>
