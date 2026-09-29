<?php

declare(strict_types=1);

$e = static fn(?string $value): string => htmlspecialchars($value ?? '—', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$date = static fn(?DateTimeInterface $value): string => $value?->format('d.m.Y') ?? '—';
