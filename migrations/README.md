# Миграции

Корневая `migrations/` — только staging для `php ./yii migrate:create`.
Штатная команда всегда пишет сюда, потому что Cycle умеет создавать файлы
только в `directory` из конфига.

Рабочие миграции лежат в модулях:

```
src/Module/<Module>/Migration/<Ymd.His>_<chunk>_<name>.php
```

Для build-time пакетов — в каталоге пакета:

```
modules/backend/<Module>/migrations/<Ymd.His>_<chunk>_<name>.php
```

Например:

```
src/Module/Deal/Migration/20261113.120029_0_default_create_deal.php
modules/backend/uis/migrations/20261215.120000_0_default_create_uis.php
```

## Правила

- Имя файла: `Ymd.His` + chunk + имя. Порядок выполнения определяется
  timestamp, поэтому timestamp должен быть уникальным и соответствовать
  месту миграции в цепочке.
- Класс — в namespace `App\Module\<Module>\Migration`, наследник
  `Cycle\Migrations\Migration`.
- Один модуль — один `create`-файл. Исключение: `Transaction` разбит на
  `create_transactions` и `add_transaction_employee_product_fks`, потому что
  цикл `Inventory → Payroll → Transaction` нельзя создать одним проходом.
- FK на таблицы другого модуля остаётся в модуле ссылающейся таблицы.
  Порядок модулей должен быть таким, чтобы родительская таблица уже
  существовала.
- `down()` — симметричный `DROP TABLE ... CASCADE` (для отложенных FK —
  `DROP CONSTRAINT`).
- Служебную таблицу `migration` не создавать: Cycle создаёт её сам.

## Новая миграция

```bash
make yii migrate:create add_something
```

Файл появится в `migrations/`. Перенесите его в
`src/Module/<Module>/Migration/` (или в `modules/backend/<Module>/migrations/`
для пакета), поправьте namespace/имя класса и timestamp так, чтобы он шёл
после миграции, создающей нужные таблицы. После добавления нового каталога
`Migration/` выполните `make yii config:rebuild`, чтобы конфиг увидел его.
Каталоги пакетов попадают в `config/migrations.generated.php` после
`php bin/finik-modules generate`.
