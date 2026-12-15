# TO_DELETE — документы-кандидаты на удаление

**Назначение:** единое временное хранилище устаревших документов, черновиков,
завершённых/заменённых планов и материалов, которые автор проекта ранее
пометил как устаревшие, тупиковые или требующие пересмотра.

**Статус:** содержимое перенесено сюда из рабочих каталогов, но физически
не удалено из Git. Удалять эти файлы следует отдельным согласованным
изменением после проверки необходимости сохранения исторических сведений.

## Правила размещения

- Вложенные каталоги после `TO_DELETE/` сохраняют исходную структуру
  `_info/`, чтобы было видно происхождение каждого файла.
- Перемещение не означает, что содержание проверено построчно или что
  каждый документ полностью бесполезен.
- Документы со статусом Draft/Working Draft, устаревшие версии,
  завершённые планы и материалы из `__хлам` собраны здесь как кандидаты
  на удаление, а не удалены автоматически.
- Действующие спецификации и документы, которые описывают текущую
  реализацию, оставлены в исходных каталогах.
- Если документ нужен как историческая справка, его можно оставить
  в этой папке или позднее перенести в отдельный архив, но не возвращать
  в нормативный контур без пересмотра.

## Состав (67 файлов)


### Working Draft / Research Specification (2)

- `_info/BuildThemeComponents Target Model v0.0/BuildThemeComponents Target Model v0.0.1 .txt`
- `_info/BuildThemeComponents Target Model v0.0/BuildThemeComponents Target Model v1.0.0 .txt`

### Explicitly marked obsolete (21)

- `_info/DATA ARCHITECTURE MODEL/устарел    DATA ARCHITECTURE MODEL .txt`
- `_info/DATA ARCHITECTURE MODEL/устарел    configuration-data .txt`
- `_info/DATA ARCHITECTURE MODEL/устарел    foundation-data .txt`
- `_info/DATA ARCHITECTURE MODEL/устарел    registry-system .txt`
- `_info/DATA ARCHITECTURE MODEL/устарел    runtime-data .txt`
- `_info/INPUT DATA/устарел    REGISTRIES .txt`
- `_info/INPUT DATA/устарел    input data .txt`
- `_info/INPUT DATA/устарел    registries-capabilities .txt`
- `_info/INPUT DATA/устарел    registries-components .txt`
- `_info/INPUT DATA/устарел    registries-layout .txt`
- `_info/INPUT DATA/устарел    registries-presets .txt`
- `_info/INPUT DATA/устарел    registries-renderers .txt`
- `_info/INPUT DATA/устарел    registries-sections .txt`
- `_info/INPUT DATA/устарел    registries-templates .txt`
- `_info/THEME BUILD PIPELINE/устарел    Theme resolution architecture .txt`
- `_info/WP Theme Ontology/v 1.0.0/stage_0/устарел    asset-domain-discovery-stage-01-summary .txt`
- `_info/WP Theme Ontology/v 1.0.0/stage_0/устарел    asset-domain-discovery-stage-02-summary .txt`
- `_info/WP Theme Ontology/v 1.0.0/stage_1/устарел    ir-discovery-stage-01-summary .txt`
- `_info/WP Theme Ontology/v 1.0.0/stage_2/устарел    05-asset-research-summary .txt`
- `_info/WP Theme Ontology/v 1.0.0/stage_2/устарел    06-asset-implementation-task .txt`
- `_info/устарел    CORE IDEA  v2.0.0 .txt`

### Deprecated roadmaps (4)

- `_info/ROAD MAPS/Deprecated/ROAD MAP all project .txt`
- `_info/ROAD MAPS/Deprecated/ROAD MAP for created of conceptual model .txt`
- `_info/ROAD MAPS/Deprecated/ROAD MAP for the dev of pipeline conceptual model  .txt`
- `_info/ROAD MAPS/Deprecated/Roadmap .txt`

### Completed historical roadmaps (12)

- `_info/ROAD MAPS/Завершено/07.09.26 .txt`
- `_info/ROAD MAPS/Завершено/11.09.26 .txt`
- `_info/ROAD MAPS/Завершено/15.09.26 .txt`
- `_info/ROAD MAPS/Завершено/18.06.26 .txt`
- `_info/ROAD MAPS/Завершено/18.06.26_1 .txt`
- `_info/ROAD MAPS/Завершено/20.08.2026 .txt`
- `_info/ROAD MAPS/Завершено/22.08.2026 .txt`
- `_info/ROAD MAPS/Завершено/31.08.26 .txt`
- `_info/ROAD MAPS/Завершено/ROAD MAP execution runtime .txt`
- `_info/ROAD MAPS/Завершено/roadmap интеграции домена Nodes в слой Theme Components .txt`
- `_info/ROAD MAPS/Завершено/исследование THEME IR этап 5 .txt`
- `_info/ROAD MAPS/Завершено/практическая проверка полученных Theme Concepts .txt`

### Explicit draft (3)

- `_info/THEME BUILD PIPELINE/Templates/THEME IR NODES MODEL (DRAFT v0.1.0) .txt`
- `_info/WP Theme Ontology/THEME-COMPONENTS-RESEARCH-METHODOLOGY-v1.0.0.txt`
- `_info/WP Theme Ontology/v 1.0.0/WP Theme Ontology v0.2 .txt`

### Dead-end research (2)

- `_info/WP Theme Ontology/v 1.0.0/stage_5/тупик    theme-ir-research-stage-9-part-2-templates-domain-research-summary-v1.0.0 .txt`
- `_info/WP Theme Ontology/v 1.0.0/stage_5/тупик    theme-ir-research-stage-9-part-3-templates-consumption-model-v1.0.0 .txt`

### Draft directory (12)

- `_info/__drafts/Architectural Glossary v1.0.0 .txt`
- `_info/__drafts/BUILD PIPELINE v1.0.0 .txt`
- `_info/__drafts/CORE IDEA  v1.0.0 .txt`
- `_info/__drafts/THEME BUILD PIPELINE .txt`
- `_info/__drafts/draft   Roadmap.txt`
- `_info/__drafts/entities.php`
- `_info/__drafts/queries.php`
- `_info/__drafts/theme-ir-research-stage-1-summary-v1.0.0 .txt`
- `_info/__drafts/theme-ir-research-stage-2-summary-v1.0.0 .txt`
- `_info/__drafts/theme-ir-research-stage-3-summary-v1.0.0.txt`
- `_info/__drafts/theme-ir-research-stage-4-summary-v1.0.0 .txt`
- `_info/__drafts/workflows.php`

### Trash directory (6)

- `_info/__хлам/COMPOSITION LAYER ARCHITECTURAL DESCRIPTION .txt`
- `_info/__хлам/COMPOSITION LAYER ARCHITECTURAL DESCRIPTION v1.1.0 .txt`
- `_info/__хлам/Gutenberg/Анатомия идеальной Gutenberg темы.txt`
- `_info/__хлам/Gutenberg/Перечень обязательных блоков.txt`
- `_info/__хлам/SERVICE REGISTRAR ARCHITECTURAL DESCRIPTION v1.0.0 .txt`
- `_info/__хлам/roadmap of the project .txt`

### Marked outdated / requires review (1)

- `_info/требует пересмотра    Architectural Glossary v2.0.0 .txt`

### Preliminary / unconfirmed research notes and superseded sketch (4)

- `_info/WP Theme Ontology/v 1.0.0/WP Theme Ontology v0.1 .txt`
- `_info/WP Theme Ontology/Предварительная стадия исследования антологии предментной области .txt`
- `_info/WP Theme Ontology/v 1.0.0/Fundamental Architectural Hypotheses .txt`
- `_info/КОНТЕКСТЫ .txt`

## Итоговая проверка

- До переноса: 176 файлов в `_info/`.
- Перенесено в `_info/TO_DELETE/`: 67 файлов.
- Каждый файл сохранён без изменения содержимого; в Git это должно отображаться как rename/move, если Git распознает совпадение blob.
- Активные документы проверены на ссылки по именам перенесённых файлов; ссылок, требующих исправления, не обнаружено. Упоминания общих имён конфигурационных каналов (например, `entities.php`, `queries.php`, `workflows.php`) не являются ссылками на архивные файлы.
