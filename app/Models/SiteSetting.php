<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteSetting extends Model
{
    protected $fillable = ['domain', 'key', 'value'];

    /**
     * Get all settings for a domain as key => value array.
     */
    public static function forDomain(string $domain): array
    {
        return static::where('domain', $domain)
            ->pluck('value', 'key')
            ->toArray();
    }

    /**
     * Set a single setting for a domain.
     */
    public static function set(string $domain, string $key, mixed $value): void
    {
        static::updateOrCreate(
            ['domain' => $domain, 'key' => $key],
            ['value' => $value]
        );
    }

    /**
     * Remove a setting (revert to site default).
     */
    public static function remove(string $domain, string $key): void
    {
        static::where('domain', $domain)->where('key', $key)->delete();
    }
}
