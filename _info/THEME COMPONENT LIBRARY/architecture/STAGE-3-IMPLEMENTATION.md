# Theme Component Library — реализация этапа 3

- **Статус:** Реализация Catalog и интеграционные тесты PackageLoader добавлены; локальный запуск тестов ожидается.
- **Дата:** 2026-12-30
- **Ветка:** `architecture/theme-component-library`
- **Этап:** Объявление, обнаружение и регистрация библиотек в Theme Core v2.

## Реализованная основа

> **Архитектурная граница (2026-12-30):** целевое правило — проверять файловые ресурсы библиотеки внутри её собственного корня. Текущая реализация ComponentLibraryLoader пока этому правилу не соответствует: она использует `theme.resource_package/components/`. `theme.resource_package` относится только к обычной сборке темы; ресурсы Component Library не должны попадать в build pipeline. См. [принятое решение о границах ресурсов](decisions/COMPONENT-LIBRARY-DECISIONS.md#16-разделение-ресурсов-component-library-и-ресурсов-сборки-темы-2026-12-30).

### Объявление и загрузка

`PackageLoader` интегрирован с `ComponentLibraryLoader`. После загрузки доменов Core читает корневой ключ `component_libraries` из конфигурации пакета. Отсутствующий ключ трактуется как пустой список, поэтому существующие пакеты без библиотек сохраняют прежнее поведение.

Каждая декларация содержит `id` и `path`. Descriptor загружается только по явно объявленному пути. Проверяются формат ID, неизвестные поля, дубли деклараций, относительность пути, traversal, существование файла и containment после `realpath()`. ID декларации должен совпадать с ID внутри `library.php`.

### Валидация реализаций

При регистрации проверяются:
- Node references относительно загруженной Nodes configuration;
- Composition references относительно загруженной Compositions configuration;
- текущая реализация ошибочно проверяет Resource references относительно `theme.resource_package/components/`. Это не соответствует принятому назначению ресурсов библиотеки; исправление описано ниже и остаётся незавершённой работой.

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
- одинаковый Library ID в разных пакетах;
- конфликт одинаковой составной идентичности;
- отклонение повторного глобального Package ID.\n\nДобавлен `tests/Integration/ComponentLibrary/ComponentLibraryPackageLoadingTest.php`. Тесты используют настоящий `PackageLoader` и временные package roots. Покрыты: пакет без библиотек; одна и несколько библиотек; агрегация одинаковых Library ID из разных пакетов; отклонение обеих деклараций с повторным ID в одном пакете; продолжение загрузки после повреждённого descriptor; ссылки на отсутствующие Node, Composition и Resource по прежнему глобальному resource package layout; symlink escape отдельно для descriptor и Component Resource. Проверки Resource должны быть перенесены на корень библиотеки. Для symlink-сценариев предусмотрен PHPUnit skip, если создание symlink недоступно в окружении.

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

### Несоответствие проверки библиотечных ресурсов (2026-12-30)

Текущий `ComponentLibraryLoader` всё ещё ищет `Block.resources` внутри глобального `theme.resource_package/components/`. Это ошибочно: `Block.resources` должны разрешаться относительно корня Component Library — каталога, содержащего соответствующий `library.php`. Библиотечные ресурсы предназначены для каталога/демонстрации и изолированного Preview; они не являются входными ресурсами обычной сборки темы. `theme.resource_package` остаётся единственным источником ресурсов обычной сборки. Это уточнение относится только к `Block.resources`: Resource IDs, указанные внутри самих Node/Composition definitions, должны продолжать проверяться по существующему контракту resource package.

Следовательно, существующий integration test на отсутствующий Component Resource проверяет прежнее поведение и должен быть заменён/дополнен тестами library-local Resource validation, включая traversal и symlink escape за пределы корня библиотеки. Исправление не требует изменения `ClassicTemplateNodeMaterializer`: библиотечные ресурсы не должны проходить через обычный build materializer.


На момент фиксации этого документа тесты локально не запускались. Добавленный unit-тест Composition service container также ожидает локального запуска. Результаты PHPUnit, статический анализ и проверка сборки должны быть получены до завершения этапа.

Дополнительно необходимо проверить на реальных конфигурационных пакетах:
- фактические формы Nodes и Compositions и корректность ссылок;
- исправление проверки Resource references: разрешать их относительно корня Component Library и проверять containment/symlink escape относительно этого корня;
- локальную проверку runtime-регистрации Catalog и Composition service container;
- проверку агрегации на реальных пакетах и поведения при ошибке загрузки одного из дополнительных пакетов;
- регрессию полного build pipeline.

Публичный API не включает Preview. Temforge Watch/build и WordPress UI не входят в этап 3.
