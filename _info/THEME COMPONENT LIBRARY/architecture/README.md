# Theme Core v2 — Architecture Documentation

## Component styling

- [ADR-001: Единый источник визуальных правил компонентов](decisions/ADR-001-component-styling-source-of-truth.md) — принятое архитектурное решение.
- [Component Styling Contract](component-styling-contract.md) — разделение ответственности Tokvex, Theme Core v2, Temforge, WordPress и конфигурационных пакетов.

## Component libraries

- [ADR-002: Архитектура Theme Component Library](decisions/ADR-002-theme-component-library.md) — принятое решение о самостоятельном WordPress-плагине, контракте библиотек, распределении ответственности Theme Core v2 / Temforge / конфигурационных пакетов, каталоге, Preview и статусах готовности.
- [Contract Specification 2.0](CONTRACT-SPECIFICATION.md) — реализованная базовая схема descriptor, сущности, статусы, ID, versioning и правила первичной валидации.\n- [Component Library Decisions](decisions/COMPONENT-LIBRARY-DECISIONS.md) — журнал согласованных решений по объявлению библиотек, descriptors, ID, конфликтам, версиям, API, валидации, Preview, безопасности, статусам, Temforge, физической структуре исходников Library → Category → Block и разделению библиотечных ресурсов и ресурсов обычной сборки темы.
- [Stage 0 — Technical Design](STAGE-0-TECHNICAL-DESIGN.md) — инвентаризация текущих механизмов Core, WordPress Adapter, Temforge и Lusoria; карта потоков данных и тестовая стратегия. Исторические Draft-рекомендации дополнены ссылкой на утверждённые решения.
- [Stage 5 — WordPress Plugin](STAGE-5-WORDPRESS-PLUGIN.md) — реализация самостоятельного WordPress-плагина, административного каталога, тестового набора и открытые условия приёмки.
- [WordPress Core Catalog Bridge](WORDPRESS-API-BRIDGE.md) — отдельная producer-side интеграция, runtime-ready action, передача уже инициализированного Core Catalog через WordPress filter и границы host lifecycle.
- WordPress Runtime Host — `integrations/wordpress/component-library-runtime-host/`; общий Composition Runtime factory, регистрация Catalog и dispatch runtime-ready action в WordPress Admin lifecycle.

Эти документы дополняют существующие архитектурные материалы Theme Core v2 о Design System Layer, Node / Composition / Rendering и интеграции theme.json в Classic / Elementor / Hybrid Theme. Они не заменяют эти модели и не означают, что механизм произвольной адресации BEM-классов стандартным WordPress theme.json уже реализован.

## Спецификация контракта

[CONTRACT-SPECIFICATION.md](CONTRACT-SPECIFICATION.md) описывает типизированную модель Library, Category, Block и Variant, правила идентификаторов, версионирование и структурную валидацию. Фактическое разрешение ссылок на Nodes, Compositions и Resources выполняется на этапе 3.
