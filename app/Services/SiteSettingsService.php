<?php

namespace App\Services;

use App\Models\SiteSetting;

class SiteSettingsService
{
    // Supported settings keys with their allowed values
    public const SETTINGS_SCHEMA = [
        'indexing' => [
            'label'   => 'Indexing',
            'values'  => [
                'inherit' => 'Inherit from site (ACF)',
                'index'   => 'Force Index',
                'noindex' => 'Force Noindex',
            ],
            'default' => 'inherit',
        ],
    ];

    public function __construct(private DockerService $docker) {}

    /**
     * Get settings for a domain (dashboard overrides only).
     */
    public function getSettings(string $domain): array
    {
        $stored = SiteSetting::forDomain($domain);
        $result = [];

        foreach (self::SETTINGS_SCHEMA as $key => $schema) {
            $result[$key] = $stored[$key] ?? $schema['default'];
        }

        return $result;
    }

    /**
     * Save settings and sync to WordPress container.
     */
    public function saveSettings(string $domain, array $settings): array
    {
        foreach ($settings as $key => $value) {
            if (!array_key_exists($key, self::SETTINGS_SCHEMA)) {
                continue;
            }

            $schema = self::SETTINGS_SCHEMA[$key];

            if ($value === $schema['default'] || $value === null) {
                // Revert to site default — remove override
                SiteSetting::remove($domain, $key);
            } else {
                if (!array_key_exists($value, $schema['values'])) {
                    continue; // Invalid value
                }
                SiteSetting::set($domain, $key, $value);
            }
        }

        return $this->syncToWordPress($domain);
    }

    /**
     * Sync all dashboard settings to the WP container via options.
     */
    public function syncToWordPress(string $domain): array
    {
        $siteName = $this->domainToSiteName($domain);

        // Ensure the MU-plugin is installed
        $this->ensureSettingsPlugin($siteName);

        // Build the settings payload (only non-default overrides)
        $stored  = SiteSetting::forDomain($domain);
        $payload = [];

        foreach (self::SETTINGS_SCHEMA as $key => $schema) {
            if (isset($stored[$key]) && $stored[$key] !== $schema['default']) {
                $payload[$key] = $stored[$key];
            }
        }

        // Encode and write to WP option
        $json    = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $escaped = addslashes($json);

        $phpCode = <<<PHPEOF
<?php
require '/var/www/html/wp-load.php';
update_option('_dashboard_settings', '$escaped', false);
PHPEOF;

        return $this->runPhpInWpContainer($siteName, $phpCode);
    }

    /**
     * Install or update the dashboard-settings MU-plugin in the WP container.
     */
    private function ensureSettingsPlugin(string $siteName): void
    {
        $pluginPath = '/var/www/html/wp-content/mu-plugins/dashboard-settings.php';

        $php = <<<'PHPEOF'
<?php
/**
 * Dashboard Settings Override
 * Managed by the admin dashboard — do not edit manually.
 *
 * Settings stored in WP option `_dashboard_settings` as JSON.
 * Dashboard values take priority over ACF / theme settings.
 */

add_action('init', function () {
    $raw = get_option('_dashboard_settings');
    if (empty($raw)) return;

    $settings = json_decode($raw, true);
    if (!is_array($settings) || empty($settings)) return;

    // --- Indexing override ---
    if (!empty($settings['indexing']) && $settings['indexing'] !== 'inherit') {
        $indexing = $settings['indexing'];

        // 1. wp_robots filter (WordPress 5.7+, highest priority)
        add_filter('wp_robots', function ($robots) use ($indexing) {
            if ($indexing === 'noindex') {
                $robots['noindex']  = true;
                $robots['nofollow'] = true;
                unset($robots['index'], $robots['follow'], $robots['max-snippet'], $robots['max-image-preview'], $robots['max-video-preview']);
            } elseif ($indexing === 'index') {
                $robots['index']  = true;
                $robots['follow'] = true;
                unset($robots['noindex'], $robots['nofollow']);
            }
            return $robots;
        }, PHP_INT_MAX);

        // 2. Disable WordPress's own noindex for development mode
        if ($indexing === 'index') {
            add_filter('pre_option_blog_public', fn() => '1', PHP_INT_MAX);
        }

        // 3. Override Yoast SEO robots (if active)
        add_filter('wpseo_robots', function ($robots) use ($indexing) {
            if ($indexing === 'noindex') return 'noindex, nofollow';
            if ($indexing === 'index')   return 'index, follow';
            return $robots;
        }, PHP_INT_MAX);

        // 4. Override Rank Math robots (if active)
        add_filter('rank_math/frontend/robots', function ($robots) use ($indexing) {
            if ($indexing === 'noindex') {
                return ['noindex' => 'noindex', 'nofollow' => 'nofollow'];
            }
            if ($indexing === 'index') {
                unset($robots['noindex'], $robots['nofollow']);
                $robots['index']  = 'index';
                $robots['follow'] = 'follow';
            }
            return $robots;
        }, PHP_INT_MAX);

        // 5. Remove any <meta name="robots"> added by ACF/theme via wp_head
        //    by outputting our own authoritative tag and removing theirs.
        add_action('wp_head', function () use ($indexing) {
            $content = $indexing === 'noindex' ? 'noindex, nofollow' : 'index, follow';
            echo "\n<!-- Dashboard Settings Override -->\n";
            echo '<meta name="robots" content="' . esc_attr($content) . '">' . "\n";
        }, PHP_INT_MAX);

        // 6. Remove wp_head robots output from WordPress core to avoid duplicates
        //    (our PHP_INT_MAX hook above will be the authoritative one)
        remove_action('wp_head', 'wp_robots', 1);
    }

}, 1); // priority 1 = early, but filters applied at PHP_INT_MAX
PHPEOF;

        $encoded = base64_encode($php);
        $this->docker->exec("{$siteName}-wp", "mkdir -p /var/www/html/wp-content/mu-plugins", 5);
        $this->docker->exec(
            "{$siteName}-wp",
            "sh -c 'printf \"%s\" {$encoded} | base64 -d > {$pluginPath}'",
            10
        );
    }

    private function runPhpInWpContainer(string $siteName, string $phpCode): array
    {
        $tmp     = '/tmp/_ds' . substr(md5($phpCode . time()), 0, 6) . '.php';
        $encoded = base64_encode($phpCode);

        return $this->docker->exec(
            "{$siteName}-wp",
            "sh -c 'printf \"%s\" {$encoded} | base64 -d > {$tmp} && php {$tmp}; rm -f {$tmp}'",
            30
        );
    }

    private function domainToSiteName(string $domain): string
    {
        return str_replace('.', '-', $domain);
    }
}
