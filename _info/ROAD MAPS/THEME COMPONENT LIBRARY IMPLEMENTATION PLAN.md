# Theme Component Library — план реализации

- **Статус:** актуализированный план реализации принятой архитектуры ADR-002 с учётом модели самостоятельного переносимого Block
- **Архитектурная основа:** [Block Model and Manual Transfer — MVP](../THEME%20COMPONENT%20LIBRARY/architecture/BLOCK-MODEL-AND-MANUAL-TRANSFER-MVP.md)
- **Основание:** [ADR-002](../THEME%20COMPONENT%20LIBRARY/architecture/decisions/ADR-002-theme-component-library.md) и последующие принятые уточнения
- **Целевая ветка:** `architecture/theme-component-library`
- **Область работ:** Theme Core v2, WordPress-плагин Theme Component Library, Temforge и Theme Config Packages

## 1. Назначение и ожидаемый результат

Реализовать универсальную инфраструктуру Component Libraries как общего источника Blocks, повторно используемых при создании разных тем.

Библиотеки объявляются в Theme Config Packages, обнаруживаются и регистрируются Theme Core v2, а их содержимое доступно через публичный Catalog API. Необязательный WordPress-плагин предоставляет административный каталог и изолированный Preview. Temforge поддерживает существующий workflow разработки и Watch библиотечных исходников.

**Главный результат MVP — полный жизненный цикл самостоятельного Block:**

1. Block существует в Component Library как доступный для повторного использования.
2. Theme Core обнаруживает библиотеку и предоставляет Block через Catalog API.
3. Автор темы изучает Block в WordPress Catalog и Preview.
4. Автор вручную переносит Block вместе с реализацией, структурным описанием и необходимыми зависимостями в свой Theme Config Package.
5. Автор при необходимости адаптирует Block и регистрирует его в составе темы.
6. Theme Core использует выбранный Block и его ресурсы в обычной сборке темы.
7. Изменения перенесённого Block при необходимости вручную переносятся обратно в библиотеку.

Подключение библиотеки делает её Blocks доступными для просмотра и выбора, но **не включает их автоматически в тему или сборку**. Theme Config Package содержит только Blocks, выбранные для конкретной темы, и необходимые им зависимости.

План сохраняет уже выполненную реализацию и тесты. При этом реализованный Contract 2.0 рассматривается как текущий регистрационный/каталоговый слой; его нельзя считать завершённым контрактом переносимого Block.

## 2. Архитектурные принципы и ограничения

1. [ADR-002](../THEME%20COMPONENT%20LIBRARY/architecture/decisions/ADR-002-theme-component-library.md) и последующие принятые решения задают архитектурные ограничения. Настоящий план определяет порядок реализации и не отменяет принятые решения.
2. [Block Model and Manual Transfer — MVP](../THEME%20COMPONENT%20LIBRARY/architecture/BLOCK-MODEL-AND-MANUAL-TRANSFER-MVP.md) является нормативным источником модели самостоятельного Block и ручного переноса.
3. Component Library содержит Blocks, организованные по иерархии Library → Category → Block.
4. Block — самостоятельная переносимая единица. Он включает реализацию и ресурсы, структурное описание (внутренние Nodes, Compositions, связи и Slots, если используются), необходимые зависимости и регистрационные данные.
5. Перенесённый Block не должен зависеть от структурных определений или файлов, оставшихся только в исходной библиотеке. Зависимости от общих сущностей допустимы, если они явно выражены и разрешимы в целевом Theme Config Package.
6. Каталоговые метаданные (название, описание, категория, статус) не смешиваются с переносимым содержимым Block и его runtime/build registration.
7. Theme Config Package содержит только выбранные Blocks и необходимые им зависимости. Подключение Component Library не является подключением всех её файлов к build pipeline.
8. В MVP перенос Block из библиотеки в Theme Config Package и обратный перенос изменений выполняются автором темы вручную. Core, Plugin и Temforge не копируют, не синхронизируют, не обновляют и не публикуют Blocks автоматически.
9. Theme Core v2 владеет универсальным контрактом, обнаружением, регистрацией и публичным API. Core не содержит специальных знаний о конкретной библиотеке или конфигурационном пакете.
10. WordPress-плагин получает сведения только через публичные API Theme Core v2. Он не загружает и не разбирает package-файлы самостоятельно.
11. Theme Component Library — самостоятельный необязательный WordPress-плагин в `integrations/wordpress/theme-component-library/`. WordPress Adapter остаётся в `integrations/wordpress/adapter/`.
12. Temforge остаётся средой разработки и обычной сборки темы. Он использует существующий Watch для наблюдения за исходниками библиотек, но library-only изменения не запускают обычную сборку темы. В обычную сборку попадают только ресурсы, доступные через выбранные Blocks Theme Config Package.
13. Preview использует настоящие реализации и реальные Site Data WordPress. Demo Data, DemoContentLoader и искусственный Content Context в MVP не используются. При недостатке обязательных Site Data Preview явно сообщает об этом.
14. Preview не должен изменять production-содержимое или состояние сайта. iframe обеспечивает визуальную изоляцию, но не считается полной security-границей.
15. Статусы задаются явно и не вычисляются по факту существования файлов или успешности сборки.
16. Variant и Variant switching/comparison остаются отложенными, если отдельное архитектурное решение не изменит границы MVP.
17. Реализация сопровождается тестами на каждом этапе. Проверка реальных пакетов и полного build pipeline выполняется в соответствующих интеграционных этапах, а не подменяется изолированными тестами.
18. Существующая подсистема `core/ThemeComponents` не должна автоматически считаться готовой моделью библиотек или переносимого Block. Её механизмы повторно используются только после проверки семантики и границ ответственности.

## 3. Целевая схема взаимодействия

### 3.1. Каталогизация и Preview

```text
Theme Config Package(s)
  └── package.php: component_libraries declarations
        └── library descriptors
              └── Library → Category → Block
                    ├── catalog metadata and status
                    ├── implementation/resources
                    ├── portable structural description
                    └── declared dependencies
                         │
                         ▼
Theme Core v2
  ├── contract validation and versioning
  ├── package loading and library discovery
  ├── registration, identity and diagnostics
  ├── aggregated read-only Catalog API
  └── public Preview API and safe resource resolution
             │                         │
             ▼                         ▼
WordPress Plugin                    Temforge
  ├── Admin Catalog                  ├── existing Watch
  ├── Block details                  ├── library inventory
  └── isolated Preview               └── normal theme build
      (real WordPress Runtime)           (selected package Blocks only)
```

### 3.2. Ручной перенос и использование в теме

```text
Component Library
  └── selected Block
        │
        │ manual transfer by theme author
        ▼
Theme Config Package
  ├── Block implementation and resources
  ├── Block structural description
  ├── required dependencies
  └── package registration
        │
        ▼
Theme Core v2 → normal build pipeline → WordPress theme
```

Обратный перенос изменений из Theme Config Package в библиотеку также выполняется вручную. В MVP нет автоматической синхронизации или управления версиями перенесённых копий.

## 4. Этапы выполнения

### Этап 0. Инвентаризация и техническое проектирование — ВЫПОЛНЕН

**Цель:** определить границы интеграции и закрыть исходные архитектурные вопросы ADR-002.

**Статус на 2026-12-30: завершён.** Инвентаризация основных механизмов Theme Core v2, WordPress Adapter, Temforge и конфигурации Lusoria выполнена; карта потоков данных и тестовая стратегия подготовлены; исходные 11 архитектурных вопросов согласованы; baseline предусмотренных тестовых наборов получен. Результаты: [Stage 0 — Technical Design](../THEME%20COMPONENT%20LIBRARY/architecture/STAGE-0-TECHNICAL-DESIGN.md), [Baseline](../THEME%20COMPONENT%20LIBRARY/testing/BASELINE.md), [Component Library Decisions](../THEME%20COMPONENT%20LIBRARY/architecture/decisions/COMPONENT-LIBRARY-DECISIONS.md).

- [x] Инвентаризация Theme Core v2, WordPress Adapter, Temforge и Lusoria.
- [x] Карта потоков данных и границ ответственности.
- [x] Стратегия тестирования и fixture matrix.
- [x] Согласование и фиксация исходных архитектурных решений.
- [x] Baseline Theme Core v2 Isolated и Integration.
- [x] Baseline WordPress Adapter.
- [x] Baseline Temforge test suite и syntax check.
- [x] Документирование окружения, результатов и ограничений проверки.

Этап 0 закрывает исходную инвентаризацию. Новая модель переносимого Block является последующим архитектурным уточнением от 2027-01-02 и не отменяет выполненную работу этапа 0.

### Этап 1. Миграция WordPress Integration Layer — ВЫПОЛНЕН

**Цель:** привести WordPress Integration Layer к целевой структуре без изменения поведения существующего Adapter.

**Статус на 2026-12-30: завершён.** WordPress Adapter перенесён в `integrations/wordpress/adapter/`; PHPUnit bootstrap и актуальная документация обновлены. Функциональный контракт Templix Development Content Sync не менялся.

- [x] Перенесены исходный плагин, PHPUnit-конфигурация, README и тесты.
- [x] Сохранены содержимое и точки входа Adapter.
- [x] Обновлён путь к корню проекта в PHPUnit bootstrap.
- [x] Обновлены команды запуска и ссылки документации.
- [x] Проверены Git tree, известные Composer/PHPUnit конфигурации и затронутые документы.
- [x] WordPress Adapter suite, Theme Core Isolated и Integration suites завершились без ошибок.

**Зафиксированный baseline:** PHP 8.5.6, PHPUnit 12.5.50; WordPress Adapter — 23 tests / 262 assertions / 1 skipped; Theme Core Isolated — 321 / 947 / 4 skipped; Theme Core Integration — 22 / 152 / 0 skipped. Один Adapter skip относился к Multisite при запуске Single Site; четыре Isolated skips сохранены как skips PHPUnit. В Isolated build были предупреждения об отсутствующих CSS/JS assets в fixture; это не привело к ошибкам тестов. Подробности и ограничения baseline зафиксированы в истории выполнения этапа.

**Этап 1 завершён.** Новая модель Block не требует пересмотра миграции Adapter.

### Этап 2. Контракт Component Library и переносимого Block — РЕАЛИЗАЦИЯ ВЫПОЛНЕНА; ВАЛИДАЦИЯ ОЖИДАЕТСЯ

**Цель:** сохранить Contract 2.0 как регистрационный/каталоговый слой и добавить отдельный переносимый контракт Block, повторно использующий существующие модели Theme Core v2 без регрессий для старых пакетов.

**Результат реализации:** добавлен Portable Block Contract 1.0 в виде optional `block.php` внутри каталога Block. Contract 2.0 и формат `library.php` не менялись. Loader загружает manifest только при его наличии, проверяет его и присоединяет типизированное описание к `BlockDescriptor`. Старые Blocks без manifest продолжают загружаться по прежним правилам.

Нормативные документы:
- [Portable Block Contract 1.0](../THEME%20COMPONENT%20LIBRARY/architecture/PORTABLE-BLOCK-CONTRACT.md).
- [Block Model and Manual Transfer — MVP](../THEME%20COMPONENT%20LIBRARY/architecture/BLOCK-MODEL-AND-MANUAL-TRANSFER-MVP.md).
- [Contract Specification](../THEME%20COMPONENT%20LIBRARY/architecture/CONTRACT-SPECIFICATION.md).
- [Component Library Decisions](../THEME%20COMPONENT%20LIBRARY/architecture/decisions/COMPONENT-LIBRARY-DECISIONS.md).

**Сохранение существующей основы и обратной совместимости:**

- [x] Contract 2.0 остаётся неизменным контрактом Library/Category/Block metadata и library-local references.
- [x] Добавлен отдельный Portable Block Contract 1.0; его версия не изменяет версию Contract 2.0.
- [x] `block.php` необязателен; старые descriptors и Blocks без manifest не требуют миграции.
- [x] Ошибки manifest обрабатываются существующим механизмом диагностики регистрации библиотеки.
- [x] `Block.resources` и portable `resource_map` имеют разную семантику и не смешиваются.
- [x] Добавлены immutable `PortableBlockDescriptor` и `BlockDependencies`.
- [x] Добавлена валидация версии, идентичности, внутреннего root, ресурсов, внутренних/external Node/Composition references и внутренних Composition cycles.
- [x] Loader безопасно разрешает `block.php` и source paths только внутри каталога соответствующего Block с проверкой `realpath()`.
- [x] Добавлен unit coverage descriptor validation и optional manifest loading.

**Принцип повторного использования Core:**

- [x] Внутренние Node definitions используют существующий `NodesConfiguration`.
- [x] Внутренние Composition definitions используют существующий `CompositionsConfiguration` и проверяются существующим `CompositionCollectionBuilder`.
- [x] После ручного переноса структура использует существующие Nodes/Compositions domains, Composition tree и Theme IR.
- [x] Отдельные Node, Composition, CompositionNode, Slot или Theme IR модели не вводятся.
- [x] Runtime/build registry для Blocks не вводится: фактическое участие перенесённой структуры определяется существующей Composition tree темы.

**Решение по переносу и включению в тему:**

1. Автор вручную копирует файлы из `resource_map` в `<theme.resource_package>/components/<resource-id>`.
2. Внутренние Node definitions добавляются в существующий Nodes domain пакета.
3. Внутренние Composition definitions добавляются в существующий Compositions domain пакета.
4. Внешние dependencies должны быть доступны в целевом пакете; ID conflicts разрешаются согласованным переименованием и обновлением ссылок.
5. Root Node/Composition включается в существующую Composition tree темы.
6. Наличие библиотеки или manifest не включает Block автоматически в обычную сборку.

**Границы Stage 2 / Stage 3:**

Stage 2 определяет и валидирует переносимую единицу и её локальную структуру. Package-level registration/selection, разрешение Block-to-Block dependencies, проверка внешних dependencies в целевом Config Package и интеграция portable definitions в package domain loading относятся к Stage 3. Это не требует отдельной runtime/build registry: интеграция должна использовать существующие домены и Composition tree.

**Валидация — ожидается:**

- [ ] Запустить новые `PortableBlockDescriptorTest` и `ComponentLibraryLoaderTest`.
- [ ] Запустить полный `composer test:isolated`.
- [ ] Запустить `composer test:integration`.
- [ ] Проверить WordPress Component Library plugin suite на неизменность Catalog API.
- [ ] Подтвердить отсутствие регрессий существующих Contract 2.0 descriptors и пакетов.
- [ ] Разобрать все failures/skips/warnings и зафиксировать фактические результаты в [Stage 2 — Validation](../THEME%20COMPONENT%20LIBRARY/testing/STAGE-2-VALIDATION.md).

**Текущий статус:** реализация и документация этапа 2 выполнены. Этап не помечается полностью завершённым до прохождения перечисленной регрессионной валидации.

### Этап 3. Объявление, обнаружение и регистрация библиотек в Theme Core v2 — БАЗОВАЯ РЕАЛИЗАЦИЯ ВЫПОЛНЕНА; ТРЕБУЕТ АДАПТАЦИИ

**Цель:** интегрировать библиотечный контракт и переносимые Blocks с package lifecycle, registry, diagnostics и публичным Catalog API.

**Выполнено в базовой реализации:**

- [x] Добавлен корневой ключ `component_libraries` в обработку `PackageLoader`; отсутствие ключа трактуется как пустой список.
- [x] Реализованы декларации с `id` и `path`, загрузка явно объявленного `library.php` и проверка версии/descriptor ID.
- [x] Реализованы проверки package-root containment, traversal и symlink/junction escape.
- [x] Реализованы типизированные descriptors и проверка ссылок на Nodes / Compositions.
- [x] Разделены library-local `Block.resources` и Node resources из `theme.resource_package`.
- [x] Реализованы Registration, Diagnostic, Registry и read-only Catalog.
- [x] Реализованы агрегация каталогов нескольких пакетов и обработка конфликтов составной идентичности.
- [x] Catalog интегрирован в runtime lifecycle и штатный Composition service container.
- [x] Component Library diagnostics подключены к общему `DiagnosticsService`.
- [x] Добавлены unit/integration tests package loading, path safety, registration, aggregation, diagnostics и filesystem links.
- [x] Реализована физическая структура Library → Category → Block с одной Category на Block.

**Новые работы после завершения этапа 2:**

1. Расширить package loading для обработки переносимых manifests в контексте выбранного Theme Config Package; optional manifest loading из каталога библиотеки уже реализован на Stage 2.
2. Определить способ включения выбранных portable definitions в существующие Nodes/Compositions domains пакета, не создавая отдельную runtime/build registry для Blocks.
3. Проверять полноту переносимого содержимого и конфликты ID при включении definitions в целевой Config Package.
4. Разрешать Block-to-Block dependencies и внешние Node/Composition/Resource dependencies в контексте целевого пакета; диагностировать missing, ambiguous и cyclic dependencies.
5. Сохранять безопасное разрешение library-local ресурсов для Catalog/Preview и отдельно разрешать перенесённые ресурсы через штатный `theme.resource_package`.
6. Не превращать наличие библиотеки или manifest в автоматическое включение Block в build; Composition tree остаётся определяющим механизмом использования.
7. Обновить публичный Catalog API только в необходимой мере; не раскрывать plugin внутренние package paths или физическую структуру пакета.
8. Обновить diagnostics для некорректной регистрации/интеграции portable definitions и неразрешимых dependencies.
9. Добавить integration tests для выбранных Blocks, их структуры, ресурсов и зависимостей в целевом Config Package.
10. Сохранить изоляцию ошибок отдельных библиотек и корректную агрегацию нескольких пакетов.

**Отложено до полной реализации функциональности Component Library:**

- [ ] Полная проверка build pipeline и регрессий ThemeComponents, Nodes, Compositions и Resources.
- [ ] Проверка на реальных конфигурационных пакетах, включая полноценную сборку Lusoria.

Эти проверки не блокировали завершение базовой регистрации этапа 3 по ранее согласованному решению. Они остаются обязательными для сквозной приёмки после реализации переносимого Block и workflow.

**Критерии выхода обновлённого этапа 3:**

- [ ] Library Catalog продолжает корректно агрегировать библиотеки из нескольких пакетов.
- [ ] Library registration не включает Blocks в сборку автоматически.
- [ ] Выбранные Blocks регистрируются в Theme Config Package независимо от исходной библиотеки.
- [ ] Структура и зависимости перенесённого Block валидируются в контексте целевого пакета.
- [ ] Ошибки регистрации диагностируются и не ломают независимые библиотеки/пакеты.
- [ ] Build использует только выбранные Blocks и их разрешённые ресурсы.
- [ ] Unit, integration и необходимые regression tests проходят.

### Этап 4. Интеграция Temforge — БАЗОВАЯ РЕАЛИЗАЦИЯ ВЫПОЛНЕНА; ТРЕБУЕТ СКВОЗНОЙ ПРОВЕРКИ

**Цель:** поддержать разработку и наблюдение за исходниками библиотек, не превращая библиотеку в автоматический build source.

**Базовая реализация выполнена:**

- [x] Разрешение путей библиотек из `profiles.<profile>.componentLibraries` с `packageId`, `libraryId` и `path`.
- [x] Подключение корней библиотек, Category и Block directories к существующему Watch без build operations.
- [x] Отслеживание добавления, изменения, переименования и удаления файлов/каталогов.
- [x] Отдельный Component Library inventory registry: `.temforge/component-libraries/<projectId>/<profile>.json`.
- [x] Поддержка нескольких библиотек и пакетов.
- [x] Unit/Watch/integration tests; library-only изменения не запускают обычный build и BrowserSync reload.
- [x] Полный Temforge test suite (374 tests) и `npm run check` прошли на момент завершения базового этапа.

**Работы для новой модели:**

1. Сохранить разделение Library Watch и обычного build pipeline.
2. Проверить, что изменения исходников библиотеки обновляют inventory/доступность Preview, но не включают Block в build.
3. Проверить, что после ручного переноса выбранного Block в Theme Config Package его файлы обрабатываются существующим обычным Watch/build workflow Config Package.
4. Проверить корректное отслеживание файлов переносимого Block, структурных описаний и объявленных зависимостей.
5. Не вводить автоматический transfer, sync или публикацию изменений.
6. Документировать, какие каталоги и файлы принадлежат библиотеке, а какие — Config Package после переноса.

**Тестирование:**

- регрессия существующих Watch групп и обычной сборки;
- library-only change → inventory update без build/reload;
- Config Package Block change → обычный предусмотренный build workflow;
- несколько библиотек/пакетов и проекты без библиотек;
- корректность путей, удаления и переименования;
- отсутствие попадания невыбранных Blocks в build inputs.

**Критерии выхода:**

- [ ] Исходники библиотек отслеживаются существующим Watch.
- [ ] Library-only изменения не запускают обычную сборку темы.
- [ ] Изменения перенесённого Block в Config Package обрабатываются обычным workflow.
- [ ] В сборку не попадают неперенесённые Blocks.
- [ ] Нет второго watcher, отдельной сборочной системы или автоматического transfer.
- [ ] Temforge tests и regression suite проходят.

### Этап 5. WordPress-плагин Theme Component Library: инфраструктура и каталог — В РАБОТЕ

**Цель:** предоставить автору темы административный каталог подключённых библиотек и Preview через публичные API Core.

**Сохраняемые решения и выполненная работа:**

- единый необязательный плагин в `integrations/wordpress/theme-component-library/`;
- внутренние Runtime Host, Bridge и Catalog/Admin компоненты;
- получение Catalog через публичный Core API и WordPress runtime hand-off;
- отсутствие прямого чтения package filesystem;
- read-only административная навигация, capability checks, sanitization и escaping;
- безопасное отключение каталога при отсутствии Core API/provider;
- UI группирует Blocks по Library и Category и показывает метаданные и статусы.

**Оставшиеся работы:**

1. Объединить тестовые наборы после консолидации плагина и выполнить единый WordPress suite.
2. Подтвердить live runtime hand-off с Theme Core Catalog в WordPress.
3. Проверить каталог на нескольких реально зарегистрированных библиотеках и пакетах.
4. Проверить установку, активацию и деактивацию плагина.
5. Проверить отсутствие влияния на frontend при отсутствии/деактивации плагина.
6. Отобразить различие между Block, доступным в библиотеке, и Block, уже перенесённым/зарегистрированным в Config Package, если это состояние доступно через публичный API. Не представлять просмотр или выбор в каталоге как автоматический перенос.
7. Показать автору сведения о зависимостях и ограничениях переноса, если они предусмотрены portable Block contract.
8. Оставить реальный перенос ручной процедурой вне UI каталога MVP.
9. Не делать Variant или Variant comparison обязательным условием MVP; функциональная поддержка Variant остаётся отложенной.

**Тестирование:**

- единый WordPress Plugin suite после консолидации;
- live Core API integration;
- capability/access, sanitization, escaping и отсутствие package filesystem access;
- несколько пакетов и библиотек;
- отсутствие Core API, отсутствие плагина и пустой Catalog;
- frontend regression при отключённом плагине.

**Критерии выхода:**

- [ ] Плагин устанавливается и активируется в WordPress.
- [ ] Catalog получает данные через публичный API Core.
- [ ] Каталог показывает библиотеки, категории, Blocks, статусы и доступный descriptor metadata.
- [ ] UI не подразумевает автоматический перенос или включение Block в тему.
- [ ] Плагин не читает package filesystem напрямую.
- [ ] Единый WordPress suite проходит.
- [ ] Отсутствие/деактивация плагина не влияет на frontend.

### Этап 6. Preview компонентов — РЕАЛИЗАЦИЯ ПРОДОЛЖАЕТСЯ

**Цель:** реализовать Preview библиотечного Block в настоящем WordPress Runtime, используя его реальную реализацию, структурное описание и реальные Site Data, без Artifact Generation и без изменения production-состояния сайта.

**Нормативные документы:**
- [Stage 6 — Preview MVP Decisions](../THEME%20COMPONENT%20LIBRARY/architecture/STAGE-6-PREVIEW-MVP-DECISIONS.md);
- [Stage 6 — Preview Architecture Investigation](../THEME%20COMPONENT%20LIBRARY/architecture/STAGE-6-PREVIEW-ARCHITECTURE.md);
- [Stage 6 — Preview Implementation](../THEME%20COMPONENT%20LIBRARY/architecture/STAGE-6-PREVIEW-IMPLEMENTATION.md).

**Согласованные решения, сохраняемые в MVP:**

- Core предоставляет отдельный публичный Preview Service; `CompositionRuntimeInterface` не расширяется.
- Block идентифицируется комбинацией `package_id`, `library_id`, `block_id`.
- Core отвечает за структурное разрешение и ресурсы Component Library; Plugin предоставляет WordPress Runtime и Preview Execution Adapter.
- Classic PHP и Block Markup обрабатываются отдельными Preview Renderers.
- Preview использует штатную семантику структурного разрешения и Theme IR там, где применимо, но не запускает Artifact Generation.
- Preview выбранного Block включает его внутреннюю структуру и зависимости, но не внешнюю родительскую Composition и соседние Blocks.
- Библиотечные ресурсы разрешаются внутри соответствующей Component Library с containment и symlink checks.
- Загружаются только необходимые глобальные ресурсы темы и ресурсы выбранного Block, а не вся тема.
- Используются реальные Site Data WordPress. Demo Data, DemoContentLoader и искусственный Content Context не используются.
- При недостатке обязательных Site Data Preview явно сообщает об этом; искусственный контент и fallback-подмены запрещены.
- Один read-only REST HTML endpoint, отдельный same-origin iframe для каждого Block, capability check, CSP/sandbox, контроль origin/source для postMessage.
- Ошибка одного Preview не останавливает остальные.
- Blocks отображаются последовательно на доступную ширину; iframe имеет автоматическую высоту, согласованные пределы и Lazy Loading.
- Preview доступен для всех четырёх Block statuses.

**Новая модель Block требует дополнительно:**

1. Перевести Preview с предположения о внешних Node/Composition references на разрешение полного переносимого структурного описания Block, как только контракт этапа 2 будет утверждён.
2. Различать внутренние определения Block и внешние общие зависимости; не искать молча определения в исходной библиотеке после переноса.
3. Разрешать дочерние Blocks, Slots и другие зависимости согласно portable Block contract.
4. Проверять полноту структуры и выдавать диагностируемую ошибку при отсутствующих/неразрешимых зависимостях.
5. Поддержать Preview library-owned Block до переноса и проверку того же Block после ручного переноса в Config Package; если контексты требуют разных публичных запросов, определить их явно.
6. Сохранять отдельные resource roots: library-local source для Preview библиотеки и штатный resource package для Block, включённого в тему.
7. Проверить, что Preview не зависит от наличия внешних структурных определений, которые не входят в переносимый Block или явно объявленные общие зависимости.

**Текущие незавершённые работы по реализации:**

- [x] Добавлены отдельный Core Preview API, request/result/context DTO и Runtime registration.
- [x] Регистрация Component Library сохраняет проверенный library root.
- [x] Добавлен Core resolver ресурсов с containment и symlink checks.
- [x] Добавлено разрешение Node/Composition Resource из конфигурационного пакета.
- [x] Добавлен WordPress Preview Execution Adapter с Classic и Block Renderers.
- [x] Добавлен read-only REST HTML endpoint с capability check.
- [x] Добавлены отдельные lazy iframe и базовая автоматическая высота.
- [x] Добавлен PreviewDataGuard для обязательных Site Data.
- [x] Реализованы Theme/Component Library resource endpoints, enqueue CSS/JS и выдача изображений/SVG/шрифтов; часть URL rewriting реализована.
- [ ] Завершить поддержку `srcset`, inline CSS URLs и глобальных ресурсов, не привязанных к Theme IR Component Resource.
- [ ] Завершить CSP/sandbox hardening и проверку postMessage.
- [ ] Добавить полный набор Core/Plugin/security/E2E tests.
- [ ] Завершить адаптацию Preview к переносимому Block contract.
- [ ] Подтвердить работу на реальном WordPress Runtime и реальном Config Package.

**Тестирование:**

- Core unit/integration: Preview API, identity, structural resolution, portable Block graph, dependencies и Theme IR semantics;
- Classic и Block execution;
- containment/symlink protection и доставка CSS/JS/images/SVG/fonts;
- REST authorization, request validation, enqueue isolation, CSP и iframe messaging;
- независимая обработка ошибок;
- read-only и отсутствие production mutations;
- WordPress E2E нескольких Blocks, всех статусов, широких Blocks, Lazy Loading и automatic height;
- Preview до и после ручного переноса Block.

**Критерии выхода:**

- [ ] Preview отображает реальную реализацию Block с его внутренней структурой и необходимыми зависимостями.
- [ ] Не требуется ручное восстановление внутренних Node/Composition/Slot definitions для Preview.
- [ ] Classic и Block исполняются штатными механизмами в WordPress Runtime.
- [ ] Preview использует только реальные Site Data и явно сообщает об их недостатке.
- [ ] Library-local и Theme Config Package resource contexts разрешаются корректно и безопасно.
- [ ] iframe изолированы друг от друга и от административного UI; security ограничения документированы.
- [ ] Ошибка одного Preview не останавливает остальные.
- [ ] Preview не изменяет production-содержимое или состояние сайта.
- [ ] Обязательные Core, Plugin, security и WordPress E2E tests проходят.

### Этап 7. Эталонный пакет и сквозной workflow переноса — НЕ НАЧАТ

**Цель:** проверить не только каталог и Preview, но и полный жизненный цикл самостоятельного Block на воспроизводимом пакете.

**Работы:**

1. Подготовить fixture/reference Config Package с несколькими библиотеками, категориями и Blocks разных типов.
2. Включить Blocks с собственной структурой, Slots, внутренними Nodes/Compositions, общими зависимостями и зависимостями от других Blocks.
3. Объявить библиотеки через штатный `package.php` и проверить discovery → registry → Catalog API.
4. Открыть Blocks в WordPress Catalog и Preview с реальными Site Data.
5. Выбрать Block и вручную перенести в целевой Theme Config Package всю переносимую единицу: реализацию, структуру, зависимости и регистрацию.
6. Проверить, что перенесённый Block разрешается в целевом пакете без обращения к исходной библиотеке.
7. Собрать тему обычным Theme Core/Temforge workflow и проверить, что в build попали только выбранные Blocks и необходимые ресурсы.
8. Проверить, что остальные Blocks подключённой библиотеки не попали в build.
9. Изменить перенесённый Block в Config Package и проверить обычный Watch/build workflow.
10. Вручную перенести изменения обратно в библиотеку и проверить её каталог/Preview.
11. Проверить несколько библиотек в одном пакете и библиотеки из нескольких пакетов.
12. Подтвердить независимость Core и Plugin от Lusoria и любых специальных соглашений одного пакета.

**Тестирование:**

- integration: package declaration → discovery → registry → API;
- E2E: package → Catalog → Preview → manual transfer → package registration → build;
- проверка Block с внутренней структурой и внешними зависимостями;
- проверка переноса без скрытых ссылок на исходную библиотеку;
- проверка build inputs и отсутствия невыбранных Blocks;
- E2E Watch/build для изменённого Config Package Block;
- ручной обратный перенос и повторный Preview;
- тесты отсутствующего плагина/библиотек и обычного проекта без Component Libraries;
- regression suites Theme Core v2, WordPress Adapter и Temforge.

**Критерии выхода:**

- [ ] Существует воспроизводимый эталонный пакет.
- [ ] Block можно вручную перенести вместе со структурой и зависимостями.
- [ ] После переноса Block работает независимо от исходной библиотеки.
- [ ] Обычная сборка включает только выбранные Blocks и их необходимые ресурсы.
- [ ] Изменения перенесённого Block проходят через существующий Config Package Watch/build.
- [ ] Обратный перенос изменений в библиотеку воспроизводим вручную.
- [ ] Сквозной сценарий проходит на фикстурах и проверен на реальном пакете.
- [ ] Подтверждена независимость решения от конкретного пакета.

### Этап 8. Приёмка, стабилизация и документация — НЕ НАЧАТ

**Цель:** подтвердить готовность функциональности и зафиксировать поддерживаемые правила эксплуатации.

**Работы:**

- выполнить все обязательные unit, integration, WordPress, Preview, security, Temforge и E2E suites;
- выполнить статический анализ и применимые quality gates;
- устранить дефекты и повторить регрессионные проверки;
- проверить установку, активацию, деактивацию и обновление плагина;
- проверить совместимость версий контракта и миграционные сценарии;
- документировать portable Block contract, зависимости, регистрацию и ручной перенос;
- документировать package declaration, библиотечную структуру, Catalog API и Preview API;
- обновить руководство автора Theme Config Package: выбор, ручной перенос, адаптация, регистрация и обратный перенос Block;
- документировать различие library Preview и обычного build;
- обновить документацию Temforge по Watch библиотек и Config Package;
- обновить ограничения, диагностику, известные проблемы и архитектурные индексы.

**Тестирование и приёмка:**

- Theme Core Isolated и Integration;
- WordPress Adapter suite;
- WordPress Plugin unit/integration/E2E;
- Preview security/isolation/E2E;
- Temforge unit/integration/Watch;
- PHPStan и применимые quality gates;
- ручная проверка каталога, Preview, ручного переноса и сборки;
- проверка production-isolation;
- проверка работы темы при отсутствии/деактивации плагина;
- проверка отсутствия регрессий в проектах без библиотек.

**Критерии выхода:**

- [ ] Все обязательные тестовые наборы проходят.
- [ ] Полный жизненный цикл Block воспроизводим.
- [ ] Block переносится вместе со структурой и зависимостями и не требует исходной библиотеки после переноса.
- [ ] Сборка содержит только Blocks, включённые в Theme Config Package.
- [ ] Preview, Catalog, Core, Plugin и Temforge соответствуют опубликованным контрактам.
- [ ] Нет необоснованных зависимостей от конкретного Config Package.
- [ ] Отсутствие плагина не влияет на frontend.
- [ ] Документация соответствует фактической реализации и явно описывает ограничения MVP.

## 5. Сквозная стратегия тестирования

Тестовое покрытие строится параллельно с реализацией. Для каждой единицы поведения сначала фиксируются контракт, позитивные и негативные сценарии, затем добавляются тесты и реализация.

| Уровень | Что проверяется | Где выполняется |
|---|---|---|
| Unit | DTO/Value Objects, portable Block structure, IDs, statuses, dependencies, registry, path validation | Theme Core PHPUnit |
| Core Integration | Package loading, discovery, registration, Catalog API, portable Block resolution, Nodes/Compositions/Resources | Theme Core Integration |
| Core Build Regression | Build inputs, Theme IR, ThemeComponents, resource resolution, exclusion of unselected library Blocks | Isolated и Integration suites |
| WordPress Plugin Unit | Catalog/Preview services, formatting, filtering, error handling | Plugin suite |
| WordPress Integration | Bootstrap, Admin menu, capabilities, REST authorization, API integration, отсутствие Core/API | WordPress suite |
| Preview Integration | Classic/Block rendering, internal structure, dependency resolution, resource URLs and failures | Core + WordPress integration |
| Preview Isolation/Security | No production mutations, CSP/sandbox, postMessage origin/source, controlled resource access | Integration/E2E |
| Temforge | Library path resolution, Watch events, inventory updates, normal Config Package build workflow | Temforge suite |
| Transfer Workflow | Manual transfer completeness, independence from source library, registration and reverse transfer | Core integration + E2E/manual QA |
| End-to-End | Declaration → Catalog → Preview → manual transfer → package registration → build | Cross-project E2E |
| Manual QA | Catalog UX, Preview, transfer guide, build output, plugin activation/deactivation | Контрольная WordPress-среда |

### Обязательные негативные и граничные сценарии

- библиотека не объявлена или объявлена некорректно;
- неизвестная/несовместимая версия контракта;
- пустые и повторяющиеся ID, конфликт составной идентичности;
- отсутствующие или небезопасные descriptor/resource paths;
- отсутствующие, циклические, конфликтующие и неразрешимые зависимости;
- неполное структурное описание Block;
- внутренние определения ошибочно разрешаются только из исходной библиотеки;
- несколько библиотек в одном пакете и несколько пакетов;
- все Block statuses;
- Variant не является обязательной частью MVP;
- отсутствие Core API/provider, плагина или библиотек;
- недостаточные реальные Site Data для Preview;
- отсутствие/повреждение Block resources;
- некорректные административные запросы и недостаточные права;
- попытка Preview изменить production-содержимое или состояние;
- library-only Watch change не запускает обычный build;
- изменение перенесённого Block в Config Package запускает только штатный workflow темы;
- невыбранные Blocks не попадают в build;
- проекты без Component Libraries продолжают работать.

### Правила качества

- Isolated tests не зависят от внешнего рабочего пакета.
- Integration tests явно различают fixtures и реальные пакеты по настройкам Theme Core v2.
- WordPress tests используют отдельную disposable test database.
- Core suite не заменяет Plugin, Preview Security или Temforge suites.
- Каждый исправленный дефект получает регрессионный тест.
- Fixtures покрывают как каталоговые descriptors, так и полные переносимые Blocks.
- Сквозной тест должен доказывать отсутствие зависимости перенесённого Block от исходной библиотеки, а не только успешное отображение Preview.

## 6. Ключевые зависимости и порядок работ

1. Этапы 0 и 1 выполнены и не требуют повторного запуска из-за новой модели Block.
2. Этап 2 должен определить portable Block contract до окончательной адаптации registration, Preview и build integration.
3. Этап 3 адаптирует package lifecycle, Catalog и регистрацию выбранных Blocks под результат этапа 2.
4. Этап 4 сохраняет существующий Watch и проверяет различие library sources и Config Package build inputs.
5. Этап 5 зависит от стабильного Catalog API и показывает библиотечное содержимое, не автоматизируя перенос.
6. Этап 6 зависит от portable Block contract и обеспечивает Preview внутренней структуры и зависимостей.
7. Этап 7 проверяет полный workflow от библиотеки до сборки и обратного переноса.
8. Этап 8 принимает функциональность по полному набору тестов и документации.
9. Документация и тесты обновляются параллельно соответствующим этапам; поздняя документационная приёмка не заменяет это требование.

## 7. Контрольные точки общей приёмки

- [ ] ADR-002 и последующие архитектурные решения согласованы и не противоречат друг другу.
- [ ] Component Library поддерживает Library → Category → Block.
- [ ] Контракт каталога и portable Block contract чётко разделены и версионируются.
- [ ] Theme Core обнаруживает библиотеки из нескольких пакетов и предоставляет Catalog API.
- [ ] Конфликты идентичности и ошибки зависимостей диагностируются.
- [ ] Block переносится как единица реализации, структуры и зависимостей.
- [ ] Перенесённый Block не зависит от исходной библиотеки.
- [ ] Theme Config Package содержит только выбранные Blocks и необходимые зависимости.
- [ ] Плагин не читает внутренние файлы пакетов напрямую и остаётся необязательным.
- [ ] Catalog показывает доступные библиотечные Blocks и не обещает автоматический перенос.
- [ ] Preview работает с реальной реализацией, внутренней структурой и реальными Site Data.
- [ ] Preview явно сообщает об отсутствии обязательных Site Data и не подставляет искусственный контент.
- [ ] Preview не изменяет production-содержимое или состояние сайта.
- [ ] Temforge отслеживает библиотечные исходники существующим Watch, не включая все библиотеки в build.
- [ ] Обычная сборка использует только выбранные Blocks из Config Package.
- [ ] Обратный перенос изменений в библиотеку воспроизводим вручную.
- [ ] Проекты без библиотек продолжают работать.
- [ ] Все обязательные Unit, Integration, WordPress, Preview Security, Temforge и E2E suites проходят.
- [ ] Документация соответствует фактическим контрактам и MVP workflow.

## 8. Документация проекта

Следующие документы должны оставаться согласованными:

В `_info/THEME COMPONENT LIBRARY/`:

- архитектурный индекс;
- ADR-002 и журнал последующих решений;
- [Block Model and Manual Transfer — MVP](../THEME%20COMPONENT%20LIBRARY/architecture/BLOCK-MODEL-AND-MANUAL-TRANSFER-MVP.md);
- Contract Specification 2.0 и будущая спецификация portable Block contract;
- package declaration и descriptor specification;
- Theme Core Catalog API и Preview API;
- Preview architecture, MVP decisions и implementation status;
- WordPress Plugin и административные сценарии;
- Temforge integration;
- руководство автора Theme Config Package по ручному переносу;
- тестовая стратегия и acceptance matrix.

В `_info/ROAD MAPS/`:

- настоящий план реализации;
- отдельные планы этапов при необходимости.

При обновлении документов различать:
- принятое архитектурное решение;
- реализованный контракт и поведение;
- открытый технический вопрос;
- отложенную возможность;
- критерий, который ещё не проверен.

## 9. Что не входит в MVP

Без отдельного архитектурного решения в MVP не включаются:

- автоматический выбор, копирование или перенос Block из библиотеки;
- автоматическая синхронизация библиотеки и Config Package;
- автоматическое обновление ранее перенесённых Blocks;
- автоматическая публикация изменений обратно в библиотеку;
- управление конфликтами версий при автоматической синхронизации;
- Variant switching и Variant comparison;
- Demo Data, DemoContentLoader и Demo Scenarios;
- отдельный origin и полноценная security-изоляция исполнения Preview;
- автоматическая установка плагина вместе с темой;
- отдельная система сборки/упаковки плагина;
- новый Watch/build механизм вместо Temforge;
- изменение production-страниц из Preview;
- специальные ветви логики под Lusoria;
- редактор Blocks в WordPress-плагине.

## 10. Управление выполнением

Для каждого этапа:

1. Проверить соответствие работ нормативной модели Block и зависимым архитектурным документам.
2. Реализовать контракт/код и тесты в одном цикле.
3. Выполнить тесты этапа и зафиксировать фактические результаты, окружение и skips/warnings.
4. Обновить связанные документы и ссылки.
5. Проверить регрессии затронутых подсистем.
6. Отметить этап выполненным только после выполнения его критериев выхода.

Этапы 0 и 1 остаются выполненными. Этапы 2 и 3 сохраняют ранее выполненную основу, но требуют расширения/адаптации под portable Block contract. Этапы 4–6 сохраняют реализованные компоненты и требуют перечисленной сквозной адаптации и проверки. Этапы 7–8 остаются незавершёнными.

## 11. Исторические уточнения и решения

### 11.1. Изолированная Theme Configuration Package fixture (2026-12-30)

Рабочий пакет `config/themes/tc2-test` не используется как fixture по умолчанию в Isolated-режиме. Он остаётся Classic Basic starter-пакетом; его CSS и JavaScript Assets генерируются Temforge и не хранятся в Git.

Для Isolated-режима используется минимальный пакет `tests/Fixtures/config/themes/tc2-test-fixture`. Корень fixture-пакетов Theme Core задаётся в `ConfigurationPackageSources::FIXTURES`; идентификатор fixture-пакета сохраняет `tc2-test`. Fixture содержит минимальные Nodes и Compositions, необходимые lifecycle-тестам, но не содержит file-backed resources, Assets и ссылок на генерируемые Temforge CSS/JS файлы.

Integration-режим независимо выбирает явный путь или соответствующую fixture для каждого источника (theme, content, provisioning). Isolated-режим игнорирует внешние overrides.

Проверка: `ConfigurationPackageSourcesTest` фиксирует корень и package ID Isolated fixture и поведение Integration matrix. После изменений выполняются `composer test:isolated` и `composer test:integration`; результаты конкретного запуска фиксируются отдельно.

### 11.2. Самостоятельные Blocks и ручной перенос (2027-01-02)

Принятая модель и границы MVP определены в [Block Model and Manual Transfer — MVP](../THEME%20COMPONENT%20LIBRARY/architecture/BLOCK-MODEL-AND-MANUAL-TRANSFER-MVP.md). Этот раздел плана является её операционным отражением. Он supersedes более ранние формулировки, в которых автор темы переносит только resource files и отдельно создаёт/адаптирует Node или Composition. Такие формулировки не должны использоваться как текущие требования.

Точная схема переносимого Block, физическая упаковка, регистрация и разрешение зависимостей остаются предметом этапа 2. План не предрешает конкретные поля `node` / `composition` и не объявляет их обязательными до завершения проектирования.

