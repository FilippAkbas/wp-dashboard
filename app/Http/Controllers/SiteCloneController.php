<?php

namespace App\Http\Controllers;

use App\Models\SiteClone;
use App\Models\SiteOverride;
use App\Services\SiteCloneService;
use App\Services\SiteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SiteCloneController extends Controller
{
    public function __construct(
        private SiteCloneService $cloneService,
        private SiteService      $siteService,
    ) {}

    /**
     * Link a site as a clone of a master. Optionally run initial sync.
     * POST /sites/{domain}/clone/link
     */
    public function link(Request $request, string $domain): RedirectResponse
    {
        $request->validate([
            'master_domain' => ['required', 'string', 'regex:/^[a-zA-Z0-9][a-zA-Z0-9\-\.]+\.[a-zA-Z]{2,}$/'],
            'sync_now'      => ['boolean'],
        ]);

        $result = $this->cloneService->link(
            $request->master_domain,
            $domain,
            (bool) $request->input('sync_now', true)
        );

        if (!$result['success']) {
            return back()->with('error', $result['error'] ?? 'Не удалось привязать сайт');
        }

        return back()->with('success', "Сайт {$domain} привязан к {$request->master_domain}");
    }

    /**
     * Remove clone link.
     * DELETE /sites/{domain}/clone/link
     */
    public function unlink(string $domain): RedirectResponse
    {
        $this->cloneService->unlink($domain);
        return back()->with('success', "Привязка сайта {$domain} удалена");
    }

    /**
     * Trigger manual sync from master to child.
     * POST /sites/{domain}/clone/sync
     */
    public function sync(string $domain): RedirectResponse
    {
        $result = $this->cloneService->sync($domain);

        if (!$result['success']) {
            return back()->with('error', $result['error'] ?? 'Синхронизация не удалась');
        }

        return back()->with('success', "Сайт {$domain} синхронизирован");
    }

    /**
     * Add an override that survives every sync.
     * POST /sites/{domain}/clone/overrides
     */
    public function storeOverride(Request $request, string $domain): RedirectResponse
    {
        $request->validate([
            'option_name'  => ['required', 'string', 'max:191'],
            'option_value' => ['required', 'string'],
        ]);

        if (!SiteClone::where('child_domain', $domain)->exists()) {
            return back()->with('error', 'Сайт не является клоном');
        }

        SiteOverride::updateOrCreate(
            ['child_domain' => $domain, 'option_name' => $request->option_name],
            ['option_value' => $request->option_value]
        );

        return back()->with('success', "Переопределение «{$request->option_name}» сохранено");
    }

    /**
     * Delete an override.
     * DELETE /sites/{domain}/clone/overrides/{option}
     */
    public function destroyOverride(string $domain, string $option): RedirectResponse
    {
        SiteOverride::where('child_domain', $domain)
            ->where('option_name', $option)
            ->delete();

        return back()->with('success', "Переопределение «{$option}» удалено");
    }

    /**
     * Read the current wp_option value from the child site's database.
     * GET /sites/{domain}/clone/overrides/capture?option={name}
     */
    public function captureValue(Request $request, string $domain): JsonResponse
    {
        $request->validate([
            'option' => ['required', 'string', 'max:191'],
        ]);

        $result = $this->cloneService->captureCurrentValue($domain, $request->option);

        return response()->json($result);
    }
}
