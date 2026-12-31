# Theme Component Library — Stage 5: WordPress Plugin

- **Статус:** реализация базовой инфраструктуры и read-only каталога выполнена; этап не принят.
- **Дата фиксации:** 2026-12-31
- **Ветка:** `architecture/theme-component-library`
- **Путь плагина:** `integrations/wordpress/theme-component-library/`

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

**Открытая зависимость:** текущий `core/Bootstrap/application.php` — build-oriented entry point, а не WordPress runtime owner. В репозитории пока не найден и не подключён host-side publisher, который dispatch-ит `theme_core/composition_runtime_ready` с живым runtime. Поэтому bridge contract и listener реализованы, но end-to-end live integration ещё не подтверждена.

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

На момент фиксации тесты добавлены, но локальный WordPress suite не запускался. Не заявляются успешная установка/активация, live Core bridge, ручной QA или регрессионный frontend test.

## 6. Условия завершения

Для приёмки Stage 5 остаётся:
1. подключить host-side publisher к реальному WordPress runtime lifecycle, чтобы он dispatch-ил `theme_core/composition_runtime_ready` с уже созданным runtime;
2. выполнить WordPress Plugin suite и Component Library Bridge suite в disposable test database и зафиксировать результаты;
3. проверить каталог на нескольких живых библиотеках/пакетах;
4. проверить установку/активацию/деактивацию обоих плагинов и отсутствие frontend side effects.

