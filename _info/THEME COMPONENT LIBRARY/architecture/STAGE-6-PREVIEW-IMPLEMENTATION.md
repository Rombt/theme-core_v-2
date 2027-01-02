# Stage 6 — Preview: техническая реализация

**Статус:** реализация в процессе; SQL Read-Only Guard применяется к Classic PHP Resources и callback зарегистрированных динамических Blocks, а не ко всему WordPress rendering pipeline; локальная проверка новых изменений ожидается.  
**Ветка:** `architecture/theme-component-library`  
**Дата начала реализации:** 2026-12-31

Этот документ фиксирует фактически добавленные компоненты и оставшиеся задачи. Нормативные ограничения определяются документом [Stage 6 — Preview MVP Decisions](STAGE-6-PREVIEW-MVP-DECISIONS.md).

## 1. Реализованные Core компоненты

В `core/ComponentLibrary/` добавлены:

- `ComponentLibraryPreview` — публичный интерфейс Preview.
- `ComponentLibraryPreviewRequest` — составная идентичность запроса: package, library, block.
- `ComponentLibraryPreviewResult` — HTML результат.
- `ComponentLibraryPreviewService` — проверяет регистрацию библиотеки и Block, получает package root, строит Theme IR TemplateTree для Node/Composition, разрешает theme/function resources и вызывает execution adapter.
- `ComponentLibraryPreviewContext` — внутренний контекст для execution adapter.
- `ComponentLibraryPreviewExecutionAdapter` — граница между Core и платформенным исполнением.
- `ComponentLibraryPreviewResourceResolver` — разрешает Resource references только внутри Component Library, проверяет realpath и symlink containment.
- Все Preview containment checks нормализуют разделители путей перед сравнением; на Windows также учитывается регистронезависимость файловой системы. Это предотвращает ложный отказ для эквивалентных путей с `/` и `\\`, не ослабляя проверку границы каталога.
- `ComponentLibraryPreviewException` — безопасная ошибка Preview.

`ComponentLibraryCatalogRuntimeRegistrar` регистрирует Preview Service в существующем Service Composer. `CompositionRuntimeInterface` не меняется.

`ComponentLibraryRegistration` теперь сохраняет resolved library root, полученный Core во время загрузки descriptor. Путь не входит в публичную идентичность и не принимается из HTTP.

Для Block с Node или Composition Core пытается разрешить соответствующий Resource из конфигурационного пакета через существующие package/domain/resource path resolvers. Для самостоятельного Block используются Resource references descriptor.

## 2. Реализованные WordPress компоненты

В `integrations/wordpress/theme-component-library/src/` добавлены:

- `Api/CorePreviewProvider` — получает публичный Preview Service через Bridge filter.
- `Preview/WordPressPreviewExecutionAdapter` — исполняет самостоятельные Resource или Theme IR TemplateTree, регистрирует объявленные CSS/JS через WordPress enqueue, переписывает разрешённые HTML asset URLs и оборачивает результат в HTML document.
- `Preview/ClassicPreviewRenderer` — исполняет PHP Resource в WordPress Runtime с output buffering.
- `Preview/BlockPreviewRenderer` — обрабатывает самостоятельный Block Markup штатным `do_blocks()`.
- `Preview/PreviewTemplateTreeRenderer` — рекурсивно исполняет TemplateTree, дочерние Nodes/Compositions, Slots, Node Function Resources и штатные WordPress rendering nodes.
- `Preview/PreviewController` — регистрирует HTML Preview, Component Library resource и Theme Resource REST endpoints, проверяет capability, возвращает HTML iframe response и не раскрывает внутренние исключения.
- `Preview/PreviewDataGuard` — позволяет реализации Block явно обозначать отсутствующие обязательные Site Data.
- `Preview/PreviewReadOnlyGuard` — блокирует SQL-команды изменения данных через WordPress `$wpdb` во время исполнения Classic PHP Resources и callback динамических Blocks.
- `Preview/PreviewDynamicBlockReadOnlyGuard` — временно оборачивает зарегистрированные `render_callback` динамических Blocks. Остальной `do_blocks()` и штатные WordPress rendering hooks выполняются вне SQL guard; исходные callbacks восстанавливаются в `finally`.
- `ComponentLibraryPreview::readResource()` и `readThemeResource()` — отдают только объявленные ресурсы Component Library и Theme IR; CSS/JS загружаются внутри iframe через соответствующие resource endpoints, вложенные CSS URLs переписываются на контролируемые endpoints.

Bridge публикует Preview Service и регистрирует WordPress execution adapter в существующем Runtime. Runtime Host запускается как для Admin Catalog request, так и для отдельного REST Preview request.

Catalog UI выводит отдельный lazy iframe под каждым Block. В iframe используется ограниченная высота и базовый `postMessage()` механизм для изменения высоты.

## 3. Site Data

Preview не создаёт Demo Data и не использует DemoContentLoader.

Classic Resource получает локальный объект `$previewData`. Для проверки обязательных данных реализация вызывает:

```php
$currentPost = $previewData->requireValue(get_post(), 'Current post');
```

Для динамических Blocks доступен активный guard:

```php
PreviewDataGuard::current()?->requireValue($query->posts, 'Posts');
```

Если guard зарегистрировал отсутствующие обязательные данные, Preview показывает сообщение и список требований вместо отрендеренного fallback-контента.

Это явный контракт реализации Block: Core не может достоверно определить, является ли произвольный текст в HTML настоящим Site Data или fallback. Поэтому Block должен сигнализировать об обязательных данных, отсутствие которых делает его Preview некорректным.

## 4. Безопасность и ограничения текущей реализации

Уже реализовано:

- HTTP передаёт только логические IDs;
- Core разрешает package/library/block по Catalog;
- library resources проходят containment и symlink checks;
- Node/Composition Resource разрешается Core, а не HTTP;
- REST route требует WordPress capability;
- `PreviewReadOnlyGuard` блокирует SQL-команды изменения данных (INSERT/UPDATE/DELETE/REPLACE, DDL, вызовы процедур и файловый вывод SQL) через WordPress `$wpdb` во время исполнения Classic PHP Resources и callback зарегистрированных динамических Blocks. Node Function Resources также загружаются под guard;
- `do_blocks()` и остальной штатный WordPress rendering pipeline выполняются без глобального SQL guard. `PreviewDynamicBlockReadOnlyGuard` временно оборачивает `render_callback` динамических Blocks, зарегистрированных к началу рендеринга, и включает `PreviewReadOnlyGuard` только на время выполнения каждого callback. Исходные callbacks восстанавливаются в `finally`;
- Внутри SQL guard разрешены только две конкретные записи transient-кэша global styles WordPress: `_transient_wp_styles_for_blocks` и `_transient_timeout_wp_styles_for_blocks`. Остальные SQL mutations по-прежнему блокируются. Это узкое исключение для внутреннего кеша WordPress, а не разрешение произвольных option writes;
- Такое разделение предотвращает блокировку штатной работы WordPress: global styles hooks могут сохранять transient-кэш во время `do_blocks()`. Ранее глобальный SQL guard охватывал этот pipeline и блокировал такую системную запись; текущая реализация ограничивает guard пользовательским кодом, для которого требуется read-only защита;
- REST Preview response не кэшируется;
- технические исключения логируются, а пользователю показывается общее сообщение;
- при ошибке Preview `PreviewController` записывает всю цепочку исключений, включая wrapped Core/renderer cause, файл и строку каждого уровня; внутренние детали остаются только в PHP error log;
- Preview каждого Block загружается в отдельном same-origin iframe.

Пока не завершено:

- расширенная проверка всех вариантов Theme IR/Rendering на реальных пакетах, включая сложные вложенные Compositions и Node Function Resources;
- поддержка `srcset` и inline CSS URL в HTML-разметке, а также внешних/глобальных Theme Assets, не связанных с конкретными Theme IR Component Resources;
- окончательная проверка CSP/sandbox и origin/source handshake для `postMessage()`;
- проверка, что production-состояние не изменяется всеми поддерживаемыми Block implementations;
- `PreviewReadOnlyGuard` не является PHP sandbox и не гарантирует полной изоляции: он перехватывает SQL через WordPress `$wpdb` только в защищённых участках исполнения. Прямые файловые операции, внешние API, другие способы доступа к БД и сторонние side effects не блокируются. Защита динамических Blocks распространяется на callbacks, зарегистрированные к началу `do_blocks()`; Block types, зарегистрированные уже во время текущего рендеринга, не оборачиваются этим проходом. Для строгой изоляции потребуется отдельный runtime/read-only DB account.
- полные unit, integration, security и E2E тесты;
- проверка реального пакета и WordPress site.

Текущая реализация не должна считаться завершённым Preview MVP до закрытия этих пунктов.

### 4.1. Вывод WordPress Styles и Emoji Styles

Перед выводом очереди через `wp_print_styles()` Preview вызывает `wp_enqueue_emoji_styles()`, если функция доступна (WordPress 6.4+). WordPress переносит Emoji CSS в enqueue pipeline и снимает legacy callback `print_emoji_styles`; Preview дополнительно удаляет этот callback с `wp_print_styles`, чтобы исключить его вызов при формировании iframe даже в контексте, где `is_admin()` выбрал административный hook. На версиях WordPress до 6.4, где современная функция отсутствует, Preview сохраняет прежнее поведение.

Тест `test_execution_adapter_disables_read_only_guard_before_printing_wordpress_assets` больше не ожидает deprecation. На версиях с `wp_enqueue_emoji_styles()` он проверяет наличие inline Emoji stylesheet в HTML Preview и отсутствие legacy callback на `wp_print_styles`. Проверка также подтверждает, что SQL Read-Only Guard не активен при выводе WordPress Assets.

## 5. Тесты, добавленные в репозиторий

- `tests/Unit/ComponentLibrary/ComponentLibraryPreviewTest.php`: логическая идентичность запроса, разрешение ресурсов библиотеки и запрет symlink escape.
- `tests/Unit/ComponentLibrary/ComponentLibraryPreviewServiceTest.php`: Preview service, read-only выдача вложенных ресурсов и отказ для недопустимых путей.
- `integrations/wordpress/theme-component-library/tests/BridgeTest.php`: публикация Preview Service и регистрация execution adapter.
- `integrations/wordpress/theme-component-library/tests/PreviewRendererTest.php`: Classic PHP execution, сообщение о недостающих Site Data, обработка Block Markup, Theme IR slot rendering, проверка WordPress Rendering вне guard, разрешение WordPress transient cache updates из render hooks и блокировка SQL-записей из Theme IR Classic Resource и Dynamic Block. Проверка обнаружения Block-ID-named entrypoint также покрывает смешанные Windows-разделители; отдельный регрессионный тест подтверждает отказ для Resource-каталога за пределами корня библиотеки. Отдельный тест проверяет вывод Emoji Styles через современный enqueue API без вызова deprecated callback.
- `integrations/wordpress/theme-component-library/tests/PreviewControllerTest.php`: регистрация Preview, Component Library resource и Theme Resource routes, выдача resource response, безопасный HTML-ответ при ошибке рендеринга.
- `integrations/wordpress/theme-component-library/tests/PreviewReadOnlyGuardTest.php`: разрешение SELECT, блокировка SQL mutations и снятие guard после исполнения.

Тесты добавлены, но не запускались в этой среде. Их результаты должен предоставить локальный запуск пользователя.

## 6. Локальная проверка

Из корня Theme Core v2:

```powershell
composer test:isolated
composer test:integration
```

WordPress Plugin suite:

```powershell
$env:WP_TESTS_DIR = 'F:\web\wordpress-develop\tests\phpunit'
vendor/bin/phpunit -c integrations/wordpress/theme-component-library/phpunit.xml.dist
```

Если PHPUnit конфигурация плагина в текущем checkout называется иначе, следует использовать фактический путь из дерева репозитория.

После локального запуска нужно передать полный вывод всех трёх наборов. Результаты будут использоваться для исправлений; тесты не объявляются пройденными заранее.

## 7. Уточнение реализации самостоятельных Block и Slot (2027-01-01)

Проверка реальной библиотеки Lusoria `library_test_1` выявила два случая:

- `Block.resources` может указывать на каталог, в котором PHP/HTML-представление названо по Block ID (например, `two-level/two-level.php`). Preview сначала ищет представление с именем каталога Resource, затем применяет стандартные совместимые имена. Поиск ограничен непосредственным содержимым объявленного Resource-каталога; произвольный рекурсивный поиск не выполняется.
- Самостоятельный Block без `node` и `composition` не имеет Theme IR child tree. Если его PHP-представление содержит `@slot_N`, Preview не оставляет служебный маркер в HTML: вместо него выводится явное сообщение о том, что для слота не назначен дочерний Block. Когда Block имеет Node/Composition и построенный Theme IR, слоты материализуются штатным `PreviewTemplateTreeRenderer`.

Эти правила не создают Demo Data и не подменяют реальные Site Data. Для наполнения слота Block должен иметь структурную зависимость, доступную через существующий контракт Node/Composition.

Проверки добавлены в `PreviewRendererTest`: обнаружение Block-ID-named entrypoint и диагностика незаполненного слота. Локальный запуск PHPUnit остаётся обязательным.


## Архитектурная граница: Preview и переносимый Block (2027-01-02)

Текущие реализации и диагностические сообщения Preview описывают поведение существующего Contract 2.0 и не должны интерпретироваться как окончательное определение переносимого Block. В частности, сообщение о незаполненном `@slot_N` для Block без Node/Composition отражает ограничение текущего descriptor/Theme IR bridge, а не целевое требование к Block.

В целевой модели внутренние структурные зависимости и назначение slots должны переноситься вместе с Block. После переноса автор темы не должен вручную реконструировать внутреннее дерево Block. Внешние зависимости допустимы только как явно описанные зависимости, которые могут быть предоставлены целевым Config Package.

Текущие детали реализации остаются фактическим описанием кода до пересмотра Preview и Block contract. Они не отменяются этим уточнением как описание текущего поведения, но не должны использоваться как нормативное ограничение будущей архитектуры. См. [Block Model and Manual Transfer — MVP](BLOCK-MODEL-AND-MANUAL-TRANSFER-MVP.md).
