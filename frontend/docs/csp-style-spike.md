# CSP `style-src` nonce spike

Дата: 2026-11-22.

## Что проверяли

Временный Playwright-тест подменял CSP заголовок документа на:

```text
style-src 'self' 'nonce-…' https://fonts.googleapis.com
style-src-elem 'self' 'nonce-…' https://fonts.googleapis.com
style-src-attr 'unsafe-inline'
```

Сценарий: логин администратора, переход на dashboard, ожидание 1.2 с, прослушивание `securitypolicyviolation` и console CSP-сообщений.

## Результат

- `styleTags`: **0**
- `styleAttributes`: **65**
- `securitypolicyviolation`: **[]**
- console CSP events: **[]**

То есть Gravity UI на проверенном dashboard не вставляет `<style>`-элементы, но активно использует inline `style=""`-атрибуты. `style-src-attr 'unsafe-inline'` обязателен.

## Вывод

Переход на nonce для `style-src`/`style-src-elem` технически возможен без поломки текущего Gravity UI, при сохранении `style-src-attr 'unsafe-inline'`.

Production CSP в этом проходе не менялся:

```text
style-src 'self' 'unsafe-inline' https://fonts.googleapis.com
```

## Следующий шаг

Отдельный PR:

1. добавить `style-src 'nonce-…' https://fonts.googleapis.com`;
2. добавить `style-src-elem 'nonce-…' https://fonts.googleapis.com`;
3. добавить `style-src-attr 'unsafe-inline'` как документированный компромисс;
4. прогнать login, dashboard, отчёты, popover’ы, графики, import wizard и a11y/e2e;
5. при появлении `<style>` без nonce — передать nonce в компонент/библиотеку или оставить `style-src-elem 'unsafe-inline'` только для затронутого scope.

`script-src` уже использует nonce + `strict-dynamic`, без `unsafe-inline`.
