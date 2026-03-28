<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class CloudflareService
{
    private ?string $token;

    /** @var array<string,string|null> Runtime cache: domain → zone_id */
    private array $zoneCache = [];

    public function __construct()
    {
        $this->token = config('wordpress.cf_token');
    }

    public function isConfigured(): bool
    {
        return !empty($this->token);
    }

    /**
     * Resolve Cloudflare Zone ID for a given domain via API.
     * Returns null if the domain is not found or token has no access.
     */
    public function getZoneId(string $domain): ?string
    {
        if (array_key_exists($domain, $this->zoneCache)) {
            return $this->zoneCache[$domain];
        }

        $response = Http::withToken($this->token)
            ->get('https://api.cloudflare.com/client/v4/zones', [
                'name'     => $domain,
                'per_page' => 1,
            ]);

        $zoneId = null;
        if ($response->successful() && $response->json('success')) {
            $result = $response->json('result');
            $zoneId = !empty($result[0]['id']) ? $result[0]['id'] : null;
        }

        $this->zoneCache[$domain] = $zoneId;
        return $zoneId;
    }

    public function purgeAll(string $domain): array
    {
        if (!$this->isConfigured()) {
            return ['success' => false, 'error' => 'Cloudflare not configured'];
        }

        $zoneId = $this->getZoneId($domain);
        if (!$zoneId) {
            return ['success' => false, 'error' => "Zone not found for {$domain}"];
        }

        $response = Http::withToken($this->token)
            ->post("https://api.cloudflare.com/client/v4/zones/{$zoneId}/purge_cache", [
                'purge_everything' => true,
            ]);

        if ($response->successful() && $response->json('success')) {
            return ['success' => true];
        }

        $errors = collect($response->json('errors', []))->pluck('message')->implode(', ');
        return ['success' => false, 'error' => $errors ?: 'Cloudflare API error'];
    }

    public function purgeUrls(array $urls, string $domain): array
    {
        if (!$this->isConfigured()) {
            return ['success' => false, 'error' => 'Cloudflare not configured'];
        }

        $zoneId = $this->getZoneId($domain);
        if (!$zoneId) {
            return ['success' => false, 'error' => "Zone not found for {$domain}"];
        }

        $response = Http::withToken($this->token)
            ->post("https://api.cloudflare.com/client/v4/zones/{$zoneId}/purge_cache", [
                'files' => $urls,
            ]);

        if ($response->successful() && $response->json('success')) {
            return ['success' => true];
        }

        $errors = collect($response->json('errors', []))->pluck('message')->implode(', ');
        return ['success' => false, 'error' => $errors ?: 'Cloudflare API error'];
    }
}
