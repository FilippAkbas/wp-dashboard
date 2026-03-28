<?php

namespace App\Services;

use App\Models\SiteClone;
use App\Models\SiteOverride;
use Illuminate\Support\Facades\Process;

class SiteCloneService
{
    public function __construct(private SiteService $siteService) {}

    public function link(string $masterDomain, string $childDomain, bool $syncNow = true): array
    {
        if ($masterDomain === $childDomain) {
            return ['success' => false, 'error' => 'Нельзя привязать сайт к себе'];
        }

        $masterInfo = $this->siteService->get($masterDomain);
        $childInfo  = $this->siteService->get($childDomain);

        if (!$masterInfo) return ['success' => false, 'error' => 'Основной сайт не найден'];
        if (!$childInfo)  return ['success' => false, 'error' => 'Дочерний сайт не найден'];

        SiteClone::updateOrCreate(
            ['child_domain' => $childDomain],
            ['master_domain' => $masterDomain]
        );

        if ($syncNow) {
            return $this->sync($childDomain);
        }

        return ['success' => true];
    }

    public function unlink(string $childDomain): array
    {
        SiteClone::where('child_domain', $childDomain)->delete();
        return ['success' => true];
    }

    public function sync(string $childDomain): array
    {
        $clone = SiteClone::where('child_domain', $childDomain)->first();
        if (!$clone) {
            return ['success' => false, 'error' => 'Сайт не привязан к основному'];
        }

        $masterDomain = $clone->master_domain;
        $masterInfo   = $this->siteService->get($masterDomain);
        $childInfo    = $this->siteService->get($childDomain);

        if (!$masterInfo) return ['success' => false, 'error' => 'Основной сайт не найден'];
        if (!$childInfo)  return ['success' => false, 'error' => 'Дочерний сайт не найден'];

        $masterDb    = $masterInfo['db_name'];
        $childDb     = $childInfo['db_name'];
        $childVolume = $childInfo['volume_name'];
        $rootPass    = config('wordpress.db_root_password');
        $dbUser      = config('wordpress.db_user');
        $dbPass      = config('wordpress.db_password');
        $dumpFile    = '/tmp/clone_' . $childInfo['site_name'] . '_' . time() . '.sql';

        // 1. Dump master DB to temp file
        $r = Process::timeout(280)->run(
            "docker exec mariadb mariadb-dump -uroot -p" . escapeshellarg($rootPass) .
            " " . escapeshellarg($masterDb) . " > " . escapeshellarg($dumpFile)
        );

        if (!file_exists($dumpFile) || filesize($dumpFile) === 0) {
            @unlink($dumpFile);
            return ['success' => false, 'error' => 'Не удалось сделать дамп основного сайта: ' . $r->errorOutput()];
        }

        // 2. Import dump into child DB
        $r = Process::timeout(280)->run(
            "docker exec -i mariadb mariadb -uroot -p" . escapeshellarg($rootPass) .
            " " . escapeshellarg($childDb) . " < " . escapeshellarg($dumpFile)
        );
        @unlink($dumpFile);

        if (!$r->successful()) {
            return ['success' => false, 'error' => 'Не удалось импортировать базу: ' . $r->errorOutput()];
        }

        // 3. WP-CLI search-replace — handles serialized PHP data correctly
        $wpcli = "docker run --rm --network backend" .
            " -v {$childVolume}:/var/www/html" .
            " -e WORDPRESS_DB_HOST=mariadb" .
            " -e WORDPRESS_DB_NAME={$childDb}" .
            " -e WORDPRESS_DB_USER={$dbUser}" .
            " -e WORDPRESS_DB_PASSWORD={$dbPass}" .
            " wordpress:cli-php8.3";

        Process::timeout(120)->run(
            $wpcli . " wp search-replace " .
            escapeshellarg("https://{$masterDomain}") . " " .
            escapeshellarg("https://{$childDomain}") .
            " --allow-root --all-tables --precise 2>&1"
        );

        Process::timeout(120)->run(
            $wpcli . " wp search-replace " .
            escapeshellarg("http://{$masterDomain}") . " " .
            escapeshellarg("http://{$childDomain}") .
            " --allow-root --all-tables --precise 2>&1"
        );

        // 4. Re-apply overrides (values that must survive every sync)
        $this->applyOverrides($childDomain, $childDb, $childVolume, $dbUser, $dbPass);

        // 5. Update sync timestamp
        $clone->update(['last_synced_at' => now()]);

        return ['success' => true];
    }

    public function captureCurrentValue(string $childDomain, string $optionName): array
    {
        $childInfo = $this->siteService->get($childDomain);
        if (!$childInfo) return ['success' => false, 'error' => 'Сайт не найден'];

        $dbUser      = config('wordpress.db_user');
        $dbPass      = config('wordpress.db_password');
        $childDb     = $childInfo['db_name'];
        $childVolume = $childInfo['volume_name'];
        $encodedName = base64_encode($optionName);

        $r = Process::timeout(20)->run(
            "docker run --rm --network backend" .
            " -v {$childVolume}:/var/www/html" .
            " -e WORDPRESS_DB_HOST=mariadb" .
            " -e WORDPRESS_DB_NAME={$childDb}" .
            " -e WORDPRESS_DB_USER={$dbUser}" .
            " -e WORDPRESS_DB_PASSWORD={$dbPass}" .
            " wordpress:cli-php8.3" .
            " wp eval " . escapeshellarg("echo get_option(base64_decode('{$encodedName}'));") .
            " --allow-root 2>/dev/null"
        );

        if (!$r->successful()) {
            return ['success' => false, 'error' => 'Не удалось прочитать значение'];
        }

        return ['success' => true, 'value' => $r->output()];
    }

    private function applyOverrides(
        string $childDomain,
        string $childDb,
        string $childVolume,
        string $dbUser,
        string $dbPass
    ): void {
        $overrides = SiteOverride::where('child_domain', $childDomain)->get();
        if ($overrides->isEmpty()) return;

        $wpcli = "docker run --rm --network backend" .
            " -v {$childVolume}:/var/www/html" .
            " -e WORDPRESS_DB_HOST=mariadb" .
            " -e WORDPRESS_DB_NAME={$childDb}" .
            " -e WORDPRESS_DB_USER={$dbUser}" .
            " -e WORDPRESS_DB_PASSWORD={$dbPass}" .
            " wordpress:cli-php8.3";

        foreach ($overrides as $override) {
            // base64 ensures no shell-escaping issues with any value content
            $encodedName  = base64_encode($override->option_name);
            $encodedValue = base64_encode((string) $override->option_value);

            Process::timeout(15)->run(
                $wpcli . " wp eval " .
                escapeshellarg("update_option(base64_decode('{$encodedName}'), base64_decode('{$encodedValue}'));") .
                " --allow-root 2>/dev/null"
            );
        }
    }
}
