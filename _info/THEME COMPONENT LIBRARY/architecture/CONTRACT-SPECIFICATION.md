# Theme Component Library — спецификация контракта

- **Версия контракта:** 1.0
- **Статус:** Базовая модель реализована; discovery и registry относятся к этапу 3.
- **Этап:** 2 — Контракт Theme Component Library.

## Границы

Контракт описывает данные одной библиотеки. Он не реализует объявление в package.php, discovery, registry, публичный Catalog API, Preview, WordPress UI или Temforge Watch. Эти функции относятся к следующим этапам.

Класс `Rombt\ThemeCore\ComponentLibrary\ComponentLibraryDescriptor` принимает PHP-массив через `fromArray()` и возвращает типизированный descriptor либо выбрасывает `InvalidArgumentException`. Контракт не зависит от WordPress и не загружает файлы пакета.

## Формат library.php

Descriptor возвращает ассоциативный массив:

    <?php

    return [
        'contract_version' => '1.0',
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
                'category_ids' => ['layout'],
                'node' => 'hero',
                // Optional: 'composition' => 'hero-classic',
                // Optional: 'resources' => ['components/hero'],
            ],
        ],
        'variants' => [
            ['id' => 'classic', 'block_id' => 'hero', 'name' => 'Classic'],
        ],
    ];

Все коллекции — списки массивов. Связи задаются ID.

## Сущности и правила

- **Library:** `id`, `name`, `status` обязательны; `description` необязателен. `contract_version` обязателен.
- **Category:** `id`, `name` обязательны; `description` необязателен. Собственного статуса нет.
- **Block:** `id`, `name`, `status`, `category_ids` и ссылка на `node` или `composition` обязательны. `description` и `resources` необязательны. Block ID уникален в пределах Library.
- **Variant:** `id`, `block_id`, `name` обязательны; `description` и `status` необязательны. Variant ID уникален в пределах Block. Модель присутствует, функциональная поддержка отложена.

Допустимые статусы: `experimental`, `in_progress`, `ready`, `deprecated`. Статус Variant пока не влияет на поведение.

## Идентификаторы и версии

ID соответствует `^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$`. Display name не является идентификатором. Contract version соответствует `Major.Minor`. Реализация 1.0 принимает только Major 1, Minor 0; неизвестные и неподдерживаемые версии отклоняются. Совместимые изменения требуют увеличения Minor, несовместимые — Major.

## Ссылки и безопасность

`node` и `composition` — логические ID, не файловые пути. `resources` содержит относительные slash-separated resource references; абсолютные пути, обратные слеши и traversal запрещены. Разрешение ссылок на существующие Nodes, Compositions и Resources и проверка принадлежности пакету выполняются на этапе 3. Декларация не исполняет бизнес-логику и не содержит callback-ов.

## Ошибки и отложенные возможности

Неверная структура, тип, неизвестное поле, повторный ID, неизвестная ссылка, неизвестный статус или неподдерживаемая версия приводят к `InvalidArgumentException`. Ошибки разрешения реальных Node/Composition/Resource references остаются ответственностью этапа 3.

Demo data contract отложен отдельным решением и не входит в версию 1.0.
