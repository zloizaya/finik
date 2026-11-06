<?php

declare(strict_types=1);

/**
 * @var string $from
 * @var string $to
 * @var string $counterparty
 * @var string $openingBalance
 * @var string $closingBalance
 * @var string $income
 * @var string $expense
 * @var string $net
 * @var string $currency
 * @var list<array<string, mixed>> $rows
 */

require __DIR__ . '/_helpers.php';
?>
<p>
    Контрагент: <strong><?= $e($counterparty) ?></strong><br>
    Период: <strong><?= $e($from) ?> — <?= $e($to) ?></strong>
</p>
<table class="meta">
    <tr><td class="label">Входящее сальдо</td><td><strong><?= $e($openingBalance) ?></strong></td></tr>
    <tr><td class="label">Обороты: приход</td><td><?= $e($income) ?></td></tr>
    <tr><td class="label">Обороты: расход</td><td><?= $e($expense) ?></td></tr>
    <tr><td class="label">Обороты: итого</td><td><?= $e($net) ?></td></tr>
    <tr><td class="label">Исходящее сальдо</td><td><strong><?= $e($closingBalance) ?></strong></td></tr>
</table>
<h2 style="font-size: 13pt;">Операции</h2>
<table class="sums">
    <tr>
        <th>Дата</th>
        <th>Тип</th>
        <th>Описание</th>
        <th style="text-align: right;">Сумма</th>
        <th style="text-align: right;">Сальдо</th>
    </tr>
    <?php foreach ($rows as $row): ?>
        <tr>
            <td><?= $e((string) ($row['date'] ?? '')) ?></td>
            <td><?= $e((string) ($row['type'] ?? '')) ?></td>
            <td><?= $e((string) ($row['description'] ?? '')) ?></td>
            <td style="text-align: right;"><?= $e((string) ($row['amount'] ?? 0)) ?> <?= $e((string) ($row['currency'] ?? $currency)) ?></td>
            <td style="text-align: right;"><?= $e((string) ($row['runningBalance'] ?? 0)) ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if ($rows === []): ?>
        <tr><td colspan="5">Операций за период нет.</td></tr>
    <?php endif; ?>
</table>
