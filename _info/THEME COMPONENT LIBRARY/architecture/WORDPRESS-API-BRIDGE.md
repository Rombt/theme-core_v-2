# WordPress host bridge — Component Library Catalog API

## Назначение

Этот документ фиксирует контракт между владельцем уже инициализированного Theme Core v2 runtime, отдельным WordPress Bridge и необязательным плагином Theme Component Library.

Плагин каталога является потребителем API. Bridge — отдельная WordPress-интеграция producer-side. Он не загружает `package.php`, не читает descriptors, не ищет package paths и не создаёт второй Core runtime. Bridge не связан с `integrations/wordpress/adapter/templix-development-content-sync.php`.

## Runtime hand-off: WordPress action

- **Action:** `theme_core/composition_runtime_ready`
- **Argument:** экземпляр `Rombt\\ThemeCore\\Composition\\Contracts\\CompositionRuntimeInterface`.
- **Когда dispatch:** после сборки Composition Runtime и регистрации `ComponentLibraryCatalog` в его service composer.
- **Владелец dispatch:** WordPress host integration, которая создаёт/владеет runtime. Bridge не создаёт runtime и не вызывает Core bootstrap.

Пример со стороны host runtime owner:

```php
do_action(
    'theme_core/composition_runtime_ready',
    $compositionRuntime,
);
```

Bridge подписывается на action, проверяет тип runtime, извлекает Catalog через:

```php
$compositionRuntime->services()->get(
    \\Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryCatalog::class,
);
```

Если Core interface, runtime или service недоступны либо service имеет неверный тип, Bridge безопасно не публикует Catalog.

## WordPress filter contract

- **Filter:** `theme_core/component_library_catalog`
- **Input:** `null` (или значение, переданное предыдущими callbacks).
- **Output:** экземпляр `Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryCatalog`; если Catalog недоступен, вернуть входное значение без изменений.
- **Catalog contract:** read-only `all()`, `find($packageId, $libraryId)`, `diagnostics()`.
- **Identity:** Package ID + Library ID; одинаковый Library ID в разных пакетах не является конфликтом.
- Bridge не перезаписывает уже переданный валидный Catalog.

## Lifecycle и WordPress runtime host

`core/Bootstrap/application.php` остаётся build-oriented entry point и не подключается из WordPress request. Создание Application, Kernel и Composition Runtime вынесено в общий `CompositionRuntimeFactory`, который используется и build entry point, и отдельным WordPress Runtime Host.

Runtime Host расположен в `integrations/wordpress/component-library-runtime-host/`. Он:

1. загружает Composer autoloader из Theme Core root;
2. создаёт Composition Runtime через `CompositionRuntimeFactory`, не выполняя build pipeline;
3. загружает конфигурационные пакеты через общий `ThemeConfigurationPackageLoaderFactory`;
4. регистрирует `ComponentLibraryCatalog` через `ComponentLibraryCatalogRuntimeRegistrar`;
5. dispatch-ит `theme_core/composition_runtime_ready` с тем же runtime.

Host запускается только на странице Component Library для аутентифицированных WordPress Admin users с capability `read`. Для определения Core root требуется константа `THEME_CORE_ROOT` в `wp-config.php`. Bridge остаётся отдельным publisher и не запускает Core bootstrap.

Код host integration реализован. Live-проверка установки и работы трёх плагинов в WordPress-среде Lusoria ещё не выполнена.

## Проверка совместимости

Плагин Theme Component Library проверяет:
1. загружен ли Core interface через Composer autoloader;
2. возвращает ли filter объект, реализующий этот interface.

Невалидный ответ рассматривается как недоступный API. Плагин показывает non-fatal Admin notice и не пытается исправлять конфигурацию или загружать пакеты.

## Разделение интеграций

`component-library-bridge` и `adapter/templix-development-content-sync.php` — независимые WordPress integrations с разными задачами. Bridge не использует REST API, синхронизацию страниц/медиа или внутренние классы Templix Adapter. Изменения в одной интеграции не должны требовать загрузки другой.

## Текущий статус

Реализованы общий Composition Runtime factory, общий package loader factory, Catalog runtime registrar, отдельный WordPress Runtime Host, Bridge listener и consumer plugin. Host dispatch-ит runtime-ready action после регистрации Catalog. Отдельные Plugin и Bridge suites прошли; Runtime Host suite и live-проверка на WordPress-сайте Lusoria остаются открытыми.
