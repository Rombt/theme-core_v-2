# Theme Component Library — спецификация контракта

- **Версия реализованного контракта:** 2.0
- **Статус:** Contract 2.0 сохранён как регистрационный/каталоговый descriptor contract. Дополнительный Portable Block Contract 1.0 реализован как optional manifest; публикация portable metadata в Catalog API и проверка Block-to-Block references относятся к Stage 3.
- **Архитектурная основа целевой модели:** [Block Model and Manual Transfer — MVP](BLOCK-MODEL-AND-MANUAL-TRANSFER-MVP.md).
- **Этап:** 2 — Contract 2.0 и Portable Block Contract 1.0 реализованы; выполнение тестовой регрессии ожидается.

> **Важное разграничение.** Описанные ниже поля и поведение отражают фактически реализованный Contract 2.0. Они сохраняют силу для текущей регистрации библиотек и каталога, но не должны трактоваться как окончательная модель переносимого Block. Старые положения о demo-only назначении Block и переносе только ресурсов с отдельным ручным созданием Node/Composition superseded архитектурным решением от 2027-01-02.

## Границы

Contract 2.0 описывает данные одной Component Library, её каталоговые сущности и текущие references. Package declaration, descriptor loading, registration и read-only Catalog API реализуются отдельным слоем этапа 3. Preview, WordPress UI и Temforge Watch остаются за пределами самого descriptor contract.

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

- В Contract 2.0 `node` и `composition` — необязательные логические ID существующих моделей Theme Core, не файловые пути. Их необязательность описывает фактический descriptor contract и не является окончательным требованием к portable Block.
- `resources` содержит относительные Resource references к файлам/каталогам реализации Block внутри соответствующей Component Library.
- Resource ID состоит из непустых сегментов, разделённых прямой косой чертой. Абсолютные пути, обратные слеши, пустые сегменты, `.` и `..` запрещены. ID задаётся относительно корня библиотеки — каталога, содержащего её `library.php` (например, `header-layouts/classic`, а не `libraries/<library-id>/header-layouts/classic`).
- Для проверки синтаксиса Resource ID используется тот же формат безопасных относительных идентификаторов, что и в `ComponentResourcePathResolver::validateResourceId()`. Это не означает, что библиотечный путь разрешается через `ComponentResourcePathResolver` или глобальный resource package.
- Фактическое существование библиотечных ресурсов и containment проверяются относительно корня соответствующей библиотеки. Абсолютные пути, traversal и symlink escape за пределы библиотеки запрещены.
- Библиотечные ресурсы предназначены для каталога и Preview. Они не являются ресурсами обычной сборки темы и не разрешаются через `theme.resource_package`.
- `theme.resource_package` остаётся источником ресурсов обычной сборки темы. Однако утверждение, что автор переносит только файлы, а Node/Composition всегда создаёт отдельно, является устаревшим. Переносимый Block должен включать достаточное структурное описание и зависимости; точный контракт определяется отдельной спецификацией.
- Декларация не исполняет бизнес-логику и не содержит callback-ов.

## Текущее поведение Contract 2.0

- Block может не содержать ни `node`, ни `composition`.
- Если `node` указан, Core проверяет существование соответствующего Node в загруженной конфигурации.
- Если `composition` указан, Core проверяет существование соответствующей Composition в загруженной конфигурации.
- Если указаны обе ссылки, каждая проверяется независимо.
- `resources` описывает ресурсы внутри Component Library и не делает их ресурсами обычной сборки темы.

Это описание фактической реализации Contract 2.0. Оно **не означает**, что будущий portable Block может оставаться без структурного описания, если оно требуется его реализации. Новая спецификация должна определить, как собственная структура Block представляется и переносится без скрытой зависимости от исходного пакета.

## Диагностика и отложенные возможности

Неверная структура, тип, неизвестное поле, повторный ID, некорректная или неизвестная внутренняя ссылка, неизвестный статус или неподдерживаемая версия приводят к `InvalidArgumentException` с указанием контекста ошибки.

Demo data contract отложен отдельным решением и не входит в версию 2.0. Discovery, registry и публичный API реализованы отдельным слоем этапа 3.

## Интеграция этапа 3

Объявления библиотек размещаются в корневом ключе `component_libraries` файла `package.php`. Каждая запись содержит `id` и `path`; путь к descriptor-файлу задаётся относительно корня пакета.

`PackageLoader` вызывает `ComponentLibraryLoader` после загрузки доменов. Loader:
- проверяет декларации и уникальность Library ID внутри пакета;
- разрешает descriptor path только внутри package root, проверяя итоговый путь после `realpath()`;
- загружает массив из `library.php`, проверяет его через `ComponentLibraryDescriptor::fromArray()` и требует совпадения declaration ID с descriptor ID;
- выполняет проверки Node/Composition references, поддерживаемые текущим Contract 2.0;
- проверяет файловые Resource references относительно корня соответствующей Component Library, не используя для этого `theme.resource_package`.

Ошибки отдельных деклараций сохраняются как `ComponentLibraryDiagnostic`; они не прерывают загрузку других корректных библиотек. Некорректная форма самого корневого поля `component_libraries` считается ошибкой конфигурации пакета.

`ComponentLibraryRegistry` хранит регистрации с составной идентичностью `{packageId}/{libraryId}`. `ComponentLibraryCatalog` предоставляет read-only методы `all()`, `find()` и `diagnostics()`. `ComponentLibraryCatalogFactory` агрегирует каталоги нескольких загруженных пакетов и исключает все регистрации, участвующие в конфликте одной составной идентичности.

## Portable Block Contract 1.0

Полная схема, примеры, правила переноса, безопасности и совместимости описаны в [Portable Block Contract 1.0](PORTABLE-BLOCK-CONTRACT.md).

Portable Block использует отдельный `block.php` в каталоге Block. В нём объявляются внутренние `nodes` и `compositions` в формате существующих доменов, корневое определение, `resource_map` и явные `dependencies`. Core загружает manifest опционально, валидирует его и присоединяет к `BlockDescriptor`. Существующие Contract 2.0 descriptors без `block.php` продолжают загружаться без изменений.

`resource_map` не заменяет и не переопределяет `Block.resources`: первое описывает перенос source files в стандартный resource package темы, второе остаётся library-relative ресурсами каталога/Preview.

Перенос в Config Package выполняется вручную: файлы размещаются в `theme.resource_package`, внутренние определения добавляются в существующие Nodes/Compositions domains, а root включается в существующую Composition tree. Отдельная runtime/build registry для Blocks не вводится. Stage 3 отвечает за предоставление portable descriptor/dependency metadata через read-only Catalog API и проверку Block-to-Block references внутри библиотеки. Отдельная package-level Block registry и автоматическая интеграция manifest в package domains не вводятся.

