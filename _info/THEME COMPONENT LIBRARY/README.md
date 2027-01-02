# Theme Component Library

Документация по архитектуре и реализации Theme Component Library.

## Архитектура

- [Block Model and Manual Transfer — MVP](architecture/BLOCK-MODEL-AND-MANUAL-TRANSFER-MVP.md) — нормативная модель самостоятельного переносимого Block, ручного переноса в MVP и будущей автоматизации.

- [Architecture documentation](architecture/README.md) — индекс архитектурных документов.
- [ADR-002: Архитектура Theme Component Library](architecture/decisions/ADR-002-theme-component-library.md) — принятое архитектурное решение.
- [Принятые архитектурные решения](architecture/decisions/COMPONENT-LIBRARY-DECISIONS.md) — согласованные решения по контракту, регистрации и физической структуре исходников Library → Category → Block.
- [Component Styling Contract](architecture/component-styling-contract.md) — смежный контракт по визуальным правилам компонентов.

## Тестирование

- [Baseline](testing/BASELINE.md) — исходные результаты Theme Core v2, WordPress Adapter и Temforge перед реализацией Theme Component Library.
- [Stage 1 Validation](testing/STAGE-1-VALIDATION.md) — результаты проверки миграции WordPress Adapter и регрессионных тестов Theme Core.

## План реализации

- [Theme Component Library — план реализации](../ROAD%20MAPS/THEME%20COMPONENT%20LIBRARY%20IMPLEMENTATION%20PLAN.md) — поэтапный план проектирования, реализации, тестирования и приёмки.

## Правила ведения документации

- Принятые архитектурные решения фиксируются в `architecture/decisions/`.
- Спецификации контрактов, API, интеграций и Preview размещаются в соответствующих разделах этого каталога.
- План реализации и дорожные карты размещаются в `_info/ROAD MAPS/` и связываются с этим индексом.
- Документы должны явно различать принятые решения, предложения, открытые вопросы и реализованное поведение.
