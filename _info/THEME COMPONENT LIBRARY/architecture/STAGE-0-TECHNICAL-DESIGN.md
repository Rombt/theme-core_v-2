# Theme Component Library — результаты инвентаризации и техническое проектирование (этап 0)

- **Статус:** Этап 0 завершён: инвентаризация выполнена, 11 архитектурных решений согласованы, baseline всех предусмотренных наборов получен.
- **Дата:** 2026-12-29; baseline завершён 2026-12-30.
- **Ветка:** architecture/theme-component-library.
- **Основание:** ADR-002 и THEME COMPONENT LIBRARY IMPLEMENTATION PLAN.md.

> **Архитектурное уточнение (2026-12-30):** положения этого документа о разрешении Resource references и включении каталогов библиотек в build workflow уточняются принятым решением «Разделение ресурсов Component Library и ресурсов сборки темы» в [COMPONENT-LIBRARY-DECISIONS.md](decisions/COMPONENT-LIBRARY-DECISIONS.md), раздел 16. Ресурсы библиотеки адресуются относительно корня библиотеки и не участвуют в обычной сборке темы.

Документ отделяет факты исследованного кода от проектных решений. Все 11 проектных вопросов, первоначально представленных как Draft-рекомендации, рассмотрены и согласованы. Их окончательная фиксация находится в [принятых архитектурных решениях](decisions/COMPONENT-LIBRARY-DECISIONS.md). Решения задают архитектурное направление, но не означают, что функциональность уже реализована.

## 1. Краткий результат

1. Package loader загружает конфигурационные домены из файлов, перечисленных в package.php. Отдельного механизма объявления и обнаружения Theme Component Libraries пока нет.
2. core/ThemeComponents — подсистема агрегации и подготовки build-компонентов из доменов, реализующих ThemeComponentDomainInterface. По изученному коду это не каталог библиотек и не публичный read API для WordPress.
3. Nodes и Compositions имеют собственные конфигурации, валидаторы и ссылки на Resource IDs. Их следует использовать как реализации компонентов, не копируя определения в Library.
4. WordPress Adapter — самостоятельная интеграция Templix Development Content Sync. Его контракт не должен смешиваться с новой Library Plugin.
5. Temforge поддерживает настраиваемые Watch groups, включая integration-only группы, и registry источников/выходов. Для Library следует расширять эту модель, не вводить отдельный watcher или build pipeline.
6. Архитектурные границы и тестовая стратегия подготовлены. Окончательные схемы и API предложены как Draft.
7. Тестовые команды выявлены; baseline всех предусмотренных наборов выполнен 29–30 декабря 2026 года. Результаты и выводы команд зафиксированы в [BASELINE.md](../testing/BASELINE.md).

## 2. Инвентаризация Theme Core v2

### 2.1. Загрузка пакета

Исследованы:
- core/ThemeConfiguration/PackageLoader.php
- core/ThemeConfiguration/PackageValidator.php
- core/ThemeConfiguration/ThemeConfigurationPackage.php
- core/ThemeConfiguration/Contracts/ThemePackageInterface.php
- core/ThemeConfiguration/DomainRegistry.php
- core/ThemeConfiguration/DomainRegistration.php
- core/Bootstrap/application.php

Наблюдаемое поведение:

- PackageLoader::load() принимает ThemePackageInterface, читает конфигурацию пакета и проверяет некоторые поля секции build.
- Домены загружаются из configuration['domains']: loader получает регистрацию из DomainRegistry, подключает PHP-файл, создаёт объект конфигурации зарегистрированного класса и вызывает validator.
- ThemeConfigurationPackage сохраняет исходный объект пакета и коллекцию загруженных доменов.
- Bootstrap вручную регистрирует домены, configuration classes и validators, а также строит pipeline с BuildThemeComponentsStage.
- PackageValidator::validate() в исследованной версии содержит TODO и фактической проверки загруженного пакета не выполняет.

Следствие: нельзя подменять существующий список domains или помещать Library в один из текущих доменов только ради повторного использования loader. Нужен отдельный типизированный слой объявления/загрузки библиотек, встроенный в lifecycle пакета.

### 2.2. ThemeComponents

Исследованы:
- core/ThemeComponents/ThemeComponentBuilder.php
- core/ThemeComponents/ThemeComponentBuilderRegistry.php
- core/ThemeComponents/Preparation/ThemeComponentResourcePreparer.php
- core/Runtime/Stages/BuildThemeComponentsStage.php

Наблюдаемое поведение:

- ThemeComponentBuilder проходит по доменам загруженного пакета и собирает компоненты только для конфигураций, реализующих ThemeComponentDomainInterface.
- ThemeComponentBuilderRegistry подбирает builder по поддерживаемому домену.
- BuildThemeComponentsStage строит коллекцию, получает resource package и архитектуру темы, запускает подготовку ресурсов и сохраняет коллекцию в build session.
- ThemeComponentResourcePreparer проверяет файлы Assets, Compositions, Nodes и других компонентов; в soft build mode отсутствующие ресурсы могут исключаться с диагностикой.

**Вывод:** ThemeComponents — build-модель/агрегат текущего pipeline. Она полезна для понимания существующих сущностей и механизмов сборки, но не должна автоматически превращаться в публичный каталог. Component Library — отдельный каталог демонстрационных реализаций. Её файловые Resource references разрешаются внутри каталога библиотеки и не передаются в обычный build pipeline. Ресурсы темы по-прежнему разрешаются существующими механизмами из resource package.

### 2.3. Nodes, Compositions и пути ресурсов

Исследованы:
- core/ThemeConfiguration/Domains/Nodes/NodesConfiguration.php
- core/ThemeConfiguration/Domains/Nodes/NodesValidator.php
- core/ThemeConfiguration/Domains/Compositions/CompositionsConfiguration.php
- core/ThemeConfiguration/Domains/Compositions/CompositionsValidator.php
- core/Resources/ComponentResourcePathResolver.php
- core/ThemeConfiguration/ResourcePackagePathResolver.php

Факты:

- Node содержит ID, type, resource ID, inputs, metadata и rendering-related поля; validator проверяет дублирование Node ID внутри Nodes configuration, формат Resource ID и ограничения входов.
- Composition хранит определения в конфигурации; validator проверяет Resource ID, часть путей назначения, типы рендеринга и конфликты output destinations.
- ComponentResourcePathResolver принимает только slash-separated относительные Resource IDs с безопасными сегментами и проверяет, что существующие symlink-компоненты не выводят путь за resource root.
- ResourcePackagePathResolver разрешает корень resource package относительно package path через OutputPath.

Ограничение: существующие механизмы не являются готовым валидатором произвольных ссылок Library descriptor. Нужны проверки принадлежности descriptor текущему пакету, запрет абсолютных/traversal-путей, проверка целевых ID и безопасная обработка demo data. Проверки выполняет Core; UI-плагин не разрешает файловые пути.

## 3. WordPress Adapter

Исследованы:
- integrations/wordpress-adapter/README.md
- integrations/wordpress-adapter/templix-development-content-sync.php
- integrations/wordpress-adapter/phpunit.xml.dist
- integrations/wordpress-adapter/tests/bootstrap.php

Факты:

- Adapter расположен в integrations/wordpress-adapter/; целевой путь integrations/wordpress/adapter/ закреплён ADR-002.
- Это самостоятельный WordPress plugin Templix Development Content Sync с REST endpoint templix-sync/v1/synchronize.
- Test bootstrap использует Composer autoloader из корня Theme Core v2 и внешний WordPress PHPUnit test suite, путь к которому задаётся через WP_TESTS_DIR.
- README описывает Single Site coverage; Multisite acceptance исключена из соответствующего scope.
- Adapter решает задачу синхронизации development content. Он не должен становиться частью Theme Component Library Plugin и не предоставляет Library API.

### Стратегия миграции

Выполнить отдельным этапом и отдельным коммитом, не смешивая с Library:

1. Переместить каталог целиком, сохранив структуру.
2. Обновить только ссылки на путь: PHPUnit invocation, README, CI/workflows, scripts и внутренние относительные пути.
3. Не менять REST namespace, route, payload, permissions, sync semantics, plugin header или ownership behavior.
4. Запустить Adapter integration suite с WP_TESTS_DIR и Core regression suite.
5. Сравнить тестовые наборы и внешние контракты до/после миграции.

## 4. Temforge и Lusoria

Рассмотрены репозитории Rombt/temforge и Rombt/lusoria как смежные источники. Изучены Temforge package.json, README.md, src/configuration.js, src/watch/operation.js, src/build/operation.js, registry modules и test/watch.test.js; в Lusoria — package.php и temforge.config.js.

Факты о Temforge:

- Профили задают набор build operations; Watch формирует default groups на основе включённых операций и source settings.
- Пользовательские Watch groups могут дополнять default groups. Группа с integration: true и пустым operations является integration-only и не подавляет обычные build groups.
- Watch нормализует и канонизирует пути, обрабатывает root directories и glob patterns, учитывает исключения и debounce.
- Registry хранит schema version, project/profile, operations, sources, outputs и связи между ними; store валидирует относительные пути и служебные каталоги.
- Watch tests покрывают подготовку групп, файловые события, CLI lifecycle и взаимодействие с registry.

Факты о Lusoria:

- package.php перечисляет конфигурационные домены через domains; отдельного объявления Theme Component Libraries в изученной версии нет.
- temforge.config.js использует профиль component-development и существующие операции сборки.
- Проект использует integration-only Watch group для development content sync, а также группы для ручных операций обработки шрифтов и SVG sprite assets.

Вывод: Temforge имеет базовые примитивы для отслеживания каталогов и descriptor-файлов. Поддержка Library должна выражаться через существующую конфигурацию проекта и Watch groups. Descriptor-файлы — входные данные Core, а не новые build outputs. События должны идти по существующему Templix integration/IPC пути; отдельный Library watcher и новый CLI workflow не нужны.

## 5. Целевая архитектура и поток данных

```text
Configuration Package
  package.php
    └── component_libraries declarations
          └── library descriptors
                ├── categories
                ├── blocks
                ├── variants
                ├── explicit statuses
                ├── demo data references
                └── Node / Composition / Resource IDs
                         │
                         ▼
Theme Core v2
  package lifecycle
    ├── declaration validation
    ├── descriptor loading
    ├── package-scoped path resolution
    ├── reference validation
    ├── identity/conflict validation
    ├── immutable Library catalog
    └── Preview request/render service
             │                         │
             ▼                         ▼
WordPress Library Plugin             Temforge
  public Core API client              existing Watch groups
  capability + nonce                  existing theme build (resource package only)
  catalog / search                    Templix IPC integration
  Preview / comparison
```

Поток:

1. Package registration передаёт Core объект пакета и корневой путь.
2. Core читает declaration из package.php и валидирует структуру.
3. Core разрешает descriptor paths относительно package root, проверяет containment и загружает descriptors.
4. Core валидирует Library/Category/Block/Variant metadata, IDs и statuses, проверяет Node/Composition references, а файловые Resource references — относительно корня соответствующей библиотеки.
5. Registry строит read-only catalog библиотек всех выбранных пакетов; конфликт не приводит к last-write-wins.
6. WordPress Plugin запрашивает данные только через публичный API Core.
7. Preview service создаёт изолированный runtime context, использует демонстрационную реализацию и demo data из контекста библиотеки и вызывает штатный rendering path без сохранения production content. Это отдельный путь Preview, не включающий библиотечные файлы в обычную сборку темы.
8. Изменения descriptor/implementation files обнаруживаются Temforge Watch; Templix координирует обновление состояния каталога/Preview. Изменения библиотечных файлов не инициируют обычную пересборку темы.

## 6. Исторические Draft-рекомендации по открытым вопросам ADR-002

> Этот раздел сохранён как история технического проектирования. Его первоначальные рекомендации прошли review и были уточнены; при дальнейшей работе следует руководствоваться [принятыми архитектурными решениями](decisions/COMPONENT-LIBRARY-DECISIONS.md), а не таблицей Draft-рекомендаций ниже.

Все направления ниже — **Draft-рекомендации**, не утверждённые контракты.

| Вопрос | Рекомендуемое направление |
|---|---|
| Объявление в package.php | Отдельный top-level ключ component_libraries: map локального Library key в относительный descriptor path. Не смешивать с domains; статусы блоков не помещать в package metadata. |
| Формат и расположение | Отдельный каталог пакета, например config/component-libraries/<library-key>/library.php. Descriptor-модель: Library → Category → Block → Variant. |
| Версионирование | Явная версия контракта в descriptor. Core принимает только поддерживаемые версии; неизвестная версия даёт диагностируемый отказ. |
| ID и scope | Устойчивый Package ID; Library ID квалифицируется парой package-id/library-id. Category, Block и Variant ID уникальны в пределах родителя. Не использовать display name или file path как identity. |
| Конфликты | Дублирование полностью квалифицированного Library ID — ошибка. Не применять last-write-wins или неявный приоритет пакетов. Конфликт диагностируется с указанием обоих источников. |
| Публичный API | Отдельный read-only catalog/query service и DTO Library, Category, Block, Variant и Preview descriptor. Не раскрывать абсолютные package paths и внутренние build objects. |
| Безопасность ссылок | Descriptor paths разрешаются относительно package root. Файловые Resource references Block разрешаются относительно корня Component Library; Node/Composition IDs проверяются по доменам пакета. Для каждого корня выполняются canonical containment checks; запрещены traversal, absolute paths и symlink escape. Demo data — декларативные данные, не PHP callbacks. |
| Preview | Существующий Runtime/Assembler/rendering path в отдельном ephemeral Preview context, с demo data и запретом persistence/production mutations. Не создавать дублирующие demo Nodes/Compositions. |
| WordPress security | Capability на каждой admin/REST операции, nonce для state-changing запросов, валидация IDs/параметров и контекстное escaping. Preview endpoint read-only. |
| Статусы | Сохранить experimental, in_progress, ready, deprecated. Статусы блока и варианта независимы и задаются автором. Фильтр по умолчанию оставить на UX review. |
| Temforge | Добавить package/library source roots и descriptor patterns в существующие Watch groups. Descriptor changes направлять через integration event → Templix/Core workflow. Новые build operations не добавлять без доказанной необходимости. |

Дополнительные правила модели:

- Category — навигационная сущность, не build entity.
- Block связывает карточку/описание с одной или несколькими реализациями.
- Variant ссылается на существующую реализацию типизированными ссылками и не копирует markup/SCSS/Node definition.
- Demo data отделены от production content и имеют явную схему.
- API возвращает нормализованные DTO и стабильный порядок элементов.
- Отсутствующая ссылка, невалидный статус или неизвестная версия дают структурированную диагностику с package/library/block/variant context.

## 7. Границы ответственности

| Подсистема | Ответственность | Не должна делать |
|---|---|---|
| Configuration Package | Объявляет библиотеки, metadata, statuses, demo data и ссылки | Не реализует общий каталог или WordPress UI |
| Theme Core v2 | Загружает/валидирует descriptors, регистрирует библиотеки, проверяет библиотечные пути и Node/Composition references, предоставляет read API и Preview runtime | Не включает ресурсы библиотек в обычную сборку темы и не содержит знаний о конкретной Lusoria |
| Theme Component Library Plugin | Каталог, поиск, фильтры, Preview и сравнение | Не читает файлы пакета напрямую, не строит блоки, не запускает Watch/build |
| Temforge | Отслеживает источники и запускает существующие build operations | Не интерпретирует Library business metadata и не владеет Library registry |
| Templix | Координирует события/IPC и существующий rebuild/reload workflow | Не становится владельцем Library contract |
| WordPress Adapter | Существующая синхронизация development content | Не смешивается с Library Plugin/API |

## 8. Тестовая стратегия и baseline

### Наборы и команды

| Область | Команда/условие | Назначение |
|---|---|---|
| Core isolated | composer test:isolated | Unit и isolated integration/E2E на fixtures |
| Core integration | composer test:integration | Integration/E2E сценарии с реальными конфигурациями/путями |
| Adapter | Установить WP_TESTS_DIR; затем vendor/bin/phpunit -c integrations/wordpress-adapter/phpunit.xml.dist --display-errors --display-warnings | WordPress integration suite |
| Temforge | npm test | Node test suite, включая Watch/registry |
| Temforge static checks | npm run check | Syntax checks из package scripts |

**Статус baseline:** все наборы фактически запущены 29–30 декабря 2026 года. Результаты, версии окружения, исходные commit SHA, диагностика и логи зафиксированы в [BASELINE.md](../testing/BASELINE.md).

### Тестовые границы

- Unit: declaration/descriptor schema, ID value objects, statuses, path resolver, reference resolver, catalog ordering, conflict detection.
- Core integration: package без библиотек; одна/несколько библиотек; несколько пакетов; отсутствующий/повреждённый descriptor; несовместимая версия; недопустимые пути; missing Node/Composition/Resource.
- Atomicity: повторный Library ID; конфликт внутри и между пакетами; ошибочная библиотека не должна подменять корректную.
- Preview: demo data изолированы; нет записи в production state; неизвестные IDs и некорректные значения отклоняются; штатный renderer используется.
- WordPress Plugin: отсутствие Core API; недостаточная capability; неверный nonce; invalid IDs; escaping; read-only Preview; отсутствие плагина не влияет на сайт.
- Temforge: создание/изменение/удаление descriptor; создание вложенных каталогов; исключения; несколько roots; integration-only group не подавляет build groups; событие доходит до Templix.
- Regression: package loading, ThemeComponents build stage, Nodes, Compositions, Resources, theme build, Adapter contract и Temforge existing profiles.

### Минимальная fixture matrix

| Fixture | Состав | Ожидаемый результат |
|---|---|---|
| package-empty | Нет Library declarations | Текущая сборка без изменений |
| package-single | Одна библиотека, категория, блок и вариант | Успешная регистрация и API read |
| package-multiple | Несколько библиотек в одном пакете | Все библиотеки доступны |
| multi-package | Библиотеки из разных пакетов | Единый каталог с сохранением package identity |
| duplicate-id | Повторный fully-qualified Library ID | Детерминированная ошибка |
| invalid-reference | Несуществующий Node/Composition/Resource | Диагностика и отказ регистрации |
| unsafe-path | Absolute path, traversal или symlink escape | Отказ до чтения файла |
| unsupported-version | Неизвестная contract version | Ошибка совместимости |
| preview-isolation | Валидный вариант и demo data | Render без изменения production state |

## 9. Риски и контроль

| Риск | Контроль |
|---|---|
| Смешение Library catalog и ThemeComponents build aggregate | Раздельные модели и сервисы; интеграция через typed references |
| Плагин читает пакет напрямую | Только публичный Core API |
| Коллизии ID между пакетами | Qualified identity и fail-closed conflict handling |
| Path traversal/symlink escape | Canonical containment checks до чтения descriptor/resource |
| Preview меняет production content | Ephemeral context, read-only API, отсутствие persistence hooks |
| Параллельный Watch/build workflow | Текущие Temforge groups, operations и Templix IPC |
| Миграция Adapter меняет поведение | Отдельный rename-only этап и regression tests |
| Непроверенная совместимость схемы | Явная contract version и проверка поддерживаемых версий |

## 10. Критерии выхода этапа 0

| Критерий | Состояние |
|---|---|
| Package loading, bootstrap и domain registry исследованы | Выполнено |
| ThemeComponents, Nodes, Compositions и Resources исследованы | Выполнено |
| Adapter исследован, стратегия миграции определена | Выполнено на уровне структуры, entrypoint и test bootstrap |
| Temforge Watch/build/registry и конфигурация Lusoria исследованы | Выполнено |
| Границы Core / Plugin / Temforge / Templix / Package определены | Выполнено — зафиксированы в ADR-002 и журнале решений |
| Карта данных и интеграции составлена | Выполнено |
| Решения по открытым вопросам ADR-002 согласованы | Выполнено — все 11 решений зафиксированы в журнале решений |
| Тестовая стратегия и fixture matrix определены | Выполнено |
| Фактический baseline всех наборов получен | Выполнено — см. [BASELINE.md](../testing/BASELINE.md) |
| Архитектурные предложения утверждены | Выполнено — согласованы все 11 проектных вопросов; см. журнал решений |

**Итог:** инвентаризация и техническое проектирование подготовлены; все 11 архитектурных вопросов согласованы и зафиксированы в отдельном журнале решений; baseline всех предусмотренных тестовых наборов выполнен и задокументирован. Этап 0 закрыт. Следующий этап — структурная миграция WordPress Adapter согласно плану реализации.

## 11. Источники

**Theme Core v2, branch architecture/theme-component-library:**

- composer.json, phpunit.xml, phpunit.integration.xml
- core/Bootstrap/application.php
- core/ThemeConfiguration/PackageLoader.php, PackageValidator.php, ThemeConfigurationPackage.php
- core/ThemeConfiguration/Contracts/ThemePackageInterface.php
- core/ThemeConfiguration/DomainRegistry.php, DomainRegistration.php
- core/ThemeConfiguration/Domains/Nodes/NodesConfiguration.php, NodesValidator.php
- core/ThemeConfiguration/Domains/Compositions/CompositionsConfiguration.php, CompositionsValidator.php
- core/ThemeConfiguration/ResourcePackagePathResolver.php
- core/Resources/ComponentResourcePathResolver.php
- core/ThemeComponents/ThemeComponentBuilder.php, ThemeComponentBuilderRegistry.php
- core/ThemeComponents/Preparation/ThemeComponentResourcePreparer.php
- core/Runtime/Stages/BuildThemeComponentsStage.php
- integrations/wordpress-adapter/README.md, templix-development-content-sync.php, phpunit.xml.dist, tests/bootstrap.php

**Смежные репозитории, default branch на момент просмотра:**

- Temforge: package.json, README.md, src/configuration.js, src/watch/operation.js, src/build/operation.js, src/registry/store.js, src/registry/coordinator.js, test/watch.test.js.
- Lusoria: package.php, temforge.config.js.

Секреты и локальные credentials конфигурационного пакета не являются частью архитектурного аудита и в документ не включены.
