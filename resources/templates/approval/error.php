<?php

declare(strict_types=1);

/**
 * @var string $title
 * @var string $message
 */

require __DIR__ . '/_helpers.php';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($title) ?></title>
    <style>
        body { font-family: -apple-system, 'Segoe UI', Roboto, Arial, sans-serif; background: #f3f4f6; margin: 0; padding: 32px 16px; color: #1a1a1a; }
        .card { max-width: 460px; margin: 0 auto; background: #fff; border-radius: 12px; box-shadow: 0 2px 12px rgba(0,0,0,.08); padding: 32px 28px; text-align: center; }
        .icon { font-size: 44px; }
        h1 { font-size: 19px; margin: 10px 0 8px; }
        p { color: #6b7280; font-size: 14px; line-height: 1.5; }
        .foot { margin-top: 24px; color: #9ca3af; font-size: 12px; }
    </style>
</head>
<body>
<div class="card" data-qa="approval-error">
    <div class="icon">⚠️</div>
    <h1><?= $e($title) ?></h1>
    <p><?= $e($message) ?></p>
    <div class="foot">Finik — система управленческого финансового учёта</div>
</div>
</body>
</html>