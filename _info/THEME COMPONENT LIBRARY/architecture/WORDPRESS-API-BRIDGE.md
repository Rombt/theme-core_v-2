# WordPress host bridge — Component Library Catalog API

## Назначение

Этот документ фиксирует узкий integration contract между уже инициализированным Theme Core v2 runtime и необязательным WordPress-плагином Theme Component Library.

Плагин является потребителем API. Он не загружает `package.php`, не читает descriptors, не ищет package paths и не создаёт второй Core runtime.

## WordPress filter contract

- **Hook:** `theme_core/component_library_catalog`
- **Input:** `null` (или ранее переданное значение filter chain).
- **Output:** экземпляр `Rombt\ThemeCore\ComponentLibrary\ComponentLibraryCatalog`; если Catalog недоступен, вернуть входное значение без изменений.
- **Catalog contract:** read-only `all()`, `find($packageId, $libraryId)`, `diagnostics()`.
- **Identity:** Package ID + Library ID; одинаковый Library ID в разных пакетах не является конфликтом.

Пример регистрации на стороне WordPress host integration:

```php
add_filter(
    'theme_core/component_library_catalog',
    static function ($catalog) use ($initializedCatalog) {
        if ($catalog !== null) {
            return $catalog;
        }

        return $initializedCatalog instanceof \\Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryCatalog
            ? $initializedCatalog
            : null;
    },
);
```

`$initializedCatalog` должен быть получен из уже работающего Core Composition service container:

```php
$compositionRuntime->services()->get(
    \\Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryCatalog::class,
);
```

Это пример контракта, а не готовый bootstrap. Host integration обязана владеть lifecycle и передать готовый объект. Нельзя включать `core/Bootstrap/application.php` в WordPress request: текущий entry point выполняет Core build workflow и не является лёгким WordPress runtime provider.

## Проверка совместимости

Плагин проверяет:
1. загружен ли Core interface через Composer autoloader;
2. возвращает ли filter объект, реализующий этот interface.

Невалидный ответ рассматривается как недоступный API. Плагин показывает non-fatal Admin notice и не пытается исправлять конфигурацию или загружать пакеты.

## Текущий статус

Consumer side и filter contract реализованы в Stage 5 plugin. Producer side — host bridge, который получает Catalog из уже созданного Composition runtime и регистрирует filter, — пока отсутствует. До его реализации live WordPress API integration не считается завершённой.
