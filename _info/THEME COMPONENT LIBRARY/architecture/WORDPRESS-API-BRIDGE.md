# WordPress Component Library integration contract

## Назначение

Документ описывает внутренний контракт трёх компонентов, поставляемых одним WordPress-плагином integrations/wordpress/theme-component-library/:

- Runtime Host создаёт и владеет Composition Runtime на нужном WordPress admin request.
- Bridge получает уже созданный Runtime и публикует Catalog.
- Catalog/Admin потребляет публичный Core API и отображает read-only интерфейс.

Разделение ответственности сохраняется внутри единого продукта. Отдельные WordPress plugin entry points и отдельная установка Runtime Host/Bridge не используются.

## Runtime hand-off: WordPress action

- Action: theme_core/composition_runtime_ready
- Argument: экземпляр Rombt\ThemeCore\Composition\Contracts\CompositionRuntimeInterface.
- Dispatch выполняется после сборки Composition Runtime и регистрации ComponentLibraryCatalog в service composer.
- Владелец dispatch: внутренний Runtime Host компонент единого плагина.

Внутренний Bridge подписывается на action, проверяет тип Runtime и извлекает Catalog через service composer. Bridge не создаёт Runtime и не вызывает Core bootstrap.

## WordPress filter contract

- Filter: theme_core/component_library_catalog
- Input: null или значение от предыдущих callbacks.
- Output: экземпляр Rombt\ThemeCore\ComponentLibrary\ComponentLibraryCatalog; если Catalog недоступен, входное значение не подменяется.
- Catalog contract: read-only all(), find($packageId, $libraryId), diagnostics().
- Identity: Package ID + Library ID; одинаковый Library ID в разных пакетах не является конфликтом.
- Bridge не перезаписывает уже переданный валидный Catalog.

## Runtime lifecycle

core/Bootstrap/application.php остаётся build-oriented entry point и не подключается из WordPress request. Создание Application, Kernel и Composition Runtime выполняется общим CompositionRuntimeFactory, который используется как build entry point, так и внутренним Runtime Host.

Runtime Host:
1. загружает Composer autoloader из THEME_CORE_ROOT;
2. создаёт Composition Runtime через CompositionRuntimeFactory, не выполняя build pipeline;
3. загружает конфигурационные пакеты через ThemeConfigurationPackageLoaderFactory;
4. регистрирует ComponentLibraryCatalog через ComponentLibraryCatalogRuntimeRegistrar;
5. dispatch-ит theme_core/composition_runtime_ready с тем же Runtime.

Запуск ограничен страницей Component Library в WordPress Admin для пользователя с capability read. На других Admin страницах и frontend Runtime не создаётся. THEME_CORE_ROOT задаётся в wp-config.php.

## Разделение интеграций

Bridge не использует REST API, синхронизацию страниц/медиа или внутренние классы Templix Adapter. Он не читает package.php, descriptors или package paths. Плагин Catalog также не загружает конфигурационные пакеты самостоятельно: он получает типизированный Catalog через публичный API.

## Совместимость и отказоустойчивость

При недоступном Core interface, невалидном Runtime, отсутствующем service или невалидном Catalog данные не публикуются. Административный интерфейс показывает non-fatal notice; обычная работа сайта и frontend остаются незатронутыми.

## Текущий статус

Runtime Host, Bridge и Catalog/Admin поставляются одним плагином с раздельными внутренними компонентами. Публичные action/filter contracts сохранены. Live установка и E2E-проверка на WordPress-среде Lusoria остаются условиями приёмки Stage 5.
