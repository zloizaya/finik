<?php

declare(strict_types=1);

/**
 * @var string $number
 * @var DateTimeImmutable $issuedAt
 * @var string $counterparty
 * @var string $net
 * @var int $vatRate
 * @var string $vat
 * @var string $gross
 * @var string $status
 */

require __DIR__ . '/_helpers.php';
?>
<table class="meta">
    <tr>
        <td class="label">Номер счёта-фактуры</td>
        <td><strong><?= $e($number) ?></strong></td>
    </tr>
    <tr>
        <td class="label">Дата выставления</td>
        <td><?= $e($date($issuedAt)) ?></td>
    </tr>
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
        <th>Показатель</th>
        <th>Сумма</th>
    </tr>
    <tr>
        <td>Стоимость без НДС</td>
        <td><?= $e($net) ?></td>
    </tr>
    <tr>
        <td>НДС <?= $e((string) $vatRate) ?> %</td>
        <td><?= $e($vat) ?></td>
    </tr>
    <tr class="total">
        <td>Итого к оплате</td>
        <td><?= $e($gross) ?></td>
    </tr>
</table>
<p class="note">Счёт-фактура сформирован системой управленческого финансового учёта Finik.</p>
