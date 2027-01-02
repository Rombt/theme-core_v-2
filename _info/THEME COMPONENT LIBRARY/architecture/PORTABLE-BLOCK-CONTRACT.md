# Portable Block Contract 1.0

- **Статус:** реализован базовый descriptor и loader; package-level dependency resolution и runtime/build integration относятся к Stage 3.
- **Версия:** 1.0 (отдельная версия переносимого содержимого Block; не меняет Component Library Contract 2.0).
- **Файл:** `block.php` в корне физического каталога Block.
- **Нормативная модель:** [Block Model and Manual Transfer — MVP](BLOCK-MODEL-AND-MANUAL-TRANSFER-MVP.md).

## 1. Назначение и совместимость

Contract 2.0 (`library.php`) остаётся контрактом регистрации библиотеки и каталоговых метаданных. Portable Block Contract описывает переносимое содержимое отдельного Block. Эти контракты имеют разные назначения и версии.

`block.php` является дополнительным manifest-файлом. Он не добавляет обязательных полей в `library.php` и не меняет формат Contract 2.0.

- Старые Blocks без `block.php` продолжают загружаться по прежним правилам и остаются доступными в каталоге.
- Если `block.php` присутствует, Core валидирует его и присоединяет типизированное описание к соответствующему `BlockDescriptor`.
- Несовпадение ID, некорректный контракт, отсутствующий ресурс или выход за пределы каталога Block приводят к диагностике регистрации этой библиотеки.
- Отсутствие manifest не считается ошибкой и не запускает автоматическую миграцию.
- `BlockDescriptor.node`, `BlockDescriptor.composition` и `BlockDescriptor.resources` сохраняют прежнюю семантику Contract 2.0.

## 2. Физическая структура

```text
<library-root>/
  library.php
  <category-id>/
    <block-id>/
      block.php
      resources/
        ...
      implementation files...
```

`block.php` находится непосредственно в каталоге Block. Все source paths из `resource_map` разрешаются относительно этого каталога. Абсолютные пути, traversal, обратные слеши и symlink escape за пределы Block запрещены.

## 3. Формат block.php

```php
<?php

return [
    'contract_version' => '1.0',
    'id' => 'header-classic',

    // Корневой элемент Block. Он должен быть определён внутри Block.
    'root' => [
        'type' => 'composition',
        'id' => 'header-classic-root',
    ],

    // Theme Resource ID => путь к исходному каталогу ресурса внутри Block.
    // При ручном переносе source копируется в:
    // <theme.resource_package>/components/<Theme Resource ID>
    'resource_map' => [
        'headers/classic' => 'resources/headers/classic',
        'interface/site-logo' => 'resources/interface/site-logo',
    ],

    // Определения используют существующие форматы Nodes domain.
    'nodes' => [
        'header-classic-site-logo' => [
            'type' => 'template-part',
            'resource' => 'interface/site-logo',
            'name' => 'Site logo',
        ],
    ],

    // Определения используют существующие форматы Compositions domain,
    // включая children, node/composition references и slots.
    'compositions' => [
        'header-classic-root' => [
            'type' => 'header',
            'resource' => 'headers/classic',
            'children' => [
                ['id' => 'logo', 'node' => 'header-classic-site-logo', 'slot' => 1],
                ['id' => 'navigation', 'node' => 'primary-navigation', 'slot' => 2],
                ['id' => 'utility', 'composition' => 'shared-utility-bar'],
            ],
        ],
    ],

    // Ссылки на сущности, которые не определены внутри этого Block.
    'dependencies' => [
        'blocks' => ['utility-bar'],
        'nodes' => ['primary-navigation'],
        'compositions' => ['shared-utility-bar'],
        'resources' => ['shared/utility-bar'],
    ],
];
```

### 3.1. Поля

| Поле | Тип | Правило |
|---|---|---|
| `contract_version` | string | Обязательное значение `1.0` |
| `id` | Identifier | Обязателен; совпадает с Block ID из `library.php` |
| `root` | map | Обязательный внутренний корень: `type` = `node` или `composition`, `id` — ID соответствующего внутреннего определения |
| `resource_map` | map | Theme Resource ID → безопасный относительный source path от каталога Block |
| `nodes` | ID-keyed map | Внутренние Node definitions в формате существующего Nodes domain |
| `compositions` | ID-keyed map | Внутренние Composition definitions в формате существующего Compositions domain |
| `dependencies` | map | Необязательные списки `blocks`, `nodes`, `compositions`, `resources`; по умолчанию пустые |

Неизвестные поля отклоняются. ID соответствуют существующему `Identifier`. Повторяющиеся зависимости отклоняются.

### 3.2. Структура и зависимости

- Внутренние Nodes и Compositions являются частью переносимого Block.
- `root` всегда указывает на внутреннее определение; внешний dependency не может быть корнем Block.
- Ссылки в `Composition.children` должны разрешаться либо во внутренних определениях, либо в явно объявленных внешних зависимостях соответствующего типа.
- Внутренняя циклическая ссылка между Compositions отклоняется.
- Один ID не может одновременно обозначать внутреннее определение и внешнюю зависимость в том же домене.
- `dependencies.blocks` описывает зависимости от других Blocks в той же Component Library. Проверка существования и циклов этих ссылок выполняется при библиотечной регистрации на Stage 3.
- Внешние Node/Composition dependencies должны быть доступны в целевом Theme Config Package. После ручного переноса их разрешают существующие Nodes/Compositions mechanisms Core.
- Внешние Resource dependencies должны существовать в `theme.resource_package` целевого пакета; их проверяет штатная система ресурсов Core. Они не копируются из каталога Block.

### 3.3. Ресурсы

`resource_map` отделён от `Block.resources` в Contract 2.0:

- `Block.resources` — library-relative ресурсы для Catalog/Preview; они не являются build inputs.
- `resource_map` — перенос ресурсов из каталога Block в стандартный resource package темы.
- Ключ `resource_map` — Resource ID, который будет использоваться существующими Node/Composition definitions и разрешаться штатным `theme.resource_package`.
- Значение — путь к исходному каталогу ресурса внутри каталога Block.
- Core проверяет безопасный формат и фактическое существование source path с containment внутри Block.
- Core не копирует эти файлы автоматически. Перенос выполняет автор темы вручную.

## 4. Повторное использование механизмов Theme Core

Portable Block не вводит параллельные структурные или runtime-модели:

- `nodes` адаптируется к существующему `NodesConfiguration` и `Node`.
- `compositions` адаптируется к существующему `CompositionsConfiguration`, `CompositionCollectionBuilder` и `CompositionNode`.
- После регистрации definitions используются существующим механизмом сборки и разрешаются в Theme IR через `TemplateTreeBuilder`.
- Slots, overrides, rendering и resource semantics остаются ответственностью существующих моделей.
- Portable descriptor отвечает только за упаковку/границу переносимой единицы и явное описание зависимостей.

Никакие новые аналоги Node, Composition, CompositionNode или Template IR не создаются.

## 5. Ручной перенос в MVP и использование в Config Package

В MVP Core не копирует Block и не синхронизирует его с Config Package.

Автор темы вручную:

1. Копирует source path каждого `resource_map` в `<theme.resource_package>/components/<resource-id>`.
2. Добавляет внутренние Node definitions в существующий `nodes.php` и внутренние Composition definitions в существующий `compositions.php` (или соответствующие источники этих доменов в пакете).
3. Обеспечивает наличие внешних dependencies в целевом пакете или переносит необходимые Blocks-зависимости.
4. Разрешает конфликты ID в package domains и обновляет все внутренние ссылки согласованно.
5. Включает root Node/Composition в существующую Composition tree темы. Именно существующие Composition references определяют фактическое участие структуры в сборке.

Отдельная runtime/build registry для перенесённых Blocks не вводится. Наличие Component Library или manifest само по себе не добавляет содержимое в обычную сборку. Это сохраняет существующий lifecycle Nodes, Compositions, Theme IR и ресурсов.

Обратный перенос в библиотеку выполняется вручную. Автоматическая публикация, синхронизация, управление версиями копий и разрешение конфликтов не входят в MVP.

## 6. Обратная совместимость и миграция

- Component Library Contract 2.0 не изменяется.
- Portable Block Contract 1.0 — отдельный дополнительный manifest.
- `block.php` необязателен для существующих библиотек.
- Старые `node` / `composition` references не переинтерпретируются и не становятся обязательными.
- Старые library-local `Block.resources` не копируются и не трактуются как `resource_map`.
- Миграция существующего Block выполняется явно: добавляется `block.php`, переносимая структура описывается в нём, исходные descriptors сохраняются.
- Новые manifest-файлы не меняют текущую сборку до тех пор, пока их содержимое не перенесено в Config Package и не включено через существующую Composition tree.

## 7. Границы реализации

Реализовано на Stage 2:
- immutable descriptor и typed dependency model;
- валидация версии, ID, root, внутренних Node/Composition definitions, resource mapping и объявленных external dependencies;
- проверка composition cycles внутри одного Block;
- optional manifest loading в Component Library loader;
- проверка manifest/resource containment и сопоставление manifest ID с каталоговым Block ID;
- сохранение загрузки старых Contract 2.0 Blocks без `block.php`.

Остаётся Stage 3:
- package-level registration/selection workflow для переносимых Blocks;
- разрешение `dependencies.blocks` между выбранными Blocks;
- проверка внешних Node/Composition/Resource dependencies в целевом Config Package;
- интеграция внутренних definitions в package domain loading без изменения legacy поведения;
- diagnostics конфликтов ID, отсутствующих/неоднозначных dependencies и циклов между Blocks;
- подтверждение, что только выбранные/включённые через существующие Composition trees definitions попадают в build.
