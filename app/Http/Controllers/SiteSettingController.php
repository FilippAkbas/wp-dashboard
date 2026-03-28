<?php

namespace App\Http\Controllers;

use App\Services\SiteService;
use App\Services\SiteSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SiteSettingController extends Controller
{
    public function __construct(
        private SiteService         $siteService,
        private SiteSettingsService $settingsService,
    ) {}

    public function update(Request $request, string $domain): RedirectResponse
    {
        $site = $this->siteService->get($domain);
        if (!$site) {
            return back()->with('error', 'Site not found');
        }

        $allowed = array_keys(SiteSettingsService::SETTINGS_SCHEMA);
        $data    = $request->only($allowed);

        $result = $this->settingsService->saveSettings($domain, $data);

        if (!$result['success']) {
            return back()->with('error', 'Failed to sync settings to WordPress: ' . ($result['error'] ?? ''));
        }

        return back()->with('success', "Settings updated for {$domain}");
    }
}
