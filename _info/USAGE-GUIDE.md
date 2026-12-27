# Theme Core v2 — Usage Guide

**Назначение:** практическое руководство по настройке конфигурационного пакета и генерации WordPress-темы с помощью Theme Core v2.

**Статус:** описание фактически реализованного поведения WordPress target profile, а не целевой архитектуры Theme Core v2. Руководство сверено с исходным кодом, тестами и рабочими пакетами репозитория на 14 декабря 2026 года. Оно не является спецификацией поддержки других CMS.

## 1. Что делает Theme Core v2

Theme Core v2 — конфигурационно-ориентированный генератор WordPress-тем. Он не хранит готовые темы: он читает конфигурационный пакет, строит внутреннюю модель и материализует файлы темы.

Основной поток:

~~~text
theme-core.config.php
        |
        v
Theme package (package.php + domain files)
        |
        v
Configuration domains
        |
        v
Theme Components
        |
        v
Theme IR
        |
        v
Artifact generation
        |
        v
Generated WordPress theme
~~~

Основные границы ответственности:

- **Application Configuration** задаёт параметры запуска Theme Core.
- **Theme Configuration Package** описывает одну тему.
- **Theme Components** преобразуют конфигурационные домены в рабочие компоненты.
- **Theme IR** формирует итоговую структуру для генерации.
- **Artifacts** создаёт файлы целевой темы.
- **Temforge** подготавливает frontend-ресурсы (например, компилирует SCSS и собирает JavaScript). Theme Core получает уже готовые файлы и не выполняет эту frontend-сборку.

## 2. Запуск сборки

Из корня проекта Theme Core v2:

~~~powershell
php bin/console.php
~~~

Текущий entry point запускает сборку; отдельные CLI-подкоманды и параметры командной строки в нём не реализованы.

Файл конфигурации приложения ищется по пути:

~~~text
<project-root>/config/theme-core.config.php
~~~

Результат сборки записывается в каталог, заданный через **paths.output**, с дополнительным именем каталога по схеме **<package-id>-<architecture>**.

## 3. Конфигурация приложения

Минимальная форма конфигурации:

~~~php
<?php

return [
    'project' => [
        'name' => 'theme-core-v2',
    ],

    'environment' => [
        'debug' => false,
    ],

    'paths' => [
        'output' => [
            'absolute' => 'D:/web/wordpress/wp-content/themes',
        ],
        'bases' => [],
        'cache' => '.cache',
    ],

    'theme' => [
        'packages_path' => 'D:/projects/config-packages',
        'package' => 'my-theme',
        'resource_package' => 'resources',
    ],

    'php_parser' => [
        'format' => 'format_preserving',
    ],

    'logging' => [
        'enabled' => true,
        'path' => 'logs/runtime.log',
    ],

    'diagnostic' => [
        'enabled' => true,
        'path' => 'logs/diagnostic.log',
    ],
];
~~~

### 3.1. Обязательные разделы и поля

| Поле | Назначение |
|---|---|
| **project.name** | Имя проекта; обязательно |
| **theme.packages_path** | Каталог, содержащий конфигурационные пакеты; обязательно |
| **theme.package** | Имя выбранного каталога пакета; обязательно |
| **theme.resource_package** | Корень ресурсов выбранного пакета; по умолчанию **resources** |
| **paths.output** | Корневая директория готовых тем |
| **paths.bases** | Именованные базовые пути для варианта output типа **base** |
| **paths.cache** | Путь cache; по умолчанию **.cache** |
| **environment.debug** | Флаг debug; по умолчанию **false** |
| **php_parser.format** | Способ нормализации PHP-кода; по умолчанию **pretty_print** |
| **logging.enabled**, **logging.path** | Включение логирования и путь журнала |
| **diagnostic.enabled**, **diagnostic.path** | Настройки диагностического журнала |

В схеме приложения обязательны разделы **project**, **theme**, **environment**, **paths**, **php_parser**, **logging** и **diagnostic**. Поля с default получают значения по умолчанию.

### 3.2. Варианты paths.output

Нужно указать ровно один вариант.

**Относительный путь** — разрешается относительно корня проекта Theme Core:

~~~php
'output' => [
    'relative' => 'build/themes',
],
~~~

**Абсолютный путь** — используется без добавления корня проекта:

~~~php
'output' => [
    'absolute' => 'D:/web/wordpress/wp-content/themes',
],
~~~

**Путь относительно именованной базы**:

~~~php
'paths' => [
    'bases' => [
        'wordpress' => '../wordpress',
    ],
    'output' => [
        'base' => 'wordpress',
        'path' => 'wp-content/themes',
    ],
],
~~~

Относительные значения в **paths.bases** разрешаются от корня проекта. Поддерживаются Unix-, Windows- и UNC-формы абсолютных путей.

### 3.3. Пути пакетов и ресурсов

Базы разрешения различаются:

- Относительный **theme.packages_path** разрешается от корня проекта Theme Core.
- Относительный **theme.resource_package** разрешается от физического каталога выбранного пакета.
- Абсолютные значения используются без присоединения базового каталога.

Например, если пакет находится в **D:/projects/lusoria**, а **theme.resource_package** равен **resources**, ресурсный корень будет **D:/projects/lusoria/resources**.

### 3.4. PHP parser

Поддерживаемые значения **php_parser.format**:

- **pretty_print** — печать PHP-кода стандартным pretty printer;
- **format_preserving** — форматирование с сохранением исходного оформления, насколько это позволяет PHP-Parser.

Если PHP-содержимое не разбирается или нормализация завершается ошибкой, исходное содержимое возвращается без нормализации.

## 4. Конфигурационный пакет темы

Каждый пакет — отдельный каталог внутри **theme.packages_path**. Идентификатор пакета — имя каталога, а не значение поля **name** в package.php.

Рекомендуемая структура:

~~~text
my-theme/
├── package.php
├── nodes.php
├── compositions.php
├── assets.php
├── functions.php
├── design-system.php
├── integrations.php
├── static-resources.php
└── resources/
    ├── components/
    ├── assets/
    └── functions/
~~~

Файлы доменов перечисляются в **package.php**. В пакет не требуется включать файл домена, который не используется.

### 4.1. package.php

Пример пакета Classic:

~~~php
<?php

declare(strict_types=1);

return [
    'name' => 'My Theme',
    'description' => 'A WordPress theme generated by Theme Core v2.',
    'version' => '1.0.0',
    'author' => 'Theme Author',
    'text_domain' => 'my-theme',

    'build' => [
        'strict' => true,
        'architectures' => ['classic'],
    ],

    'domains' => [
        'nodes' => 'nodes.php',
        'compositions' => 'compositions.php',
        'assets' => 'assets.php',
        'functions' => 'functions.php',
        'design-systems' => 'design-system.php',
        'integrations' => 'integrations.php',
        'static_resources' => 'static-resources.php',
    ],
];
~~~

Основные поля:

- **name**, **description**, **version**, **author**, **text_domain** — метаданные пакета.
- **build.strict** — строгий режим проверки наличия файлов; по умолчанию **true**.
- **build.architectures** — список архитектур. В текущей реализации он должен содержать ровно одну архитектуру.
- **domains** — соответствие идентификатора домена имени PHP-файла, возвращающего массив.

Архитектуру можно также объявить на верхнем уровне как **architectures**, если **build.architectures** не задано. Предпочтительный вариант — **build.architectures**.

Поддерживаются только **classic** и **block**. Отсутствующая архитектура, пустой список, несколько архитектур или неизвестное значение приводят к ошибке.

### 4.2. Обнаружение пакетов

Theme Core просматривает непосредственные подкаталоги **theme.packages_path**. Каждый такой каталог должен содержать **package.php**, который возвращает PHP-массив.

**Важно:** текущая реализация не пропускает произвольные каталоги без package.php. Если внутри packages_path есть каталог без этого файла, обнаружение пакетов завершается ошибкой. Не размещайте там временные каталоги и другие проекты.

## 5. Домены конфигурации

В текущем bootstrap зарегистрированы следующие идентификаторы доменов:

| Домен | Назначение и состояние |
|---|---|
| **nodes** | Атомарные элементы; участвует в построении дерева шаблонов |
| **compositions** | Составные структуры и дерево шаблонов; основной источник шаблонов |
| **assets** | CSS, JavaScript, шрифты и изображения; ресурсы копируются в тему |
| **functions** | Дополнительный PHP/HTML-код для результирующего functions.php |
| **static_resources** | Копирование файлов без архитектурного подкаталога |
| **design-systems** | Конфигурация Design System; компонент и IR resolver подключены, но валидатор пока заглушка |
| **integrations** | Конфигурация интеграций; компонент и IR resolver подключены, но валидатор пока заглушка |
| **templates** | Конфигурационная модель и компонент существуют, но текущий Templates IR resolver строит шаблоны из compositions, а не из этого домена |
| **entities** | Домен загружается; валидатор-заглушка, обработчик в текущем build pipeline не подключён |
| **queries** | Домен загружается; валидатор-заглушка, обработчик в текущем build pipeline не подключён |
| **workflows** | Домен загружается; валидатор-заглушка, обработчик в текущем build pipeline не подключён |

Наличие класса конфигурации или регистрации домена не означает, что его схема полностью определена или что он формирует выходные файлы. Для **entities**, **queries**, **workflows** и самостоятельного использования **templates** не следует придумывать поля по аналогии с другими доменами: текущая реализация не предоставляет завершённого пользовательского контракта.

В рабочем сценарии генерации страниц в первую очередь используются **nodes** и **compositions**. Для ресурсов темы используются **assets**, **functions** и **static_resources**.

## 6. Nodes — атомарные элементы

Файл **nodes.php** возвращает ассоциативный массив, где ключ — уникальный ID Node.

Пример:

~~~php
<?php

return [
    'site-logo' => [
        'type' => 'common',
        'rendering' => 'inline',
        'resource' => 'site_logo_01',
        'name' => 'Site Logo',
    ],

    'primary-navigation' => [
        'type' => 'navigation',
        'rendering' => 'inline',
        'resource' => 'primary_navigation_01',
        'name' => 'Primary Navigation',
        'function' => [
            'enabled' => true,
            'order' => 30,
        ],
    ],
];
~~~

Используемые поля Node:

- **type** — тип элемента; строка.
- **rendering** — способ представления элемента.
- **resource** — ID ресурса в каталоге resources/components; может отсутствовать в конфигурационной модели.
- **name**, **description** — описательные данные.
- **strategy**, **capabilities**, **metadata** — дополнительные данные модели; отдельный универсальный контракт их поведения в текущей реализации не установлен.
- **function** — Function Requirement для подключения реализации функции ресурса.

ID Node не должен быть пустым или повторяться. Resource ID проверяется как относительный slash-separated идентификатор: пустые сегменты, точки, переходы через **..** и обратные слеши запрещены.

Для Node, который участвует в TemplateTree, указывайте **rendering** явно. Не полагайтесь на отсутствие значения: нижележащая модель TemplateNode требует объект Rendering.

## 7. Compositions — составные структуры

Файл **compositions.php** определяет композиции, из которых Theme Core строит шаблоны. Composition может содержать Nodes и другие Compositions, включая вложенные структуры.

Пример:

~~~php
<?php

return [
    'index' => [
        'type' => 'template',
        'rendering' => 'template',
        'resource' => 'index',
        'children' => [
            [
                'id' => 'header',
                'composition' => 'header',
                'slot' => 1,
            ],
            [
                'id' => 'footer',
                'composition' => 'footer',
                'slot' => 10,
            ],
        ],
    ],

    'header' => [
        'type' => 'layout',
        'rendering' => 'header',
        'resource' => 'header',
        'children' => [
            [
                'id' => 'site-logo',
                'node' => 'site-logo',
                'slot' => 1,
            ],
            [
                'id' => 'primary-navigation',
                'node' => 'primary-navigation',
                'slot' => 2,
            ],
        ],
    ],

    'footer' => [
        'type' => 'layout',
        'rendering' => 'footer',
        'resource' => 'footer',
    ],
];
~~~

Поля Composition:

- **type** — строковый тип композиции.
- **rendering** — значение Rendering.
- **resource** — ID ресурса композиции.
- **children** — дочерние элементы по умолчанию.
- **page_template** — метаданные пользовательского Page Template WordPress; см. раздел 9.
- **destination** — необязательный относительный PHP-путь для Composition с **rendering = template-part**; доступен для Classic.

В коллекцию самостоятельных корневых Template Artifacts попадают только Composition с `rendering` **template**, **header**, **footer** или **sidebar**. Отбор выполняется по Rendering, а не по ID Composition. Поэтому любая самостоятельная Composition с `rendering = header`, `footer` или `sidebar` формирует соответственно стандартный файл **header.php**, **footer.php** или **sidebar.php**, независимо от её ID. Composition с `inline` не становится самостоятельным корневым Template Artifact. Composition с `template-part` также не становится root Template Artifact, но объявляет самостоятельное переиспользуемое определение Template Part. В Classic оно материализуется один раз по своему определению — независимо от количества включений в TemplateTree. Узлы TemplateTree, ссылающиеся на него, формируют только вызовы подключения. При этом root node дерева и самостоятельный root Template Artifact — разные понятия: root node может быть корнем TemplateTree, не становясь отдельным Template Artifact.

Каждый child должен содержать:

- уникальный в пределах родительской композиции **id**;
- ровно одну ссылку: **node** или **composition**;
- необязательный целочисленный **slot**;
- для ссылки на Composition — необязательный **children** для переопределения её дочерних элементов.

Нельзя одновременно задавать **node** и **composition**. Child обязан ссылаться на один из них.

### 7.1. Slots

Ресурс родительского Node/Composition содержит маркеры вида **@slot_1**, **@slot_2** и т. д. Значение поля **slot** у child определяет, в какой маркер будет вставлено его содержимое.

Правила:

- Несколько children с одним номером slot объединяются в одну группу и вставляются в порядке объявления.
- Каждый номер slot должен встречаться в Resource не более одного раза.
- Child без slot не может быть корректно размещён и вызывает диагностическую ошибку.
- Если child назначен в отсутствующий slot, child не материализуется в другом месте; регистрируется ошибка для группы.
- Неиспользуемые маркеры удаляются из результата. В строгом режиме для них регистрируется ошибка; в мягком режиме — без этой диагностики.
- Child не перемещается автоматически в первый свободный slot и не вставляется вне маркера.

### 7.2. Default children и overrides

Composition может объявить собственные **children** по умолчанию. При использовании этой Composition в другой Composition можно передать собственный **children**.

Override заменяет группу default children с тем же номером slot. Группы override для slot, отсутствующих в defaults, добавляются в конец в порядке объявления. Это не полная замена всей структуры Composition.

## 8. Rendering

Все допустимые строковые значения определены в Enum **Rendering**:

~~~text
inline
template
header
footer
sidebar
search-form
template-part
comments
~~~

Это полный перечень значений Enum, но не все значения имеют законченный специальный обработчик в обеих архитектурах.

| Значение | Classic | Block |
|---|---|---|
| **inline** | Вставляет содержимое Resource непосредственно в родительский шаблон | Resource-backed содержимое вставляется в шаблон |
| **template** | Используется для корневой Composition, формирующей PHP template | Resource корневого шаблона материализуется в HTML template |
| **header** | Для дочернего элемента выводит **get_header()**; самостоятельная Composition с Rendering **header** создаёт **header.php** независимо от ID | Для элемента с Resource создаёт template-part ссылку и отдельный файл части темы |
| **footer** | Для дочернего элемента выводит **get_footer()**; самостоятельная Composition с Rendering **footer** создаёт **footer.php** независимо от ID | Для элемента с Resource создаёт template-part ссылку и отдельный файл части темы |
| **sidebar** | Для дочернего элемента выводит **get_sidebar()**; самостоятельная Composition с Rendering **sidebar** создаёт **sidebar.php** независимо от ID | Для элемента с Resource создаёт template-part ссылку |
| **template-part** | Определение Node или Composition создаёт один PHP template part; каждое вхождение в TemplateTree создаёт вызов **get_template_part()** | Создаёт блоковую template-part ссылку и отдельный HTML-файл |
| **search-form** | При наличии Resource создаёт **searchform.php**; родитель использует **get_search_form()** | Отдельной специальной семантики нет |
| **comments** | При наличии Resource создаёт **comments.php**; родитель использует **comments_template()** | Отдельной специальной семантики нет |

Практические рекомендации:

- Для корневой Composition, представляющей PHP/HTML template, используйте **template**.
- Для обычного Node, содержимое которого должно вставляться в Resource родителя, используйте **inline**.
- Для стандартных частей Classic Theme используйте **header**, **footer** и **sidebar** в соответствии с их WordPress-семантикой.
- Для отдельной переиспользуемой части Classic-шаблона используйте **template-part**. Файл создаётся один раз при обработке определения Node или Composition, даже если часть нигде не используется. Каждое включение в TemplateTree добавляет только вызов **get_template_part()**; повторное использование не создаёт копий файла.
- Для Classic-поиска используйте **search-form**: при наличии Resource дочерний элемент генерирует **searchform.php**; без Resource специальный файл не создаётся, но родительский вызов **get_search_form()** сохраняется, чтобы WordPress мог использовать fallback.
- Для комментариев используйте **comments**: при наличии Resource дочерний элемент генерирует **comments.php**; без Resource специальный файл не создаётся, но родительский вызов **comments_template()** сохраняется, чтобы WordPress мог использовать fallback.

### 8.1. destination для Classic template-part

Поле **destination** можно указать в определении Composition с **rendering = template-part**:

~~~php
    'tlx-row' => [
        'type' => 'layout',
        'rendering' => 'template-part',
        'resource' => 'sections/tlx-row',
        'destination' => 'template-parts/layout/tlx-row.php',
    ],
~~~

- Путь задаётся относительно корня результирующей темы.
- Допускаются только относительные POSIX-пути с расширением **.php**; абсолютные пути, обратные слеши и traversal-сегменты запрещены.
- Файл создаётся один раз при обработке определения Composition, независимо от числа его включений в TemplateTree.
- Каждое включение Composition в TemplateTree формирует вызов по тому же пути без расширения **.php**: **get_template_part('template-parts/layout/tlx-row')**. Повторные включения не создают повторных файлов.
- Если **destination** не указан, путь определяется по **type** и **resource**.
- Для Node с **rendering = template-part** пользовательский **destination** не предусмотрен: используется путь по **type** и **resource**.
- Значение поддерживается Classic-архитектурой; Block-поведение не изменяется.

Указывайте Rendering явно у Nodes и Compositions, участвующих в TemplateTree. Хотя некоторые промежуточные классы допускают null, TemplateNode требует непустой Rendering.

## 9. WordPress Page Templates

Composition может объявить **page_template** только при одновременных условиях:

- **type** равен **template**;
- **rendering** равен **template**.

Пример:

~~~php
'page-full-width' => [
    'type' => 'template',
    'rendering' => 'template',
    'resource' => 'page/full-width',
    'page_template' => [
        'name' => 'Full Width',
        'file' => 'page-templates/full-width.php',
    ],
],
~~~

- **name** — непустое однострочное имя WordPress template.
- **file** — относительный PHP-путь внутри **page-templates/**.
- Дублирующиеся назначения файлов запрещены без учёта регистра.
- Абсолютные пути и выход за пределы page-templates запрещены.
- Генератор добавляет PHP-комментарий **Template Name** в начало файла.
- Page Templates поддерживаются только архитектурой **classic**. Block generator явно отклоняет Composition с **page_template**.

## 10. Resource-файлы компонентов

Для Node и Composition Resource ID разрешается относительно корня **theme.resource_package**:

~~~text
resources/
└── components/
    ├── index/
    │   └── classic.php
    ├── header/
    │   └── classic.php
    ├── site_logo_01/
    │   └── classic.php
    └── primary_navigation_01/
        └── classic.php
~~~

Для Block архитектуры вместо **classic.php** используется **block.html**.

Фактический путь:

~~~text
<resource-root>/components/<resource-id>/classic.php
<resource-root>/components/<resource-id>/block.html
~~~

Resource ID может содержать вложенные сегменты, например **page/full-width**. Каждый сегмент должен соответствовать разрешённому формату идентификатора.

Theme Core проверяет наличие реализации выбранной архитектуры. Он не переключается автоматически на Resource другой архитектуры.

## 11. Assets

Файл **assets.php** объявляет готовые ресурсы темы: **style**, **script**, **font**, **image**.

Пример:

~~~php
<?php

return [
    'styles' => [
        'theme-style' => [
            'type' => 'style',
            'name' => 'Theme Styles',
            'resource' => [
                'path' => 'assets/style/theme',
                'files' => ['style.css'],
            ],
            'dest_path' => 'assets/css/style.css',
            'dependencies' => [],
            'configuration' => [
                'handle' => 'theme-style',
                'enqueue' => true,
            ],
            'function' => [
                'enabled' => true,
                'order' => 30,
            ],
        ],
    ],
];
~~~

Структура Asset:

- **type** — один из **style**, **script**, **font**, **image**.
- **name** — отображаемое имя.
- **resource.path** — общая директория исходных файлов Asset внутри **resources**.
- **resource.files** — список исходных файлов; каждый элемент может быть строкой либо массивом с **path** и **dest_path**.
- **dest_path** — путь назначения для одиночного файла.
- **dependencies** — ID зависимых Assets.
- **configuration** — дополнительные данные для последующих обработчиков.
- **function** — необязательное требование на включение функции регистрации/подключения.

Физический путь Asset:

~~~text
resources/assets/<resource.path>/<architecture>/<file>
~~~

Например, для Classic:

~~~text
resources/assets/style/theme/classic/style.css
~~~

### 11.1. Правила файлов и destination

- Каждый Asset должен содержать хотя бы один файл.
- Для одиночного файла destination можно указать либо в Asset через **dest_path**, либо у элемента **files[].dest_path**. Оба варианта одновременно запрещены.
- Для нескольких файлов **dest_path** указывается у каждого файла; Asset-level **dest_path** запрещён.
- Пути источников и назначения должны быть относительными POSIX-путями с разделителем **/**.
- Абсолютные пути, обратные слеши, пустые сегменты, **.** и **..** запрещены.
- ID Asset должны быть непустыми и уникальными.
- Конфликты destination проверяются по всему домену без учёта регистра.

### 11.2. Dependencies

**dependencies** содержит ID других Assets. Зависимости обрабатываются на этапе Theme IR Resolution, а не AssetsValidator. Валидатор конфигурации не проверяет ID зависимостей, циклы, самозависимость, дубли и совместимость типов.

При мягком режиме отсутствующий Asset исключается вместе с Assets, которые зависят от него.

### 11.3. Function Requirement у Asset

Если **function.enabled** равно **true**:

- **resource.path** должен начинаться с **assets/**;
- **function.order** должен быть в диапазоне от 0 до 100;
- реализация должна существовать в архитектурной директории Asset.

Для Classic имя файла реализации — **function.classic.php**; для Block — **function.block.php**. Он располагается рядом с файлами Asset в архитектурной директории.

## 12. Functions

Домен **functions** объявляет самостоятельные фрагменты, которые объединяются в результирующий **functions.php**.

Пример:

~~~php
<?php

return [
    'helpers' => [
        'type' => 'helper',
        'resource' => 'helpers',
        'name' => 'Theme Helpers',
        'configuration' => [
            'order' => 5,
        ],
    ],

    'setup' => [
        'type' => 'setup',
        'resource' => 'theme_setup',
        'name' => 'Theme Setup',
        'configuration' => [
            'order' => 10,
        ],
    ],
];
~~~

Для Classic ожидается файл:

~~~text
resources/functions/<resource>/<resource>.classic.php
~~~

Для Block:

~~~text
resources/functions/<resource>/<resource>.block.html
~~~

Фрагменты сортируются по **configuration.order**. Валидатор проверяет непустые и уникальные ID, а также непустые **type** и **resource**. Полная схема **configuration** и диапазон допустимых значений order не закреплены валидатором.

Не путайте этот домен с полем **function** у Node или Asset: это отдельный механизм Function Requirement, который подключает реализацию функции конкретного ресурса.

## 13. Static Resources

Домен **static_resources** предназначен для копирования файлов, которые не являются архитектурными представлениями Node/Composition или Assets.

Форма записи:

~~~php
<?php

return [
    'theme-preview' => [
        'resource' => 'assets/theme-preview',
        'files' => [
            [
                'source' => 'screenshot.png',
                'destination' => 'screenshot.png',
            ],
        ],
    ],
];
~~~

Исходный файл читается из:

~~~text
resources/<resource>/<source>
~~~

Файл записывается в указанное **destination** относительно корня создаваемой темы. Архитектурный сегмент **classic** или **block** для этого домена не добавляется.

ID должны быть непустыми и уникальными. **files** должен содержать хотя бы один файл. Пути источника, resource и назначения должны быть относительными POSIX-путями без traversal-сегментов. Destination должны быть уникальными без учёта регистра.

## 14. Strict и soft build

Параметр задаётся в **package.php**:

~~~php
'build' => [
    'strict' => true,
    'architectures' => ['classic'],
],
~~~

**strict = true** (значение по умолчанию):

- отсутствие обязательного Resource-файла приводит к диагностической ошибке и прерыванию соответствующей операции;
- сборка не должна молча подменять отсутствующий ресурс другой архитектурой или фиктивным содержимым.

**strict = false**:

- отсутствующие файлы Assets, Composition, Node и Function, проверяемые на этапе подготовки Theme Components, обрабатываются как Warning;
- недоступные элементы исключаются из сборки;
- для Assets транзитивно исключаются зависимые Assets;
- неиспользуемые slot-маркеры удаляются без соответствующей ошибки.

**Ограничение:** Static Resources не проверяются этим этапом подготовки. Их чтение выполняется StaticResourceReader, который выбрасывает ошибку при отсутствии файла независимо от build.strict.

Soft mode не превращает ошибки чтения существующего файла, ошибки конфигурации и ошибки модели зависимостей в предупреждения. Это не режим игнорирования любых ошибок.

## 15. Результирующая структура темы

### Classic

- шаблоны создаются как PHP-файлы в корне темы;
- стандартные идентификаторы **header**, **footer**, **sidebar** направляются в **header.php**, **footer.php**, **sidebar.php**;
- каждое определение Node или Composition с **template-part** создаёт один PHP-файл в **template-parts/** по типу и Resource; для Composition путь можно переопределить через **destination**; включения в TemplateTree создают только вызовы **get_template_part()**;
- Page Templates создаются под **page-templates/**;
- Assets копируются по указанным destination;
- функции объединяются в **functions.php**;
- CSS metadata записывается в **style.css**.

Поддерживаемые каталоги Classic template parts:

| type | Каталог |
|---|---|
| **layout** | template-parts/layout |
| **post** | template-parts/post |
| **page** | template-parts/page |
| **product** | template-parts/product |
| **navigation** | template-parts/navigation |
| **form** | template-parts/forms |
| **common** | template-parts/common |

Для Classic template-part значение **type** должно входить в этот список.

### Block

- шаблоны создаются в **templates/<id>.html**;
- template parts создаются в **parts/<slug>.html**;
- Page Templates через **page_template** не поддерживаются;
- Assets и функции используют архитектурные реализации Block.

Пакет обязан выбрать одну архитектуру. Theme Core не генерирует одновременно Classic и Block из одного package.php в рамках одной сборки.

## 16. Совместная работа с Temforge

Theme Core v2 не компилирует SCSS и не собирает frontend JavaScript. Рекомендуемый процесс:

1. Подготовить конфигурационный пакет и Resource source files.
2. Выполнить frontend build через Temforge.
3. Убедиться, что готовые CSS/JS-файлы появились в путях, указанных в **assets.php**.
4. Настроить **theme.packages_path**, **theme.package** и **theme.resource_package** в Theme Core.
5. Запустить **php bin/console.php** из корня Theme Core.
6. Проверить Build Status, диагностический вывод и файлы результирующей темы.

Starter package **tc2-conf-package** в Temforge демонстрирует этот двухэтапный процесс. Команда создания шаблона пакета копирует заготовку, но сама по себе не устанавливает npm-зависимости и не выполняет обе сборки.

## 17. Диагностика и типичные причины ошибок

Проверяйте в следующем порядке:

1. Существует ли **config/theme-core.config.php** в корне проекта Theme Core.
2. Существует ли **theme.packages_path** и содержит ли каждый его непосредственный подкаталог **package.php**.
3. Совпадает ли **theme.package** с именем каталога выбранного пакета.
4. Объявлена ли ровно одна поддерживаемая архитектура.
5. Все ли файлы, перечисленные в **package.php → domains**, существуют и возвращают массив.
6. Все ли ID Nodes и Compositions существуют и корректно связаны.
7. Указан ли Rendering у каждого Node и Composition, участвующего в TemplateTree.
8. Существуют ли Resource-файлы именно для выбранной архитектуры.
9. Существуют ли все **@slot_N**, на которые ссылаются children.
10. Корректны ли Assets source/destination и их зависимости.
11. Были ли frontend Assets предварительно собраны Temforge.

Система диагностики сообщает контекст ошибки, включая шаблон, Node/Composition, Resource и архитектуру там, где это применимо.

## 18. Ограничения текущей реализации

Следующие моменты важно учитывать при проектировании пакета:

- Произвольный **destination** для **template-part** поддерживается только в Classic-архитектуре. Для Block используется прежняя модель **parts/<slug>.html**.
- **templates** как отдельный конфигурационный домен не является текущим источником генерируемых шаблонов: TemplatesThemeIrResolver строит Templates IR из Compositions.
- **entities**, **queries**, **workflows** загружаются, но их валидаторы являются заглушками и обработчики не подключены в текущем build pipeline.
- Валидаторы **design-systems** и **integrations** также являются заглушками. Наличие их компонентов/resolver не означает завершённый пользовательский контракт.
- **PackageValidator** пока не реализует отдельную проверку метаданных пакета.
- Отсутствующий package.php в любом непосредственном подкаталоге packages_path приводит к ошибке обнаружения.
- Для Page Templates поддерживается только Classic.
- Theme Core использует готовые Assets; frontend compilation остаётся ответственностью Temforge или другого внешнего инструмента.

При изменении этих возможностей руководство следует обновлять вместе с кодом и тестами.

## 19. Основные файлы реализации

| Область | Основные файлы |
|---|---|
| Конфигурация приложения | **core/Configuration/ConfigurationSchema.php**, **ConfigurationNormalizer.php**, **ConfigurationValidator.php** |
| Обнаружение пакетов | **core/ThemeConfiguration/FilesystemPackageDiscovery.php**, **SelectedPackageProvider.php**, **PackageLoader.php** |
| Nodes и Compositions | **core/ThemeConfiguration/Domains/Nodes/**, **core/ThemeConfiguration/Domains/Compositions/** |
| Сборка Components | **core/ThemeComponents/Domains/Nodes/**, **core/ThemeComponents/Domains/Compositions/** |
| Rendering | **core/ThemeComponents/Domains/Rendering/Rendering.php** |
| Дерево шаблонов | **core/ThemeIR/Domains/Templates/TemplateTreeBuilder.php** |
| Материализация шаблонов | **core/Artifacts/Templates/** |
| Assets | **core/ThemeConfiguration/Domains/Assets/**, **core/Artifacts/Assets/** |
| Functions | **core/ThemeConfiguration/Domains/Functions/**, **core/Artifacts/Functions/** |
| Static Resources | **core/ThemeConfiguration/Domains/StaticResources/**, **core/Artifacts/StaticResources/** |
| Полный build pipeline | **core/bootstrap/application.php** |
| Запуск | **bin/console.php** |

При расхождении между этим руководством, архитектурными черновиками и кодом приоритет имеет фактическое поведение исходного кода и покрывающих его тестов.

## 20. Форматирование сгенерированной темы

Этап `FormatThemeStage` может запускать внешние инструменты форматирования
сгенерированной темы. Для запуска внешних процессов используется
`ExternalProcessRunner`: по умолчанию успешным считается только код завершения
`0`, а formatter может явно задать дополнительные допустимые коды, если CLI
инструмента определяет их как штатный результат.

Для PHP_CodeSniffer 3.x `PhpcbfThemeFormatter` допускает коды `0` и `1`:
код `1` означает, что все найденные автоматически исправляемые нарушения
успешно исправлены. Коды `2` (не все исправляемые нарушения удалось исправить)
и `3` (ошибка обработки) приводят к ошибке этапа сборки.

Это не означает, что после PHPCBF гарантированно не осталось нарушений
стандарта: PHPCBF исправляет только поддерживаемые автоматические исправления.
Для отдельной проверки полного соответствия стандарту используется PHPCS.

## 21. Диагностика выполнения форматтеров

Этап `FormatThemeStage` записывает диагностические события через
`DiagnosticsService`, зарегистрированный в Application Context. Для каждого
форматтера в диагностическом отчёте появляются:

- `INFO` — начало выполнения с именем форматтера;
- `INFO` — успешное завершение после возврата `format()`;
- `ERROR` — исключение во время выполнения, с именем форматтера и текстом
  ошибки.

Имя форматтера и пути генерируемых тем сохраняются в metadata события.
Отсутствие сообщения об успешном завершении не следует трактовать как
доказательство того, что форматтер не запускался: при ошибке будет записано
событие `started` и затем `failed`. Если нет ни одного события форматтера,
следует проверить, включён ли `FormatThemeStage` в build pipeline.

Диагностические события отображаются в итоговом диагностическом отчёте сборки,
а не отдельными сообщениями непосредственно в момент запуска процесса.
