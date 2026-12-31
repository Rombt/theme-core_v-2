# Theme Component Library — реализация этапа 3

- **Статус:** Этап 3 выполнен. Объявление, обнаружение, валидация, runtime-регистрация, агрегация и диагностика Component Libraries реализованы и покрыты тестами. Проверки реальных пакетов и полного build pipeline отложены до полной реализации функциональности Component Library.
- **Дата:** 2026-12-31
- **Ветка:** `architecture/theme-component-library`
- **Этап:** Объявление, обнаружение и регистрация библиотек в Theme Core v2.

## Реализованная основа

> **Архитектурная граница (2026-12-30):** `theme.resource_package` является единственным источником ресурсов обычной сборки темы. `Block.resources` проверяются относительно каталога, содержащего `library.php`, и не передаются в build pipeline. См. [принятое решение о границах ресурсов](decisions/COMPONENT-LIBRARY-DECISIONS.md#16-разделение-ресурсов-component-library-и-ресурсов-сборки-темы-2026-12-30).

### Объявление и загрузка

`PackageLoader` интегрирован с `ComponentLibraryLoader`. После загрузки доменов Core читает корневой ключ `component_libraries` из конфигурации пакета. Отсутствующий ключ трактуется как пустой список, поэтому существующие пакеты без библиотек сохраняют прежнее поведение.

Каждая декларация содержит `id` и `path`. Descriptor загружается только по явно объявленному пути. Проверяются формат ID, неизвестные поля, дубли деклараций, относительность пути, traversal, существование файла и containment после `realpath()`. ID декларации должен совпадать с ID внутри `library.php`.

### Валидация реализаций

**Временное demo-only поведение (2026-12-30).** В связи с переходным режимом, в котором Block используется только для каталога/демонстрации и не участвует в обычной сборке темы, ссылки `node` и `composition` в Block descriptor временно необязательны. Если ссылка присутствует, её существование проверяется относительно загруженных доменов; отсутствие обеих ссылок не является диагностикой. Причина, границы и условие пересмотра зафиксированы в [решении 17](decisions/COMPONENT-LIBRARY-DECISIONS.md#17-временная-необязательность-node-и-composition-references-для-demo-only-block-2026-12-30).

При регистрации проверяются:
- указанные Node references относительно загруженной Nodes configuration;
- указанные Composition references относительно загруженной Compositions configuration;
- `Block.resources` относительно корня соответствующей Component Library (каталога с `library.php`), с проверкой существования и containment после `realpath()`;
- физическую иерархию `Library → Category → Block`: для каждой Category требуется `<library-root>/<category-id>/`, для каждого Block — `<library-root>/<category-id>/<block-id>/`; `realpath()` containment запрещает выход Category за библиотеку и Block за свою Category;
- Resource IDs Node definitions отдельно относительно `theme.resource_package/components/`.

Эти проверки используют разные корни. Ресурсы Block не объединяются с ресурсами Node и не регистрируются как ресурсы сборки темы.

Demo data contract не реализуется: он остаётся отложенным решением.

### Registry и Catalog

Добавлены:
- `ComponentLibraryRegistration` — связь Package ID с типизированным descriptor;
- `ComponentLibraryDiagnostic` — диагностическая запись об отклонённой декларации;
- `ComponentLibraryRegistry` — внутреннее неизменяемое хранилище регистраций;
- `ComponentLibraryCatalog` — публичный read-only интерфейс;
- `ComponentLibraryCatalogFactory` — объединение каталогов нескольких загруженных пакетов.

Составная идентичность регистрации: `{packageId}/{libraryId}`. Одинаковый Library ID в разных пакетах разрешён. Повторная составная идентичность отклоняется для всех конфликтующих регистраций. Дублирующиеся Library ID в одном пакете также отклоняются все, а не разрешаются по принципу first/last write wins.

Ошибки отдельной декларации сохраняются в diagnostics и не препятствуют регистрации остальных корректных библиотек. Некорректная форма самого корневого `component_libraries` является ошибкой конфигурации пакета.

### Package ID

`ThemePackageRegistryBuilder` больше не перезаписывает регистрацию при повторном глобальном Package ID: он выбрасывает диагностируемое исключение.

## Публичный доступ

Загруженный `ThemeConfigurationPackage` предоставляет:
- `componentLibraries(): ComponentLibraryCatalog`;
- `componentLibraryDiagnostics(): list<ComponentLibraryDiagnostic>`.

Catalog предоставляет только чтение типизированных регистраций и диагностики. Абсолютные пути descriptor-файлов в публичные модели не включаются. WordPress зависимости отсутствуют.

## Unit- и интеграционные тесты

- загрузка деклараций и пустого списка;
- регистрация готового экземпляра в Composition service container и отклонение повторной регистрации (`ServiceComposerRegistrationTest`);
- дубли деклараций;
- traversal в descriptor path;
- несовпадение ID декларации и descriptor;
- продолжение загрузки корректной библиотеки при ошибке другой;
- library-local Resource references: успешное разрешение, отсутствующий файл, небезопасный ID и symlink escape;
- независимость Block.resources от содержимого `theme.resource_package`;
- сохранение разрешения Node resources через `theme.resource_package`;
- одинаковый Library ID в разных пакетах;
- конфликт одинаковой составной идентичности;
- отклонение повторного глобального Package ID.

Добавлен `tests/Integration/ComponentLibrary/ComponentLibraryPackageLoadingTest.php`. Тесты используют настоящий `PackageLoader` и временные package roots. Покрыты: пакет без библиотек; одна и несколько библиотек; агрегация одинаковых Library ID из разных пакетов; отклонение обеих деклараций с повторным ID в одном пакете; продолжение загрузки после повреждённого descriptor; ссылки на отсутствующие Node, Composition и Resource по прежнему глобальному resource package layout; symlink escape отдельно для descriptor и Component Resource; физическую структуру Library → Category → Block, отсутствие Category, неверное размещение Block и symlink escape из каталога Block. Проверки Resource должны быть перенесены на корень библиотеки. Для проверок выхода за границы используются directory links: обычные symlink на платформах, где они доступны, и Windows Directory Junction (`mklink /J`) как fallback без требования привилегии создания symbolic link. Descriptor test размещает файл внутри каталога, подключённого таким link, поэтому проверяется containment после `realpath()` именно пути descriptor. PHPUnit skip остаётся только если не удалось создать ни symlink, ни junction. При очистке временного окружения созданные links удаляются отдельно до рекурсивной очистки каталогов, чтобы не обходить внешние target-каталоги.

## Интеграция агрегированного Catalog в runtime

После загрузки выбранного Theme-пакета bootstrap-код загружает остальные регистрации из общего `ThemePackageRegistry` тем же экземпляром `PackageLoader`. Уже загруженный выбранный пакет повторно не загружается. Ошибка загрузки дополнительного пакета записывается как WARNING в общий `DiagnosticsService`; такой пакет пропускается, остальные продолжают участвовать в агрегации.

`ComponentLibraryCatalogFactory` объединяет библиотеки всех успешно загруженных Theme-пакетов. Диагностика библиотек передаётся в общий `DiagnosticsService` через `ComponentLibraryDiagnosticsReporter`. Каждая запись имеет уровень `WARNING`; `package_id` и `library_id` доступны как в `DiagnosticContext`, так и в metadata, а стабильный код ошибки передаётся в metadata как `code`. Если ID библиотеки определить невозможно, `library_id` остаётся `null`. Каждая запись преобразуется отдельно, поэтому несколько проблем не объединяются и не теряются.

Catalog регистрируется как готовый read-only объект через штатный Composition service container:

```php
$catalog = $compositionRuntime->services()->get(ComponentLibraryCatalog::class);
```

Для этого `ServiceComposerInterface` получил метод `registerInstance()`. Он регистрирует готовый экземпляр в runtime-контексте сервисов и отклоняет повторную регистрацию или конфликт с уже объявленным service identifier. Сам `ComponentLibraryCatalog` остаётся публичным read-only интерфейсом; потребителям не требуется читать файлы пакетов или знать их пути.

Application Context не изменялся: он финализируется раньше, чем доступны загруженные Theme-пакеты. Использование Composition service container сохраняет существующий порядок Bootstrap и не требует делать Application Context изменяемым.

## Интеграция диагностики

`ComponentLibraryDiagnostic` является доменной записью об одной проблеме регистрации. Reporter преобразует каждую такую запись в существующий формат `DiagnosticEntry` через `DiagnosticsService::create()`:

- уровень — `WARNING`, поскольку отклонение одной библиотеки не должно останавливать приложение;
- контекст — `stage=component_library_catalog`, `package_id`, `library_id`;
- metadata — `code`, `package_id`, `library_id`;
- `library_id` допускает `null`, если ошибка возникла до успешного разбора идентификатора.

Ошибки отдельных деклараций накапливаются `ComponentLibraryLoader` в `ComponentLibraryRegistry::diagnostics()`; регистрация продолжается для следующих деклараций. Некорректный корневой тип `component_libraries` остаётся ошибкой конфигурации пакета и не трактуется как ошибка одной библиотеки.

Добавлены unit-тесты reporter: отдельные записи для нескольких диагностик, уровень WARNING, полный контекст/metadata и отсутствие `library_id`.

## Ограничения и дальнейшая работа

### Границы ресурсов после исправления (2026-12-30)

`ComponentLibraryLoader` разрешает `Block.resources` относительно каталога, содержащего descriptor `library.php`. Проверяются безопасный относительный ID, существование файла/каталога и containment фактического пути после `realpath()`. Абсолютные пути, traversal и symlink escape за пределы библиотеки отклоняются.

`theme.resource_package` используется отдельно для ресурсов Node definitions, участвующих в обычной сборке. Эти идентификаторы продолжают разрешаться через `ResourcePackagePathResolver` и `ComponentResourcePathResolver` в `<resource_package>/components/`. Файлы Component Library не копируются, не регистрируются и не подключаются к Nodes/Compositions автоматически.

`ClassicTemplateNodeMaterializer` не изменялся: library-local Resource resolution в обычном build pipeline не требуется.



Для path-containment тестов используется общий `Tests\Support\Filesystem\FilesystemLink` (`tests/Support/Filesystem/FilesystemLink.php`). Он обслуживает Unit- и Integration-тесты. Helper сначала пытается создать native symlink. Для Windows directory links предусмотрен fallback на Directory Junction (`mklink /J`), для файловых ссылок — Windows `mklink` без `/J`. Успешное создание native symlink либо успешный exit code `mklink` вместе с существованием ссылки считается подтверждением создания. Helper не использует `realpath()` для проверки созданной ссылки: containment и запрет выхода за корень проверяются непосредственно в тестируемых resolver/validator классах, а платформенно-зависимая проверка `realpath()` не должна приводить к ложным skips. Ссылки регистрируются для очистки сразу после обнаружения, в том числе если последующая проверка не прошла. Directory links удаляются через `rmdir()`, file links — через `unlink()`; Media Resource test дополнительно удаляет возможную незарегистрированную ссылку перед удалением временных каталогов.

В `FullLifecycleTest` добавлена проверка успешного BuildResult. Изолированная fixture дополнена пустыми конфигурациями доменов, которые обязательны для зарегистрированных Theme IR resolvers (Design Systems, Assets, Integrations и Functions). Это устраняет ложноположительный E2E-тест, который ранее принимал объект BuildResult даже при статусе `failed` и выводил `Theme component "design-systems" not found`.

## Результаты локальной проверки (2026-12-31)

Окружение: PHP 8.5.6, PHPUnit 12.5.50.

| Набор | Тесты | Assertions | Результат |
|---|---:|---:|---|
| `composer test:isolated` | 394 | 1 136 | PASS |
| `composer test:integration` | 42 | 197 | PASS |
| **Итого** | **436** | **1 333** | **PASS** |

Оба набора завершились успешно; warnings, errors и critical diagnostics — 0. Integration suite включает проверки runtime lifecycle, Composition service container, агрегации библиотек, изоляции ошибок и физической структуры Library → Category → Block.

## Отложено до полной реализации функциональности Component Library

Следующие проверки намеренно перенесены на этап полной сквозной приёмки функциональности и не блокируют завершение этапа 3:
- подтверждение поведения на реальных конфигурационных пакетах;
- полноценная сборка Lusoria и итоговая проверка регрессий ThemeComponents, Nodes, Compositions и Resources;
- установление причины сообщения `design-systems not found` и определение его отношения к Component Library.

Сообщение `design-systems not found` ранее выявлялось в изолированном lifecycle-сценарии; fixture была исправлена добавлением пустой конфигурации соответствующего домена, а `FullLifecycleTest` дополнен проверкой успешного `BuildResult`. Это исправление не подменяет отложенное исследование происхождения сообщения в иных runtime/build-сценариях.

Публичный API не включает Preview. Temforge Watch/build и WordPress UI не входят в этап 3.
