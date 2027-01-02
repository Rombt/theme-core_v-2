# Theme Core v2 — Architecture Documentation

## Component styling

- [ADR-001: Единый источник визуальных правил компонентов](decisions/ADR-001-component-styling-source-of-truth.md) — принятое архитектурное решение.
- [Component Styling Contract](component-styling-contract.md) — разделение ответственности Tokvex, Theme Core v2, Temforge, WordPress и конфигурационных пакетов.

## Component libraries

- [Block Model and Manual Transfer — MVP](BLOCK-MODEL-AND-MANUAL-TRANSFER-MVP.md) — основная модель Component Library, самостоятельного переносимого Block, состава Theme Config Package и ручного переноса в MVP. Имеет приоритет над более ранними формулировками, явно отмеченными как superseded.

- [ADR-002: Архитектура Theme Component Library](decisions/ADR-002-theme-component-library.md) — принятое решение о контракте библиотек, распределении ответственности Theme Core v2 / Temforge / конфигурационных пакетов, каталоге, Preview и статусах готовности. WordPress-реализация поставляется одним необязательным плагином.
- [Contract Specification 2.0](CONTRACT-SPECIFICATION.md) — регистрационный/каталоговый descriptor contract.
- [Portable Block Contract 1.0](PORTABLE-BLOCK-CONTRACT.md) — переносимое содержимое Block, внутренние Nodes/Compositions, resource mapping, dependencies и правила ручного переноса.
- [Theme Component Library Implementation Plan](../../ROAD%20MAPS/THEME%20COMPONENT%20LIBRARY%20IMPLEMENTATION%20PLAN.md) — актуальный план реализации полного жизненного цикла Block, включая ручной перенос и сквозную приёмку.
- [Component Library Decisions](decisions/COMPONENT-LIBRARY-DECISIONS.md) — журнал согласованных решений.
- [Stage 0 — Technical Design](STAGE-0-TECHNICAL-DESIGN.md) — инвентаризация механизмов Core, WordPress Adapter, Temforge и Lusoria; карта потоков данных и тестовая стратегия.
- [Stage 5 — WordPress Plugin](STAGE-5-WORDPRESS-PLUGIN.md) — единый устанавливаемый WordPress-плагин с внутренними Runtime Host, Bridge и Catalog/Admin компонентами.
- [Stage 6 — Preview Architecture](STAGE-6-PREVIEW-ARCHITECTURE.md) — результаты исследования существующего build-time rendering pipeline и границы Preview API; исторические выводы исследования.
- [Stage 6 — Preview MVP: согласованная архитектура](STAGE-6-PREVIEW-MVP-DECISIONS.md) — нормативные решения Preview MVP, включая использование только реальных Site Data и явное сообщение об их недостатке.
- [Stage 6 — Preview Implementation](STAGE-6-PREVIEW-IMPLEMENTATION.md) — фактически добавленные Core/WordPress компоненты, ограничения текущей реализации и инструкции локальной проверки.
- [WordPress Component Library integration contract](WORDPRESS-API-BRIDGE.md) — runtime-ready action, передача Catalog через WordPress filter и границы host lifecycle.

Эти документы дополняют существующие архитектурные материалы Theme Core v2 о Design System Layer, Node / Composition / Rendering и интеграции theme.json в Classic / Elementor / Hybrid Theme.

## Спецификация контракта

[CONTRACT-SPECIFICATION.md](CONTRACT-SPECIFICATION.md) описывает типизированную модель Library, Category, Block и Variant, правила идентификаторов, версионирование и структурную валидацию. Фактическое разрешение ссылок на Nodes, Compositions и Resources выполняется на этапе 3.
