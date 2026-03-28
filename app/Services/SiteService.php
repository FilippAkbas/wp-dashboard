<?php

namespace App\Services;

use App\Models\SiteClone;
use App\Models\SiteOverride;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

class SiteService
{
    public function __construct(private DockerService $docker) {}

    public function all(): array
    {
        $wpRoot = config('wordpress.root');
        $sitesPath = "{$wpRoot}/sites";

        if (!is_dir($sitesPath)) {
            return [];
        }

        // Build slug → name map for global themes once
        $themeNames = array_column($this->getThemes(), 'name', 'slug');

        // Load clone data in bulk to avoid N+1 queries
        $allClones     = SiteClone::all()->keyBy('child_domain');
        $childCounts   = SiteClone::selectRaw('master_domain, count(*) as cnt')
            ->groupBy('master_domain')
            ->pluck('cnt', 'master_domain');
        $allOverrides  = SiteOverride::all()->groupBy('child_domain');

        $sites = [];
        foreach (scandir($sitesPath) as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $infoFile = "{$sitesPath}/{$entry}/.info";
            if (!file_exists($infoFile)) continue;

            $info     = $this->parseInfo($infoFile);
            $siteName = $info['site_name'];
            $domain   = $info['domain'];

            $activeTheme = $this->getActiveThemeForSite($info['db_name']);
            $clone       = $allClones->get($domain);

            $sites[] = array_merge($info, [
                'wp_status'          => $this->docker->containerStatus("{$siteName}-wp"),
                'nginx_status'       => $this->docker->containerStatus("{$siteName}-nginx"),
                'dashboard_settings' => SiteSetting::forDomain($domain),
                'active_theme'       => $activeTheme,
                'active_theme_name'  => $themeNames[$activeTheme] ?? $activeTheme,
                'clone_info'         => $clone ? [
                    'master_domain'  => $clone->master_domain,
                    'last_synced_at' => $clone->last_synced_at?->toISOString(),
                ] : null,
                'children_count'     => (int) ($childCounts->get($domain, 0)),
                'overrides'          => ($allOverrides->get($domain) ?? collect())
                    ->map(fn($o) => ['option_name' => $o->option_name, 'option_value' => $o->option_value])
                    ->values()
                    ->toArray(),
            ]);
        }

        return $sites;
    }

    public function get(string $domain): ?array
    {
        $wpRoot = config('wordpress.root');
        $infoFile = "{$wpRoot}/sites/{$domain}/.info";

        if (!file_exists($infoFile)) return null;

        $info = $this->parseInfo($infoFile);
        $siteName = $info['site_name'];

        return array_merge($info, [
            'wp_status'    => $this->docker->containerStatus("{$siteName}-wp"),
            'nginx_status' => $this->docker->containerStatus("{$siteName}-nginx"),
        ]);
    }

    public function create(string $domain, string $title = '', string $adminEmail = '', string $theme = '', array $plugins = []): array
    {
        $script = config('wordpress.root') . '/scripts/site-create.sh';
        $cmd = implode(' ', [
            'bash', escapeshellarg($script),
            escapeshellarg($domain),
            escapeshellarg($title ?: $domain),
            escapeshellarg($adminEmail ?: 'admin@' . $domain),
            escapeshellarg($theme),
            escapeshellarg(implode(',', $plugins)),
        ]);
        $result = Process::timeout(360)->run($cmd);

        return [
            'success' => $result->successful(),
            'output'  => $result->output(),
            'error'   => $result->errorOutput(),
        ];
    }

    public function getPlugins(): array
    {
        $wpRoot = config('wordpress.root');
        $result = [];
        $seen   = [];

        // 1. URL-плагины из plugins.json
        $jsonPath = "{$wpRoot}/plugins.json";
        if (file_exists($jsonPath)) {
            $data = json_decode(file_get_contents($jsonPath), true);
            if (is_array($data)) {
                foreach ($data as $p) {
                    if (empty($p['url']) || empty($p['slug'])) continue;
                    $result[] = ['slug' => $p['slug'], 'name' => $p['name'], 'source' => 'url'];
                    $seen[$p['slug']] = true;
                }
            }
        }

        // 2. Локальные плагины из /opt/wordpress/plugins/ (папки)
        $pluginsDir = "{$wpRoot}/plugins";
        if (is_dir($pluginsDir)) {
            foreach (scandir($pluginsDir) as $entry) {
                if ($entry === '.' || $entry === '..') continue;
                if (!is_dir("{$pluginsDir}/{$entry}")) continue;

                // Slug — имя папки в lowercase с дефисами
                $slug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $entry));
                $slug = trim($slug, '-');
                if (isset($seen[$slug])) continue;

                // Читаем Plugin Name из PHP-файлов
                $name = $entry;
                foreach (glob("{$pluginsDir}/{$entry}/*.php") as $php) {
                    $header = file_get_contents($php, false, null, 0, 8192);
                    if (preg_match('/^Plugin Name:\s*(.+)$/m', $header, $m)) {
                        $name = trim($m[1]);
                        break;
                    }
                }

                $result[] = ['slug' => $slug, 'name' => $name, 'source' => 'local', 'dir' => $entry];
                $seen[$slug] = true;
            }
        }

        return $result;
    }

    public function getThemes(): array
    {
        $themesPath = config('wordpress.root') . '/themes';
        if (!is_dir($themesPath)) return [];

        $themes = [];
        foreach (scandir($themesPath) as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $dir = "{$themesPath}/{$entry}";
            if (!is_dir($dir)) continue;

            // Читаем style.css для имени темы
            $styleCss = "{$dir}/style.css";
            $name = $entry;
            if (file_exists($styleCss)) {
                $css = file_get_contents($styleCss);
                if (preg_match('/^Theme Name:\s*(.+)$/m', $css, $m)) {
                    $name = trim($m[1]);
                }
            }
            $themes[] = ['slug' => $entry, 'name' => $name];
        }

        return $themes;
    }

    public function activateTheme(string $domain, string $theme): array
    {
        $wpRoot     = config('wordpress.root');
        $infoFile   = "{$wpRoot}/sites/{$domain}/.info";
        if (!file_exists($infoFile)) return ['success' => false, 'error' => 'Site not found'];

        $info       = $this->parseInfo($infoFile);
        $dbName     = $info['db_name'];
        $volumeName = $info['volume_name'];
        $dbUser     = config('wordpress.db_user');
        $dbPass     = config('wordpress.db_password');
        $envFile    = "{$wpRoot}/.env";

        // If this is a global theme — ensure the bind mount exists in docker-compose
        $globalThemePath = "{$wpRoot}/themes/{$theme}";
        $isGlobal        = is_dir($globalThemePath);

        if ($isGlobal) {
            $mounted = $this->ensureThemeMount($domain, $theme);
            if ($mounted) {
                Process::timeout(60)->run(
                    "cd {$wpRoot}/sites/{$domain} && docker compose --env-file {$envFile} up -d --force-recreate 2>&1"
                );
            }
        }

        // Build docker run command for WP-CLI
        $cmd = implode(' ', array_filter([
            'docker run --rm --network backend',
            "-v {$volumeName}:/var/www/html",
            $isGlobal ? "-v {$globalThemePath}:/var/www/html/wp-content/themes/{$theme}" : '',
            '-e WORDPRESS_DB_HOST=mariadb',
            "-e WORDPRESS_DB_NAME={$dbName}",
            "-e WORDPRESS_DB_USER={$dbUser}",
            "-e WORDPRESS_DB_PASSWORD={$dbPass}",
            'wordpress:cli-php8.3',
            'wp theme activate ' . escapeshellarg($theme) . ' --allow-root 2>&1',
        ]));

        $result = Process::timeout(60)->run($cmd);

        return [
            'success' => $result->successful(),
            'output'  => $result->output(),
            'error'   => $result->errorOutput(),
        ];
    }

    public function delete(string $domain, bool $backup = true): array
    {
        $wpRoot   = config('wordpress.root');
        $sitePath = "{$wpRoot}/sites/{$domain}";
        $infoFile = "{$sitePath}/.info";

        if (!file_exists($infoFile)) {
            return ['success' => false, 'error' => 'Site not found'];
        }

        $info     = $this->parseInfo($infoFile);
        $siteName = $info['site_name'];
        $dbName   = $info['db_name'];

        // Stop containers
        $this->docker->composeDown("{$sitePath}/docker-compose.yml");

        // Backup database if requested
        if ($backup) {
            $backupPath = "{$wpRoot}/backups";
            if (!is_dir($backupPath)) mkdir($backupPath, 0755, true);
            $timestamp  = date('Y-m-d_H-i-s');
            $backupFile = "{$backupPath}/{$dbName}_{$timestamp}.sql";
            $rootPass   = config('wordpress.db_root_password');
            $this->docker->exec(
                'mariadb',
                "mariadb-dump -uroot -p\"{$rootPass}\" {$dbName} > /dev/null",
                60
            );
            // Actually dump to file via redirect
            $cmd = "docker exec mariadb mariadb-dump -uroot -p\"{$rootPass}\" {$dbName}";
            $result = Process::timeout(60)->run($cmd);
            if ($result->successful()) {
                file_put_contents($backupFile, $result->output());
            }
        }

        // Drop database
        $this->dropDatabase($dbName);

        // Remove Docker volumes
        $this->docker->run("docker volume rm {$siteName}_wordpress 2>/dev/null || true");
        $this->docker->run("docker volume rm nginx_cache_{$siteName} 2>/dev/null || true");

        // Remove Traefik config
        $traefikConfig = "{$wpRoot}/traefik/dynamic/{$siteName}.yml";
        if (file_exists($traefikConfig)) unlink($traefikConfig);

        // Remove site directory
        $this->rmDir($sitePath);

        return ['success' => true];
    }

    public function start(string $domain): array
    {
        $script = config('wordpress.root') . '/scripts/site-start.sh';
        $result = Process::timeout(60)->run("bash {$script} " . escapeshellarg($domain));
        return ['success' => $result->successful(), 'error' => $result->errorOutput()];
    }

    public function stop(string $domain): array
    {
        $script = config('wordpress.root') . '/scripts/site-stop.sh';
        $result = Process::timeout(60)->run("bash {$script} " . escapeshellarg($domain));
        return ['success' => $result->successful(), 'error' => $result->errorOutput()];
    }

    public function clearCache(string $domain): array
    {
        $info     = $this->get($domain);
        if (!$info) return ['success' => false, 'error' => 'Site not found'];

        $siteName = $info['site_name'];
        $redisDb  = $info['redis_db'];
        $errors   = [];

        // 1-3. Nginx + Redis + OPcache via existing script
        $script = config('wordpress.root') . '/scripts/cache-clear.sh';
        $r      = Process::timeout(30)->run("bash {$script} " . escapeshellarg($domain));
        if (!$r->successful()) $errors[] = 'cache: ' . $r->errorOutput();

        // 4. Cloudflare
        $cf = app(CloudflareService::class);
        if ($cf->isConfigured()) {
            $r = $cf->purgeAll($domain);
            if (!$r['success']) $errors[] = 'cloudflare: ' . ($r['error'] ?? 'unknown error');
        }

        return [
            'success' => empty($errors),
            'errors'  => $errors,
            'cf'      => $cf->isConfigured(),
        ];
    }

    public function getAutoLoginUrl(string $domain): array
    {
        $info     = $this->get($domain);
        if (!$info) return ['success' => false, 'error' => 'Site not found'];

        $siteName = $info['site_name'];

        // Get admin user
        $r = $this->docker->exec("{$siteName}-wp", 'wp --allow-root user list --role=administrator --fields=ID --format=csv --skip-column-names');
        if (!$r['success'] || empty($r['output'])) {
            return ['success' => false, 'error' => 'No admin user found'];
        }

        $userId = (int) trim(explode("\n", $r['output'])[0]);

        // Generate one-time login link
        $r = $this->docker->exec("{$siteName}-wp", "wp --allow-root user generate-auth-cookie {$userId} --expiration=300 --format=json");
        if (!$r['success']) {
            return ['success' => false, 'error' => 'Cannot generate auth cookie: ' . $r['error']];
        }

        // Alternative: use magic link via login URL
        $r = $this->docker->exec("{$siteName}-wp", "wp --allow-root eval 'echo wp_nonce_url(admin_url(), \"autologin\", \"token\");'");
        // Simpler: just generate reset link or use WP autologin plugin
        // For now use the built-in auto-login approach
        $r2 = $this->docker->exec("{$siteName}-wp", "wp --allow-root user reset-password {$userId} --skip-email --porcelain");

        return [
            'success' => false,
            'error'   => 'Use WP autologin plugin for seamless login',
            'wp_admin_url' => "https://{$domain}/wp-admin/",
        ];
    }

    public function getWpLoginUrl(string $domain): array
    {
        $info = $this->get($domain);
        if (!$info) return ['success' => false, 'error' => 'Site not found'];

        $siteName  = $info['site_name'];
        $adminPath = ltrim(config('wordpress.admin_path', '/wp-admin'), '/');

        // Ensure auto-login MU-plugin is installed in the WP container
        $this->ensureAutoLoginPlugin($siteName);

        // Generate secure one-time token (valid 5 minutes)
        $token   = bin2hex(random_bytes(32));
        $expires = time() + 300;

        // Store token in WordPress options by running a PHP script inside the WP container
        $phpCode = <<<PHPEOF
<?php
require '/var/www/html/wp-load.php';
\$users = get_users(['role' => 'administrator', 'number' => 1]);
\$userId = empty(\$users) ? 1 : (int)\$users[0]->ID;
update_option('_dashboard_autologin', json_encode([
    'token'   => '$token',
    'user_id' => \$userId,
    'expires' => $expires,
]));
PHPEOF;
        $this->runPhpInWpContainer($siteName, $phpCode);

        return [
            'success' => true,
            'url'     => "https://{$domain}/?_dbl={$token}&to=/{$adminPath}",
        ];
    }

    private function runPhpInWpContainer(string $siteName, string $phpCode): array
    {
        $tmp     = '/tmp/_dbl' . substr(md5($phpCode), 0, 6) . '.php';
        $encoded = base64_encode($phpCode);
        return $this->docker->exec(
            "{$siteName}-wp",
            "sh -c 'printf \"%s\" {$encoded} | base64 -d > {$tmp} && php {$tmp}; rm -f {$tmp}'",
            30
        );
    }

    private function ensureAutoLoginPlugin(string $siteName): void
    {
        $pluginPath = '/var/www/html/wp-content/mu-plugins/dashboard-autologin.php';
        $check      = $this->docker->exec("{$siteName}-wp", "test -f {$pluginPath} && echo yes || echo no", 5);
        if (trim($check['output']) === 'yes') return;

        $php = <<<'PHPEOF'
<?php
// Dashboard auto-login — do not delete
add_action('init', function () {
    $token = $_GET['_dbl'] ?? '';
    if (empty($token)) return;
    $stored = get_option('_dashboard_autologin');
    if (empty($stored)) return;
    $data = json_decode($stored, true);
    if (!$data || !hash_equals((string)$data['token'], $token)) return;
    if (time() > (int)$data['expires']) { delete_option('_dashboard_autologin'); return; }
    delete_option('_dashboard_autologin');
    $user = get_user_by('id', (int)$data['user_id']);
    if (!$user) return;
    wp_set_auth_cookie($user->ID, false);
    wp_redirect(home_url($_GET['to'] ?? '/wp-admin'));
    exit;
}, 1);
PHPEOF;

        $encoded = base64_encode($php);
        $this->docker->exec("{$siteName}-wp", "mkdir -p /var/www/html/wp-content/mu-plugins", 5);
        $this->docker->exec("{$siteName}-wp", "sh -c 'printf \"%s\" {$encoded} | base64 -d > {$pluginPath}'", 5);
    }

    // ==================== Private helpers ====================

    private function getActiveThemeForSite(string $dbName): string
    {
        $rootPass = config('wordpress.db_root_password');
        $result   = Process::timeout(5)->run(
            "docker exec mariadb mariadb -uroot -p" . escapeshellarg($rootPass) .
            " {$dbName} -se \"SELECT option_value FROM wp_options WHERE option_name='template';\" 2>/dev/null"
        );
        return trim($result->output()) ?: '';
    }

    private function ensureThemeMount(string $domain, string $theme): bool
    {
        $wpRoot      = config('wordpress.root');
        $composePath = "{$wpRoot}/sites/{$domain}/docker-compose.yml";
        $content     = file_get_contents($composePath);

        if (str_contains($content, "themes/{$theme}")) {
            return false; // Already mounted
        }

        $mountWp    = "      - ../../themes/{$theme}:/var/www/html/wp-content/themes/{$theme}";
        $mountNginx = "      - ../../themes/{$theme}:/var/www/html/wp-content/themes/{$theme}:ro";

        $content = str_replace(
            "      - ./wp-content/themes:/var/www/html/wp-content/themes/custom\n",
            "      - ./wp-content/themes:/var/www/html/wp-content/themes/custom\n{$mountWp}\n",
            $content
        );
        $content = str_replace(
            "      - ./wp-content/themes:/var/www/html/wp-content/themes/custom:ro\n",
            "      - ./wp-content/themes:/var/www/html/wp-content/themes/custom:ro\n{$mountNginx}\n",
            $content
        );

        file_put_contents($composePath, $content);
        return true;
    }

    private function parseInfo(string $path): array
    {
        $data = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            [$key, $value] = explode('=', $line, 2) + ['', ''];
            $data[trim($key)] = trim($value);
        }
        return $data;
    }

    private function dropDatabase(string $dbName): array
    {
        $rootPass = config('wordpress.db_root_password');
        return $this->docker->exec('mariadb', "mariadb -uroot -p\"{$rootPass}\" -e \"DROP DATABASE IF EXISTS \`{$dbName}\`\"");
    }

    private function rmDir(string $path): void
    {
        if (!is_dir($path)) return;
        foreach (scandir($path) as $file) {
            if ($file === '.' || $file === '..') continue;
            $full = "{$path}/{$file}";
            is_dir($full) ? $this->rmDir($full) : unlink($full);
        }
        rmdir($path);
    }
}
