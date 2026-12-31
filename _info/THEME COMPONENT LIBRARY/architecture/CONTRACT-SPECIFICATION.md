# Theme Component Library — спецификация контракта

- **Версия контракта:** 2.0
- **Статус:** Контракт 2.0 реализован; базовая package loading/registry интеграция этапа 3 добавлена. Полная проверка этапа 3 ожидается.
- **Временное ограничение (2026-12-30):** для Block допускается отсутствие Node и Composition references, пока библиотечные блоки используются только для каталога и демонстрации и не участвуют в сборке темы. Причина и условие пересмотра описаны в [журнале архитектурных решений](decisions/COMPONENT-LIBRARY-DECISIONS.md#17-временная-необязательность-node-и-composition-references-для-demo-only-block-2026-12-30).
- **Этап:** 2 — Контракт Theme Component Library.

## Границы

Контракт описывает данные одной библиотеки. Package declaration, descriptor loading, registration и read-only Catalog API реализуются отдельным слоем этапа 3. Preview, WordPress UI и Temforge Watch остаются за пределами этих этапов.

`Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryDescriptor` принимает PHP-массив через `fromArray()` и возвращает неизменяемую типизированную модель либо выбрасывает `InvalidArgumentException`. Контракт не зависит от WordPress и не загружает файлы пакета.

## Формат library.php

```php
<?php

return [
    'contract_version' => '2.0',
    'id' => 'general',
    'name' => 'General components',
    'description' => 'Shared site components.',
    'status' => 'ready',
    'categories' => [
        ['id' => 'layout', 'name' => 'Layout', 'description' => 'Page structure.'],
    ],
    'blocks' => [
        [
            'id' => 'hero',
            'name' => 'Hero',
            'description' => 'Page introduction.',
            'status' => 'ready',
            'category_id' => 'layout',
            'node' => 'hero',
            // Optional alternative or additional reference:
            // 'composition' => 'hero-classic',
            // 'resources' => ['hero'],
        ],
    ],
    'variants' => [
        ['id' => 'classic', 'block_id' => 'hero', 'name' => 'Classic'],
    ],
];
```

Все коллекции — списки ассоциативных массивов. Связи задаются ID. Пустые коллекции допустимы.

## Типизированная модель

- `ComponentLibraryDescriptor`: версия, ID, имя, описание, статус и списки сущностей.
- `CategoryDescriptor`: ID, имя и необязательное описание.
- `BlockDescriptor`: ID, имя, описание, обязательный статус, ровно один Category ID (`category_id`), необязательные Node/Composition references и список Resource references.
- `VariantDescriptor`: ID, Block ID, имя, описание и необязательный статус. DTO существует, но функциональная поддержка Variant отложена.
- `ContractVersion`: Value Object версии Major.Minor.
- `Identifier`: Value Object для логических ID.
- `ResourceReference`: Value Object для относительных slash-separated resource IDs.
- Все модели — immutable `final readonly` классы. Коллекции содержат DTO/Value Objects, а не исходные массивы.

## Поля и связи

| Entity | Обязательные поля | Необязательные поля |
|---|---|---|
| Library | `contract_version`, `id`, `name`, `status` | `description`, `categories`, `blocks`, `variants` |
| Category | `id`, `name` | `description` |
| Block | `id`, `name`, `status`, `category_id` | `description`, `resources`, `node`, `composition` |
| Variant | `id`, `block_id`, `name` | `description`, `status` |

Library и Block требуют статус. Category статуса не имеет. Variant status предусмотрен, но не управляет поведением.

- Category IDs уникальны в пределах Library.
- Block IDs уникальны в пределах Library.
- Каждый Block принадлежит ровно одной Category. `category_id` — обязательная строка с ID существующей Category; массивы и множественные Category references не поддерживаются.
- Variant IDs уникальны в пределах Block; одинаковый Variant ID у разных Blocks допустим.
- `category_id` каждого Block должен разрешаться в пределах текущего descriptor.

## Физическая структура Library → Category → Block

Корень Component Library — каталог, содержащий её `library.php`. Физическая структура обязана повторять иерархию descriptor:

```text
<library-root>/
  library.php
  <category-id>/
    <block-id>/
      ... Block files ...
```

Для каждой Category из descriptor должен существовать одноимённый каталог непосредственно в корне библиотеки. Для каждого Block должен существовать каталог `<category_id>/<block-id>` внутри соответствующей Category. Таким образом, обязательный `category_id` определяет не только логическую связь, но и единственный физический каталог-владелец Block.

При регистрации Core проверяет существование каталогов и containment после `realpath()`: Category не может выходить за корень библиотеки, а Block — за каталог своей Category. Отсутствующая Category, отсутствующий или неверно расположенный Block, а также symlink/junction escape приводят к диагностике регистрации; остальные независимые библиотеки продолжают загружаться.

`Block.resources` остаются относительными references от корня библиотеки и проверяются отдельно на существование и containment внутри библиотеки.

## Идентификаторы и версии

Логический ID соответствует `^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$`. Display name не является идентификатором. Contract version соответствует `Major.Minor`. Реализация 2.0 принимает только 2.0; неизвестные и неподдерживаемые версии отклоняются. Совместимые изменения требуют увеличения Minor, несовместимые — Major.

Допустимые статусы: `experimental`, `in_progress`, `ready`, `deprecated`.

## Ссылки и безопасность

- `node` и `composition` — необязательные логические ID существующих моделей Theme Core, не файловые пути. Временное разрешение Block без обеих ссылок действует только для demo-only режима и описано в разделе «Временное demo-only поведение Block» ниже.
- `resources` содержит относительные Resource references к файлам/каталогам реализации Block внутри соответствующей Component Library.
- Resource ID состоит из непустых сегментов, разделённых прямой косой чертой. Абсолютные пути, обратные слеши, пустые сегменты, `.` и `..` запрещены. ID задаётся относительно корня библиотеки — каталога, содержащего её `library.php` (например, `header-layouts/classic`, а не `libraries/<library-id>/header-layouts/classic`).
- Для проверки синтаксиса Resource ID используется тот же формат безопасных относительных идентификаторов, что и в `ComponentResourcePathResolver::validateResourceId()`. Это не означает, что библиотечный путь разрешается через `ComponentResourcePathResolver` или глобальный resource package.
- Фактическое существование библиотечных ресурсов и containment проверяются относительно корня соответствующей библиотеки. Абсолютные пути, traversal и symlink escape за пределы библиотеки запрещены.
- Библиотечные ресурсы предназначены для каталога и демонстрации/Preview. Они не являются ресурсами обычной сборки темы и не разрешаются через `theme.resource_package`.
- `theme.resource_package` определяет единственный источник ресурсов обычной сборки темы. Это правило продолжает применяться к Resource IDs внутри самих Node/Composition definitions. Для использования Block автор вручную переносит необходимые файлы из библиотеки в `components/` этого resource package и самостоятельно добавляет или адаптирует определения Node и/или Composition.
- Структурная модель проверяет формат ссылок. Проверка фактического существования Node и Composition выполняется относительно загруженных доменов; проверка файловых Resource references — относительно корня Component Library при регистрации на этапе 3.
- Декларация не исполняет бизнес-логику и не содержит callback-ов.

## Временное demo-only поведение Block

**Причина (2026-12-30).** Текущий рабочий режим Component Library временно изменён: Block предназначен только для каталога и демонстрации собственной реализации и не участвует в обычной сборке темы. Поэтому на этом этапе Block не обязан ссылаться на Node или Composition, зарегистрированные в конфигурации темы. Это позволяет описывать и регистрировать библиотечные демонстрационные реализации независимо от существующих runtime definitions.

**Правило текущего этапа:**
- Block может не содержать ни `node`, ни `composition`.
- Если `node` указан, Core проверяет существование соответствующего Node в загруженной конфигурации.
- Если `composition` указан, Core проверяет существование соответствующей Composition в загруженной конфигурации.
- Если указаны обе ссылки, каждая проверяется независимо.
- `resources` продолжает описывать ресурсы внутри Component Library; они не становятся ресурсами обычной сборки темы.

**Временный характер.** Это переходное ослабление обязательности ссылок, а не окончательная модель Block. Оно введено из-за временного demo-only режима и должно быть пересмотрено при проектировании и реализации полноценного изолированного Preview, когда будет определён способ связывания библиотечной реализации с механизмами рендеринга Theme Core. До такого пересмотра отсутствие обеих ссылок является допустимым состоянием.

Версия контракта остаётся `2.0`: структура и типы полей не меняются, а текущая реализация временно ослабляет только требование наличия одной из двух ссылок.

## Диагностика и отложенные возможности

Неверная структура, тип, неизвестное поле, повторный ID, некорректная или неизвестная внутренняя ссылка, неизвестный статус или неподдерживаемая версия приводят к `InvalidArgumentException` с указанием контекста ошибки.

Demo data contract отложен отдельным решением и не входит в версию 2.0. Discovery, registry и публичный API также не входят в этап 2.


## Интеграция этапа 3

Объявления библиотек размещаются в корневом ключе `component_libraries` файла `package.php`. Каждая запись содержит только `id` и `path`; путь к descriptor-файлу задаётся относительно корня пакета.

`PackageLoader` вызывает `ComponentLibraryLoader` после загрузки доменов. Loader:
- проверяет декларации и уникальность Library ID внутри пакета;
- разрешает descriptor path только внутри package root, проверяя итоговый путь после `realpath()`;
- загружает массив из `library.php`, проверяет его через `ComponentLibraryDescriptor::fromArray()` и требует совпадения declaration ID с descriptor ID;
- проверяет Node и Composition references относительно загруженных доменов;
- проверяет файловые Resource references относительно корня соответствующей Component Library, не используя для этого `theme.resource_package`.

Ошибки отдельных деклараций сохраняются как `ComponentLibraryDiagnostic`; они не прерывают загрузку других корректных библиотек. Некорректная форма самого корневого поля `component_libraries` считается ошибкой конфигурации пакета.

`ComponentLibraryRegistry` хранит регистрации с составной идентичностью `{packageId}/{libraryId}`. `ComponentLibraryCatalog` предоставляет read-only методы `all()`, `find()` и `diagnostics()`. `ComponentLibraryCatalogFactory` агрегирует каталоги нескольких загруженных пакетов и исключает все регистрации, участвующие в конфликте одной составной идентичности.

Полное подключение агрегированного Catalog к bootstrap/package-selection lifecycle и общему диагностическому pipeline, а также интеграционные и регрессионные проверки остаются задачами этапа 3.
