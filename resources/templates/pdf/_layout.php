<?php

declare(strict_types=1);

/**
 * @var string $title
 * @var string $content
 */

require __DIR__ . '/_helpers.php';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <title><?= $e($title) ?></title>
    <style>
        @page { margin: 20mm 15mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11pt; color: #1a1a1a; }
        h1 { font-size: 18pt; margin: 0 0 4mm; text-align: center; }
        .subtitle { text-align: center; color: #666; margin-bottom: 8mm; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 6mm; }
        .meta td { padding: 2mm 0; vertical-align: top; }
        .meta .label { width: 35mm; color: #666; }
        .sums { width: 100%; border-collapse: collapse; margin-top: 6mm; }
        .sums td, .sums th { border: 1px solid #d0d0d0; padding: 2.5mm 3mm; }
        .sums th { background: #f5f5f5; text-align: left; }
        .sums .total { font-weight: bold; background: #fafafa; }
        .note { margin-top: 8mm; color: #444; }
        .signatures { margin-top: 14mm; width: 100%; }
        .signatures td { width: 50%; padding-top: 8mm; vertical-align: bottom; }
        .line { border-bottom: 1px solid #333; }
    </style>
</head>
<body>
<h1><?= $e($title) ?></h1>
<div class="subtitle">Finik — система управленческого финансового учёта</div>
<?= $content ?>
<table class="signatures">
    <tr>
        <td>Исполнитель: <span class="line">&nbsp;</span></td>
        <td>Заказчик: <span class="line">&nbsp;</span></td>
    </tr>
</table>
</body>
</html>
