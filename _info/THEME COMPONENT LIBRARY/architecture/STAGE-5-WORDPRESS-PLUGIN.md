# Theme Component Library — Stage 5: WordPress Plugin

- **Статус:** реализация базовой инфраструктуры и read-only каталога выполнена; этап не принят.
- **Дата фиксации:** 2026-12-31
- **Ветка:** `architecture/theme-component-library`
- **Потребительский плагин:** `integrations/wordpress/theme-component-library/`
- **Runtime host:** `integrations/wordpress/component-library-runtime-host/`
- **Producer-side Bridge:** `integrations/wordpress/component-library-bridge/`

## 1. Реализованная структура

Каталог потребительского плагина:

```text
integrations/wordpress/theme-component-library/
├── theme-component-library.php
├── README.md
├── phpunit.xml.dist
├── src/
│   ├── Plugin.php
│   ├── Api/
│   │   └── CoreCatalogProvider.php
│   ├── Catalog/
│   │   └── CatalogPresenter.php
│   └── Admin/
│       ├── AdminMenu.php
│       └── CatalogPage.php
└── tests/
    ├── bootstrap.php
    └── CatalogPluginTest.php
```

Plugin bootstrap проверяет наличие `ABSPATH`, регистрирует загрузчик классов и подключает административное меню. Плагин не требует установки вместе с темой и не вмешивается в frontend lifecycle.

Отдельный producer-side bridge:

```text
integrations/wordpress/component-library-bridge/
├── component-library-bridge.php
├── README.md
├── phpunit.xml.dist
├── src/Bridge.php
└── tests/
    ├── bootstrap.php
    └── BridgeTest.php
```

Отдельный WordPress runtime host:

```text
integrations/wordpress/component-library-runtime-host/
├── component-library-runtime-host.php
├── README.md
├── phpunit.xml.dist
├── src/
│   ├── RuntimeHost.php
│   └── RuntimePublisher.php
└── tests/
    ├── bootstrap.php
    └── RuntimePublisherTest.php
```

Runtime host работает только на странице Component Library в WordPress Admin для аутентифицированных пользователей с capability `read`. Корень Theme Core задаётся константой `THEME_CORE_ROOT` в `wp-config.php`. Остальные Admin и frontend requests не запускают Core runtime.

## 2. Публичный Core API

Потребляемый тип — `Rombt\ThemeCore\ComponentLibrary\ComponentLibraryCatalog`. Он предоставляет read-only методы `all()`, `find()` и `diagnostics()`. Presenter преобразует типизированные Core registrations/descriptors в данные представления, не открывая package files и не разрешая filesystem paths.

WordPress integration seam:

```php
add_filter(
    'theme_core/component_library_catalog',
    static fn ($catalog) => $catalog ?? $initializedCatalog,
);
```

Provider принимает только экземпляр `ComponentLibraryCatalog`. Отсутствие интерфейса или корректного provider приводит к notice в Admin, а не к fatal error или изменению frontend.

**Реализованная часть producer-side:** отдельный Bridge plugin подписывается на action `theme_core/composition_runtime_ready`, получает переданный `CompositionRuntimeInterface`, извлекает уже зарегистрированный `ComponentLibraryCatalog` из service composer и предоставляет его через filter `theme_core/component_library_catalog`. Bridge не запускает Core bootstrap и не связан с Templix Development Content Sync.

**Runtime host реализован:** общий `CompositionRuntimeFactory` создаёт Application, Kernel и Composition Runtime без запуска build pipeline. `core/Bootstrap/application.php` использует тот же factory для своего build workflow. `ComponentLibraryCatalogRuntimeRegistrar` загружает зарегистрированные конфигурационные пакеты, формирует Catalog и регистрирует его в service composer. Отдельный `component-library-runtime-host` plugin выполняет этот lifecycle в WordPress Admin и dispatch-ит `theme_core/composition_runtime_ready`; Bridge получает тот же runtime и публикует Catalog через filter.

**Ограничение проверки:** код host publisher и его контрактный тест добавлены, но установка трёх плагинов и live runtime на отдельном WordPress site пока не подтверждены. Поэтому end-to-end live integration остаётся открытой проверкой.

Контракт и lifecycle описаны в [WORDPRESS-API-BRIDGE.md](WORDPRESS-API-BRIDGE.md).

## 3. Поведение каталога

- Список библиотек показывает составную идентичность Package/Library и статус.
- Полноценная навигация доступна только для Library со статусом `ready`.
- Категории показываются все; категория без подходящих блоков остаётся видимой и неактивной.
- По умолчанию отображаются `ready` Blocks.
- Фильтры позволяют выбрать `experimental`, `in_progress`, `deprecated`; значение `all` включает все, кроме `deprecated`.
- Поиск проверяет название и описание Block.
- Варианты отображаются под Block. Если Variant status задан, он показывается как метаданные, но не влияет на фильтрацию: это соответствует принятому решению, что Variant status пока функционально не используется.

## 4. Безопасность и отсутствие побочных эффектов

- Capability для read-only каталога: `read`; просмотр не ограничен только администраторами.
- Query parameters проходят `wp_unslash()` и `sanitize_text_field()`.
- Динамический текст, атрибуты и URL проходят контекстное escaping.
- Нет REST endpoints, POST actions, операций записи, изменения опций или содержимого сайта.
- GET navigation/filter не требует nonce: nonce не защищает от несуществующих state-changing действий. Если такие действия появятся, они должны получить отдельную capability и nonce verification.
- При отсутствии Core API/provider каталог не отображается; плагин не пытается загружать пакеты самостоятельно.

## 5. Тесты

Добавлен suite:

```powershell
$env:WP_TESTS_DIR = 'PATH/TO/wordpress-develop/tests/phpunit'
vendor/bin/phpunit -c integrations/wordpress/theme-component-library/phpunit.xml.dist --display-errors --display-warnings
```

Покрываются provider отсутствующий/валидный, преобразование API данных, составная идентичность, группировка variants и escaping недоверенных descriptor values.

Фактические локальные результаты, предоставленные пользователем 2026-12-31:

- Theme Component Library Plugin: **8 tests, 20 assertions — PASS**.
- Component Library Bridge: **5 tests, 11 assertions — PASS**.
- Runtime Host suite добавлен; его локальный запуск ещё не подтверждён.

Эти результаты подтверждают отдельные WordPress test suites, но не заменяют live-проверку трёх плагинов на Lusoria WordPress site.

## 6. Условия завершения

Для приёмки Stage 5 остаётся:
1. выполнить Runtime Host suite и устранить возможные замечания;
2. установить и активировать Runtime Host, Bridge и Theme Component Library в WordPress-среде Lusoria (`feature/component-library-test`), настроив `THEME_CORE_ROOT`;
3. подтвердить, что живой Catalog содержит `lusoria/library_test_1` и все ожидаемые категории/блоки;
4. проверить работу с несколькими пакетами/библиотеками;
5. проверить деактивацию каждого плагина и отсутствие frontend side effects.

