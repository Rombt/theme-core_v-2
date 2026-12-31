# Theme Component Library — Stage 5: WordPress Plugin

- **Статус:** единый плагин и внутренние компоненты реализованы; live WordPress QA остаётся открытой, этап не принят.
- **Дата фиксации:** 2026-12-31
- **Ветка:** architecture/theme-component-library
- **Единый плагин:** integrations/wordpress/theme-component-library/

## 1. Единый продукт и внутренняя архитектура

Runtime Host, Bridge и read-only Catalog/Admin поставляются и активируются как один WordPress-плагин. Объединение выполнено на уровне продукта и жизненного цикла WordPress, а не путём слияния обязанностей в один класс.

~~~text
integrations/wordpress/theme-component-library/
├── theme-component-library.php
├── config.php
├── README.md
├── phpunit.xml.dist
├── src/
│   ├── Plugin.php
│   ├── RuntimeHost/
│   │   ├── RuntimeHost.php
│   │   └── RuntimePublisher.php
│   ├── Bridge/
│   │   └── Bridge.php
│   ├── Api/
│   │   └── CoreCatalogProvider.php
│   ├── Catalog/
│   │   └── CatalogPresenter.php
│   └── Admin/
│       ├── AdminMenu.php
│       └── CatalogPage.php
└── tests/
    ├── bootstrap.php
    ├── CatalogPluginTest.php
    ├── BridgeTest.php
    └── RuntimePublisherTest.php
~~~

- **RuntimeHost** владеет WordPress request lifecycle, загрузкой Core autoloader, созданием Composition Runtime и регистрацией Catalog.
- **Bridge** получает уже созданный Runtime и публикует Catalog через WordPress filter.
- **Catalog/Admin** потребляет публичный Core API и отображает read-only каталог.
- Единый Plugin управляет порядком регистрации компонентов и их общим жизненным циклом.

## 2. Конфигурация и runtime lifecycle

Путь к корню Theme Core v2 задаётся в integrations/wordpress/theme-component-library/config.php параметром theme_core_root. По умолчанию используется dirname(__DIR__, 3), что разрешается в корень репозитория, пока плагин находится в исходном расположении внутри integrations/wordpress/. Если плагин копируется в отдельный WordPress wp-content/plugins/, автор установки должен указать абсолютный путь к Theme Core v2 в config.php.

Определение THEME_CORE_ROOT в wp-config.php больше не требуется.

Плагин инициализирует Core только на странице theme-component-library в WP Admin для пользователя с capability read. Runtime не запускается на других Admin страницах или frontend requests.

Runtime Host использует общий CompositionRuntimeFactory, ThemeConfigurationPackageLoaderFactory и ComponentLibraryCatalogRuntimeRegistrar. Build entry point core/Bootstrap/application.php не подключается из WordPress request; build pipeline не запускается.

Сохранены публичные контракты:
- action: theme_core/composition_runtime_ready;
- filter: theme_core/component_library_catalog;
- Core type: Rombt\ThemeCore\ComponentLibrary\ComponentLibraryCatalog.

Bridge не запускает Core bootstrap, не создаёт второй Runtime, не читает package files и не зависит от Templix Development Content Sync adapter.

## 3. Поведение каталога

- Над списком библиотек расположены вкладки по всем значениям ReadinessStatus: Experimental, In progress, Ready и Deprecated. Каждая вкладка показывает только библиотеки соответствующего статуса и количество таких библиотек.
- Вкладка Ready выбрана по умолчанию; пустые вкладки показывают отдельное сообщение об отсутствии библиотек.
- Список внутри вкладки показывает составную идентичность Package/Library и статус.
- Категории и блоки доступны для просмотра во всех статусах библиотеки. Для библиотек, отличных от Ready, отображается предупреждение, что содержимое доступно только для разработки и предварительного просмотра и не доступно для использования.
- Все категории остаются видимыми, включая пустые категории.
- Фильтр блоков по статусу и поиск сохраняются. Для Ready-библиотек фильтр по умолчанию показывает ready Blocks; для библиотек с другими статусами — все блоки, кроме deprecated. Пользователь может выбрать любой доступный фильтр.
- Поиск проверяет название и описание Block.
- Variant status показывается как метаданные и пока не участвует в фильтрации.

## 4. Безопасность и отказоустойчивость

- Capability read-only каталога: read.
- Query parameters проходят wp_unslash() и sanitize_text_field().
- Динамический текст, атрибуты и URL проходят контекстное escaping.
- Нет REST endpoints, POST actions, операций записи, изменения опций или содержимого сайта.
- При отсутствии конфигурации плагина, Core API или Catalog показывается non-fatal Admin notice; подробности ошибок Runtime записываются в PHP error log.
- Обычные Admin и frontend requests не запускают Core Runtime.
- Отсутствие или деактивация плагина не влияет на работу темы.

## 5. Тестирование

Три ранее отдельных тестовых набора объединены в один PHPUnit suite:

~~~powershell
$env:WP_TESTS_DIR = 'PATH/TO/wordpress-develop/tests/phpunit'
vendor/bin/phpunit -c integrations/wordpress/theme-component-library/phpunit.xml.dist --display-errors --display-warnings
~~~

В suite сохранены тесты Catalog, Bridge и Runtime Publisher. Ранее подтверждённые результаты отдельных наборов: Catalog — 8 tests / 20 assertions; Bridge — 5 tests / 11 assertions; Runtime Host Publisher — 1 test / 3 assertions. Это не результат запуска нового объединённого suite; его необходимо выполнить после переноса.

## 6. Условия завершения Stage 5

1. Выполнить consolidated WordPress PHPUnit suite после объединения.
2. Установить и активировать один плагин в WordPress-среде Lusoria, настроив theme_core_root в config.php.
3. Подтвердить, что живой Catalog содержит lusoria/library_test_1, две категории и семь ожидаемых блоков.
4. Проверить работу с несколькими пакетами/библиотеками.
5. Проверить frontend isolation, деактивацию плагина и отсутствие side effects.

Объединение трёх WordPress integrations в один устанавливаемый продукт само по себе не закрывает live QA и не переводит Stage 5 в завершённый статус.
