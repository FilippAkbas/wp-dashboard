# CLAUDE.md — WordPress Dashboard Project

## What is this project

Admin dashboard (Laravel 11 + Vue 3 + Inertia.js + Tailwind CSS) for managing WordPress sites running in Docker containers on this server.

## Server context

- **OS**: Ubuntu 24.04 LTS
- **IP**: 87.106.200.202
- **User**: dropadmin (sudo)
- **SSH port**: 56312

## Current infrastructure

All WordPress infrastructure lives in `/opt/wordpress/`:

```
/opt/wordpress/
├── docker-compose.yml              # Infrastructure: traefik, mariadb, redis
├── .env                            # DB passwords, ACME_EMAIL
├── traefik/
│   ├── traefik.yml                 # Traefik config (file provider, NO docker provider)
│   ├── dynamic/                    # Site configs auto-loaded by Traefik
│   │   ├── middlewares.yml         # Security headers, rate limit, gzip
│   │   └── 888starzkasyno.yml     # Example site routing config
│   ├── acme.json                   # SSL certificates
│   └── logs/
├── nginx/templates/default.conf.template   # Nginx template with FastCGI cache
├── php/                            # opcache.ini, uploads.ini, php-fpm-pool.conf
├── mariadb/conf.d/optimized.cnf
├── redis/redis.conf
├── sites/                          # Each site is a subdirectory
│   └── 888starzkasyno.com/
│       ├── docker-compose.yml      # Site-specific compose (wp + nginx containers)
│       ├── wp-content/             # WordPress content
│       └── .info                   # Metadata: domain, db_name, redis_db
├── scripts/                        # Shell scripts for site management
└── themes/                         # Master themes (for future sync)
```

## Docker architecture

### Networks
- `proxy` — external bridge (traefik ↔ nginx containers)
- `backend` — internal bridge, no internet (wp ↔ mariadb ↔ redis)

### Infrastructure containers (always running)
- `traefik` (traefik:v3.3) — reverse proxy, SSL, routing via file provider
- `mariadb` (mariadb:11.4) — single instance, separate DB per site
- `redis` (redis:7-alpine) — object cache, separate DB number per site

### Per-site containers
- `{site-name}-wp` (wordpress:6.7-php8.3-fpm-alpine) — PHP-FPM
- `{site-name}-nginx` (nginx:1.27-alpine) — web server with FastCGI cache

Site name = domain with dots replaced by dashes. Example: `888starzkasyno.com` → `888starzkasyno-com`

### Traefik routing
Traefik uses FILE provider (not Docker provider). Each site has a YAML config in `/opt/wordpress/traefik/dynamic/`:

```yaml
http:
  routers:
    {site-name}:
      rule: "Host(`domain.com`,`www.domain.com`)"
      entryPoints: [websecure]
      middlewares: [security-headers, gzip-compress]
      service: {site-name}
      tls:
        certResolver: letsencrypt
  services:
    {site-name}:
      loadBalancer:
        servers:
          - url: "http://{site-name}-nginx:80"
```

## MariaDB access

```bash
# Root access
docker exec -it mariadb mariadb -uroot -p"$(grep MYSQL_ROOT_PASSWORD /opt/wordpress/.env | cut -d= -f2)"

# Each site has DB named: {site_name_with_underscores}_db
# User: wp_user (password in /opt/wordpress/.env)
```

## Redis

Each site uses a separate Redis DB number (0, 1, 2...) with prefix `{site-name}:`

```bash
docker exec redis redis-cli INFO keyspace
docker exec redis redis-cli -n 0 FLUSHDB    # Flush specific DB
```

## Cache layers (order of clearing)

1. **Nginx FastCGI**: `docker exec {site}-nginx sh -c "rm -rf /var/run/nginx-cache/*"`
2. **Redis**: `docker exec redis redis-cli -n {db_number} FLUSHDB`
3. **OPcache**: `docker exec {site}-wp kill -USR2 1`
4. **Cloudflare**: API call to `POST /zones/{zone_id}/purge_cache`

## What the dashboard needs to do

### Core features (Phase 1)
1. **Site list** — show all sites with status (running/stopped), domain, containers
2. **Create site** — domain input → create DB, docker-compose, traefik config, start containers
3. **Delete site** — stop containers, remove DB, remove files (with backup)
4. **Start/Stop site** — docker compose up/down for site
5. **WP Admin auto-login** — generate one-time token, redirect to wp-admin
6. **Clear cache** — one button: nginx + redis + opcache + cloudflare

### Phase 2
7. **Theme management** — install/activate themes
8. **Cloudflare integration** — API for cache purge, zone management

### Phase 3 (Master → Copy system)
9. **Site groups** — master site + copy sites
10. **Sync** — shared volumes for themes/plugins, DB options sync
11. **Overrides** — per-copy customization (SEO meta, title, description, logo)

## Dashboard technical decisions

- **Framework**: Laravel 11 + Vue 3 + Inertia.js + Tailwind CSS
- **DB**: SQLite (at /opt/dashboard/database/database.sqlite)
- **Access**: `http://87.106.200.202:8080` (UFW whitelist only admin IP)
- **Auth**: email + password (single admin user)
- **Docker management**: exec commands via shell (not Docker API SDK)
- **Location**: `/opt/dashboard/`

## How to execute docker commands from Laravel

Use Process facade (Laravel 11):

```php
use Illuminate\Support\Facades\Process;

// Run docker command
$result = Process::run('docker exec mariadb mariadb -uroot -p"password" -e "SHOW DATABASES"');
$output = $result->output();

// With timeout
$result = Process::timeout(30)->run("docker compose -f /opt/wordpress/sites/{$domain}/docker-compose.yml up -d");
```

## WP-CLI in containers

```bash
docker exec {site-name}-wp wp option get blogname
docker exec {site-name}-wp wp plugin list --format=json
docker exec {site-name}-wp wp theme list --format=json
docker exec {site-name}-wp wp user list --format=json
```

## Important constraints

- Traefik uses FILE provider — when adding/removing sites, create/delete YAML in `/opt/wordpress/traefik/dynamic/`
- MariaDB command is `mariadb` not `mysql` (MariaDB 11.4)
- All docker commands need `sudo` or user must be in docker group
- Site compose files use `--env-file /opt/wordpress/.env`
- PHP-FPM pool config must include `slowlog = /proc/self/fd/2` when using `request_slowlog_timeout`
- Nginx cache is tmpfs volume (RAM-based, 256MB per site)

## Getting started

```bash
cd /opt/dashboard
# Laravel should be installed here
# Run: php artisan serve --host=0.0.0.0 --port=8080
```
