<?php

declare(strict_types=1);

/**
 * @var string $asOf
 * @var string $baseCurrency
 * @var string $period
 * @var string $cashTotal
 * @var string $totalReserved
 * @var string $freeCash
 * @var string $ytdProfit
 * @var string $windowNet
 * @var string $potential
 * @var string $paid
 * @var string $declared
 * @var string $safeRatio
 * @var string $safetyMonths
 */

require __DIR__ . '/_helpers.php';
?>
<p>
    по состоянию на <strong><?= $e($asOf) ?></strong>, базовая валюта — <?= $e($baseCurrency) ?>.
</p>
<table class="meta">
    <tr>
        <td class="label">Остатки всех кошельков</td>
        <td><strong><?= $e($cashTotal) ?></strong></td>
    </tr>
    <tr>
        <td class="label">Зарезервировано под обязательства</td>
        <td><?= $e($totalReserved) ?></td>
    </tr>
    <tr>
        <td class="label">Свободные деньги</td>
        <td><strong><?= $e($freeCash) ?></strong></td>
    </tr>
    <tr>
        <td class="label">Чистая прибыль с начала года</td>
        <td><?= $e($ytdProfit) ?></td>
    </tr>
    <tr>
        <td class="label">Чистая прибыль за окно (3 мес.)</td>
        <td><?= $e($windowNet) ?> (период <?= $e($period) ?>)</td>
    </tr>
    <tr>
        <td class="label">Уже выплачено дивидендов</td>
        <td><?= $e($paid) ?></td>
    </tr>
    <tr>
        <td class="label">Объявлено к выплате</td>
        <td><?= $e($declared) ?></td>
    </tr>
    <tr>
        <td class="label">Безопасная доля кэша</td>
        <td><?= $e($safeRatio) ?></td>
    </tr>
    <tr>
        <td class="label">Запас прочности</td>
        <td><?= $e($safetyMonths) ?> мес.</td>
    </tr>
</table>
<h2 style="font-size: 13pt;">Решение</h2>
<p>
    Выплатить собственнику (дивиденды) в размере <strong><?= $e($potential) ?> <?= $e($baseCurrency) ?></strong>.
</p>
<p class="note">
    Расчёт: свободный кэш = остатки всех кошельков − резервы под обязательства
    (НДС, ФОТ, плановые платежи, согласованные заявки и кредиторка в горизонте
    30 дней). Сумма выплаты не превышает чистую прибыль с начала года за вычетом
    уже выплаченного и <?= $e($safeRatio) ?> свободного кэша.
</p>
