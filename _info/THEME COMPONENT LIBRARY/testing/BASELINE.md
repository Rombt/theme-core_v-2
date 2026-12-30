# Baseline тестирования — Theme Component Library

- **Дата фиксации:** 2026-12-30
- **Назначение:** зафиксировать состояние существующих подсистем до начала реализации Theme Component Library.
- **Статус:** все предусмотренные baseline-наборы выполнены; ошибок тестирования нет.
- **Важно:** baseline является снимком результатов запусков, а не утверждением о полном отсутствии дефектов.

## 1. Зафиксированные версии и исходные состояния

### Theme Core v2

| Параметр | Значение |
|---|---|
| Репозиторий | `Rombt/theme-core_v-2` |
| Ветка | `architecture/theme-component-library` |
| Commit | `982498a2d4f244ad1c0c2d3ca7b6907b39dc2738` |
| PHP | 8.5.6 |
| PHPUnit | 12.5.50 |

### Temforge

| Параметр | Значение |
|---|---|
| Репозиторий | `Rombt/temforge` |
| Ветка | `main` |
| Commit | `ae33c3da4edd9c77f031c44f2ad0c283cafb12de` |
| Node.js | 22.16.0 |
| npm | 10.9.2 |
| Git working tree | чистый (`git status --short` не вывел изменений) |

В `npm ls --depth=0` обнаружен один пакет со статусом `extraneous`: `@img/sharp-wasm32@0.35.5`. Он не удалялся и не исправлялся в ходе baseline.

## 2. Результаты тестирования

| Набор | Команда | Всего | Passed | Failed | Skipped | Assertions | Результат |
|---|---|---:|---:|---:|---:|---:|---|
| Theme Core v2 — Isolated | `composer test:isolated` | 321 | 317 | 0 | 4 | 947 | PASS |
| Theme Core v2 — Integration | `composer test:integration` | 22 | 22 | 0 | 0 | 152 | PASS |
| WordPress Adapter | `vendor/bin/phpunit -c integrations/wordpress-adapter/phpunit.xml.dist --display-errors --display-warnings` | 23 | 22 | 0 | 1 | 262 | PASS |
| Temforge | `npm test` | 369 | 369 | 0 | 0 | — | PASS |
| Temforge syntax check | `npm run check` | — | — | 0 | — | — | PASS |

**Итого:** 735 тестов, из них 730 passed, 5 skipped, 0 failed; 1 361 PHPUnit assertion. Temforge Node.js Test Runner не вывел отдельное число assertions.

### Длительность

- Core Isolated: 15.182 секунды.
- Core Integration: 2.958 секунды.
- WordPress Adapter: 1.864 секунды.
- Temforge: 630.123 секунды (около 10 минут 30 секунд).
- Syntax check: завершился успешно; отдельная длительность не зафиксирована.

## 3. Диагностика и известные исходные замечания

### Theme Core v2 — Isolated

Build Status: `completed_with_warnings`.

- Bootstrap: composition loaded; 12 service definitions.
- Content и Provisioning package sources выбраны как fixtures, что соответствует isolated mode.
- Два предупреждения о пропущенных asset-файлах тестового пакета:
  - `config/themes/tc2-test/resources/assets/style/index/classic/main-style.css`;
  - `config/themes/tc2-test/resources/assets/script/index/classic/main-scripts.js`.
- Logging: 3 INFO, 2 WARNING, 0 ERROR, 0 CRITICAL.
- 4 теста skipped; причины в предоставленном выводе не раскрыты.

### Theme Core v2 — Integration

- Build Status: `success`.
- Bootstrap: composition loaded; 12 service definitions.
- Logging: 3 INFO, 0 WARNING, 0 ERROR, 0 CRITICAL.
- Ошибок и пропусков нет.

### WordPress Adapter

- Использован WordPress test suite: `F:\web\wordpress-develop\tests\phpunit`.
- Переменная `WP_TESTS_DIR` установлена для запуска.
- 1 тест skipped.
- PHPUnit завершился с кодом успеха.
- Сообщения WordPress test suite о неисполняемых группах (ajax, ms-files, external-http и др.) являются информационными сообщениями о группах, не включённых в этот запуск.

### Temforge

- Все 369 тестов прошли, включая BrowserSync, build/rebuild, Registry, resource copy, Sass/Less, Webpack, image/font processing, SVG, IPC, Watch и E2E.
- `npm run check` завершился без синтаксических ошибок.
- Единственное замечание по зависимостям: `@img/sharp-wasm32@0.35.5` помечен npm как extraneous.

## 4. Полные выводы запусков

Снимок версий, commit SHA, состояния Git и установленных зависимостей: [Environment](logs/environment.log).

Сохранённые выводы тестовых команд находятся рядом с этим документом:

- [Core Isolated](logs/core-isolated.log)
- [Core Integration](logs/core-integration.log)
- [WordPress Adapter](logs/wordpress-adapter.log)
- [Temforge npm test](logs/temforge-npm-test.log)
- [Temforge syntax check](logs/temforge-syntax-check.log)

Логи отражают выводы, полученные в этой baseline-сессии. Для Temforge npm test сохранён полный вывод, предоставленный пользователем. Для остальных наборов сохранены полученные в чате полные выводы команд.

## 5. Вывод и критерий этапа 0

Все четыре тестовых набора, предусмотренные baseline-стратегией этапа 0, выполнены успешно. Ошибок тестов нет. Зафиксированы пять пропусков PHPUnit и три замечания к исходному окружению/диагностике: два отсутствующих тестовых asset-файла в isolated build и один extraneous npm-пакет.

**Baseline этапа 0 выполнен.** В сочетании с завершённой инвентаризацией и 11 согласованными архитектурными решениями это закрывает последний оставшийся критерий выхода этапа 0. Исправления замечаний baseline не входят в эту фиксацию и не выполнялись.

Следующий этап по плану — **Этап 1: структурная миграция WordPress Adapter** из `integrations/wordpress-adapter/` в `integrations/wordpress/adapter/` без изменения функциональности.
