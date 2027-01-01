# Stage 6 — Preview: техническая реализация

**Статус:** реализация в процессе; SQL Read-Only Guard ограничен пользовательскими callback; локальная проверка новых изменений ожидается.  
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
- `PreviewReadOnlyGuard` блокирует INSERT/UPDATE/DELETE/REPLACE, DDL, вызовы процедур и файловый вывод SQL через WordPress `$wpdb` во время исполнения Classic PHP Resources и callback динамических Blocks. `do_blocks()` и штатные WordPress Rendering hooks выполняются вне глобального guard. Node Function Resources загружаются под guard, но последующее штатное WordPress Rendering выполняется без него;
- Причина прежнего ложного срабатывания: `do_blocks()` запускает не только динамические Block callbacks, но и штатный WordPress rendering pipeline. Core hooks могут вызвать `wp_enqueue_global_styles()` → `wp_add_global_styles_for_blocks()` → `set_transient('wp_styles_for_blocks', ...)`; при database-backed transients это приводит к записи в options table. Глобальный SQL filter не различает инициатора записи и блокировал штатную операцию WordPress.
- Исправленная граница: `do_blocks()` выполняется без глобального SQL guard; `PreviewDynamicBlockReadOnlyGuard` временно оборачивает `render_callback` зарегистрированных динамических Blocks и включает SQL guard только внутри callback. WordPress `render_block` hooks, global styles и transient cache updates остаются вне guard. Classic PHP Resources по-прежнему исполняются под guard;
- REST Preview response не кэшируется;
- технические исключения логируются, а пользователю показывается общее сообщение;
- при ошибке Preview `PreviewController` записывает всю цепочку исключений, включая wrapped Core/renderer cause, файл и строку каждого уровня; внутренние детали остаются только в PHP error log;
- Preview каждого Block загружается в отдельном same-origin iframe.

Пока не завершено:

- расширенная проверка всех вариантов Theme IR/Rendering на реальных пакетах, включая сложные вложенные Compositions и Node Function Resources;
- поддержка `srcset` и inline CSS URL в HTML-разметке, а также внешних/глобальных Theme Assets, не связанных с конкретными Theme IR Component Resources;
- окончательная проверка CSP/sandbox и origin/source handshake для `postMessage()`;
- проверка, что production-состояние не изменяется всеми поддерживаемыми Block implementations;
- `PreviewReadOnlyGuard` не является PHP sandbox: прямые файловые операции, внешние API и сторонние side effects не блокируются. SQL-защита покрывает динамические callbacks, зарегистрированные к началу `do_blocks()`, и Classic PHP Resources; Block types, зарегистрированные уже во время текущего рендеринга, не оборачиваются этим проходом; для строгой изоляции потребуется отдельный runtime/read-only DB account.
- полные unit, integration, security и E2E тесты;
- проверка реального пакета и WordPress site.

Текущая реализация не должна считаться завершённым Preview MVP до закрытия этих пунктов.

### 4.1. Вывод WordPress Styles и Emoji Styles

Перед выводом очереди через `wp_print_styles()` Preview вызывает `wp_enqueue_emoji_styles()`, если функция доступна (WordPress 6.4+). WordPress переносит Emoji CSS в enqueue pipeline и снимает legacy callback `print_emoji_styles`; Preview дополнительно удаляет этот callback с `wp_print_styles`, чтобы исключить его вызов при формировании iframe даже в контексте, где `is_admin()` выбрал административный hook. На версиях WordPress до 6.4, где современная функция отсутствует, Preview сохраняет прежнее поведение.

Тест `test_execution_adapter_disables_read_only_guard_before_printing_wordpress_assets` больше не ожидает deprecation. На версиях с `wp_enqueue_emoji_styles()` он проверяет наличие inline Emoji stylesheet в HTML Preview и отсутствие legacy callback на `wp_print_styles`. Проверка также подтверждает, что SQL Read-Only Guard отключён при выводе WordPress Assets.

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
