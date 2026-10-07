<?php

declare(strict_types=1);

/**
 * @var \App\Module\PaymentRequest\Domain\Entity\PaymentRequest $issue
 * @var \App\Module\Auth\Domain\Entity\User|null $approver
 * @var string $amount
 * @var string $dueDate
 * @var string $expiresAt
 * @var string $token
 */

require __DIR__ . '/_helpers.php';

$statusLabel = $issue->getStatus()->label();
$approverName = $approver === null
    ? 'Согласующий'
    : trim(($approver->getLastName() ?? '') . ' ' . ($approver->getFirstName() ?? ''));
$approverName = $approverName === '' ? ($approver?->getEmail() ?? 'Согласующий') : $approverName;
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Заявка <?= $e($issue->getNumber()) ?> — согласование</title>
    <style>
        body { font-family: -apple-system, 'Segoe UI', Roboto, Arial, sans-serif; background: #f3f4f6; margin: 0; padding: 32px 16px; color: #1a1a1a; }
        .card { max-width: 560px; margin: 0 auto; background: #fff; border-radius: 12px; box-shadow: 0 2px 12px rgba(0,0,0,.08); overflow: hidden; }
        .head { padding: 20px 24px; border-bottom: 1px solid #e5e7eb; }
        .head .kicker { color: #6b7280; font-size: 13px; text-transform: uppercase; letter-spacing: .04em; }
        .head h1 { margin: 6px 0 4px; font-size: 20px; }
        .badge { display: inline-block; padding: 3px 10px; border-radius: 999px; background: #fef3c7; color: #92400e; font-size: 13px; }
        .rows { padding: 20px 24px; }
        .row { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #f3f4f6; font-size: 15px; }
        .row .label { color: #6b7280; }
        .row .amount { font-weight: 600; font-size: 17px; }
        .desc { padding: 0 24px 20px; color: #374151; font-size: 14px; white-space: pre-wrap; }
        .act { padding: 0 24px 24px; display: flex; gap: 12px; }
        .btn { flex: 1; padding: 12px 16px; border: 0; border-radius: 8px; font-size: 15px; font-weight: 600; cursor: pointer; }
        .btn.ok { background: #16a34a; color: #fff; }
        .btn.no { background: #dc2626; color: #fff; }
        .btn:disabled { opacity: .5; cursor: not-allowed; }
        .comment { padding: 0 24px 14px; }
        .comment textarea { width: 100%; box-sizing: border-box; border: 1px solid #d1d5db; border-radius: 8px; padding: 10px; font: inherit; resize: vertical; }
        .note { padding: 0 24px 20px; color: #9ca3af; font-size: 12px; }
        #result { display: none; padding: 16px 24px; font-size: 15px; }
        #result.ok { color: #166534; background: #f0fdf4; }
        #result.err { color: #991b1b; background: #fef2f2; }
        .foot { padding: 12px 24px; border-top: 1px solid #e5e7eb; color: #9ca3af; font-size: 12px; text-align: center; }
    </style>
</head>
<body>
<div class="card" data-qa="approval-page">
    <div class="head">
        <div class="kicker">Finik — согласование заявки</div>
        <h1>Заявка №<?= $e($issue->getNumber()) ?></h1>
        <span class="badge" data-qa="approval-status"><?= $e($statusLabel) ?></span>
    </div>
    <div class="rows">
        <div class="row"><span class="label">Сумма</span><span class="amount"><?= $e($amount) ?></span></div>
        <div class="row"><span class="label">Срок оплаты</span><span><?= $e($dueDate) ?></span></div>
        <div class="row"><span class="label">Согласующий</span><span><?= $e($approverName) ?></span></div>
        <div class="row"><span class="label">Ссылка действует до</span><span><?= $e($expiresAt) ?></span></div>
    </div>
    <?php if ($issue->getDescription() !== null && $issue->getDescription() !== '') { ?>
        <div class="desc"><?= $e($issue->getDescription()) ?></div>
    <?php } ?>
    <?php if ($issue->getStatus()->value === 'pending') { ?>
        <div class="comment">
            <textarea id="comment" rows="2" placeholder="Комментарий (необязательно)" data-qa="approval-comment"></textarea>
        </div>
        <div class="act">
            <button type="button" class="btn ok" data-qa="approval-approve">✅ Одобрить</button>
            <button type="button" class="btn no" data-qa="approval-reject">✕ Отклонить</button>
        </div>
        <div id="result"></div>
        <div class="note">Решение фиксируется однократно. Ссылку повторно использовать нельзя.</div>
    <?php } else { ?>
        <div class="note">Эта заявка уже не ожидает вашего решения.</div>
    <?php } ?>
    <div class="foot">Finik — система управленческого финансового учёта</div>
</div>
<script>
(function () {
    var page = document.querySelector('[data-qa="approval-page"]');
    var result = document.getElementById('result');
    var approveBtn = document.querySelector('[data-qa="approval-approve"]');
    var rejectBtn = document.querySelector('[data-qa="approval-reject"]');
    var comment = document.getElementById('comment');
    var base = window.location.pathname.replace(/\/$/, '');

    function decide(action) {
        var payload = {comment: comment ? comment.value : ''};
        fetch(base + '/' + action, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload)
        }).then(function (r) {
            return r.json().catch(function () { return null; }).then(function (data) { return {ok: r.ok, data: data}; });
        }).then(function (res) {
            result.style.display = 'block';
            if (res.ok) {
                result.className = 'ok';
                result.textContent = 'Решение принято.';
                approveBtn.disabled = true;
                rejectBtn.disabled = true;
                if (comment) comment.disabled = true;
            } else {
                result.className = 'err';
                result.textContent = (res.data && res.data.error_message) ? res.data.error_message : 'Ошибка. Попробуйте позже.';
            }
        });
    }

    if (approveBtn) approveBtn.addEventListener('click', function () { decide('approve'); });
    if (rejectBtn) rejectBtn.addEventListener('click', function () { decide('reject'); });
})();
</script>
</body>
</html>