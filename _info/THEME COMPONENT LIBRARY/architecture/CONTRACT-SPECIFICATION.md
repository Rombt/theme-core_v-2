# Theme Component Library — спецификация контракта

- **Версия контракта:** 2.0
- **Статус:** Контракт 2.0 реализован; базовая package loading/registry интеграция этапа 3 добавлена. Полная проверка этапа 3 ожидается.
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
- `BlockDescriptor`: ID, имя, описание, обязательный статус, ровно один Category ID (`category_id`), Node/Composition references и список Resource references.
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
| Block | `id`, `name`, `status`, `category_id`, `node` или `composition` | `description`, `resources`, дополнительная ссылка на composition/node |
| Variant | `id`, `block_id`, `name` | `description`, `status` |

Library и Block требуют статус. Category статуса не имеет. Variant status предусмотрен, но не управляет поведением.

- Category IDs уникальны в пределах Library.
- Block IDs уникальны в пределах Library.
- Каждый Block принадлежит ровно одной Category. `category_id` — обязательная строка с ID существующей Category; массивы и множественные Category references не поддерживаются.
- Variant IDs уникальны в пределах Block; одинаковый Variant ID у разных Blocks допустим.
- `category_id` каждого Block должен разрешаться в пределах текущего descriptor.

## Идентификаторы и версии

Логический ID соответствует `^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$`. Display name не является идентификатором. Contract version соответствует `Major.Minor`. Реализация 2.0 принимает только 2.0; неизвестные и неподдерживаемые версии отклоняются. Совместимые изменения требуют увеличения Minor, несовместимые — Major.

Допустимые статусы: `experimental`, `in_progress`, `ready`, `deprecated`.

## Ссылки и безопасность

- `node` и `composition` — логические ID существующих моделей Theme Core, не файловые пути.
- `resources` содержит Resource IDs в формате, совместимом с `ComponentResourcePathResolver::validateResourceId()`.
- Resource ID состоит из непустых сегментов, разделённых прямой косой чертой. Абсолютные пути, обратные слеши, пустые сегменты, `.` и `..` запрещены. ID задаётся относительно каталога `components/` внутри resource package (например, `hero`, а не `components/hero`).
- Структурная модель проверяет формат ссылок. Проверка фактического существования Node, Composition и Resource и проверка принадлежности пакету выполняются при регистрации на этапе 3.
- Декларация не исполняет бизнес-логику и не содержит callback-ов.

## Диагностика и отложенные возможности

Неверная структура, тип, неизвестное поле, повторный ID, некорректная или неизвестная внутренняя ссылка, неизвестный статус или неподдерживаемая версия приводят к `InvalidArgumentException` с указанием контекста ошибки.

Demo data contract отложен отдельным решением и не входит в версию 2.0. Discovery, registry и публичный API также не входят в этап 2.


## Интеграция этапа 3

Объявления библиотек размещаются в корневом ключе `component_libraries` файла `package.php`. Каждая запись содержит только `id` и `path`; путь к descriptor-файлу задаётся относительно корня пакета.

`PackageLoader` вызывает `ComponentLibraryLoader` после загрузки доменов. Loader:
- проверяет декларации и уникальность Library ID внутри пакета;
- разрешает descriptor path только внутри package root, проверяя итоговый путь после `realpath()`;
- загружает массив из `library.php`, проверяет его через `ComponentLibraryDescriptor::fromArray()` и требует совпадения declaration ID с descriptor ID;
- проверяет Node, Composition и Resource references относительно загруженных доменов и resource package.

Ошибки отдельных деклараций сохраняются как `ComponentLibraryDiagnostic`; они не прерывают загрузку других корректных библиотек. Некорректная форма самого корневого поля `component_libraries` считается ошибкой конфигурации пакета.

`ComponentLibraryRegistry` хранит регистрации с составной идентичностью `{packageId}/{libraryId}`. `ComponentLibraryCatalog` предоставляет read-only методы `all()`, `find()` и `diagnostics()`. `ComponentLibraryCatalogFactory` агрегирует каталоги нескольких загруженных пакетов и исключает все регистрации, участвующие в конфликте одной составной идентичности.

Полное подключение агрегированного Catalog к bootstrap/package-selection lifecycle и общему диагностическому pipeline, а также интеграционные и регрессионные проверки остаются задачами этапа 3.
