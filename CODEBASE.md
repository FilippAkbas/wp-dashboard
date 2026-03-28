# CODEBASE.md — Документация по реализованным функциям

Этот файл описывает что уже реализовано в дашборде, архитектуру решений и как добавлять новое.
Читать перед началом работы с проектом.

---

## Как запускать и собирать

```bash
# Запуск дашборда
cd /opt/dashboard
sudo docker compose up -d

# Сборка фронтенда (Node 18 на хосте не подходит — нужен Node 20)
sudo docker run --rm -v /opt/dashboard:/app -w /app node:20-alpine sh -c "npm run build"

# Миграции
sudo docker exec dashboard php artisan migrate --force

# Просмотр логов
sudo docker logs dashboard -f

# Перезапуск после изменений в app/, config/, routes/
sudo docker restart dashboard
```

> `app/`, `config/`, `routes/`, `resources/views/` смонтированы как bind-mount (read-only) — изменения
> подхватываются после `docker restart dashboard`. Фронтенд (`public/build/`) тоже bind-mount — нужна пересборка.

---

## Структура приложения

```
app/
├── Http/Controllers/
│   ├── SiteController.php          # CRUD сайтов, start/stop, cache, wp-login
│   └── SiteSettingController.php   # Глобальные настройки сайтов из дашборда
├── Models/
│   ├── User.php
│   └── SiteSetting.php             # Хранит переопределения настроек (domain+key+value)
└── Services/
    ├── SiteService.php             # Основная бизнес-логика управления сайтами
    ├── SiteSettingsService.php     # Логика настроек + синхронизация в WordPress
    ├── DockerService.php           # Обёртка над Docker CLI
    └── CloudflareService.php       # Опциональная интеграция с Cloudflare

resources/js/
├── Pages/
│   ├── Auth/Login.vue
│   └── Sites/Index.vue             # Главная страница со списком сайтов
├── Components/
│   ├── SiteCard.vue                # Карточка сайта с кнопками управления
│   ├── CreateSiteModal.vue         # Модалка создания сайта
│   ├── SiteSettingsModal.vue       # Модалка глобальных настроек сайта
│   └── ActionButton.vue            # Переиспользуемая кнопка (variants: primary/secondary/success/warning/danger)
└── Layouts/
    └── AppLayout.vue               # Обёртка с навбаром и flash-сообщениями

database/
├── database.sqlite                 # SQLite БД дашборда
└── migrations/
    └── ..._create_site_settings_table.php
```

---

## Маршруты (routes/web.php)

| Метод | URL | Действие |
|-------|-----|----------|
| GET | `/sites` | Список всех сайтов |
| POST | `/sites` | Создать сайт |
| DELETE | `/sites/{domain}` | Удалить сайт (с бэкапом БД) |
| POST | `/sites/{domain}/start` | Запустить контейнеры |
| POST | `/sites/{domain}/stop` | Остановить контейнеры |
| POST | `/sites/{domain}/clear-cache` | Очистить кэш (Nginx + Redis + OPcache + Cloudflare) |
| GET | `/sites/{domain}/wp-login` | Одноразовая ссылка в WP Admin |
| POST | `/sites/{domain}/settings` | Сохранить глобальные настройки |

---

## Функция: Глобальные настройки сайтов

### Зачем
Некоторые настройки (например, индексация) на сайте управляются через ACF-поля.
Дашборд позволяет задать принудительное переопределение — оно имеет **высший приоритет** над ACF,
темой и любыми плагинами SEO.

### Как работает (3 слоя)

```
Дашборд (SQLite: site_settings)
    ↓  saveSettings() → syncToWordPress()
WordPress option: _dashboard_settings (JSON)
    ↓  читает MU-plugin
mu-plugins/dashboard-settings.php
    ↓  хуки с приоритетом PHP_INT_MAX
Итоговый вывод на сайте
```

1. **SQLite** — таблица `site_settings` (domain, key, value). Хранит только переопределения (не default-значения).
2. **Синхронизация** — `SiteSettingsService::syncToWordPress()` запускает PHP внутри WP-контейнера через `docker exec`, пишет настройки в `wp_options` как JSON.
3. **MU-plugin** — `dashboard-settings.php` устанавливается автоматически при первом сохранении настроек. Подключается через хуки с `PHP_INT_MAX` приоритетом.

### Модель SiteSetting

```php
SiteSetting::forDomain($domain);          // array key => value
SiteSetting::set($domain, $key, $value);  // upsert
SiteSetting::remove($domain, $key);       // удалить (вернуть к default)
```

### Добавить новую настройку

1. В `SiteSettingsService::SETTINGS_SCHEMA` добавить ключ:
```php
'my_setting' => [
    'label'   => 'Название',
    'values'  => ['inherit' => '...', 'option_a' => '...'],
    'default' => 'inherit',
],
```

2. В MU-plugin (`ensureSettingsPlugin()`) добавить обработчик для нового ключа.

3. В `SiteSettingsModal.vue` добавить UI-блок (по аналогии с блоком Indexing).

### Текущие настройки

| Ключ | Значения | Описание |
|------|----------|----------|
| `indexing` | `inherit` / `index` / `noindex` | Управление robots meta-тегом |

При `indexing = noindex` — MU-plugin переопределяет: `wp_robots`, `wpseo_robots` (Yoast), `rank_math/frontend/robots` (Rank Math), убирает стандартный WordPress robots из `wp_head` и добавляет свой тег с `PHP_INT_MAX`.

---

## SiteService — ключевые методы

| Метод | Что делает |
|-------|------------|
| `all()` | Сканирует `/opt/wordpress/sites/`, читает `.info`-файлы, добавляет статусы контейнеров и `dashboard_settings` |
| `create($domain)` | Запускает `scripts/site-create.sh` |
| `delete($domain)` | Останавливает контейнеры → бэкап БД → DROP DATABASE → удаление volumes и файлов |
| `clearCache($domain)` | `scripts/cache-clear.sh` + Cloudflare API |
| `getWpLoginUrl($domain)` | Устанавливает MU-plugin автологина, создаёт одноразовый токен в `wp_options`, возвращает ссылку `?_dbl={token}` |

### MU-plugins, которые дашборд устанавливает автоматически

| Файл в контейнере | Устанавливает | Назначение |
|-------------------|---------------|------------|
| `mu-plugins/dashboard-autologin.php` | `SiteService::ensureAutoLoginPlugin()` | Одноразовый вход в WP Admin |
| `mu-plugins/dashboard-settings.php` | `SiteSettingsService::ensureSettingsPlugin()` | Применение глобальных настроек |

Оба устанавливаются через `docker exec` + `base64 encode/decode` (контейнер не имеет доступа к хосту напрямую).

---

## DockerService — паттерны

```php
// Выполнить команду в контейнере
$this->docker->exec('{site}-wp', 'wp --allow-root option get blogname');

// Запустить PHP-код в WP-контейнере (через tmp-файл)
// Используется в SiteService::runPhpInWpContainer() и SiteSettingsService
$encoded = base64_encode($phpCode);
docker exec {site}-wp sh -c 'printf "%s" {encoded} | base64 -d > /tmp/x.php && php /tmp/x.php; rm -f /tmp/x.php'
```

---

## Фронтенд — паттерны

### Загрузочные состояния в Index.vue
```js
// loadingMap[domain] = 'start' | 'stop' | 'cache' | 'delete' | null
// SiteCard получает :loading="loadingMap[site.domain]" и проверяет loading === 'stop' и т.д.
```

### Открытие модалки настроек
```js
// Index.vue → handleOpenSettings(domain) → settingsModal.value = { domain, currentSettings }
// SiteSettingsModal читает currentSettings и сразу показывает текущие значения
```

### Индикатор активных переопределений
В `SiteCard.vue` кнопка "Настройки" получает `ring-1 ring-amber-500` если у сайта есть
хотя бы одно активное переопределение (`dashboard_settings` содержит не-inherit значения).

---

## База данных (SQLite)

Файл: `/opt/dashboard/database/database.sqlite`

Таблицы:
- `users` — единственный admin-пользователь
- `site_settings` — переопределения настроек (domain, key, value)
- `cache`, `jobs`, `sessions` — стандартные Laravel таблицы

Сайты **не хранятся** в SQLite — они читаются из файловой системы (`/opt/wordpress/sites/*/. info`).

---

## Конфигурация WordPress (config/wordpress.php)

Берёт значения из `.env`:

| Параметр | ENV-переменная | Описание |
|----------|----------------|----------|
| `root` | `WP_ROOT` | Путь к WordPress-инфраструктуре (default: `/opt/wordpress`) |
| `db_root_password` | `WP_DB_ROOT_PASSWORD` | Пароль root MariaDB |
| `db_password` | `WP_DB_PASSWORD` | Пароль wp_user |
| `admin_path` | `WP_ADMIN_PATH` | Путь к WP Admin (default: `/wp-admin`) |
| `cf_token` | `CLOUDFLARE_API_TOKEN` | Опционально |
| `cf_zone_id` | `CLOUDFLARE_ZONE_ID` | Опционально |
