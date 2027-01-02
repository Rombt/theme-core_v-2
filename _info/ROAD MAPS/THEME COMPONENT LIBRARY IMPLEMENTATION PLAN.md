# Theme Component Library — план реализации

- **Статус:** План выполнения принятого ADR-002
- **Основание:** `_info/THEME COMPONENT LIBRARY/architecture/decisions/ADR-002-theme-component-library.md`
- **Целевая ветка:** `architecture/theme-component-library`
- **Область работ:** Theme Core v2, WordPress-плагин Theme Component Library, Temforge и конфигурационные пакеты

## 1. Назначение и результат

Реализовать универсальную инфраструктуру Theme Component Library: конфигурационные пакеты объявляют библиотеки компонентов, Theme Core v2 обнаруживает их и предоставляет единый API, а необязательный WordPress-плагин показывает каталог и изолированный Preview. Temforge обеспечивает разработку и Watch библиотечных исходников в рамках существующей среды; ресурсы библиотек не включаются в обычную сборку темы.

Результат должен позволять подключать несколько библиотек из одного или нескольких конфигурационных пакетов без зависимости плагина от Lusoria или внутренней структуры конкретного пакета.

План описывает последовательность проектирования, реализации и проверки. Архитектурные вопросы, вынесенные на review в этапе 0, согласованы; их окончательная фиксация находится в [журнале принятых решений](../THEME%20COMPONENT%20LIBRARY/architecture/decisions/COMPONENT-LIBRARY-DECISIONS.md). Технические детали реализации остаются предметом последующих спецификаций.

## 2. Принципы и неизменяемые ограничения

1. ADR-002 является источником принятых архитектурных решений. План не переопределяет его.
2. Theme Component Library — самостоятельный необязательный WordPress-плагин в репозитории Theme Core v2.
3. Целевой путь исходников:
   `integrations/wordpress/theme-component-library/`.
4. WordPress Adapter размещается в `integrations/wordpress/adapter/`; его поведение и тесты сохраняются при структурных изменениях.
5. Theme Core v2 владеет универсальным контрактом, обнаружением, регистрацией и API библиотек. Он не содержит специальных знаний о конкретных библиотеках, категориях и блоках.
6. Плагин получает сведения только через публичный API Theme Core v2. Он не загружает и не разбирает файлы конфигурационных пакетов самостоятельно.
7. Temforge остаётся единственной средой разработки и обычной сборки темы. Исходники библиотек отслеживаются существующим Watch, но не включаются в обычную сборку темы; отдельные Watch и developer workflow не создаются.
8. Preview использует существующие Nodes, Compositions и Resources и не изменяет production-страницы.
9. Статусы готовности задаются явно авторами конфигурационного пакета. Они не вычисляются по факту существования файлов или успешности сборки.
10. Реализация сопровождается тестами на каждом этапе. Тестирование не откладывается до завершения функциональности.
11. Существующая подсистема `core/ThemeComponents` относится к текущей модели Theme Core v2 для подготовки/сборки компонентов. До проектирования нового публичного контракта необходимо изучить её назначение и границы. Нельзя автоматически считать её готовым каталогом библиотек или вводить второй конкурирующий механизм компонентов без архитектурного обоснования.

**Временное исключение (2026-12-30):** пока Block используется только для каталога и демонстрации и не участвует в обычной сборке темы, поля `node` и `composition` в Block descriptor необязательны. Указанные ссылки по-прежнему валидируются. Причина и условие пересмотра зафиксированы в разделе 17 [журнала архитектурных решений](../THEME%20COMPONENT%20LIBRARY/architecture/decisions/COMPONENT-LIBRARY-DECISIONS.md#17-временная-необязательность-node-и-composition-references-для-demo-only-block-2026-12-30).

## 3. Целевая схема взаимодействия

```text
Configuration Package(s)
  └── package.php: library declarations
        └── library descriptors
              ├── categories
              ├── blocks
              │     └── structural variants
              ├── explicit readiness statuses
              ├── demo data
              └── references to existing Nodes / Compositions / Resources
                         │
                         ▼
Theme Core v2
  ├── contract and schema versioning
  ├── package loading and validation
  ├── library discovery and registry
  ├── stable identity and conflict handling
  ├── read-only Library API
  └── access to existing rendering/runtime mechanisms
             │                         │
             ▼                         ▼
Theme Component Library Plugin      Temforge
  ├── WordPress Admin catalog        ├── existing Watch
  ├── categories and search          ├── existing build pipeline
  ├── block and variant details      └── support for library paths
  ├── Preview and comparison
  └── no package-internal access
```

Схема показывает распределение ответственности, а не окончательные имена классов, файлов, методов или форматы данных.

## 4. Этапы выполнения

### Этап 0. Инвентаризация и техническое проектирование — ВЫПОЛНЕН

**Цель:** уточнить границы интеграции и закрыть открытые вопросы ADR-002 до реализации контрактов.

**Статус на 2026-12-30: завершён.** Инвентаризация основных механизмов Theme Core v2, WordPress Adapter, Temforge и конфигурации Lusoria выполнена; карта потоков данных и тестовая стратегия подготовлены; все 11 архитектурных вопросов согласованы; baseline всех предусмотренных тестовых наборов получен. Результаты: [Stage 0 — Technical Design](../THEME%20COMPONENT%20LIBRARY/architecture/STAGE-0-TECHNICAL-DESIGN.md), [Baseline](../THEME%20COMPONENT%20LIBRARY/testing/BASELINE.md). Принятые решения: [Component Library Decisions](../THEME%20COMPONENT%20LIBRARY/architecture/decisions/COMPONENT-LIBRARY-DECISIONS.md). Реализация контракта не начиналась; структурная миграция Adapter выполнена на этапе 1.

**Отметка выполнения этапа 0:**

- [x] Инвентаризация Theme Core v2, WordPress Adapter, Temforge и Lusoria.
- [x] Карта потоков данных и границ ответственности подготовлена.
- [x] Стратегия тестирования и fixture matrix подготовлены.
- [x] Все 11 архитектурных решений согласованы и зафиксированы.
- [x] Baseline Theme Core v2 Isolated и Integration получен.
- [x] Baseline WordPress Adapter получен.
- [x] Baseline Temforge test suite и syntax check получен.
- [x] Результаты, окружение и логи задокументированы.
- [x] Критерии выхода этапа 0 выполнены.

Работы:

- изучить текущую загрузку и валидацию конфигурационных пакетов, включая `package.php`, `PackageLoader`, `PackageValidator`, реестр доменов и bootstrap;
- изучить существующую подсистему `core/ThemeComponents`, её контракты, подготовку ресурсов и связь с Nodes / Compositions;
- изучить WordPress Adapter, его bootstrap, зависимости, тесты и текущие соглашения интеграционного слоя;
- изучить Temforge: конфигурацию путей, Watch-группы, регистрацию источников, построение registry и запуск существующей сборки;
- определить, какие существующие механизмы можно расширить, а какие требуют нового слоя;
- составить карту потоков данных от объявления пакета до административного Preview;
- определить стратегию структурного переноса WordPress Adapter без функционального изменения.

Вопросы, согласованные на этапе 0 (их решения зафиксированы в журнале архитектурных решений):

1. Точная схема объявления библиотек в `package.php`: обязательные поля, необязательные поля и правила обратной совместимости.
2. Формат и расположение описаний библиотек, категорий, блоков и вариантов.
3. Правила формирования устойчивых ID и область их уникальности.
4. Поведение при повторном объявлении или конфликте ID: обнаружение, диагностика и отказ/разрешение; правило не должно оставаться неявным.
5. Версионирование контракта и политика совместимости версий.
6. Публичный API Theme Core v2: получение библиотек, категорий, блоков, вариантов, статусов и данных Preview.
7. Безопасная проверка путей и ссылок на Nodes, Compositions, Resources и demo data.
8. Механизм Preview: контекст выполнения, изоляция, передача demo data и повторное использование штатного рендеринга.
9. Требования к доступу в WordPress Admin, проверкам capability, nonce, валидации и экранированию.
10. Правила обработки статусов и начальное поведение фильтра каталога.
11. Объём поддержки Temforge: какие новые каталоги и типы файлов должны включаться в существующий Watch/build workflow.

**Тестирование и проверка:**

- зафиксировать исходный baseline существующих тестов Theme Core v2 и WordPress Adapter;
- определить тестовые границы и тестовые фикстуры для нескольких пакетов и нескольких библиотек;
- подготовить матрицу рисков и тестовых сценариев для контракта, обнаружения, Preview и изоляции;
- проверить, что предлагаемый дизайн не нарушает текущую загрузку пакетов и сборку темы.

**Результат / критерий выхода:**

- согласованы все 11 архитектурных вопросов и зафиксированы в журнале решений;
- определены публичные границы между Core, плагином, Temforge и пакетом;
- подготовлена карта интеграции и план миграции Adapter;
- фактический baseline существующих тестовых наборов получен и задокументирован.

### Этап 1. Миграция WordPress Integration Layer — ВЫПОЛНЕН

**Цель:** привести существующую интеграцию к целевой структуре, предусмотренной ADR-002, не меняя её поведения.

**Статус на 2026-12-30: завершён.** WordPress Adapter перенесён в `integrations/wordpress/adapter/`, PHPUnit bootstrap и актуальная документация обновлены. Локальные тестовые наборы выполнены успешно; функциональный контракт Templix Development Content Sync не менялся.

**Выполнено:**

- [x] Перенесены исходный плагин, PHPUnit-конфигурация, README и все четыре файла тестового набора.
- [x] Сохранены содержимое и точки входа Adapter; функциональный код плагина и тестов не изменялся.
- [x] Обновлён путь к корню проекта в PHPUnit bootstrap с учётом новой глубины каталога.
- [x] Обновлены команда запуска и путь Adapter в актуальной документации.
- [x] Локальный PHPUnit cache не переносился, поскольку это генерируемый runtime-файл.
- [x] WordPress Adapter integration suite запущен с новым путём; Composer autoloader и WordPress PHPUnit bootstrap отработали успешно.
- [x] Theme Core Isolated suite выполнен.
- [x] Theme Core Integration suite выполнен.
- [x] Проверено дерево Git: старый каталог `integrations/wordpress-adapter/` отсутствует; в проверенных конфигурациях и актуальной документации используется новый путь.
- [x] Проверены известные Composer/PHPUnit конфигурации на ссылки к старому пути.

**Результаты тестирования**

Окружение: PHP 8.5.6, PHPUnit 12.5.50.

| Набор | Тесты | Assertions | Skipped | Результат |
|---|---:|---:|---:|---|
| WordPress Adapter | 23 | 262 | 1 | PASS |
| Theme Core Isolated | 321 | 947 | 4 | PASS |
| Theme Core Integration | 22 | 152 | 0 | PASS |
| **Итого** | **366** | **1 361** | **5** | **PASS** |

Ошибок и проваленных тестов нет. Один Adapter-тест пропущен, поскольку он предназначен для Multisite, а текущий запуск выполнен в Single Site. Четыре пропуска Isolated suite сохранены как skips PHPUnit. Isolated build также сообщил два предупреждения об отсутствующих CSS/JS assets в тестовой фикстуре `tc2-test`; сборка завершилась со статусом `completed_with_warnings`. Integration suite завершился со статусом `success`.

Дополнительно команды Adapter запускались с прежним и новым путями конфигурации; оба запуска дали одинаковый результат — 23 теста и 262 assertions.

**Область проверки путей:** проверены Git tree, известные Composer/PHPUnit конфигурации и актуальные документы, затронутые миграцией. Полный текстовый grep по каждому файлу репозитория и локальная команда `git diff --check` в рамках этой проверки не выполнялись; поэтому они не заявляются как выполненные проверки.

**Команды тестирования:**

```powershell
$env:WP_TESTS_DIR = 'F:\web\wordpress-develop\tests\phpunit'
vendor/bin/phpunit -c integrations/wordpress/adapter/phpunit.xml.dist --display-errors --display-warnings
composer test:isolated
composer test:integration
```

**Результат / критерии выхода:**

- [x] Adapter находится в `integrations/wordpress/adapter/`.
- [x] Старый путь удалён из дерева проекта и не используется в проверенных актуальных конфигурациях и инструкциях.
- [x] Контракт Templix Development Content Sync не изменён.
- [x] WordPress Adapter, Core Isolated и Core Integration suites завершились без ошибок.
- [x] Результаты и ограничения проверки задокументированы.

**Этап 1 завершён.**

### Этап 2. Контракт Theme Component Library — ВЫПОЛНЕН

**Цель:** определить и реализовать версионируемый контракт данных, независимый от конкретного пакета.

**Реализовано в репозитории:** типизированные immutable-модели Library, Category, Block и Variant; Value Objects для версии, логических ID и Resource references; структурная проверка типов, обязательных полей, статусов, уникальности ID, внутренних связей и безопасного формата ресурсов. Добавлены unit-тесты для положительных, отрицательных и граничных сценариев. Спецификация обновлена в [CONTRACT-SPECIFICATION.md](../THEME%20COMPONENT%20LIBRARY/architecture/CONTRACT-SPECIFICATION.md).

**Проверка реальных ссылок:** Node и Composition представлены логическими ID существующих моделей Theme Core. `Block.resources` содержит файловые references относительно корня соответствующей Component Library; для синтаксической проверки используется формат безопасных Resource IDs, совместимый с `ComponentResourcePathResolver`, но сами пути не разрешаются через глобальный resource package. Фактическая проверка Node/Composition и библиотечных файловых references выполняется при регистрации на этапе 3. Demo data contract отложен отдельным решением.

**Локальная проверка на 2026-12-30:** PHP 8.5.6, PHPUnit 12.5.50. Isolated suite: 353 теста, 1 025 assertions, 4 skipped, 0 failures. Integration suite: 22 теста, 152 assertions, 0 failures. Итого: 375 тестов, 1 177 assertions, 4 skipped, 0 failures. Isolated suite завершился со статусом `completed_with_warnings`: два предупреждения об отсутствующих CSS/JS assets в фикстуре `tc2-test`; они не привели к ошибкам тестов. Integration suite завершился со статусом `success`. Статический анализ не проводился и не является критерием завершения этого этапа. Подробности: [Stage 2 — Validation](../THEME%20COMPONENT%20LIBRARY/testing/STAGE-2-VALIDATION.md).

Работы:

- [x] Определить модели Library, Category, Block и Variant.
- [x] Определить обязательные метаданные, статусы и ссылки на реализации.
- [x] Реализовать immutable DTO и Value Objects.
- [x] Реализовать структурную валидацию и контекстные сообщения об ошибках.
- [x] Документировать версию 2.0 и правила совместимости; несовместимые изменения схемы требуют повышения Major.
- [x] Добавить unit-тесты сущностей, Value Objects, связей и негативных сценариев.
- [x] Получить и проверить результаты локального PHPUnit Isolated.
- [x] Получить и проверить результаты локального PHPUnit Integration.
- [x] Зафиксировать предупреждения Isolated suite и подтвердить отсутствие ошибок тестирования.
- [x] Обновить документацию по результатам проверки.

**Результат / критерии выхода:**

- [x] Контракт документирован и реализован типизированной моделью.
- [x] Структура и внутренние связи однозначно валидируются.
- [x] Формат ссылок совместим с существующими моделями Core.
- [x] Оба предусмотренных PHPUnit набора проходят без ошибок.
- [x] Документация соответствует проверенной реализации.

**Этап 2 завершён.**

### Этап 3. Объявление, обнаружение и регистрация библиотек в Theme Core v2 — ВЫПОЛНЕН

**Цель:** подключить контракт к существующему жизненному циклу конфигурационного пакета.

**Статус на 2026-12-31: этап завершён.** Реализированы package declaration, descriptor loading, структурная и ссылочная проверка, физическая структура Library → Category → Block, регистрация и read-only Catalog API. Агрегированный Catalog интегрирован в runtime lifecycle и штатный Composition service container; диагностика передаётся в общий `DiagnosticsService`. Ошибки отдельных библиотек изолируются. Исправлена Windows-обработка filesystem links и обновлена изолированная fixture для полного lifecycle.

Подробности реализации: [Stage 3 — Implementation](../THEME%20COMPONENT%20LIBRARY/architecture/STAGE-3-IMPLEMENTATION.md).

**Реализовано:**

- [x] Добавлен корневой ключ `component_libraries` в обработку `PackageLoader`; отсутствие ключа трактуется как пустой список.
- [x] Реализована проверка деклараций с обязательными `id` и `path`, неизвестных полей и повторяющихся Library ID.
- [x] Реализована загрузка явно объявленных `library.php`; автоматический glob discovery не используется.
- [x] Реализованы проверки относительного пути, traversal, существования файла и containment после `realpath()`, включая symlink escape.
- [x] Реализовано преобразование descriptor через `ComponentLibraryDescriptor::fromArray()` и сопоставление ID декларации с ID descriptor.
- [x] Реализована проверка ссылок на Nodes и Compositions в контексте текущего пакета.
- [x] Разделена проверка ресурсов: `Block.resources` разрешаются внутри Component Library; Node resources — только через `theme.resource_package`.
- [x] Исправить проверку `Block.resources`: файловые references разрешаются относительно корня Component Library, а не `theme.resource_package/components/`.
- [x] Добавлены `ComponentLibraryRegistration`, `ComponentLibraryDiagnostic`, `ComponentLibraryRegistry` и публичный read-only `ComponentLibraryCatalog`.
- [x] Реализована изоляция ошибок отдельных деклараций: некорректная библиотека отклоняется с диагностикой, остальные корректные библиотеки продолжают загружаться.
- [x] Реализована агрегация каталогов нескольких загруженных пакетов; одинаковый Library ID в разных пакетах разрешён, конфликт одной составной идентичности отклоняет все конфликтующие регистрации.
- [x] Повторный глобальный Package ID больше не приводит к незаметной перезаписи в `ThemePackageRegistryBuilder`.
- [x] Добавлены unit-тесты для загрузки, пустых деклараций, повторов, traversal, несовпадения ID, изоляции ошибок и конфликтов составной идентичности.
- [x] Добавлен unit-тест регистрации готового экземпляра в Composition service container и отклонения повторной регистрации.

**Остаётся выполнить:**

- [x] Интегрировать агрегированный Catalog в runtime lifecycle: после загрузки выбранного пакета загружаются остальные зарегистрированные Theme-пакеты, Catalog объединяется и регистрируется в штатном Composition service container как read-only сервис.
- [x] Подключить Component Library diagnostics к общему `DiagnosticsService` через отдельный reporter; передавать Package ID, Library ID (nullable), код и описание каждой проблемы.
- [x] Добавить integration-тесты PackageLoader с нулём, одной и несколькими библиотеками.
- [x] Добавить integration-тест агрегации библиотек из нескольких пакетов; конфликт составной Package/Library identity покрыт unit-тестом Catalog factory.
- [x] Добавить integration-тесты отклонения ссылок на отсутствующие Node и Composition.
- [x] Заменить проверку Component Resource, привязанную к глобальному resource package, тестами существования/отсутствия library-local Resource references.
- [x] Добавить integration-тест выхода descriptor за package root через directory symlink; Windows Directory Junction fallback вынесен в общий test helper.
- [x] Добавить проверки небезопасных library-local Resource IDs и выхода Block Resource за корень библиотеки через directory symlink/junction; создание и очистка links выполняются общим helper.
- [x] Добавить проверку выхода Node Resource за package root через directory symlink/junction; создание и очистка links выполняются общим helper.
- [x] Создать общий `tests/Support/Filesystem/FilesystemLink.php` для файловых symlink и directory links; перевести четыре Unit-теста и Component Library integration-тесты на единый механизм.
- [x] Исправить Windows fallback общего helper: успешный `mklink` не должен отклоняться из-за платформенно-зависимого результата `realpath()`.
- [x] Обеспечить регистрацию созданных ссылок для очистки даже при последующей ошибке проверки.
- [x] Усилить очистку временной file symlink в Media Resource test.
- [x] Исправить изолированную fixture для полного lifecycle и добавить проверку успешного BuildResult.
- [x] Повторно выполнить Isolated и Integration suites после исправлений; подтвердить успешное завершение без warnings и errors.
- [x] Добавить тест повреждённого descriptor; проверка недоступного descriptor-файла остаётся отдельной проверкой.
- [x] Запустить Isolated и Integration suites; исправить обнаруженные дефекты.
- [ ] Проверить полный build pipeline и регрессии ThemeComponents, Nodes, Compositions и Resources — отложено до полной реализации функциональности Component Library.
- [x] Реализовать безопасное разрешение файловых `Block.resources` относительно корня Component Library (каталога с `library.php`), включая path containment и symlink checks.
- [x] Зафиксировать и реализовать границу: библиотечные файлы используются каталогом/демонстрацией/изолированным Preview и не участвуют в обычной сборке темы.
- [x] Зафиксировать одну Category на Block: обязательное строковое поле `category_id` однозначно определяет физический каталог-владелец. Реализация и тесты переименования поля и валидации выполняются в рамках обновления контракта.
- [x] Реализовать и протестировать соответствие descriptor физической структуре Library → Category → Block: существование Category и Block directories, правильное размещение Block по category_id, отклонение отсутствующих/перемещённых каталогов и symlink escape.
- [ ] Проверить работу на реальных конфигурационных пакетах — отложено до полной реализации функциональности Component Library.
- [x] Обновить документацию по реализации и интеграционному покрытию; зафиксировать результаты повторного локального запуска тестов.

**Границы:** Demo Data Contract остаётся отложенным. Preview, WordPress UI и Temforge Watch/build не входят в этап 3.

**Критерии завершения:**

- [x] Все объявления корректно загружаются в lifecycle пакета.
- [x] Несколько библиотек и несколько пакетов поддерживаются без неоднозначности.
- [x] Ошибки отдельных библиотек изолированы и доступны через диагностику Core.
- [x] Публичный Catalog интегрирован в runtime lifecycle и штатный Composition service container; внутренние пути не раскрываются.
- [x] Unit и Integration suites проходят; результаты локального запуска зафиксированы ниже.
- [x] Контракт, регистрация, агрегация, диагностика и физическая структура библиотек покрыты тестами.

Проверка на реальных конфигурационных пакетах, полноценная сборка Lusoria и итоговая проверка регрессий ThemeComponents, Nodes, Compositions и Resources **отложены до полной реализации функциональности Component Library** и не блокируют завершение этапа 3.

### Уточнение архитектуры исходников библиотек (2026-12-30)

Принято решение, что Component Library физически владеет исходниками своих Block. Целевая структура — `libraries/<library-id>/<category-id>/<block-id>/`; descriptor `library.php` находится в корне библиотеки. Структура каталогов повторяет иерархию Library → Category → Block. Реализации Block не размещаются в общем `resources/components/` только ради регистрации в библиотеке.

**Уточнение назначения ресурсов (2026-12-30):** библиотечные файлы предназначены для каталога и демонстрации компонентов, включая изолированный Preview, и не участвуют в обычной сборке темы. `Block.resources` разрешаются относительно корня соответствующей библиотеки. `theme.resource_package` остаётся единственным источником ресурсов обычной сборки. Автор темы вручную переносит выбранные файлы Block в этот resource package и самостоятельно добавляет или адаптирует определения Node и/или Composition. Автоматическая публикация библиотечного Block в build pipeline не предусматривается.

Принятое решение (2026-12-30): каждый Block принадлежит ровно одной Category; descriptor использует обязательное строковое поле `category_id`. Оно определяет единственный каталог-владелец Block и должно проверяться при реализации автоматической валидации физической структуры. Переименование поля является несовместимым изменением, поэтому версия контракта повышена до `2.0`; descriptors и fixtures потребителей переведены на новую версию.

### Этап 4. Поддержка библиотек в Temforge

**Цель:** включить каталоги библиотек в существующую среду разработки и Watch, не включая библиотечные файлы в обычную сборку темы.

**Статус на 2026-12-31: ВЫПОЛНЕН.** В ветке [`architecture/theme-component-library`](https://github.com/Rombt/temforge/tree/architecture/theme-component-library) добавлена профильная настройка `componentLibraries`, рекурсивное наблюдение библиотечных каталогов существующим Watch и отдельный inventory registry в `.temforge/component-libraries/<projectId>/<profile>.json`. Изменения библиотек не запускают обычную сборку темы, не обновляют Output Registry и не вызывают BrowserSync reload или Templix build event. Технический контракт: [Component Library Watch integration contract](https://github.com/Rombt/temforge/blob/architecture/theme-component-library/_info/contracts/COMPONENT-LIBRARY-WATCH-CONTRACT.md).

Temforge получает список библиотек явно из `profiles.<profile>.componentLibraries`; он не читает `package.php` и не выполняет автоматический glob discovery. Каждая запись содержит `packageId`, `libraryId` и project-relative `path`. Это сохраняет независимость Temforge от внутреннего формата конфигурационных пакетов и позволяет различать одинаковые Library ID из разных пакетов.

**Результаты проверки на 2026-12-31:**

- `npm test`: 374 теста пройдены, 0 ошибок, 0 пропусков. Два последовательных полных запуска — с трассировкой и без неё — завершились успешно. В том числе прошли ранее нестабильные Watch-тесты Sass entry roots, внешних Sass dependencies и цепочки Smart Grid → Sass → CSS.
- `npm run check`: успешно завершилась проверка синтаксиса всех файлов, перечисленных в npm script; ошибок Node.js не выведено, управление вернулось в PowerShell.
- Отдельный запуск `test/component-libraries.test.js` не выполнялся; его сценарии входят в полный `npm test`.

Работы:

- [x] Определить, как Temforge получает список путей библиотек из конфигурации проекта: `profiles.<profile>.componentLibraries` с полями `packageId`, `libraryId`, `path`.
- [x] Подключить корневые каталоги библиотек, категории и каталоги Block к существующему Watch через отдельные группы без build operations.
- [x] Отслеживать исходники внутри `libraries/<library-id>/<category-id>/<block-id>/` вместе с descriptor библиотеки.
- [x] Обнаруживать добавление, изменение, переименование и удаление файлов; обрабатывать добавление/удаление каталогов.
- [x] Обновлять отдельный Component Library inventory registry и сведения о доступности descriptor/файлов; не запускать обычную сборку темы из-за изменений библиотек.
- [x] Обеспечить поддержку нескольких библиотек и пакетов, включая одинаковые Library ID при разных Package ID.
- [x] Хранить inventory отдельно от Output Registry: `.temforge/component-libraries/<projectId>/<profile>.json`.
- [x] Использовать существующий Watch; не создавать отдельный watcher, команду сборки или второй процесс разработки.

**Тестирование:**

- [x] Добавлены unit-тесты разрешения путей и конфигурации источников.
- [x] Добавлены Watch-тесты на добавление, изменение, переименование и удаление файлов.
- [x] Добавлены тесты нескольких библиотек и нескольких пакетов.
- [x] Добавлен integration-сценарий Watch → inventory registry, подтверждающий отсутствие build и BrowserSync reload для library-only изменений.
- [x] Добавлены тесты отсутствующего каталога, отсутствующего descriptor и некорректной конфигурации.
- [x] Выполнена регрессионная проверка стандартных Watch-групп и сборки проектов без библиотек в составе полного `npm test`; все 374 теста прошли.
- [x] Выполнена проверка синтаксиса `npm run check`; ошибок нет.

**Результат / критерии выхода:**

- [x] Temforge обнаруживает изменения библиотек в существующей среде разработки; библиотечные файлы не включаются в обычный build output темы.
- [x] Обычные проекты без библиотек продолжают работать.
- [x] Отдельной среды разработки для библиотеки не появилось.
- [x] Полный тестовый набор и проверка синтаксиса завершились успешно.

**Этап 4 завершён.**

### Этап 5. WordPress-плагин Theme Component Library: базовая инфраструктура и каталог

**Статус на 2026-12-31: В РАБОТЕ.** Реализован единый устанавливаемый плагин в `integrations/wordpress/theme-component-library/`. Внутри него сохранены три самостоятельные ответственности: Runtime Host (создание Core Runtime), Bridge (передача Catalog через WordPress API) и Catalog/Admin (read-only интерфейс). Установка и активация выполняются как для одного продукта; отдельных plugin entry points для Runtime Host и Bridge больше нет. Подробности: [Stage 5 — WordPress Plugin](../THEME%20COMPONENT%20LIBRARY/architecture/STAGE-5-WORDPRESS-PLUGIN.md).

**Runtime lifecycle:** единый плагин использует общий `CompositionRuntimeFactory`, регистрирует Catalog через `ComponentLibraryCatalogRuntimeRegistrar` и dispatch-ит `theme_core/composition_runtime_ready`. Внутренний Bridge публикует Catalog через `theme_core/component_library_catalog`. Build entry point `core/Bootstrap/application.php` не подключается из WordPress request и build pipeline не запускается. Runtime создаётся только на странице Component Library в WordPress Admin для пользователя с capability `read`; `THEME_CORE_ROOT` задаётся в `wp-config.php`. Bridge не зависит от `adapter/templix-development-content-sync.php`.

**Реализовано:**

- [x] Создан исходный проект самостоятельного плагина в `integrations/wordpress/theme-component-library/`.
- [x] Определены plugin bootstrap, namespace, PSR-4-подобный autoloading и разделение Api / Catalog / Admin.
- [x] Реализована безопасная проверка наличия публичного `ComponentLibraryCatalog` interface.
- [x] Реализовано получение каталога через документированный WordPress filter `theme_core/component_library_catalog`; принимается только объект, реализующий Core interface.
- [x] При отсутствии Core API или provider каталог отключается с административным notice; frontend не затрагивается.
- [x] Зарегистрирован раздел WordPress Admin с capability `read` согласно read-only характеру каталога.
- [x] Реализованы навигация по библиотекам и категориям, список блоков, карточки блоков и поиск по названию/описанию.
- [x] Отображаются статусы библиотек, блоков и заданные в контракте статусы вариантов.
- [x] Реализована фильтрация: по умолчанию `ready`; отдельно доступны `experimental`, `in_progress`, `deprecated`; режим `all` показывает все статусы, кроме `deprecated`.
- [x] Категории остаются видимыми при нулевом количестве блоков, подходящих под текущие фильтры.
- [x] Реализовано составное отображение идентичности `package-id/library-id`; логика не зависит от конкретного пакета.
- [x] Плагин не читает package filesystem, не изменяет сайт, не регистрирует REST endpoints и не выполняет операций записи.
- [x] Добавлены установка, описание API seam и команда запуска тестов в README плагина.

**Тестирование:**

- [x] Добавлен отдельный PHPUnit bootstrap и конфигурация WordPress Plugin suite.
- [x] Добавлены тесты отсутствующего catalog provider и проверки типа Core API.
- [x] Добавлены тесты преобразования каталога, package identity и группировки вариантов.
- [x] Добавлен WordPress integration test escaping недоверенных descriptor values.
- [x] Зафиксировано, что nonce не применяется к read-only GET-навигации и фильтрам: в плагине нет state-changing действий или endpoints. Любые будущие операции записи обязаны иметь отдельную capability, nonce, validation и escaping.
- [x] До объединения выполнен исходный Catalog suite: 8 tests, 20 assertions, PASS (результат локального запуска пользователя 2026-12-31).
- [x] Реализован внутренний Bridge компонент единого плагина: принимает `CompositionRuntimeInterface` через `theme_core/composition_runtime_ready`, получает Catalog из service composer и публикует через `theme_core/component_library_catalog` без повторного Core bootstrap.
- [x] Реализован внутренний Runtime Host компонент единого плагина, общий `CompositionRuntimeFactory`, package loader factory и Catalog runtime registrar; host dispatch-ит `theme_core/composition_runtime_ready` после регистрации Catalog.
- [x] До объединения выполнен исходный Bridge suite: 5 tests, 11 assertions, PASS (результат локального запуска пользователя 2026-12-31).
- [ ] Выполнить единый WordPress suite после консолидации тестов и подтвердить live runtime hand-off в WordPress.
- [ ] Подтвердить работу UI на нескольких реально зарегистрированных библиотеках и пакетах.
- [ ] Подтвердить отсутствие влияния на frontend при деактивации/отсутствии плагина на реальном WordPress site.

**Результат / критерии выхода:**

- [x] Исходный проект плагина существует и имеет самостоятельный bootstrap.
- [ ] Единый плагин устанавливается и активируется в WordPress; фактическая установка/активация ещё не проверена.
- [ ] Каталог подтверждённо работает с живым API Theme Core v2 в WordPress; все внутренние компоненты реализованы, но live-проверка на Lusoria WordPress site ещё не выполнена.
- [x] При отсутствии Core API/provider функциональность каталога безопасно отключается без выполнения действий на frontend.
- [x] Доступ к каталогу защищён WordPress capability; входные параметры sanitise-ятся, вывод escaping-ится.
- [x] Каталог read-only; nonce не требуется до появления state-changing операций.
- [x] Исходные дообъединительные Catalog и Bridge suites проходили отдельно; consolidated suite после переноса требует повторного запуска.
- [ ] Единый WordPress suite выполнен и результат задокументирован.

**Этап 5 не завершён.** До закрытия оставшихся пунктов нельзя переходить к его приёмке.

### Этап 6. Preview компонентов

**Статус на 2026-12-31: архитектура MVP СОГЛАСОВАНА; реализация начата и продолжается.** Нормативные решения зафиксированы в [Stage 6 — Preview MVP: согласованная архитектура](../THEME%20COMPONENT%20LIBRARY/architecture/STAGE-6-PREVIEW-MVP-DECISIONS.md). Предварительное исследование существующих механизмов Core сохранено в [Stage 6 — Preview Architecture Investigation](../THEME%20COMPONENT%20LIBRARY/architecture/STAGE-6-PREVIEW-ARCHITECTURE.md); противоречащие ему ранние предложения считаются superseded.

**Цель:** реализовать Preview реальных Block implementations в настоящем WordPress Runtime без использования Artifact Generation и без изменения production-состояния сайта.

**Согласованные архитектурные решения:**

- Core предоставляет отдельный публичный Preview Service в существующей Runtime-инфраструктуре; `CompositionRuntimeInterface` не расширяется. Публичный сервис предоставляет одну законченную операцию Preview одного Block.
- Block идентифицируется комбинацией `package_id`, `library_id`, `block_id`; файловые пути в идентификатор не входят.
- Core отвечает за структурное разрешение и ресурсы Component Library; WordPress Plugin предоставляет WordPress Runtime и Preview Execution Adapter.
- MVP поддерживает Classic и Block через отдельные Preview Renderers. Classic PHP исполняется Plugin в WordPress Runtime с output buffering; файл и путь определяет Core. Block Markup обрабатывается через WordPress `do_blocks()`.
- Preview повторно использует существующие механизмы разрешения структурных зависимостей и построения Theme IR там, где применима их семантика, но не использует Artifact Generation. Preview выбранного Block включает его внутренние зависимости и дочерние Nodes, но не внешнюю родительскую Composition и соседние Blocks.
- Block может использовать ресурсы внутри своей Component Library. Обязательны containment и symlink checks; доступ к произвольным файлам пакета или файловой системы запрещён.
- CSS/JS подключаются штатными WordPress enqueue-механизмами; изображения, шрифты и другие ресурсы предоставляются по контролируемым URL. Загружаются глобальные ресурсы темы и ресурсы выбранного Block, но не вся тема.
- Отдельный Demo Data, DemoContentLoader и искусственный Content Context не используются. Preview работает только с реальными Site Data WordPress. Если обязательных данных недостаточно, Block явно сообщает об этом через PreviewDataGuard; искусственный контент и fallback-подмены не допускаются.
- Plugin предоставляет один read-only WordPress REST endpoint с HTML-ответом. Каждый Block загружается отдельным запросом в собственном same-origin iframe. Endpoint доступен авторизованным пользователям с соответствующими правами.
- iframe изолирует DOM/CSS визуально, но не является полной security-границей. Код библиотек считается доверенным. Применяются CSP, sandbox-ограничения, контроль ресурсов и проверка origin/source для `postMessage()`. Отдельный origin не входит в MVP.
- Ошибки Preview обрабатываются независимо: сбой одного Block не останавливает остальные; соответствующий iframe показывает безопасное сообщение, Plugin сохраняет технические сведения.
- Blocks отображаются последовательно один под другим и занимают всю доступную ширину. Высота iframe подстраивается под содержимое с согласованными минимальным и максимальным пределами; при превышении максимума используется внутренняя прокрутка. Числовые пределы определяются при реализации.
- Используется Lazy Loading (`loading="lazy"`). Preview обновляется при перезагрузке страницы каталога.
- Preview доступен для всех статусов: `Experimental`, `In progress`, `Ready`, `Deprecated`.

**Не входит в MVP:** Variant switching/comparison, Demo Data и DemoContentLoader, Demo Scenarios, автоматическая синхронизация Preview, отдельный origin и полноценная security-изоляция исполнения. Явное сообщение об отсутствии обязательных Site Data входит в MVP.

**Реализация — текущий статус:**

- [x] Добавлены отдельный Core Preview API, request/result/context DTO и Runtime registration.
- [x] Регистрация Component Library сохраняет проверенный library root.
- [x] Добавлен Core resolver ресурсов с containment и symlink checks.
- [x] Добавлено разрешение Node/Composition Resource из конфигурационного пакета.
- [x] Добавлен WordPress Preview Execution Adapter с отдельными Classic и Block Renderers.
- [x] Добавлен read-only REST HTML endpoint с capability check.
- [x] Добавлены отдельные lazy iframe и базовая автоматическая высота.
- [x] Добавлен явный PreviewDataGuard для обязательных Site Data; искусственные данные не генерируются.
- [x] Реализовать разрешение Node/Composition через Theme IR TemplateTree, дочерние Nodes/Compositions, Slots и Node Function Resources; требуется проверка на реальных пакетах.
- [x] Реализовать Component Library и Theme Resource REST endpoints, enqueue CSS/JS, выдачу изображений/SVG/шрифтов и переписывание относительных CSS/HTML asset URLs.
- [ ] Завершить поддержку `srcset`, inline CSS URLs и глобальных ресурсов, не привязанных к Theme IR Component Resource.
- [ ] Завершить security hardening CSP/sandbox и проверку postMessage.
- [ ] Добавить полный набор Core/Plugin/security/E2E тестов и пройти локальную проверку.
- [ ] Подтвердить работу на реальном WordPress Runtime и реальном конфигурационном пакете.

Реализация и документация обновляются совместно. Локальные PHP/WordPress тесты запускает пользователь; результаты будут использоваться для исправлений и завершения этапа.

**Тестирование при реализации:**

- Core unit/integration-тесты публичного Preview API, идентичности Block, structural resolution и Theme IR semantics;
- тесты Classic и Block execution paths;
- тесты containment/symlink protection и контролируемой доставки CSS, JavaScript, изображений, SVG и шрифтов;
- WordPress Plugin tests для REST authorization, request validation, enqueue isolation, CSP и iframe messaging;
- проверки независимой обработки ошибок;
- проверки read-only поведения и отсутствия production mutations;
- WordPress E2E-тесты нескольких Blocks, всех статусов, широких Blocks, Lazy Loading и автоматической высоты.

**Результат / критерии выхода:**

- каждый поддерживаемый Block всех четырёх статусов отображается с настоящей реализацией и ресурсами;
- Classic и Block исполняются через соответствующие механизмы в WordPress Runtime;
- Preview не использует Demo Data и не требует отдельного Content Context;
- отдельные iframe не влияют друг на друга и на административный интерфейс;
- широкие Blocks используют доступную ширину; высота ограничена согласованным диапазоном;
- ошибки одного Preview не останавливают остальные;
- Preview не изменяет production-содержимое или состояние сайта;
- обязательные Core, Plugin, security и WordPress E2E тесты проходят.

**Этап 6 не считается реализованным до выполнения критериев выхода.**

### Этап 7. Эталонный пакет и сквозная интеграция

**Цель:** проверить универсальность решения на реальном конфигурационном пакете и на нескольких источниках.

Работы:

- создать тестовый конфигурационный пакет/фикстуру с несколькими библиотеками, категориями, блоками и вариантами;
- добавить варианты с разными статусами;
- использовать существующие Nodes, Compositions и Resources, не создавая параллельные demo-реализации;
- подготовить WordPress-среду с реальными настройками и данными, необходимыми самим Blocks для штатного исполнения; отдельный Content Context между Plugin и Core не используется;
- проверить пакет с несколькими библиотеками и сценарий нескольких пакетов;
- проверить интеграцию с реальным пакетом Lusoria как потребителем контракта, не вводя зависимость Core или плагина от Lusoria;
- проверить полный цикл от объявления в `package.php` до каталога и Preview в WordPress Admin;
- проверить, что изменение файлов приводит к ожидаемой реакции Temforge.

**Тестирование:**

- integration-тесты полного цикла package declaration → discovery → registry → API;
- E2E-тесты package declaration → WordPress Admin → category → block → variant → Preview;
- E2E-тесты нескольких библиотек и нескольких пакетов;
- E2E-проверка Watch/build после изменения реализации;
- тесты отсутствующего плагина и отсутствующих библиотек;
- проверка отсутствия регрессий в текущих сценариях Theme Core v2, WordPress Adapter и Temforge.

**Результат / критерий выхода:**

- существует воспроизводимый эталонный пакет;
- сквозной сценарий проходит на фикстурах и проверен на реальном пакете;
- подтверждена независимость решения от конкретного пакета.

### Этап 8. Приёмка, стабилизация и документация

**Цель:** подтвердить готовность функциональности и зафиксировать поддерживаемые правила эксплуатации.

Работы:

- выполнить полный набор тестов и статического анализа;
- устранить найденные дефекты и повторить регрессионные проверки;
- проверить установку/активацию/деактивацию плагина на чистой WordPress-среде;
- проверить сценарий обновления и несовместимой версии контракта;
- документировать контракт, API, структуру пакета, статусы, диагностику, установку плагина и сценарии Preview;
- зафиксировать ограничения и известные проблемы;
- обновить документацию Temforge по поддержке каталогов библиотек;
- обновить документацию конфигурационного пакета по объявлению и описанию библиотек;
- обновить архитектурные индексы Theme Core v2.

**Тестирование и приёмка:**

- полный isolated suite Theme Core v2;
- полный integration suite Theme Core v2 с фикстурами и настроенными реальными пакетами;
- WordPress Adapter integration suite;
- WordPress Plugin integration/E2E suite;
- Temforge unit/integration/Watch suite;
- PHPStan и применимые quality gates;
- ручная проверка UI каталога, Preview и сравнения;
- проверка production-isolation;
- проверка работы темы при отключённом плагине.

**Результат / критерий выхода:**

- все обязательные тестовые наборы проходят;
- критические сценарии приёмки выполнены;
- документация соответствует фактической реализации;
- нет необоснованных зависимостей плагина от конкретного пакета;
- подтверждено, что отсутствие плагина не влияет на сайт.

## 5. Сквозная стратегия тестирования

Тестовое покрытие строится параллельно с реализацией. Для каждой новой единицы поведения сначала определяется ожидаемый контракт и негативные сценарии, затем добавляются тесты вместе с реализацией.

| Уровень | Что проверяется | Где выполняется |
|---|---|---|
| Unit | Value Objects, schema validators, IDs, status rules, registry, conflict handling, path validation | Theme Core v2 PHPUnit |
| Core Integration | Package loading, discovery, registration, API, Nodes/Compositions/Resources | Theme Core v2 Integration |
| Core Regression | Текущая загрузка пакетов, сборка, ресурсы, композиции, существующая ThemeComponents-подсистема | Isolated и Integration suites |
| WordPress Plugin Unit | Сервисы плагина, форматирование данных, фильтрация и обработка ошибок | Plugin test suite |
| WordPress Integration | Bootstrap, Admin menu, capabilities, nonce, API integration, отсутствие Core/API | WordPress test suite |
| Preview Integration | Реальный рендеринг Classic/Block, структурные зависимости, ресурсные ссылки и обработка технических ошибок | Core + WordPress integration |
| Preview Isolation | Отсутствие мутаций production-страниц, метаданных и состояния | Integration/E2E |
| Temforge | Path resolution, Watch events, registry updates, rebuild workflow | Temforge test suite |
| End-to-End | От объявления пакета до каталога, Preview и реакции на изменение файлов | Сквозной набор |
| Manual QA | UX каталога, сравнение, адаптивность Preview, установка и отключение плагина | Контрольная WordPress-среда |

### Обязательные негативные и граничные сценарии

- библиотека не объявлена или объявлена некорректно;
- неизвестная версия контракта;
- пустые и повторяющиеся ID;
- конфликт ID между библиотеками и пакетами;
- отсутствующие или недопустимые файлы описаний;
- ссылки на несуществующие Nodes, Compositions или Resources;
- несколько библиотек в одном пакете и несколько пакетов;
- каждый из четырёх статусов на уровне блока и варианта;
- отсутствие Theme Core API, отсутствие плагина, пустой каталог;
- пользователь без необходимых прав;
- некорректные запросы к административному API;
- отсутствующие ресурсы и технические ошибки рендеринга; отсутствие обязательных Site Data должно приводить к явному Preview сообщению без искусственных данных и fallback-подмен;
- попытка Preview повлиять на production;
- изменение/удаление файлов библиотеки при активном Temforge Watch;
- обычный проект без библиотек.

### Правила качества

- Тесты не должны зависеть от состояния внешнего рабочего пакета в isolated-режиме.
- Integration-тесты должны явно различать фикстуры и реальные пакеты по действующим правилам тестовой конфигурации Theme Core v2.
- WordPress-тесты должны использовать отдельную disposable test database.
- Нельзя считать успешный Core suite заменой WordPress Plugin или Temforge suite.
- Для каждого исправленного дефекта добавляется регрессионный тест.
- Тестовые фикстуры должны проверять не только успешные сценарии, но и ошибки контракта и границ доверия.

## 6. Ключевые зависимости и порядок работ

1. Этап 0 предшествует реализации контракта и Preview: открытые решения должны быть закрыты до закрепления API.
2. Этап 1 — структурная подготовка WordPress Integration Layer; его можно выполнять независимо от контракта, но до создания плагина.
3. Этапы 2 и 3 образуют основу Core; их нельзя обходить прямым чтением package-файлов из плагина.
4. Этап 4 зависит от утверждённого способа определения библиотечных путей, но не должен менять границы ответственности Temforge.
5. Этап 5 зависит от стабильного публичного API Core.
6. Этап 6 зависит от согласованного Preview-контракта и доступа к штатному рендерингу.
7. Этап 7 проверяет совместную работу всех подсистем.
8. Этап 8 начинается после прохождения сквозных сценариев, но документация и тесты обновляются на всех этапах.

## 7. Контрольные точки приёмки

Функциональность не считается завершённой, пока не выполнены все условия:

- [ ] ADR-002 и последующие технические решения согласованы и не противоречат друг другу.
- [ ] Контракт библиотек версионируется и валидируется.
- [ ] Theme Core v2 обнаруживает библиотеки нескольких пакетов и предоставляет их через API.
- [ ] Конфликты идентификаторов обрабатываются детерминированно и диагностируются.
- [ ] Плагин не читает внутренние файлы пакетов напрямую.
- [ ] Плагин является необязательным и не влияет на работу сайта при отсутствии.
- [ ] Каталог отображает библиотеки, категории, блоки, варианты и статусы.
- [ ] Preview использует существующие реализации и реальные ресурсы Component Library в WordPress Runtime; отдельный Content Context и Demo Data не используются.
- [ ] Blocks всех статусов одновременно отображаются в отдельных iframe без создания дублирующих реализаций.
- [ ] Preview не меняет production-страницы и их состояние.
- [ ] Temforge использует существующий Watch/build workflow для библиотек.
- [ ] Проекты без библиотек продолжают работать.
- [ ] Unit, integration, WordPress, Temforge и E2E тестовые наборы проходят.
- [ ] Документация отражает фактические контракты, API и эксплуатационные ограничения.

## 8. Документы, которые должны появиться или обновляться

В каталоге `_info/THEME COMPONENT LIBRARY/`:

- архитектурный индекс;
- ADR-002 (уже принят; менять только при пересмотре решения);
- техническая спецификация контракта библиотек;
- спецификация package declaration и descriptors;
- спецификация API Theme Core v2;
- архитектура Preview и требования изоляции;
- описание WordPress Plugin и его административных сценариев;
- правила интеграции Temforge;
- руководство автора конфигурационного пакета;
- тестовая стратегия и матрица приёмки;
- журнал дополнительных архитектурных решений.

В каталоге `_info/ROAD MAPS/`:

- настоящий план реализации;
- при необходимости — отдельные планы этапов, если их объём потребует самостоятельного управления.

Документы должны различать принятые решения, технические предложения, открытые вопросы и фактически реализованное поведение.

## 9. Что не входит в текущий план без отдельного решения

- автоматическая установка плагина вместе с темой;
- отдельный процесс сборки/упаковки плагина;
- создание в плагине редактора или средств разработки блоков;
- замена Temforge новым Watch/build механизмом;
- изменение production-страниц из Preview;
- специальные ветви логики под Lusoria;
- произвольное управление содержимым сайта из каталога;
- расширение набора статусов или изменение их смысла без пересмотра контракта.

## 10. Управление выполнением

Работы выполняются по этапам. Перед переходом к следующему этапу:

1. закрываются критерии выхода текущего этапа;
2. проходят предусмотренные для этапа тесты;
3. обновляется документация;
4. фиксируются фактические изменения и оставшиеся риски;
5. проверяется отсутствие регрессий в затронутых подсистемах.

Переход к следующему этапу не должен основываться только на том, что код написан: обязательны тесты и проверяемые критерии приёмки.


## Изолированная Theme Configuration Package fixture

**Решение от 2026-12-30.** Рабочий пакет `config/themes/tc2-test` больше не используется как fixture по умолчанию в Isolated-режиме. Он остаётся полноценным Classic Basic starter-пакетом: его CSS и JavaScript Assets генерируются Temforge и не хранятся в Git.

Для Isolated-режима выделен отдельный минимальный пакет `tests/Fixtures/config/themes/tc2-test-fixture`. Корень fixture-пакетов Theme Core задаётся в `ConfigurationPackageSources::FIXTURES`; идентификатор fixture-пакета сохраняет `tc2-test`. Fixture содержит минимальные домены Nodes и Compositions, необходимые полному lifecycle-тесту, но не содержит file-backed resources, Assets и ссылок на генерируемые Temforge CSS/JS файлы, поэтому запуск Isolated suite не зависит от предварительного запуска Temforge и не выдаёт предупреждений из-за отсутствующих CSS/JS Assets.

Integration-режим не изменён: каждый из трёх источников (theme, content, provisioning) независимо использует явно заданный путь или соответствующую fixture при отсутствии override. Isolated-режим по-прежнему игнорирует внешние overrides.

Проверка: `ConfigurationPackageSourcesTest` фиксирует новый корень и package ID для Isolated-режима, а также прежнее поведение Integration matrix. После применения изменений необходимо выполнить `composer test:isolated` и `composer test:integration`; результаты локального запуска должны быть зафиксированы отдельно.


## Архитектурная основа MVP: самостоятельные Blocks и ручной перенос (2027-01-02)

План выполняется с учётом принятой целевой модели: Component Libraries содержат общий набор доступных Blocks; конкретный Theme Config Package содержит только Blocks, выбранные для данной темы. Block является самостоятельной переносимой единицей (реализация + структурное описание + необходимые зависимости). Подключение библиотеки не означает включение всех её Blocks в сборку.

В MVP перенос Block из библиотеки в Theme Config Package и обратный перенос изменений выполняются автором темы вручную. Core, Plugin и Temforge не автоматизируют копирование, синхронизацию, обновление или публикацию Blocks. Автоматизированный выбор и перенос относятся к будущим версиям, но текущая модель должна допускать их без фундаментальной переработки Block.

Это уточнение supersedes положения настоящего плана и связанных документов, где использование Block описано как копирование только файлов реализации с отдельным ручным созданием/адаптацией Node или Composition. Contract 2.0 остаётся текущим реализованным контрактом регистрации/каталога, но до завершения MVP требуется отдельное уточнение portable Block contract. Поэтому задачи по контракту и Preview должны учитывать переносимую структуру и зависимости Block, а не только библиотечные Resource paths.

Нормативная модель и границы MVP: [Block Model and Manual Transfer — MVP](../THEME%20COMPONENT%20LIBRARY/architecture/BLOCK-MODEL-AND-MANUAL-TRANSFER-MVP.md).
