# Accessibility baseline

Дата: 2026-11-23.

В `frontend/e2e/a11y.spec.ts` включён axe WCAG 2 A/AA smoke для login, dashboard и списка операций.
Критические нарушения и serious-нарушения, кроме документированных baseline ниже, блокируют CI.

## Известные serious color-contrast

Пока не исправлены на уровне темы Gravity:

- вторичный текст (`.pageSubtitle`, `--g-color-text-secondary`) — `#808080` на белом,
  контраст **3.94:1** при требуемых 4.5:1;
- текст outlined-success кнопки — `#30aa6e` на белом, контраст **2.95:1**.

Эти два случая считаются baseline: тест логирует их и не падает. Все новые
`color-contrast` serious-нарушения, а также любые critical-нарушения — падают.

## Известный critical baseline Gravity

- `aria-allowed-attr` на `.Item-module__gn-composite-bar-item__btn-icon`
  (`aria-haspopup="dialog"`). Это внутренний composite-bar Gravity; правило
  `BASELINE_GRAVITY_COMPOSITE_BAR` исключает только этот selector.
- После обновления Gravity или исправления компонента удалить baseline и
  убедиться, что a11y-тесты проходят без исключения.

## Что сделать для снятия baseline

1. Подобрать более тёмные semantic-токены для secondary text и success-кнопок
   в пределах Gravity theme, не вводя собственные цвета.
2. Проверить контраст в light/dark темах.
3. Удалить `BASELINE_SERIOUS_COLOR_CONTRAST` из `frontend/e2e/a11y.spec.ts`
   и убедиться, что axe-тесты проходят без baseline.

Владелец: frontend team. Приоритет: P2, после P0/P1.
