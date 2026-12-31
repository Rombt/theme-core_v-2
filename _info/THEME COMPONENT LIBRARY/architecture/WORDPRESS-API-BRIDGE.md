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

## Lifecycle и ограничение текущего host

Текущий `core/Bootstrap/application.php` — build-oriented entry point: он создаёт Application, Kernel, Composition Runtime и выполняет build workflow. Это не WordPress host bootstrap, и его нельзя подключать в WordPress request ради каталога.

Поэтому Bridge реализует WordPress-side hand-off и filter publication, но сам по себе не может получить runtime, который создаётся в другом процессе/entry point. Владелец WordPress runtime должен dispatch-ить `theme_core/composition_runtime_ready` после создания runtime. В текущем репозитории такой WordPress runtime owner/publisher пока не найден и не подключён. До этого live API integration остаётся незавершённой.

## Проверка совместимости

Плагин Theme Component Library проверяет:
1. загружен ли Core interface через Composer autoloader;
2. возвращает ли filter объект, реализующий этот interface.

Невалидный ответ рассматривается как недоступный API. Плагин показывает non-fatal Admin notice и не пытается исправлять конфигурацию или загружать пакеты.

## Разделение интеграций

`component-library-bridge` и `adapter/templix-development-content-sync.php` — независимые WordPress integrations с разными задачами. Bridge не использует REST API, синхронизацию страниц/медиа или внутренние классы Templix Adapter. Изменения в одной интеграции не должны требовать загрузки другой.

## Текущий статус

Реализованы Bridge plugin, runtime-ready action listener, извлечение живого Catalog из переданного Composition Runtime, публикация через существующий filter и тесты контракта. Не реализован и не подключён host-side publisher, который передаёт runtime через action в реальном WordPress lifecycle. Поэтому автоматическая live-связь Core runtime с WordPress пока не подтверждена.
