# Stage 2 — Validation

**Дата проверки:** 2026-12-30  
**Этап:** 2. Контракт Theme Component Library  
**Ветка:** `architecture/theme-component-library`  
**Окружение:** PHP 8.5.6, PHPUnit 12.5.50

## Результаты

| Набор | Тесты | Assertions | Skipped | Failures | Результат |
|---|---:|---:|---:|---:|---|
| Theme Core Isolated | 353 | 1 025 | 4 | 0 | PASS |
| Theme Core Integration | 22 | 152 | 0 | 0 | PASS |
| **Итого** | **375** | **1 177** | **4** | **0** | **PASS** |

## Замечания

Isolated suite завершился со статусом `completed_with_warnings`. Диагностика сообщила об отсутствующих fixture assets:

- CSS: `config/themes/tc2-test/resources/assets/style/index/classic/main-style.css`
- JS: `config/themes/tc2-test/resources/assets/script/index/classic/main-scripts.js`

Это предупреждения фикстуры, а не ошибки PHPUnit. Проваленных тестов нет.

Integration suite завершился со статусом `success`, без предупреждений и ошибок.

Статический анализ не проводился по согласованному решению. Он не входит в критерии завершения этапа 2.

## Вывод

Реализация контракта прошла предусмотренные PHPUnit Isolated и Integration проверки. Четыре теста Isolated suite отмечены PHPUnit как skipped. Два предупреждения об отсутствующих CSS/JS fixture assets зафиксированы; они не повлияли на успешность тестовых наборов.

**Исторический baseline (2026-12-30):** приведённые выше наборы прошли до добавления Portable Block Contract 1.0. Эти результаты подтверждают Contract 2.0, но не являются проверкой новых классов и optional manifest loading.

**Статус после реализации Portable Block Contract 1.0 (2027-01-02):** код и документация Stage 2 обновлены. Добавлены `PortableBlockDescriptorTest` и сценарий optional manifest loading в `ComponentLibraryLoaderTest`. Новые тесты и полная регрессия после этих изменений ещё не запускались в целевом локальном окружении.

**Этап 2: реализация выполнена; окончательное принятие ожидает валидации.** Необходимо выполнить команды и проверки, перечисленные в Stage 2 Implementation Plan, зафиксировать актуальные counts, failures, skips и warnings, после чего обновить этот документ. Проверка Block-to-Block references внутри библиотеки и предоставление portable metadata через Catalog API относятся к Stage 3. Внешние Node/Composition/Resource dependencies после ручного переноса разрешаются существующими механизмами Core. Demo Data Contract по-прежнему отложен.
